# 2026-12-26 核心功能测试（世界生成 / 网络通讯 / 持久化）

## Objective

为 Zenith 增加可独立离线运行的**核心功能测试**，验证世界生成、网络协议/RakLib 会话、区块持久化等主干功能的正确性，而不是继续追加单 bug 回归用例。测试必须遵守仓库零依赖约定，保持 PHP 7.3 语法兼容，且不得修改现有测试或引入运行时依赖。

## Acceptance Criteria

1. 新增 `tests/FunctionalWorldGenerationTest.php`：
   - 验证内置生成器注册表（flat/normal/hell/nether/void/gorigional/ender/skyworld）可解析到正确类。
   - 对 Flat、Void、Normal、Nether、Skyworld、Ender（以及 Gorigional 的基本地形约束）执行真实 `init` + `generateChunk`，验证地形结构、边界、生物群系/光照、确定性与不同种子差异。
   - `php83 tests/run-tests.php` 中该文件所有用例 PASS。
2. 新增 `tests/FunctionalNetworkTest.php`：
   - 覆盖离线 RakLib 发现、Open Connection 1/2、Client Connect/Server Handshake、Client Handshake/Open Session、Ping/Pong、可靠有序 DATA 路由、分片与重组、ACK/NACK/重传/窗口行为。
   - 覆盖 `Network` 批量包解压/帧解析/包解码/翻译/分发（core、v84、v11），以及畸形包、嵌套 batch 拒绝等错误路径。
   - `php83 tests/run-tests.php` 中该文件所有用例 PASS。
3. 新增 `tests/FunctionalPersistenceTest.php`：
   - 使用真实 NBT/Anvil/McRegion 代码完成多区块、多类型方块、meta、生物群系、光照与区块坐标的写入/重开/读取往返验证，并验证损坏/缺失条目的边界行为。
   - `php83 tests/run-tests.php` 中该文件所有用例 PASS。
4. 全量测试通过：`php83 tests/run-tests.php` 退出码 0，无 FAIL，总断言数高于基线 1480。
5. 静态检查通过：`bash tools/lint-core.sh php83` 退出码 0；新增文件 `php83 -l` 无语法错误；新增源码保持 PHP 7.3 可解析（不使用 PHP 8 专有语法）。
6. 不修改 `src/` 行为（除非测试暴露真实缺陷且经确认必须修复；默认仅新增测试文件）；不修改已有测试；不提交/不暂存无关工作区文件。

## Current State / Constraints

- 仓库：`/home/xiaoao/work/github/Zenith`，PocketMine-MP 分叉，纯 PHP，无 Composer/PHPUnit。
- 基线：`php83 tests/run-tests.php` 1480/1480 PASS；`php83` 为 8.3.38。
- 测试约定：`tests/<Name>Test.php`，类名与文件名一致，唯一入口 `public static function run() : array`，返回 `[name, pass, detail]` 数组；测试自行加载所需源码，不启动服务器。
- 代码风格：Tab 缩进，`if(`/`foreach(` 无空格，`}else{`/`}catch(...){` 同行，返回类型 ` : string`，PHP 7.3 语法。
- 现有可复用模式：`GorigionalChunkTest.php` 的 `BaseFullChunk`/`ChunkManager` 测试替身；`AuditNetworkRakLibTest.php` 的离线 `UDPServerSocket`/`SessionManager` 替身与反射驱动；`AuditNetworkLoginTest.php` 的无构造 `Player`/`Network`；`AuditPersistenceTest.php` 的临时目录与 region 读写。
- 协议 v84 文件为 CRLF，不应改动。
- 工作区已有无关未跟踪文件（`.opencode/skills/frontend-slides/`、`HANDOFF.md`、`docs/incore/`、`index.html`、`tools/bench_chunk.php`），保持不动。

## Task List / File Scope

- T1（impl 切片 A）：`tests/FunctionalWorldGenerationTest.php`
  - 自包含 autoloader（`pocketmine\` -> `src/pocketmine/`），避免重复 require 冲突。
  - 复用/实现功能测试专用 chunk/level 替身（类名带 `FunctionalWorld` 前缀）。
  - 注册内置生成器并验证每个世界类型。
  - 重点断言：Flat 层序；Void 单方块；Normal 基岩/海平面/生物群系/确定性/种子差异；Nether 上下基岩、岩浆高度、光照；Skyworld 主岛/远空岛；Ender 末地石与中心/远方差异；Gorigional 基岩/洞穴/确定性。
- T2（impl 切片 B）：`tests/FunctionalNetworkTest.php`
  - 自包含 `pocketmine\` + `raklib\` autoloader/require。
  - RakLib 离线握手与可靠传输功能测试（假 UDP socket、假 RakLibServer、测试用 SessionManager/Session）。
  - Network 批处理功能测试（core/v84/v11 包解码翻译、畸形与嵌套拒绝、包池克隆/编码往返）。
  - 避免依赖真实服务器、真实 UDP、线程或外部网络。
- T3（impl 切片 C）：`tests/FunctionalPersistenceTest.php`
  - 自包含 NBT/format/provider 加载。
  - 功能往返：多个区块、多类方块与 meta、biome、sky/block light、坐标映射、重新打开 region 后读取一致。
  - 边界：未写区块返回 null、越界/截断保护（只做只读验证，不依赖易碎实现细节）。
- T4（主 agent）：验收与文档更新（如需同步 AGENTS/README 的断言计数，只改明确位置）；运行全量测试与 lint；写入验收证据与总结。

## Parallel Slices (no file overlap)

- 切片 A（impl subagent）：仅拥有 `tests/FunctionalWorldGenerationTest.php`。
- 切片 B（impl subagent）：仅拥有 `tests/FunctionalNetworkTest.php`。
- 切片 C（impl subagent）：仅拥有 `tests/FunctionalPersistenceTest.php`。
- 主 agent：仅拥有 `docs/nightshift/2026-12-26-functional-tests.md`（及必要时文档计数更新，先检查再改）。

每个切片必须只改自己拥有的文件；若发现源码缺陷，先在报告中给出复现证据，不直接改 `src/`。

## Verification Plan

- 单文件语法：`php83 -l tests/FunctionalWorldGenerationTest.php`、`php83 -l tests/FunctionalNetworkTest.php`、`php83 -l tests/FunctionalPersistenceTest.php`。
- 全量：`php83 tests/run-tests.php`，期望退出码 0，总通过数 > 1480，新增三个测试类全部 PASS。
- 静态：`bash tools/lint-core.sh php83`，期望退出码 0。
- 回归关注：已有测试无 FAIL；新增测试在 PHP 7.3 语法下可解析（必要时 `bash tools/php-matrix.sh`，若环境缺少旧 PHP 则以 lint/语法审查替代并记录）。
- 审查重点：测试是否真正执行生产代码路径而非仅测替身；断言是否覆盖功能契约与边界；是否依赖偶然实现细节/硬编码随机值；临时文件清理；autoloader/全局状态是否污染其他测试。

## Out of Scope

- 不重构现有单 bug 回归测试。
- 不引入 PHPUnit/Composer/CI。
- 不改服务器启动流程、协议实现或世界生成算法（除非有明确阻塞缺陷并由主 agent 决定修复）。
- 不做真实网络/人工客户端联机验证（离线协议层功能测试覆盖）。

## Blockers

（空）

## Acceptance

1. **世界生成测试 — PASS**
   - `tests/FunctionalWorldGenerationTest.php` 新增 57 个用例，覆盖生成器注册表（flat/normal/default/hell/nether/void/gorigional/ender/skyworld、未知回退、大小写不敏感）以及 Flat、Void、Normal、Nether、Skyworld、Ender、Gorigional 的真实 `init()` + `generateChunk()`。
   - 证据：`php83 tests/run-tests.php` 输出 `world=57 fail_world=0`；`FunctionalWorldGenerationTest` 全部 PASS（含同种子确定性及不同种子差异，后补 `skyworld_different_seed_changes_blocks`、`ender_different_seed_changes_blocks`、`gorigional_different_seed_changes_blocks`）。
2. **网络通讯测试 — PASS**
   - `tests/FunctionalNetworkTest.php` 新增 34 个用例，覆盖离线 RakLib 发现/Open Connection 1/2/Client Connect/Server Handshake/Client Handshake/Open Session/Ping-Pong/可靠有序 DATA/分片重组/ACK-NACK-重传/窗口与异常序列，以及 `Network::processBatch` 对 core、v84、v11 的解压、帧解析、解码翻译与分发；覆盖畸形压缩、畸形帧、未知包、嵌套 batch、阈值踢出等错误路径。
   - 证据：`php83 tests/run-tests.php` 输出 `network=34 fail_network=0`。
3. **持久化测试 — PASS**
   - `tests/FunctionalPersistenceTest.php` 新增 19 个用例，使用真实 NBT/level.dat/McRegion/Anvil 代码覆盖多区域（含负坐标）多区块、多方块 ID/meta/biome/sky & block light/height/flags 的写入-重开-读取往返、跨区块隔离、重写替换、删除区块、未写/缺失条目与损坏载荷拒绝，并在 `finally` 清理临时目录。
   - 证据：`php83 tests/run-tests.php` 输出 `persistence=19 fail_persistence=0`。
4. **全量测试 — PASS**
   - 命令：`php83 tests/run-tests.php` → `EXIT:0`，`1590/1590 passed`，`total_fail=0`（基线 1480 + 新增 110）。
   - 兼容复跑：`php73 tests/run-tests.php` → `EXIT:0`，`1590/1590 passed`，`total_fail=0`。
   - 版本矩阵：在补充 3 个种子差异用例前，`bash tools/php-matrix.sh` 已在 php73/80/81/82/83 全部通过（`1587/1587`）；补充用例后最终 `php73`/`php83` 全量复跑均 1590/1590 通过。
5. **静态检查 / PHP 7.3 — PASS**
   - `bash tools/lint-core.sh php83` → `1600/1600 PHP files passed lint`，`EXIT:0`。
   - 三个新增文件 `php83 -l` 与 `php73 -l` 均输出 `No syntax errors detected`，`EXIT:0`。
   - `AGENTS.md` 断言计数已同步为 1590。
6. **范围 — PASS**
   - `git status --short` 仅显示新增 3 个测试文件、计划文档及 `AGENTS.md` 修改；`git diff --name-only` 仅 `AGENTS.md`；无 `src/` 或既有测试改动，无暂存文件；既有无关未跟踪文件未触碰。
   - 独立审查结论：正确性/范围 PASS、全量测试与 lint 复现 PASS、隔离/边界/回归 PASS；无阻塞问题。

## Summary

- 新增三套零依赖离线核心功能测试：
  - `tests/FunctionalWorldGenerationTest.php`（57 用例）：世界生成器注册表与各内置世界类型真实生成的功能不变量、确定性、种子差异。
  - `tests/FunctionalNetworkTest.php`（34 用例）：RakLib 离线会话/可靠传输/分片/重传与 `Network` 多协议批处理管线及错误路径。
  - `tests/FunctionalPersistenceTest.php`（19 用例）：NBT/level.dat/McRegion/Anvil 功能往返与损坏/缺失边界。
- 验证结果：`php83` 与 `php73` 全量均 `1590/1590 passed`（0 FAIL），`bash tools/lint-core.sh php83` `1600/1600` 通过；`php-matrix.sh` 在补测前已五版本全绿，补测后 php73/php83 最终全量全绿。`AGENTS.md` 当前断言数同步为 1590。
- 已知非阻塞风险：部分网络用例通过反射检查私有计数器/队列字段，未来内部重构可能需要同步调整；测试在共享进程内定义了 `pocketmine\DEBUG` 与 `ENDIANNESS`（均与其他测试/运行方式兼容，已做隔离复跑验证）；未进行真实网络/人工客户端联机测试（按范围仅做离线协议层验证）。
- 未修改任何 `src/` 或既有测试；未提交/暂存无关文件。下一步由用户按需审查并提交这三个新测试文件、计划文档与 `AGENTS.md` 计数更新。
