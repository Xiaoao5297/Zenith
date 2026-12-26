# Zenith 安全、缺陷与功能范围审查

## Objective

对当前 `perf/core-optimization` 分支开展只读审查，按优先级找出真实 bug、安全风险、以及有依据的功能新增/删除建议。多名审查员并行负责互不重叠的核心目录；主审汇总、排除重复及已知问题、复核高风险结论。本轮不直接修改生产代码、不暂存或提交审查发现。

## Acceptance

- [x] A1：收到 5 份切片报告与 1 份独立总复核报告；范围、检查方法和结论见下方「审查覆盖」。
- [x] A2：下方逐条记录保留项的源码证据、前提、影响、严重度、置信度及修复建议；条件风险和功能取舍独立列出。
- [x] A3：按当前源码区分旧条目已修、部分解决、仍存在和本轮新增；见下方「历史审计对照」。
- [x] A4：独立总复核静态核实了本报告唯一 P1 项（RCON 帧读取）及争议项；降低证据不足的结论，不将风险写成已观察到的攻击或故障。
- [x] A5：主审及独立总复核的离线测试均为 `1252/1252 passed`；全树 PHP 7.3 lint 为 `1509/1517`。`git diff --check`、`git diff --name-only`、`git diff --cached --name-only` 均无输出；生产源码不变。

## Phase 0 baseline / constraints

- 仓库 `/home/xiaoao/work/github/Zenith`；分支 `perf/core-optimization`；开始时 HEAD 与 origin 均为 `98de24c81b10360e6b26115d36b5a1478af23e04`。
- `git status --short --branch` 显示无受跟踪文件改动，只有预先存在且必须保留的未跟踪项：`.opencode/skills/frontend-slides/`、`HANDOFF.md`、`docs/incore/`、`index.html`、`tools/bench_chunk.php`。
- 代码树有 1,517 个 PHP 文件；测试入口 `php73 tests/run-tests.php`；运行时 PHP 7.3.33。仓库无 Composer/PHPUnit/构建步骤，兼容 PHP 7.3/7.4。
- `docs/audit-2026-11-01.md` 已有 SEC/BUG/TRIM/MISS 等历史条目；`docs/manual-verification.md` 是人工验证指南。必须用当前源码核证，识别已解决、未解决、陈旧或不准确条目。
- 只读防御性审查，不在本轮修复代码、不触碰上游只读参考树；不构造攻击输入、不编写利用代码、不复现漏洞或探测运行中的目标（包括本地服务）。

## Work slices (non-overlapping)

1. **网络、登录与传输安全**：`src/pocketmine/network/**`、`src/raklib/**`。重点：包长度/解析、压缩与解压、登录/JWT、RCON、连接生命周期和资源耗尽。
2. **玩家、物品与反作弊正确性/安全**：`src/pocketmine/Player.php`、`src/pocketmine/inventory/**`、`src/pocketmine/item/**`、`src/pocketmine/anticheat/**`。重点：授权、输入校验、库存/战斗/移动边界、空值/状态机 bug。
3. **世界、实体、方块和生成器**：`src/pocketmine/level/**`（不含切片 4 的 `level/format/**`）、`src/pocketmine/entity/**`、`src/pocketmine/block/**`、`src/pocketmine/tile/**`。重点：越界、区块/世界状态、资源耗尽、确定性和玩法回归。
4. **服务端生命周期、并发、配置与持久化**：`src/pocketmine/Server.php`、`src/pocketmine/scheduler/**`、`src/pocketmine/plugin/**`、`src/pocketmine/utils/**`、`src/pocketmine/permission/**`、`src/pocketmine/nbt/**`、`src/pocketmine/level/format/**`。重点：文件路径/原子写、配置降级、线程同步、异常处理、数据损坏/OOM。
5. **命令/API 与功能范围**：`src/pocketmine/command/**`、`src/pocketmine/event/**`、`src/pocketmine/metadata/**`、`src/pocketmine/OfflinePlayer.php`、`src/pocketmine/IPlayer.php`，并只读检查根 README、TODO 与资源模板。重点：命令权限、危险操作、dead/incomplete/重复功能；提议添加/删除功能必须说明用户影响、依赖/调用引用和兼容性。
6. **独立总复核/测试覆盖差距**：只读检查历史审计的当前状态与前 5 个切片的最终 findings；不重复全树搜索，负责挑战证据、优先级和严重度，指出遗漏的重要攻击面。

审查员不得改文件、跑破坏性命令、推送、合并或更改配置。第 6 切片仅复核其他审查员报告，使用其报告后才开始，避免与初审争抢同一工作。

## Review method / report format

- 每个切片至少进行定向 grep/源码阅读，并结合关联测试或调用链验证；只依据当前 HEAD，不把历史审计条目直接照搬。
- 每条发现格式：`ID / 类别 / 严重度(P0-P3) / 置信度(高/中/低) / 文件:行 / 受影响功能与前置条件 / 实际影响 / 源码证据或现有正常行为测试 / 防御性修复建议 / 现有文档或测试状态`。
- 只有代码证据能说明真实可达路径时才列为发现；安全风险区分可利用漏洞与一般 hardening；功能建议说明留存/删除/新增的明确理由，避免仅因旧或未使用即建议删除。
- 报告必须将“已证实”“待验证”“设计/产品决策”分开，并给出各自覆盖范围和未检查内容。

## Verification plan

- 开始基线：`git status --short --branch`、`git rev-parse HEAD`、PHP 文件数；已收集，记录于本节上方。
- 全量只读回归：`php73 tests/run-tests.php`；基线结果 `1252/1252 passed`。该测试检查既有离线行为，不等同安全审计完整性。
- 发现复核：按报告的路径/行号重新读取生产代码与正常调用链；安全项通过静态证据交叉复核，不构造漏洞复现、载荷或攻击流程。
- 最后状态：`git status --short --branch`、`git diff --check`、`git diff --name-only`、`git diff --cached --name-only`；期望仅保留开始时既存 untracked 和本报告，无受跟踪差异、无 staged 文件。

## Out of scope

- 不实施任何 bug fix、安全 hardening、功能新增/删除或权限/配置改动。
- 不审阅 `docs/lycore/`、`docs/SCAXE-GO-CE/`、`docs/remapped_server_1.7.10/` 上游参考树，不扫描第三方插件包及运行中服数据。
- 不声称离线审计证明不存在漏洞；不在生产服验证，不泄露或公开可武器化攻击细节。
- 不暂存或提交本计划/审查报告，除非后续另有明确授权。

## Blockers

只读审查无阻塞。8 个现有 PHP 7.3 lint 失败是交付兼容性发现，不是将本轮审查停在中间状态的理由。未覆盖真实客户端、部署环境或实际存储故障。

## Findings

未确认 P0。P1 是优先处理的可用性缺陷；P2 是主要正确性问题或有明确前提的防御缺口；P3 是影响较小的契约/玩法问题。置信度表示对源码结论的把握，不代表真实部署影响已实测。下列源码路径默认相对于 `src/pocketmine/`。

### 已确认的缺陷与防御缺口

| ID · 类别 · 严重度／置信度 | 前提、源码证据与影响 | 修复与验证方向 |
| --- | --- | --- |
| NET-002 · 可用性 · P1／高 | 启用 RCON 时，`network/rcon/RCONInstance.php:48–74,110–123` 的收发帧长度定义不一致；头部短读不累计，读正文没有读取截止时间。可影响正常分段请求与 worker 可用性。 | 正确累计完整帧，加读取预算和截止时间；覆盖正常分段、连续帧及短读。 |
| NET-003 · 恢复 · P2／高 | 启用 RCON 且 worker 终止时，`network/rcon/RCON.php:48–50,80–86` 的重建调用与 `RCONInstance.php:30–38` 签名不匹配。漏传 logger 使实参错位；第四个形参有默认值，不是已确认的参数数量异常。 | 统一首次和重建的创建函数，覆盖恢复路径。 |
| NET-001 · 防御性预算 · P2／高 | `network/protocol/v84/LoginPacketV84.php:41–59` 在登录阶段允许最多 64 MiB 解压输出；`network/RakLibInterface.php:142–160` 单独解码，不经过普通批包预算。不是无限解压；未测实际资源影响。 | 为登录建立单独合理的输入、输出和连接预算，核对正常旧客户端兼容性。 |
| PLAYER-001 · 防御性校验 · P2／高 | 移动处理 `Player.php:4592–4652` 在更新玩家/载具状态前没有统一检查坐标和旋转是否为有限数；影响范围未实测。 | 在副作用前统一校验并保持权威状态；覆盖各协议正常移动。 |
| INV-001 · 物品相等语义 · P2／高 | `item/Item.php:1844–1853` 的 NBT 回退不尊重 ID、启用的伤害或数量检查；`inventory/SimpleTransactionGroup.php:91–121` 依赖该比较。已确认比较契约错误，未证实刷物。 | 先匹配身份及参数指定的值，再选择 NBT 比较方式；为比较器和正常事务添加回归。 |
| INV-002 · 反作弊正确性 · P2／高 | punish 模式下，`inventory/PlayerInventory.php:243–250`、`inventory/BaseInventory.php:149–159` 先调用检查，再写入。`anticheat/check/ItemCheck.php:114–116` 对尚未提交的变更尝试清理，外层仍提交。初报「遗漏热栏」不成立：`BaseInventory.php:334–355` 遍历的是原始槽位，不按热栏映射筛选。 | 在写入前执行明确的拒绝判定，分离告警和拒绝语义；分别测试 alert、punish。 |
| SAVE-001 · 异步写入可观测性 · P2／高 | 配置、玩家数据使用异步保存时，`scheduler/FileWriteTask.php:36–70` 不向主线程报告失败并吞掉异常。写盘失败可能对运维不可见。 | 回传失败阶段、记录日志、保留未保存标记；加入写入结果测试。 |
| STORE-001 · 区域恢复 · P2／高 | 已存在但头部过短的 McRegion 数据仍进入固定长度解析，见 `level/format/mcregion/RegionLoader.php:36–49,247–255`；可造成加载失败，不推断级联毁档。 | 在读取索引前验证头部和条目，保留原文件并明确拒绝或隔离；不静默重建。 |
| WORLD-001 · 载具状态 · P2／高 | 骑乘后 `entity/Boat.php:107–116` 错用赋值，链接非空时把 `linkedType` 清零却保留对象引用；`entity/Entity.php:2257–2258,2413–2416` 的解绑条件和 `Player.php:5367` 的下船路径可能留下反向链接。赋值结果为假，不是骑乘时必然开始老化。 | 用比较替换赋值，覆盖正常骑乘、下船、断线及双向关系清理。 |
| WORLD-002 · 方块 API 契约 · P2／高 | raw 方块接口对 Y 取掩码，导致越界 Y 指向其他层，见 `level/Level.php:2697–2721,2769–2783`、`level/SimpleChunkManager.php:57–105`。常规 `getBlock()`、`setBlock()` 有边界判断。 | 明确 raw 接口越界契约，检查依赖掩码的调用者后统一有界行为。 |
| WORLD-003 · 方块缓存 · P2／高 | 替换或卸载已有区块时，`level/Level.php:3034–3067,4009–4011` 清区块缓存但不清方块缓存；`1851–1867` 优先读取缓存，可能返回旧方块。 | 按区块清理相关方块缓存，覆盖正常替换和卸载重载。 |
| WORLD-004 · 海绵玩法 · P3／高 | 正常放置或更新时，`block/Sponge.php:29–39,50–58` 只识别流动水 ID，静止水不被清理。 | 统一识别两类水；补玩法回归。 |
| META-001 · 插件 API · P2／高 | 首次写入 metadata key 时，`metadata/MetadataStore.php:49–56` 初始化存储对象但未给随后被写入的局部变量赋值，导致首次值未存入目标对象。 | 使用同一存储对象，增加写入、覆盖、读取、删除回归。 |
| META-002 · 运行环境 · P2／高 | `metadata/MetadataValue.php:30–38` 构造时依赖 `WeakRef`；本机 PHP 7.3.33 的 `class_exists` 检查为 false，不代表所有定制 PHP 环境都缺该扩展。 | 明确扩展依赖或提供兼容实现并验证插件生命周期。 |
| EVT-001 · 插件事件 API · P2／高 | 插件注册具体子事件时，`plugin/PluginManager.php:782–800` 拒绝继承的 `handlerList`；`event/entity/EntityDamageByEntityEvent.php:27` 是实例。 | 先明确父子事件订阅规则，补注册、派发和取消回归。 |
| CMD-001 · 特权路径约束 · P2／高 | `command/defaults/LoadPluginCommand.php:18–30` 已检查权限，但没有强制候选插件路径落在插件根目录；`permission/DefaultPermissions.php:142` 默认 OP。不是已证实的未经授权执行。 | 对候选路径规范化并验证目录边界，保留命令和明确错误反馈。 |
| CMD-002 · 特权命令预算 · P2／高 | `command/defaults/FillCommand.php:45–100` 在第一次循环迭代后即返回或执行写入，实际上未逐项校验六个坐标；提前读取块参数，三重循环无工作量上限，且包装方法忽略底层写入结果。前提是调用者有权限。 | 完整校验参数、坐标与体积，传播真实写入结果；需要大操作时分 tick 并报告进度。 |
| CMD-003 · 权限契约 · P3／高 | `command/defaults/PingCommand.php:20–40` 不执行已声明权限；`command/SimpleCommandMap.php:295–306` 直接执行，`permission/DefaultPermissions.php:141` 默认开放。影响显式撤销权限的部署。 | 执行权限检查；是否区分查询自己和他人由项目决定。 |
| COMPAT-001 · PHP 兼容 · P2／高 | PHP 7.3.33 下，旧噪声类的类型属性与保留类名 `Object` 共 8 处源文件不能通过 lint。未证明默认启动会加载它们。 | 若属于支持 API 则修到 7.3 兼容；否则先查插件引用再弃用。 |

### 条件风险与未定项

| ID · 优先级／置信度 | 前提与静态证据 | 后续处理 |
| --- | --- | --- |
| SAVE-002 · P2／中 | `Server.php:1433–1447` 玩家档案异步写入，`scheduler/AsyncPool.php:90–104` 可选不同 worker；同路径快照重叠时无顺序保障，未观测到实际旧快照覆盖。 | 按路径排序或合并任务，关服确认最终保存结果。 |
| STORE-002 · P2／高 | `level/format/leveldb/LevelDB.php:87–131` 新建世界仍直接写 `level.dat`；生成中断时可能留下部分文件，不等同于正常保存路径。 | 原子发布元数据并传播失败；不要自动删已有数据。 |
| STORE-003 · P2／高 | `nbt/NBT.php:482–484` 在处理磁盘或导入的压缩 NBT 时缺少解压输出预算；已有限制的是后续解析。未证实存在网络入口。 | 按数据来源设预算，保留合法大存档的明确兼容策略。 |
| TILE-001 · P3／中 | `tile/Furnace.php:47–49,136–154,208–210` 的缺省 `MaxTime` 使用 `BurnTime` 作为内部标签名，槽位扫描包含 `getSize()`。旧存档及直接 tile API 边界需核实；未确认普通三槽流程丢物或崩溃。 | 补旧档的进度往返测试、校验分母和槽位边界。 |
| NET-004 · 未评级／中 | `src/raklib/protocol/OPEN_CONNECTION_REQUEST_1.php:36–44`、`OPEN_CONNECTION_REQUEST_2.php`、`UNCONNECTED_PING.php:40–48` 已验证 MAGIC；来源验证和响应预算属于协议兼容及部署防护议题。 | 先确认旧客户端约束，评估增加防护的兼容性；不据此断言可利用。 |
| NET-005 · 未评级／中 | `network/RakLibInterface.php:170–177` 的 Windows 系统封禁没有对应清理；当前源码未找到 `netshBlock` 的初始化或默认启用。 | 验证是否仍有实际支持的启用方式；若保留，加入到期与退出清理。 |

初审还记录了权限树、粒子数量、调度器关闭、损坏 tile 数据、若干 metadata 辅助方法和玩法边界线索。本轮未将这些未完成独立复核的线索升级为最终高优项。告示牌 `tile/Sign.php:31–34` 不保存 `Creator`，而 `Player.php:6118–6120` 用它允许编辑；重载后是否应允许编辑需先确认产品规则。

### 历史审计对照

| 历史编号 | 当前结论 |
| --- | --- |
| SEC-001 / SEC-007 | 普通批包在 `network/Network.php:259–266,391–409` 已有预算；v84 登录单独解码仍需收紧（NET-001）。NBT 总标签上限已有 `tests/NbtLimitTest.php` 覆盖；磁盘数据的解压预算仍属另一问题（STORE-003）。 |
| SEC-002 | 不沿用旧共享响应槽结论；当前 monitor 和 `responseReady` 已改变该路径（`RCONInstance.php:167–190`、`RCON.php:87–111`）。新发现 NET-002、NET-003 是独立问题。 |
| SEC-003 / SEC-004 / SEC-021 | 当前明确采用离线身份设计，v84 的 token/JSON 解析路径已经改写；旧 JWT 缺陷不原样复报。RakLib「无 MAGIC 校验」已过时；来源验证另列为设计议题。 |
| SEC-006 / SEC-008 / SEC-009 / SEC-012 | 配方缺格、创造物品使用服务端原型及 `/oplist` 权限检查的历史实现已修正；库存钩子已加入，但 punish 的提交顺序缺口仍在（INV-002）。INV-001 是独立比较契约问题。 |
| SEC-018 / SEC-020 / SEC-022–025 | 船移动已有限距，`Session::isActive()` 已存在，重传、分片和缓存已具备相应校验或限制；不照搬旧实现描述。Boat 链接状态和 Windows 封禁清理分别记录为 WORLD-001、NET-005。 |
| BUG-005 / BUG-006 / BUG-012 / BUG-013 / BUG-021 | 熔炉问题重述为存档与槽位边界；`/ping` 缺检查仍在；`effect.other` 父节点仍值得复核；告示牌保留为产品决策。 |
| BUG-025 / BUG-029 / MISS-004 | Anvil 已有短文件防护；McRegion 现存短头仍需处理。LevelDB/McRegion 正常 level.dat 保存已原子化，LevelDB **生成**不同；方块缓存仍存在失效缺口。 |

其余确认项是本轮基于当前源码建立的发现，不从旧条目继承严重度。回归建议不代表已新增测试。

### 功能增删建议

- **增加**：存档写入结果与关服确认；RCON 读写预算；登录及管理命令的独立资源预算；PHP 7.3 全树语法检查和插件 API 回归。离线身份模式应在部署文档中显式说明。
- **保留并修复**：RCON、`/loadplugin`、`/fill`、metadata 和事件 API。它们服务于运维或插件兼容，不应因为内部缺陷就直接删除。RCON 未使用的部署应保持默认关闭。
- **考虑弃用**：`resources/world.yml:34–35` 的 `convert-format` 在源码搜索中只见于资源模板，且注明未实现。建议先标记为无效/保留历史配置兼容，不要让用户误以为会迁移存档；确认无外部消费者后再移除。对未被当前生成器引用的旧噪声类及 `netshBlock`，同样先查插件/部署依赖；本轮无足够依据直接删除。

### 审查覆盖与验收证据

| 审查切片 | 方法与证据 | 主要结果 |
| --- | --- | --- |
| 网络 / RakLib | 定向检索、读取解码/线程调用链、历史对照、245 个 PHP 文件 lint 通过 | 登录预算、RCON 帧读取和恢复；部署条件项单列 |
| 玩家 / 库存 / 反作弊 | 定向读取网络转入玩家、事务和写槽链；226 个 PHP 文件 lint 通过 | 移动校验、物品比较、punish 写入顺序 |
| 世界 / 实体 / 方块 / tile | 读取载具、区块、方块与存档字段；最近的生成器回归通过；目标 PHP lint 通过、全切片发现 8 个已有错误 | 链接关系、方块缓存和 Y 边界；未发现近期 Gorigional 优化引入的新问题 |
| 生命周期 / 持久化 | 调度、provider、NBT 静态调用链及历史提交；切片 lint 101 个文件通过 | 保存结果、快照顺序、存档输入预算与恢复 |
| 命令 / API / 功能 | 读取注册、权限、事件、metadata 和资源模板；命令/事件/metadata lint 207 个文件通过 | 管理命令边界、metadata/事件 API、保留与弃用建议 |
| 独立总复核 | 第二次静态对照关键源码；重跑离线测试和全树 lint，确认工作区差异为空 | 确认 P1 RCON；下调未经实测的安全影响；纠正 Boat 老化、热栏清理的初报 |

- `php73 tests/run-tests.php` → `1252/1252 passed`（主审、多个切片、独立总复核）。不等同于真实客户端互操作或安全测试覆盖。
- 对 `git ls-files` 枚举的 `src` 下 PHP 文件逐文件执行 `php73 -l` → `1509/1517` 通过。失败：`level/generator/noise/bukkit/{BaseOctaveGenerator.php:10,NoiseGenerator.php:10,PerlinNoiseGenerator.php:9,SimplexNoiseGenerator.php:46,SimplexOctaveGenerator.php:26}`、`level/generator/noise/glowstone/{PerlinOctaveGenerator.php:44,SimplexNoise.php:21}`、`level/generator/object/Object.php:28`。前七个是 PHP 7.3 不支持的类型属性，不是仅 PHP 8 才支持。
- `git status --short --branch` 仅列原有未跟踪文件和本报告；`git diff --check`、`git diff --name-only`、`git diff --cached --name-only` 无输出。初审/总复核的 `FAIL` 标签分别包含已发现缺陷或当时报告未归档的原因，不是对最终审查记录或已有测试的统一判定。

## Summary

在 `98de24c81b10360e6b26115d36b5a1478af23e04` 完成 5 个初审切片及第 6 个独立总复核。优先修复已启用 RCON 部署的帧读取与 worker 恢复；默认配置下优先修复库存比较/提交、持久化失败报告与区块缓存。插件 API 和 PHP 7.3 兼容性可独立成批处理。本轮只新增这份未跟踪的报告，未修改源码、配置或测试，未暂存、提交、推送。剩余不确定性：真实客户端、第三方插件、实际磁盘和线程运行状态以及部署前提均未实测。
