# Zenith

> 这个核心还在基础阶段，如果您发现了 bug 或者有宝贵的建议，请提交 Issues！

## 介绍

Zenith 是一个基于 PocketMine-MP 的核心，基于 SCAXE 和 Genisys 以及 Zenith（原 Incore）。

特点：
- 支持 `PHP 7.3` - `7.4`
- 推荐使用 `PHP 7.3`
- 兼容 PocketMine-MP 插件生态
- 继承 axe 核心的优化思路，结合 Genisys 的架构设计

说明：
Zenith 适合希望在 PocketMine-MP 上运行稳定和安全服务器的开发者，尤其是需要兼容 PHP 7.3 的环境。

---

## 使用方法
下面给出快速上手与常见操作步骤：

1. 环境准备
	- `PHP 7.3` 或 `7.4`（推荐 `7.3`）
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

- Zenith 面向旧版客户端，采用**离线身份模式**。客户端提供的玩家名和 UUID 不等同于经过验证的 Microsoft/Xbox 账号。不要仅凭这些字段授予管理员权限；对外开放前，请使用适配该版本的登录认证插件，并通过白名单和网络访问控制限制入口。白名单本身不能验证账号归属。
- RCON 默认关闭。只应通过受限的管理网络或 VPN 使用，不要把 RCON 端口直接暴露给公网。
- 新安装的世界配置默认使用 McRegion；此默认值只影响新建世界，不会改写或转换已有存档。
- `world.yml` 的 `level-settings.convert-format` 是未实现的历史配置项。开启它不会转换已有存档；需要迁移时，请先备份，再用明确支持源格式和目标格式的工具处理副本。

## 离线检查

```sh
bash tools/lint-core.sh php73
php73 tests/run-tests.php
```

语法检查覆盖 `src/` 和 `tests/` 中的 PHP 文件。使用 `php73` 检查最低支持版本；测试不需要启动服务器。
