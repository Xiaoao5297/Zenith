# Zenith

> 这个核心还在基础阶段，如果您发现了 bug 或者有宝贵的建议，请提交 Issues！

## 介绍

Zenith 是一个基于 PocketMine-MP 的核心，基于 SCAXE 和 Genisys 以及 Incore（原 Incore-Pro）。

特点：
- 支持 `PHP 7.3` - `8.3`
- 推荐使用 `PHP 8.3` 或 `PHP 7.3`
- 兼容 PocketMine-MP 插件生态

说明：
Zenith 适合希望在 PocketMine-MP 上运行稳定和安全服务器的开发者，尤其是需要兼容 PHP 7.3–8.3 的环境（目标版本为 PHP 8.3）。

Zenith官方编译的 PHP : https://github.com/Xiaoao5297/php-musl-build

---

## 使用方法
下面给出快速上手与常见操作步骤：

1. 环境准备
	- `PHP 7.3` - `8.3`（推荐 `8.3`，测试矩阵覆盖 7.3/8.0/8.1/8.2/8.3）
	- 从源码运行和执行离线测试不需要 Composer
	- 建议在 Linux 系统或类 Unix 环境下部署

2. 获取 Zenith
	- 通过 git 克隆仓库：
    ```sh
	  git clone https://github.com/Xiaoao5297/Zenith.git
    ``` 
	- 进入目录：
	  `cd Zenith`

3. 启动服务器
	- 进入 PocketMine-MP 根目录，执行：
	  `./start.sh`
	- 若使用自定义启动脚本或 Supervisor，请按各自方式启动。

4. 常见操作
	- 更新 Zenith：在仓库根目录执行 `git pull` 并重启服务器。
	- 安装插件：将插件放入 `plugins` 目录，重启或使用 `reload`（不推荐在生产服热加载）。

如需示例配置或更详细的部署流程，请查看仓库内其他文档或 issues。

## 部署注意事项

- RCON 默认关闭。只应通过受限的管理网络或 VPN 使用，不要把 RCON 端口直接暴露给公网。
- 新安装的世界配置默认使用 McRegion；此默认值只影响新建世界，不会改写或转换已有存档。
- `world.yml` 的 `level-settings.convert-format` 是未实现的历史配置项。开启它不会转换已有存档；需要迁移时，请先备份，再用明确支持源格式和目标格式的工具处理副本。

## 离线检查

```sh
bash tools/lint-core.sh php83
php83 tests/run-tests.php
bash tools/php-matrix.sh
```

语法检查覆盖 `src/` 和 `tests/` 中的 PHP 文件。使用 `php83` 作为当前目标版本，并用 `bash tools/php-matrix.sh` 回归 `php73` 最低兼容版本；测试不需要启动服务器。
