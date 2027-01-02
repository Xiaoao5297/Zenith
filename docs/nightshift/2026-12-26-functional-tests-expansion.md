# 2026-12-26 核心功能测试扩展（六类功能闭环）

## Objective

在已完成的世界生成、网络协议层、持久化功能测试基础上，继续按六个方向补齐跨模块功能闭环测试，仍遵守零依赖离线测试、PHP 7.3 语法兼容、不修改既有测试的约束。默认不修改 `src/`；若功能测试暴露真实缺陷导致验收闭环无法成立，经主 agent 确认后允许最小修复并补充对应功能测试（当前仅 `src/pocketmine/entity/Item.php` 的掉落物 `Item` NBT 命名缺陷）。

## Acceptance Criteria

1. 新增 `tests/FunctionalGameplayProtocolTest.php`：覆盖玩家协议完整闭环（登录、StartGame、移动、手持/装备、容器/物品、方块交互、聊天/命令，跨 core / v11 / v84 的编码、翻译、分发与回包），所有用例 PASS。
2. 新增 `tests/FunctionalWorldInteractionTest.php`：覆盖跨区块方块更新、光照传播、流体流动、重力方块、基础红石链路、传送门跨维度联动、区块卸载/重载状态保持，所有用例 PASS。
3. 新增 `tests/FunctionalEntityPersistenceTest.php`：覆盖实体、TileEntity、掉落物/物品实体、玩家数据保存与重载闭环，以及多区块边界光照/群系/方块更新一致性，所有用例 PASS。
4. 新增 `tests/FunctionalPluginLifecycleTest.php`：覆盖插件加载启用、命令注册、事件触发/取消、权限判定、任务调度与卸载清理，所有用例 PASS。
5. 新增 `tests/FunctionalConfigMigrationTest.php`：覆盖旧 `pocketmine.yml`/`genisys.yml` 迁移、配置缺失/非法值回退、备份与恢复/幂等迁移，所有用例 PASS。
6. 新增 `tests/FunctionalPerformanceSmokeTest.php`：覆盖区块生成、批量包解码、寻路在固定负载下的时间/内存护栏，所有用例 PASS 且运行时间稳定合理。
7. 全量测试通过：`php83 tests/run-tests.php` 退出码 0、0 FAIL、总断言数 > 1590；`php73 tests/run-tests.php` 退出码 0。
8. 静态检查：`bash tools/lint-core.sh php83` 退出码 0；六个新增文件 `php83 -l` 与 `php73 -l` 无语法错误；不使用 PHP 8 专有语法。
9. 不修改既有测试与既有计划文档；除已记录的 `Item::saveNBT()` 最小缺陷修复外不修改 `src/`；不暂存无关工作区文件；新增测试类名/辅助类名全局唯一，避免共享进程污染（所有测试注册的全局注册表/状态必须在 `finally` 恢复）。

## Current State / Constraints

- 分支：`test/functional-core-tests`（基于 main，已提交并推送 `db20541`）。
- 基线：`php83 tests/run-tests.php` 1590/1590 PASS；`php83` 8.3.38、`php73` 7.3.33 可用。
- 测试约定：`tests/<Name>Test.php`，类名与文件名一致，唯一入口 `public static function run() : array`，返回 `[name, pass, detail]`；测试自行加载所需源码，不启动服务器/线程/真实网络。
- 代码风格：Tab 缩进，`if(`/`foreach(` 无空格，`}else{`/`}catch(...){` 同行，返回类型 ` : string`，PHP 7.3 语法。
- 共享进程风险：`tests/run-tests.php` 在同一 PHP 进程 require 全部测试；新测试必须使用唯一前缀类名（如 `FunctionalGameplay*`、`FunctionalWorldInteraction*` 等），常量定义前先 `defined()`，修改全局状态后恢复，临时文件在 `finally` 清理。
- 工作区已有无关未跟踪文件（`.opencode/skills/frontend-slides/`、`HANDOFF.md`、`docs/incore/`、`index.html`、`tools/bench_chunk.php`），保持不动。

## Task List / File Scope

- T1：`tests/FunctionalGameplayProtocolTest.php`（玩家协议闭环）
- T2：`tests/FunctionalWorldInteractionTest.php`（世界交互与状态变化）
- T3：`tests/FunctionalEntityPersistenceTest.php`（实体/TileEntity/玩家数据与边界一致性）
- T4：`tests/FunctionalPluginLifecycleTest.php`（插件/命令/事件/权限/任务生命周期）
- T5：`tests/FunctionalConfigMigrationTest.php`（配置迁移/回退/备份恢复）
- T6：`tests/FunctionalPerformanceSmokeTest.php`（固定负载性能/内存护栏）
- T7（主 agent）：验收、全量复跑、lint、更新断言计数（AGENTS.md）、写入验收证据与总结。

## Parallel Slices (no file overlap)

- 切片 1（impl）：仅拥有 `tests/FunctionalGameplayProtocolTest.php`
- 切片 2（impl）：仅拥有 `tests/FunctionalWorldInteractionTest.php`
- 切片 3（impl）：仅拥有 `tests/FunctionalEntityPersistenceTest.php` 与 `src/pocketmine/entity/Item.php`（掉落物 NBT 最小修复）
- 切片 4（impl）：仅拥有 `tests/FunctionalPluginLifecycleTest.php`
- 切片 5（impl）：仅拥有 `tests/FunctionalConfigMigrationTest.php`
- 切片 6（impl）：仅拥有 `tests/FunctionalPerformanceSmokeTest.php`
- 主 agent：仅拥有本计划文档、`AGENTS.md` 断言计数（验收后）及必要文档同步。

各切片不得修改其他切片文件；发现其他 `src/` 缺陷时报告复现证据，不直接改源码。

## Verification Plan

- 各文件语法：`php83 -l` 与 `php73 -l` 六个新文件及 `src/pocketmine/entity/Item.php`。
- 全量：`php83 tests/run-tests.php`（>1590，0 FAIL）与 `php73 tests/run-tests.php`（0 FAIL）。
- 静态：`bash tools/lint-core.sh php83`。
- 独立验证：正确性/范围审查、全量测试复现、隔离/边界/回归审查（与上一轮相同）。
- 审查重点：是否真正走生产代码路径；是否避免脆弱时间阈值导致 flaky；共享进程状态隔离；临时目录清理；错误路径是否真实覆盖。

## Out of Scope

- 不重构既有测试或修改 `src/` 行为（`Item::saveNBT()` 已确认缺陷的最小修复除外）。
- 不引入 PHPUnit/Composer/CI/真实服务器运行时。
- 不做真实网络联机或人工客户端验证。
- 不提交/暂存无关未跟踪文件。

## Known Source Findings (report-only, not blocking current tests)

- 配置缩进：`Server.php` 追加缺失 YAML 子节点时按 `$parentIndent + 1` 缩进，与 `resources/world.yml` 的 `spawn-limits:` 2 空格子项不一致。
- v11 `TextPacket::decode()` 的 `for($i = 0; $i < $count; ++$count)` 在 `TYPE_TRANSLATION` 参数路径会死循环。
- `FallingSand::saveNBT()` 未调用 `parent::saveNBT()`；`XPOrb::setExperience()` 未在 `saveNBT()` 持久化。
- `ServerScheduler` 对 Closure callable 的弃用告警字符串拼接会抛转换异常；`PluginManager::removePermission()` 未清理 `defaultPerms`/`defaultPermsOp`。

## Blockers

- 已修复/复核中：`FunctionalWorldInteractionTest` 注册 `FallingSand`/`TileChest` 后未恢复全局注册表。
- 已修复/复核中：`FunctionalEntityPersistenceTest` 的掉落物测试绕过生产 `Item::saveNBT()`；已确认 `Item::saveNBT()` 中 `NBT::putItemHelper()` 返回匿名 CompoundTag 导致 `Item` 字段序列化丢失，需最小修复并改为真实保存/重载闭环测试。
