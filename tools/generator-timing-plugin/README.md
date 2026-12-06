# ZenithGeneratorTiming

开发用地形生成阶段采样报告插件，只用于性能诊断。

## 依赖

本插件必须配合**包含 `pocketmine\event\level\GeneratorTimingEvent` 的新版 Zenith 核心**使用。
旧版核心不会派发该事件；即使插件保持启用，也收不到任何采样数据。

插件在 `onEnable()` 里先检查该事件类是否存在：

- 不存在时只输出一条错误日志，说明需要升级核心或移除插件，然后自动禁用自己，
  不会因为 `registerEvents()` 的反射解析抛出 `ReflectionException`。
- 存在时注册监听器，并且只有核心配置 `debug.generator-timing: true` 才会收到记录。

## 安装

1. 把整个 `generator-timing-plugin` 目录复制或链接为服务器的插件目录，
   例如 `plugins/ZenithGeneratorTiming/`。
2. 确保服务端核心包含 `GeneratorTimingEvent`。
3. 启动一次服务器生成 `plugins/ZenithGeneratorTiming/config.yml`。
4. 在核心配置中设置 `debug.generator-timing: true`，重启服务器。

## 输出

记录以紧凑 JSONL 追加到插件 data folder 下的 `generator_timing.jsonl`。
默认每 32 条任务记录刷新一次，单文件达到 10 MiB 后轮转，保留 3 个历史文件；
可在 `config.yml` 中调整 `batch-size`、`max-file-bytes`、`max-backups`。

旧核心没有 `GeneratorTimingEvent`，本插件无法收集任何 timing 数据。
