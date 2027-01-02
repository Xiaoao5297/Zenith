<?php

/**
 * 世界交互与状态变化功能测试（不启动服务端）。
 *
 * 使用真实 Level + 临时 Anvil 世界目录验证：
 *  - 跨区块边界放置/破坏、光照与红石邻居更新；
 *  - 方块光曼哈顿衰减、遮挡与移除，天空光队列与高度图；
 *  - 水跨区块流动、固体阻挡与岩浆遇水硬化；
 *  - 沙子/砾石重力方块下落、落地与不重复生成；
 *  - 拉杆 -> 红石线 -> 红石灯的供电与断电链路；
 *  - 下界传送门框架创建、无效框架拒绝、传送门查找与维度换算；
 *  - 区块卸载/重载与全新 Level 重开后的方块、光照、红石与 Tile 状态保持。
 */

use pocketmine\block\Block;
use pocketmine\entity\Entity;
use pocketmine\entity\FallingSand;
use pocketmine\event\Timings;
use pocketmine\event\TimingsHandler;
use pocketmine\inventory\InventoryType;
use pocketmine\item\Item;
use pocketmine\level\format\anvil\Anvil;
use pocketmine\level\format\mcregion\McRegion;
use pocketmine\level\Level;
use pocketmine\level\Position;
use pocketmine\math\Vector3;
use pocketmine\plugin\PluginManager;
use pocketmine\Server;
use pocketmine\tile\Chest as TileChest;
use pocketmine\tile\Tile;
use pocketmine\utils\NetherPortalHelper;

$srcDir = dirname(__DIR__) . "/src";
spl_autoload_register(function($class) use ($srcDir){
	if(strpos($class, "pocketmine\\") !== 0 and strpos($class, "raklib\\") !== 0){
		return;
	}
	$path = $srcDir . "/" . str_replace("\\", "/", $class) . ".php";
	if(is_file($path)){
		require_once $path;
	}
});

class FunctionalWorldInteractionLogger{

	/** @var string[] */
	public $messages = [];

	public function info($message){
	}

	public function warning($message){
		$this->messages[] = (string) $message;
	}

	public function error($message){
		$this->messages[] = (string) $message;
	}

	public function critical($message){
		$this->messages[] = (string) $message;
	}

	public function logException($exception){
		$this->messages[] = get_class($exception) . ": " . $exception->getMessage();
	}
}

class FunctionalWorldInteractionLanguage{

	public function translateString($message, array $params = []) : string{
		return (string) $message;
	}
}

class FunctionalWorldInteractionPluginManager{

	public function callEvent($event){
		return $event;
	}
}

class FunctionalWorldInteractionScheduler{

	public function getAsyncTaskPoolSize(){
		return 0;
	}

	public function scheduleAsyncTask($task){
	}

	public function scheduleAsyncTaskToWorker($task, $worker){
	}
}

class FunctionalWorldInteractionServer extends Server{

	/** @var FunctionalWorldInteractionLogger */
	public $logger;

	/** @var FunctionalWorldInteractionLanguage */
	public $language;

	/** @var FunctionalWorldInteractionPluginManager */
	public $pluginManager;

	/** @var FunctionalWorldInteractionScheduler */
	public $scheduler;

	/** @var int */
	public $tick = 100;

	/** @var Level[] */
	public $levels = [];

	/** @var Level|null */
	public $defaultLevel = null;

	/** @var bool */
	public $savesEnabled = false;

	/** @var array */
	public $properties = [];

	public function __construct(array $properties = [], bool $savesEnabled = false){
		$this->logger = new FunctionalWorldInteractionLogger();
		$this->language = new FunctionalWorldInteractionLanguage();
		$this->pluginManager = new FunctionalWorldInteractionPluginManager();
		$this->scheduler = new FunctionalWorldInteractionScheduler();
		$this->properties = $properties;
		$this->savesEnabled = $savesEnabled;
		$this->weatherEnabled = false;
		$this->netherEnabled = true;
		$this->netherName = "nether";
		$this->netherLevel = null;
		$this->redstoneEnabled = true;
		$this->allowFrequencyPulse = false;
		$this->pulseFrequency = 20;
		$this->asyncChunkRequest = false;
		$this->expEnabled = false;
	}

	public function getAutoSave(){
		return $this->savesEnabled;
	}

	public function getLogger(){
		return $this->logger;
	}

	public function getLanguage(){
		return $this->language;
	}

	public function getPluginManager(){
		return $this->pluginManager;
	}

	public function getScheduler(){
		return $this->scheduler;
	}

	public function getViewDistance(){
		return 4;
	}

	public function getProperty($variable, $defaultValue = null){
		return array_key_exists($variable, $this->properties) ? $this->properties[$variable] : $defaultValue;
	}

	public function getAdvancedProperty($variable, $defaultValue = null, $cfg = null){
		return array_key_exists($variable, $this->properties) ? $this->properties[$variable] : $defaultValue;
	}

	public function getTick(){
		return $this->tick;
	}

	public function getSpawnRadius(){
		return -1;
	}

	public function getDefaultLevel(){
		return $this->defaultLevel;
	}

	public function getLevelByName($name){
		return isset($this->levels[$name]) ? $this->levels[$name] : null;
	}

	public function getAntiCheat(){
		return null;
	}

	public function isWorldNaturalMobSpawnDisabled($level) : bool{
		return false;
	}

	public function isWorldCropGrowthDisabled($level) : bool{
		return false;
	}
}

class FunctionalWorldInteractionTest{

	/** @var int */
	private static $worldCounter = 0;

	/** @var string[] */
	private static $levelPaths = [];

	/** @var Level[] */
	private static $createdLevels = [];

	public static function run() : array{
		if(!defined("ENDIANNESS")){
			define("ENDIANNESS", pack("S", 1) === "\x01\x00" ? \pocketmine\utils\Binary::LITTLE_ENDIAN : \pocketmine\utils\Binary::BIG_ENDIAN);
		}
		Block::init();
		Item::init();
		InventoryType::init();

		// 注册表和静态计数器是进程级状态：先快照，结束时在 finally 中完整还原，避免污染后续测试。
		$entityKnown = self::snapshotStatic(Entity::class, "knownEntities");
		$entityShort = self::snapshotStatic(Entity::class, "shortNames");
		$tileKnown = self::snapshotStatic(Tile::class, "knownTiles");
		$tileShort = self::snapshotStatic(Tile::class, "shortNames");
		$entityCount = Entity::$entityCount;
		$tileCount = Tile::$tileCount;
		$levelIdCounter = self::snapshotStatic(Level::class, "levelIdCounter");
		$chunkLoaderCounter = self::snapshotStatic(Level::class, "chunkLoaderCounter");

		try{
			Entity::registerEntity(FallingSand::class);
			Tile::registerTile(TileChest::class);

			$baseDir = sys_get_temp_dir() . "/zenith-functional-world-" . uniqid("", true) . "/";
			if(!is_dir($baseDir) and !mkdir($baseDir, 0777, true) and !is_dir($baseDir)){
				return [["temp_dir_created", false, "could not create " . $baseDir]];
			}

			$timings = self::installTimings();
			self::$createdLevels = [];
			$results = [];
			try{
				$cases = [
					"crossChunkBoundaryUpdates",
					"blockLightPropagation",
					"skyLightAndHeightMap",
					"fluidFlowAndLavaReaction",
					"gravityBlockFallsAndStops",
					"redstoneWireLampChain",
					"netherPortalFrameAndDimensionLink",
					"chunkUnloadReloadPersistsState"
				];
				foreach($cases as $case){
					try{
						$caseResults = call_user_func([self::class, $case], $baseDir);
						foreach($caseResults as $result){
							$results[] = $result;
						}
					}catch(\Throwable $e){
						$results[] = [self::caseName($case), false, get_class($e) . ": " . $e->getMessage()];
					}
				}
			}finally{
				self::closeLevels(self::$createdLevels);
				self::$createdLevels = [];
				self::restoreTimings($timings);
				self::removeDirectory($baseDir);
			}
			return $results;
		}finally{
			self::restoreStatic(Entity::class, "knownEntities", $entityKnown);
			self::restoreStatic(Entity::class, "shortNames", $entityShort);
			self::restoreStatic(Tile::class, "knownTiles", $tileKnown);
			self::restoreStatic(Tile::class, "shortNames", $tileShort);
			Entity::$entityCount = $entityCount;
			Tile::$tileCount = $tileCount;
			self::restoreStatic(Level::class, "levelIdCounter", $levelIdCounter);
			self::restoreStatic(Level::class, "chunkLoaderCounter", $chunkLoaderCounter);
		}
	}

	private static function caseName(string $method) : string{
		$map = [
			"crossChunkBoundaryUpdates" => "cross_chunk_boundary_updates",
			"blockLightPropagation" => "block_light_propagation",
			"skyLightAndHeightMap" => "sky_light_and_height_map",
			"fluidFlowAndLavaReaction" => "fluid_flow_and_lava_reaction",
			"gravityBlockFallsAndStops" => "gravity_block_falls_and_stops",
			"redstoneWireLampChain" => "redstone_wire_lamp_chain",
			"netherPortalFrameAndDimensionLink" => "nether_portal_frame_and_dimension_link",
			"chunkUnloadReloadPersistsState" => "chunk_unload_reload_persists_state"
		];
		return isset($map[$method]) ? $map[$method] : $method;
	}

	private static function installTimings() : array{
		$state = [
			"useTimings" => PluginManager::$useTimings,
			"timerEntityBaseTick" => Timings::$timerEntityBaseTick,
			"entityMoveTimer" => Timings::$entityMoveTimer,
			"tickEntityTimer" => Timings::$tickEntityTimer,
			"tickTileEntityTimer" => Timings::$tickTileEntityTimer
		];
		PluginManager::$useTimings = false;
		if(Timings::$timerEntityBaseTick === null){
			Timings::$timerEntityBaseTick = new TimingsHandler("FunctionalWorldInteraction entityBaseTick");
		}
		if(Timings::$entityMoveTimer === null){
			Timings::$entityMoveTimer = new TimingsHandler("FunctionalWorldInteraction entityMove");
		}
		if(Timings::$tickEntityTimer === null){
			Timings::$tickEntityTimer = new TimingsHandler("FunctionalWorldInteraction tickEntity");
		}
		if(Timings::$tickTileEntityTimer === null){
			Timings::$tickTileEntityTimer = new TimingsHandler("FunctionalWorldInteraction tickTile");
		}
		return $state;
	}

	private static function restoreTimings(array $state){
		PluginManager::$useTimings = $state["useTimings"];
		Timings::$timerEntityBaseTick = $state["timerEntityBaseTick"];
		Timings::$entityMoveTimer = $state["entityMoveTimer"];
		Timings::$tickEntityTimer = $state["tickEntityTimer"];
		Timings::$tickTileEntityTimer = $state["tickTileEntityTimer"];
	}

	private static function snapshotStatic(string $class, string $property){
		$ref = new ReflectionProperty($class, $property);
		$ref->setAccessible(true);
		return $ref->getValue();
	}

	private static function restoreStatic(string $class, string $property, $value){
		$ref = new ReflectionProperty($class, $property);
		$ref->setAccessible(true);
		$ref->setValue(null, $value);
	}

	/**
	 * @param string $baseDir
	 * @param FunctionalWorldInteractionServer|null $server
	 * @param int $dimension
	 *
	 * @return Level
	 */
	private static function createLevel(string $baseDir, string $name, FunctionalWorldInteractionServer $server = null, int $dimension = 0) : Level{
		if($server === null){
			$server = new FunctionalWorldInteractionServer();
		}
		if($dimension === 1){
			$server->netherName = $name;
		}
		$path = rtrim($baseDir, "/\\") . "/" . $name . "-" . (++self::$worldCounter) . "/";
		if(!is_dir($path) and !mkdir($path, 0777, true) and !is_dir($path)){
			throw new \RuntimeException("Could not create world directory " . $path);
		}
		McRegion::generate($path, $name, 1234, "VoidGS");
		$level = new Level($server, $name, $path, Anvil::class);
		$level->setDimension($dimension);
		$server->levels[$name] = $level;
		if($dimension === 1){
			$server->netherLevel = $level;
		}elseif($server->defaultLevel === null){
			$server->defaultLevel = $level;
		}
		self::$levelPaths[spl_object_hash($level)] = $path;
		self::$createdLevels[] = $level;
		return $level;
	}

	private static function openLevel(string $path, string $name, FunctionalWorldInteractionServer $server) : Level{
		$level = new Level($server, $name, $path, Anvil::class);
		$server->levels[$name] = $level;
		if($server->defaultLevel === null){
			$server->defaultLevel = $level;
		}
		self::$levelPaths[spl_object_hash($level)] = $path;
		self::$createdLevels[] = $level;
		return $level;
	}

	private static function closeLevels(array $levels){
		foreach($levels as $level){
			try{
				$level->close();
			}catch(\Throwable $e){
			}
		}
	}

	private static function removeDirectory(string $dir){
		if(!is_dir($dir)){
			return;
		}
		$items = @scandir($dir);
		if($items === false){
			return;
		}
		foreach($items as $item){
			if($item === "." or $item === ".."){
				continue;
			}
			$path = $dir . DIRECTORY_SEPARATOR . $item;
			if(is_dir($path) and !is_link($path)){
				self::removeDirectory($path);
			}else{
				@unlink($path);
			}
		}
		@rmdir($dir);
	}

	private static function clearSkyLight($chunk){
		for($y = 0; $y < 128; ++$y){
			for($z = 0; $z < 16; ++$z){
				for($x = 0; $x < 16; ++$x){
					$chunk->setBlockSkyLight($x, $y, $z, 0);
				}
			}
		}
	}

	private static function buildPortalFrame(Level $level, int $minX, int $baseY, int $z, int $innerWidth, int $innerHeight, bool $fillFire) : void{
		$maxX = $minX + $innerWidth + 1;
		for($x = $minX; $x <= $maxX; ++$x){
			$level->setBlock(new Vector3($x, $baseY, $z), Block::get(Block::OBSIDIAN), false, false);
			$level->setBlock(new Vector3($x, $baseY + $innerHeight + 1, $z), Block::get(Block::OBSIDIAN), false, false);
		}
		for($y = $baseY + 1; $y <= $baseY + $innerHeight; ++$y){
			$level->setBlock(new Vector3($minX, $y, $z), Block::get(Block::OBSIDIAN), false, false);
			$level->setBlock(new Vector3($maxX, $y, $z), Block::get(Block::OBSIDIAN), false, false);
		}
		if($fillFire){
			$level->setBlock(new Vector3($minX + 1, $baseY + 1, $z), Block::get(Block::FIRE), false, false);
		}
	}

	private static function crossChunkBoundaryUpdates(string $baseDir) : array{
		$out = [];
		$level = self::createLevel($baseDir, "boundary");
		$chunk0 = $level->getChunk(0, 0, true);
		$chunk1 = $level->getChunk(1, 0, true);
		$chunk01 = $level->getChunk(0, 1, true);
		$chunk11 = $level->getChunk(1, 1, true);

		$level->setBlock(new Vector3(16, 64, 8), Block::get(Block::WOOL, 7), false, false);
		$level->setBlock(new Vector3(8, 64, 16), Block::get(Block::STONE), false, false);
		$stored = $chunk1->getBlockId(0, 64, 8) === Block::WOOL
			&& $chunk1->getBlockData(0, 64, 8) === 7
			&& $chunk01->getBlockId(8, 64, 0) === Block::STONE
			&& $level->getBlock(new Vector3(16, 64, 8))->getId() === Block::WOOL
			&& $level->getBlock(new Vector3(16, 64, 8))->getDamage() === 7;
		$level->setBlock(new Vector3(16, 64, 8), Block::get(Block::AIR), false, false);
		$level->setBlock(new Vector3(8, 64, 16), Block::get(Block::AIR), false, false);
		$cleared = $chunk1->getBlockId(0, 64, 8) === Block::AIR
			&& $chunk01->getBlockId(8, 64, 0) === Block::AIR
			&& $level->getBlock(new Vector3(16, 64, 8))->getId() === Block::AIR;
		$out[] = ["cross_chunk_boundary_place_and_break", $stored && $cleared, "x=16/z=16 writes land in neighboring chunks and clearing updates both chunk and block caches"];

		$level->setBlock(new Vector3(15, 64, 15), Block::get(Block::GLOWSTONE), false, false);
		$level->updateBlockLight(15, 64, 15);
		$lightOk = $level->getBlockLightAt(15, 64, 15) === 15
			&& $level->getBlockLightAt(16, 64, 15) === 14
			&& $level->getBlockLightAt(15, 64, 16) === 14
			&& $level->getBlockLightAt(16, 64, 16) === 13
			&& $chunk1->getBlockLight(0, 64, 15) === 14
			&& $chunk01->getBlockLight(15, 64, 0) === 14
			&& $chunk11->getBlockLight(0, 64, 0) === 13;
		$out[] = ["cross_chunk_light_propagation", $lightOk, "glowstone at the chunk corner spreads 15/14/14/13 across all four chunk data arrays"];

		$level->setBlock(new Vector3(16, 63, 5), Block::get(Block::STONE), false, false);
		$level->setBlock(new Vector3(15, 63, 5), Block::get(Block::INACTIVE_REDSTONE_LAMP), false, false);
		$wire = Block::get(Block::REDSTONE_WIRE, 0, new Position(15, 64, 5, $level));
		$wire->place(Item::get(Item::REDSTONE), $wire, $level->getBlock(new Vector3(15, 63, 5)), 1, 0, 0, 0);
		$source = Block::get(Block::REDSTONE_BLOCK, 0, new Position(16, 64, 5, $level));
		$source->place(Item::get(Item::REDSTONE_BLOCK), $source, $level->getBlock(new Vector3(16, 63, 5)), 1, 0, 0, 0);
		$powered = $level->getBlockDataAt(15, 64, 5) > 0 && $level->getBlockIdAt(15, 63, 5) === Block::ACTIVE_REDSTONE_LAMP;
		$level->getBlock(new Vector3(16, 64, 5))->onBreak(Item::get(Item::AIR));
		$unpowered = $level->getBlockIdAt(16, 64, 5) === Block::AIR
			&& $level->getBlockDataAt(15, 64, 5) === 0
			&& $level->getBlockIdAt(15, 63, 5) === Block::INACTIVE_REDSTONE_LAMP;
		$out[] = ["cross_chunk_neighbor_update_redstone", $powered && $unpowered, "source in chunk 1 powers wire+lamp in chunk 0, and breaking it restores both"];

		$dirtyOk = $chunk0->hasChanged() && $chunk1->hasChanged() && $chunk01->hasChanged() && $chunk11->hasChanged();
		$out[] = ["cross_chunk_dirty_markers", $dirtyOk, "writes in all four chunks mark every modified chunk dirty"];

		return $out;
	}

	private static function blockLightPropagation(string $baseDir) : array{
		$out = [];
		$level = self::createLevel($baseDir, "blocklight");
		$level->getChunk(0, 0, true);

		$level->setBlock(new Vector3(5, 64, 5), Block::get(Block::GLOWSTONE), false, false);
		$level->updateBlockLight(5, 64, 5);
		$spreadOk = $level->getBlockLightAt(5, 64, 5) === 15
			&& $level->getBlockLightAt(6, 64, 5) === 14
			&& $level->getBlockLightAt(7, 64, 5) === 13
			&& $level->getBlockLightAt(5, 64, 7) === 13
			&& $level->getBlockLightAt(5, 65, 5) === 14
			&& $level->getBlockLightAt(6, 64, 6) === 13;
		$out[] = ["block_light_manhattan_spread", $spreadOk, "glowstone 15, axis neighbor 14, distance-2 cells 13"];

		$level->setBlock(new Vector3(5, 64, 5), Block::get(Block::AIR), false, false);
		$level->updateBlockLight(5, 64, 5);
		$removedOk = $level->getBlockLightAt(5, 64, 5) === 0
			&& $level->getBlockLightAt(6, 64, 5) === 0
			&& $level->getBlockLightAt(7, 64, 5) === 0
			&& $level->getBlockLightAt(5, 65, 5) === 0;
		$out[] = ["block_light_removal_clears_spread", $removedOk, "replacing the source with air clears propagated block light"];

		$level->setBlock(new Vector3(10, 64, 5), Block::get(Block::AIR), false, false);
		$level->setBlock(new Vector3(9, 64, 5), Block::get(Block::STONE), false, false);
		$level->setBlock(new Vector3(11, 64, 5), Block::get(Block::STONE), false, false);
		$level->setBlock(new Vector3(10, 63, 5), Block::get(Block::STONE), false, false);
		$level->setBlock(new Vector3(10, 65, 5), Block::get(Block::STONE), false, false);
		$level->setBlock(new Vector3(10, 64, 4), Block::get(Block::STONE), false, false);
		$level->setBlock(new Vector3(10, 64, 6), Block::get(Block::STONE), false, false);
		$level->setBlock(new Vector3(8, 64, 5), Block::get(Block::TORCH), false, false);
		$level->updateBlockLight(8, 64, 5);
		$shieldedOk = $level->getBlockLightAt(8, 64, 5) === 15
			&& $level->getBlockLightAt(7, 64, 5) === 14
			&& $level->getBlockLightAt(10, 64, 5) === 0
			&& $level->getBlockLightAt(9, 64, 5) === 14;
		$out[] = ["opaque_blocks_stop_light_spread", $shieldedOk, "torch light reaches the stone face (14) but the sealed air cell behind it stays dark"];

		return $out;
	}

	private static function skyLightAndHeightMap(string $baseDir) : array{
		$out = [];
		$server = new FunctionalWorldInteractionServer(["chunk-ticking.light-updates" => true]);
		$level = self::createLevel($baseDir, "skylight", $server);
		$chunk = $level->getChunk(0, 0, true);
		self::clearSkyLight($chunk);

		$level->setBlock(new Vector3(2, 64, 2), Block::get(Block::STONE), false, false);
		$level->setBlock(new Vector3(6, 64, 2), Block::get(Block::GLASS), false, false);
		$level->updateBlockSkyLight(2, 64, 2);
		$level->updateBlockSkyLight(6, 64, 2);
		$queuedOk = $level->getBlockSkyLightAt(2, 65, 2) === 0 && $level->getBlockSkyLightAt(6, 64, 2) === 0;
		$level->executeQueuedLightUpdates();
		$out[] = ["sky_light_updates_are_queued", $queuedOk, "column recomputation stays queued until executeQueuedLightUpdates()"];

		$skyOk = $level->getBlockSkyLightAt(2, 64, 2) === 0
			&& $level->getBlockSkyLightAt(2, 65, 2) === 15
			&& $level->getBlockSkyLightAt(6, 64, 2) === 14
			&& $level->getBlockSkyLightAt(6, 63, 2) === 14
			&& $level->getBlockSkyLightAt(6, 65, 2) === 15;
		$out[] = ["sky_light_opaque_vs_transparent", $skyOk, "stone zeroes skylight, glass attenuates to 14 and keeps 14 in the column below"];

		$chunk->recalculateHeightMap();
		$heightBefore = $chunk->getHeightMap(2, 2) === 64
			&& $chunk->getHeightMap(6, 2) === 64
			&& $level->getHighestBlockAt(2, 2) === 64;
		$level->setBlock(new Vector3(2, 70, 2), Block::get(Block::STONE), false, false);
		$chunk->recalculateHeightMap();
		$heightAfter = $chunk->getHeightMap(2, 2) === 70
			&& $level->getHighestBlockAt(2, 2) === 70
			&& $chunk->getHeightMap(6, 2) === 64;
		$out[] = ["height_map_tracks_transparent_and_opaque_columns", $heightBefore && $heightAfter, "opaque and transparent blocks raise height map, adding a higher block updates it to 70"];

		return $out;
	}

	private static function fluidFlowAndLavaReaction(string $baseDir) : array{
		$out = [];
		$level = self::createLevel($baseDir, "fluid");
		$level->getChunk(0, 0, true);
		$level->getChunk(1, 0, true);

		for($x = 12; $x <= 19; ++$x){
			for($z = 0; $z <= 2; ++$z){
				$level->setBlock(new Vector3($x, 63, $z), Block::get(Block::STONE), false, false);
			}
			$level->setBlock(new Vector3($x, 64, 0), Block::get(Block::STONE), false, false);
			$level->setBlock(new Vector3($x, 64, 2), Block::get(Block::STONE), false, false);
		}
		$level->setBlock(new Vector3(12, 64, 1), Block::get(Block::STONE), false, false);
		$level->setBlock(new Vector3(17, 64, 1), Block::get(Block::STONE), false, false);

		$water = Block::get(Block::WATER, 0, new Position(13, 64, 1, $level));
		$water->place(Item::get(Item::WATER), $water, $level->getBlock(new Vector3(13, 63, 1)), 1, 0, 0, 0);
		$level->getBlock(new Vector3(13, 64, 1))->onUpdate(Level::BLOCK_UPDATE_SCHEDULED);
		foreach([14, 15, 16] as $x){
			$level->getBlock(new Vector3($x, 64, 1))->onUpdate(Level::BLOCK_UPDATE_SCHEDULED);
		}
		$flowOk = $level->getBlockIdAt(13, 64, 1) === Block::WATER
			&& $level->getBlockDataAt(13, 64, 1) === 0
			&& $level->getBlockIdAt(14, 64, 1) === Block::WATER
			&& $level->getBlockDataAt(14, 64, 1) === 1
			&& $level->getBlockIdAt(15, 64, 1) === Block::WATER
			&& $level->getBlockDataAt(15, 64, 1) === 2
			&& $level->getBlockIdAt(16, 64, 1) === Block::WATER
			&& $level->getBlockDataAt(16, 64, 1) === 3
			&& $level->getBlockIdAt(17, 64, 1) === Block::STONE
			&& $level->getBlockIdAt(18, 64, 1) === Block::AIR;
		$out[] = ["water_spreads_across_chunk_boundary_and_stops_at_solid", $flowOk, "source meta 0 spreads 1/2/3 into chunk 1 and stops at the x=17 stone barrier"];

		$level->setBlock(new Vector3(20, 63, 1), Block::get(Block::STONE), false, false);
		$level->setBlock(new Vector3(21, 63, 1), Block::get(Block::STONE), false, false);
		$level->setBlock(new Vector3(20, 64, 1), Block::get(Block::LAVA, 0), false, false);
		$level->setBlock(new Vector3(21, 64, 1), Block::get(Block::WATER, 0), false, false);
		$level->getBlock(new Vector3(20, 64, 1))->onUpdate(Level::BLOCK_UPDATE_NORMAL);
		$obsidianOk = $level->getBlockIdAt(20, 64, 1) === Block::OBSIDIAN && $level->getBlockIdAt(21, 64, 1) === Block::WATER;
		$out[] = ["lava_source_touching_water_hardens_to_obsidian", $obsidianOk, "lava source meta 0 adjacent to water becomes obsidian"];

		$level->setBlock(new Vector3(24, 63, 1), Block::get(Block::STONE), false, false);
		$level->setBlock(new Vector3(25, 63, 1), Block::get(Block::STONE), false, false);
		$level->setBlock(new Vector3(24, 64, 1), Block::get(Block::LAVA, 4), false, false);
		$level->setBlock(new Vector3(25, 64, 1), Block::get(Block::WATER, 0), false, false);
		$level->getBlock(new Vector3(24, 64, 1))->onUpdate(Level::BLOCK_UPDATE_NORMAL);
		$cobbleOk = $level->getBlockIdAt(24, 64, 1) === Block::COBBLESTONE;
		$out[] = ["flowing_lava_touching_water_hardens_to_cobblestone", $cobbleOk, "flowing lava meta 4 adjacent to water becomes cobblestone"];

		return $out;
	}

	private static function gravityBlockFallsAndStops(string $baseDir) : array{
		$out = [];
		$level = self::createLevel($baseDir, "gravity");
		$level->getChunk(0, 0, true);
		$server = $level->getServer();
		$server->tick = 100;

		$level->setBlock(new Vector3(7, 60, 3), Block::get(Block::STONE), false, false);
		$level->setBlock(new Vector3(7, 61, 3), Block::get(Block::SAND), false, true);
		$supportedOk = $level->getBlockIdAt(7, 61, 3) === Block::SAND && count($level->getEntities()) === 0;
		$out[] = ["sand_on_solid_support_does_not_fall", $supportedOk, "sand placed directly on stone stays put and spawns no entity"];

		$level->setBlock(new Vector3(3, 60, 3), Block::get(Block::STONE), false, false);
		$level->setBlock(new Vector3(3, 70, 3), Block::get(Block::SAND), false, false);
		$level->getBlock(new Vector3(3, 70, 3))->onUpdate(Level::BLOCK_UPDATE_NORMAL);
		$level->setBlock(new Vector3(5, 60, 3), Block::get(Block::STONE), false, false);
		$level->setBlock(new Vector3(5, 68, 3), Block::get(Block::GRAVEL), false, false);
		$level->getBlock(new Vector3(5, 68, 3))->onUpdate(Level::BLOCK_UPDATE_NORMAL);
		$entityCount = count($level->getEntities());
		$blockIds = [];
		foreach($level->getEntities() as $entity){
			if($entity instanceof FallingSand){
				$blockIds[] = $entity->getBlock();
			}
		}
		sort($blockIds);
		$entitiesOk = $entityCount === 2 && $blockIds === [Block::SAND, Block::GRAVEL];
		$out[] = ["sand_and_gravel_spawn_falling_entities", $entitiesOk, "one FallingSand per unsupported column, TileID values " . implode("/", $blockIds)];

		$tick = $server->tick + 1;
		while(count($level->getEntities()) > 0 and $tick < 400){
			$server->tick = $tick;
			foreach($level->getEntities() as $entity){
				$entity->onUpdate($tick);
			}
			++$tick;
		}
		$sandCount = 0;
		$sandY = -1;
		$gravelCount = 0;
		$gravelY = -1;
		for($y = 0; $y < 128; ++$y){
			if($level->getBlockIdAt(3, $y, 3) === Block::SAND){
				++$sandCount;
				$sandY = $y;
			}
			if($level->getBlockIdAt(5, $y, 3) === Block::GRAVEL){
				++$gravelCount;
				$gravelY = $y;
			}
		}
		$landedOk = $sandCount === 1 and $sandY === 61
			and $gravelCount === 1 and $gravelY === 61
			and $level->getBlockIdAt(3, 70, 3) === Block::AIR
			and $level->getBlockIdAt(5, 68, 3) === Block::AIR
			and count($level->getEntities()) === 0;
		$out[] = ["falling_blocks_land_on_first_solid_support_without_duplicating", $landedOk, "sand y=$sandY(x$sandCount), gravel y=$gravelY(x$gravelCount), origin columns cleared"];

		return $out;
	}

	private static function redstoneWireLampChain(string $baseDir) : array{
		$out = [];
		$level = self::createLevel($baseDir, "redstone");
		$level->getChunk(0, 0, true);
		$level->setBlock(new Vector3(3, 63, 10), Block::get(Block::INACTIVE_REDSTONE_LAMP), false, false);
		$level->setBlock(new Vector3(2, 63, 10), Block::get(Block::STONE), false, false);
		$wire = Block::get(Block::REDSTONE_WIRE, 0, new Position(3, 64, 10, $level));
		$wire->place(Item::get(Item::REDSTONE), $wire, $level->getBlock(new Vector3(3, 63, 10)), 1, 0, 0, 0);
		$lever = Block::get(Block::LEVER, 0, new Position(2, 64, 10, $level));
		$lever->place(Item::get(Item::LEVER), $lever, $level->getBlock(new Vector3(2, 63, 10)), 1, 0, 0, 0);
		$initialOk = $level->getBlockIdAt(2, 64, 10) === Block::LEVER
			&& ($level->getBlockDataAt(2, 64, 10) & 0x08) === 0
			&& $level->getBlockIdAt(3, 64, 10) === Block::REDSTONE_WIRE
			&& $level->getBlockDataAt(3, 64, 10) === 0
			&& $level->getBlockIdAt(3, 63, 10) === Block::INACTIVE_REDSTONE_LAMP;
		$out[] = ["redstone_chain_initial_unpowered", $initialOk, "lever off, wire strength 0, lamp inactive"];

		$level->getBlock(new Vector3(2, 64, 10))->onActivate(Item::get(Item::AIR));
		$onOk = ($level->getBlockDataAt(2, 64, 10) & 0x08) === 0x08
			&& $level->getBlockDataAt(3, 64, 10) === 15
			&& $level->getBlockIdAt(3, 63, 10) === Block::ACTIVE_REDSTONE_LAMP;
		$out[] = ["redstone_chain_lever_powers_wire_and_lamp", $onOk, "lever on drives wire strength 15 and turns the lamp active"];

		$level->getBlock(new Vector3(2, 64, 10))->onActivate(Item::get(Item::AIR));
		$offOk = ($level->getBlockDataAt(2, 64, 10) & 0x08) === 0
			&& $level->getBlockDataAt(3, 64, 10) === 0
			&& $level->getBlockIdAt(3, 63, 10) === Block::INACTIVE_REDSTONE_LAMP;
		$out[] = ["redstone_chain_lever_off_restores_lamp", $offOk, "second lever toggle removes wire power and restores the inactive lamp"];

		return $out;
	}

	private static function netherPortalFrameAndDimensionLink(string $baseDir) : array{
		$out = [];
		$server = new FunctionalWorldInteractionServer();
		$overworld = self::createLevel($baseDir, "portal-world", $server, 0);
		$nether = self::createLevel($baseDir, "portal-nether", $server, 1);
		$overworld->getChunk(0, 0, true);

		self::buildPortalFrame($overworld, 0, 63, 5, 2, 3, true);
		$created = NetherPortalHelper::createPortal($overworld, $overworld->getBlock(new Vector3(1, 64, 5)));
		$portalCells = 0;
		for($x = 1; $x <= 2; ++$x){
			for($y = 64; $y <= 66; ++$y){
				if($overworld->getBlockIdAt($x, $y, 5) === Block::PORTAL){
					++$portalCells;
				}
			}
		}
		$frameOk = $overworld->getBlockIdAt(0, 64, 5) === Block::OBSIDIAN
			&& $overworld->getBlockIdAt(3, 66, 5) === Block::OBSIDIAN
			&& $overworld->getBlockIdAt(1, 67, 5) === Block::OBSIDIAN
			&& $overworld->getBlockIdAt(1, 63, 5) === Block::OBSIDIAN;
		$out[] = ["nether_portal_frame_detection_and_fill", $created && $portalCells === 6 && $frameOk, "2x3 interior filled with $portalCells portal blocks and frame stays obsidian"];

		self::buildPortalFrame($overworld, 8, 63, 5, 1, 3, true);
		$invalid = NetherPortalHelper::createPortal($overworld, $overworld->getBlock(new Vector3(9, 64, 5)));
		$invalidOk = !$invalid
			&& $overworld->getBlockIdAt(9, 64, 5) === Block::FIRE
			&& $overworld->getBlockIdAt(9, 65, 5) === Block::AIR;
		$out[] = ["nether_portal_invalid_frame_rejected", $invalidOk, "1x3 interior is rejected and the fire block is left untouched"];

		$nearest = NetherPortalHelper::getNearestValidPortal(new Position(2, 65, 5, $overworld), 4);
		$nearestOk = $nearest instanceof Position
			&& $nearest->getLevel() === $overworld
			&& $nearest->x === 2
			&& $nearest->y === 64
			&& $nearest->z === 5;
		$out[] = ["nether_portal_nearest_lookup", $nearestOk, "returns the lowest portal block in the nearest portal column"];

		self::buildPortalFrame($nether, 1, 63, 1, 2, 3, true);
		$netherCreated = NetherPortalHelper::createPortal($nether, $nether->getBlock(new Vector3(2, 64, 1)));
		$toNether = NetherPortalHelper::convertPosBetweenNetherAndOverworld(new Position(16, 65, 8, $overworld), $nether);
		$toOverworld = NetherPortalHelper::convertPosBetweenNetherAndOverworld(new Position(2, 65, 1, $nether), $overworld);
		$linkOk = $netherCreated
			&& $toNether instanceof Position
			&& $toNether->getLevel() === $nether
			&& $toNether->x === 2
			&& $toNether->y === 64
			&& $toNether->z === 1
			&& $toOverworld instanceof Position
			&& $toOverworld->getLevel() === $overworld
			&& $toOverworld->x === 2
			&& $toOverworld->y === 64
			&& $toOverworld->z === 5;
		$out[] = ["nether_portal_dimension_conversion_links_portals", $linkOk, "overworld (16,8) maps to nether portal (2,64,1) and back to overworld portal (2,64,5)"];

		$far = NetherPortalHelper::convertPosBetweenNetherAndOverworld(new Position(100, 65, 200, $nether), $overworld);
		$sameDimension = NetherPortalHelper::convertPosBetweenNetherAndOverworld(new Position(1, 65, 1, $overworld), $overworld);
		$clampOk = $far instanceof Position
			&& $far->getLevel() === $overworld
			&& $far->x === 800
			&& $far->y === 3
			&& $far->z === 1600
			&& $sameDimension === null;
		$out[] = ["nether_portal_conversion_clamps_y_and_rejects_same_dimension", $clampOk, "empty destination clamps Y to 3 and same-dimension conversion returns null"];

		return $out;
	}

	private static function chunkUnloadReloadPersistsState(string $baseDir) : array{
		$out = [];
		$server = new FunctionalWorldInteractionServer([], true);
		$level = self::createLevel($baseDir, "persist", $server);
		$chunk0 = $level->getChunk(0, 0, true);
		$chunk1 = $level->getChunk(1, 0, true);
		$chunk01 = $level->getChunk(0, 1, true);

		$level->setBlock(new Vector3(15, 64, 15), Block::get(Block::GLOWSTONE), false, false);
		$level->updateBlockLight(15, 64, 15);
		$level->setBlock(new Vector3(16, 64, 10), Block::get(Block::WOOL, 7), false, false);

		$level->setBlock(new Vector3(15, 63, 5), Block::get(Block::INACTIVE_REDSTONE_LAMP), false, false);
		$level->setBlock(new Vector3(16, 63, 5), Block::get(Block::STONE), false, false);
		$wire = Block::get(Block::REDSTONE_WIRE, 0, new Position(15, 64, 5, $level));
		$wire->place(Item::get(Item::REDSTONE), $wire, $level->getBlock(new Vector3(15, 63, 5)), 1, 0, 0, 0);
		$source = Block::get(Block::REDSTONE_BLOCK, 0, new Position(16, 64, 5, $level));
		$source->place(Item::get(Item::REDSTONE_BLOCK), $source, $level->getBlock(new Vector3(16, 63, 5)), 1, 0, 0, 0);
		$wirePower = $level->getBlockDataAt(15, 64, 5);

		$chest = Block::get(Block::CHEST, 0, new Position(15, 64, 8, $level));
		$chest->place(Item::get(Item::CHEST), $chest, $level->getBlock(new Vector3(15, 63, 8)), 1, 0, 0, 0);
		$tile = $level->getTile(new Vector3(15, 64, 8));
		if($tile instanceof TileChest){
			$tile->getInventory()->setItem(0, Item::get(Item::DIAMOND, 0, 3));
		}
		$setupOk = $wirePower === 15
			&& $level->getBlockLightAt(16, 64, 15) === 14
			&& $level->getBlockLightAt(15, 64, 16) === 14
			&& $tile instanceof TileChest
			&& $tile->getInventory()->getItem(0)->getId() === Item::DIAMOND
			&& $tile->getInventory()->getItem(0)->getCount() === 3;
		$out[] = ["persistence_setup_boundary_state", $setupOk, "boundary light, redstone power and chest item are set before save"];

		$saved = $level->saveChunks();
		$saveOk = $saved
			&& !$chunk0->hasChanged()
			&& !$chunk1->hasChanged()
			&& !$chunk01->hasChanged();
		$unloaded = $level->unloadChunk(0, 0, false, true);
		$reloaded = $unloaded and !$level->isChunkLoaded(0, 0) and $level->loadChunk(0, 0, false);
		$tileSame = $level->getTile(new Vector3(15, 64, 8));
		$sameOk = $reloaded
			&& $level->getBlockIdAt(15, 64, 15) === Block::GLOWSTONE
			&& $level->getBlockIdAt(16, 64, 10) === Block::WOOL
			&& $level->getBlockDataAt(16, 64, 10) === 7
			&& $level->getBlockLightAt(16, 64, 15) === 14
			&& $level->getBlockLightAt(15, 64, 16) === 14
			&& $level->getBlockIdAt(15, 63, 5) === Block::ACTIVE_REDSTONE_LAMP
			&& $level->getBlockDataAt(15, 64, 5) === $wirePower
			&& $tileSame instanceof TileChest
			&& $tileSame->getInventory()->getItem(0)->getId() === Item::DIAMOND
			&& $tileSame->getInventory()->getItem(0)->getCount() === 3;
		$out[] = ["chunk_unload_reload_retains_boundary_state", $saveOk && $sameOk, "save clears dirty flags; unload+reload restores blocks, metadata, cross-chunk light, redstone and chest inventory"];

		$path = isset(self::$levelPaths[spl_object_hash($level)]) ? self::$levelPaths[spl_object_hash($level)] : "";
		$level->close();
		$freshServer = new FunctionalWorldInteractionServer([], false);
		$fresh = self::openLevel($path, "persist", $freshServer);
		$fresh->loadChunk(0, 0, false);
		$fresh->loadChunk(1, 0, false);
		$fresh->loadChunk(0, 1, false);
		$tileFresh = $fresh->getTile(new Vector3(15, 64, 8));
		$freshOk = $fresh->getBlockIdAt(15, 64, 15) === Block::GLOWSTONE
			&& $fresh->getBlockIdAt(16, 64, 10) === Block::WOOL
			&& $fresh->getBlockDataAt(16, 64, 10) === 7
			&& $fresh->getBlockLightAt(16, 64, 15) === 14
			&& $fresh->getBlockLightAt(15, 64, 16) === 14
			&& $fresh->getBlockIdAt(15, 63, 5) === Block::ACTIVE_REDSTONE_LAMP
			&& $fresh->getBlockDataAt(15, 64, 5) === $wirePower
			&& $tileFresh instanceof TileChest
			&& $tileFresh->getInventory()->getItem(0)->getId() === Item::DIAMOND
			&& $tileFresh->getInventory()->getItem(0)->getCount() === 3;
		$out[] = ["fresh_level_reopen_retains_boundary_state", $freshOk, "new Level on the same region files restores cross-chunk blocks, light, redstone and tile entity"];

		return $out;
	}
}
