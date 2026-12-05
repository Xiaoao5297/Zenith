# 夜班记录：默认配置“原版化”

> 日期：2026-12-05
> 分支：`feat/incore-port`

## 背景

用户反馈「很多默认配置没有原版相近」，要求：原版本来就有的机制默认打开，
只有可有可无、对服务器性能影响大的才保留开关；同时删掉上一轮加的
「下界传送门已被服务器禁用」提示；确认默认地形生成器为 gorigional。

## 默认生成器

已经是 `gorigional`，无需改动：

- `Server::getLevelType()` 兑底 `gorigional`；
- `server.properties` 模板 `level-type => gorigional`；
- `worlds.<name>.generator` 兑底 `Generator::getGenerator("gorigional")`；
- 安装向导 `Installer::DEFAULT_LEVEL_TYPE = "gorigional"`。

已生成的世界仍读取存档 `level.dat` 里的 `generatorName`，改默认值不会改变旧世界。

## 改为默认开启的项（world.yml）

| 键 | 旧 | 新 | 说明 |
|---|---|---|---|
| `nether.enabled` | false | **true** | 原版下界传送门 |
| `nether.allow-nether` | false | **true** | 启动时加载/生成下界维度 |
| `world.generate-stronghold` | false | **true** | 原版要塞 |
| `level.lightning-fire` | false | **true** | 闪电引燃 |
| `level.fire-spread` | false | **true** | 火焰蔓延 |

## 改为默认开启的项（gameplay.yml）

| 键 | 旧 | 新 | 说明 |
|---|---|---|---|
| `server.allow-iron-golem` | false | **true** | 铁傀儡 |
| `server.allow-snow-golem` | false | **true** | 雪傀儡 |
| `ai.creeper-explode-destroy-block` | false | **true** | 苦力怕炸方块 |
| `server.advanced-command-selector` | false | **true** | `@a/@p` 目标选择器 |

## 保持关闭的项（性能/非原版）

- `anti-xray.enabled: false`（反矿透有 CPU 开销，按需开启）
- `chunk-ticking.light-updates: false`（光照更新队列）
- `level-settings.auto-tick-rate: false`
- `skyworld.allow-skyworld: false`（Java/MCPE 原版没有天域维度）

## 代码兑底同步

`Server.php` 中这些键的 `getAdvancedProperty(..., false)` 与
`$fireSpread` / `$advancedCommandSelector` 属性声明都改为 `true`，
避免旧配置缺少键时又退回关闭状态。`NetherPortalHelper::isEnabled()`
对 `nether.enabled` 的兑底也改为 `true`。

## 删除传送门禁用提示

回退 `cf8489f` 在 `FlintSteel::onActivate()` 里加的 guard：
关闭 `nether.enabled` 时恢复为「打火石对黑曜石静默无反应」，
不再发聊天提示。`tests/NetherPortalTest.php` 删除对应的 3 项断言，
`docs/manual-verification.md` 5.5 恢复原描述并把配置示例改为默认开启。

## 模板与语言目录

`CoreConfigTemplateTest` 要求 16 个语言目录（chs…zho）的
`gameplay.yml` / `world.yml` 非注释行与根模板逐行一致，因此
上述键值改动已同步到全部语言模板；注释只改了根模板。

## 验证

- 新增 `tests/VanillaDefaultsTest.php`（27 项）：根模板与 16 个语言模板的
  默认值、性能开关保持关闭、`Server` 兑底值、默认生成器与向导常量。
- `php73 tests/run-tests.php` → **1071/1071 passed**。

## 运行实例

`/home/xiaoao/work/pm/config/world.yml` 与 `gameplay.yml` 已同步为相同默认值
（anti-xray 仍为 false，未误改）。重启服务器后生效。
