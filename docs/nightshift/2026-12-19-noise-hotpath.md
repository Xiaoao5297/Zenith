# 地形噪声热路径优化

## Objective

在不改变固定种子地形数据的前提下，验证并尝试优化高度图三维 Perlin 噪声计算。上一轮 49 个热态区块剖析中，terrain 为 36.94 ms，其中 heightmap/noise 为 21.31 ms；biome-surface 为 34.80 ms、caves 为 21.06 ms。先处理最高可控热路径，若完整区块无稳定收益则不保留代码。

## Acceptance

- [x] A1：`ImprovedNoise::populateNoiseArray()` 优化前后的直接噪声样本逐元素完全相等；负坐标、偏移坐标及多 octave 样本均覆盖。
- [x] A2：固定世界 seed 与区块坐标的完整输出 SHA-256 与 `d71cb76336587bd54acc7884b26f5bc06c507553` 一致。
- [x] A3：基线与候选交替测量至少 3 轮，所有成对 payload SHA-256 相同；候选 warm `generate` 中位数降低至少 3% 或 `terrain` 阶段中位数降低至少 5%。本轮 task-level 总耗时未显示稳定 3% 改善，故用同一 timing API 对 49 个热态区块做了四轮 `terrain` 阶段 A/B，候选中位数降低 7.02%，通过预先设定的替代门槛。
- [x] A4：PHP 7.3 所有修改文件 lint 通过、`php73 tests/run-tests.php` 全绿、`git diff --check` 通过。
- [x] A5：A1–A4 全通过；实现提交已正常推送 `perf/core-optimization`，远端分支 SHA 已与本地 HEAD 核对一致。

## Phase 0 findings and constraints

- 当前 HEAD/远端为 `d71cb76336587bd54acc7884b26f5bc06c507553`；已归档的 `.git/rng-skip-baseline` 来自该 HEAD，可作官方 benchmark 对照。
- PHP 运行时为 `php73` 7.3.33；不得使用 PHP 8 语法。仓库全量离线测试命令 `php73 tests/run-tests.php`，此前为 1240/1240。
- 没有 XHProf/Tideways/Xdebug。使用生成器内建 stage timing 作热点排序，使用固定同步 worker A/B 作为实际优化门槛；该基准不表示线上持续 chunks/s。
- `Gorigional::generateHeightmap()` 对 5×5×17 噪声样本计算 16/16/8 octave 三个 3D 噪声场；`ImprovedNoise::populateNoiseArray()` 的 3D 路径在 x/z 外循环里重复计算同一组 y 坐标的 floor、fade 和 permutation index。
- 用户工作区还有无关的既存未跟踪目录/文件：`.opencode/skills/frontend-slides/`、`HANDOFF.md`、`docs/incore/`、`index.html`、`tools/bench_chunk.php`；必须保持原样，不纳入提交。
- 现有 generator A6 历史记录文档有旧提交号，本切片不改写旧审计记录。

## Task scope

1. `src/pocketmine/level/generator/gorigional/noise/ImprovedNoise.php`：对 3D noise path 预计算每个 y 采样的独立中间量，复用在每个 x/z 格点；不改变运算顺序/加法顺序、permutation 选择或输出布局。
2. `tests/ImprovedNoiseHotPathTest.php`：新增直接样本与固定结果回归测试，符合测试 `public static function run() : array` 约定，并自主 require 源文件。
3. 本文：记录候选、命令、逐项验收、是否保留改动和提交摘要。

## Work slices

- 单一实现 slice：一个 `impl` 负责 `ImprovedNoise.php` 与 `tests/ImprovedNoiseHotPathTest.php`；不得编辑 benchmark、其它生成器、计划文档，也不得暂存/提交。
- 主 agent 独立维护本文、生成基线/候选交替 benchmark 并检查范围。
- 通过实现初验后，平行启动一位 correctness/scope reviewer 和一位 full-test reviewer，复核时不修改代码。

## Verification

- 定向：`php73 -r 'require "tests/ImprovedNoiseHotPathTest.php"; foreach(ImprovedNoiseHotPathTest::run() as [$n,$ok,$detail]){echo ($ok ? "PASS " : "FAIL ").$n." ".$detail.PHP_EOL; if(!$ok) $bad=true;} exit(!empty($bad) ? 1 : 0);'`
- 全量：`php73 tests/run-tests.php`，期望输出末行为 `N/N passed` 且退出码 0。
- lint：`php73 -l src/pocketmine/level/generator/gorigional/noise/ImprovedNoise.php` 与新增测试。
- A/B：完整 worker payload 用 `php73 tools/bench_core_worldgen.php <root> 2` 对比基线 `.git/rng-skip-baseline` 与候选，交替运行；阶段门槛用同样两个源码根目录、同 seed/7×7 区块网格、`Gorigional::setTimingEnabled(true)` 记录每块 `terrain` 耗时，至少 3 轮交替并比较中位数及方块 hash。Timing 仅用于局部阶段排序/对照，不代表线上持续吞吐。
- 检查：`git diff --check`；提交前 staged name-only 必须只含上列 2 个 PHP 文件及本文。

## Out of scope

- 不改地形噪声 octave 数、精度、随机流、 biome 表面规则、方块细节、洞穴密度、结构概率或 worker/队列配置。
- 不从局部微基准外推服务端吞吐；不安装 profiler。
- 不触碰无关未跟踪文件或历史提交。

## Blockers

开始时无 blocker。若固定输出变化或完整区块收益未达门槛，则回滚候选并在验收记录中注明，作为有证据的 no-go 结论。

## Acceptance results

- A1：定向测试 `php73 -r 'require "tests/ImprovedNoiseHotPathTest.php"; ...'` 为 **12/12 PASS**。独立审查还以基线 `d71cb76` 对候选比较 255 个输入案例、32,354 个输出值，逐值完全相同。
- A2：官方 worker A/B 的四种场景 payload（含完整区块与 deferred 数据）SHA-256 全部一致：`e9574d2358eba13b5597609c47cf595fa1d6b2083e502ef9dc4315e8ac8a9b57`、`c764e81c09ad451cf9eab8f0a63839fd3c7e56773659c161fdc2a5e83c0797d5`、`2bc4f2f1c5a7279d917a69dcb46ed6022ccd28212302164af38a36ed13ca96c9`、`9affcd80ed46acfbe616b43c1792ea4a784ce184f66c308041ade847e4807529`。阶段 A/B 的 5×5 中心区块 block bytes hash 每次均为 `43ffb89b650c225da3609d89b2ce21353e0816700ffca8430a5c068721e4f972`。
- A3：基线/候选四轮交替，seed 12345，热态 7×7 区块，每轮 49 个记录取阶段中位数。`terrain`：基线 `[33.144, 33.152, 33.492, 33.043] ms`，候选 `[30.417, 30.871, 30.962, 30.768] ms`；合并中位数 33.148 → 30.820 ms，**-7.02%**。其中 `heightmap/noise` 为 20.669 → 18.069 ms，**-12.58%**。`generate TOTAL` 为 94.655 → 92.760 ms（-2.00%）。官方 worker 端到端对照波动较大且未稳定达到 3% 门槛；保留与否只依据预先设置的 `terrain >=5%` 阶段门槛，不外推成服务端整体吞吐提升。
- A4：`php73 -l src/pocketmine/level/generator/gorigional/noise/ImprovedNoise.php` 与 `php73 -l tests/ImprovedNoiseHotPathTest.php` 均无语法错误；`php73 tests/run-tests.php` 输出 **1252/1252 passed**；`git diff --check` 无输出且退出码为 0。
- A5：精确暂存并提交 3 个相关路径，`git diff --cached --check` 通过；实现提交 `c944d1784b42c64ca3851527eb4dfc64d2991117` 已由 `git push origin perf/core-optimization` 正常推送。随后 `git rev-parse HEAD` 与 `git ls-remote --exit-code origin refs/heads/perf/core-optimization` 均输出 `c944d1784b42c64ca3851527eb4dfc64d2991117`。该验收记录作为后续文档提交补入，避免提交自引用 SHA。

## Summary

当前候选仅把 3D Perlin 噪声中每个 Y 采样点的 floor/fade/permutation 中间量从每个 X/Z 单元重复计算改为每个 Y 计算一次；插值和累计顺序保持不变。逐位输出回归通过，热态 `terrain` 阶段四轮中位数改善 7.02%，故按预设阶段门槛保留候选。官方 worker 总耗时改善未达稳定门槛，不能据此宣称生产服持续生成吞吐提升。实现已在 `c944d1784b42c64ca3851527eb4dfc64d2991117`，本计划的验收补记随后提交；无需用户手动操作。
