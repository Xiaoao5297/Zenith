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
- `php83 -l` 四个改动 PHP 文件均通过；`bash tools/lint-core.sh php83` 为 `1608/1608 PHP files passed lint`；`git diff --check` 无输出。
- `php83 tests/run-tests.php`：`1764/1765 passed, 1 failed`；唯一失败为 `FunctionalEntityPersistenceTest::dropped_item_entity_chunk_load - anvil: expected 1 dropped item entity after region reload, got 0`，本轮前已存在。
- 真机 0.11/0.12/0.13/0.14 未验收，不能声称用户报告的问题全部修复。

## Summary

补全核心 FullChunk 数据包解析，让旧版批转换可以保留区块坐标和内容；修复翻译后的 UseItem 物品被再次解码，并避免核心包实例复用产生旧物品。参考用户提供的三个 PHAR 和固定历史源码对比了包结构。离线回归及独立审查通过相关切片，但全量测试仍有上述既有失败；背包崩溃和 0.12/0.13 UI 需后续真机定位。
