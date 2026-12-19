# 雪层与冰面生成规则修复

> 本文记录雪层修复切片及其验证。12 月 19 日已按用户的生成器审查要求将其纳入提交、推送范围，交付状态见 [生成器审查](2026-12-19-generator-audit.md)。

## Objective

修复冷生物群系区块填充时雪层错误落在刚冻结的冰面上的问题；不要借机重写温度/生物群系算法，也不要把正常冷热过渡区的自然斑驳直接当成 bug。

## Acceptance criteria

- [x] A1：雪层支撑判定明确拒绝 `ICE` 与 `PACKED_ICE`，普通可支撑方块继续通过；`FreezeSnowPlacementTest` 固定测试验证。
- [x] A2：离线运行实际 `freezeChunk()`，验证水变冰但不积雪、已有普通冰和浮冰都不积雪、石头正常积雪。
- [x] A3：改动只触及世界生成雪层支撑判断及对应测试，不改变 biome、温度、噪声、冰冻条件或区块扫描范围。
- [x] A4：改动 PHP 文件全部 `php73 -l` 通过；`php73 tests/run-tests.php` 全绿；`git diff --check` 通过。
- [x] A5：已有 timing JSONL 仅作耗时证据，不将它误说成 biome/block 证据。没有截图世界 seed/坐标，不声称已在同一地点复现覆盖不均。

## Phase 0 findings and constraints

- `Gorigional::freezeChunk()` 先按最高非空气方块高度冻结水，再检查其上一格是否落雪；`ChunkManagerAdapter::getHeight()` 返回最高非空气方块坐标，因此 top/ice/snow 的 y 偏移与 Java 1.7.10 的 `getHeight()-1`/`getHeight()`结构相符。
- 当前 `canSnowAt()` 仅检查下面方块非空气且 `Block::isSolid()`。本地 `Block::isSolid()` 默认 true；冰块 `ICE`/`PACKED_ICE` 因此被当作可放雪支撑。
- 只读 Java 1.7.10 reference：`ChunkProviderGenerate` 冻结最高水方块并在上方检查雪；`BlockSnow.canPlaceBlockAt()` 明确拒绝直接位于 ice 或 packed ice 上的雪层。这个规则足以解释截图中的冰面雪层异常，但不能据此判定其它稀疏雪纹都不正常。
- 用户的 timing JSONL 有 task 坐标、stage、耗时和内存，不含 biome ID 或方块写入记录；其中 `freeze/snow` 的耗时只能用于性能判断，不能证明雪层放置条件。
- PHP 7.3/7.4；不得使用 PHP 8 语法；不安装依赖，不重置工作树，不改世界配置/用户世界。
- 切片开始时已有 `GenLayer.php` 修改与相关/无关 untracked 文件；后续提交范围由 12 月 19 日生成器审查统一记录。

## File-level scope and tasks

1. `src/pocketmine/level/generator/gorigional/Gorigional.php`：只调整雪层下面方块的支持判断；保留现有空气、高度、温度、光照、冻结语义。
2. `tests/FreezeSnowPlacementTest.php`：离线检查候选支撑 ID，并用实际区块验证 `freezeChunk()` 的结冰、落雪和偏移扫描边界。
3. `docs/nightshift/2026-12-06-snow-and-ice-generation.md`：完成后填写 Acceptance 和 Summary。

## Parallel slices

该修复是单一 predicate 与其回归测试，文件间高度耦合；由主 agent 单片实施，不为并行而拆分。

## Verification plan

- `php73 -l src/pocketmine/level/generator/gorigional/Gorigional.php`
- `php73 -l tests/FreezeSnowPlacementTest.php`
- `php73 -r 'require "tests/FreezeSnowPlacementTest.php"; foreach(FreezeSnowPlacementTest::run() as [$n,$ok,$d]){echo ($ok ? "PASS " : "FAIL ").$n." ".$d.PHP_EOL; if(!$ok) $bad=true;} exit(!empty($bad) ? 1 : 0);'`
- `php73 tests/run-tests.php`（全量回归）
- `git diff --check`
- 审核 diff 确认未改冷热阈值、噪声、biome、冻结与填充调用顺序。

## Out of scope

- 改变冷生物群系边界、温度/噪声或雪覆盖概率；
- 重写 freeze/snow 整段逻辑或调整高度图；
- 使用用户生产世界/修改截图对应区块；
- 宣称修复了没有 seed/坐标证据的所有雪覆盖不均现象。

## Blockers

无代码执行 blocker。缺少截图对应世界 seed 和坐标，无法进行同地点视觉复现；此次按可确认的 vanilla 冰面支撑规则添加确定性回归。

## Acceptance

### A1–A3：支撑规则及范围 — PASS

- `Gorigional::canSnowAt()` 保留原有高度、温度、光照和目标空气检查；支撑方块为 `AIR`、`ICE`、`PACKED_ICE` 时直接拒绝，其它 ID 保持原有 `Block::get($id)->isSolid()` 行为。
- 离线雪测试 13 项通过：7 项检查支撑方块，另有 6 项检查实际 `freezeChunk()` 运行后的方块。测试将四个负坐标区块固定为 Ice Plains，使用真实 `SimpleChunkManager`、McRegion 区块和 `ChunkManagerAdapter`。对区块 `(-2, -3)` 调用时，扫描范围为 `x=-24..-9`、`z=-40..-25`；两个范围外的石头对照列均未积雪。
- 用修复前的 `Gorigional` 单独运行 6 项 `freezeChunk()` 用例：新冻结水、已有普通冰和浮冰上方都错误出现 `SNOW_LAYER`（78），其余 3 项通过。当前实现中水变为冰且上方为空气（0），已有两类冰也不积雪，范围内石头仍积雪。
- 生产代码只改雪层支撑谓词；群系、温度阈值、光照、噪声、冻结逻辑、区块扫描与调用顺序均未改变。

### A4：语法及回归 — PASS

```text
$ php73 -l src/pocketmine/level/generator/gorigional/Gorigional.php
No syntax errors detected
$ php73 -l tests/FreezeSnowPlacementTest.php
No syntax errors detected
$ php73 tests/run-tests.php
1240/1240 passed
$ git diff --check
无输出，退出码 0
```

### A5：证据边界 — PASS

- 用户 timing 文件共有 524 条 population 任务、15,196 个 stage 行；`freeze/snow` 的聚合时间约 12,015 ms，单项中位数约 11.55 ms。该 JSONL 没有 biome ID、方块 ID 或雪层写入记录，不能据此证明地貌规则。
- 截图对应的 seed/坐标未提供，所以本轮没有对同一地点重放或声称已修复所有“雪分布不均”。此次确认并修复的是 vanilla placement rule 不允许雪层直接以 ICE/PACKED_ICE 为支撑这一具体差异。

## Summary

- 修复 `Gorigional::canSnowAt()` 将普通冰和浮冰排除在雪层直接支撑方块之外；冻结、气候、覆盖概率和其它固体支撑规则未变。
- `FreezeSnowPlacementTest` 共 13 项离线验证，涵盖跨四个负坐标区块的实际结冰及落雪；定向测试、语法 lint 和 diff check 均通过。
- 雪地中的稀疏/斑驳覆盖是否异常仍需截图世界 seed 与坐标后才能复现；timing profile 不是 biome/block 诊断日志。
