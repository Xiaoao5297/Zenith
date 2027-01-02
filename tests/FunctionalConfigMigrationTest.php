<?php

/**
 * 离线核心配置迁移功能测试。
 *
 * 不启动 PocketMine 运行时、UDP 或后台线程：
 *  - 用 Reflection 构造不跑构造函数的 Server 桩，注入临时 dataPath、
 *    仓库根 filePath 与内存 logger，调用真实的 migrateLegacyConfigs /
 *    ensureCoreConfig / migrateSplitConfigs / mergeLegacyConfigValue /
 *    backupLegacyConfig 等生产方法；
 *  - 用真实 Config / ConfigGroup 重新加载磁盘文件，验证旧 pocketmine.yml /
 *    genisys.yml 的拆分迁移、优先级、幂等备份、缺失/非法 YAML 回退；
 *  - 用真实 BackupTask 在临时目录生成配置快照，模拟恢复并验证增量备份、
 *    旧快照不被改写以及保留策略。
 */

use pocketmine\Server;
use pocketmine\scheduler\BackupTask;
use pocketmine\utils\BackupManager;
use pocketmine\utils\Config;
use pocketmine\utils\ConfigGroup;

class FunctionalConfigMigrationStubLogger{
	/** @var array<int, array{0: string, 1: string}> */
	public $messages = [];

	public function info($message){
		$this->messages[] = ["info", (string) $message];
	}

	public function warning($message){
		$this->messages[] = ["warning", (string) $message];
	}

	public function error($message){
		$this->messages[] = ["error", (string) $message];
	}

	public function critical($message){
		$this->messages[] = ["critical", (string) $message];
	}

	public function debug($message){
		$this->messages[] = ["debug", (string) $message];
	}

	public function contains($level, $needle) : bool{
		foreach($this->messages as $message){
			if($message[0] === $level and \strpos($message[1], $needle) !== false){
				return true;
			}
		}

		return false;
	}

	public function countLevel($level) : int{
		$count = 0;
		foreach($this->messages as $message){
			if($message[0] === $level){
				++$count;
			}
		}

		return $count;
	}
}

class FunctionalConfigMigrationTest{

	/** @var string|null */
	private static $dir = null;

	public static function run() : array{
		self::loadSources();

		self::$dir = \sys_get_temp_dir() . "/zenith-functional-config-migration-" . \getmypid() . "-" . \uniqid();
		if(!\is_dir(self::$dir) and !@\mkdir(self::$dir, 0777, true) and !\is_dir(self::$dir)){
			return [["temp_dir", false, "无法创建临时目录: " . self::$dir]];
		}

		try{
			$results = \array_merge(
				self::testLegacyPocketmineMigration(),
				self::testLegacyGenisysAndPrecedence(),
				self::testBackupNaming(),
				self::testMigrationIdempotency(),
				self::testFreshDefaultsAndMapping(),
				self::testEmptyAndInvalidFallback(),
				self::testMergeSemantics(),
				self::testBackupSnapshotRestore(),
				self::testFailurePaths()
			);
		}finally{
			self::removeTree(self::$dir);
			self::$dir = null;
		}

		return $results;
	}

	private static function loadSources(){
		$root = \dirname(__DIR__);
		require_once $root . "/src/pocketmine/utils/Utils.php";
		require_once $root . "/src/pocketmine/utils/Config.php";
		require_once $root . "/src/pocketmine/utils/ConfigGroup.php";
		require_once $root . "/src/pocketmine/Server.php";
		require_once $root . "/src/pocketmine/utils/BackupManager.php";
	}

	private static function subdir(string $name) : string{
		$path = self::$dir . "/" . $name;
		if(!\is_dir($path)){
			@\mkdir($path, 0777, true);
		}

		return $path;
	}

	private static function setProperty($object, string $name, $value, ?string $owner = null){
		$ref = new \ReflectionProperty($owner === null ? \get_class($object) : $owner, $name);
		$ref->setAccessible(true);
		$ref->setValue($object, $value);
	}

	private static function invoke($object, string $method, array $args = []){
		$ref = new \ReflectionMethod(\get_class($object), $method);
		$ref->setAccessible(true);

		return $ref->invokeArgs($object, $args);
	}

	private static function makeServer(string $dataPath) : Server{
		$ref = new \ReflectionClass(Server::class);
		$server = $ref->newInstanceWithoutConstructor();
		self::setProperty($server, "dataPath", \rtrim($dataPath, "/\\") . DIRECTORY_SEPARATOR, Server::class);
		self::setProperty($server, "filePath", \dirname(__DIR__) . DIRECTORY_SEPARATOR, Server::class);
		self::setProperty($server, "logger", new FunctionalConfigMigrationStubLogger(), Server::class);
		self::setProperty($server, "scheduler", null, Server::class);
		self::setProperty($server, "coreConfigLanguage", null, Server::class);
		self::setProperty($server, "propertyCache", [], Server::class);
		self::setProperty($server, "config", null, Server::class);
		$server->advancedConfig = null;

		return $server;
	}

	/**
	 * 复现 Server 构造里的配置加载顺序：迁移根目录旧文件 -> 确保拆分模板存在 ->
	 * 用 Config/ConfigGroup 加载 -> 把旧 pocketmine.yml/genisys.yml 合并进拆分文件。
	 *
	 * @return array{0: array, 1: ConfigGroup, 2: array}
	 */
	private static function loadSplitConfigs(Server $server, bool $moveLegacy = true) : array{
		if($moveLegacy){
			self::invoke($server, "migrateLegacyConfigs");
		}
		$configDir = $server->getDataPath() . "config" . DIRECTORY_SEPARATOR;
		if(!\is_dir($configDir)){
			@\mkdir($configDir, 0777, true);
		}

		$entries = [];
		$paths = [];
		foreach(Server::CORE_CONFIG_KEYS as $name => $keys){
			$existed = \is_file($server->getConfigFile($name));
			$path = self::invoke($server, "ensureCoreConfig", [$name]);
			$config = new Config($path, Config::YAML, []);
			$entries[$name] = [
				"config" => $config,
				"keys" => $keys,
				"fresh" => !$existed
			];
			$paths[$name] = $path;
			$loadError = $config->getLoadError();
			if($loadError !== null){
				$server->getLogger()->warning("[配置] " . $loadError . "，该文件已按默认值加载；修正后需重启服务器。");
			}
		}

		$groupEntries = [];
		foreach($entries as $entry){
			$groupEntries[] = ["config" => $entry["config"], "keys" => $entry["keys"]];
		}
		$group = new ConfigGroup($groupEntries);
		self::setProperty($server, "config", $group, Server::class);
		self::setProperty($server, "propertyCache", [], Server::class);
		$server->advancedConfig = $group;
		self::invoke($server, "migrateSplitConfigs", [$entries]);

		return [$entries, $group, $paths];
	}

	private static function reloadConfig(string $path) : Config{
		return new Config($path, Config::YAML, []);
	}

	private static function testLegacyPocketmineMigration() : array{
		$base = self::subdir("legacy-pocketmine");
		$content = \implode("\n", [
			"settings:",
			"  language: \"eng\"",
			"  async-workers: 4",
			"  force-language: true",
			"memory:",
			"  main-hard-limit: 2048",
			"network:",
			"  batch-threshold: 128",
			"ticks-per:",
			"  autosave: 6000",
			"aliases:",
			"  save: [save-all]",
			"anti-xray:",
			"  enabled: true",
			"  mode: hidden",
			"  worlds: [world, nether]",
			"level-settings:",
			"  default-format: anvil",
			"chunk-sending:",
			"  max-chunks: 44",
			"chunk-generation:",
			"  queue-size: 5",
			"spawn-limits:",
			"  monsters: 80",
			"worlds:",
			"  myworld:",
			"    seed: 42",
			"    generator: flat",
			"nether:",
			"  allow-nether: false",
			"  level-name: custom-nether",
			"debug:",
			"  level: 3",
			"  commands: false",
			"config:",
			"  removed-option: true",
			""
		]);
		\file_put_contents($base . "/pocketmine.yml", $content);

		$server = self::makeServer($base);
		$loaded = self::loadSplitConfigs($server);
		$group = $loaded[1];
		$paths = $loaded[2];

		$configDir = $base . "/config";
		$created = true;
		foreach(["server.yml", "world.yml", "gameplay.yml", "debug.yml"] as $file){
			if(!\is_file($configDir . "/" . $file)){
				$created = false;
			}
		}

		$serverCfg = self::reloadConfig($paths["server.yml"]);
		$worldCfg = self::reloadConfig($paths["world.yml"]);
		$gameplayCfg = self::reloadConfig($paths["gameplay.yml"]);
		$debugCfg = self::reloadConfig($paths["debug.yml"]);

		$serverContent = (string) \file_get_contents($paths["server.yml"]);
		$worldContent = (string) \file_get_contents($paths["world.yml"]);

		$serverValuesOk = $serverCfg->getNested("settings.language") === "eng"
			and $serverCfg->getNested("settings.async-workers") === 4
			and $serverCfg->getNested("settings.force-language") === true
			and $serverCfg->getNested("memory.main-hard-limit") === 2048
			and $serverCfg->getNested("network.batch-threshold") === 128
			and $serverCfg->getNested("ticks-per.autosave") === 6000
			and $serverCfg->getNested("aliases.save") === ["save-all"];

		$worldValuesOk = $worldCfg->getNested("anti-xray.enabled") === true
			and $worldCfg->getNested("anti-xray.mode") === "hidden"
			and $worldCfg->getNested("anti-xray.worlds") === ["world", "nether"]
			and $worldCfg->getNested("level-settings.default-format") === "anvil"
			and $worldCfg->getNested("chunk-sending.max-chunks") === 44
			and $worldCfg->getNested("chunk-generation.queue-size") === 5
			and $worldCfg->getNested("spawn-limits.monsters") === 80
			and $worldCfg->getNested("worlds.myworld.seed") === 42
			and $worldCfg->getNested("worlds.myworld.generator") === "flat"
			and $worldCfg->getNested("nether.allow-nether") === false
			and $worldCfg->getNested("nether.level-name") === "custom-nether";

		$debugValuesOk = $debugCfg->getNested("debug.level") === 3
			and $debugCfg->getNested("debug.commands") === false;

		$defaultsOk = $serverCfg->getNested("settings.query-plugins") === true
			and $worldCfg->getNested("chunk-ticking.per-tick") === 16
			and $gameplayCfg->getNested("player.experience") === true;

		$ignoredOk = true;
		foreach([$serverCfg, $worldCfg, $gameplayCfg, $debugCfg] as $cfg){
			if($cfg->exists("config")){
				$ignoredOk = false;
			}
		}

		$helpersOk = $group->getNested("settings.language") === "eng"
			and $group->getNested("anti-xray.enabled") === true
			and $group->getNested("debug.commands") === false
			and $server->getProperty("memory.main-hard-limit") === 2048
			and $server->getAdvancedProperty("nether.level-name") === "custom-nether";

		return [
			[
				"legacy_pocketmine_backed_up",
				!\is_file($base . "/pocketmine.yml") and \is_file($configDir . "/pocketmine.yml.old") and \file_get_contents($configDir . "/pocketmine.yml.old") === $content,
				"旧文件已改名为 config/pocketmine.yml.old 且内容不变"
			],
			["split_config_files_created", $created, "config/ 下四个拆分配置文件均已生成"],
			["server_values_migrated", $serverValuesOk, "server.yml 的 settings/memory/network/ticks-per/aliases 迁移值正确"],
			["world_values_migrated", $worldValuesOk, "world.yml 的 anti-xray/level-settings/chunk-*/worlds/nether 迁移值正确"],
			["debug_values_migrated", $debugValuesOk, "debug.yml 的 debug.level/commands 迁移值正确"],
			["template_defaults_retained", $defaultsOk, "未被旧配置覆盖的模板默认值仍然存在"],
			["template_comments_preserved", \strpos($serverContent, "Zenith 服务端配置") !== false and \strpos($serverContent, "settings:") !== false and \strpos($worldContent, "Zenith 世界配置") !== false, "写回后仍保留模板中文注释"],
			["removed_section_ignored", $ignoredOk, "已删除的 config 节不会写入任何拆分配置"],
			["group_and_server_helpers_see_migrated", $helpersOk, "ConfigGroup/getProperty/getAdvancedProperty 均能读取迁移值"]
		];
	}

	private static function testLegacyGenisysAndPrecedence() : array{
		$base = self::subdir("legacy-genisys");
		$genisysContent = \implode("\n", [
			"level:",
			"  weather: false",
			"  lightning-time: 111",
			"player:",
			"  hunger: false",
			"  keep-inventory: false",
			"server:",
			"  allow-iron-golem: false",
			"redstone:",
			"  enable: false",
			"nether:",
			"  allow-nether: true",
			"  level-name: genisys-nether",
			"ender:",
			"  allow-ender: true",
			"world:",
			"  generate-stronghold: false",
			"  no-tnt-block-damage: [world]",
			"config:",
			"  legacy-removed: true",
			"synapse:",
			"  legacy-removed: true",
			""
		]);
		$pocketmineContent = \implode("\n", [
			"settings:",
			"  language: \"deu\"",
			"level-settings:",
			"  default-format: anvil",
			"nether:",
			"  allow-nether: false",
			"  level-name: pocketmine-nether",
			""
		]);
		\file_put_contents($base . "/genisys.yml", $genisysContent);
		\file_put_contents($base . "/pocketmine.yml", $pocketmineContent);

		$server = self::makeServer($base);
		$loaded = self::loadSplitConfigs($server);
		$paths = $loaded[2];
		$configDir = $base . "/config";

		$serverCfg = self::reloadConfig($paths["server.yml"]);
		$worldCfg = self::reloadConfig($paths["world.yml"]);
		$gameplayCfg = self::reloadConfig($paths["gameplay.yml"]);

		$bothBackedUp = \is_file($configDir . "/genisys.yml.old")
			and \is_file($configDir . "/pocketmine.yml.old")
			and \file_get_contents($configDir . "/genisys.yml.old") === $genisysContent
			and \file_get_contents($configDir . "/pocketmine.yml.old") === $pocketmineContent
			and !\is_file($base . "/genisys.yml")
			and !\is_file($base . "/pocketmine.yml");

		$genisysOk = $worldCfg->getNested("level.weather") === false
			and $worldCfg->getNested("level.lightning-time") === 111
			and $worldCfg->getNested("ender.allow-ender") === true
			and $worldCfg->getNested("world.generate-stronghold") === false
			and $worldCfg->getNested("world.no-tnt-block-damage") === ["world"]
			and $gameplayCfg->getNested("player.hunger") === false
			and $gameplayCfg->getNested("player.keep-inventory") === false
			and $gameplayCfg->getNested("server.allow-iron-golem") === false
			and $gameplayCfg->getNested("redstone.enable") === false;

		$pocketmineOk = $serverCfg->getNested("settings.language") === "deu"
			and $worldCfg->getNested("level-settings.default-format") === "anvil";

		$precedenceOk = $worldCfg->getNested("nether.allow-nether") === false
			and $worldCfg->getNested("nether.level-name") === "pocketmine-nether";

		$removedOk = !$gameplayCfg->exists("config")
			and !$gameplayCfg->exists("synapse")
			and !$worldCfg->exists("config")
			and !$serverCfg->exists("config");

		return [
			["legacy_both_backed_up", $bothBackedUp, "pocketmine.yml 与 genisys.yml 都改名为 config/*.yml.old"],
			["pocketmine_wins_nether_overlap", $precedenceOk, "两级旧文件同名 nether 节以 pocketmine.yml 为准"],
			["genisys_keys_migrated", $genisysOk, "genisys 独有的 level/player/server/redstone/ender/world 键全部迁移"],
			["pocketmine_distinct_keys_migrated", $pocketmineOk, "pocketmine 独有的 settings/level-settings 键迁移成功"],
			["removed_genisys_sections_ignored", $removedOk, "config/synapse 等已删除节被静默忽略"]
		];
	}

	private static function testBackupNaming() : array{
		$base = self::subdir("backup-naming");
		$server = self::makeServer($base);
		$legacyPath = $base . "/pocketmine.yml";
		$oldPath = $legacyPath . ".old";

		\file_put_contents($oldPath, "previous-backup");
		\file_put_contents($legacyPath, "first-legacy");
		$first = self::invoke($server, "backupLegacyConfig", [$legacyPath]);
		$oldPreserved = \is_file($oldPath) and \file_get_contents($oldPath) === "previous-backup";
		$firstOk = \is_string($first)
			and $first !== $oldPath
			and \preg_match('/^pocketmine\.yml\.old\.\d{8}-\d{6}(-\d+)?$/', \basename($first)) === 1
			and \is_file($first)
			and \file_get_contents($first) === "first-legacy"
			and !\is_file($legacyPath);

		\file_put_contents($legacyPath, "second-legacy");
		$second = self::invoke($server, "backupLegacyConfig", [$legacyPath]);
		$secondOk = \is_string($second)
			and $second !== $first
			and \preg_match('/^pocketmine\.yml\.old\.\d{8}-\d{6}(-\d+)?$/', \basename($second)) === 1
			and \is_file($second)
			and \file_get_contents($second) === "second-legacy"
			and \is_file($first)
			and \file_get_contents($first) === "first-legacy"
			and \is_file($oldPath)
			and \file_get_contents($oldPath) === "previous-backup";

		return [
			["backup_existing_old_preserved", $oldPreserved, "已存在的 *.yml.old 不会被覆盖"],
			["backup_timestamped_name", $firstOk, "备份名追加 Ymd-His 时间戳且旧文件被移走"],
			["backup_collision_creates_new_name", $secondOk, "同一时段再次备份会生成不同后缀且不覆盖旧备份"]
		];
	}

	private static function testMigrationIdempotency() : array{
		$base = self::subdir("idempotent");
		$firstContent = \implode("\n", [
			"settings:",
			"  language: \"eng\"",
			"  async-workers: 4",
			"  force-language: true",
			"memory:",
			"  main-hard-limit: 2048",
			"debug:",
			"  level: 2",
			"  commands: false",
			""
		]);
		\file_put_contents($base . "/pocketmine.yml", $firstContent);

		$server = self::makeServer($base);
		$firstLoaded = self::loadSplitConfigs($server);
		$paths = $firstLoaded[2];
		$configDir = $base . "/config";

		$currentServer = (string) \file_get_contents($paths["server.yml"]);
		$currentServer = \str_replace("settings:\n", "settings:\n custom-existing: keep\n", $currentServer);
		\file_put_contents($paths["server.yml"], $currentServer);

		$secondContent = \implode("\n", [
			"settings:",
			"  language: \"fra\"",
			"  async-workers: 8",
			"  migration-added: \"yes\"",
			"memory:",
			"  main-hard-limit: 4096",
			"debug:",
			"  level: 5",
			"  commands: true",
			"  idempotent-new: true",
			""
		]);
		\file_put_contents($base . "/pocketmine.yml", $secondContent);

		$secondServer = self::makeServer($base);
		$secondLoaded = self::loadSplitConfigs($secondServer);
		$group = $secondLoaded[1];
		$serverCfg = self::reloadConfig($secondLoaded[2]["server.yml"]);
		$debugCfg = self::reloadConfig($secondLoaded[2]["debug.yml"]);

		$backupFiles = \glob($configDir . "/pocketmine.yml.old*");
		$timestamped = [];
		foreach((array) $backupFiles as $file){
			if($file !== $configDir . "/pocketmine.yml.old"){
				$timestamped[] = $file;
			}
		}

		$before = [];
		foreach(["server.yml", "world.yml", "gameplay.yml", "debug.yml"] as $file){
			$before[$file] = \md5_file($configDir . "/" . $file);
		}
		$thirdServer = self::makeServer($base);
		self::loadSplitConfigs($thirdServer);
		$unchanged = true;
		foreach($before as $file => $hash){
			if(\md5_file($configDir . "/" . $file) !== $hash){
				$unchanged = false;
			}
		}

		$existingPreserved = $serverCfg->getNested("settings.language") === "eng"
			and $serverCfg->getNested("settings.async-workers") === 4
			and $serverCfg->getNested("memory.main-hard-limit") === 2048
			and $debugCfg->getNested("debug.level") === 2
			and $debugCfg->getNested("debug.commands") === false;

		$missingAdded = $serverCfg->getNested("settings.migration-added") === "yes"
			and $debugCfg->getNested("debug.idempotent-new") === true;

		$customKept = $serverCfg->getNested("settings.custom-existing") === "keep"
			and $serverCfg->getNested("settings.query-plugins") === true;

		$firstOldPreserved = \is_file($configDir . "/pocketmine.yml.old")
			and \file_get_contents($configDir . "/pocketmine.yml.old") === $firstContent;

		$timestampedOk = \count($timestamped) === 1
			and \file_get_contents($timestamped[0]) === $secondContent
			and !\is_file($configDir . "/pocketmine.yml");

		return [
			["existing_target_values_preserved", $existingPreserved, "已有拆分配置不被第二次迁移覆盖"],
			["missing_legacy_values_added", $missingAdded, "第二次迁移只补新缺失的叶子键"],
			["custom_existing_value_kept", $customKept, "用户已有的自定义键和模板默认值都保留"],
			["existing_old_backup_untouched", $firstOldPreserved, "首次的 *.yml.old 内容保持不变"],
			["timestamped_backup_created", $timestampedOk, "第二次迁移生成带时间戳的新备份"],
			["third_run_keeps_config_unchanged", $unchanged, "无旧文件时重复运行迁移四个拆分文件字节不变"],
			["group_sees_merged_values", $group->getNested("settings.migration-added") === "yes" and $group->getNested("settings.language") === "eng", "ConfigGroup 读取合并后的值"]
		];
	}

	private static function testFreshDefaultsAndMapping() : array{
		$base = self::subdir("fresh-defaults");
		$server = self::makeServer($base);
		$loaded = self::loadSplitConfigs($server);
		$group = $loaded[1];
		$paths = $loaded[2];
		$configDir = $base . "/config";

		$created = true;
		foreach(["server.yml", "world.yml", "gameplay.yml", "debug.yml"] as $file){
			if(!\is_file($configDir . "/" . $file)){
				$created = false;
			}
		}
		$oldFiles = [];
		foreach(["server.yml", "world.yml", "gameplay.yml", "debug.yml", "pocketmine.yml", "genisys.yml"] as $file){
			foreach((array) \glob($configDir . "/" . $file . ".old*") as $match){
				$oldFiles[] = $match;
			}
		}

		$serverCfg = self::reloadConfig($paths["server.yml"]);
		$worldCfg = self::reloadConfig($paths["world.yml"]);
		$gameplayCfg = self::reloadConfig($paths["gameplay.yml"]);
		$debugCfg = self::reloadConfig($paths["debug.yml"]);

		$defaultsOk = $serverCfg->getNested("settings.language") === "chs"
			and $serverCfg->getNested("memory.main-hard-limit") === 1024
			and $worldCfg->getNested("chunk-sending.max-chunks") === 32
			and $worldCfg->getNested("level-settings.default-format") === "mcregion"
			and $gameplayCfg->getNested("player.hunger") === true
			and $debugCfg->getNested("debug.level") === 1
			and $group->getNested("settings.language") === "chs"
			and $group->getNested("player.hunger") === true;

		$expectedMap = [
			"server.yml" => ["settings", "memory", "network", "ticks-per", "aliases"],
			"world.yml" => ["anti-xray", "level-settings", "chunk-sending", "chunk-ticking", "chunk-generation", "spawn-limits", "worlds", "level", "world", "nether", "ender", "skyworld"],
			"gameplay.yml" => ["player", "server", "redstone", "ai"],
			"debug.yml" => ["debug"]
		];
		$mappingOk = Server::CORE_CONFIG_KEYS === $expectedMap;

		$resources = \dirname(__DIR__) . "/src/pocketmine/resources";
		$templateKeysOk = true;
		$loadedKeysOk = true;
		foreach(Server::CORE_CONFIG_KEYS as $name => $keys){
			$templatePath = $resources . "/" . $name;
			if(!\is_file($templatePath)){
				$templateKeysOk = false;
				continue;
			}
			$template = self::reloadConfig($templatePath);
			if(\array_keys($template->getAll()) !== $keys){
				$templateKeysOk = false;
			}
			$loadedCfg = self::reloadConfig($paths[$name]);
			$all = $loadedCfg->getAll();
			foreach($keys as $key){
				if(!\array_key_exists($key, $all)){
					$loadedKeysOk = false;
				}
			}
			if($loadedCfg->getLoadError() !== null){
				$loadedKeysOk = false;
			}
		}

		$layoutDir = self::subdir("layout");
		$layoutServer = self::makeServer($layoutDir);
		$rootWorld = $layoutDir . "/world.yml";
		\file_put_contents($rootWorld, "level:\n  weather: true\n");
		$legacyPathOk = $layoutServer->getConfigFile("world.yml") === $rootWorld;
		@\mkdir($layoutDir . "/config", 0777, true);
		$configWorld = $layoutDir . "/config/world.yml";
		\file_put_contents($configWorld, "level:\n  weather: false\n");
		$configPathOk = $layoutServer->getConfigFile("world.yml") === $configWorld;

		return [
			["fresh_split_files_created", $created, "全新 dataPath 自动生成四个核心配置"],
			["fresh_no_legacy_backup", \count($oldFiles) === 0, "没有旧配置时不会产生 .old 备份"],
			["fresh_defaults_loaded", $defaultsOk, "新生成配置使用 resources 模板默认值"],
			["core_config_keys_mapping", $mappingOk, "Server::CORE_CONFIG_KEYS 与预期归属一致"],
			["templates_contain_owned_keys", $templateKeysOk, "四个模板的顶层键与 CORE_CONFIG_KEYS 完全一致"],
			["loaded_configs_have_owned_keys", $loadedKeysOk, "加载后的四个文件都含归属键且无解析错误"],
			["legacy_root_config_path_fallback", $legacyPathOk, "config/ 不存在时 getConfigFile 回退到根目录旧文件"],
			["config_dir_config_path_preferred", $configPathOk, "config/ 与根目录同名时优先使用 config/"]
		];
	}

	private static function testEmptyAndInvalidFallback() : array{
		$results = [];

		$emptyBase = self::subdir("empty-config");
		@\mkdir($emptyBase . "/config", 0777, true);
		$emptyServerPath = $emptyBase . "/config/server.yml";
		\file_put_contents($emptyServerPath, "");
		$emptyServer = self::makeServer($emptyBase);
		$emptyLoaded = self::loadSplitConfigs($emptyServer);
		$emptyGroup = $emptyLoaded[1];
		$emptyCfg = $emptyLoaded[0]["server.yml"]["config"];
		$emptyServer2 = self::makeServer($emptyBase);
		// 再用一次完整加载验证空文件仍可安全加载，且 getProperty 使用调用方默认值。
		self::loadSplitConfigs($emptyServer2);
		$results[] = [
			"empty_config_loaded_safely",
			$emptyCfg->check() === true and $emptyCfg->getLoadError() === null and $emptyCfg->getAll() === [],
			"空 YAML 文件不抛异常，Config 正常为空配置"
		];
		$results[] = [
			"empty_config_defaults_available",
			$emptyGroup->getNested("settings.language", "fallback") === "fallback"
				and $emptyServer2->getProperty("settings.language", "fallback-lang") === "fallback-lang"
				and \is_file($emptyBase . "/config/world.yml")
				and \is_file($emptyBase . "/config/gameplay.yml")
				and \is_file($emptyBase . "/config/debug.yml"),
			"空配置文件时其它缺失模板会被补齐，读取返回调用方默认值"
		];
		$results[] = [
			"empty_config_file_not_overwritten",
			\file_get_contents($emptyServerPath) === "",
			"空配置文件不会被默认模板覆盖"
		];

		$invalidBase = self::subdir("invalid-split");
		@\mkdir($invalidBase . "/config", 0777, true);
		$invalidServerPath = $invalidBase . "/config/server.yml";
		$invalidServerContent = "settings:\n  language: \"eng\"\n async-workers: 4\n";
		\file_put_contents($invalidServerPath, $invalidServerContent);
		$legacyContent = "settings:\n  language: \"fra\"\n  shutdown-message: \"from-legacy\"\n";
		\file_put_contents($invalidBase . "/pocketmine.yml", $legacyContent);
		$invalidServer = self::makeServer($invalidBase);
		$invalidLoaded = self::loadSplitConfigs($invalidServer);
		$invalidLogger = $invalidServer->getLogger();
		$results[] = [
			"invalid_split_file_reported",
			$invalidLoaded[0]["server.yml"]["config"]->getLoadError() !== null
				and $invalidLogger->countLevel("warning") > 0,
			"非法 server.yml 产生 loadError 并记录警告"
		];
		$results[] = [
			"invalid_split_file_not_overwritten",
			\file_get_contents($invalidServerPath) === $invalidServerContent,
			"解析失败的拆分配置不会被覆盖"
		];
		$results[] = [
			"invalid_split_legacy_retained",
			\is_file($invalidBase . "/config/pocketmine.yml")
				and \file_get_contents($invalidBase . "/config/pocketmine.yml") === $legacyContent
				and !\is_file($invalidBase . "/config/pocketmine.yml.old"),
			"目标配置无法写回时保留旧文件且不生成 .old"
		];
		$results[] = [
			"invalid_split_legacy_warning_logged",
			$invalidLogger->contains("warning", "pocketmine.yml"),
			"迁移保存失败时记录含旧文件名的警告"
		];
		$results[] = [
			"invalid_split_other_templates_ready",
			\is_file($invalidBase . "/config/world.yml")
				and \is_file($invalidBase . "/config/gameplay.yml")
				and \is_file($invalidBase . "/config/debug.yml")
				and $invalidLoaded[1]->getNested("debug.level") === 1,
			"单个配置文件损坏不影响其它拆分配置与模板初始化"
		];

		$legacyBase = self::subdir("invalid-legacy");
		$invalidLegacyContent = "settings:\n  language: \"eng\"\n bad-indent: 1\n";
		\file_put_contents($legacyBase . "/pocketmine.yml", $invalidLegacyContent);
		$legacyServer = self::makeServer($legacyBase);
		$legacyLoaded = self::loadSplitConfigs($legacyServer);
		$legacyLogger = $legacyServer->getLogger();
		$legacyPaths = $legacyLoaded[2];
		$results[] = [
			"invalid_legacy_skipped_with_warning",
			$legacyLogger->contains("warning", "pocketmine.yml") and $legacyLogger->contains("warning", "解析失败"),
			"非法旧 YAML 被跳过并记录警告，不崩服"
		];
		$results[] = [
			"invalid_legacy_file_retained",
			\is_file($legacyBase . "/config/pocketmine.yml")
				and \file_get_contents($legacyBase . "/config/pocketmine.yml") === $invalidLegacyContent
				and !\is_file($legacyBase . "/config/pocketmine.yml.old"),
			"非法旧配置保留原文件且不改名备份"
		];
		$results[] = [
			"invalid_legacy_templates_default",
			self::reloadConfig($legacyPaths["server.yml"])->getNested("settings.language") === "chs"
				and $legacyLoaded[1]->getNested("player.hunger") === true
				and $legacyLoaded[1]->getNested("debug.level") === 1,
			"非法旧配置被跳过时继续用模板默认值启动"
		];

		return $results;
	}

	private static function testMergeSemantics() : array{
		$base = self::subdir("merge-semantics");
		$server = self::makeServer($base);

		$initial = [
			"existing" => ["keep" => "target"],
			"zero" => 0,
			"flag" => false,
			"empty-string" => "",
			"list" => [1, 2],
			"scalar" => "old"
		];
		$path = $base . "/merge-overwrite.yml";
		$config = new Config($path, Config::YAML, $initial);
		$legacy = [
			"existing" => ["keep" => "legacy", "added" => "yes"],
			"zero" => 9,
			"flag" => true,
			"empty-string" => "filled",
			"list" => [3, 4],
			"scalar" => "new",
			"types" => [
				"bool" => false,
				"int" => -7,
				"float" => 2.5,
				"string" => "中文",
				"null" => null,
				"empty-list" => [],
				"nested" => ["deep" => ["x" => 1]]
			]
		];
		$count = self::invoke($server, "mergeLegacyConfigValue", [$config, [], $legacy, true]);
		$valuesOk = $config->getNested("existing.keep") === "legacy"
			and $config->getNested("existing.added") === "yes"
			and $config->getNested("zero") === 9
			and $config->getNested("flag") === true
			and $config->getNested("empty-string") === "filled"
			and $config->getNested("list") === [3, 4]
			and $config->getNested("scalar") === "new"
			and $config->getNested("types.bool") === false
			and $config->getNested("types.int") === -7
			and $config->getNested("types.float") === 2.5
			and $config->getNested("types.string") === "中文"
			and $config->getNested("types.empty-list") === []
			and $config->getNested("types.nested.deep.x") === 1;
		$nullSkipped = $config->getNested("types.null", "__missing__") === "__missing__";

		$config->save(false);
		$reloaded = self::reloadConfig($path);
		$roundTripOk = $reloaded->getNested("zero") === 9
			and $reloaded->getNested("flag") === true
			and $reloaded->getNested("list") === [3, 4]
			and $reloaded->getNested("types.bool") === false
			and $reloaded->getNested("types.int") === -7
			and $reloaded->getNested("types.float") === 2.5
			and $reloaded->getNested("types.string") === "中文"
			and $reloaded->getNested("types.empty-list") === []
			and $reloaded->getNested("types.null", "__missing__") === "__missing__";

		$path2 = $base . "/merge-preserve.yml";
		$config2 = new Config($path2, Config::YAML, $initial);
		$legacy2 = [
			"existing" => ["keep" => "legacy", "added" => "yes"],
			"zero" => 9,
			"flag" => true,
			"empty-string" => "filled",
			"list" => [3, 4],
			"scalar" => "new",
			"missing" => ["nested" => ["newkey" => "v"]],
			"new-list" => ["a"]
		];
		$count2 = self::invoke($server, "mergeLegacyConfigValue", [$config2, [], $legacy2, false]);
		$preservedOk = $config2->getNested("existing.keep") === "target"
			and $config2->getNested("zero") === 0
			and $config2->getNested("flag") === false
			and $config2->getNested("empty-string") === ""
			and $config2->getNested("list") === [1, 2]
			and $config2->getNested("scalar") === "old";
		$addedOk = $config2->getNested("existing.added") === "yes"
			and $config2->getNested("missing.nested.newkey") === "v"
			and $config2->getNested("new-list") === ["a"];

		return [
			["merge_overwrite_leaf_count", $count === 13, "overwrite=true 写入 13 个叶子键，实际 " . $count],
			["merge_overwrite_values_and_types", $valuesOk, "覆盖模式保留 bool/int/float/string/列表/空数组类型"],
			["merge_overwrite_skips_null", $nullSkipped, "旧配置里的 null 叶子被跳过"],
			["merge_overwrite_yaml_roundtrip", $roundTripOk, "覆盖结果保存后重新读取类型保持一致"],
			["merge_preserve_leaf_count", $count2 === 3, "overwrite=false 只写入 3 个缺失叶子，实际 " . $count2],
			["merge_preserve_existing_values", $preservedOk, "已有目标值（含 false/0/空串/列表）不被覆盖"],
			["merge_preserve_adds_missing", $addedOk, "缺失的嵌套与列表键会被补上"]
		];
	}

	private static function testBackupSnapshotRestore() : array{
		$base = self::subdir("backup-snapshot");
		$results = [];

		$defaultInclude = BackupManager::DEFAULT_INCLUDE;
		$requiredIncludes = ["config", "pocketmine.yml", "genisys.yml", "server.yml", "world.yml", "gameplay.yml", "debug.yml"];
		$missingIncludes = [];
		foreach($requiredIncludes as $item){
			if(!\in_array($item, $defaultInclude, true)){
				$missingIncludes[] = $item;
			}
		}
		$results[] = [
			"backup_default_include_has_configs",
			\count($missingIncludes) === 0,
			"默认备份列表包含 config 与全部核心配置文件"
		];

		if(!\extension_loaded("pthreads") and !\extension_loaded("pmmpthread")){
			$results[] = ["backup_snapshot_success", true, "跳过：PHP 未加载 pthreads/pmmpthread"];
			$results[] = ["backup_prune_keeps_latest", true, "跳过：PHP 未加载 pthreads/pmmpthread"];
			return $results;
		}
		$root = \dirname(__DIR__);
		require_once $root . "/src/pocketmine/scheduler/AsyncTask.php";
		require_once $root . "/src/pocketmine/scheduler/BackupTask.php";

		$dataPath = $base . "/server/";
		if(!\is_dir($dataPath)){
			@\mkdir($dataPath, 0777, true);
		}
		\file_put_contents($dataPath . "pocketmine.yml", \implode("\n", [
			"settings:",
			"  language: \"eng\"",
			"memory:",
			"  main-hard-limit: 2048",
			"nether:",
			"  allow-nether: false",
			""
		]));
		$server = self::makeServer($dataPath);
		self::loadSplitConfigs($server);

		@\mkdir($dataPath . "worlds/world", 0777, true);
		\file_put_contents($dataPath . "worlds/world/level.dat", "level-data");
		\file_put_contents($dataPath . "worlds/world/session.lock", "locked");

		$include = ["config", "worlds", "missing-entry"];
		$snap1 = $base . "/backups/test/20260101-000001";
		$task1 = new BackupTask("test", $dataPath, $snap1, "", $include);
		$task1->onRun();
		$result1 = \is_array($task1->getResult()) ? $task1->getResult() : [];
		$success1 = isset($result1["success"]) and $result1["success"] === true;
		$results[] = [
			"backup_snapshot_success",
			$success1 and isset($result1["files"]) and $result1["files"] >= 4,
			"BackupTask 同步生成配置快照"
		];

		$snapServerPath = $snap1 . "/config/server.yml";
		$liveServerPath = $dataPath . "config/server.yml";
		$copiedOk = \is_file($snapServerPath)
			and \file_get_contents($snapServerPath) === \file_get_contents($liveServerPath)
			and \is_file($snap1 . "/config/world.yml")
			and \is_file($snap1 . "/worlds/world/level.dat")
			and !\is_file($snap1 . "/worlds/world/session.lock")
			and !\file_exists($snap1 . "/missing-entry");
		$results[] = [
			"backup_snapshot_config_copied",
			$copiedOk,
			"快照包含 config 与 worlds 资源并跳过 session.lock"
		];

		// 模拟线上 server.yml 丢失，再从快照恢复并走生产配置加载。
		@\unlink($liveServerPath);
		\copy($snapServerPath, $liveServerPath);
		$restoredLoaded = self::loadSplitConfigs(self::makeServer($dataPath));
		$restoredGroup = $restoredLoaded[1];
		$results[] = [
			"backup_restore_reads_migrated_values",
			$restoredGroup->getNested("settings.language") === "eng"
				and $restoredGroup->getNested("memory.main-hard-limit") === 2048
				and $restoredGroup->getNested("nether.allow-nether") === false,
			"从快照恢复的 server/world 配置可被 ConfigGroup 正确读取"
		];

		$liveCfg = new Config($liveServerPath, Config::YAML, []);
		$liveCfg->setNested("settings.language", "fra");
		$liveCfg->save(false);

		$snap2 = $base . "/backups/test/20260101-000002";
		$task2 = new BackupTask("test", $dataPath, $snap2, $snap1, ["config"]);
		$task2->onRun();
		$result2 = \is_array($task2->getResult()) ? $task2->getResult() : [];
		$incrementalOk = isset($result2["success"]) and $result2["success"] === true
			and \is_file($snap2 . "/config/server.yml")
			and self::reloadConfig($snap2 . "/config/server.yml")->getNested("settings.language") === "fra"
			and self::reloadConfig($snap1 . "/config/server.yml")->getNested("settings.language") === "eng";
		$results[] = [
			"backup_incremental_preserves_old_snapshot",
			$incrementalOk,
			"增量快照写入新配置，旧快照仍保留恢复点旧值"
		];
		$countsOk = isset($result2["files"], $result2["copied"], $result2["linked"])
			and $result2["files"] > 0
			and $result2["copied"] + $result2["linked"] === $result2["files"];
		$results[] = [
			"backup_incremental_counts_consistent",
			$countsOk,
			"增量快照每个文件都被复制或硬链接计数覆盖"
		];

		$pruneRoot = $base . "/prune-backups/";
		@\mkdir($pruneRoot . "test", 0777, true);
		$snaps = ["20260101-000001", "20260101-000002", "20260101-000003", "20260101-000004"];
		foreach($snaps as $snap){
			@\mkdir($pruneRoot . "test/" . $snap, 0777, true);
			\file_put_contents($pruneRoot . "test/" . $snap . "/x", $snap);
		}
		$manager = (new \ReflectionClass(BackupManager::class))->newInstanceWithoutConstructor();
		self::setProperty($manager, "backupRoot", $pruneRoot, BackupManager::class);
		self::setProperty($manager, "tiers", ["test" => ["interval" => 60, "keep" => 2]], BackupManager::class);
		$removed = $manager->prune("test");
		$remaining = $manager->listSnapshots("test");
		$results[] = [
			"backup_prune_keeps_latest",
			$removed === 2 and $remaining === ["20260101-000003", "20260101-000004"],
			"保留策略删除最旧的 2 份，只留下最新 2 份"
		];

		return $results;
	}

	private static function testFailurePaths() : array{
		$results = [];

		$writeDir = self::subdir("write-failure");
		\file_put_contents($writeDir . "/blocked", "not-a-directory");
		$writeServer = self::makeServer($writeDir);
		$threw = false;
		try{
			$writeServer->writePersistentFile($writeDir . "/blocked/server.yml", "data");
		}catch(\RuntimeException $e){
			$threw = true;
		}
		$results[] = [
			"write_failure_throws_without_overwrite",
			$threw
				and \file_get_contents($writeDir . "/blocked") === "not-a-directory"
				and !\file_exists($writeDir . "/blocked/server.yml"),
			"目标父路径不可创建时抛出 RuntimeException 且不破坏原文件"
		];

		$readonlyBase = self::subdir("readonly-backup");
		$legacyDir = $readonlyBase . "/legacy";
		@\mkdir($legacyDir, 0777, true);
		$legacyPath = $legacyDir . "/pocketmine.yml";
		$legacyContent = "settings:\n  language: \"eng\"\n";
		\file_put_contents($legacyPath, $legacyContent);
		@\chmod($legacyDir, 0555);
		$probe = $legacyDir . "/probe";
		$writable = @\file_put_contents($probe, "x") !== false;
		try{
			if($writable){
				@\unlink($probe);
				$results[] = ["backup_readonly_returns_null_and_keeps_file", true, "跳过：当前环境忽略目录只读权限"];
			}else{
				$server = self::makeServer($readonlyBase);
				$returned = self::invoke($server, "backupLegacyConfig", [$legacyPath]);
				$oldFiles = (array) \glob($legacyDir . "/pocketmine.yml.old*");
				$results[] = [
					"backup_readonly_returns_null_and_keeps_file",
					$returned === null
						and \is_file($legacyPath)
						and \file_get_contents($legacyPath) === $legacyContent
						and \count($oldFiles) === 0,
					"目标目录不可写时备份返回 null，旧文件原样保留"
				];
			}
		}finally{
			@\chmod($legacyDir, 0777);
		}

		$roMigrateBase = self::subdir("readonly-migration");
		$configDir = $roMigrateBase . "/config";
		@\mkdir($configDir, 0777, true);
		$entries = [];
		foreach(Server::CORE_CONFIG_KEYS as $name => $keys){
			$path = $configDir . "/" . $name;
			\file_put_contents($path, "seed: true\n");
			$entries[$name] = [
				"config" => new Config($path, Config::YAML, []),
				"keys" => $keys,
				"fresh" => false
			];
		}
		$roLegacyPath = $roMigrateBase . "/pocketmine.yml";
		$roLegacyContent = "settings:\n  language: \"fra\"\n";
		\file_put_contents($roLegacyPath, $roLegacyContent);
		@\chmod($roMigrateBase, 0555);
		$roProbe = $roMigrateBase . "/probe";
		$roWritable = @\file_put_contents($roProbe, "x") !== false;
		try{
			if($roWritable){
				@\unlink($roProbe);
				$results[] = ["migration_readonly_backup_failure_keeps_legacy", true, "跳过：当前环境忽略目录只读权限"];
			}else{
				$server = self::makeServer($roMigrateBase);
				self::invoke($server, "migrateSplitConfigs", [$entries]);
				$serverCfg = self::reloadConfig($configDir . "/server.yml");
				$results[] = [
					"migration_readonly_backup_failure_keeps_legacy",
					$serverCfg->getNested("settings.language") === "fra"
						and \is_file($roLegacyPath)
						and \file_get_contents($roLegacyPath) === $roLegacyContent
						and !\is_file($roLegacyPath . ".old")
						and $server->getLogger()->contains("warning", "pocketmine.yml"),
					"旧文件改名失败时配置仍写入拆分文件，旧文件保留并告警"
				];
			}
		}finally{
			@\chmod($roMigrateBase, 0777);
		}

		return $results;
	}

	private static function removeTree(string $path){
		if(!\file_exists($path) and !\is_link($path)){
			return;
		}
		if(\is_link($path) or \is_file($path)){
			@\unlink($path);

			return;
		}
		@\chmod($path, 0777);
		$entries = @\scandir($path);
		if(!\is_array($entries)){
			@\rmdir($path);

			return;
		}
		foreach($entries as $entry){
			if($entry === "." or $entry === ".."){
				continue;
			}
			self::removeTree($path . "/" . $entry);
		}
		@\rmdir($path);
	}
}
