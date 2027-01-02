# Issue #15：旧客户端复测追踪

## Objective and acceptance criteria

- 0.11：调查虚空、背包闪退及交互失败；用行为测试验证已证实的缺陷，不将猜测当成客户端根因。
- 0.12/0.13：对照历史服务端协议实现追踪功能方块界面问题，修复有证据的差异并添加回归测试。
- 每个修改 PHP 文件通过 `php83 -l`，运行 `bash tools/lint-core.sh php83`、`php83 tests/run-tests.php` 和 `git diff --check`；记录所有输出与既有失败。
- 保持 0.14 路径、PHP 7.3 兼容、用户工作区未跟踪文件；向现有 PR #24 推送明确限定的更改。
- 真机 0.11、0.12、0.13、0.14 重测必须由用户确认，不用离线结果替代。

## Current state and constraints

用户最新复测：0.11 已可进入游戏，但 0.11/0.12/0.13 功能方块界面仍未打开。现场复测服 `/home/xiaoao/work/github/test/Zenith` 为创造模式（`server.properties` 的 `gamemode=1`，玩家 `test.dat` 的 `playerGameType=1`），玩家位置距 `level.dat` 出生点 `(128,70,128)` 超过 100 格，排除出生点保护，服务端日志无异常。Minecraft PE 0.14.0 才加入创造模式与功能方块交互；0.11–0.13 客户端在创造模式下本身不会打开这些界面。对照 PHAR 确认旧版 0.12/0.13 的箱子、熔炉、附魔台、铁砧、酿造台在创造模式直接返回，而当前 Zenith 仅在 `limited-creative` 开启时返回，会让旧客户端收到不会显示的容器包并残留服务端窗口状态。现已对 0.11–0.13 创造模式补上旧版返回逻辑，保持 0.14+ 不变；旧版功能方块界面仍需切换到生存模式真机复测。

用户提供的只读参考 `docs/0.11.phar`、`docs/0.12.phar`、`docs/0.13.phar` 分别声明协议 27、34、38。前两者及 0.13 的容器打开包均无 entityId，和当前旧协议编码一致；工作台在参考实现中也不发送开窗包。未执行或修改这些 PHAR。

工作分支 `fix/issue-15-legacy-protocol`；工作区有多项无关未跟踪文件，不触碰或批量暂存。旧全量测试已知 `FunctionalEntityPersistenceTest::dropped_item_entity_chunk_load` 失败。参考源码与资料只读；不复制不明许可证代码。

## Task list and parallel slices

- [x] 区块：`src/pocketmine/network/protocol/FullChunkDataPacket.php` 与 `tests/Issue15ChunkRetestTest.php`；测试核心批包转换到 v11 的坐标、内容及边界。
- [x] 交互：`src/pocketmine/network/protocol/UseItemPacket.php` 与 `tests/Issue15UseItemRetestTest.php`；验证已翻译 v11/v84 物品不被重复解码，核心协议延迟解码和重用不回归。
- [x] 只读调查历史 PocketMine-MP 源码/发布材料、用户提供的 PHAR，以及 0.12/0.13 UI 与 0.11 背包协议；未知根因不臆测。
- [x] 复测定位：确认复测服和玩家存档为创造模式，排除出生点保护；按 Minecraft PE 0.14.0 才支持创造模式交互及历史 PHAR 行为，在 `Player.php` 与旧版功能方块补上旧协议创造模式检查，并补充边界测试。
- [x] 独立审查、全量测试并记录证据；提交并推送至现有 PR，注明仍需真机复测。

## Verification plan

每个切片由独立实现者负责以上独占文件，完成标准为相应 PHP lint 通过、可重复的行为测试通过、报告文件及命令输出；避免仅通过源码字符串断言或编码器自洽证明客户端行为。独立审查检查包边界、异常数据、现代协议回归与插件事件语义。全量命令按上述 acceptance 运行；既有失败要单独报告。

## Out of scope

不修无关未跟踪测试、存档或用户文件；不改只读上游参考树；不宣称尚未真机验证的症状已解决。

## Blockers

- 0.11–0.13 功能方块界面需用生存模式真机复测：旧客户端在创造模式本身不支持这些界面，不能据创造模式失败判定服务端仍有协议缺陷。若生存模式仍失败，需采集客户端版本、服务端日志与实际交互/开窗包。
- 0.11 背包闪退根因未证实；参考档案显示创造物品目录存在差异，但未取得客户端崩溃日志或实际发包，需随真实客户端复测确认。
- 全量测试不能全绿：既有未跟踪 `FunctionalEntityPersistenceTest::dropped_item_entity_chunk_load` 持续失败，本次不修改用户文件。

## Acceptance

- 独立审查：缓存核心批包转 v11 坐标及负载、截断/负长度/超长/尾随字节拒绝 4/4；这不构成完整服务端缓存命中或客户端显示测试。
- UseItem 复审：v11/v84 翻译、协议 34/38/70 延迟解码、连续复用包，共 7/7；PHP 7.3 与 PHP 8.3 均通过；不构成实际玩家交互全链路测试。
- 0.12/0.13 UI 兼容行为测试：`Issue15LegacyUiCompatibilityTest` 在 PHP 8.3 和 PHP 7.3 均为 `23/23`；覆盖协议 34、37、38、39 的窗口类型及 UpdateBlock、FullChunk、LevelEvent 映射，并确认协议 41/70 不改 UpdateBlock。
- `php83 -l` 和 `php73 -l` 对本轮五个 PHP 文件均通过；`bash tools/lint-core.sh php83` 为 `1609/1609 PHP files passed lint`；`git diff --check` 无输出。
- 上一轮（提交 `114eae8`）`php83 tests/run-tests.php`：`1787/1788 passed, 1 failed`；唯一失败为既有未跟踪 `FunctionalEntityPersistenceTest::dropped_item_entity_chunk_load`。
- 对照确认 `docs/0.13.phar` 的 ContainerOpen 实际不发送 entityId，因此保留协议 37–39 的无 entityId 编码；参考源码与 PHAR 不一致，不能仅凭参考源码改变包格式。
- 独立审查确认映射、窗口类型、包克隆/缓存清理和 0.14 隔离通过；Level 完整交互事件链、真实 ContainerOpen/SetContent 发包和客户端 UI 仍未离线全链路证明。
- 复测根因：现场服 `/home/xiaoao/work/github/test/Zenith` 配置 `gamemode=1`，玩家 `test.dat` 为 `playerGameType=1`；玩家距出生点 `(128,70,128)` 超过 100 格，排除出生点保护；Minecraft PE 0.14.0 才加入创造模式交互功能方块，0.11–0.13 客户端在创造模式不会打开这些界面。
- 历史 PHAR 对照：0.12/0.13 的 Chest、TrappedChest、BurningFurnace、EnchantingTable、Anvil、BrewingStand 在 `onActivate()` 中对创造模式直接返回；当前补齐旧协议创造模式检查，覆盖箱子、陷阱箱、熔炉、附魔台、铁砧、酿造台及旧协议可达的发射器/投掷器/漏斗，避免服务端开窗状态与客户端不一致；0.11 铁砧/附魔台的手持物品会话分支保留在检查之前。
- `Protocol011GameplayTest`：PHP 8.3 `35/35`、PHP 7.3 `35/35`，新增覆盖 0.11/0.12/0.13 创造模式屏蔽与 0.14 创造、0.13 生存模式放行；`Issue15LegacyUiCompatibilityTest` 仍 `23/23`。
- `php83 -l` 和 `php73 -l` 对 `Player.php`、九个功能方块文件及 `Protocol011GameplayTest.php` 均通过；`bash tools/lint-core.sh php83` 为 `1609/1609 PHP files passed lint`；`git diff --check` 无输出。
- `php83 tests/run-tests.php`：`1792/1793 passed, 1 failed`；唯一失败为用户既有未跟踪 `FunctionalEntityPersistenceTest::dropped_item_entity_chunk_load`，本轮未修改该文件。
- 本轮独立审查通过：旧协议创造模式判定、9 个开窗方块的短路顺序、`limitedCreative` 语义保留、0.14+/生存模式放行及测试边界均符合；无阻塞项。
- 真机 0.11/0.12/0.13/0.14 未验收，不能声称用户报告的问题全部修复；0.11/0.12/0.13 需在生存模式重测功能方块界面。

## Summary

补全核心 FullChunk 数据包解析，让旧版批转换可以保留区块坐标和内容；修复翻译后的 UseItem 物品被再次解码，并避免核心包实例复用产生旧物品。继续对照 InCore-II、LyCore 和三个 PHAR，补充 0.12/0.13 的窗口类型、容器 channel、旧物品/方块/区块/事件出站映射，以及交互前的旧协议物品处理。最新复测确认 0.11 已可登录但旧版功能方块界面仍不打开；现场证据指向 0.11–0.13 客户端创造模式本身不支持功能方块交互（0.14.0 才支持），并非服务端协议丢包。按历史 PHAR 补齐旧协议创造模式检查，防止服务端打开客户端不会显示的窗口；0.14+ 与生存模式路径保持不变。离线回归通过，核心全量仍受用户既有未跟踪测试失败影响；旧版功能方块界面需在生存模式真机重测。

## 0.12/0.13 参考实现后续切片

- 只读对照 `docs/incore-II`、`docs/lycore` 和用户提供的历史 PHAR：核对旧版窗口类型、交互路径与出站方块映射；参考实现并非客户端行为的独立证明。
- `InventoryType.php`、`ContainerInventory.php`：按目标协议选择窗口类型；行为测试覆盖协议 34、37–39、41 和 70，以及箱子等不变类型。
- `Level.php`：仅对协议 34、37–39 接入旧物品和受限方块交互处理，保留事件、插件和现代协议路径；独立审查交互语义。
- `Player.php`：对上述旧协议映射方块、区块、事件及相关出站数据，检查复制、缓存和重复映射；`tests/Issue15LegacyUiCompatibilityTest.php` 以行为测试覆盖窗口与代表性包。
- 验收：逐文件 PHP lint、`bash tools/lint-core.sh php83`、定向行为测试、`php83 tests/run-tests.php`、`git diff --check` 与独立审查；记录已知失败。客户端 UI 是否恢复仍须真机确认。
