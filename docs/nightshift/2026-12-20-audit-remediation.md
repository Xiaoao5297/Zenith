# Zenith 审查修复计划

## Objective

修复 `2026-12-19-security-bug-feature-audit.md` 中所有确认缺陷和能够安全处理的条件风险。逐项记录尚未确认的线索与需要真实客户端、平台或产品决定的事项；不将未验证的结论当成已修复。保留现有运维功能、旧客户端和插件契约，除非确有兼容的弃用方案。

## Baseline

- `perf/core-optimization`，起点 `98de24c81b10360e6b26115d36b5a1478af23e04`；受跟踪文件无差异。保留现有未跟踪 `.opencode/skills/frontend-slides/`、`HANDOFF.md`、`docs/incore/`、`index.html`、`tools/bench_chunk.php` 和审查报告。
- PHP 7.3.33 ZTS，离线测试基线 1252/1252；`src` 语法检查 1509/1517。无构建或依赖安装步骤。遵循 `AGENTS.md` 和 `docs/code-style.md`，尤其保留历史许可头及 v84 CRLF。
- `todowrite` 未找到，以下验收清单兼作待办。

## Acceptance

- [x] A1 网络：NET-001/002/003 边界和恢复路径修复；NET-004/005 分别给出兼容防护和可达性处理方案。正常分段、合并帧及 v84 合法登录可离线验证，不启动监听服务。
- [x] A2 玩家：PLAYER-001、INV-001/002 修复，覆盖正常移动数据、物品相等和处置模式的语义；核对半套载具解绑不需修改 `Player.php`，否则说明所需协作。
- [x] A3 世界：WORLD-001–004、TILE-001 修复，覆盖双向解绑、坐标边界、区块替换/卸载、海绵及熔炉回归；核对同类 tile 缺陷。无需修改玩法规则即能修复的边界问题一并处理。
- [x] A4 持久化：SAVE-001/002、STORE-001–003，覆盖可观察失败、顺序及关服、保留损坏原文件、合法存档往返；没有实际 LevelDB 等扩展时明确验证边界。
- [x] A5 API/命令：META-001/002、EVT-001、CMD-001–003，覆盖正常插件行为、继承事件、权限及有界命令；复核初审中的相关同类问题。
- [x] A6 兼容性及文档：COMPAT-001 八个已有错误全部消除；历史审计记账、离线身份及未实现配置说明齐备；依赖待核实的功能不贸然删除。兼容切片与文档证据见下文。
- [x] A7 集成：改动 PHP 逐个 `php73 -l`；全 `src` PHP lint 零失败；`php73 tests/run-tests.php` 零失败、保留现有基线用例；按下文分别检查 LF 和 v84 CRLF；三项独立复核并再次检查按所有权划分的改动。正确性复核 PASS、机械复核 PASS、安全边界复核最终 PASS；复核发现的问题均已修复并复验。

## Parallel ownership

1. **网络**：`src/pocketmine/network/**`、`src/raklib/**`、`tests/AuditNetwork*Test.php`。仅防御实现和正常使用的离线测试。不改变认证密码学或旧客户端握手格式；无兼容证据时只做可兼容的预算/清理或记录待验证。
2. **玩家/库存**：`src/pocketmine/Player.php`、`src/pocketmine/{inventory,item,anticheat}/**`、`tests/AuditInventory*Test.php`。其他所有涉及 Player 的文件编辑由此切片独占；涉及存档只报告接口建议。
3. **世界**：`src/pocketmine/level/{Level,SimpleChunkManager}.php`、`src/pocketmine/{entity,block,tile}/**`、`tests/AuditWorld*Test.php`。载具双向关系优先从 Entity 层解决，勿改 Player。Sign 持久编辑是玩法决定，不擅自调整权限。
4. **持久化**：`src/pocketmine/Server.php`、`src/pocketmine/{scheduler,nbt}/**`、`src/pocketmine/utils/{Config,Utils}.php`、`src/pocketmine/level/format/**`、`tests/AuditPersistence*Test.php`。勿改 Player。对仍有数据的目录不自动删除或覆盖损坏原文件。
5. **插件 API/命令**：`src/pocketmine/{command,event,metadata,permission,plugin}/**`、`tests/AuditPlugin*Test.php`。世界切片独占 `Block.php`，如需更新由主审协调。保持监听父事件的既有行为与权限最小化，不能用删除功能代替修复。
6. **PHP 兼容**：`src/pocketmine/level/generator/noise/{bukkit,glowstone}/**`、`src/pocketmine/level/generator/object/**`、`tests/AuditCompatibility*Test.php`。修复已知八个 lint 失败、保留可工作的公开类型接口，不重写活跃地形生成器。
7. **主审**：本文件、`docs/audit-2026-11-01.md`、`docs/manual-verification.md`、`README.md`、`src/pocketmine/resources/**/world.yml` 注释和 `tools/lint-core.sh`；汇总验收、协调跨文件改动与独立复核。

## Verification

- 每个切片对其 PHP 文件运行 `php73 -l <path>`；新测试可直接 require 其文件并调用 `<Test>::run()`；不要使用系统 PHP 8。
- 集成运行 `bash tools/lint-core.sh php73`、`php73 tests/run-tests.php`、`git diff --check -- . ':(exclude)src/pocketmine/network/protocol/v84/**'`；v84 单独运行 `git -c core.whitespace=cr-at-eol diff --check -- src/pocketmine/network/protocol/v84/` 并核对 `git ls-files --eol`，避免把规定保留的 CRLF 误报为尾随空白。语法检查覆盖 `src/` 和 `tests/`，包括新增文件。独立检查正确性、测试、旧客户端/文件/插件兼容。安全改动只做防御工程与正常行为验证；不开发、执行或指导任何漏洞利用、攻击复现、载荷或目标探测。

## Implementation evidence

- 主审：README 补充离线身份、RCON 默认关闭/限制部署和本仓库无 Composer 源码测试说明，明确 `convert-format` 为保留但未实现的历史配置。人工验收指南补充正常客户端、插件、存档和 RCON 检查。17 份 `world.yml` 仅把默认新世界格式从源码未注册的 LevelDB 改回基线实际使用的 McRegion，并将 `convert-format` 标为无效；逐份对比 17/17 的非注释变化只有 `level-settings.default-format`，`CoreConfigTemplateTest` **131/131**，文档与模板 diff 检查通过。
- `tools/lint-core.sh` 使用 PHP 7.3/7.4 对 `src/` 和 `tests/` 全树语法检查；`bash -n tools/lint-core.sh` 通过，最终 `bash tools/lint-core.sh php73` 输出 **1591/1591 PHP files passed lint**。
- COMPAT-001：修复七个旧 bukkit/glowstone 噪声文件的 PHP 7.3 类型属性和工厂签名，修复 3D Simplex 采样/偏移缺陷；保留 `Object.php` 直接 include 兼容，实际基类放到新的 LGPL `GenisysObject.php`，保留字不能设置类别名。未改活跃地形生成路径，第三方插件未验证。`AuditCompatibilityNoiseTest` **11/11**，全树 lint 已含这些文件。
- A5：metadata 首次写入、按插件清理及 PHP 7.3 owner 弱引用回退；正确注册/派发继承事件并让 `HandlerList` 返回实际监听器；插件目录/提取路径约束；`/fill`、`/particle` 处理预算和完整参数校验；`/ping` 授权、`/effect` 目标权限区分。命令选择器在权限检查后再展开，整条派发共享递归预算，全部规划成功后才执行；无选择器命令保持原路径。`php73 -d phar.readonly=0` 下 `AuditPluginApiTest` **30/30**，含真实命令映射、取消/多目标/边界；保留现有 API 和运维功能。未验证 Windows 或生产第三方插件。
- A2：移动坐标/旋转在收包事件前后均检查有限值；`Item::deepEquals()` 保留 ID、伤害、NBT 与数量契约；反作弊告警不拒写、惩罚在写入前拒绝并同步权威槽。核心多槽操作通过 `CoreAtomicSlotInventory`/准备与原子提交契约完成；单槽及外部自定义库存保持原 setter 语义，无显式适配的多槽操作在写入前拒绝。新增 `InventoryDelivery` 将输出放入和来源扣除延迟到同一原子提交：拾取（箭矢/掉落物）、旧 0.11 附魔台非书/附魔书、旧 0.11 铁砧附魔书/修复和铁砧 `finishRename` 都先准备槽位变更/输入快照，事件取消、反作弊拒绝或快照过期时来源/输入/XP 不变；只有提交成功后才扣除来源、消耗输入并丢弃剩余物。`InventoryDelivery` 增加精确槽位替换、36 个核心存储槽移除/投递（排除 9 个热栏参考槽）、重复槽保护、排除槽列表和原子提交辅助；旧 0.11 三条路径改用原子替换并只在成功后扣经验，修复失败不扣耐久；铁砧成功提交后清客户端结果预览槽。`AuditInventoryRemediationTest` **66/66**，覆盖全库存剩余物、36 核心槽满时不写参考槽、取消/惩罚拒绝、铁砧输入保留、客户端预览清空包、旧协议附魔台/铁砧附魔书/铁砧修复成功与取消状态、手持附魔书作目标时排除目标槽；`Protocol011GameplayTest` **30/30**、`CraftingRecipeIngredientTest` **11/11**。辅助层测试不等同真实客户端实体拾取生命周期；第三方插件适配需部署验证。
- A1：v84 登录压缩输入上限 128 KiB、解压输出上限 256 KiB、直入与批包共享每连接 3 次额度；RCON 改为非阻塞累计帧和短写、帧 I/O 期限；统一首次/恢复 worker 创建并在 pthreads 入口显式加载依赖，提供就绪/失败反馈及 5 秒重启退避；RakLib 发现/建连分开限额且不声称来源认证；移除未绑定的 Windows 外部防火墙调用，保留内存封禁。主审重跑 `AuditNetworkLoginTest` **7/7**、`AuditNetworkRakLibTest` **4/4**、`AuditNetworkRconTest` **10/10**；v84 CRLF 保持 `i/crlf  w/crlf`。真实 TCP 客户端、Windows 和部署中 worker 恢复未测；帧期限不等同主线程命令端到端期限。
- A3：限制 raw 方块/光照 Y 坐标并按区块清理方块缓存；修复 Boat 赋值、乘客/载具双向解绑、马 AI、矿车摩擦及海绵识别静止水；修复熔炉 `MaxTime`、进度分母与槽位扫描边界，统一容器槽位解析并容错损坏的展示框/刷怪笼字段。区块请求增加单调 token：缓存失效会移除未完成任务，旧 token 回调/完成/失败被忽略，异步任务捕获异常返回失败哨兵并由 Level 精确 token 清理后 5 秒重试；provider/task 保留第四参数排序并传递第五 token，兼容旧两参数调用。`AuditWorldTest` **52/52**，stderr 为空。
- A4：玩家 YAML 迁移先写入并回读 `.dat`，成功后才把原 YAML 改名归档；失败保留原文件并禁止不安全继续。同路径异步写入保持提交顺序，同步读/关服等待并传播失败；损坏的原文件不静默重建。LevelDB 生成只在空目录初始化，失败保留部分目录且元数据最后原子发布；`isValid()` 检查 `level.dat`、`db/CURRENT` 和元数据边界；LevelDB 所有区块数据/实体/tile 写入和删除均检查返回值并抛错；McRegion/McRegion 区域头与索引及磁盘 NBT 增加边界检查；压缩/磁盘 NBT 和 `level.dat` 输出均设字节预算，原子写失败上报。`AuditPersistenceTest` 在本机 PHP 7.3 环境为 **27/27**（`leveldb` 已加载并定义 `LEVELDB_ZLIB_COMPRESSION`，因此条件用例 `bedrock_requires_optional_zlib_driver` 不执行；缺少该常量的环境会执行第 28 项）；真实 LevelDB 世界生成/读取/关服往返未验证，不承诺断电持久性。
- 最终机械验收（当前工作树，A2 阻断及复核跟进修复后）：`php73 tests/run-tests.php` 最终输出 **1457/1457 passed**，stderr 为空；`php73 -d phar.readonly=0 tests/run-tests.php` **1459/1459 passed**，stderr 为空；`bash tools/lint-core.sh php73` **1591/1591 PHP files passed lint**；`AuditInventoryRemediationTest` **66/66**、`AuditWorldTest` **52/52**、`AuditPersistenceTest` **27/27**（条件用例按扩展能力跳过）、`AuditNetworkRconTest` **10/10**、`AuditNetworkLoginTest` **7/7**、`AuditNetworkRakLibTest` **4/4**、`AuditPluginApiTest`（Phar）**30/30**、`AuditCompatibilityNoiseTest` **11/11**、`CoreConfigTemplateTest` **131/131**、`Protocol011GameplayTest` **30/30**、`CraftingRecipeIngredientTest` **11/11** 均通过。非 v84 `git diff --check -- . ':(exclude)src/pocketmine/network/protocol/v84/**'` 与 v84 `git -c core.whitespace=cr-at-eol diff --check -- src/pocketmine/network/protocol/v84/` 均退出 0；v84 `LoginPacketV84.php` 保持 `i/crlf  w/crlf`；暂存区为空。
- 独立复核记录：机械测试复核 PASS（lint **1591/1591**、标准 **1448/1448**、Phar **1450/1450**，目标测试全部通过，无暂存、受保护未跟踪文件未改动）；正确性/范围复核 PASS（A1–A7 实现范围及测试复现，无阻断）。安全边界复核首轮 FAIL 指出铁砧预览清空、旧 0.11 写入失败处理两项阻断，第二轮指出 9 个热栏参考槽误入投递边界及排除槽列表被按 map 使用两项；四项修复后最终复核 **PASS**，确认 36 个核心槽边界、排除列表值语义、无重复 `validateTransactionItem`、`commitChanges` 所有权检查及新增回归，无阻断。
- 主审用 `git archive 98de24c src` 与工作树分别运行 `php73 tools/bench_core_worldgen.php <root> 2`，四个固定场景各两次，包含八邻区块场景；8/8 组完整 `PopulationTask` 序列化输出 SHA-256 相同。此处仅验证输出，不作性能结论。

## 审计追踪

| 本轮发现 | 对应历史条目 | 本轮处理范围 |
|---|---|---|
| NET-001–005 | SEC-001–004、SEC-021、SEC-022–025 | 加入登录预算、RCON 帧读写与恢复修复；保留离线身份和旧握手。RakLib 限额并不是来源认证；不清理操作系统中已经存在的规则。 |
| PLAYER-001、INV-001/002 | BUG-001、BUG-002、SEC-009 | 清理玩家时间戳和移动输入的确认缺陷；修复物品比较、写入拒绝与核心事务。未重新定义交互距离阈值。 |
| WORLD-001–004、TILE-001 | SEC-018、BUG-005/006、BUG-029 | 载具、raw 方块边界和缓存、海绵及熔炉修复。告示牌权限（BUG-021）未改。 |
| SAVE-001/002、STORE-001–003 | SEC-007、BUG-025、MISS-004 | 修复文件写入排序、失败反馈和区域读取；为磁盘 NBT 和元数据发布补防护。未承诺备份策略或断电持久性。 |
| META-001/002、EVT-001、CMD-001–003 | BUG-012/013 与本轮新增项 | 修复 metadata、事件和确认的命令契约；旧条目中其他子问题不据此关闭。 |
| COMPAT-001、运维文档 | HYG-004/005 | 修复 PHP 7.3 语法、增加本地 lint、说明历史配置；未增加 CI，未删除保留的 API 和配置键。 |

## Out of scope

不改参考树、第三方插件或真实数据；不启动线上服务；不强制推送或合并。不推断实际网络影响、真实客户端兼容性或未测平台能力。未证实的功能/产品决定先记录证据，不做不可逆修改。

## Blockers

首轮三类阻断（A2 事务/拾取消耗、A3/A4 区块请求 token、A5 授权与展开顺序、A1 RCON 线程/恢复）均已补修；安全边界复核提出的四项 A2 问题（铁砧结果预览清空、旧 0.11 附魔台/铁砧写入失败处理、热栏参考槽边界、排除槽列表）均已修复并通过 `AuditInventoryRemediationTest` **66/66**、全套 **1457/1457** 和最终安全复核 PASS。当前没有已知代码阻断。

- 默认新世界格式改回基线实际使用的 McRegion：逐份与基线对比，17/17 份模板仅有一个非注释变化，即 `level-settings.default-format`；`CoreConfigTemplateTest` **131/131**，配置和文档 diff 检查退出 0。
- A2 的 `CoreAtomicSlotInventory` 为显式适配契约：核心整组写入前不调用自定义 setter，提交后通知；不采用适配的未知插件多槽操作在写入前拒绝，单槽保持既有接口。`InventoryDelivery` 最近新增精确槽位替换、36 个核心存储槽移除/投递（排除 9 个热栏参考槽）、重复槽保护、值和排除列表归一化与原子提交辅助；旧 0.11 附魔台/铁砧路径与铁砧预览清空、36 槽边界及手持目标排除均由 `AuditInventoryRemediationTest` **66/66** 覆盖。离线测试仍不等同真实客户端的拾取实体/网络生命周期，适配插件需实际部署验证。
- 复核提示的非阻断兼容/边界事项保持记录：未适配第五 token 的第三方自定义 `LevelProvider` 回调可能被忽略（内置 provider 已传递 token，需部署验证）；`loadChunkFromProvider()` 初始化异常时缓存边界和 `sendNextChunk()` 延迟队列重扫属于边缘鲁棒性/性能事项；真实 LevelDB/网络/Windows/第三方插件仍需人工验证。
- A3/A4 已补齐异步区块发送的请求 token、缓存失效清理、过期回调/失败反馈隔离与 5 秒重试，并验证了同步/异步 provider 的排序与 token 参数传递；`AuditWorldTest` **52/52** 通过，stderr 为空。
- A1 的 v84 登录/批包预算、RCON 非阻塞帧与短写、线程入口显式依赖、启动/退出失败反馈和重启退避已落地；`AuditNetworkLoginTest` **7/7**、`AuditNetworkRakLibTest` **4/4**、`AuditNetworkRconTest` **10/10** 通过。离线测试覆盖真实线程入口及正常帧输出，不监听网络；真实客户端互通、Windows 和部署中的 worker 恢复仍需人工验证。
- A4 的 LevelDB 验证和元数据原子发布、写入返回值检查、YAML 迁移顺序、同路径异步提交顺序与关服等待已落地；`AuditPersistenceTest` 在本机 PHP 7.3 为 **27/27** 通过（条件扩展缺失用例按环境跳过）。真实 LevelDB 世界生成/读取/正常关服重启未验证；不承诺断电持久性。
- 未把核心事务的离线结果外推到真实客户端玩法或第三方库存实现；未验证平台/部署事项列于下一节。

## 部署验证与产品决定

- 真实 v11/v70/v84 客户端、实际 RCON worker 恢复、Windows，以及部署使用的第三方插件尚未验证，参见[人工验收](../manual-verification.md#6-2026-12-20-审查修复的兼容性验收)。
- 本机 PHP 7.3 加载了 LevelDB 扩展并定义 `LEVELDB_ZLIB_COMPRESSION`，但自动化未覆盖真实 Bedrock 世界往返。升级前仍应在实际部署环境中对世界副本完成生成/读写与正常关服重启验证。
- 不改变离线身份模式，不新增 RakLib 来源认证，不改变告示牌跨重载编辑规则，不擅自删除兼容配置或插件 API。

## Summary

审查修复全部确认项已落入共享工作树，并通过机械、正确性/范围、安全边界三项独立复核（安全边界复核提出的 A2 问题及边界问题均已修复并最终 PASS）。最终机械证据：标准套件 **1457/1457**、Phar 套件 **1459/1459**、全树 lint **1591/1591**、`AuditInventoryRemediationTest` **66/66**，LF/v84 diff 检查通过，v84 CRLF 保持，暂存区为空。已修复问题包括网络预算/RCON/帧边界、玩家移动与物品合同/反作弊拒写、核心原子库存与旧 0.11 附魔台/铁砧路径、世界/实体/方块/tile、存档排序与失败传播、LevelDB/区域/NBT 边界、插件 API/命令权限预算、PHP 7.3 兼容与文档/模板。需要人工验证的真实客户端、真实 RCON 部署、Windows、真实 Bedrock LevelDB 世界及第三方插件/自定义 provider 限制已记录在上一节；当前工作树**未暂存、未提交、未推送**，受保护未跟踪文件保持未改动。
