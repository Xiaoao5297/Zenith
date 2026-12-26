# Generator Timing：异步阶段采样与插件文件报告

## Objective

把 `Gorigional` 现有逐阶段 console/logger timing 改成 opt-in diagnostics：worker 只收集阶段数据，AsyncTask 将小型序列化结果送回主线程，`GeneratorTimingEvent` 提供插件接口，开发用 `ZenithGeneratorTiming` 插件将记录写到插件 data folder。不能从 worker 调插件 API，不能逐阶段写文件或逐 chunk 刷控制台。

保留 `debug.generator-timing` 作为核心采集开关（默认 false）；插件负责文件保存。仅启用全局 `DEBUG > 1` 不再隐式开启 generator timing。开启采集但未安装插件时不应产生控制台输出；建议同时安装插件以接收数据。

## Acceptance criteria

- [ ] A1 默认关闭时，worker 不采样/保存阶段数组；异步任务不发送额外 timing result。
- [ ] A2 `debug.generator-timing: true` 时只采集结构化阶段记录；`DEBUG > 1` 本身不打开 generator timing；不再把 ThreadedLogger 注入 generator，阶段记录不会进入服务端 console/logger。
- [ ] A3 `GenerationTask` 和 `PopulationTask` 结束后经 `AsyncTask::setResult()` 安全传到主线程并触发 `GeneratorTimingEvent`；记录含任务类型、维度/世界标识、chunk 坐标、阶段、wall ms、memory delta；task exception/取消路径不改变原有 chunk 行为。
- [ ] A4 独立 `ZenithGeneratorTiming` 插件（API 2.0, POSTWORLD）监听 event，文件写入插件 data folder，不调 worker 插件 API；报告 JSONL 至少包含会话时间、任务 metadata 和 stage 数值；后台不逐条 console 输出。
- [ ] A5 插件写入缓冲与文件大小/轮转有上限，disable 时 flush；文件错误只输出有限错误提示，不影响 chunk task。
- [ ] A6 新增可脱离 server 的单元测试验证 event payload 和插件 writer JSONL/flush/rotation/error behavior；PHP 7.3 lint 所有改动 PHP，`php73 tests/run-tests.php` 全绿，`git diff --check` 清洁。
- [ ] A7 在可用本地 PHP/服务端条件下短时启动验证：插件启用且 debug 开关打开后产生文件且控制台无逐阶段日志；若环境不能真实运行 ZTS async server，列为 manual verification blocker，不能声称通过。

## Phase 0 findings / constraints

- `src/pocketmine/resources/debug.yml` 默认 `debug.generator-timing: false`，旧注释提示约 20 行/chunk。
- `Gorigional::logTiming()` 以及 `GeneratorRegisterTask` 在 debug setting 或全局 `DEBUG > 1` 时向 worker 注入 logger 并逐 stage 输出；`PopulationTask` 的 post-heightmap/skylight/serialize 也复用同一输出路径。
- Worker generator 存在 thread store。`GenerationTask` / `PopulationTask` 的 `onCompletion(Server)` 在主线程，`AsyncTask::setResult()` 可序列化结果。Plugin API 仅在主线程使用。
- POSTWORLD plugins 在世界加载之后、server start 之前 enable。生成任务可能已排队，因此核心开关必须能在 worker 注册之前工作；event 插件只处理启用之后完成并派发的 records。
- `tools/xhprof-plugin` 的设计范例：POSTWORLD 插件、配置驱动、在插件 data folder 写报告，并只输出少量 summary 日志。
- PHP 7.3/7.4 only；无 Composer/PHPUnit/build；测试入口 `php73 tests/run-tests.php`。`debug.yml` 是 core config section，Server 已映射该主题。
- 当前 working tree 有此前工作：GenLayer 文件修改及其未跟踪 test/doc；以及其它无关 untracked paths。所有均须保留，不能清理或混入本任务。

## Task slices / file ownership

### Slice C — core timing capture and event bridge

Owner: one `impl` agent. Files: `src/pocketmine/level/generator/gorigional/Gorigional.php`, `src/pocketmine/level/generator/gorigional/object/Decorator.php`, `src/pocketmine/level/generator/GeneratorRegisterTask.php`, `src/pocketmine/level/generator/GenerationTask.php`, `src/pocketmine/level/generator/PopulationTask.php`, `src/pocketmine/resources/debug.yml`, new `src/pocketmine/event/level/GeneratorTimingEvent.php`, and `tests/GeneratorTimingEventTest.php`.

Definition of done: config default remains false; instrumentation timers/memory reads gated when disabled, including Decorator stage probes; collect per-task records only when config enabled; remove global DEBUG implicit activation and worker logger injection; ensure task timing result is taken/reset in worker and event only dispatched on main thread; payload contains only scalar/array safe data. No generation algorithm changes.

### Slice P — report plugin

Owner: independent `impl` agent, no overlapping files. Files only under new `tools/generator-timing-plugin/` including plugin.yml, resources/config.yml, src namespace code, plus `tests/GeneratorTimingPluginReportTest.php`.

Event contract: `pocketmine\event\level\GeneratorTimingEvent`; getters `getTaskType()`, `getLevelName()`, `getChunkX()`, `getChunkZ()`, `getStages()`; stage rows are scalar maps with `chunkX`, `chunkZ`, `stage`, `wallMs`, `memoryDeltaBytes`. Event dispatched by core only on main thread. Plugin buffers at most configured batch count (default 32), appends compact JSONL via main-thread file I/O, rotates at configurable byte cap (default 10 MiB, bounded number of files), flushes on disable. Catch I/O errors so diagnostics cannot break world generation.

Definition of done: stand-alone report writer unit-testable with an injected output directory; PluginBase adapter listens to event and writes only plugin data folder; one startup line at most, no per-record logger output.

### Parallelization

Slices C and P may run in one batch only after this shared event contract is reread; they own distinct files. Main agent independently reviews integration and runs whole suite/runtime smoke. Agent model for both: `myrelay/deepseek-v4.1-flash`.

## Verification plan

- Focused: `php73 tests/run-tests.php` includes event payload, disabled capture/result behavior, stage recording, writer JSONL, batch flush, rotation, and error isolation.
- Syntax: `php73 -l` on every changed PHP file, including plugin sources and tests.
- Scope: `git diff --check`; `git status --short` confirms previous user files are unchanged.
- Runtime: if an existing PHP ZTS/server launcher is available, launch a temporary local server with plugin and config on, generate several chunks, assert output file contains rows while console has no `[Gorigional]` stage timing spam. Never install/enable/recompile PHP extensions or edit user production world.
- Manual blocker if runtime unavailable: test on actual target server; provide exact config/plugin steps and expected output path.

## Out of scope

- Altering terrain generation output, worker count, queue depth, XHProf sampling behavior, or global logger configuration.
- Saving timing records directly from worker threads; invoking plugin APIs from workers.
- Logging one console line per task/stage.
- Claiming a live target server speedup from this diagnostics conversion.

## Blockers

- 玩家在线跑图触发的 `GenerationTask` 完整端到端文件链路尚未实测；需要带客户端连接的人工复核。隔离 ZTS smoke 已验证 POSTWORLD 插件和 spawn 的 `PopulationTask` 输出。

## Acceptance

### A1–A3：采集开关与主线程事件桥 — PASS

- `Gorigional` 默认不启用计时；计时关闭时 generator 和 Decorator 的 `timingMark()` 在读取 `microtime()` / `memory_get_usage()` 前返回空标记，worker 任务不附加 timing result。
- `GeneratorRegisterTask` 只按 `debug.generator-timing` 设置 worker generator，不再注入 logger；全局 `DEBUG > 1` 不会隐式启用计时。`grep -R` 检查 `src/pocketmine/level/generator` 无 `setDebugLogger`、旧 debug logger 路径或 DEBUG 隐式开启。
- 启用时记录最多 4096 个 stage row/task，`GenerationTask` / `PopulationTask` 用 AsyncTask result 传输；成功的主线程 `onCompletion()` 才 dispatch `GeneratorTimingEvent`。失败/取消路径不 dispatch，不改区块任务结果处理。
- 单测：`php73 tests/run-tests.php` 最终 **1225/1225 passed**；其中 `GeneratorTimingEventTest` 覆盖关闭/开启标记、record/take reset、Decorator callback lifecycle 和事件字段。

### A4–A5：插件 JSONL 文件与限额 — PASS

- API 2.0 `POSTWORLD` 插件 `tools/generator-timing-plugin/` 只在主线程监听 event，并写入自己的数据目录 `plugins/ZenithGeneratorTiming/generator_timing.jsonl`；启动时仅打印一次路径，event 不逐条打日志；disable 时 flush。
- 默认 batch size 32，单文件阈值 10 MiB，最多 3 个轮转备份。writer 测试：`php73 tests/GeneratorTimingPluginReportTest.php` 输出 `batchFlush`, `explicitFlush`, `rotationBounded`, `filesystemErrorIsolated` 全部 PASS；I/O 错误不抛出到 chunk 任务且错误回调仅一次。
- PHP 7.3 lint：`GenerationTask.php`, `GeneratorRegisterTask.php`, `PopulationTask.php`, `Gorigional.php`, `Decorator.php`, `GeneratorTimingEvent.php`, `GeneratorTimingEventTest.php`, `GeneratorTimingPluginReportTest.php`, 插件 `Main.php` 和 `ReportWriter.php` 均显示 `No syntax errors detected`。
- `git diff --check` 退出 0。

### A6：全量回归 — PASS

```text
$ php73 tests/run-tests.php
1225/1225 passed
```

### A7：隔离 ZTS 服务端 smoke — PASS（PopulationTask 范围）

- PHP 7.3.33 ZTS 临时实例启动后显示 `启用 ZenithGeneratorTiming` 和一次报告路径；没有逐 stage `[Gorigional]` console 行。
- 隔离样本文件 `/tmp/opencode/zt-run/plugins/ZenithGeneratorTiming/generator_timing.jsonl` 存在 9 条 JSONL 记录，包含 `taskType=population`、世界/区块信息及 terrain、structure、decorate、post stage；同次 console `grep` 的逐阶段日志数为 0。该 smoke 由独立 verifier 在隔离数据目录完成；未改用户世界。
- **限制**：smoke 覆盖 spawn 触发的 PopulationTask，不含需在线客户端请求的 GenerationTask；该路径保留在 Blockers 做人工验证。

## Summary

- 将原本 worker ThreadedLogger 的逐 stage console 输出替换为可选的结构化采集、AsyncTask 结果传输、主线程 event 和独立 API2 报告插件。默认关闭；打开 `debug.generator-timing` 才采样，单独提高 DEBUG 不会输出地形计时。
- 插件在数据目录批量保存 JSONL，支持有界轮转、disable flush 和错误隔离；ZTS spawn smoke 已实际产出 9 条 PopulationTask 报告且未刷 stage 日志。
- 主 agent 实测 `php73 tests/run-tests.php` **1225/1225**、插件 focused tests 4/4、所有本任务 PHP lint、`git diff --check` 均通过；两个独立只读 reviewer 的 PASS 结果已收到。
- 剩余风险：GenerationTask 玩家请求路径尚未通过真实客户端 smoke；当前只验证 PopulationTask。插件开发者可把 `tools/generator-timing-plugin/` 复制到服务端 `plugins/`，设置 `debug.generator-timing: true` 并探索新区域；预期在 `plugins/ZenithGeneratorTiming/generator_timing.jsonl` 写入记录，console 无每阶段日志。关闭开关后不应产生新 stage 记录。
