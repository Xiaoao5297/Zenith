<?php

/*
 * Badcat Genisys InCore
 * QQ:3416515738
*/

namespace pocketmine;

use pocketmine\block\Block;
use pocketmine\command\CommandReader;
use pocketmine\command\CommandSender;
use pocketmine\command\ConsoleCommandSender;
use pocketmine\command\PluginIdentifiableCommand;
use pocketmine\command\SimpleCommandMap;
use pocketmine\entity\Arrow;
use pocketmine\entity\Attribute;
use pocketmine\entity\Effect;
use pocketmine\entity\Egg;
use pocketmine\entity\Entity;
use pocketmine\entity\LeashKnot;
use pocketmine\entity\FallingSand;
use pocketmine\entity\Fireball;
use pocketmine\entity\FishingHook;
use pocketmine\entity\Human;
use pocketmine\entity\Item as DroppedItem;
use pocketmine\entity\MinecartChest;
use pocketmine\entity\MinecartHopper;
use pocketmine\entity\MinecartTNT;
use pocketmine\entity\PrimedTNT;
use pocketmine\entity\Rabbit;
use pocketmine\entity\SmallFireball;
use pocketmine\entity\Snowball;
use pocketmine\entity\Squid;
use pocketmine\entity\Villager;
use pocketmine\entity\Husk;
use pocketmine\entity\Stray;
use pocketmine\entity\Zombie;
use pocketmine\entity\ZombieVillager;
use pocketmine\event\HandlerList;
use pocketmine\event\level\LevelInitEvent;
use pocketmine\event\level\LevelLoadEvent;
use pocketmine\event\server\QueryRegenerateEvent;
use pocketmine\event\server\ServerCommandEvent;
use pocketmine\event\Timings;
use pocketmine\event\TimingsHandler;
use pocketmine\event\TranslationContainer;
use pocketmine\inventory\CraftingManager;
use pocketmine\inventory\InventoryType;
use pocketmine\inventory\Recipe;
use pocketmine\inventory\ShapedRecipe;
use pocketmine\inventory\ShapelessRecipe;
use pocketmine\item\enchantment\Enchantment;
use pocketmine\item\enchantment\EnchantmentLevelTable;
use pocketmine\item\Item;
use pocketmine\lang\BaseLang;
use pocketmine\level\format\anvil\Anvil;
use pocketmine\level\format\leveldb\LevelDB;
use pocketmine\level\format\LevelProviderManager;
use pocketmine\level\format\mcregion\McRegion;
use pocketmine\level\generator\biome\Biome;
use pocketmine\level\generator\Flat;
use pocketmine\level\generator\VoidGS;
use pocketmine\level\generator\Generator;
use pocketmine\level\generator\gorigional\Gorigional;
use pocketmine\level\generator\hell\Nether;
use pocketmine\level\generator\normal\Normal;
use pocketmine\level\Level;
use pocketmine\metadata\EntityMetadataStore;
use pocketmine\metadata\LevelMetadataStore;
use pocketmine\metadata\PlayerMetadataStore;
use pocketmine\math\Vector3;
use pocketmine\nbt\NBT;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\DoubleTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\FloatTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\LongTag;
use pocketmine\nbt\tag\ShortTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\network\CompressBatchedTask;
use pocketmine\network\DataPacketManager;
use pocketmine\network\Network;
use pocketmine\network\protocol\BatchPacket;
use pocketmine\network\protocol\CraftingDataPacket;
use pocketmine\network\protocol\DataPacket;
use pocketmine\network\protocol\PlayerListPacket;
use pocketmine\network\query\QueryHandler;
use pocketmine\network\RakLibInterface;
use pocketmine\network\rcon\RCON;
use pocketmine\network\SourceInterface;
use pocketmine\network\upnp\UPnP;
use pocketmine\permission\BanList;
use pocketmine\permission\DefaultPermissions;
use pocketmine\plugin\FolderPluginLoader;
use pocketmine\plugin\PharPluginLoader;
use pocketmine\plugin\Plugin;
use pocketmine\plugin\PluginLoadOrder;
use pocketmine\plugin\PluginManager;
use pocketmine\plugin\ScriptPluginLoader;
use pocketmine\scheduler\FileWriteTask;
use pocketmine\scheduler\SendUsageTask;
use pocketmine\scheduler\ServerScheduler;
use pocketmine\tile\BrewingStand;
use pocketmine\tile\Cauldron;
use pocketmine\tile\Chest;
use pocketmine\tile\Comparator;
use pocketmine\tile\Dispenser;
use pocketmine\tile\DLDetector;
use pocketmine\tile\Dropper;
use pocketmine\tile\EnchantTable;
use pocketmine\tile\FlowerPot;
use pocketmine\tile\Furnace;
use pocketmine\tile\Hopper;
use pocketmine\tile\ItemFrame;
use pocketmine\tile\MobSpawner;
use pocketmine\tile\PistonArm;
use pocketmine\tile\Sign;
use pocketmine\tile\Skull;
use pocketmine\tile\Tile;
use pocketmine\utils\Binary;
use pocketmine\utils\ChunkException;
use pocketmine\utils\Color;
use pocketmine\utils\Config;
use pocketmine\utils\ConfigGroup;
use pocketmine\utils\LevelException;
use pocketmine\utils\MainLogger;
use pocketmine\utils\ServerException;
use pocketmine\utils\ServerKiller;
use pocketmine\utils\Terminal;
use pocketmine\utils\TextFormat;
use pocketmine\utils\TextWrapper; //原注释代码
use pocketmine\utils\Utils;
use pocketmine\utils\UUID;
use pocketmine\utils\VersionString;

use pocketmine\entity\Chicken;
use pocketmine\entity\Cow;
use pocketmine\entity\Pig;
use pocketmine\entity\Sheep;
use pocketmine\entity\Witch;
use pocketmine\entity\Wolf;
use pocketmine\entity\Mooshroom;
use pocketmine\entity\Creeper;
use pocketmine\entity\Skeleton;
use pocketmine\entity\Spider;
use pocketmine\entity\PigZombie;
use pocketmine\entity\Slime;
use pocketmine\entity\Enderman;
use pocketmine\entity\Silverfish;
use pocketmine\entity\CaveSpider;
use pocketmine\entity\Ghast;
use pocketmine\entity\Horse;
use pocketmine\entity\LavaSlime;
use pocketmine\entity\Bat;
use pocketmine\entity\Blaze;
use pocketmine\entity\Ocelot;
use pocketmine\entity\IronGolem;
use pocketmine\entity\SnowGolem;
use pocketmine\entity\Lightning;
use pocketmine\entity\XPOrb;
use pocketmine\entity\ThrownExpBottle;
use pocketmine\entity\Boat;
use pocketmine\entity\Minecart;
use pocketmine\entity\ThrownPotion;
use pocketmine\entity\Painting;
use pocketmine\utils\Poems;
use pocketmine\item\map\MapData;

/**
 * The class that manages everything
 */
class Server{
	const BROADCAST_CHANNEL_ADMINISTRATIVE = "pocketmine.broadcast.admin";
	const BROADCAST_CHANNEL_USERS = "pocketmine.broadcast.user";

	const PLAYER_MSG_TYPE_MESSAGE = 0;
	const PLAYER_MSG_TYPE_TIP = 1;
	const PLAYER_MSG_TYPE_POPUP = 2;

	/**
	 * 拆分后的核心配置文件名 => 该文件负责的顶层键。
	 * 键名与旧的 pocketmine.yml / genisys.yml 完全一致，老配置可以原样迁移。
	 */
	const CORE_CONFIG_KEYS = [
		"server.yml" => ["settings", "memory", "network", "ticks-per", "aliases"],
		"world.yml" => ["anti-xray", "level-settings", "chunk-sending", "chunk-ticking", "chunk-generation", "spawn-limits", "worlds", "level", "world", "nether", "ender", "skyworld"],
		"gameplay.yml" => ["player", "server", "redstone", "ai"],
		"debug.yml" => ["debug"],
	];

	/**
	 * 旧配置文件名 => [顶层键 => 新配置文件名]。
	 * 未列出的键 (config / synapse / dserver) 随功能删除，迁移时静默忽略。
	 */
	const LEGACY_CONFIG_KEYS = [
		"pocketmine.yml" => [
			"settings" => "server.yml",
			"memory" => "server.yml",
			"network" => "server.yml",
			"ticks-per" => "server.yml",
			"aliases" => "server.yml",
			"anti-xray" => "world.yml",
			"nether" => "world.yml",
			"level-settings" => "world.yml",
			"chunk-sending" => "world.yml",
			"chunk-ticking" => "world.yml",
			"chunk-generation" => "world.yml",
			"spawn-limits" => "world.yml",
			"worlds" => "world.yml",
			"debug" => "debug.yml",
		],
		"genisys.yml" => [
			"level" => "world.yml",
			"player" => "gameplay.yml",
			"nether" => "world.yml",
			"ender" => "world.yml",
			"skyworld" => "world.yml",
			"world" => "world.yml",
			"server" => "gameplay.yml",
			"redstone" => "gameplay.yml",
			"ai" => "gameplay.yml",
		],
	];

	/** @var Server */
	private static $instance = null;

	/** @var string[] Player data that could not be read; never save defaults over it. */
	private $unreadablePlayerData = [];

	/** @var \Threaded */
	private static $sleeper = null;

	/** @var BanList */
	private $banByName = null;

	/** @var BanList */
	private $banByIP = null;

	/** @var BanList */
	private $banByCID = \null;

	/** @var Config */
	private $operators = null;

	/** @var Config */
	private $whitelist = null;

	/** @var string|null 核心配置模板的语言代码缓存 (见 getCoreConfigLanguage()) */
	private $coreConfigLanguage = null;

	/** @var bool */
	private $isRunning = true;

	private $hasStopped = false;

	/** @var PluginManager */
	private $pluginManager = null;

	private $profilingTickRate = 20;

	/** @var ServerScheduler */
	private $scheduler = null;

	/**
	 * Counts the ticks since the server start
	 *
	 * @var int
	 */
	private $tickCounter;
	private $nextTick = 0;
	private $tickAverage = [20, 20, 20, 20, 20, 20, 20, 20, 20, 20, 20, 20, 20, 20, 20, 20, 20, 20, 20, 20];
	private $useAverage = [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0];
	private $maxTick = 20;
	private $maxUse = 0;

	private $sendUsageTicker = 0;

	private $dispatchSignals = false;

	/** @var \AttachableThreadedLogger */
	private $logger;

	/** @var MemoryManager */
	private $memoryManager;

	/** @var CommandReader */
	private $console = null;
	//private $consoleThreaded;

	/** @var SimpleCommandMap */
	private $commandMap = null;

	/** @var \pocketmine\utils\BackupManager|null */
	private $backupManager = null;

	/** @var CraftingManager */
	private $craftingManager;

	/** @var ConsoleCommandSender */
	private $consoleSender;

	/** @var int */
	private $maxPlayers;

	/** @var bool */
	private $autoSave;

	/** @var RCON */
	private $rcon;

	/** @var EntityMetadataStore */
	private $entityMetadata;

	/** @var PlayerMetadataStore */
	private $playerMetadata;

	/** @var LevelMetadataStore */
	private $levelMetadata;

	/** @var Network */
	private $network;

	/** @var \pocketmine\anticheat\AntiCheat */
	private $antiCheat;

	private $networkCompressionAsync = true;
	public $networkCompressionLevel = 7;
	// public $InCoreVersion = "0.7Alpha";

	private $autoTickRate = true;
	private $autoTickRateLimit = 20;
	private $alwaysTickPlayers = false;
	private $baseTickRate = 1;

	private $autoSaveTicker = 0;
	private $autoSaveTicks = 6000;

	/** @var BaseLang */
	private $baseLang;

	private $forceLanguage = false;

	private $serverID;

	private $autoloader;
	private $filePath;
	private $dataPath;
	private $pluginPath;

	private $uniquePlayers = [];

	/** @var QueryHandler */
	private $queryHandler;

	/** @var QueryRegenerateEvent */
	private $queryRegenerateTask = null;

	/** @var Config */
	private $properties;

	private $propertyCache = [];

	/** @var ConfigGroup */
	private $config;

	/** @var Player[] */
	private $players = [];

	/** @var Player[] */
	private $playerList = [];

	private $identifiers = [];

	/** @var Level[] */
	private $levels = [];

	/** @var Level */
	private $levelDefault = null;

	public $aboutstring = "";

	/** Advanced Config */
	public $advancedConfig = null;

	/** @var array<string, string[]> */
	public $worldBehaviorConfig = [];

	public $weatherEnabled = true;
	public $foodEnabled = true;
	public $expEnabled = true;
	public $keepInventory = false;
	public $netherEnabled = false;
	public $netherName = "nether";
	public $netherLevel = null;
	public $enderEnabled = false;
	public $enderName = "ender";
    public $enderLevel = null;
    /* Sky World Config */
	public $skyworldEnabled = false;
	public $skyworldName = "skyworld";
	public $skyworldLevel = null;
	public $skyworldx = 0;
	public $skyworldy = 64;
	public $skyworldz = 0;

	/** @var MapData */
	public $MapData = null;
	public $weatherRandomDurationMin = 6000;
	public $weatherRandomDurationMax = 12000;
	public $lookup = [];
	public $hungerHealth = 10;
	public $lightningTime = 200;
	public $lightningFire = false;
	public $expCache = [];
	public $expWriteAhead = 200;
	public $aiConfig = [];
	public $aiEnabled = false;
	public $consoleTitle = true;
	public $inventoryNum = 36;
	public $hungerTimer = 80;
	public $maxEntitiesPerChunk = 64;
	public $attackCooldown = 0.15;
	public $transactionTimeout = 2;
	public $spawnInvulnerabilityTicks = 60;
	public $portalCooldownTicks = 80;
	public $starvationInterval = 20;
	public $foodUsageSprint = 500;
	public $foodUsageWalk = 250;
	public $regenerationInterval = 80;
	public $regenerationFoodThreshold = 18;
	public $interactDistance = 13;
	//WEAK-003: configurable tick overload warning threshold (TPS average below this triggers the warning)
	public $tickOverloadThreshold = 15;
	//SEC-014: server-side fast-eat rate limit switch (eatFoodInHand enforces EAT_MIN_INTERVAL when true)
	public $antiFastEat = true;
	public $spawnProtectionRadius = null;
	public $version;
	public $allowSnowGolem;
	public $allowIronGolem;
	public $autoClearInv = true;
	public $redstoneEnabled = false;
	public $allowFrequencyPulse = true;
	public $anviletEnabled = false;
	public $pulseFrequency = 20;
	public $playerMsgType = self::PLAYER_MSG_TYPE_MESSAGE;
	public $playerLoginMsg = "";
	public $playerLogoutMsg = "";
	public $asyncChunkRequest = true;
	public $recipesFromJson = false;
	public $creativeItemsFromJson = false;
	public $minecartMovingType = 0;
	public $checkMovement = false;
	public $keepExperience = false;
	public $limitedCreative = true;
	public $chunkRadius = -1;
	public $destroyBlockParticle = true;
	public $allowSplashPotion = true;
	public $fireSpread = true;
	public $advancedCommandSelector = true;

	/** @var CraftingDataPacket */
	private $recipeList = null;

	/** @var CraftingDataPacket[] 按协议版本缓存的配方列表 */
	private $recipeLists = [];


	/**
	 * @return string
	 */
	public function getName() : string{
		return "Genisys";
	}

	/**
	 * @return bool
	 */
	public function isRunning(){
		return $this->isRunning === true;
	}

	/**
	 * @return string
	 */
	public function getPocketMineVersion(){
		return \pocketmine\VERSION;
	}

	/**
	 * @return string
	 */
	public function getCodename(){
		return \pocketmine\CODENAME;
	}

	/**
	 * @return string
	 */
	public function getVersion(){
		return \pocketmine\MINECRAFT_VERSION;
	}

	/**
	 * @return string
	 */
	public function getApiVersion(){
		return \pocketmine\API_VERSION;
	}


	/**
	 * @return string
	 */
	public function getiTXApiVersion(){
		return \pocketmine\GENISYS_API_VERSION;
	}

	/**
	 * @return string
	 */
	public function getGeniApiVersion(){
		return \pocketmine\GENISYS_API_VERSION;
	}

	/**
	 * @return string
	 */
	public function getFilePath(){
		return $this->filePath;
	}

	/**
	 * @return string
	 */
	public function getConfigPath(){
		return $this->dataPath . "config" . DIRECTORY_SEPARATOR;
	}

	/**
	 * Resolve a core config file. New layout: config/<name>.
	 * Legacy layout (server root) is still supported as a fallback, so an
	 * old server works without copying anything. If neither exists, the
	 * config/ path is returned so any new default is created there.
	 *
	 * @param string $name
	 * @return string
	 */
	public function getConfigFile($name){
		$dir = $this->getConfigPath();
		if(file_exists($dir . $name)){
			return $dir . $name;
		}
		if(file_exists($this->dataPath . $name)){
			return $this->dataPath . $name;
		}
		return $dir . $name;
	}

	/**
	 * Automatically migrate legacy core config files from the server root into
	 * config/. Pure PHP and cross-platform (works on Windows). Existing files
	 * in config/ are never overwritten; uses rename with a copy fallback.
	 */
	private function migrateLegacyConfigs(){
		$dir = $this->getConfigPath();
		if(!is_dir($dir)){
			@mkdir($dir, 0777, true);
		}
		// legacy-name => config-name (preferred names first, so they win)
		$map = [
			"pocketmine.yml" => "pocketmine.yml",
			"genisys.yml" => "genisys.yml",
			"server.yml" => "server.yml",
			"world.yml" => "world.yml",
			"gameplay.yml" => "gameplay.yml",
			"debug.yml" => "debug.yml",
			"server.properties" => "server.properties",
			"ops.txt" => "ops.txt",
			"white-list.txt" => "white-list.txt",
			"whitelist.txt" => "white-list.txt",
			"banned-players.txt" => "banned-players.txt",
			"banned.txt" => "banned-players.txt",
			"banned-ips.txt" => "banned-ips.txt",
			"banned-cids.txt" => "banned-cids.txt",
			"permissions.yml" => "permissions.yml",
			"backup.yml" => "backup.yml"
		];
		$moved = [];
		foreach($map as $legacy => $target){
			$src = $this->dataPath . $legacy;
			$dst = $dir . $target;
			if(!is_file($src) or file_exists($dst)){
				continue;
			}
			if(@rename($src, $dst)){
				$moved[] = $legacy;
			}elseif(@copy($src, $dst)){
				@unlink($src);
				$moved[] = $legacy;
			}
		}
		if(count($moved) > 0){
			$this->logger->info("[配置] 已自动迁移到 config/ : " . implode(", ", $moved));
		}
	}

	/**
	 * 读取核心配置模板使用的语言代码 (settings.language)。
	 *
	 * 规则:
	 *  - server.yml 已存在时读 settings.language，否则回退 eng；
	 *  - 结果缓存在 $coreConfigLanguage，避免每次复制模板都重新解析 YAML；
	 *    server.yml 由本次启动新建时会作废一次缓存，让后续模板用新文件里的语言；
	 *  - 只接受小写字母与数字，非法值 (包含 .. / 路径分隔符等) 一律回退 eng，
	 *    因为该值会被拼进 resources/<lang>/ 模板路径。
	 *
	 * @return string
	 */
	private function getCoreConfigLanguage() : string{
		if($this->coreConfigLanguage !== null){
			return $this->coreConfigLanguage;
		}

		$lang = "eng";
		$serverConfigPath = $this->getConfigFile("server.yml");
		if(is_file($serverConfigPath)){
			try{
				$serverConfig = new Config($serverConfigPath, Config::YAML);
				$value = $serverConfig->getNested("settings.language", "eng");
				if(is_string($value)){
					$lang = $value;
				}
			}catch(\Throwable $e){
				$lang = "eng";
			}
		}

		$lang = strtolower(trim($lang));
		if(preg_match('/^[a-z0-9]{1,16}$/', $lang) !== 1){
			$lang = "eng";
		}

		$this->coreConfigLanguage = $lang;

		return $lang;
	}

	/**
	 * 确保拆分后的核心配置文件存在；不存在时从 resources 复制模板。
	 *
	 * 模板优先取语言目录 resources/<lang>/<name> (语言来自 settings.language)，
	 * 该目录下没有对应文件时回退到 resources/<name>，保证只提供了部分语言的
	 * 目录也能正常启动。
	 *
	 * @param string $name
	 *
	 * @return string 实际使用的文件路径 (沿用 getConfigFile() 的根目录兼容语义)
	 */
	private function ensureCoreConfig($name) : string{
		$path = $this->getConfigFile($name);
		if(!is_file($path)){
			$resourceRoot = $this->filePath . "src/pocketmine/resources/";
			$content = @file_get_contents($resourceRoot . $this->getCoreConfigLanguage() . "/" . $name);
			if(!is_string($content)){
				$content = @file_get_contents($resourceRoot . $name);
			}
			if(is_string($content)){
				$this->writePersistentFile($path, $content);
				if($name === "server.yml"){
					// 刚复制出的 server.yml 自带默认 settings.language，丢掉复制前算出的
					// 语言缓存，让本次启动后续的模板按新文件里的语言选择目录。
					$this->coreConfigLanguage = null;
				}
			}
		}

		return $path;
	}

	/**
	 * 查找旧配置文件的真实位置 (config/ 优先，其次服务器根目录)。
	 *
	 * @param string $name
	 *
	 * @return string|null
	 */
	private function findLegacyConfig($name){
		$configPath = $this->getConfigPath() . $name;
		if(is_file($configPath)){
			return $configPath;
		}
		$rootPath = $this->dataPath . $name;
		if(is_file($rootPath)){
			return $rootPath;
		}

		return null;
	}

	/**
	 * 把旧的 pocketmine.yml / genisys.yml 拆进 server.yml / world.yml / gameplay.yml / debug.yml。
	 *
	 * 规则:
	 *  - 只写新文件里缺的键；新文件是本次启动刚创建的 (fresh) 时，旧值覆盖模板默认值，
	 *    这样老服务器升级后不会丢配置；已经存在的拆分配置永远不被覆盖。
	 *  - pocketmine.yml 在 genisys.yml 之后处理，两者同名的 nether 节以 pocketmine.yml 为准。
	 *  - 迁移成功后旧文件改名为 *.yml.old；已存在同名备份时追加时间戳，保证幂等。
	 *  - YAML 解析失败只告警，保留旧文件并继续用新配置启动，不崩服。
	 *
	 * @param array $configEntries 元素: ["config" => Config, "keys" => string[], "fresh" => bool]
	 */
	private function migrateSplitConfigs(array $configEntries) : void{
		$legacyNames = array_keys(self::LEGACY_CONFIG_KEYS);
		$pending = [];
		foreach($legacyNames as $legacyName){
			$path = $this->findLegacyConfig($legacyName);
			if($path !== null){
				$pending[$legacyName] = $path;
			}
		}
		if(count($pending) === 0){
			return;
		}

		// genisys.yml 先处理，pocketmine.yml 后处理，保证同名节 (nether) 以 pocketmine.yml 为准。
		$order = ["genisys.yml", "pocketmine.yml"];
		foreach($order as $legacyName){
			if(!isset($pending[$legacyName])){
				continue;
			}

			$legacyPath = $pending[$legacyName];
			try{
				$content = @file_get_contents($legacyPath);
				$data = is_string($content) ? @yaml_parse(Config::fixYAMLIndexes($content)) : null;
			}catch(\Throwable $e){
				$data = null;
			}
			if(!is_array($data)){
				$this->logger->warning("[配置] " . $legacyName . " 解析失败，已保留原文件，本次跳过迁移");
				continue;
			}

			$migrated = 0;
			$targetNames = [];
			try{
				foreach(self::LEGACY_CONFIG_KEYS[$legacyName] as $key => $targetName){
					if(!array_key_exists($key, $data) or !isset($configEntries[$targetName])){
						continue;
					}
					$entry = $configEntries[$targetName];
					$migrated += $this->mergeLegacyConfigValue($entry["config"], [$key], $data[$key], $entry["fresh"] === true);
					$targetNames[$targetName] = true;
				}

				foreach($targetNames as $targetName => $unused){
					// 用保留注释的写回方式，迁移后新文件里的中文注释仍然在。
					$this->saveCoreConfigPreservingComments($configEntries[$targetName]["config"], $this->getConfigFile($targetName));
				}
			}catch(\Throwable $e){
				$this->logger->warning("[配置] 从 " . $legacyName . " 迁移时出错 (" . $e->getMessage() . ")，已保留原文件");
				continue;
			}

			$backupPath = $this->backupLegacyConfig($legacyPath);
			if($backupPath === null){
				$this->logger->warning("[配置] 已从 " . $legacyName . " 迁移 " . $migrated . " 个键，但旧文件改名失败，已保留原文件");
			}else{
				$this->logger->info("[配置] 已从 " . $legacyName . " 迁移 " . $migrated . " 个键到 " . implode(", ", array_keys($targetNames)) . "，旧文件已改名为 " . basename($backupPath));
			}
		}
	}

	/**
	 * 把旧配置的一个子树深合并进目标 Config。
	 *
	 * @param Config $config
	 * @param array  $path      当前键路径
	 * @param mixed  $value     旧值
	 * @param bool   $overwrite true = 覆盖目标已有值，false = 只补缺失的键
	 *
	 * @return int 实际写入的叶子键数量
	 */
	private function mergeLegacyConfigValue(Config $config, array $path, $value, bool $overwrite) : int{
		if($value === null){
			return 0;
		}

		if(is_array($value) and count($value) > 0 and !$this->isSequentialList($value)){
			$count = 0;
			foreach($value as $childKey => $childValue){
				$count += $this->mergeLegacyConfigValue($config, array_merge($path, [$childKey]), $childValue, $overwrite);
			}

			return $count;
		}

		$dotted = implode(".", $path);
		if($overwrite or $config->getNested($dotted) === null){
			$config->setNested($dotted, $value);

			return 1;
		}

		return 0;
	}

	/**
	 * 判断数组是不是顺序列表 (0..n-1)，列表当成一个整体写入，不再递归。
	 *
	 * @param array $value
	 *
	 * @return bool
	 */
	private function isSequentialList(array $value) : bool{
		$expected = 0;
		foreach($value as $key => $unused){
			if($key !== $expected){
				return false;
			}
			++$expected;
		}

		return true;
	}

	/**
	 * 把旧配置文件改名成 *.old；已有同名备份时追加时间戳，重复执行不报错。
	 *
	 * @param string $path
	 *
	 * @return string|null 备份路径，失败时返回 null (此时旧文件保持原样)
	 */
	private function backupLegacyConfig($path){
		$target = $path . ".old";
		if(file_exists($target)){
			$stamp = date("Ymd-His");
			$target = $path . ".old." . $stamp;
			$suffix = 1;
			while(file_exists($target)){
				$target = $path . ".old." . $stamp . "-" . $suffix;
				++$suffix;
			}
		}

		if(@rename($path, $target)){
			return $target;
		}
		if(@copy($path, $target)){
			@unlink($path);

			return $target;
		}

		return null;
	}

	/**
	 * 保存一份核心配置，并尽量保留磁盘原文里的注释。
	 *
	 * @param Config $config
	 * @param string $path
	 */
	private function saveCoreConfigPreservingComments(Config $config, $path) : void{
		if($config->getLoadError() !== null){
			throw new \RuntimeException($config->getLoadError());
		}
		if($this->scheduler !== null){
			$this->scheduler->waitForFileWrites($path);
		}
		$content = @file_get_contents($path);
		if(is_string($content)){
			$this->writePersistentFile($path, $this->writeAdvancedConfigDataPreservingComments($content, $config->getAll()));
		}elseif(file_exists($path) or is_link($path) or !$config->save(false)){
			throw new \RuntimeException("Could not save config " . $path);
		}
	}

	/** Submit an asynchronous write, or publish synchronously after earlier writes to the same file. */
	public function writePersistentFile(string $path, $contents, bool $async = false) : void{
		if($async and is_string($contents) and $this->scheduler !== null and !$this->hasStopped){
			$this->scheduler->scheduleAsyncTask(new FileWriteTask($path, $contents));
			return;
		}
		if($this->scheduler !== null){
			$this->scheduler->waitForFileWrites($path);
		}
		$error = null;
		try{
			Utils::atomicWriteFile($path, $contents, $error);
		}catch(\Throwable $e){
			$error = "exception: " . $e->getMessage();
		}
		if($this->scheduler !== null){
			$this->scheduler->recordFileWriteResult($path, $error);
		}
		if($error !== null){
			throw new \RuntimeException("Could not save " . $path . ": " . $error);
		}
	}

	public function getDataPath(){
		return $this->dataPath;
	}

	/**
	 * @return string
	 */
	public function getPluginPath(){
		return $this->pluginPath;
	}

	/**
	 * @return int
	 */
	public function getMaxPlayers(){
		return $this->maxPlayers;
	}

	/**
	 * @return int
	 */
	public function getPort(){
		return $this->getConfigInt("server-port", 19132);
	}

	/**
	 * @return int
	 */
	public function getViewDistance(){
		return max(56, $this->getProperty("chunk-sending.max-chunks", 256));
	}

	/**
	 * @return string
	 */
	public function getIp(){
		return $this->getConfigString("server-ip", "0.0.0.0");
	}

	/**
	 * @deprecated
	 */
	public function getServerName(){
		return $this->getConfigString("motd", "Minecraft PE 0.14 Server");
	}

	public function getServerUniqueId(){
		return $this->serverID;
	}

	/**
	 * @return bool
	 */
	public function getAutoSave(){
		return $this->autoSave;
	}

	/**
	 * @param bool $value
	 */
	public function setAutoSave($value){
		$this->autoSave = (bool) $value;
		foreach($this->getLevels() as $level){
			$level->setAutoSave($this->autoSave);
		}
	}

	/**
	 * @return string
	 */
	public function getLevelType(){
		return $this->getConfigString("level-type", "gorigional");
	}

	/**
	 * @return bool
	 */
	public function getGenerateStructures(){
		return $this->getConfigBoolean("generate-structures", true);
	}

	/**
	 * @return int
	 */
	public function getGamemode(){
		return $this->getConfigInt("gamemode", 0) & 0b11;
	}

	/**
	 * @return bool
	 */
	public function getForceGamemode(){
		return $this->getConfigBoolean("force-gamemode", false);
	}

	/**
	 * Returns the gamemode text name
	 *
	 * @param int $mode
	 *
	 * @return string
	 */
	public static function getGamemodeString($mode){
		switch((int) $mode){
			case Player::SURVIVAL:
				return "%gameMode.survival";
			case Player::CREATIVE:
				return "%gameMode.creative";
			case Player::ADVENTURE:
				return "%gameMode.adventure";
			case Player::SPECTATOR:
				return "%gameMode.spectator";
		}

		return "UNKNOWN";
	}

	/**
	 * Parses a string and returns a gamemode integer, -1 if not found
	 *
	 * @param string $str
	 *
	 * @return int
	 */
	public static function getGamemodeFromString($str){
		switch(strtolower(trim($str))){
			case (string) Player::SURVIVAL:
			case "survival":
			case "s":
				return Player::SURVIVAL;

			case (string) Player::CREATIVE:
			case "creative":
			case "c":
				return Player::CREATIVE;

			case (string) Player::ADVENTURE:
			case "adventure":
			case "a":
				return Player::ADVENTURE;

			case (string) Player::SPECTATOR:
			case "spectator":
			case "view":
			case "v":
				return Player::SPECTATOR;
		}
		return -1;
	}

	/**
	 * @param string $str
	 *
	 * @return int
	 */
	public static function getDifficultyFromString($str){
		switch(strtolower(trim($str))){
			case "0":
			case "peaceful":
			case "p":
				return 0;

			case "1":
			case "easy":
			case "e":
				return 1;

			case "2":
			case "normal":
			case "n":
				return 2;

			case "3":
			case "hard":
			case "h":
				return 3;
		}
		return -1;
	}

	/**
	 * @return int
	 */
	public function getDifficulty(){
		return $this->getConfigInt("difficulty", 1);
	}

	/**
	 * @return bool
	 */
	public function hasWhitelist(){
		return $this->getConfigBoolean("white-list", false);
	}

	/**
	 * 出生点保护半径（方块）。
	 *
	 * 配置来源（按优先级）：
	 * 1. spawn-protection（主 server.properties）：-1 表示禁用保护；调用方以 "> -1" 判断开关。
	 * 2. player.spawn-protection-radius（advanced config）：过去是死配置（读入后零引用）。
	 *    BUG-027 将其并入此处作为覆盖值：只有当它显式设置且 >= 0 时才覆盖主配置的半径。
	 *    设为 -1 可恢复跟随 spawn-protection。
	 *
	 * @return int
	 */
	public function getSpawnRadius(){
		$radius = $this->getConfigInt("spawn-protection", 16);
		$advanced = $this->spawnProtectionRadius;
		if($advanced !== null and $advanced >= 0){
			$radius = $advanced;
		}

		return $radius;
	}

	/**
	 * @return bool
	 */
	public function getAllowFlight(){
		return $this->getConfigBoolean("allow-flight", false);
	}

	/**
	 * @return bool
	 */
	public function isHardcore(){
		return $this->getConfigBoolean("hardcore", false);
	}

	/**
	 * @return int
	 */
	public function getDefaultGamemode(){
		return $this->getConfigInt("gamemode", 0) & 0b11;
	}

	/**
	 * @return string
	 */
	public function getMotd(){
		return $this->getConfigString("motd", "Minecraft PE 0.14 Server");
	}

	/**
	 * @return \ClassLoader
	 */
	public function getLoader(){
		return $this->autoloader;
	}

	/**
	 * @return MainLogger
	 */
	public function getLogger(){
		return $this->logger;
	}

	/**
	 * @return EntityMetadataStore
	 */
	public function getEntityMetadata(){
		return $this->entityMetadata;
	}

	/**
	 * @return PlayerMetadataStore
	 */
	public function getPlayerMetadata(){
		return $this->playerMetadata;
	}

	/**
	 * @return LevelMetadataStore
	 */
	public function getLevelMetadata(){
		return $this->levelMetadata;
	}

	/**
	 * @return PluginManager
	 */
	public function getPluginManager(){
		return $this->pluginManager;
	}

	/**
	 * @return CraftingManager
	 */
	public function getCraftingManager(){
		return $this->craftingManager;
	}

	/**
	 * @return ServerScheduler
	 */
	public function getScheduler(){
		return $this->scheduler;
	}

	/**
	 * @return int
	 */
	public function getTick(){
		return $this->tickCounter;
	}

	/**
	 * Returns the last server TPS measure
	 *
	 * @return float
	 */
	public function getTicksPerSecond(){
		return round($this->maxTick, 2);
	}

	/**
	 * Returns the last server TPS average measure
	 *
	 * @return float
	 */
	public function getTicksPerSecondAverage(){
		return round(array_sum($this->tickAverage) / count($this->tickAverage), 2);
	}

	/**
	 * Returns the TPS usage/load in %
	 *
	 * @return float
	 */
	public function getTickUsage(){
		return round($this->maxUse * 100, 2);
	}

	/**
	 * Returns the TPS usage/load average in %
	 *
	 * @return float
	 */
	public function getTickUsageAverage(){
		return round((array_sum($this->useAverage) / count($this->useAverage)) * 100, 2);
	}


	/**
	 * @deprecated
	 *
	 * @param     $address
	 * @param int $timeout
	 */
	public function blockAddress($address, $timeout = 300){
		$this->network->blockAddress($address, $timeout);
	}

	/**
	 * @deprecated
	 *
	 * @param $address
	 * @param $port
	 * @param $payload
	 */
	public function sendPacket($address, $port, $payload){
		$this->network->sendPacket($address, $port, $payload);
	}

	/**
	 * @deprecated
	 *
	 * @return SourceInterface[]
	 */
	public function getInterfaces(){
		return $this->network->getInterfaces();
	}

	/**
	 * @deprecated
	 *
	 * @param SourceInterface $interface
	 */
	public function addInterface(SourceInterface $interface){
		$this->network->registerInterface($interface);
	}

	/**
	 * @deprecated
	 *
	 * @param SourceInterface $interface
	 */
	public function removeInterface(SourceInterface $interface){
		$interface->shutdown();
		$this->network->unregisterInterface($interface);
	}

	/**
	 * @return SimpleCommandMap
	 */
	public function getCommandMap(){
		return $this->commandMap;
	}

	/**
	 * @return \pocketmine\utils\BackupManager|null
	 */
	public function getBackupManager(){
		return $this->backupManager;
	}

	/**
	 * @return Player[]
	 */
	public function getOnlinePlayers(){
		return $this->playerList;
	}

	public function addRecipe(Recipe $recipe){
		$this->craftingManager->registerRecipe($recipe);
		$this->generateRecipeList();
	}

	/**
	 * @param string $name
	 *
	 * @return OfflinePlayer|Player
	 */
	public function getOfflinePlayer($name){
		$name = strtolower($name);
		$result = $this->getPlayerExact($name);

		if($result === null){
			$result = new OfflinePlayer($this, $name);
		}

		return $result;
	}

	/**
	 * @param string $name
	 *
	 * @return CompoundTag
	 */
	public function getOfflinePlayerData($name){
		$name = strtolower($name);
		if(!\pocketmine\utils\Utils::isValidPlayerName($name)){
			$this->logger->warning("[Security] 拒绝非法玩家名读取: " . preg_replace('/[^A-Za-z0-9_\-\.]/', '?', strval($name)));
			$name = "invalid_" . substr(sha1(strval($name)), 0, 10);
		}
		$playerDir = $this->getDataPath() . "players/";
		$dataFile = $playerDir . $name . ".dat";
		$legacyFile = $playerDir . $name . ".yml";
		if($this->scheduler !== null){
			$this->scheduler->waitForFileWrites($dataFile);
		}
		$hasData = file_exists($dataFile) || is_link($dataFile);
		if($hasData){
			try{
				$data = $this->readPlayerDataFile($dataFile);
				unset($this->unreadablePlayerData[$dataFile]);
				return $data;
			}catch(\Throwable $e){
				$this->unreadablePlayerData[$dataFile] = $e->getMessage();
				$this->logger->error("Could not load " . $dataFile . "; original retained, saves disabled for this player: " . $e->getMessage());
			}
		}else{
			unset($this->unreadablePlayerData[$dataFile]);
		}
		$spawn = $this->getDefaultLevel()->getSafeSpawn();
		$nbt = new CompoundTag("", [
			new LongTag("firstPlayed", floor(microtime(true) * 1000)),
			new LongTag("lastPlayed", floor(microtime(true) * 1000)),
			new ListTag("Pos", [
				new DoubleTag(0, $spawn->x),
				new DoubleTag(1, $spawn->y),
				new DoubleTag(2, $spawn->z)
			]),
			new StringTag("Level", $this->getDefaultLevel()->getName()),
			//new StringTag("SpawnLevel", $this->getDefaultLevel()->getName()),
			//new IntTag("SpawnX", (int) $spawn->x),
			//new IntTag("SpawnY", (int) $spawn->y),
			//new IntTag("SpawnZ", (int) $spawn->z),
			//new ByteTag("SpawnForced", 1), //TODO
			new ListTag("Inventory", []),
			new CompoundTag("Achievements", []),
			new IntTag("playerGameType", $this->getGamemode()),
			new ListTag("Motion", [
				new DoubleTag(0, 0.0),
				new DoubleTag(1, 0.0),
				new DoubleTag(2, 0.0)
			]),
			new ListTag("Rotation", [
				new FloatTag(0, 0.0),
				new FloatTag(1, 0.0)
			]),
			new FloatTag("FallDistance", 0.0),
			new ShortTag("Fire", 0),
			new ShortTag("Air", 300),
			new ByteTag("OnGround", 1),
			new ByteTag("Invulnerable", 0),
			new StringTag("NameTag", $name),
			new ShortTag("Hunger", 20),
			new ShortTag("Health", 20),
			new ShortTag("MaxHealth", 20),
			new LongTag("Experience", 0),
			new LongTag("ExpLevel", 0),
		]);
		$nbt->Pos->setTagType(NBT::TAG_Double);
		$nbt->Inventory->setTagType(NBT::TAG_Compound);
		$nbt->Motion->setTagType(NBT::TAG_Double);
		$nbt->Rotation->setTagType(NBT::TAG_Float);

		if($hasData){
			return $nbt;
		}
		if(file_exists($legacyFile) or is_link($legacyFile)){
			try{
				$this->importLegacyPlayerData($legacyFile, $nbt);
			}catch(\Throwable $e){
				$this->unreadablePlayerData[$dataFile] = $e->getMessage();
				$this->logger->error("Could not import $legacyFile; original retained, saves disabled for this player: " . $e->getMessage());
				return $nbt;
			}
			$this->logger->notice($this->getLanguage()->translateString("pocketmine.data.playerOld", [$name]));
			try{
				$nbt = $this->publishLegacyPlayerMigration($legacyFile, $dataFile, $name, $nbt);
			}catch(\Throwable $e){
				$this->unreadablePlayerData[$dataFile] = $e->getMessage();
				$this->logger->warning("Player data migration failed; retained $legacyFile: " . $e->getMessage());
				return $nbt;
			}
		}else{
			$this->logger->notice($this->getLanguage()->translateString("pocketmine.data.playerNotFound", [$name]));
			$this->saveOfflinePlayerData($name, $nbt);
		}
		return $nbt;
	}

	private function readPlayerDataFile(string $path) : CompoundTag{
		$nbt = new NBT(NBT::BIG_ENDIAN);
		$nbt->readCompressedFile($path, NBT::MAX_PLAYER_NBT_BYTES);
		$data = $nbt->getData();
		if(!($data instanceof CompoundTag)){
			throw new \UnexpectedValueException("Expected a compound root tag");
		}
		return $data;
	}

	private function importLegacyPlayerData(string $path, CompoundTag $nbt) : void{
		if(!is_file($path)){
			throw new \UnexpectedValueException("Expected a YAML file");
		}
		$data = new Config($path, Config::YAML);
		$position = $data->get("position");
		$spawn = $data->get("spawn", null);
		if($data->getLoadError() !== null){
			throw new \UnexpectedValueException($data->getLoadError());
		}
		foreach(["position" => &$position, "spawn" => &$spawn] as $field => &$location){
			if($field === "spawn" and $location === null){
				$location = $position;
			}
			if(is_array($location) and !array_key_exists("y", $location) and array_key_exists(1, $location)){
				$location["y"] = $location[1];
			}
			if(!is_array($location) or !is_string($location["level"] ?? null) or
				!is_numeric($location["x"] ?? null) or !is_numeric($location["y"] ?? null) or !is_numeric($location["z"] ?? null)){
				throw new \UnexpectedValueException("Invalid legacy player position or spawn");
			}
		}
		unset($location);
		$nbt["playerGameType"] = (int) $data->get("gamemode", $nbt["playerGameType"]);
		$nbt["Level"] = $position["level"];
		$nbt->Pos[0] = new DoubleTag("", (float) $position["x"]);
		$nbt->Pos[1] = new DoubleTag("", (float) $position["y"]);
		$nbt->Pos[2] = new DoubleTag("", (float) $position["z"]);
		if($data->get("spawn", null) !== null){
			$nbt->SpawnLevel = new StringTag("SpawnLevel", $spawn["level"]);
			$nbt->SpawnX = new IntTag("SpawnX", (int) $spawn["x"]);
			$nbt->SpawnY = new IntTag("SpawnY", (int) $spawn["y"]);
			$nbt->SpawnZ = new IntTag("SpawnZ", (int) $spawn["z"]);
		}
		foreach(["inventory", "hotbar", "armor", "achievements"] as $key){
			if(!is_array($data->get($key, []))){
				throw new \UnexpectedValueException("Invalid legacy player $key");
			}
		}
		foreach($data->get("inventory", []) as $slot => $item){
			if(is_array($item) and count($item) === 3 and is_numeric($slot)){
				$nbt->Inventory[$slot + 9] = new CompoundTag("", [
					new ShortTag("id", $item[0]),
					new ShortTag("Damage", $item[1]),
					new ByteTag("Count", $item[2]),
					new ByteTag("Slot", $slot + 9),
					new ByteTag("TrueSlot", $slot + 9)
				]);
			}
		}
		foreach($data->get("hotbar", []) as $slot => $itemSlot){
			if(is_numeric($slot) and is_numeric($itemSlot) and isset($nbt->Inventory[$itemSlot + 9])){
				$item = $nbt->Inventory[$itemSlot + 9];
				$nbt->Inventory[$slot] = new CompoundTag("", [
					new ShortTag("id", $item["id"]),
					new ShortTag("Damage", $item["Damage"]),
					new ByteTag("Count", $item["Count"]),
					new ByteTag("Slot", $slot),
					new ByteTag("TrueSlot", $item["TrueSlot"])
				]);
			}
		}
		foreach($data->get("armor", []) as $slot => $item){
			if(is_array($item) and count($item) === 2 and is_numeric($slot)){
				$nbt->Inventory[$slot + 100] = new CompoundTag("", [
					new ShortTag("id", $item[0]),
					new ShortTag("Damage", $item[1]),
					new ByteTag("Count", 1),
					new ByteTag("Slot", $slot + 100)
				]);
			}
		}
		foreach($data->get("achievements", []) as $achievement => $status){
			$nbt->Achievements[$achievement] = new ByteTag($achievement, $status == true ? 1 : 0);
		}
	}

	private function publishLegacyPlayerMigration(string $legacyFile, string $dataFile, string $name, CompoundTag $nbt) : CompoundTag{
		if(file_exists($dataFile) or is_link($dataFile)){
			throw new \RuntimeException("Refusing to overwrite an existing player data target " . $dataFile);
		}
		$buffer = new NBT(NBT::BIG_ENDIAN);
		$buffer->setData($nbt);
		$this->writePersistentFile($dataFile, $buffer->writeCompressed(ZLIB_ENCODING_GZIP, 7, NBT::MAX_PLAYER_NBT_BYTES));
		$verified = $this->readPlayerDataFile($dataFile);
		$archive = $legacyFile . ".old";
		for($suffix = 1; file_exists($archive) or is_link($archive); ++$suffix){
			$archive = $legacyFile . ".old." . $suffix;
		}
		if(@rename($legacyFile, $archive)){
			$this->logger->notice("Archived legacy player data as $archive");
		}else{
			$this->logger->warning("Imported $dataFile but could not archive $legacyFile; source retained");
		}
		return $verified;
	}

	/** Resolve only the built-in missing default-world legacy fallback; all explicit requests stay explicit. */
	public static function resolveLevelProviderName(string $requested, bool $providerAvailable, bool $allowMissingDefaultFallback, bool $worldPathExists) : ?string{
		$name = strtolower(trim($requested));
		if($name === "leveldb" and !$providerAvailable){
			return ($allowMissingDefaultFallback and !$worldPathExists) ? "mcregion" : null;
		}
		return $providerAvailable ? $name : null;
	}

	/**
	 * @param string   $name
	 * @param CompoundTag $nbtTag
	 * @param bool     $async
	 * @return bool Whether the save succeeded or was accepted for asynchronous writing
	 */
	public function saveOfflinePlayerData($name, CompoundTag $nbtTag, $async = false){
		if(!\pocketmine\utils\Utils::isValidPlayerName(strtolower(strval($name)))){
			$this->logger->warning("[Security] 拒绝非法玩家名保存: " . preg_replace('/[^A-Za-z0-9_\-\.]/', '?', strval($name)));
			return false;
		}
		$nbt = new NBT(NBT::BIG_ENDIAN);
		$dataFile = $this->getDataPath() . "players/" . strtolower($name) . ".dat";
		try{
			if(isset($this->unreadablePlayerData[$dataFile])){
				throw new \RuntimeException("Original player data is unreadable; refusing to overwrite " . $dataFile);
			}
			$nbt->setData($nbtTag);
			$this->writePersistentFile($dataFile, $nbt->writeCompressed(ZLIB_ENCODING_GZIP, 7, NBT::MAX_PLAYER_NBT_BYTES), $async);
			return true;
		}catch(\Throwable $e){
			if($this->scheduler !== null){
				$this->scheduler->waitForFileWrites($dataFile);
				$this->scheduler->recordFileWriteResult($dataFile, $e->getMessage());
			}
			$this->logger->critical($this->getLanguage()->translateString("pocketmine.data.saveError", [$name, $e->getMessage()]));
			if(\pocketmine\DEBUG > 1 and $this->logger instanceof MainLogger){
				$this->logger->logException($e);
			}
			return false;
		}
	}

	/**
	 * @param string $name
	 *
	 * @return Player
	 */
	public function getPlayer(string $name){
		$found = null;
		$name = strtolower($name);
		$delta = PHP_INT_MAX;
		foreach($this->getOnlinePlayers() as $player){
			if(stripos($player->getName(), $name) === 0){
				$curDelta = strlen($player->getName()) - strlen($name);
				if($curDelta < $delta){
					$found = $player;
					$delta = $curDelta;
				}
				if($curDelta === 0){
					break;
				}
			}
		}

		return $found;
	}

	/**
	 * @param string $name
	 *
	 * @return Player
	 */
	public function getPlayerExact(string $name){
		$name = strtolower($name);
		foreach($this->getOnlinePlayers() as $player){
			if(strtolower($player->getName()) === $name){
				return $player;
			}
		}

		return null;
	}

	/**
	 * @param string $partialName
	 *
	 * @return Player[]
	 */
	public function matchPlayer($partialName){
		$partialName = strtolower($partialName);
		$matchedPlayers = [];
		foreach($this->getOnlinePlayers() as $player){
			if(strtolower($player->getName()) === $partialName){
				$matchedPlayers = [$player];
				break;
			}elseif(stripos($player->getName(), $partialName) !== false){
				$matchedPlayers[] = $player;
			}
		}

		return $matchedPlayers;
	}

	/**
	 * @param Player $player
	 */
	public function removePlayer(Player $player){
		if(isset($this->identifiers[$hash = spl_object_hash($player)])){
			$identifier = $this->identifiers[$hash];
			unset($this->players[$identifier]);
			unset($this->identifiers[$hash]);
			return;
		}

		foreach($this->players as $identifier => $p){
			if($player === $p){
				unset($this->players[$identifier]);
				unset($this->identifiers[spl_object_hash($player)]);
				break;
			}
		}
	}

	/**
	 * @return Level[]
	 */
	public function getLevels(){
		return $this->levels;
	}

	/**
	 * @return Level
	 */
	public function getDefaultLevel(){
		return $this->levelDefault;
	}

	/**
	 * Sets the default level to a different level
	 * This won't change the level-name property,
	 * it only affects the server on runtime
	 *
	 * @param Level $level
	 */
	public function setDefaultLevel($level){
		if($level === null or ($this->isLevelLoaded($level->getFolderName()) and $level !== $this->levelDefault)){
			$this->levelDefault = $level;
		}
	}

	/**
	 * @param string $name
	 *
	 * @return bool
	 */
	public function isLevelLoaded($name){
		return $this->getLevelByName($name) instanceof Level;
	}

	/**
	 * @param int $levelId
	 *
	 * @return Level
	 */
	public function getLevel($levelId){
		if(isset($this->levels[$levelId])){
			return $this->levels[$levelId];
		}

		return null;
	}

	/**
	 * @param $name
	 *
	 * @return Level
	 */
	public function getLevelByName($name){
		foreach($this->getLevels() as $level){
			if($level->getFolderName() === $name){
				return $level;
			}
		}

		return null;
	}

	/**
	 * @param Level $level
	 * @param bool  $forceUnload
	 *
	 * @return bool
	 */
	public function unloadLevel(Level $level, $forceUnload = false){
		if($level === $this->getDefaultLevel() and !$forceUnload){
			throw new \InvalidStateException("The default level cannot be unloaded while running, please switch levels.");
		}
		if($level->unload($forceUnload) === true){
			unset($this->levels[$level->getId()]);

			return true;
		}

		return false;
	}

	/**
	 * Loads a level from the data directory
	 *
	 * @param string $name
	 *
	 * @return bool
	 *
	 * @throws LevelException
	 */
	public function loadLevel($name){
		if(trim($name) === "" or !\pocketmine\utils\Utils::isValidLevelName($name)){
			throw new LevelException("Invalid level name");
		}
		if($this->isLevelLoaded($name)){
			return true;
		}elseif(!$this->isLevelGenerated($name)){
			$this->logger->notice($this->getLanguage()->translateString("pocketmine.level.notFound", [$name]));

			return false;
		}

		$path = $this->getDataPath() . "worlds/" . $name . "/";

		$provider = LevelProviderManager::getProvider($path);

		if($provider === null){
			$reason = "Unknown provider";
			if(LevelDB::isValid($path)){
				$reason = LevelDB::hasBedrockLevelDB() ? "LevelDB provider is not registered" : "Optional Bedrock LevelDB extension with zlib support is unavailable";
			}
			$this->logger->error($this->getLanguage()->translateString("pocketmine.level.loadError", [$name, $reason]));

			return false;
		}
		//$entities = new Config($path."entities.yml", Config::YAML);
		//if(file_exists($path . "tileEntities.yml")){
		//	@rename($path . "tileEntities.yml", $path . "tiles.yml");
		//}

		try{
			$level = new Level($this, $name, $path, $provider);
		}catch(\Throwable $e){

			$this->logger->error($this->getLanguage()->translateString("pocketmine.level.loadError", [$name, $e->getMessage()]));
			if($this->logger instanceof MainLogger){
				$this->logger->logException($e);
			}
			return false;
		}

		$this->levels[$level->getId()] = $level;

		$level->initLevel();

		$this->getPluginManager()->callEvent(new LevelLoadEvent($level));

		$level->setTickRate($this->baseTickRate);

		return true;
	}

	/**
	 * Generates a new level if it does not exists
	 *
	 * @param string $name
	 * @param int    $seed
	 * @param string $generator Class name that extends pocketmine\level\generator\Noise
	 * @param array  $options
	 *
	 * @return bool
	 */
	public function generateLevel($name, $seed = null, $generator = null, $options = [], bool $allowLegacyDefaultFallback = false){
		if(trim($name) === "" or !\pocketmine\utils\Utils::isValidLevelName($name)){
			return false;
		}
		$path = $this->getDataPath() . "worlds/" . $name . "/";
		if($this->isLevelGenerated($name) or file_exists($path) or is_link($path)){
			$this->logger->warning("Refusing to generate world $name into an existing or unreadable path");
			return false;
		}

		$seed = $seed === null ? Binary::readInt(@Utils::getRandomBytes(4, false)) : (int) $seed;

		if(!isset($options["preset"])){
			$options["preset"] = $this->getConfigString("generator-settings", "");
		}

		if(!($generator !== null and class_exists($generator, true) and is_subclass_of($generator, Generator::class))){
			$generator = Generator::getGenerator($this->getLevelType());
		}

		$requestedProvider = $this->getProperty("level-settings.default-format", "mcregion");
		$providerName = self::resolveLevelProviderName((string) $requestedProvider,
			LevelProviderManager::getProviderByName((string) $requestedProvider) !== null,
			$allowLegacyDefaultFallback and $name === $this->getConfigString("level-name", "world"), file_exists($path) or is_link($path));
		if($providerName === null or ($provider = LevelProviderManager::getProviderByName($providerName)) === null){
			$this->logger->error("Cannot generate $name with requested format " . (string) $requestedProvider . "; provider unavailable or world path already exists");
			return false;
		}
		if(strtolower(trim((string) $requestedProvider)) === "leveldb" and $providerName === "mcregion"){
			$this->logger->warning("Legacy LevelDB default selected for missing startup world $name; creating a new McRegion world. Existing worlds and explicit generateLevel() calls are not converted.");
		}

		try{
			/** @var \pocketmine\level\format\LevelProvider $provider */
				$provider::generate($path, $name, $seed, $generator, $options);

			$level = new Level($this, $name, $path, $provider);
			$this->levels[$level->getId()] = $level;

			$level->initLevel();

			$level->setTickRate($this->baseTickRate);
		}catch(\Throwable $e){
			$this->logger->error($this->getLanguage()->translateString("pocketmine.level.generateError", [$name, $e->getMessage()]));
			if($this->logger instanceof MainLogger){
				$this->logger->logException($e);
			}
			return false;
		}

		$this->getPluginManager()->callEvent(new LevelInitEvent($level));

		$this->getPluginManager()->callEvent(new LevelLoadEvent($level));

		$this->getLogger()->notice($this->getLanguage()->translateString("pocketmine.level.backgroundGeneration", [$name]));

		$centerX = (int) $level->getSpawnLocation()->getX() >> 4;
		$centerZ = (int) $level->getSpawnLocation()->getZ() >> 4;

		$order = [];

		for($X = -3; $X <= 3; ++$X){
			for($Z = -3; $Z <= 3; ++$Z){
				$distance = $X ** 2 + $Z ** 2;
				$chunkX = $X + $centerX;
				$chunkZ = $Z + $centerZ;
				$index = Level::chunkHash($chunkX, $chunkZ);
				$order[$index] = $distance;
			}
		}

		asort($order);

		foreach($order as $index => $distance){
			Level::getXZ($index, $chunkX, $chunkZ);
			$level->populateChunk($chunkX, $chunkZ, true);
		}

		return true;
	}

	/**
	 * @param string $name
	 *
	 * @return bool
	 */
	public function isLevelGenerated($name){
		if(trim($name) === "" or !\pocketmine\utils\Utils::isValidLevelName($name)){
			return false;
		}
		$path = $this->getDataPath() . "worlds/" . $name . "/";
		if(!($this->getLevelByName($name) instanceof Level)){

			if(LevelProviderManager::getProvider($path) === null and !LevelDB::isValid($path)){
				return false;
			}
			/*if(file_exists($path)){
				$level = new LevelImport($path);
				if($level->import() === false){ //Try importing a world
					return false;
				}
			}else{
				return false;
			}*/
		}

		return true;
	}

	/**
	 * @param string $variable
	 * @param string $defaultValue
	 *
	 * @return string
	 */
	public function getConfigString($variable, $defaultValue = ""){
		$v = getopt("", ["$variable::"]);
		if(isset($v[$variable])){
			return (string) $v[$variable];
		}

		return $this->properties->exists($variable) ? $this->properties->get($variable) : $defaultValue;
	}

	/**
	 * @param string $variable
	 * @param mixed  $defaultValue
	 *
	 * @return mixed
	 */
	public function getProperty($variable, $defaultValue = null){
		if(!array_key_exists($variable, $this->propertyCache)){
			$v = getopt("", ["$variable::"]);
			if(isset($v[$variable])){
				$this->propertyCache[$variable] = $v[$variable];
			}else{
				$this->propertyCache[$variable] = $this->config->getNested($variable);
			}
		}

		return $this->propertyCache[$variable] === null ? $defaultValue : $this->propertyCache[$variable];
	}

	/**
	 * @param string $variable
	 * @param string $value
	 */
	public function setConfigString($variable, $value){
		$this->properties->set($variable, $value);
	}

	/**
	 * @param string $variable
	 * @param int    $defaultValue
	 *
	 * @return int
	 */
	public function getConfigInt($variable, $defaultValue = 0){
		$v = getopt("", ["$variable::"]);
		if(isset($v[$variable])){
			return (int) $v[$variable];
		}

		return $this->properties->exists($variable) ? (int) $this->properties->get($variable) : (int) $defaultValue;
	}

	/**
	 * @param string $variable
	 * @param int    $value
	 */
	public function setConfigInt($variable, $value){
		$this->properties->set($variable, (int) $value);
	}

	/**
	 * @param string  $variable
	 * @param boolean $defaultValue
	 *
	 * @return boolean
	 */
	public function getConfigBoolean($variable, $defaultValue = false){
		$v = getopt("", ["$variable::"]);
		if(isset($v[$variable])){
			$value = $v[$variable];
		}else{
			$value = $this->properties->exists($variable) ? $this->properties->get($variable) : $defaultValue;
		}

		if(is_bool($value)){
			return $value;
		}
		switch(strtolower($value)){
			case "on":
			case "true":
			case "1":
			case "yes":
				return true;
		}

		return false;
	}

	/**
	 * @param string $variable
	 * @param bool   $value
	 */
	public function setConfigBool($variable, $value){
		$this->properties->set($variable, $value == true ? "1" : "0");
	}

	/**
	 * @param string $name
	 *
	 * @return PluginIdentifiableCommand
	 */
	public function getPluginCommand($name){
		if(($command = $this->commandMap->getCommand($name)) instanceof PluginIdentifiableCommand){
			return $command;
		}else{
			return null;
		}
	}

	/**
	 * @return BanList
	 */
	public function getNameBans(){
		return $this->banByName;
	}

	/**
	 * @return BanList
	 */
	public function getIPBans(){
		return $this->banByIP;
	}

	public function getCIDBans(){
		return $this->banByCID;
	}

	/**
	 * @param string $name
	 */
	public function addOp($name){
		$this->operators->set(strtolower($name), true);

		if(($player = $this->getPlayerExact($name)) !== null){
			$player->recalculatePermissions();
		}
		$this->operators->save(true);
	}

	/**
	 * @param string $name
	 */
	public function removeOp($name){
		$this->operators->remove(strtolower($name));

		if(($player = $this->getPlayerExact($name)) !== null){
			$player->recalculatePermissions();
		}
		$this->operators->save();
	}

	/**
	 * @param string $name
	 */
	public function addWhitelist($name){
		$this->whitelist->set(strtolower($name), true);
		$this->whitelist->save(true);
	}

	/**
	 * @param string $name
	 */
	public function removeWhitelist($name){
		$this->whitelist->remove(strtolower($name));
		$this->whitelist->save();
	}

	/**
	 * @param string $name
	 *
	 * @return bool
	 */
	public function isWhitelisted($name){
		return !$this->hasWhitelist() or $this->whitelist->exists($name, true);
	}

	/**
	 * @param string $name
	 *
	 * @return bool
	 */
	public function isOp($name){
		return $this->operators->exists($name, true);
	}

	/**
	 * @return Config
	 */
	public function getWhitelisted(){
		return $this->whitelist;
	}

	/**
	 * @return Config
	 */
	public function getOps(){
		return $this->operators;
	}


	public function reloadWhitelist(){
		$this->whitelist->reload();
	}

	/**
	 * @return string[]
	 */
	public function getCommandAliases(){
		$section = $this->getProperty("aliases");
		$result = [];
		if(is_array($section)){
			foreach($section as $key => $value){
				$commands = [];
				if(is_array($value)){
					$commands = $value;
				}else{
					$commands[] = $value;
				}

				$result[$key] = $commands;
			}
		}

		return $result;
	}

	public function getCrashPath(){
		return $this->dataPath . "crashdumps/";
	}

	/**
	 * @return Server
	 */
	public static function getInstance() : Server{
		return self::$instance;
	}

	public static function getInstanceOrNull() : ?Server{
		return self::$instance;
	}

	public static function microSleep(int $microseconds){
		Server::$sleeper->synchronized(function(int $ms){
			Server::$sleeper->wait($ms);
		}, $microseconds);
	}

	public function getExpectedExperience($level){
		if(isset($this->expCache[$level])) return $this->expCache[$level];
		$levelSquared = $level ** 2;
		if($level < 16) $this->expCache[$level] = $levelSquared + 6 * $level;
		elseif($level < 31) $this->expCache[$level] = 2.5 * $levelSquared - 40.5 * $level + 360;
		else $this->expCache[$level] = 4.5 * $levelSquared - 162.5 * $level + 2220;
		return $this->expCache[$level];
	}

	public function about(){
		$this->logger->info($this->aboutstring);
	}

	public function loadAdvancedConfig(){
		$this->playerMsgType = $this->getAdvancedProperty("server.player-msg-type", self::PLAYER_MSG_TYPE_MESSAGE);
		$this->playerLoginMsg = $this->getAdvancedProperty("server.login-msg", "§3@player joined the game");
		$this->playerLogoutMsg = $this->getAdvancedProperty("server.logout-msg", "§3@player left the game");
		$this->weatherEnabled = $this->getAdvancedProperty("level.weather", true);
		$this->foodEnabled = $this->getAdvancedProperty("player.hunger", true);
		$this->expEnabled = $this->getAdvancedProperty("player.experience", true);
		$this->keepInventory = $this->getAdvancedProperty("player.keep-inventory", false);
		$this->keepExperience = $this->getAdvancedProperty("player.keep-experience", false);
		$this->netherEnabled = $this->getAdvancedProperty("nether.allow-nether", true);
		$this->netherName = $this->getAdvancedProperty("nether.level-name", "nether");
		$this->enderEnabled = $this->getAdvancedProperty("ender.allow-ender", true);
		$this->enderName = $this->getAdvancedProperty("ender.level-name", "ender");
		$this->skyworldEnabled = $this->getAdvancedProperty("skyworld.allow-skyworld", false);
		$this->skyworldName = $this->getAdvancedProperty("skyworld.level-name", "skyworld");
		$this->skyworldx = $this->getAdvancedProperty("skyworld.spawn-x", 0);
		$this->skyworldy = $this->getAdvancedProperty("skyworld.spawn-y", 64);
		$this->skyworldz = $this->getAdvancedProperty("skyworld.spawn-z", 0);
		$this->worldBehaviorConfig = [
			"no-natural-mob-spawn" => $this->normalizeWorldNameList($this->getAdvancedProperty("world.no-natural-mob-spawn", [])),
			"no-mob-death-drops-and-experience" => $this->normalizeWorldNameList($this->getAdvancedProperty("world.no-mob-death-drops-and-experience", [])),
			"no-creeper-block-damage" => $this->normalizeWorldNameList($this->getAdvancedProperty("world.no-creeper-block-damage", [])),
			"no-tnt-block-damage" => $this->normalizeWorldNameList($this->getAdvancedProperty("world.no-tnt-block-damage", [])),
			"no-hunger-health-regeneration" => $this->normalizeWorldNameList($this->getAdvancedProperty("world.no-hunger-health-regeneration", [])),
			"no-crop-growth" => $this->normalizeWorldNameList($this->getAdvancedProperty("world.no-crop-growth", [])),
			"no-non-living-entity-drops" => $this->normalizeWorldNameList($this->getAdvancedProperty("world.no-non-living-entity-drops", [])),
			"keep-inventory" => $this->normalizeWorldNameList($this->getAdvancedProperty("world.keep-inventory", [])),
			"do-daylight-cycle" => $this->normalizeWorldNameList($this->getAdvancedProperty("world.do-daylight-cycle", [])),
		];
		$this->weatherRandomDurationMin = $this->getAdvancedProperty("level.weather-random-duration-min", 6000);
		$this->weatherRandomDurationMax = $this->getAdvancedProperty("level.weather-random-duration-max", 12000);
		$this->hungerHealth = $this->getAdvancedProperty("player.hunger-health", 10);
		$this->lightningTime = $this->getAdvancedProperty("level.lightning-time", 200);
		$this->lightningFire = $this->getAdvancedProperty("level.lightning-fire", false);
		$this->expWriteAhead = $this->getAdvancedProperty("server.experience-cache", 200);
		$this->maxEntitiesPerChunk = $this->getAdvancedProperty("player.max-entities-per-chunk", 64);
		$this->attackCooldown = (float) $this->getAdvancedProperty("player.attack-cooldown", 0.15);
		$this->transactionTimeout = (int) $this->getAdvancedProperty("player.transaction-timeout", 2);
		$this->spawnInvulnerabilityTicks = (int) $this->getAdvancedProperty("player.spawn-invulnerability-ticks", 60);
		$this->portalCooldownTicks = (int) $this->getAdvancedProperty("player.portal-cooldown-ticks", 80);
		$this->starvationInterval = (int) $this->getAdvancedProperty("player.starvation-interval", 20);
		$this->foodUsageSprint = (int) $this->getAdvancedProperty("player.food-usage-sprint", 500);
		$this->foodUsageWalk = (int) $this->getAdvancedProperty("player.food-usage-walk", 250);
		$this->regenerationInterval = (int) $this->getAdvancedProperty("player.regeneration-interval", 80);
		$this->regenerationFoodThreshold = (int) $this->getAdvancedProperty("player.regeneration-food-threshold", 18);
		$this->interactDistance = (int) $this->getAdvancedProperty("player.interact-distance", 13);
		//BUG-027：此 advanced 配置曾为死配置；现参与 getSpawnRadius()（见其注释），>=0 时覆盖 spawn-protection 半径。
		$advancedSpawnRadius = $this->getAdvancedProperty("player.spawn-protection-radius", null);
		$this->spawnProtectionRadius = $advancedSpawnRadius !== null ? (int) $advancedSpawnRadius : null;
		//WEAK-003: configurable tick overload threshold, clamped to a minimum of 1
		$this->tickOverloadThreshold = max(1, (int) $this->getAdvancedProperty("server.tick-overload-threshold", 15));
		$this->antiFastEat = (bool) $this->getAdvancedProperty("server.anti-fast-eat", true);
		$this->aiEnabled = $this->getAdvancedProperty("ai.enable", true);
		$this->consoleTitle = $this->getAdvancedProperty("server.console-title", true);
		$this->aiConfig = [
			"cow" => $this->getAdvancedProperty("ai.cow", true),
			"chicken" => $this->getAdvancedProperty("ai.chicken", true),
			"zombie" => $this->getAdvancedProperty("ai.zombie", 1),
			"skeleton" => $this->getAdvancedProperty("ai.skeleton", true),
			"pig" => $this->getAdvancedProperty("ai.pig", true),
			"sheep" => $this->getAdvancedProperty("ai.sheep", true),
			"creeper" => $this->getAdvancedProperty("ai.creeper", true),
			"irongolem" => $this->getAdvancedProperty("ai.iron-golem", true),
			"snowgolem" => $this->getAdvancedProperty("ai.snow-golem", true),
			"pigzombie" => $this->getAdvancedProperty("ai.pigzombie", true),
			"creeperexplode" => $this->getAdvancedProperty("ai.creeper-explode-destroy-block", true),
			"mobgenerate" => $this->getAdvancedProperty("ai.mobgenerate", false),
			"pathfinding-range" => $this->getAdvancedProperty("ai.pathfinding-range", 32),
			"pathfinding-vertical-range" => $this->getAdvancedProperty("ai.pathfinding-vertical-range", 8),
			"pathfinding-max-iterations" => $this->getAdvancedProperty("ai.pathfinding-max-iterations", 800),
			"pathfinding-water-cost" => $this->getAdvancedProperty("ai.pathfinding-water-cost", 2.0),
		];
		$this->inventoryNum = min(91, $this->getAdvancedProperty("player.inventory-num", 36));
		$this->hungerTimer = $this->getAdvancedProperty("player.hunger-timer", 80);
		$this->allowSnowGolem = $this->getAdvancedProperty("server.allow-snow-golem", true);
		$this->allowIronGolem = $this->getAdvancedProperty("server.allow-iron-golem", true);
		$this->autoClearInv = $this->getAdvancedProperty("player.auto-clear-inventory", true);
		$this->redstoneEnabled = $this->getAdvancedProperty("redstone.enable", false);
		$this->allowFrequencyPulse = $this->getAdvancedProperty("redstone.allow-frequency-pulse", false);
		$this->pulseFrequency = $this->getAdvancedProperty("redstone.pulse-frequency", 20);
		$this->anviletEnabled = $this->getAdvancedProperty("server.allow-anvilandenchanttable", true);
		$this->getLogger()->setWrite(!$this->getAdvancedProperty("server.disable-log", false));
		$this->asyncChunkRequest = $this->getAdvancedProperty("server.async-chunk-request", true);
		$this->recipesFromJson = $this->getAdvancedProperty("server.recipes-from-json", false);
		$this->creativeItemsFromJson = $this->getAdvancedProperty("server.creative-items-from-json", false);
		$this->minecartMovingType = $this->getAdvancedProperty("server.minecart-moving-type", 0);
		$this->checkMovement = $this->getAdvancedProperty("server.check-movement", true);
		$this->limitedCreative = $this->getAdvancedProperty("server.limited-creative", true);
		$this->chunkRadius = $this->getAdvancedProperty("player.chunk-radius", -1);
		$this->destroyBlockParticle = $this->getAdvancedProperty("server.destroy-block-particle", true);
		$this->allowSplashPotion = $this->getAdvancedProperty("server.allow-splash-potion", true);
		$this->fireSpread = $this->getAdvancedProperty("level.fire-spread", true);
		$this->advancedCommandSelector = $this->getAdvancedProperty("server.advanced-command-selector", true);
	}

	public function generateExpCache($level){
		for($i = 0; $i <= $level; $i++){
			$this->getExpectedExperience($i);
		}
	}

	public function getBuild(){
		return $this->version->getBuild();
	}

	public function getGameVersion(){
		return $this->version->getRelease();
	}

	/**
	 * @param \ClassLoader    $autoloader
	 * @param \ThreadedLogger $logger
	 * @param string          $filePath
	 * @param string          $dataPath
	 * @param string          $pluginPath
	 * @param string          $defaultLang
	 */
	public function __construct(\ClassLoader $autoloader, \ThreadedLogger $logger, $filePath, $dataPath, $pluginPath, $defaultLang = "unknown"){
		self::$instance = $this;
		self::$sleeper = new \Threaded;
		$this->autoloader = $autoloader;
		$this->logger = $logger;
        $this->filePath = $filePath;
        $this->baseLang = new BaseLang(BaseLang::FALLBACK_LANGUAGE);
		// $this->baseLang = new BaseLang(BaseLang::FALLBACK_LANGUAGE);
		try{
			if(!file_exists($dataPath . "worlds/")){
				mkdir($dataPath . "worlds/", 0777);
			}

			if(!file_exists($dataPath . "players/")){
				mkdir($dataPath . "players/", 0777);
			}

			if(!file_exists($pluginPath)){
				mkdir($pluginPath, 0777);
			}

			if(!file_exists($dataPath . "crashdumps/")){
				mkdir($dataPath . "crashdumps/", 0777);
			}

			$this->dataPath = realpath($dataPath) . DIRECTORY_SEPARATOR;
			$this->pluginPath = realpath($pluginPath) . DIRECTORY_SEPARATOR;

			$this->console = new CommandReader($logger);

			$version = new VersionString($this->getPocketMineVersion());
			$this->version = $version;


			$this->aboutstring = "服务端信息：\n
    §3 _____                _  __   __
    §3/__  /  ___   ____   (_)/ /_ / /_
    §3  / /  / _ \ / __ \ / // __// __ \
    §3 / /__/  __// / / // // /_ / / / /
    §3/____/\___//_/ /_//_/ \__//_/ /_/

    §b“Zenith” Minecraft PE 0.14.x 服务端 §a开发代号：" . CODENAME . "
    §b 在 “INCore” 基础上重构
    §e版本: §b" . VERSION . "        §ePHP版本: §b". phpversion() . "
    §a本核心在 §dSCAXE §a的代码基础上构建
    发做出重要贡献：§6Xiaoao5297, U core, Incore
    §eGitHub: §bhttps://github.com/Xiaoao5297/Zenith
";

			$this->MapData = new MapData($this, $dataPath);

			$this->about();

			$this->migrateLegacyConfigs();
			$this->getLogger()->info("[配置] 正在加载 server.yml / world.yml / gameplay.yml / debug.yml ...");

			@mkdir($this->getConfigPath(), 0777, true);
			$configPaths = [];
			$configEntries = [];
			foreach(self::CORE_CONFIG_KEYS as $name => $keys){
				// 迁移前记录文件是否已存在：本次才创建的 "fresh" 文件允许被旧配置覆盖。
				$existed = is_file($this->getConfigFile($name));
				$configPaths[$name] = $this->ensureCoreConfig($name);
				$config = new Config($configPaths[$name], Config::YAML, []);
				$configEntries[$name] = [
					"config" => $config,
					"keys" => $keys,
					"fresh" => !$existed,
				];
				// YAML 写错时 yaml_parse 会静默回退到默认值，如果不提示，用户会以为
				// "配置文件没生效" 却找不到原因。这里给出文件、行号和常见成因。
				if(($loadError = $config->getLoadError()) !== null){
					$this->getLogger()->warning("[配置] " . $loadError . "，该文件已按默认值加载；修正后需重启服务器。");
				}
			}

			$groupEntries = [];
			foreach($configEntries as $entry){
				$groupEntries[] = ["config" => $entry["config"], "keys" => $entry["keys"]];
			}
			$this->config = new ConfigGroup($groupEntries);
			$this->migrateSplitConfigs($configEntries);

			$nowLang = $this->getProperty("settings.language", "eng");
			if($defaultLang != "unknown" and $nowLang != $defaultLang){
				$serverYml = $configPaths["server.yml"];
				$content = @file_get_contents($serverYml);
				if(is_string($content)){
					$replaced = str_replace('language: "' . $nowLang . '"', 'language: "' . $defaultLang . '"', $content);
					if($replaced !== $content){
						$this->writePersistentFile($serverYml, $replaced);
						$configEntries["server.yml"]["config"]->reload();
						unset($this->propertyCache["settings.language"]);
					}
				}
			}

			// 玩法配置与主配置使用同一组文件：getProperty / getAdvancedProperty / world.* 写回都走 ConfigGroup。
			$this->advancedConfig = $this->config;

			$this->loadAdvancedConfig();

			if($this->expWriteAhead > 0) $this->generateExpCache($this->expWriteAhead);

			// $this->logger->info("正在加载服务器配置...");
			$this->getLogger()->info($this->getLanguage()->translateString("pocketmine.loading.server.properties"));
			$this->properties = new Config($this->getConfigFile("server.properties"), Config::PROPERTIES, [
				"motd" => "Minecraft PE 0.14 Server",
				"server-port" => 19132,
				"white-list" => false,
				"announce-player-achievements" => true,
				"spawn-protection" => 16,
				"max-players" => 20,
				"allow-flight" => false,
				"spawn-animals" => true,
				"spawn-mobs" => true,
				"gamemode" => 0,
				"force-gamemode" => false,
				"hardcore" => false,
				"pvp" => true,
				"difficulty" => 1,
				"generator-settings" => "",
				"level-name" => "world",
				"level-seed" => "",
				"level-type" => "gorigional",
				"enable-query" => true,
				"enable-rcon" => false,
				"rcon.password" => substr(base64_encode(@Utils::getRandomBytes(20, false)), 3, 10),
				"auto-save" => true,
				"use-tnt" => true,
				"adminjoin" => true,
				"player-change-gamemode" => false,
				"player-tp" => false,
				"player-view-list" => false,
				"player-view-plugins" => false,
				// MISS-002: 同 IP 并发未登录连接数上限（0 = 不限制）
				"network.max-connections-per-ip" => 3,
			]);

			$this->forceLanguage = $this->getProperty("settings.force-language", false);
			$this->baseLang = new BaseLang($this->getProperty("settings.language", BaseLang::FALLBACK_LANGUAGE));
			$this->logger->info($this->getLanguage()->translateString("language.selected", [$this->getLanguage()->getName(), $this->getLanguage()->getLang()]));

			$this->memoryManager = new MemoryManager($this);

			$this->logger->info($this->getLanguage()->translateString("pocketmine.server.start", [TextFormat::AQUA . $this->getVersion(). TextFormat::WHITE]));

			if(($poolSize = $this->getProperty("settings.async-workers", "auto")) === "auto"){
				$poolSize = ServerScheduler::$WORKERS;
				$processors = Utils::getCoreCount() - 2;

				if($processors > 0){
					$poolSize = max(1, $processors);
				}
			}

			ServerScheduler::$WORKERS = $poolSize;

			if($this->getProperty("network.batch-threshold", 256) >= 0){
				Network::$BATCH_THRESHOLD = (int) $this->getProperty("network.batch-threshold", 256);
			}else{
				Network::$BATCH_THRESHOLD = -1;
			}
			$this->networkCompressionLevel = $this->getProperty("network.compression-level", 7);
			$this->networkCompressionAsync = $this->getProperty("network.async-compression", true);

			$this->autoTickRate = (bool) $this->getProperty("level-settings.auto-tick-rate", true);
			$this->autoTickRateLimit = (int) $this->getProperty("level-settings.auto-tick-rate-limit", 20);
			$this->alwaysTickPlayers = (int) $this->getProperty("level-settings.always-tick-players", false);
			$this->baseTickRate = (int) $this->getProperty("level-settings.base-tick-rate", 1);

			$this->scheduler = new ServerScheduler();

			if($this->getConfigBoolean("enable-rcon", false) === true){
				$this->rcon = new RCON($this, $this->getConfigString("rcon.password", ""), $this->getConfigInt("rcon.port", $this->getPort()), ($ip = $this->getIp()) != "" ? $ip : "0.0.0.0", $this->getConfigInt("rcon.threads", 1), $this->getConfigInt("rcon.clients-per-thread", 50));
			}

			$this->entityMetadata = new EntityMetadataStore();
			$this->playerMetadata = new PlayerMetadataStore();
			$this->levelMetadata = new LevelMetadataStore();

			$this->operators = new Config($this->getConfigFile("ops.txt"), Config::ENUM);
			$this->whitelist = new Config($this->getConfigFile("white-list.txt"), Config::ENUM);
			$bannedPlayersFile = $this->getConfigFile("banned-players.txt");
			if(!file_exists($bannedPlayersFile) and file_exists($this->dataPath . "banned.txt")){
				@rename($this->dataPath . "banned.txt", $bannedPlayersFile);
			}
			@touch($bannedPlayersFile);
			$this->banByName = new BanList($bannedPlayersFile);
			$this->banByName->load();
			$bannedIpsFile = $this->getConfigFile("banned-ips.txt");
			@touch($bannedIpsFile);
			$this->banByIP = new BanList($bannedIpsFile);
			$this->banByIP->load();
			$bannedCidsFile = $this->getConfigFile("banned-cids.txt");
			@touch($bannedCidsFile);
			$this->banByCID = new BanList($bannedCidsFile);
			$this->banByCID->load();

			$this->maxPlayers = $this->getConfigInt("max-players", 20);
			$this->setAutoSave($this->getConfigBoolean("auto-save", true));

			if($this->getConfigBoolean("hardcore", false) === true and $this->getDifficulty() < 3){
				$this->setConfigInt("difficulty", 3);
			}

			define("pocketmine\\DEBUG", (int) $this->getProperty("debug.level", 1));
			if($this->logger instanceof MainLogger){
				$this->logger->setLogDebug(\pocketmine\DEBUG > 1);
			}

			if(\pocketmine\DEBUG >= 0){
				@cli_set_process_title($this->getName() . " " . $this->getPocketMineVersion());
			}

			$this->logger->info($this->getLanguage()->translateString("pocketmine.server.networkStart", [$this->getIp() === "" ? "*" : $this->getIp(), $this->getPort()]));
			define("BOOTUP_RANDOM", @Utils::getRandomBytes(16));
			$this->serverID = Utils::getMachineUniqueId($this->getIp() . $this->getPort());

			$this->getLogger()->debug($this->getLanguage()->translateString("pocketmine.server.debug.serverID", [$this->getServerUniqueId()]));
			$this->getLogger()->debug($this->getLanguage()->translateString("pocketmine.server.debug.machineID", [Utils::getMachineUniqueId()]));

			$this->network = new Network($this);
			$this->network->setName($this->getMotd());

			$this->antiCheat = new \pocketmine\anticheat\AntiCheat($this);


			$this->logger->info($this->getLanguage()->translateString("pocketmine.server.info", [
				$this->getName(),
				$this->getPocketMineVersion(),
				$this->getCodename(),
				$this->getApiVersion()
			]));
			$this->logger->info($this->getLanguage()->translateString("pocketmine.server.license", [$this->getName()]));

			Timings::init();

			$this->consoleSender = new ConsoleCommandSender();
			$this->commandMap = new SimpleCommandMap($this);
			$this->backupManager = new \pocketmine\utils\BackupManager($this);

			$this->registerEntities();
			$this->registerTiles();

			InventoryType::init($this->inventoryNum);
			Block::init();
			Enchantment::init();
			Item::init($this->creativeItemsFromJson);
			Biome::init();
			Effect::init();
			Attribute::init();
			EnchantmentLevelTable::init();
			Color::init();
			TextWrapper::init();//原注释
			$this->craftingManager = new CraftingManager($this->recipesFromJson);

			$this->pluginManager = new PluginManager($this, $this->commandMap);
			$this->pluginManager->subscribeToPermission(Server::BROADCAST_CHANNEL_ADMINISTRATIVE, $this->consoleSender);
			$this->pluginManager->setUseTimings($this->getProperty("settings.enable-profiling", false));
			$this->profilingTickRate = (float) $this->getProperty("settings.profile-report-trigger", 20);
			$this->pluginManager->registerInterface(PharPluginLoader::class);
			$this->pluginManager->registerInterface(FolderPluginLoader::class);
			$this->pluginManager->registerInterface(ScriptPluginLoader::class);

			set_exception_handler([$this, "exceptionHandler"]);
			register_shutdown_function([$this, "crashDump"]);

			$this->queryRegenerateTask = new QueryRegenerateEvent($this, 5);

			$this->network->registerInterface(new RakLibInterface($this));

			$this->pluginManager->loadPlugins($this->pluginPath);

			$this->enablePlugins(PluginLoadOrder::STARTUP);

			LevelProviderManager::addProvider($this, Anvil::class);
			LevelProviderManager::addProvider($this, McRegion::class);
			if(LevelDB::hasBedrockLevelDB()){
				$this->logger->notice("启用LevelDB支持...");
				LevelProviderManager::addProvider($this, LevelDB::class);
			}


			Generator::addGenerator(Flat::class, "flat");
			Generator::addGenerator(Normal::class, "normal");
			Generator::addGenerator(Normal::class, "default");
			Generator::addGenerator(Nether::class, "hell");
			Generator::addGenerator(Nether::class, "nether");
			Generator::addGenerator(VoidGS::class, "void");
			Generator::addGenerator(Gorigional::class, "gorigional");
			Generator::addGenerator(\pocketmine\level\generator\ender\Ender::class, "ender");
			Generator::addGenerator(\pocketmine\level\generator\skyworld\Skyworld::class, "skyworld");

			foreach((array) $this->getProperty("worlds", []) as $name => $worldSetting){
				if($this->loadLevel($name) === false){
					$seed = $this->getProperty("worlds.$name.seed", time());
					$options = explode(":", $this->getProperty("worlds.$name.generator", Generator::getGenerator("gorigional")));
					$generator = Generator::getGenerator(array_shift($options));
					if(count($options) > 0){
						$options = [
							"preset" => implode(":", $options),
						];
					}else{
						$options = [];
					}

					$this->generateLevel($name, $seed, $generator, $options);
				}
			}

			if($this->getDefaultLevel() === null){
				$default = $this->getConfigString("level-name", "world");
				if(trim($default) == ""){
					$this->getLogger()->warning("level-name cannot be null, using default");
					$default = "world";
					$this->setConfigString("level-name", "world");
				}
				if($this->loadLevel($default) === false){
					$seed = getopt("", ["level-seed::"])["level-seed"] ?? $this->properties->get("level-seed", time());
					if(!is_numeric($seed) or bccomp($seed, "9223372036854775807") > 0){
						$seed = Utils::javaStringHash($seed);
					}elseif(PHP_INT_SIZE === 8){
						$seed = (int) $seed;
					}
					$this->generateLevel($default, $seed === 0 ? time() : $seed, null, [], true);
				}

				$this->setDefaultLevel($this->getLevelByName($default));
			}


			$this->properties->save(true);

			if(!($this->getDefaultLevel() instanceof Level)){
				$this->getLogger()->emergency($this->getLanguage()->translateString("pocketmine.level.defaultError"));
				$this->forceShutdown();

				return;
			}

			if($this->netherEnabled){
				if(!$this->loadLevel($this->netherName)){
					//$this->logger->info("正在生成地狱 ".$this->netherName);
					$this->generateLevel($this->netherName, time(), Generator::getGenerator("nether"));
				}
				$this->netherLevel = $this->getLevelByName($this->netherName);
			}

			if($this->enderEnabled){
				if(!$this->loadLevel($this->enderName)){
					//$this->logger->info("正在生成末地 ".$this->enderName);
					$this->generateLevel($this->enderName, time(), Generator::getGenerator("ender"));
				}
				$this->enderLevel = $this->getLevelByName($this->enderName);
			}

			if($this->skyworldEnabled){
				if(!$this->loadLevel($this->skyworldName)){
					$this->generateLevel($this->skyworldName, time(), Generator::getGenerator("skyworld"));
				}
				$this->skyworldLevel = $this->getLevelByName($this->skyworldName);
				$skyworldpos = (new Vector3($this->skyworldx, $this->skyworldy, $this->skyworldz))->round();
				$this->skyworldLevel->setSpawnLocation($skyworldpos);
			}

			if($this->getProperty("ticks-per.autosave", 6000) > 0){
				$this->autoSaveTicks = (int) $this->getProperty("ticks-per.autosave", 6000);
			}

			$this->enablePlugins(PluginLoadOrder::POSTWORLD);

			$this->generateRecipeList();

			$this->start();
		}catch(\Throwable $e){
			$this->exceptionHandler($e);
		}
	}

	//@Deprecated
	public function transferPlayer(Player $player, $address, $port = 19132){
		$ev = new PlayerTransferEvent($player, $address, $port);
	$this->getPluginManager()->callEvent($ev);
	if ($ev->isCancelled()) {
		return false;
	}

	$ip = $this->lookupAddress($ev->getAddress());

	if ($ip === null) {
		return false;
	}

	$packet = new StrangePacket();
	$packet->address = $ip;
	$packet->port = $ev->getPort();
	$player->dataPacket($packet);
	$player->setTransferred($address . ":" . $port);

	return true;
}

public function cleanLookupCache() {
	$this->lookup = [];
}

private function lookupAddress($address) {
	//IP address
	if (preg_match("/^[0-9]{1,3}\\.[0-9]{1,3}\\.[0-9]{1,3}\\.[0-9]{1,3}$/", $address) > 0) {
		return $address;
	}

	$address = strtolower($address);

	if (isset($this->lookup[$address])) {
		return $this->lookup[$address];
	}

	$host = gethostbyname($address);
	if ($host === $address) {
		return null;
	}

	$this->lookup[$address] = $host;
	return $host;
}

	/**
	 * @param string        $message
	 * @param Player[]|null $recipients
	 *
	 * @return int
	 */
	public function broadcastMessage($message, $recipients = null) : int{
		if(!is_array($recipients)){
			return $this->broadcast($message, self::BROADCAST_CHANNEL_USERS);
		}

		/** @var Player[] $recipients */
		foreach($recipients as $recipient){
			$recipient->sendMessage($message);
		}

		return count($recipients);
	}

	/**
	 * @param string        $tip
	 * @param Player[]|null $recipients
	 *
	 * @return int
	 */
	public function broadcastTip(string $tip, $recipients = null) : int{
		if(!is_array($recipients)){
			/** @var Player[] $recipients */
			$recipients = [];

			foreach($this->pluginManager->getPermissionSubscriptions(self::BROADCAST_CHANNEL_USERS) as $permissible){
				if($permissible instanceof Player and $permissible->hasPermission(self::BROADCAST_CHANNEL_USERS)){
					$recipients[spl_object_hash($permissible)] = $permissible; // do not send messages directly, or some might be repeated
				}
			}
		}

		/** @var Player[] $recipients */
		foreach($recipients as $recipient){
			$recipient->sendTip($tip);
		}

		return count($recipients);
	}

	/**
	 * @param string        $popup
	 * @param Player[]|null $recipients
	 *
	 * @return int
	 */
	public function broadcastPopup(string $popup, $recipients = null) : int{
		if(!is_array($recipients)){
			/** @var Player[] $recipients */
			$recipients = [];

			foreach($this->pluginManager->getPermissionSubscriptions(self::BROADCAST_CHANNEL_USERS) as $permissible){
				if($permissible instanceof Player and $permissible->hasPermission(self::BROADCAST_CHANNEL_USERS)){
					$recipients[spl_object_hash($permissible)] = $permissible; // do not send messages directly, or some might be repeated
				}
			}
		}

		/** @var Player[] $recipients */
		foreach($recipients as $recipient){
			$recipient->sendPopup($popup);
		}

		return count($recipients);
	}

	/**
	 * @param string $message
	 * @param string $permissions
	 *
	 * @return int
	 */
	public function broadcast($message, string $permissions) : int{
		/** @var CommandSender[] $recipients */
		$recipients = [];
		foreach(explode(";", $permissions) as $permission){
			foreach($this->pluginManager->getPermissionSubscriptions($permission) as $permissible){
				if($permissible instanceof CommandSender and $permissible->hasPermission($permission)){
					$recipients[spl_object_hash($permissible)] = $permissible; // do not send messages directly, or some might be repeated
				}
			}
		}

		foreach($recipients as $recipient){
			$recipient->sendMessage($message);
		}

		return count($recipients);
	}

	/**
	 * Broadcasts a Minecraft packet to a list of players
	 *
	 * @param Player[]   $players
	 * @param DataPacket $packet
	 */
	public static function broadcastPacket(array $players, DataPacket $packet){
		$packet->encode();
		$packet->isEncoded = true;
		if(Network::$BATCH_THRESHOLD >= 0 and strlen($packet->buffer) >= Network::$BATCH_THRESHOLD){
			// 保留包对象，交给 batchPackets() 按目标玩家协议重新编码。
			// 直接传入已编码 buffer 会跳过 0.11/v11 及旧核心协议的转换。
			Server::getInstance()->batchPackets($players, [$packet], false);
			return;
		}

		foreach($players as $player){
			$player->dataPacket($packet);
		}
		if(isset($packet->__encapsulatedPacket)){
			unset($packet->__encapsulatedPacket);
		}
	}

	/**
	 * Broadcasts a list of packets in a batch to a list of players
	 *
	 * @param Player[]            $players
	 * @param DataPacket[]|string $packets
	 * @param bool                $forceSync
	 */
	public function batchPackets(array $players, array $packets, $forceSync = false){
		Timings::$playerNetworkTimer->startTiming();

		// 按协议版本分组玩家
		$playersByProtocol = [];
		foreach($players as $p){
			if($p->isConnected()){
				$protocol = $p->getProtocol();
				if(!isset($playersByProtocol[$protocol])){
					$playersByProtocol[$protocol] = [];
				}
				$playersByProtocol[$protocol][] = $p;
			}
		}

		// 为每个协议版本的玩家创建单独的数据包
		foreach($playersByProtocol as $protocol => $protocolPlayers){
			$is011 = \pocketmine\network\protocol\ProtocolCompatibility::isProtocol011((int) $protocol);
			$str = "";

			foreach($packets as $p){
				if($p instanceof \pocketmine\network\protocol\v11\DataPacket){
					// 已转换的 v11 包(来自 batchDataPacket)
					if($is011){
						if(!$p->isEncoded or $p->encodedProtocol !== $protocol){
							$p->isEncoded = false;
							$p->setProtocol($protocol);
							$p->encode();
						}
						$str .= $p->buffer;
					}
				}elseif($p instanceof DataPacket){
					if($is011){
						// 0.11 批负载: 核心包转 v11 后直接拼接(无长度前缀)
						$packet011 = DataPacketManager::toProtocol011Packet($p, null);
						if($packet011 !== null){
							if(!$packet011->isEncoded or $packet011->encodedProtocol !== $protocol){
								$packet011->isEncoded = false;
								$packet011->setProtocol($protocol);
								$packet011->encode();
							}
							$str .= $packet011->buffer;
						}
					}else{
						// 为每个协议版本创建新的数据包实例
						$packet = $protocolPlayers[0]->prepareProtocol013OutgoingPacket($p);
						$packet = clone $packet;
						$packet->setProtocol($protocol);
						if(!$packet->isEncoded or $packet->encodedProtocol !== $packet->protocol){
							$packet->isEncoded = false;
							$packet->encode();
						}
						$str .= Binary::writeInt(strlen($packet->buffer)) . $packet->buffer;
					}
				}else{
					if($is011){
						// 0.11: 已编码的缓冲需重映射为 v11
						$str .= DataPacketManager::remapPacketBufferToProtocol011($p, $protocolPlayers[0]);
					}else{
						$str .= Binary::writeInt(strlen($p)) . $p;
					}
				}
			}

			$targets = [];
			foreach($protocolPlayers as $p){
				$targets[] = $this->identifiers[spl_object_hash($p)];
			}

			if($is011){
				// 0.11: 压缩后用 v11 BatchPacket 直接发送
				$this->broadcastPacketsCallbackV11(zlib_encode($str, ZLIB_ENCODING_DEFLATE, $this->networkCompressionLevel), $targets);
			}elseif(!$forceSync and $this->networkCompressionAsync){
				$task = new CompressBatchedTask($str, $targets, $this->networkCompressionLevel);
				$this->getScheduler()->scheduleAsyncTask($task);
			}else{
				$this->broadcastPacketsCallback(zlib_encode($str, ZLIB_ENCODING_DEFLATE, $this->networkCompressionLevel), $targets);
			}
		}

		Timings::$playerNetworkTimer->stopTiming();
	}

	public function broadcastPacketsCallbackV11($data, array $identifiers){
		$pk = new \pocketmine\network\protocol\v11\BatchPacket();
		$pk->payload = $data;
		$pk->encode();
		$pk->isEncoded = true;

		foreach($identifiers as $i){
			if(isset($this->players[$i])){
				$this->players[$i]->dataPacketProtocol011($pk);
			}
		}
	}

	public function broadcastPacketsCallback($data, array $identifiers){
		$pk = new BatchPacket();
		$pk->payload = $data;
		$pk->encode();
		$pk->isEncoded = true;

		foreach($identifiers as $i){
			if(isset($this->players[$i])){
				$this->players[$i]->dataPacket($pk);
			}
		}
	}


	/**
	 * @param int $type
	 */
	public function enablePlugins(int $type){
		foreach($this->pluginManager->getPlugins() as $plugin){
			if(!$plugin->isEnabled() and $plugin->getDescription()->getOrder() === $type){
				$this->enablePlugin($plugin);
			}
		}

		if($type === PluginLoadOrder::POSTWORLD){
			$this->commandMap->registerServerAliases();
			DefaultPermissions::registerCorePermissions();
		}
	}

	/**
	 * @param Plugin $plugin
	 */
	public function enablePlugin(Plugin $plugin){
		$this->pluginManager->enablePlugin($plugin);
	}

	/**
	 * @param Plugin $plugin
	 *
	 * @deprecated
	 */
	public function loadPlugin(Plugin $plugin){
		$this->enablePlugin($plugin);
	}

	public function disablePlugins(){
		$this->pluginManager->disablePlugins();
	}

	public function checkConsole(){
		Timings::$serverCommandTimer->startTiming();
		if(($line = $this->console->getLine()) !== null){
			$this->pluginManager->callEvent($ev = new ServerCommandEvent($this->consoleSender, $line));
			if(!$ev->isCancelled()){
				$this->dispatchCommand($ev->getSender(), $ev->getCommand());
			}
		}
		Timings::$serverCommandTimer->stopTiming();
	}

	/**
	 * Executes a command from a CommandSender
	 *
	 * @param CommandSender $sender
	 * @param string        $commandLine
	 *
	 * @return bool
	 *
	 * @throws \Throwable
	 */
	public function dispatchCommand(CommandSender $sender, $commandLine){
		if(!($sender instanceof CommandSender)){
			throw new ServerException("CommandSender is not valid");
		}

		if($this->commandMap->dispatch($sender, $commandLine)){
			return true;
		}


		$sender->sendMessage(new TranslationContainer(TextFormat::RED . "%commands.generic.notFound"));

		return false;
	}

	public function reload(){
		$this->logger->info("保存地图中...");

		foreach($this->levels as $level){
			$level->save();
		}

		$this->pluginManager->disablePlugins();
		$this->pluginManager->clearPlugins();
		$this->commandMap->clearCommands();

		$this->logger->info("重载配置中...");
		$this->properties->reload();
		$this->advancedConfig->reload();
		$this->loadAdvancedConfig();
		$this->maxPlayers = $this->getConfigInt("max-players", 20);

		if($this->getConfigBoolean("hardcore", false) === true and $this->getDifficulty() < 3){
			$this->setConfigInt("difficulty", 3);
		}

		$this->banByIP->load();
		$this->banByName->load();
		$this->banByCID->load();
		$this->reloadWhitelist();
		$this->operators->reload();

		$this->memoryManager->doObjectCleanup();

		foreach($this->getIPBans()->getEntries() as $entry){
			$this->getNetwork()->blockAddress($entry->getName(), -1);
		}

		$this->pluginManager->registerInterface(PharPluginLoader::class);
		$this->pluginManager->registerInterface(FolderPluginLoader::class);
		$this->pluginManager->registerInterface(ScriptPluginLoader::class);
		$this->pluginManager->loadPlugins($this->pluginPath);
		$this->enablePlugins(PluginLoadOrder::STARTUP);
		$this->enablePlugins(PluginLoadOrder::POSTWORLD);
		TimingsHandler::reload();
	}

	/**
	 * Shutdowns the server correctly
	 * @param bool   $restart
	 * @param string $msg
	 */
	public function shutdown(bool $restart = false, string $msg = ""){
		/*if($this->expEnabled){
			foreach($this->getLevels() as $level){
				foreach($level->getEntities() as $e){
					if($e instanceof ExperienceOrb) $e->close();
				}
			}
		}*/
		/*if($this->isRunning){
			$killer = new ServerKiller(90);
			$killer->start();
			$killer->kill();
		}*/
		$this->isRunning = false;
		if($msg != ""){
			$this->propertyCache["settings.shutdown-message"] = $msg;
		}
	}

	public function forceShutdown(){
		if($this->hasStopped){
			return;
		}

		try{
			$sendUsage = !$this->isRunning();
			$this->hasStopped = true;
			$this->shutdown();
			if($sendUsage and $this->scheduler !== null){
				$this->runShutdownStep("send usage", function(){
					$this->sendUsage(SendUsageTask::TYPE_CLOSE);
				});
			}
			if($this->rcon instanceof RCON){
				$this->runShutdownStep("stop RCON", function(){
					$this->rcon->stop();
				});
			}

			$this->runShutdownStep("remove port forward", function(){
				if($this->config !== null and $this->getProperty("network.upnp-forwarding", false) === true){
					$this->logger->info("[UPnP] Removing port forward...");
					UPnP::RemovePortForward($this->getPort());
				}
			});

			if($this->pluginManager !== null){
				$this->runShutdownStep("disable plugins", function(){
					$this->pluginManager->disablePlugins();
				});
			}

			foreach($this->players as $player){
				$this->runShutdownStep("close player " . $player->getName(), function() use ($player){
					$player->close($player->getLeaveMessage(), $this->getProperty("settings.shutdown-message", "服务器已关闭"));
				});
			}

			foreach($this->getLevels() as $level){
				$this->runShutdownStep("unload level " . $level->getFolderName(), function() use ($level){
					if(!$this->unloadLevel($level, true)){
						throw new \RuntimeException("Level could not be unloaded");
					}
				});
			}

			HandlerList::unregisterAll();
		}finally{
			if($this->scheduler !== null){
				$this->scheduler->cancelNonFileAsyncTasks();
			}
			if($this->properties !== null){
				$this->runShutdownStep("save server properties", function(){
					if(!$this->properties->save()){
						throw new \RuntimeException("Server properties not saved");
					}
				});
			}
			if($this->scheduler !== null){
				$this->runShutdownStep("finish file writes", function(){
					foreach($this->scheduler->drainFileWrites() as $path => $error){
						$this->logger->error("Unsaved at shutdown: $path ($error)");
					}
				});
				$this->runShutdownStep("cancel remaining tasks", function(){
					$this->scheduler->cancelAllTasks();
				});
			}
		}

		if($this->console !== null){
			$this->runShutdownStep("close console", function(){
				$this->console->shutdown();
				$this->console->notify();
			});
		}
		if($this->network !== null){
			foreach($this->network->getInterfaces() as $interface){
				$this->runShutdownStep("stop network interface", function() use ($interface){
					$interface->shutdown();
					$this->network->unregisterInterface($interface);
				});
			}
		}
		gc_collect_cycles();
	}

	private function runShutdownStep(string $step, callable $action) : void{
		try{
			$action();
		}catch(\Throwable $e){
			$this->logger->error("Shutdown: could not $step: " . $e->getMessage());
			if($this->logger instanceof MainLogger){
				$this->logger->logException($e);
			}
		}
	}

	public function getQueryInformation(){
		return $this->queryRegenerateTask;
	}

	/**
	 * Starts the PocketMine-MP server and starts processing ticks and packets
	 */
	public function start(){
		if($this->getConfigBoolean("enable-query", true) === true){
			$this->queryHandler = new QueryHandler();
		}

		foreach($this->getIPBans()->getEntries() as $entry){
			$this->network->blockAddress($entry->getName(), -1);
		}

		if($this->getProperty("settings.send-usage", true)){
			$this->sendUsageTicker = 6000;
			$this->sendUsage(SendUsageTask::TYPE_OPEN);
		}


		if($this->getProperty("network.upnp-forwarding", false) == true){
			$this->logger->info("[UPnP] Trying to port forward...");
			UPnP::PortForward($this->getPort());
		}

		$this->tickCounter = 0;

		if(function_exists("pcntl_signal")){
			pcntl_signal(SIGTERM, [$this, "handleSignal"]);
			pcntl_signal(SIGINT, [$this, "handleSignal"]);
			pcntl_signal(SIGHUP, [$this, "handleSignal"]);
			$this->dispatchSignals = true;
		}

		$this->logger->info($this->getLanguage()->translateString("pocketmine.server.defaultGameMode", [self::getGamemodeString($this->getGamemode())]));

        if(isset(poems::$poetryQuotes) && is_array(poems::$poetryQuotes)){
            // 正确访问静态数组：类名::静态变量名
            $randomKey = array_rand(poems::$poetryQuotes);
            $coloredPoetry = "§9" . "“" . $randomKey . "”" . "§3" . poems::$poetryQuotes[$randomKey] . "§r";
            $this->logger->info($coloredPoetry);
        }

		$this->logger->info($this->getLanguage()->translateString("pocketmine.server.startFinished", [round(microtime(true) - \pocketmine\START_TIME, 3)]));

		if(!file_exists($this->getPluginPath() . DIRECTORY_SEPARATOR . "Genisys")){
			@mkdir($this->getPluginPath() . DIRECTORY_SEPARATOR . "Genisys");
		}

		$this->tickProcessor();
		$this->forceShutdown();

		gc_collect_cycles();
	}

	public function handleSignal($signo){
		if($signo === SIGTERM or $signo === SIGINT or $signo === SIGHUP){
			$this->shutdown();
		}
	}

	public function exceptionHandler(\Throwable $e, $trace = null){
		if($e === null){
			return;
		}

		global $lastError;

		if($trace === null){
			$trace = $e->getTrace();
		}

		$errstr = $e->getMessage();
		$errfile = $e->getFile();
		$errno = $e->getCode();
		$errline = $e->getLine();

		$type = ($errno === E_ERROR or $errno === E_USER_ERROR) ? \LogLevel::ERROR : (($errno === E_USER_WARNING or $errno === E_WARNING) ? \LogLevel::WARNING : \LogLevel::NOTICE);
		if(($pos = strpos($errstr, "\n")) !== false){
			$errstr = substr($errstr, 0, $pos);
		}

		$errfile = cleanPath($errfile);

		if($this->logger instanceof MainLogger){
			$this->logger->logException($e, $trace);
		}

		$lastError = [
			"type" => $type,
			"message" => $errstr,
			"fullFile" => $e->getFile(),
			"file" => $errfile,
			"line" => $errline,
			"trace" => @getTrace(1, $trace)
		];

		global $lastExceptionError, $lastError;
		$lastExceptionError = $lastError;
		$this->crashDump();
	}

	public function crashDump(){
		if($this->isRunning === false){
			return;
		}
		if($this->sendUsageTicker > 0){
			$this->sendUsage(SendUsageTask::TYPE_CLOSE);
		}
		$this->hasStopped = false;

		ini_set("error_reporting", 0);
		ini_set("memory_limit", -1); //Fix error dump not dumped on memory problems
		$this->logger->emergency($this->getLanguage()->translateString("pocketmine.crash.create"));
		try{
			$dump = new CrashDump($this);
		}catch(\Throwable $e){
			$this->logger->critical($this->getLanguage()->translateString("pocketmine.crash.error", $e->getMessage()));
			return;
		}

		$this->logger->emergency($this->getLanguage()->translateString("pocketmine.crash.submit", [$dump->getPath()]));


		if($this->getProperty("auto-report.enabled", true) !== false){
			$report = true;
			$plugin = $dump->getData()["plugin"];
			if(is_string($plugin)){
				$p = $this->pluginManager->getPlugin($plugin);
				if($p instanceof Plugin and !($p->getPluginLoader() instanceof PharPluginLoader)){
					$report = false;
				}
			}elseif(\Phar::running(true) == ""){
				$report = false;
			}
			if($dump->getData()["error"]["type"] === "E_PARSE" or $dump->getData()["error"]["type"] === "E_COMPILE_ERROR"){
				$report = false;
			}

			if($report){
				$reply = Utils::postURL("http://" . $this->getProperty("auto-report.host", "crash.pocketmine.net") . "/submit/api", [
					"report" => "yes",
					"name" => $this->getName() . " " . $this->getPocketMineVersion(),
					"email" => "crash@pocketmine.net",
					"reportPaste" => base64_encode($dump->getEncodedData())
				]);

				if(($data = json_decode($reply)) !== false and isset($data->crashId)){
					$reportId = $data->crashId;
					$reportUrl = $data->crashUrl;
					$this->logger->emergency($this->getLanguage()->translateString("pocketmine.crash.archive", [$reportUrl, $reportId]));
				}
			}
		}

		//$this->checkMemory();
		//$dump .= "Memory Usage Tracking: \r\n" . chunk_split(base64_encode(gzdeflate(implode(";", $this->memoryStats), 9))) . "\r\n";

		$this->forceShutdown();
		$this->isRunning = false;
		@kill(getmypid());
		exit(1);
	}

	public function __debugInfo(){
		return [];
	}

	private function tickProcessor(){
		$this->nextTick = microtime(true);
		while($this->isRunning){
			$this->tick();
			$next = $this->nextTick - 0.0001;
			if($next > microtime(true)){
				try{
					time_sleep_until($next);
				}catch(\Throwable $e){
					//Sometimes $next is less than the current time. High load?
				}
			}
		}
	}

	public function onPlayerLogin(Player $player){
		if($this->sendUsageTicker > 0){
			$this->uniquePlayers[$player->getRawUniqueId()] = $player->getRawUniqueId();
		}

		$this->sendFullPlayerListData($player);
		$this->sendRecipeList($player);
	}

	public function addPlayer($identifier, Player $player){
		$this->players[$identifier] = $player;
		$this->identifiers[spl_object_hash($player)] = $identifier;
	}

	public function addOnlinePlayer(Player $player){
		$this->playerList[$player->getRawUniqueId()] = $player;

		$this->updatePlayerListData($player->getUniqueId(), $player->getId(), $player->getDisplayName(), $player->getSkinName(), $player->getSkinData());
	}

	public function removeOnlinePlayer(Player $player){
		if(isset($this->playerList[$player->getRawUniqueId()])){
			unset($this->playerList[$player->getRawUniqueId()]);

			$pk = new PlayerListPacket();
			$pk->type = PlayerListPacket::TYPE_REMOVE;
			$pk->entries[] = [$player->getUniqueId()];
			Server::broadcastPacket($this->playerList, $pk);
		}
	}

	public function updatePlayerListData(UUID $uuid, $entityId, $name, $skinName, $skinData, array $players = null){
		$pk = new PlayerListPacket();
		$pk->type = PlayerListPacket::TYPE_ADD;
		$pk->entries[] = [$uuid, $entityId, $name, $skinName, $skinData];
		Server::broadcastPacket($players === null ? $this->playerList : $players, $pk);
	}

	public function removePlayerListData(UUID $uuid, array $players = null){
		$pk = new PlayerListPacket();
		$pk->type = PlayerListPacket::TYPE_REMOVE;
		$pk->entries[] = [$uuid];
		Server::broadcastPacket($players === null ? $this->playerList : $players, $pk);
	}

	public function sendFullPlayerListData(Player $p){
		$pk = new PlayerListPacket();
		$pk->type = PlayerListPacket::TYPE_ADD;
		foreach($this->playerList as $player){
			$pk->entries[] = [$player->getUniqueId(), $player->getId(), $player->getDisplayName(), $player->getSkinName(), $player->getSkinData()];
		}

		$p->dataPacket($pk);
	}

	public function generateRecipeList(){

		$pk = new CraftingDataPacket();
		$pk->cleanRecipes = true;

		foreach($this->getCraftingManager()->getRecipes() as $recipe){
			if($recipe instanceof ShapedRecipe){
				$pk->addShapedRecipe($recipe);
			}elseif($recipe instanceof ShapelessRecipe){
				$pk->addShapelessRecipe($recipe);
			}
		}

		foreach($this->getCraftingManager()->getFurnaceRecipes() as $recipe){
			$pk->addFurnaceRecipe($recipe);
		}

		$pk->encode();
		$pk->isEncoded = true;

		$this->recipeList = $pk;

		// 按协议版本构建配方列表(参照 lycore): 0.12 映射物品/丢弃无法映射的配方, 0.13 保留(编码时过滤), 0.14 全部
		$this->recipeLists = [
			"012" => $this->buildRecipeListForProtocol(34, true),
			"013" => $this->buildRecipeListForProtocol(37, false),
			"014" => $this->buildRecipeListForProtocol(70, false),
			"015" => $this->buildRecipeListForProtocol(84, false),
		];
	}

	private function buildRecipeListForProtocol(int $protocol, bool $mapItems){
		$pk = new CraftingDataPacket();
		$pk->cleanRecipes = true;

		foreach($this->getCraftingManager()->getRecipes() as $recipe){
			if($mapItems){
				$mapped = \pocketmine\network\protocol\ProtocolCompatibility::mapCraftingRecipeForProtocol($protocol, $recipe);
				if($mapped === null){
					continue;
				}
				$recipe = $mapped;
			}
			if($recipe instanceof ShapedRecipe){
				$pk->addShapedRecipe($recipe);
			}elseif($recipe instanceof ShapelessRecipe){
				$pk->addShapelessRecipe($recipe);
			}
		}

		foreach($this->getCraftingManager()->getFurnaceRecipes() as $recipe){
			if($mapItems){
				$mapped = \pocketmine\network\protocol\ProtocolCompatibility::mapCraftingRecipeForProtocol($protocol, $recipe);
				if($mapped === null){
					continue;
				}
				$recipe = $mapped;
			}
			$pk->addFurnaceRecipe($recipe);
		}

		return $pk;
	}

	public function sendRecipeList(Player $p){
		$protocol = (int) $p->getProtocol();
		if(\pocketmine\network\protocol\ProtocolCompatibility::isProtocol012($protocol)){
			$pk = $this->recipeLists["012"];
		}elseif(\pocketmine\network\protocol\ProtocolCompatibility::isProtocol013($protocol)){
			$pk = $this->recipeLists["013"];
		}elseif(\pocketmine\network\protocol\ProtocolCompatibility::isProtocol015($protocol)){
			$pk = $this->recipeLists["015"];
		}else{
			$pk = $this->recipeList;
		}
		$pk = clone $pk;
		$pk->setProtocol($protocol);
		$pk->isEncoded = false;
		$p->dataPacket($pk);
	}

	public function Oplist(){
		$olist = array_fill(0, 50, '');
		$i = 0;
		foreach(array_keys($this->getOps()->getAll()) as $ops)	{
			$p = $this->getPlayer($ops);
			$olist[$i] = "§l§d   $ops ";
			$i ++;
		}
		return $olist;
	}

	private function checkTickUpdates($currentTick, $tickTime){
		foreach($this->players as $p){
			if(!$p->loggedIn and ($tickTime - $p->creationTime) >= 10){
				$p->close("", "登入超时！");
			}elseif($this->alwaysTickPlayers){
				$p->onUpdate($currentTick);
			}
		}

		//Do level ticks
		foreach($this->getLevels() as $level){
			if($level->getTickRate() > $this->baseTickRate and --$level->tickRateCounter > 0){
				continue;
			}
			try{
				$levelTime = microtime(true);
				$level->doTick($currentTick);
				$tickMs = (microtime(true) - $levelTime) * 1000;
				$level->tickRateTime = $tickMs;

				if($this->autoTickRate){
					if($tickMs < 50 and $level->getTickRate() > $this->baseTickRate){
						$level->setTickRate($r = $level->getTickRate() - 1);
						if($r > $this->baseTickRate){
							$level->tickRateCounter = $level->getTickRate();
						}
						$this->getLogger()->debug("Raising level \"" . $level->getName() . "\" tick rate to " . $level->getTickRate() . " ticks");
					}elseif($tickMs >= 50){
						if($level->getTickRate() === $this->baseTickRate){
							$level->setTickRate(max($this->baseTickRate + 1, min($this->autoTickRateLimit, floor($tickMs / 50))));
							$this->getLogger()->debug("Level \"" . $level->getName() . "\" took " . round($tickMs, 2) . "ms, setting tick rate to " . $level->getTickRate() . " ticks");
						}elseif(($tickMs / $level->getTickRate()) >= 50 and $level->getTickRate() < $this->autoTickRateLimit){
							$level->setTickRate($level->getTickRate() + 1);
							$this->getLogger()->debug("Level \"" . $level->getName() . "\" took " . round($tickMs, 2) . "ms, setting tick rate to " . $level->getTickRate() . " ticks");
						}
						$level->tickRateCounter = $level->getTickRate();
					}
				}
			}catch(\Throwable $e){
				$this->logger->critical($this->getLanguage()->translateString("pocketmine.level.tickError", [$level->getName(), $e->getMessage()]));
				if(\pocketmine\DEBUG > 1 and $this->logger instanceof MainLogger){
					$this->logger->logException($e);
				}
			}
		}
	}

	public function doAutoSave(){
		if($this->getAutoSave()){
			Timings::$worldSaveTimer->startTiming();
			try{
				foreach($this->players as $index => $player){
					if($player->isOnline()){
						$player->save(true);
					}elseif(!$player->isConnected()){
						$this->removePlayer($player);
					}
				}

				foreach($this->getLevels() as $level){
					try{
						$level->save(false);
					}catch(LevelException | ChunkException | \UnexpectedValueException $e){
						$this->logger->error("Could not autosave " . $level->getFolderName() . ": " . $e->getMessage());
					}
				}
			}finally{
				Timings::$worldSaveTimer->stopTiming();
			}
		}
	}

	public function sendUsage($type = SendUsageTask::TYPE_STATUS){
		$this->scheduler->scheduleAsyncTask(new SendUsageTask($this, $type, $this->uniquePlayers));
		$this->uniquePlayers = [];
	}


	/**
	 * @return BaseLang
	 */
	public function getLanguage(){
		return $this->baseLang;
	}

	/**
	 * @return bool
	 */
	public function isLanguageForced(){
		return $this->forceLanguage;
	}

	/**
	 * @return Network
	 */
	public function getNetwork(){
		return $this->network;
	}

	/**
	 * @return \pocketmine\anticheat\AntiCheat
	 */
	public function getAntiCheat(){
		return $this->antiCheat;
	}

	/**
	 * @return MemoryManager
	 */
	public function getMemoryManager(){
		return $this->memoryManager;
	}

	private function titleTick(){
		if(!Terminal::hasFormattingCodes()){
			return;
		}

		// genisys.yml 里 server.console-title 控制是否刷新窗口标题
		if(!$this->consoleTitle){
			return;
		}

		$d = Utils::getRealMemoryUsage();

		$u = Utils::getMemoryUsage(true);

		$usage = sprintf("%.2f/%.2f/%.2f/%.2f MB",
			($u[0] / 1024) / 1024,
			($d[0] / 1024) / 1024,
			($u[1] / 1024) / 1024,
			($u[2] / 1024) / 1024
		);

		$upload = round($this->network->getUpload() / 1024, 2);
		$download = round($this->network->getDownload() / 1024, 2);
		$threads = Utils::getThreadCount();
		$tps = round($this->getTicksPerSecondAverage(), 2);
		$load = round($this->getTickUsageAverage(), 2);

		echo sprintf(
			"\x1b]0;%s | 在线 %d/%d | 内存 %s | U %.2f D %.2f kB/s | TPS %.2f | 加载 %.2f%%\x07",
			"坏猫工厂 Genisys Zenith",
			count($this->players),
			$this->getMaxPlayers(),
			$usage,
			$upload,
			$download,
			$tps,
			$load
		);

		$this->network->resetStatistics();
	}

	/**
	 * @param string $address
	 * @param int    $port
	 * @param string $payload
	 *
	 * TODO: move this to Network
	 */
	public function handlePacket($address, $port, $payload){
		try{
			if(strlen($payload) > 2 and substr($payload, 0, 2) === "\xfe\xfd" and $this->queryHandler instanceof QueryHandler){
				$this->queryHandler->handle($address, $port, $payload);
			}
		}catch(\Throwable $e){
			if(\pocketmine\DEBUG > 1){
				if($this->logger instanceof MainLogger){
					$this->logger->logException($e);
				}
			}

			$this->getNetwork()->blockAddress($address, 600);
		}
		//TODO: add raw packet events
	}

	/**
	 * @param             $variable
	 * @param null        $defaultValue
	 * @param Config|ConfigGroup|null $cfg
	 * @return bool|mixed|null
	 */
	public function getAdvancedProperty($variable, $defaultValue = null, $cfg = null){
		$vars = explode(".", $variable);
		$base = array_shift($vars);
		if($cfg == null) $cfg = $this->advancedConfig;
		if($cfg->exists($base)){
			$base = $cfg->get($base);
		}else{
			return $defaultValue;
		}

		while(count($vars) > 0){
			$baseKey = array_shift($vars);
			if(is_array($base) and isset($base[$baseKey])){
				$base = $base[$baseKey];
			}else{
				return $defaultValue;
			}
		}

		return $base;
	}

	public function getSupportedGamerules() : array{
		return [
			"doMobSpawning" => [
				"type" => "bool",
				"behavior" => "no-natural-mob-spawn",
				"default" => true,
				"listedValue" => false,
			],
			"doMobLoot" => [
				"type" => "bool",
				"behavior" => "no-mob-death-drops-and-experience",
				"default" => true,
				"listedValue" => false,
			],
			"mobGriefing" => [
				"type" => "bool",
				"behavior" => "no-creeper-block-damage",
				"default" => true,
				"listedValue" => false,
			],
			"tnTExplodes" => [
				"type" => "bool",
				"behavior" => "no-tnt-block-damage",
				"default" => true,
				"listedValue" => false,
			],
			"naturalRegeneration" => [
				"type" => "bool",
				"behavior" => "no-hunger-health-regeneration",
				"default" => true,
				"listedValue" => false,
			],
			"randomTickSpeed" => [
				"type" => "int",
				"behavior" => "no-crop-growth",
				"default" => 1,
				"listedValue" => 0,
			],
			"doEntityDrops" => [
				"type" => "bool",
				"behavior" => "no-non-living-entity-drops",
				"default" => true,
				"listedValue" => false,
			],
			"keepInventory" => [
				"type" => "bool",
				"behavior" => "keep-inventory",
				"default" => $this->keepInventory,
				"listedValue" => true,
			],
			"doDaylightCycle" => [
				"type" => "bool",
				"behavior" => "do-daylight-cycle",
				"default" => true,
				"listedValue" => false,
			],
		];
	}

	public function getWorldGamerule($level, string $rule){
		$rules = $this->getSupportedGamerules();
		if(!isset($rules[$rule])){
			return null;
		}

		$override = $this->getWorldGameruleOverride($level, $rule);
		if($override !== null){
			return $this->normalizeGameruleValue($rules[$rule], $override);
		}

		$definition = $rules[$rule];
		if($this->isWorldBehaviorDisabled($level, $definition["behavior"])){
			return $definition["listedValue"];
		}

		return $definition["default"];
	}

	public function setWorldGamerule($level, string $rule, $value) : bool{
		$rules = $this->getSupportedGamerules();
		if(!isset($rules[$rule])){
			return false;
		}

		$definition = $rules[$rule];
		$value = $this->normalizeGameruleValue($definition, $value);
		$this->persistWorldGameruleValue($level, $rule, $value);
		$this->persistWorldGamerule($level, $definition["behavior"], $value === $this->normalizeGameruleValue($definition, $definition["listedValue"]));
		if($rule === "doDaylightCycle" and $level instanceof Level){
			$level->sendTime();
		}
		return true;
	}

	private function getWorldGameruleOverride($level, string $rule){
		if(!($this->advancedConfig instanceof ConfigGroup)){
			return null;
		}

		$world = $this->getWorldConfigName($level);
		if($world === ""){
			return null;
		}

		$worldConfig = $this->advancedConfig->get("world", []);
		if(!is_array($worldConfig) or !isset($worldConfig["gamerules"]) or !is_array($worldConfig["gamerules"])){
			return null;
		}

		if(isset($worldConfig["gamerules"][$world]) and is_array($worldConfig["gamerules"][$world]) and array_key_exists($rule, $worldConfig["gamerules"][$world])){
			return $worldConfig["gamerules"][$world][$rule];
		}

		return null;
	}

	private function persistWorldGameruleValue($level, string $rule, $value) : void{
		if(!($this->advancedConfig instanceof ConfigGroup)){
			return;
		}

		$world = $this->getWorldConfigName($level);
		if($world === ""){
			return;
		}

		$worldConfig = $this->advancedConfig->get("world", []);
		if(!is_array($worldConfig)){
			$worldConfig = [];
		}
		if(!isset($worldConfig["gamerules"]) or !is_array($worldConfig["gamerules"])){
			$worldConfig["gamerules"] = [];
		}
		if(!isset($worldConfig["gamerules"][$world]) or !is_array($worldConfig["gamerules"][$world])){
			$worldConfig["gamerules"][$world] = [];
		}

		$worldConfig["gamerules"][$world][$rule] = $value;
		$this->advancedConfig->set("world", $worldConfig);
	}

	private function normalizeGameruleValue(array $definition, $value){
		if($definition["type"] === "int"){
			return max(0, (int) $value);
		}

		if(is_string($value)){
			$value = strtolower(trim($value));
			if($value === "false" or $value === "0" or $value === "off" or $value === "no"){
				return false;
			}
			if($value === "true" or $value === "1" or $value === "on" or $value === "yes"){
				return true;
			}
		}

		return (bool) $value;
	}

	private function getWorldConfigName($level) : string{
		if($level instanceof Level){
			return trim((string) $level->getFolderName());
		}

		if(is_object($level) and method_exists($level, "getFolderName")){
			return trim((string) $level->getFolderName());
		}

		return trim((string) $level);
	}

	private function persistWorldGamerule($level, string $behavior, bool $listed) : void{
		$world = $this->getWorldConfigName($level);
		if($world === ""){
			return;
		}

		$current = isset($this->worldBehaviorConfig[$behavior]) ? $this->worldBehaviorConfig[$behavior] : $this->normalizeWorldNameList($this->getAdvancedProperty("world." . $behavior, []));
		$worlds = [];
		foreach($current as $entry){
			$entry = trim((string) $entry);
			if($entry !== ""){
				$worlds[$this->normalizeWorldName($entry)] = $entry;
			}
		}

		$normalized = $this->normalizeWorldName($world);
		if($listed){
			$worlds[$normalized] = $world;
		}else{
			unset($worlds[$normalized]);
		}

		$list = array_values($worlds);
		sort($list, SORT_NATURAL | SORT_FLAG_CASE);
		$this->worldBehaviorConfig[$behavior] = $this->normalizeWorldNameList($list);

		if($this->advancedConfig instanceof ConfigGroup){
			$this->advancedConfig->setNested("world." . $behavior, $list);
			$this->saveAdvancedConfig();
		}
	}

	/**
	 * 保存 world 规则。拆分配置后 world.* 属于 world.yml，只重写该文件并保留其中的注释。
	 */
	private function saveAdvancedConfig() : void{
		if($this->advancedConfig instanceof ConfigGroup){
			$worldConfig = $this->advancedConfig->getOwnerConfig("world");
			if($worldConfig === null){
				$this->advancedConfig->save(false);

				return;
			}
			$path = $this->getConfigFile("world.yml");
			$this->saveCoreConfigPreservingComments($worldConfig, $path);

			return;
		}
		if($this->advancedConfig instanceof Config){
			$path = $this->getConfigFile("genisys.yml");
			$this->saveCoreConfigPreservingComments($this->advancedConfig, $path);
		}
	}

	private function normalizeWorldName($name) : string{
		return strtolower(trim((string) $name));
	}

	public function normalizeWorldNameList($value) : array{
		if(is_string($value)){
			$value = preg_split('/[,;]/', $value);
		}elseif(!is_array($value)){
			$value = [$value];
		}

		$worlds = [];
		foreach($value as $world){
			$world = $this->normalizeWorldName($world);
			if($world !== ""){
				$worlds[$world] = true;
			}
		}

		return array_keys($worlds);
	}

	public function isWorldBehaviorDisabled($level, string $behavior) : bool{
		if(!isset($this->worldBehaviorConfig[$behavior]) or count($this->worldBehaviorConfig[$behavior]) === 0){
			return false;
		}

		$names = [];
		if($level instanceof Level){
			$names[] = $level->getFolderName();
			try{
				$names[] = $level->getName();
			}catch(\Throwable $e){
			}
		}elseif(is_object($level)){
			if(method_exists($level, "getFolderName")){
				$names[] = $level->getFolderName();
			}
			if(method_exists($level, "getName")){
				$names[] = $level->getName();
			}
		}else{
			$names[] = $level;
		}

		foreach($names as $name){
			if(in_array($this->normalizeWorldName($name), $this->worldBehaviorConfig[$behavior], true)){
				return true;
			}
		}

		return false;
	}

	public function isWorldNaturalMobSpawnDisabled($level) : bool{
		$override = $this->getWorldGameruleOverride($level, "doMobSpawning");
		if($override !== null){
			return !$this->getWorldGamerule($level, "doMobSpawning");
		}

		return $this->isWorldBehaviorDisabled($level, "no-natural-mob-spawn");
	}

	public function isWorldMobDeathDropsAndExperienceDisabled($level) : bool{
		$override = $this->getWorldGameruleOverride($level, "doMobLoot");
		if($override !== null){
			return !$this->getWorldGamerule($level, "doMobLoot");
		}

		return $this->isWorldBehaviorDisabled($level, "no-mob-death-drops-and-experience");
	}

	public function isWorldCreeperBlockDamageDisabled($level) : bool{
		$override = $this->getWorldGameruleOverride($level, "mobGriefing");
		if($override !== null){
			return !$this->getWorldGamerule($level, "mobGriefing");
		}

		return $this->isWorldBehaviorDisabled($level, "no-creeper-block-damage");
	}

	public function isWorldTntBlockDamageDisabled($level) : bool{
		$override = $this->getWorldGameruleOverride($level, "tnTExplodes");
		if($override !== null){
			return !$this->getWorldGamerule($level, "tnTExplodes");
		}

		return $this->isWorldBehaviorDisabled($level, "no-tnt-block-damage");
	}

	public function isWorldHungerHealthRegenerationDisabled($level) : bool{
		$override = $this->getWorldGameruleOverride($level, "naturalRegeneration");
		if($override !== null){
			return !$this->getWorldGamerule($level, "naturalRegeneration");
		}

		return $this->isWorldBehaviorDisabled($level, "no-hunger-health-regeneration");
	}

	public function isWorldCropGrowthDisabled($level) : bool{
		$override = $this->getWorldGameruleOverride($level, "randomTickSpeed");
		if($override !== null){
			return $this->getWorldGamerule($level, "randomTickSpeed") <= 0;
		}

		return $this->isWorldBehaviorDisabled($level, "no-crop-growth");
	}

	public function isWorldNonLivingEntityDropsDisabled($level) : bool{
		$override = $this->getWorldGameruleOverride($level, "doEntityDrops");
		if($override !== null){
			return !$this->getWorldGamerule($level, "doEntityDrops");
		}

		return $this->isWorldBehaviorDisabled($level, "no-non-living-entity-drops");
	}

	public function isWorldKeepInventoryEnabled($level) : bool{
		$override = $this->getWorldGameruleOverride($level, "keepInventory");
		if($override !== null){
			return $this->getWorldGamerule($level, "keepInventory");
		}

		return $this->keepInventory or $this->isWorldBehaviorDisabled($level, "keep-inventory");
	}

	public function isWorldKeepExperienceEnabled($level) : bool{
		return $this->keepExperience or $this->isWorldKeepInventoryEnabled($level);
	}

	public function isWorldDaylightCycleDisabled($level) : bool{
		$override = $this->getWorldGameruleOverride($level, "doDaylightCycle");
		if($override !== null){
			return !$this->getWorldGamerule($level, "doDaylightCycle");
		}

		return $this->isWorldBehaviorDisabled($level, "do-daylight-cycle");
	}

	private function writeAdvancedConfigDataPreservingComments(string $content, array $data) : string{
		$lineEnding = strpos($content, "\r\n") !== false ? "\r\n" : "\n";
		$hasTrailingNewline = preg_match('/(\r\n|\n|\r)$/', $content) === 1;
		$lines = preg_split('/\r\n|\n|\r/', $content);
		if($hasTrailingNewline and end($lines) === ""){
			array_pop($lines);
		}

		$output = [];
		$pathStack = [];
		$seenPaths = [];
		$count = count($lines);
		for($i = 0; $i < $count; ++$i){
			$line = $lines[$i];
			if(preg_match('/^(\s*)([A-Za-z0-9_-]+)\s*:\s*(.*)$/', $line, $matches) !== 1){
				$output[] = $line;
				continue;
			}

			$indent = strlen($matches[1]);
			while(count($pathStack) > 0 and $pathStack[count($pathStack) - 1]["indent"] >= $indent){
				$entry = array_pop($pathStack);
				$this->appendMissingAdvancedConfigYamlChildren($output, $data, $entry["path"], $entry["indent"] + 1, $seenPaths);
			}

			$key = $matches[2];
			$path = [];
			foreach($pathStack as $entry){
				$path[] = $entry["key"];
			}
			$parentPath = $path;
			$path[] = $key;
			$seenPaths[$this->getAdvancedConfigPathKey($parentPath)][$key] = true;

			$found = false;
			$value = $this->getAdvancedConfigDataPath($data, $path, $found);
			$inlineValue = trim($matches[3]);
			if($found and (!is_array($value) or $inlineValue !== "")){
				foreach($this->emitAdvancedConfigYamlEntry($matches[1], $key, $value) as $emittedLine){
					$output[] = $emittedLine;
				}
				if(is_array($value)){
					$this->skipAdvancedConfigYamlChildren($lines, $i, $indent);
				}
				continue;
			}

			$output[] = $line;
			if($inlineValue === ""){
				$pathStack[] = [
					"indent" => $indent,
					"key" => $key,
					"path" => $path,
				];
			}
		}
		while(count($pathStack) > 0){
			$entry = array_pop($pathStack);
			$this->appendMissingAdvancedConfigYamlChildren($output, $data, $entry["path"], $entry["indent"] + 1, $seenPaths);
		}
		$this->appendMissingAdvancedConfigYamlChildren($output, $data, [], 0, $seenPaths);

		return implode($lineEnding, $output) . ($hasTrailingNewline ? $lineEnding : "");
	}

	private function appendMissingAdvancedConfigYamlChildren(array &$output, array $data, array $path, int $childIndent, array &$seenPaths) : void{
		$found = false;
		$value = $this->getAdvancedConfigDataPath($data, $path, $found);
		if(!$found or !is_array($value) or $this->isAdvancedConfigList($value)){
			return;
		}

		$pathKey = $this->getAdvancedConfigPathKey($path);
		$seen = isset($seenPaths[$pathKey]) ? $seenPaths[$pathKey] : [];
		foreach($value as $key => $childValue){
			if(isset($seen[$key])){
				continue;
			}
			foreach($this->emitAdvancedConfigYamlEntry(str_repeat(" ", $childIndent), (string) $key, $childValue) as $childLine){
				$output[] = $childLine;
			}
			$seenPaths[$pathKey][$key] = true;
		}
	}

	private function getAdvancedConfigPathKey(array $path) : string{
		return implode("\0", $path);
	}

	private function getAdvancedConfigDataPath(array $data, array $path, bool &$found){
		$current = $data;
		foreach($path as $key){
			if(!is_array($current) or !array_key_exists($key, $current)){
				$found = false;
				return null;
			}
			$current = $current[$key];
		}

		$found = true;
		return $current;
	}

	private function skipAdvancedConfigYamlChildren(array $lines, int &$index, int $indent) : void{
		$count = count($lines);
		while($index + 1 < $count){
			$nextLine = $lines[$index + 1];
			if(trim($nextLine) === ""){
				break;
			}
			$nextIndent = strlen($nextLine) - strlen(ltrim($nextLine, " \t"));
			if($nextIndent <= $indent){
				break;
			}
			++$index;
		}
	}

	private function emitAdvancedConfigYamlEntry(string $indent, string $key, $value) : array{
		if(!is_array($value)){
			return [$indent . $key . ": " . $this->formatAdvancedConfigYamlScalar($value)];
		}

		if(count($value) === 0){
			return [$indent . $key . ": []"];
		}

		$lines = [$indent . $key . ":"];
		$childIndent = $indent . " ";
		if($this->isAdvancedConfigList($value)){
			foreach($value as $entry){
				if(is_array($entry)){
					$lines[] = $childIndent . "-";
					foreach($entry as $childKey => $childValue){
						foreach($this->emitAdvancedConfigYamlEntry($childIndent . " ", (string) $childKey, $childValue) as $childLine){
							$lines[] = $childLine;
						}
					}
				}else{
					$lines[] = $childIndent . "- " . $this->formatAdvancedConfigYamlScalar($entry);
				}
			}
			return $lines;
		}

		foreach($value as $childKey => $childValue){
			foreach($this->emitAdvancedConfigYamlEntry($childIndent, (string) $childKey, $childValue) as $childLine){
				$lines[] = $childLine;
			}
		}

		return $lines;
	}

	private function isAdvancedConfigList(array $value) : bool{
		return array_keys($value) === range(0, count($value) - 1);
	}

	private function formatAdvancedConfigYamlScalar($value) : string{
		if(is_bool($value)){
			return $value ? "true" : "false";
		}
		if(is_int($value) or is_float($value)){
			return (string) $value;
		}
		if($value === null){
			return "null";
		}

		$value = (string) $value;
		if($value !== "" and preg_match('/^[A-Za-z0-9_.\/-]+$/', $value) === 1 and !is_numeric($value) and !in_array(strtolower($value), ["true", "false", "null", "yes", "no", "on", "off"], true)){
			return $value;
		}

		return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	}


	public function updateQuery(){
		try{
			$this->getPluginManager()->callEvent($this->queryRegenerateTask = new QueryRegenerateEvent($this, 5));
			if($this->queryHandler !== null){
				$this->queryHandler->regenerateInfo();
			}
		}catch(\Throwable $e){
			$this->logger->logException($e);
		}
	}


	/**
	 * Tries to execute a server tick
	 */
	private function tick(){
		$tickTime = microtime(true);
		if(($tickTime - $this->nextTick) < -0.025){ //Allow half a tick of diff
			return false;
		}

		Timings::$serverTickTimer->startTiming();

		++$this->tickCounter;

		$this->checkConsole();

		Timings::$connectionTimer->startTiming();
		$this->network->processInterfaces();

		if($this->rcon !== null){
			$this->rcon->check();
		}

		Timings::$connectionTimer->stopTiming();

		Timings::$schedulerTimer->startTiming();
		$this->scheduler->mainThreadHeartbeat($this->tickCounter);
		Timings::$schedulerTimer->stopTiming();

		$this->checkTickUpdates($this->tickCounter, $tickTime);

		foreach($this->players as $player){
			$player->checkNetwork();
		}

		if(($this->tickCounter & 0b1111) === 0){
			$this->titleTick();
			$this->maxTick = 20;
			$this->maxUse = 0;

			if(($this->tickCounter & 0b111111111) === 0){
				$this->updateQuery();
			}

			$this->getNetwork()->updateName();
		}

		if($this->autoSave and ++$this->autoSaveTicker >= $this->autoSaveTicks){
			$this->autoSaveTicker = 0;
			$this->doAutoSave();
		}

		/*if($this->sendUsageTicker > 0 and --$this->sendUsageTicker === 0){
			$this->sendUsageTicker = 6000;
			$this->sendUsage(SendUsageTask::TYPE_STATUS);
		}*/

		if(($this->tickCounter % 100) === 0){
			foreach($this->levels as $level){
				$level->clearCache();
			}

			//WEAK-003: use configurable threshold instead of hard-coded 1 (warn before the server is fully stalled)
			if($this->getTicksPerSecondAverage() < $this->tickOverloadThreshold){
				$this->logger->warning($this->getLanguage()->translateString("pocketmine.server.tickOverload"));
			}
		}

		if($this->dispatchSignals and $this->tickCounter % 5 === 0){
			pcntl_signal_dispatch();
		}

		$this->getMemoryManager()->check();

		Timings::$serverTickTimer->stopTiming();

		$now = microtime(true);
		$tick = min(20, 1 / max(0.001, $now - $tickTime));
		$use = min(1, ($now - $tickTime) / 0.05);

		//TimingsHandler::tick($tick <= $this->profilingTickRate);

		if($this->maxTick > $tick){
			$this->maxTick = $tick;
		}

		if($this->maxUse < $use){
			$this->maxUse = $use;
		}

		array_shift($this->tickAverage);
		$this->tickAverage[] = $tick;
		array_shift($this->useAverage);
		$this->useAverage[] = $use;

		if(($this->nextTick - $tickTime) < -1){
			$this->nextTick = $tickTime;
		}else{
			$this->nextTick += 0.05;
		}

		return true;
	}

	private function registerEntities(){
		Entity::registerEntity(Arrow::class);
		Entity::registerEntity(Fireball::class);
		Entity::registerEntity(SmallFireball::class);
		Entity::registerEntity(DroppedItem::class);
		Entity::registerEntity(FallingSand::class);
		Entity::registerEntity(PrimedTNT::class);
		Entity::registerEntity(Snowball::class);
		Entity::registerEntity(Villager::class);
		Entity::registerEntity(Zombie::class);
		Entity::registerEntity(Squid::class);
		Entity::registerEntity(Chicken::class);
		Entity::registerEntity(Cow::class);
		Entity::registerEntity(Pig::class);
		Entity::registerEntity(Sheep::class);
		Entity::registerEntity(Wolf::class);
		Entity::registerEntity(Mooshroom::class);
		Entity::registerEntity(Horse::class);
		Entity::registerEntity(Creeper::class);
		Entity::registerEntity(Skeleton::class);
		Entity::registerEntity(Spider::class);
		Entity::registerEntity(PigZombie::class);
		Entity::registerEntity(Slime::class);
		Entity::registerEntity(Enderman::class);
		Entity::registerEntity(Silverfish::class);
		Entity::registerEntity(CaveSpider::class);
		Entity::registerEntity(Ghast::class);
		Entity::registerEntity(LavaSlime::class);
		Entity::registerEntity(Bat::class);
		Entity::registerEntity(Blaze::class);
		Entity::registerEntity(Ocelot::class);
		Entity::registerEntity(SnowGolem::class);
		Entity::registerEntity(IronGolem::class);
		Entity::registerEntity(Lightning::class);
		Entity::registerEntity(XPOrb::class);
		Entity::registerEntity(ThrownExpBottle::class);
		Entity::registerEntity(Boat::class);
		Entity::registerEntity(Minecart::class);
		Entity::registerEntity(ThrownPotion::class);
		Entity::registerEntity(Painting::class);
		Entity::registerEntity(FishingHook::class);
		Entity::registerEntity(Egg::class);
		Entity::registerEntity(ZombieVillager::class);
		Entity::registerEntity(Husk::class);
		Entity::registerEntity(Stray::class);
		Entity::registerEntity(Rabbit::class);
		Entity::registerEntity(MinecartChest::class);
		Entity::registerEntity(MinecartHopper::class);
		Entity::registerEntity(MinecartTNT::class);

		//B2: 拴绳结实体, 由 Lead 在栅栏上创建
		Entity::registerEntity(LeashKnot::class);
		//结构补全(B4)/自然刷怪(B3)会用到女巫, 必须注册才能创建
		Entity::registerEntity(Witch::class);

		Entity::registerEntity(Human::class, true);
	}

	private function registerTiles(){
		Tile::registerTile(BrewingStand::class);
		Tile::registerTile(Chest::class);
		Tile::registerTile(Comparator::class);
		Tile::registerTile(Furnace::class);
		Tile::registerTile(Sign::class);
		Tile::registerTile(EnchantTable::class);
		Tile::registerTile(FlowerPot::class);
		Tile::registerTile(Skull::class);
		Tile::registerTile(MobSpawner::class);
		Tile::registerTile(Hopper::class);
		Tile::registerTile(ItemFrame::class);
		Tile::registerTile(Dispenser::class);
		Tile::registerTile(Dropper::class);
		Tile::registerTile(DLDetector::class);
		Tile::registerTile(Cauldron::class);
		Tile::registerTile(PistonArm::class);
	}

}
