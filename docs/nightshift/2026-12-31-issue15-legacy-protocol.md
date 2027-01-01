# Issue #15：0.11 登录崩溃 / 0.12–0.13 交互界面 / RakLib 重传弃用修复

日期：2026-12-31
分支：`fix/issue-15-legacy-protocol`
关联：https://github.com/Xiaoao5297/Zenith/issues/15

## Objective

修复 issue #15 中人工验收发现的三类问题：

1. 0.11 客户端登录时 `Timings::getSendDataPacketTimings()` 强类型只接受核心 `DataPacket`，收到 `v11\SetEntityMotionPacket` 抛 `TypeError` 导致登录超时。
2. 0.12 / 0.13 客户端能进服、移动、加载区块，但工作台/箱子等功能方块无法打开界面；同时存在旧协议包格式与 0.13 皮肤/玩家列表格式不匹配，以及 0.11–0.13 `setGamemode` 使用了旧客户端不存在的 `SetPlayerGameTypePacket`。
3. 0.12–0.13 连续操作容器触发 `raklib\protocol\DATA_PACKET_*::$pendingRetransmit` PHP 8.2+ 动态属性弃用日志。

## Acceptance criteria

1. `php83 -l` 对所有改动文件无语法错误。
2. `Issue15LegacyProtocolTest::run()` 全部 PASS，覆盖：
   - `Timings` 收/发包计时方法不再强制核心 `DataPacket` 参数类型；
   - `ContainerOpenPacket` 协议 34/38 不追加 `entityId`；
   - `AdventureSettingsPacket` 协议 34/38/41 只发 `flags`，协议 70 发三个 int；
   - `StartGamePacket` 协议 34/38/41 为旧格式，协议 70 为新格式；
   - `LoginPacket` 0.12 读取 slim + skin；0.13.1+/0.14+ 读取 skinName + skin，并保留 0.13.0 默认 Steve 字节兼容；
   - `PlayerListPacket` 0.12 写 slim + skin；0.13.1+/0.14+ 写 skinName + skin，并保留 0.13.0 默认 Steve 空 skinName 兼容；
   - `CraftingDataPacket` 0.13 有序配方按 height×width 正确顺序写入；
   - `raklib\protocol\DataPacket` 声明并清理 `pendingRetransmit` / `retryCount`。
3. 全量离线测试 `php83 tests/run-tests.php` 无新增失败（工作区未跟踪的 `FunctionalEntityPersistenceTest` 存在既有失败，与本修复无关）。
4. `Player::setGamemode()` 对 0.11–0.13 使用 `StartGamePacket` 切换模式，0.14+ 保持 `SetPlayerGameTypePacket`。

## Current state

- `src/pocketmine/event/Timings.php` 两个计时方法参数类型为核心 `DataPacket`，v11/v84 包会抛 `TypeError`。
- `src/pocketmine/network/protocol/AdventureSettingsPacket.php` 对所有协议发 3 个 int；0.12/0.13/0.14.0–0.14.1 旧协议只应发 `flags`。
- `src/pocketmine/network/protocol/StartGamePacket.php` 按 `usesLegacySlotFormat` 分流，遗漏 0.14.0/0.14.1（协议 41–44 与 <60）。
- `src/pocketmine/network/protocol/ContainerOpenPacket.php` 仅对 0.12 跳过 `entityId`，0.13 也属于旧格式不应发送。
- `src/pocketmine/network/protocol/LoginPacket.php` 只处理 0.12 旧皮肤格式；0.13.1+/0.14+ 使用 skinName + skin，0.13.0 与 0.13.1 协议号重叠（38），默认 Steve 旧字节与空 skinName 等价，本次保持 0.13.1+ 格式避免回归。
- `src/pocketmine/network/protocol/PlayerListPacket.php` 只写 0.14+ 的 skinName 格式，0.12 需要 slim 字节；0.13.1+/0.14+ 保持 skinName 字符串格式。
- `src/pocketmine/network/protocol/CraftingDataPacket.php` 有序配方循环与 `getIngredient($x, $z)` 轴反向，非方形配方槽位顺序错误。
- `src/pocketmine/Player.php::setGamemode()` 对旧客户端发不存在的 `SetPlayerGameTypePacket`。
- `src/raklib/protocol/DataPacket.php` 未声明 `$pendingRetransmit` / `$retryCount`，Session NACK 重传动态创建属性触发 PHP 8.2+ 弃用。

## Task list

- [x] `src/pocketmine/event/Timings.php`：去掉两个计时方法的 `DataPacket` 参数强类型。
- [x] `src/raklib/protocol/DataPacket.php`：声明并在 `clean()` 重置 `pendingRetransmit` / `retryCount`。
- [x] `src/pocketmine/network/protocol/ContainerOpenPacket.php`：0.12/0.13 均不发 `entityId`。
- [x] `src/pocketmine/network/protocol/AdventureSettingsPacket.php`：协议 <60 只发 flags。
- [x] `src/pocketmine/network/protocol/StartGamePacket.php`：协议 <60 发旧格式。
- [x] `src/pocketmine/network/protocol/LoginPacket.php`：0.13 旧登录皮肤格式。
- [x] `src/pocketmine/network/protocol/PlayerListPacket.php`：0.12/0.13 旧玩家列表格式。
- [x] `src/pocketmine/network/protocol/CraftingDataPacket.php`：有序配方轴顺序修正。
- [x] `src/pocketmine/Player.php`：旧协议模式切换改发 `StartGamePacket`。
- [x] `tests/Issue15LegacyProtocolTest.php`：新增离线回归测试。

## Parallel slices

本修复文件改动集中且相互依赖同一协议兼容层，不拆多个实现子代理；由主会话顺序实现，随后使用独立 verify 子代理审查并复跑测试。

## Verification plan

- `for f in ...; do php83 -l "$f"; done`：全部 `No syntax errors detected`。
- `php83 tests/run-tests.php`：新增测试全部 PASS，相对基线无新增失败。
- `bash tools/lint-core.sh php83`（若脚本支持）：核心代码风格/语法检查。
- `bash tools/php-matrix.sh`（若可用）：PHP 7.3–8.3 兼容矩阵。

## Out of scope

- 未在本机完成的 0.11/0.12/0.13 真机客户端界面验收（需人工按 issue #15 步骤复测）。
- 未跟踪的 Functional* 测试与既有失败（`FunctionalEntityPersistenceTest::dropped_item_entity_chunk_load`）不在本 PR 改动范围。
- 不合并 main、不 force-push。

## Blockers

无。

## 2027-01-01 真机复测后续计划

PR #24 实测反馈：0.11 仍无法加入；0.12/0.13 功能方块仍不弹 UI，未再报告弃用日志。新日志明确显示 `pocketmine\DataPacketManager` 找不到；`Server.php` 缺少导入。大型广播提前编码为字符串，丢失了按接收者协议重新编码的机会；这属于已确认的代码缺陷，但不是已证实的 UI 根因。

- `src/pocketmine/Server.php`（主会话）：补导入并保留大型广播包对象；审查 0.11 翻译、混合协议和批处理事件语义。
- `tests/Issue15BroadcastRegressionTest.php`（impl 独占）：以真实生产调用路径构造可重复的混合协议大型广播回归，至少验证 0.12/0.14 线格式与 0.11 不再类找不到；运行 `php83 -l tests/Issue15BroadcastRegressionTest.php` 和离线测试入口。若不能构造真实路径，报告具体障碍，不以源码字符串断言替代行为测试。
- 只读调查（explore）：独立追踪 0.12/0.13 功能方块 UI 失败可能原因及可验证证据，不修改文件。
- 验证：`php83 -l` 所有修改 PHP；`php83 tests/run-tests.php` 对比已知 `1731/1732` 基线；`git diff --check`；独立 verify 审查广播语义与测试。真机登录、工作台、箱子和日志仍需用户复测，不以离线编码通过代替。
- 范围：更新现有 PR #24；保留所有既有未跟踪文件，不处理既有掉落物持久化失败。

## 2027-01-01 物品映射修复切片

只读审查确认，容器打开流程已经到达 `ContainerOpenPacket` 和 `ContainerSetContentPacket`，但旧协议物品没有经过 `ProtocolCompatibility::mapItemForProtocol()`；同时 `UseItemPacket` 和 `ContainerSetSlotPacket` 的客户端物品比较没有经过 `itemsMatchAfterClientNormalization()`。这会让旧客户端收到无法识别的槽位物品，或在交互/点击时被服务端当作物品不一致而拒绝。

任务切片：

- `src/pocketmine/Player.php`：接入旧协议出站容器物品映射；在使用方块/空气和容器交易路径使用客户端物品归一化比较；保持 0.14+ 现有路径和 v11 专用包路径不变。`Server.php` 负责大型广播包的协议分组与 helper 调用。
- `tests/Issue15LegacyItemMappingTest.php`：只新增零依赖回归用例，验证协议 34/37 的物品映射、容器槽位编码，以及客户端映射物品能通过归一化匹配。
- 主会话：审查切片 diff，运行 PHP lint、Issue15 测试和全量测试，更新本计划的 Acceptance/Summary，提交并推送 PR #24。

每个切片的完成条件：

- Player/Server 切片：`php83 -l src/pocketmine/Player.php` 和 `php83 -l src/pocketmine/Server.php` 通过；出站和入站路径均只在兼容映射判定成功时替换/接受物品，大型广播也按协议调用出站 helper。
- 测试切片：`php83 -l tests/Issue15LegacyItemMappingTest.php` 通过；测试可由 `tests/run-tests.php` 自动发现并验证上述行为。

## Acceptance

1. **改动文件语法检查：PASS。**
   - `bash tools/lint-core.sh php83` 输出：`1604/1604 PHP files passed lint`。
   - 对 9 个 PHP 源文件及 `tests/Issue15LegacyProtocolTest.php` 逐文件执行 `php83 -l`，全部输出 `No syntax errors detected`。
   - `git diff --check` 无输出。

2. **Issue15 离线回归：PASS。**
   - `php83 tests/run-tests.php` 中 `Issue15LegacyProtocolTest` 的 23 项全部为 `PASS`。
   - 覆盖 0.12/0.13 ContainerOpen、AdventureSettings、StartGame、Login、PlayerList、CraftingData，RakLib 重传字段和 Timings 参数反射检查。

3. **全量离线测试无本修复新增失败：PASS（存在既有工作区失败）。**
   - 命令：`php83 tests/run-tests.php`。
   - 结果：`1731/1732 passed, 1 failed`。
   - 唯一失败：`FunctionalEntityPersistenceTest::dropped_item_entity_chunk_load - anvil: expected 1 dropped item entity after region reload, got 0`。
   - 该测试文件是工作区既有未跟踪的 Functional 测试，不属于本 PR 改动；本 PR 新增的 23 项均通过。

4. **PHP 版本矩阵新增测试：PASS。**
   - 直接运行 `Issue15LegacyProtocolTest` 已在 PHP 7.3.33、7.4.33、8.0.30、8.1.34、8.2.37、8.3.38 上得到 `23/23`。

5. **旧协议模式切换：PASS。**
   - `Player::setGamemode()` 对 0.11–0.13 构造 `StartGamePacket`，0.14+ 保留 `SetPlayerGameTypePacket`；代码路径已由离线审查确认。

6. **真机客户端复测：待人工验收。**
   - 尚未在本机重新连接 0.11.0、0.12.1、0.13.0、0.14.0 客户端。
   - PR 不宣称真机界面问题已经闭环；需要按 Issue #15 原步骤复测登录、工作台、箱子及其他功能方块，并观察 PHP 8.3 dynamic property 日志。

## Summary

本分支修复了 Issue #15 报告的三组兼容性问题：Timings 接受 v11/v84 协议包、RakLib 重传字段显式声明，以及 0.12/0.13 旧协议的容器/登录/玩家列表/配方/出生和模式切换格式。本轮又补上了 0.11 批处理缺失导入、大型广播按协议重新编码、旧协议容器物品映射、客户端物品归一化和封装包缓存清理。

已验证：`Issue15LegacyProtocolTest` 23/23、`Issue15LegacyItemMappingTest` 19/19、`Issue15BroadcastRegressionTest` 3/3，PHP 8.3 核心 lint 1606/1606，独立复审 PASS。全量测试为 1753/1754，唯一失败是工作区原有未跟踪 `FunctionalEntityPersistenceTest` 的存档实体失败，未发现本分支新增失败。剩余风险是旧客户端真机行为仍需人工确认。

交付记录：

- 提交：`3932f98 fix(interop): repair legacy protocol 0.12-0.13 packets`。
- 后续提交：`95f73bb fix(interop): map legacy container items`。
- 分支已推送：`origin/fix/issue-15-legacy-protocol`。
- PR：[#24](https://github.com/Xiaoao5297/Zenith/pull/24)，标题为 `fix(interop): repair legacy protocol 0.12-0.13 packets`，状态 `OPEN`，合并状态 `CLEAN`，正文引用 `Closes #15`。
- PR 仅包含本分支提交的 11 个任务文件；工作区原有未跟踪文件仍未暂存。
- PR 合并前由用户按 Issue #15 的四客户端清单复测登录、工作台、箱子、其他功能方块和 PHP 8.3 日志。

## 2027-01-01 最终验收

1. **旧协议容器物品映射与入站归一化：PASS。**
   - `Issue15LegacyItemMappingTest` 直接调用生产 `Player::prepareProtocol013OutgoingPacket()`，19/19 通过。
   - 协议 34/37/38/39 的 `ContainerSetContentPacket` 和 `ContainerSetSlotPacket` 会映射旧客户端无法识别的物品；协议 41/70 和 v11/v84 路径保持原行为。
   - 普通容器、背包、盔甲栏、创造窗口的内容包和槽位包共 8 个出站用例全部通过。
   - UseItem 物品比较、ContainerSetSlot 交易比较使用旧协议客户端物品归一化；无关物品仍会被拒绝。

2. **大型混合协议广播：PASS。**
   - `Issue15BroadcastRegressionTest` 3/3 通过。
   - 真实生产路径 `Server::broadcastPacket()` → `batchPackets()` 验证了协议 34/70 分组、协议 27 v11 翻译和协议 37 容器物品映射。
   - 结果：`legacy_len=47 modern_len=651`、`packet_len=45`、`id=61 meta=1 count=3`。

3. **缓存清理：PASS。**
   - `DataPacket::clearEncapsulatedPacketCache()` 清理三个封装缓存字段，映射后的克隆包不会复用旧协议缓存。
   - 独立复审复现结果：`orig=111 mapped=000`。

4. **最终静态与离线测试：PASS（存在既有工作区失败）。**
   - 独立复审：PHP 7.3 lint 对五个审查文件全部通过，`bash tools/lint-core.sh php83` 为 `1606/1606 PHP files passed lint`，`git diff --check` 无输出。
   - `Issue15LegacyProtocolTest`：23/23 通过。
   - `Issue15LegacyItemMappingTest`：19/19 通过。
   - `Issue15BroadcastRegressionTest`：3/3 通过。
   - `php83 tests/run-tests.php`：`1753/1754 passed, 1 failed`。
   - 唯一失败为既有未跟踪测试 `FunctionalEntityPersistenceTest::dropped_item_entity_chunk_load`，报错为 `anvil: expected 1 dropped item entity after region reload, got 0`，不属于本任务改动。

5. **真机客户端复测：待人工验收。**
   - 本轮没有声称 0.11.0、0.12.1、0.13.0、0.14.0 真机问题已经闭环。
   - 需要用户按 Issue #15 原步骤复测登录、工作台、箱子、其他功能方块，并确认 PHP 8.3 日志不再出现相关错误。
