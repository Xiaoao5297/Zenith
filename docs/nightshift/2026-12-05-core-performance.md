# Zenith 核心性能优化执行记录 · 2026-12-05

## 目标与验收标准

- [x] A1：减少 AI 方块查询分配，保持原碰撞、危险方块、加载和缓存语义；测试整数/Vector3 查询一致性、负坐标、边界、更新和动态形状。
- [x] A2：减少 A* 内重复工作，保持寻路预算、重算约定、部分路径和已有 AI 行为；导航离线用例全过，有实验数据或查询次数证明。
- [x] A3：延迟刷怪笼处理避免逐格调用；覆盖无标记、普通刷怪笼、多个标记、边界和标记重置；保留旧格式与处理顺序。
- [x] A4：减少部分方块站立恢复的查询成本，不更改物理判定；已有半砖、楼梯、击退和恢复测试保持通过。
- [x] A5：优化生成 worker 中有证据的工作量；针对固定种子、负坐标和区块边界，同一入口比较生成/装饰和高度图、天光、序列化输出；关闭分析器比较耗时和 PHP 分配器峰值。
- [x] A6：主 agent 执行 `php73 -l` 检查所有新增/修改 PHP、`php73 tests/run-tests.php`、`git diff --check`；测试通过且基线用例不少于 1082。
- [x] A7：尝试同配置整服复测，分别报告 AI/区块回调/内存与网络；缺少原场景回放时记录无法比较的指标，不拿离线基准替代、也不凭预估改网络和全局缓存。

## 现状与约束

- branch `feat/incore-port`，基线 `438a082`，`php73 tests/run-tests.php`：1082/1082。无独立构建步骤。遵从 `AGENTS.md` 与 `docs/code-style.md`，不安装、重编译或全局启用 PHP 扩展。已有未跟踪文件（含 `tools/bench_chunk.php`）不动。
- 三份主线程 XHProf 数据表见核心路线图：AI 方块查询主要热点，跑图刷怪笼处理 65,536 次 `getBlockId`，862.3ms 为两次调用的累计 inclusive profile 值；不代表每区块真实延迟。生成 worker 要独立测量。
- `getBlockIdAt()` 会加载区块并掩码 Y，不能替代旧 AI 查询；不要按 ID/meta 缓存世界相关碰撞形状。不能仅按 tick 缓存部分方块恢复结果。
- 生成器群系复用/暖群系跳过/部分 worker 计时与天光批写已在基线出现，不算本轮新增。禁止为追求数值而更改 RNG、碰撞、寻路预算、区块参数或游戏内容。
- 所有子 agent 显式用国产 `myrelay/deepseek-v4.1-flash`；主 agent 独立测试，子 agent 测试不能代替验收。无 todo 工具，以上勾选框跟踪交付。

## 文件范围与并行切片

| 切片 | 独占写入文件 | 完成定义 |
| --- | --- | --- |
| AI 查询与列扫描 | `src/pocketmine/level/Level.php`、`src/pocketmine/entity/ai/navigation/NodeEvaluator.php`、`tests/CoreBlockLookupPerformanceTest.php` | A1/A3 源码等价与回归；热路径移除 Vector3 构造及 floor；列扫描保留逐格兜底 |
| 寻路 | `src/pocketmine/entity/ai/navigation/PathNavigate.php`、`src/pocketmine/entity/ai/behavior/StrollBehavior.php`、`tests/PathSearchPerformanceTest.php` | A2 局部缓存/重复查询优化；证明比较结果与行为不变 |
| 实体支撑 | `src/pocketmine/entity/Entity.php`、`tests/PartialBlockSupportPerformanceTest.php` | A4 局部等价优化；初次实现独立，复修使用 `Level::getBlockAt()` 的固定接口，兼容自定义 Level |
| 生成器 | `src/pocketmine/level/generator/gorigional/object/ChunkManagerAdapter.php`、`src/pocketmine/level/generator/gorigional/structure/GeneratorWorld.php`、`src/pocketmine/level/generator/gorigional/Gorigional.php`、`tests/GeneratorAdapterPerformanceTest.php` | A5 优先验证装饰热路径，跨区块和真实地形输出等价，缓存生命周期不超过有效区块映射 |
| 生成种子运算 | `src/pocketmine/level/generator/gorigional/layer/GenLayer.php`、`src/pocketmine/level/generator/gorigional/Int64.php`、`tests/GenLayerSeedPerformanceTest.php` | A5：离线 worker XHProf 发现 `mixSeed`/`Int64::mul` 是前两位 self 热点；只做模 2⁶⁴ 等价优化，保留金样/随机种子序列 |
| 主 agent | 本文、`docs/性能优化计划-2026-12-05.md`、`tools/bench_core_worldgen.php`、`tools/bench_core_hotpaths.php` | 校准路线图；对照基准；全量 lint/test、范围审查、证据和交接 |

## 验证计划

1. 各切片执行每个修改 PHP 文件的 `php73 -l <file>`、`setopt pipefail; php73 tests/run-tests.php | tail -8` 与 `git diff --check`，提供真实输出。
2. 独立审查加载、Y/负坐标、覆盖/缓存、刷怪笼兼容、移动边界与生成器副作用；主 agent 重跑全部检查。
3. `php73 tools/bench_core_worldgen.php <源码树>` 以同一工具分别跑 `438a082` 与工作区，比较固定种子 SHA-256、工作负载与无扩展计时；基准不计入整服验收。
4. 逐条执行整服复测可行性确认；仅在有可重放场景时，对静止、跑图、正常生存分别对照 XHProf 调用数、不开分析器的 tick 与内存；记录实测范围及人工验证项。
5. `php73 tools/bench_core_hotpaths.php <源码树> <重复次数>` 使用真实 Level 和 McRegion 区块、固定路线（含负坐标、半砖、水、障碍物）与无标记/普通刷怪笼区块对照 A1/A2/A3；路径 SHA-256 和普通刷怪笼 meta 应一致，分别报告不带分析器耗时。

## 不在范围

新增协议/玩法、重写 A*、全局重配扩展、无证据的网络重写、安装依赖。

## Blockers

- 整服实际场景 A/B：仓库没有客户端轨迹或回放脚本，旧 XHProf 文件只有采样数据。静止、匀速跑图、正常生存三组需要用匹配世界快照、配置、客户端操作和采样设置重新采集；30 分钟内存曲线、整服 tick 延迟、网络吞吐及真人交互效果尚无验收数据。空服启动仅是冒烟测试。

## Acceptance

- **A1**：`CoreBlockLookupPerformanceTest` 26 项通过。`integer_path_matches_vector`、`negative_integer_path`、`cache_invalidated_on_update`、`evaluator_real_path_dynamic` 均 PASS。代码保留 `Vector3::floor()` 虚调用、查询已加载区块、缓存同一对象，不用 ID/meta 替代碰撞形状。
- **A2**：`PathSearchPerformanceTest` 20 项通过；平地 `findGroundY` 37→27，斜向 82→46、`getCost` 38→29。绕墙、部分路径、两次搜索间更新以及低 PHP precision 的分数高度仍按原语义；不改行为层或重算节流。
- **A3**：标准列无刷怪笼时每区块 256 次列读、0 次逐格 ID 读（旧版 32,768 次）；含两个候选列的测试为 256 次列读、两个候选列逐格读取、两次 meta 读。边界、短列/非字符串兜底、McRegion / LevelDB / Anvil 的回归通过。
- **A4**：`PartialBlockSupportPerformanceTest` 33 项通过，432 个参考点无差异；保留覆盖 `getBlock()` 的 Level 子类以及缓存优先于 Y 边界的行为。套件覆盖半砖、楼梯和击退。边界审查另用真实 Level 的交叠支撑面验证优化分支，新旧均返回 y=64；该单独探针未纳入套件。不声称单独的整服提速。
- **A5**：`GeneratorAdapterPerformanceTest` 14 项和 `GenLayerSeedPerformanceTest` 9 项通过。审查后新增两例：短列但 y=120 非空会走旧逐格读取，256 字节列的快路径也不读取 y>127。独立审查用 Python 大整数交叉比较 5121 对有符号运算，`Int64::mul()` 模 2⁶⁴ 结果零差异。实际 `PopulationTask::onRun()` 离线执行的区块/延迟数据 SHA-256 一致，耗时和峰值见下表。缓存只在用到的阶段打开；跨 worker 任务不保留旧引用。
- **A6**：主 agent 在修复后重跑 `php73 tests/run-tests.php` → **1184/1184，exit=0**（基线 1082，新增 102 项）；15 个新增/修改 PHP `php73 -l` 均为 `No syntax errors detected`；`git diff --check` exit=0；新增文件另查行尾空白，未发现。独立边界审查在最终版重跑同为 1184/1184，无阻塞发现。
- **A7**：使用暂时加载的既有 XHProf 扩展，原版与优化版以相同种子和配置分别在隔离的 `127.0.0.1:29132` 启动，均有 `Done`，均采到 tick 22/43/64/85 的 4 份样本并写入报告。没有玩家，不能验证原场景的 AI / 区块回调 / 网络与内存收益；没有据此更改网络或全局缓存策略。

### AI 与回调的离线测量

命令：`php73 tools/bench_core_hotpaths.php <源码树> 200`，基线是 `git archive 438a082 src`，优化版用当前源码。两份源码各跑 3 个独立 PHP 进程，交替顺序 `旧 新 新 旧 旧 新`，不开 XHProf。每次 800 条路径、400 次扫描（无刷怪笼和普通刷怪笼各半），下表取三次中位数。

| 固定工作负载 | 旧 | 新 |
| --- | ---: | ---: |
| 800 条路径 | 5628.375 ms | 3704.464 ms |
| 400 次刷怪笼扫描 | 2676.503 ms | 68.927 ms |
| PHP 堆峰值 | 15,879,040 B | 15,870,432 B |

两边的路径 SHA-256 均为 `d569a8b22f0fc58a954ad794e5efe4e288b106c7613d2ae23524b1417efab26e`，普通刷怪笼 meta 均为 0。分别约减少 34% 和 97% 的离线执行时间，不代表整服 tick 或 RSS 变化。

### 生成 worker 的离线测量

命令：`php73 tools/bench_core_worldgen.php <源码树> 2`，交替运行顺序同上。每个版本 3 个独立进程、共 24 个任务；每任务同步执行真实 `PopulationTask::onRun()`，覆盖生成、装饰、光照和序列化，不计线程调度或网络。表中取三次进程结果的中位数。

| 指标 | 旧 | 新 |
| --- | ---: | ---: |
| 平均每任务耗时 | 758.106 ms | 613.825 ms |
| PHP 堆峰值 | 24,812,776 B | 24,805,080 B |
| PHP 分配器峰值 | 27,267,072 B | 27,267,072 B |

耗时约减少 19.0%。每个进程前后 8/8 个任务输出一致，包括中心和涉及的邻区块 fast binary（方块、meta、群系、高度图、天光、方块光等）及延迟结构数据：

| 种子与坐标 | SHA-256（原版 = 优化版） |
| --- | --- |
| `0 (0,0)` | `e9574d2358eba13b5597609c47cf595fa1d6b2083e502ef9dc4315e8ac8a9b57` |
| `0 (-1,0)` | `c764e81c09ad451cf9eab8f0a63839fd3c7e56773659c161fdc2a5e83c0797d5` |
| `12345 (-11,7)` | `2bc4f2f1c5a7279d917a69dcb46ed6022ccd28212302164af38a36ed13ca96c9` |
| `12345 (-1,-1)`，8 邻区块预载 | `9affcd80ed46acfbe616b43c1792ea4a784ce184f66c308041ade847e4807529` |

另外单独临时加载 XHProf（`tools/bench_core_worldgen.php <源码树> 1 --xhprof`）。第一个任务的 `GenLayer::mixSeed → Int64::mul` 调用数两边都是 365,656，采样累计边耗时 464.7→143.9 ms；这只用于定位种子整数运算内部的改善，不用于计算未分析的提速。

## Summary

- AI 去掉了整数坐标查询的临时向量和取整，A* 在单次搜索内复用地面和通行代价；不缩减搜索范围，也不改变重算节流。部分方块支撑只减少冗余工作，不更改碰撞判定。
- 刷怪笼回调查候选列，仍按原顺序处理标记；生成器反扫真实列、限定区块缓存寿命，并减少种子乘法的整数运算。异常列使用原查询路径；固定种子输出在测试样本中一致。
- 主 agent 在子 agent 完成后独立运行全量 PHP 7.3.33 测试、语法检查及交替 A/B 基准。离线路径、结构回调、生成 worker 分别约少用 34%、97%、19% 时间；PHP 分配器峰值未下降。本轮改动交付到独立分支 `perf/core-optimization`。
- 仍需用匹配世界快照和客户端操作重采三份整服场景，再验证长跑内存、网络、真实 tick 和游戏内观感。没有据空服或离线数据调整网络、全局缓存或宣称整服内存下降。
