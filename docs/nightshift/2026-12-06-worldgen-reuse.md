# 地形生成：复用计算而非降低精度

> 本文保留 12 月 6 日复用切片的历史测量。12 月 19 日修复了 Voronoi 小矩形的未写边缘并移除了相应复用限制；最终实现、重新测量的数据及交付证据见 [生成器审查](2026-12-19-generator-audit.md)。

## 目标与验收标准

目标是优先通过复用已算出的结果、跳过重复工作，提升 `gorigional` 区块生成速度；不通过降低噪声精度、减少地形细节或关闭自然特征换速度。第一阶段要求优化前后固定种子/坐标生成的方块、meta、群系和区块辅助数据逐项相同。

- [x] R1：固定种子/坐标的参考路径对比与 GenLayer 复用用例逐项一致；worker fastBinary 哈希也相同（见下方证据）。独立审查另做了 Voronoi 长度/相位、44 层直接查询和 900 格父矩形→子矩形检查，0 mismatch。
- [x] R2：最近矩形上限 512 格/层；epoch 内候选矩形最多 64 个/层；新种子与新 epoch 有明确失效规则。压力测试在同一 epoch 连续执行 80 个分离请求，候选数量保持 64，结果与无复用参考路径一致，淘汰后精确 memo 仍命中。
- [x] R3：PHP 7.3 全量离线测试 **1206/1206 passed**；修改的两个 PHP 文件 lint 通过。
- [x] R4：旧/新代码各三次独立进程交替运行未加载 profiler 的 worker 基准；每个配对的 8 个 full SHA-256 均相同。最终复核三次进程均值的中位数 613.422→470.921 ms（-23.23%）；堆峰值与分配器峰值记录如下。该 harness 含空邻居额外生成场景，不是持续吞吐量。
- [ ] R5：目标服务器持续吞吐尚未测，因此**不能验收或声称达到 20–40 chunks/s**。需在目标服务器按下列条件压测后单独验收。

## 现状与证据

本机 `php73 tools/bench_core_worldgen.php . 3` 同步运行真实 `PopulationTask::onRun()`。暖态普通样本中，生成阶段约 127–156 ms/区块，populate 约 17–19 ms，post-heightmap、sky-light、序列化各不到约 1 ms。首次任务存在 PHP/worker 初始化冷成本。带 8 个空邻区块的基准场景会额外生成邻区块，耗时超过 1 秒，不代表一次普通区块工作量。该基准不是多 worker 吞吐量。

同一脚本临时加载已有 XHProf 扩展（只用于调用热点，不用其耗时当墙钟）显示单个种子/坐标的昂贵调用集中在 `GenLayer::mixSeed`、`nextInt`、`initChunkSeed`、`Int64::mul/add` 及 256 次 `BaseBiome::genTerrainBlocks`。强要塞选址的 `buildPositions/findBiomePosition` 在初始化后有 `$positions` 缓存；这是冷启动成本，不应误算为每区块稳态成本。

队列方面，`Level::populateChunk()` 每世界默认最多排 2 个人口任务，且每个任务锁住目标周围 3×3 区域；异步 worker 默认按 CPU 数计算。队列深度与生成算法每块 CPU 成本是两种不同瓶颈，不能通过单区块微基准推断持续吞吐。

## 已经存在的复用（不要重复造轮子）

- `Gorigional::replaceBiomeBlocks()` 复用 18×18 群系采样并把中心 16×16 预填到 `WorldChunkManager`，populate/freeze 查询可命中。
- `freezeChunk()` 对温暖群系提前跳过结冰/积雪；`BaseBiome::getTemperatureAt()` 对同一列温度噪声复用。
- 改动前，`GenLayer` 每个 epoch 只对**完全相同的矩形查询**做 memo；`WorldChunkManager` 缓存按区块。`newEpoch()` 使 layer memo 失效，所以跨区块的重叠矩形原先不能直接命中。
- 生成器 chunk adapter 有范围有限的邻区块缓存并在 populate 生命周期结束时清除。
- `BaseBiome::genTerrainBlocks()` 对 128 层世界不存储的 y>=128 随机消耗已用 `skipBoundedInt5(128)` 批量保留 RNG 语义。
- `Int64::mul()` 已采用 24/24/16 位分肢运算；勿重复做同一替换。

## 实施切片

### S1：GenLayer 重叠采样的有界复用（本轮已实施）

文件范围：仅 `src/pocketmine/level/generator/gorigional/layer/GenLayer.php` 与 `tests/GenLayerReuseTest.php`。先量清同一层相邻区块请求中哪些坐标确实重复；只对确定重复且坐标结果独立、可复现的层做有界缓存。跨 `newEpoch()` 复用要保持种子/图层实例隔离，负坐标、矩形跨 tile 边界也必须正确。不得将所有层各自配置大缓存造成乘数级 PHP 数组内存。

定义完成：测试覆盖相邻/重叠与不重叠请求、反向请求顺序、负坐标、epoch/多个世界 seed 隔离、淘汰后重算一致；报告 hit/miss 和缓存上界。若实现需要猜测坐标局部独立性，或离线基准无净收益，应保留诊断和基准结论，不合并无证据的缓存。

### S2：按证据再选下一项（此阶段不并行改动）

`OctavesNoise` / `ImprovedNoise` 的噪声区域重叠、surface 列循环、cave/ravine 扫描等目前仅作候选。先按单阶段/profile 确认重复计算与稳定收益，再各自独立立项，不能同一阶段同时改随机数算法和输出分辨率。

### S3：吞吐与队列验证（只读配置/独立压测）

记录目标机器 CPU/核心数、`settings.async-workers`、`chunk-generation.queue-size`、`chunk-generation.population-queue-size`、provider、加载/填充比例、任务完成数与积压。调队列不能冒充单任务算法加速；不在这轮盲改配置。

## 验证计划

- 正确性/回归：`php73 tests/run-tests.php`；测试要求直接比较原始结果与缓存结果；PHP 7.3 语法。
- 语法：对每个改动文件执行 `php73 -l <file>`；`git diff --check`。
- 生成 A/B：用 `php73 tools/bench_core_worldgen.php <源码树> 2`，同顺序多进程交替旧/新版本；至少 3 轮。比较各 stage ms、PHP heap/allocator peak、中心/邻居的 fastBinary 哈希。
- 热点定位：仅在需要时用本机已有 XHProf 临时扩展；profile 不参与实时时间对比，不安装/全局启用扩展。
- 评审：重点审缓存隔离、淘汰、负坐标、并行 worker 生命周期、数组内存上界、确定性输出。不要更改玩家加载队列或世界配置来掩盖生成慢。

## 文件级任务与并行切片

- 本次只开 S1 一个实现 slice，由单个实现 agent 负责 GenLayer 和它自己的新测试，文件无重叠；主 agent 独立负责 benchmark、全量测试和 review。
- S2、S3 暂不分配，待 S1 测量和真实服务器 workload 提供证据后另开任务。

## 限制与范围

- PHP 7.3/7.4；禁止 PHP 8 语法。零依赖测试，不启动 PocketMine server 测单元行为。
- 旧分支固定输出哈希先作为精确等价门槛；本轮用户表示地形“差不多”即可，但未授权通过降精度来换速，故先不引入地形差异。
- 本任务不修改世界文件、配置模板、异步 worker 数、队列限制、区块传输、洞穴/峡谷密度或可见地形算法。

## 当前状态与限制

- 当前分支：`perf/core-optimization`，已包含前次性能实现 `b5dd91c`。
- 本机基准的单个普通 worker 样本低于目标 20–40 区块/秒；有多 worker，但必须实测全队列完成率才能判断目标。
- 待证实：不同 worker 调度下的持续负载命中率、目标服务器硬件/CPU、磁盘和网络是否限制吞吐；没有用户服务器场景快照可重放。
- todo checklist 以本文 R1–R5 和 S1 定义为准。

## Blockers

开始时无代码执行 blocker。目标真实服务器的硬件与持续队列吞吐没有数据，不能验收“20–40 区块/秒”这一端到端目标；记录为后续实测限制，不阻止验证本地缓存 slice。

## Acceptance

### R1：输出保持一致 — PASS

- `php73 tests/run-tests.php` 包含 `GenLayerReuseTest` 的参考路径差分用例：多 seed、负坐标、重叠/邻接/错序矩形、epoch 失效、跨世界实例隔离、Voronoi 未覆盖边缘及候选淘汰后重复查询，最终 **1206/1206 passed**。
- `same_epoch_contained_rect_reuses_exact_slice` 明确同一 epoch 先查询安全 16×16 父矩形，再查询 5×4 子矩形，断言触发 containment hit 且逐格等于旧路径；独立审查另验证 900 格父矩形的子区域切取。
- 命令：`php73 tools/bench_core_worldgen.php <源码树> 2`。基准 payload 覆盖中心与邻区块 fastBinary 及延迟 tile 数据；最终候选缓存上界版本的三次交替运行中，全部配对 full SHA-256 相同：

| seed / 坐标 | SHA-256（旧 = 新） |
| --- | --- |
| `0 (0,0)` | `e9574d2358eba13b5597609c47cf595fa1d6b2083e502ef9dc4315e8ac8a9b57` |
| `0 (-1,0)` | `c764e81c09ad451cf9eab8f0a63839fd3c7e56773659c161fdc2a5e83c0797d5` |
| `12345 (-11,7)` | `2bc4f2f1c5a7279d917a69dcb46ed6022ccd28212302164af38a36ed13ca96c9` |
| `12345 (-1,-1)`, 8 empty neighbors | `9affcd80ed46acfbe616b43c1792ea4a784ce184f66c308041ade847e4807529` |

### R2：缓存上界 — PASS

- `GenLayer::REUSE_RECT_LIMIT = 512` 格、`REUSE_MEMO_RECTS_LIMIT = 64` 个候选矩形/层；最近跨 epoch 矩形在 `newEpoch()` 后可用于相邻矩形增量复用，在 `initWorldGenSeed()` 时清空。epoch 内精确矩形 memo 在 epoch 切换时清空。
- `GenLayerReuseTest::memo_rect_candidates_are_bounded` 连续发出 80 个不相交请求，断言候选矩形数停在 64、每次结果均与不复用参考数据逐项一致；`memo_rect_eviction_keeps_exact_memo` 断言候选淘汰不会破坏精确 memo。
- `GenLayerReuseTest::retained_cache_is_bounded` 检查跨 epoch 最近缓存按图层总数有界；`oversized_rect_not_retained_cross_epoch` 检查超过格数上限的矩形不会进入跨 epoch 的 `lastRect`。
- epoch 内候选列表以条目数（64）限制；候选可能引用较大的结果数组，但这些数组本来已由精确 `$memo` 持有。`REUSE_RECT_LIMIT=512` 只约束跨 epoch 保留的 `lastRect`，不是所有 epoch 内结果数组的格数上限。

### R3：语法及全量回归 — PASS

```text
$ php73 -l src/pocketmine/level/generator/gorigional/layer/GenLayer.php
No syntax errors detected in src/pocketmine/level/generator/gorigional/layer/GenLayer.php
$ php73 -l tests/GenLayerReuseTest.php
No syntax errors detected in tests/GenLayerReuseTest.php
$ php73 tests/run-tests.php
1206/1206 passed
$ git diff --check
(无输出，退出码 0)
```

### R4：交替 A/B 基准 — PASS（离线 worker 范围内）

基线源码取自实现前 HEAD，命令为 `php73 tools/bench_core_worldgen.php <源码树> 2`，缓存候选上界最终确定后，旧/新三个独立进程交替执行。每个进程处理相同四个固定 seed/坐标（每个两次），不加载 XHProf。下表耗时是每进程八个 task 的平均值；取三次进程均值的中位数：

| 指标 | 旧代码 | 复用代码 |
| --- | ---: | ---: |
| 三次进程 mean 中位数 | 613.422 ms | 470.921 ms |
| 三次进程 mean | 607.935 / 615.794 / 613.422 ms | 470.921 / 472.510 / 467.958 ms |
| PHP heap peak | 24,835,568 B | 24,178,136 B |
| PHP allocator peak | 27,267,072 B | 27,267,072 B |

中位数单任务 worker 测量减少约 **23.23%**。峰值是这次 CLI 进程的 PHP 内存值，不是服务器 RSS；基准的一项场景预载了 8 个空邻居，这些邻居也会被生成，因此整体 mean 不能当成一般区块耗时或块/秒。固定邻居场景也不是玩家真实跑图负载。

### R5：目标服务器 20–40 chunks/s — NOT VERIFIED

目前没有目标服务器硬件/配置和可重放的持续请求负载。本地串行 worker benchmark 的速度不满足 25–50ms/task，且不包含多个 worker 的排队效率、主线程 chunk 回调、存储和玩家加载竞争。**本轮没有证明也不声称达到 20–40 区块/秒。**后续在目标实例连续压入生成队列时记录窗口完成数、队列长度、generation/population 比例、异步 worker 数和主线程 `generateChunkCallback` 时长，并在相同机器/配置比较。

## Summary

- 新增有界 GenLayer 结果复用：跨 epoch 复用同一图层相邻且对齐查询的重叠条带；epoch 内从既有矩形提取子矩形。候选缓存被淘汰只影响复用命中，不影响结果；没有降低噪声精度、地形层数或自然特征密度。
- epoch 内候选矩形条目限制为 64，但不单独限制其结果数组的面积；这些结果数组同时由旧有精确 epoch memo 持有，epoch 切换会清除。跨 epoch 的额外缓存才有 512 格/层上限。关闭诊断复用开关会停用包含/相邻复用，但不清空也不绕过精确 epoch memo。
- 主 agent 独立运行 PHP 7.3 全套测试（最终 **1206/1206**）、语法检查、diff 检查和交替 worker A/B；独立审查 PASS，差分测试及固定生成 payload 哈希一致，最终复核的 A/B worker 均值中位数下降约 23.23%。
- 风险/未完成项：优化针对 GenLayer 查询，不能推导整服的持续地形吞吐；目标机 20–40 chunks/s 尚未验证。还需真实目标服务器的 CPU/worker/队列/provider 配置与稳定探索负载。噪声、洞穴、装饰和队列调优保留为后续 profile 决策，不在本轮盲改。
