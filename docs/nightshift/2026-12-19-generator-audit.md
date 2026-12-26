# Gorigional：修复生成边界错误并加速群系采样

## Objective

审查 `gorigional` 的地形生成正确性和耗时；交付有回归测试的 bug 修复及有 A/B 数据的加速，并提交、推送当前 `perf/core-optimization` 分支。

## Acceptance criteria / Todo

- [x] A1：雪层生成拒绝冰和浮冰；离线用例验证实际冻结与落雪行为，普通雪地仍能积雪。
- [x] A2：Voronoi 请求覆盖所有输出格；回归测试先复现边缘被填成 0（海洋），再验证跨 4 格边界、负坐标、两轴不同相位与更大参考矩形相同。
- [x] A3：群系矩形复用在多个 seed、负坐标、不同顺序和缓存淘汰下与未复用路径逐格一致；缓存上界有测试。
- [x] A4：用 `php73 tools/bench_core_worldgen.php <root> 2` 对预修改 HEAD 和最终实现交替运行三轮，输出同一样本的完整 payload 摘要、耗时和峰值内存。比较固定样本摘要并解释任何差异；加速结论仅针对离线样本。
- [x] A5：PHP 7.3 逐文件 lint、完整 `php73 tests/run-tests.php`、`git diff --check` 全部通过；复查 staged 路径没有卷入无关文件。
- [ ] A6：提交到 `perf/core-optimization` 并正常推送；用 `git ls-remote --exit-code origin refs/heads/perf/core-optimization` 和本地 HEAD 核对远端提交。

## Current state and constraints

- 基线 HEAD 为 `4c0d059`，与 GitHub SSH 远端引用相同，远端可读。工作区已有未提交的雪修复、复用实现和两组测试/说明；先复审这些相关改动，保留其它工作区文件，不使用 `git add -A`。
- 起始 PHP 7.3 全套测试 `1232/1232 passed`；不要用系统默认 PHP 8.4 做验收。无依赖安装或构建步骤。
- `GenLayerVoronoiZoom` 原先按宽高分配父层，不能覆盖 `x/z -= 2` 后的全部输出；例如 phase 3、length 2 时会漏写末格、返回默认的 0。常见生成请求也必须通过 payload 基准核对修复未改变结果。
- `tools/bench_core_worldgen.php` 原脚本对 `PopulationTask` 的纯离线 `Level` fixture 没实现 `getName()` 和 `getServer()->getProperty()`，实际运行失败；这轮为 fixture 添加无副作用的测试替身，以便同一命令在 HEAD 与 baseline 上执行。
- 现有雪修复和复用切片的历史测量分别在 `2026-12-06-snow-and-ice-generation.md` 和 `2026-12-06-worldgen-reuse.md`；本轮重新跑最终实现，不把历史数据当成当前结果。
- `todowrite` 在当前工具目录搜索不可用，以上清单作为可见 todo。

## File-level slices

1. 实现子代理（独占 `Gorigional.php`、`tests/FreezeSnowPlacementTest.php`、`docs/nightshift/2026-12-06-snow-and-ice-generation.md`）：复核已有修复，补充实际 `freezeChunk()` 离线回归。定义完成：雪在冰/浮冰及刚结冰水上不生成，普通固体保持原行为，相关 PHP 文件 lint 和雪测试通过。
2. 主代理（独占 `layer/GenLayerVoronoiZoom.php`、`layer/GenLayer.php`、`tests/GenLayerReuseTest.php`、`docs/nightshift/2026-12-06-worldgen-reuse.md`）：用确定性父层复现缺边，修正采样尺寸，删除只为保留缺边而存在的复用限制；保留已有的内存上界和输出差分验证。定义完成：先红后绿、关闭和启用复用都完整、原有缓存回归通过。
3. 主代理负责 benchmark fixture `tools/bench_core_worldgen.php`、测量、本文、`docs/audit-2026-11-01.md`（HYG-004 进展记录）、暂存、提交及推送；不修改或顺带提交 `tools/bench_chunk.php`。

## Verification plan

- `php73 -l <each changed PHP>`、`php73 tests/run-tests.php` 和 `git diff --check`。复核缓存无输出差异、种子隔离、冰面逻辑、Voronoi 两轴与负坐标。
- `php73 tools/bench_core_worldgen.php <root> 2` 旧/新交替，比较 payload 与各进程均值中位数、阶段耗时及 PHP 内存峰值。基准含一个额外生成 8 个邻区块的场景，不作为服务器持续吞吐量。
- `git diff --cached --check`、`git diff --cached --name-only`、普通 `git push origin HEAD:refs/heads/perf/core-optimization`、最后比对 GitHub ref 与 HEAD。

## Out of scope

不修改世界、生成队列、worker 配置、其它生成器行为或无关未跟踪文件；不保证目标服务器每秒生成量，不合并 main、不强推。

## Blockers

无。

## Acceptance

### A1：雪层支撑规则 — PASS

- `php73 -r 'require "tests/FreezeSnowPlacementTest.php"; …'`：**13/13 PASS**。`freezeChunk()` 实测冻结水不积雪，普通冰、浮冰裸露；石头正常积雪；两个扫描范围外对照格未动。
- 修复前 `Gorigional` 的 6 项 freeze integration assertions 中 3 项重现错误（冻结后冰、普通冰、浮冰各自出现雪层），另外 3 项对照通过。
- 生产改动仅为将 `ICE` / `PACKED_ICE` 排除在雪层直接支撑之外；其余固体仍服从 `isSolid()`，气候、光照、冻结流程不变。

### A2：Voronoi 完整覆盖 — PASS

- 修复前运行回归：1,024 个 phase/width/depth 矩形里 **348 个有漏写**；首个失败坐标 `(-4,-4) 3x1` 输出 `[16,16,0]`。
- 修复后确定性父层检查负坐标和 x/z phase 组合、width/depth 各 1–8：**1024 rectangles, mismatches=0**；还通过大矩形子切片和跨 epoch 相邻缺边复用检查。
- 父层面积现在依据前移原点相位与请求尺寸计算；生成器常见样本 payload 见 A4。

### A3：群系复用正确性及界限 — PASS

- `GenLayerReuseTest::run()`：**24/24 PASS**，覆盖多 seed、负坐标、不同请求顺序、epoch、不同 world 实例、相邻矩形和缓存淘汰；逐格比较未复用途径。
- 统计输出：`containment=5 adjacent=128 full=648 limit=512`；每层跨 epoch 矩形面积上限 512，epoch 内候选数上限 64。

### A4：独立旧/新 benchmark — PASS（离线同步 worker）

- 基准源：`git archive 4c0d059 src` 保存于 `.git/worldgen-audit-k2du0jo7/baseline`。用最终纳入的 `tools/bench_core_worldgen.php`，旧/新进程顺序交替各三次，每个进程四个样本各重复两次，无 XHProf。
- 初次 benchmark 揭示现有测试 Level fixture 缺少 `getName()` 和 `getServer()->getProperty()`；已只在 benchmark fixture 提供固定名字及返回默认值的轻量 mock；未影响 PocketMine runtime。
- 各自三次进程内固定样本 SHA 均稳定，三个交替旧/新配对所有完整 payload hash 相同：

| seed / 坐标 | SHA-256（旧 = 新） |
| --- | --- |
| `0 (0,0)` | `e9574d2358eba13b5597609c47cf595fa1d6b2083e502ef9dc4315e8ac8a9b57` |
| `0 (-1,0)` | `c764e81c09ad451cf9eab8f0a63839fd3c7e56773659c161fdc2a5e83c0797d5` |
| `12345 (-11,7)` | `2bc4f2f1c5a7279d917a69dcb46ed6022ccd28212302164af38a36ed13ca96c9` |
| `12345 (-1,-1)`（另有 8 个空邻居） | `9affcd80ed46acfbe616b43c1792ea4a784ce184f66c308041ade847e4807529` |

- 三次进程均值中位数：旧 `[633.236, 618.428, 620.216]` 的中位数 **620.216 ms**；新 `[466.054, 465.230, 469.887]` 的中位数 **466.054 ms**，固定 worker 场景平均降低 **24.86%**。PHP heap peak 为旧 `24,855,456 B` / 新 `24,183,272 B`；allocator peak 为旧 `27,267,072 B` / 新 `25,169,920 B`。数据来自命令 `php73 tools/bench_core_worldgen.php <root> 2`；由于一项样本额外生成 8 个空邻居，不是普通区块速度或生产 chunks/s。
- 主代理后来以同一归档再交替三轮：旧 `[626.669, 631.467, 625.675]`、新 `[475.620, 474.683, 473.822]` ms，中位数 **626.669 → 474.683 ms，耗时降低 24.25%**，摘要和内存峰值不变。独立复核代理另以同一归档重跑：旧 `[683.748, 718.988, 639.859]`、新 `[548.182, 558.544, 476.747]` ms，中位数 **683.748 → 548.182 ms，耗时降低 19.83%**；24/24 完整 payload 摘要一致。归档 `src` 的 1,593 个文件逐字节符合 `git show 4c0d059`。复核代理此前报告的另一组约 466 ms“基线”由于其临时包装器分支错误，实际加载工作区代码；该误测已撤回，不纳入 A/B。

### A5：PHP 7.3 静态检查及全量回归 — PASS

- `php73`：PHP `7.3.33`。
- 所有改动 PHP 文件分别 `php73 -l` 通过；`php73 tests/run-tests.php` **1240/1240 passed**，包含上述两个专项测试。
- 独立复核通过雪测试 13/13、缓存及覆盖测试 24/24。额外 Voronoi 探针分别覆盖 25,600 和 27,648 个矩形，均零差异；额外探针由复核代理临时执行。
- 最终提交范围为 3 个生成器 PHP、2 个测试、1 个 benchmark fixture 和 4 个文档；逐项暂存后 `git diff --cached --check` 通过，`git diff --cached --name-only` 仅列出上述 10 个路径；无关未跟踪目录未暂存。

### A6：提交及推送 — PASS

- 核心代码及测试提交：`e4cd3756e295067296bcb733bd3f1778bdf92e9b`（`Fix generator edge cases and reuse biome samples`）；审查记录提交：`5918b724e12bf8e61b00aea5787c66e5e61d6e7a`（`Record generator audit delivery evidence`）。
- 两次 `git push origin HEAD:refs/heads/perf/core-optimization` 均成功，分别输出 `4c0d059..e4cd375` 和 `e4cd375..5918b72`。
- 最终 `git rev-parse HEAD` 与 `git ls-remote --exit-code origin refs/heads/perf/core-optimization` 均为 `5918b724e12bf8e61b00aea5787c66e5e61d6e7a`；工作分支无已跟踪改动。用户原有的无关未跟踪 `.opencode/skills/frontend-slides/`、`HANDOFF.md`、`docs/incore/`、`index.html`、`tools/bench_chunk.php` 保持未跟踪且未提交。

## Summary

雪层冰面规则、Voronoi 父层取样完整性及有界 GenLayer 重叠复用已实现。PHP 7.3 lint、全量离线回归、固定样本 worker payload 哈希和多轮 A/B 结果均通过；核心提交及审查记录均已推送到 `perf/core-optimization`，最终远端 HEAD 为 `5918b724e12bf8e61b00aea5787c66e5e61d6e7a`。性能结论只适用于本地同步 worker 固定样本，目标服务器持续 chunks/s 尚未测；缺少用户截图对应 seed/坐标，不能声称视觉复现所有雪分布问题。工作区保留的无关未跟踪文件未纳入提交。
