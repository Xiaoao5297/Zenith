# Issue #15：旧客户端复测追踪

## Objective and acceptance criteria

- 0.11：调查虚空、背包闪退及交互失败；用行为测试验证已证实的缺陷，不将猜测当成客户端根因。
- 0.12/0.13：对照历史服务端协议实现追踪功能方块界面问题，修复有证据的差异并添加回归测试。
- 每个修改 PHP 文件通过 `php83 -l`，运行 `bash tools/lint-core.sh php83`、`php83 tests/run-tests.php` 和 `git diff --check`；记录所有输出与既有失败。
- 保持 0.14 路径、PHP 7.3 兼容、用户工作区未跟踪文件；向现有 PR #24 推送明确限定的更改。
- 真机 0.11、0.12、0.13、0.14 重测必须由用户确认，不用离线结果替代。

## Current state and constraints

用户报告 0.11 可登录但虚空、开背包崩溃、不能交互；0.12/0.13 功能方块界面仍不出现。无新服务端错误。`FullChunkDataPacket::decode()` 为空，缓存批包转换可能丢失区块；v11 翻译后的 UseItem 可能被再次解码。均需行为测试确认触发条件。背包崩溃根因未知。仅凭历史参考或包编码往返不能证明客户端兼容。

用户提供的只读参考 `docs/0.11.phar`、`docs/0.12.phar`、`docs/0.13.phar` 分别声明协议 27、34、38。前两者及 0.13 的容器打开包均无 entityId，和当前旧协议编码一致；工作台在参考实现中也不发送开窗包。Zenith 的创造模式限制、冒险模式事件取消及旧客户端登录延迟切换创造模式与参考存在差异，但现场游戏模式、配置和插件事件状态未知，不足以确定 UI 根因。未执行或修改这些 PHAR。

工作分支 `fix/issue-15-legacy-protocol`；工作区有多项无关未跟踪文件，不触碰或批量暂存。旧全量测试已知 `FunctionalEntityPersistenceTest::dropped_item_entity_chunk_load` 失败。参考源码与资料只读；不复制不明许可证代码。

## Task list and parallel slices

- [x] 区块：`src/pocketmine/network/protocol/FullChunkDataPacket.php` 与 `tests/Issue15ChunkRetestTest.php`；测试核心批包转换到 v11 的坐标、内容及边界。
- [x] 交互：`src/pocketmine/network/protocol/UseItemPacket.php` 与 `tests/Issue15UseItemRetestTest.php`；验证已翻译 v11/v84 物品不被重复解码，核心协议延迟解码和重用不回归。
- [x] 只读调查历史 PocketMine-MP 源码/发布材料、用户提供的 PHAR，以及 0.12/0.13 UI 与 0.11 背包协议；未知根因不臆测。
- [x] 独立审查、全量测试并记录证据；提交并推送至现有 PR，注明仍需真机复测。

## Verification plan

每个切片由独立实现者负责以上独占文件，完成标准为相应 PHP lint 通过、可重复的行为测试通过、报告文件及命令输出；避免仅通过源码字符串断言或编码器自洽证明客户端行为。独立审查检查包边界、异常数据、现代协议回归与插件事件语义。全量命令按上述 acceptance 运行；既有失败要单独报告。

## Out of scope

不修无关未跟踪测试、存档或用户文件；不改只读上游参考树；不宣称尚未真机验证的症状已解决。

## Blockers

- 0.11 背包闪退根因未证实；参考档案显示创造物品目录存在差异，但未取得客户端崩溃日志或实际发包，不能断定原因。需真实客户端复测并按需要采集崩溃信息和实际包。
- 0.12/0.13 UI 根因未证实；PHAR 对照发现创造限制、冒险模式事件、登录游戏模式时序差异，但实际模式/配置/事件状态未知。需在真实复测中区分 UseItem、事件、方块激活及开窗阶段。
- 全量测试不能全绿：既有未跟踪 `FunctionalEntityPersistenceTest::dropped_item_entity_chunk_load` 持续失败，本次不修改用户文件。

## Acceptance

- 独立审查：缓存核心批包转 v11 坐标及负载、截断/负长度/超长/尾随字节拒绝 4/4；这不构成完整服务端缓存命中或客户端显示测试。
- UseItem 复审：v11/v84 翻译、协议 34/38/70 延迟解码、连续复用包，共 7/7；PHP 7.3 与 PHP 8.3 均通过；不构成实际玩家交互全链路测试。
- 0.12/0.13 UI 兼容行为测试：`Issue15LegacyUiCompatibilityTest` 在 PHP 8.3 和 PHP 7.3 均为 `23/23`；覆盖协议 34、37、38、39 的窗口类型及 UpdateBlock、FullChunk、LevelEvent 映射，并确认协议 41/70 不改 UpdateBlock。
- `php83 -l` 和 `php73 -l` 对本轮五个 PHP 文件均通过；`bash tools/lint-core.sh php83` 为 `1609/1609 PHP files passed lint`；`git diff --check` 无输出。
- `php83 tests/run-tests.php`：`1787/1788 passed, 1 failed`；唯一失败为用户既有未跟踪 `FunctionalEntityPersistenceTest::dropped_item_entity_chunk_load - anvil: expected 1 dropped item entity after region reload, got 0`，本轮未修改该文件。
- 对照确认 `docs/0.13.phar` 的 ContainerOpen 实际不发送 entityId，因此保留协议 37–39 的无 entityId 编码；参考源码与 PHAR 不一致，不能仅凭参考源码改变包格式。
- 独立审查确认映射、窗口类型、包克隆/缓存清理和 0.14 隔离通过；Level 完整交互事件链、真实 ContainerOpen/SetContent 发包和客户端 UI 仍未离线全链路证明。
- 真机 0.11/0.12/0.13/0.14 未验收，不能声称用户报告的问题全部修复。

## Summary

补全核心 FullChunk 数据包解析，让旧版批转换可以保留区块坐标和内容；修复翻译后的 UseItem 物品被再次解码，并避免核心包实例复用产生旧物品。继续对照 InCore-II、LyCore 和三个 PHAR，补充 0.12/0.13 的窗口类型、容器 channel、旧物品/方块/区块/事件出站映射，以及交互前的旧协议物品处理。离线回归和独立审查通过本轮映射切片，核心全量仍受用户既有未跟踪测试失败影响；0.11 背包崩溃和 0.12/0.13 UI 是否恢复仍需真实客户端重测。

## 0.12/0.13 参考实现后续切片

- 只读对照 `docs/incore-II`、`docs/lycore` 和用户提供的历史 PHAR：核对旧版窗口类型、交互路径与出站方块映射；参考实现并非客户端行为的独立证明。
- `InventoryType.php`、`ContainerInventory.php`：按目标协议选择窗口类型；行为测试覆盖协议 34、37–39、41 和 70，以及箱子等不变类型。
- `Level.php`：仅对协议 34、37–39 接入旧物品和受限方块交互处理，保留事件、插件和现代协议路径；独立审查交互语义。
- `Player.php`：对上述旧协议映射方块、区块、事件及相关出站数据，检查复制、缓存和重复映射；`tests/Issue15LegacyUiCompatibilityTest.php` 以行为测试覆盖窗口与代表性包。
- 验收：逐文件 PHP lint、`bash tools/lint-core.sh php83`、定向行为测试、`php83 tests/run-tests.php`、`git diff --check` 与独立审查；记录已知失败。客户端 UI 是否恢复仍须真机确认。
