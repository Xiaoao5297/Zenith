<?php

/*
 *
 *  ____            _        _   __  __ _                  __  __ ____
 * |  _ \ ___   ___| | _____| |_|  \/  (_)_ __   ___      |  \/  |  _ \
 * | |_) / _ \ / __| |/ / _ \ __| |\/| | | '_ \ / _ \_____| |\/| | |_) |
 * |  __/ (_) | (__|   <  __/ |_| |  | | | | | |  __/_____| |  | |  __/
 * |_|   \___/ \___|_|\_\___|\__|_|  |_|_|_| |_|\___|     |_|  |_|_|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author PocketMine Team
 * @link http://www.pocketmine.net/
 *
 *
*/

/**
 * All Level related classes are here, like Generators, Populators, Noise, ...
 */
namespace pocketmine\level;

use pocketmine\block\Air;
use pocketmine\block\Beetroot;
use pocketmine\block\Block;
use pocketmine\block\BrownMushroom;
use pocketmine\block\Cactus;
use pocketmine\block\Carrot;
use pocketmine\block\Farmland;
use pocketmine\block\Grass;
use pocketmine\block\Ice;
use pocketmine\block\Leaves;
use pocketmine\block\Leaves2;
use pocketmine\block\NetherWart;
use pocketmine\block\MelonStem;
use pocketmine\block\Mycelium;
use pocketmine\block\Potato;
use pocketmine\block\PumpkinStem;
use pocketmine\block\RedMushroom;
use pocketmine\block\Sapling;
use pocketmine\block\SnowLayer;
use pocketmine\block\Sugarcane;
use pocketmine\block\Wheat;
use pocketmine\block\CocoaBlock;
use pocketmine\entity\Ageable;
use pocketmine\entity\AgeableSpawnHelper;
use pocketmine\entity\Arrow;
use pocketmine\entity\Bat;
use pocketmine\entity\Entity;
use pocketmine\entity\Item as DroppedItem;
use pocketmine\entity\NaturalMobSpawnRules;
use pocketmine\entity\Stray;
use pocketmine\entity\Witch;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\block\BlockUpdateEvent;
use pocketmine\event\entity\EntityGenerateEvent;
use pocketmine\event\level\ChunkLoadEvent;
use pocketmine\event\level\ChunkPopulateEvent;
use pocketmine\event\level\ChunkUnloadEvent;
use pocketmine\event\level\LevelSaveEvent;
use pocketmine\event\level\LevelUnloadEvent;
use pocketmine\event\level\SpawnChangeEvent;
use pocketmine\event\LevelTimings;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\Timings;
use pocketmine\inventory\InventoryHolder;
use pocketmine\item\Item;
use pocketmine\item\enchantment\enchantment;
use pocketmine\level\format\Chunk;
use pocketmine\level\format\FullChunk;
use pocketmine\level\format\generic\BaseLevelProvider;
use pocketmine\level\format\generic\EmptyChunkSection;
use pocketmine\level\format\LevelProvider;
use pocketmine\level\generator\GenerationTask;
use pocketmine\level\generator\Generator;
use pocketmine\level\generator\GeneratorRegisterTask;
use pocketmine\level\generator\GeneratorUnregisterTask;
use pocketmine\level\generator\LightPopulationTask;
use pocketmine\level\generator\PopulationTask;
use pocketmine\level\light\SkyLightUpdate;
use pocketmine\math\AxisAlignedBB;
use pocketmine\math\Math;
use pocketmine\math\Vector2;
use pocketmine\math\Vector3;
use pocketmine\metadata\BlockMetadataStore;
use pocketmine\metadata\Metadatable;
use pocketmine\metadata\MetadataValue;
use pocketmine\nbt\NBT;

use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\DoubleTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\FloatTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\ShortTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\nbt\tag\LongTag;
use pocketmine\network\protocol\DataPacket;
use pocketmine\network\protocol\FullChunkDataPacket;
use pocketmine\network\protocol\LevelEventPacket;
use pocketmine\network\protocol\MoveEntityPacket;
use pocketmine\network\protocol\ProtocolCompatibility;
use pocketmine\network\protocol\SetEntityMotionPacket;
use pocketmine\network\protocol\SetTimePacket;
use pocketmine\network\protocol\UpdateBlockPacket;
use pocketmine\network\protocol\AddEntityPacket;
use pocketmine\Player;
use pocketmine\plugin\Plugin;

use pocketmine\Server;
use pocketmine\tile\Chest;
use pocketmine\tile\Dispenser as DispenserTile;
use pocketmine\tile\MobSpawner as MobSpawnerTile;
use pocketmine\tile\Tile;
use pocketmine\entity\Blaze;
use pocketmine\entity\CaveSpider;
use pocketmine\entity\Creeper;
use pocketmine\entity\IronGolem;
use pocketmine\entity\MinecartChest;
use pocketmine\entity\Silverfish;
use pocketmine\entity\Skeleton;
use pocketmine\entity\Spider;
use pocketmine\entity\Villager;
use pocketmine\entity\Zombie;
use pocketmine\level\generator\hell\object\NetherFortressLoot;
use pocketmine\level\generator\hell\populator\NetherFortressPopulator;
use pocketmine\level\generator\normal\object\DesertTempleLoot;
use pocketmine\level\generator\normal\object\JungleTempleLoot;
use pocketmine\level\generator\normal\object\MineshaftLoot;
use pocketmine\level\generator\normal\object\PillagerOutpostLoot;
use pocketmine\level\generator\normal\object\RuinedPortalLoot;
use pocketmine\level\generator\normal\object\Stronghold as StrongholdObject;
use pocketmine\level\generator\normal\object\StrongholdLoot;
use pocketmine\level\generator\normal\object\Temple as DesertTempleObject;
use pocketmine\level\generator\normal\object\VillageSmithyChestLoot;
use pocketmine\level\generator\normal\object\DeferredStructureMobs;
use pocketmine\level\generator\normal\object\PillagerOutpost as PillagerOutpostObject;
use pocketmine\level\generator\normal\object\WoodlandMansion as WoodlandMansionObject;
use pocketmine\level\generator\normal\populator\VillagePopulator;
use pocketmine\level\generator\normal\object\WoodlandMansionLoot;
use pocketmine\level\generator\populator\Dungeon as DungeonPopulator;
use pocketmine\level\generator\populator\Mineshaft as MineshaftPopulator;
use pocketmine\utils\LevelException;
use pocketmine\utils\ChunkException;
use pocketmine\utils\Random;
use pocketmine\utils\ReversePriorityQueue;
use pocketmine\level\particle\Particle;
use pocketmine\level\sound\Sound;
use pocketmine\level\particle\DestroyBlockParticle;

use pocketmine\level\generator\biome\Biome;

use pocketmine\entity\Lightning;
use pocketmine\entity\XPOrb;
use pocketmine\level\weather\Weather;
use pocketmine\level\weather\WeatherManager;

#include <rules/Level.h>

class Level implements ChunkManager, Metadatable{

	private static $levelIdCounter = 1;
	private static $chunkLoaderCounter = 1;
	public static $COMPRESSION_LEVEL = 8;


	const BLOCK_UPDATE_NORMAL = 1;
	const BLOCK_UPDATE_RANDOM = 2;
	const BLOCK_UPDATE_SCHEDULED = 3;
	const BLOCK_UPDATE_WEAK = 4;
	const BLOCK_UPDATE_TOUCH = 5;
	const BLOCK_UPDATE_REDSTONE = 6;
	const BLOCK_UPDATE_MOVED = 7;

	const TIME_DAY = 0;
	const TIME_SUNSET = 12000;
	const TIME_NIGHT = 14000;
	const TIME_SUNRISE = 23000;

	const TIME_FULL = 24000;

	const DIMENSION_NORMAL = 0;
	const DIMENSION_NETHER = 1;
	private const CHUNK_RETRY_DELAY = 5;
	private const MAX_CHUNK_READ_RETRIES = 256;

	/** @var Tile[] */
	private $tiles = [];

	private $motionToSend = [];
	private $moveToSend = [];

	/** @var Player[] */
	private $players = [];

	/** @var Entity[] */
	private $entities = [];

	/** @var Entity[] */
	public $updateEntities = [];
	/** @var Tile[] */
	public $updateTiles = [];

	private $blockCache = [];
	/** @var array 块缓存键的区块索引；单区块失效不遍历全世界缓存。 */
	private $blockCacheByChunk = [];

	/** @var DataPacket[] */
	private $chunkCache = [];

	private $cacheChunks = false;

	/** @var array|false|null 反矿透选项缓存, false 表示当前世界不启用 */
	private $antiXrayOptions = null;

	private $sendTimeTicker = 0;

	/** @var Server */
	private $server;

	/** @var int */
	private $levelId;

	/** @var LevelProvider */
	private $provider;

	/** @var ChunkLoader[] */
	private $loaders = [];
	/** @var int[] */
	private $loaderCounter = [];
	/** @var ChunkLoader[][] */
	private $chunkLoaders = [];
	/** @var Player[][] */
	private $playerLoaders = [];

	/** @var DataPacket[] */
	private $chunkPackets = [];

	/** @var float[] */
	private $unloadQueue;

	private $time;
	public $stopTime;

	private $folderName;

	/** @var FullChunk[]|Chunk[] */
	private $chunks = [];

	/** @var Vector3[][] */
	private $changedBlocks = [];

	/** @var SkyLightUpdate|null B6: 天空光更新队列，仅在 chunk-ticking.light-updates 开启时创建 */
	private $skyLightUpdate = null;

	/** @var ReversePriorityQueue */
	private $updateQueue;
	private $updateQueueIndex = [];
	private $redstoneUpdateDepth = 0;
	private $currentRedstoneUpdate = [];
	private $redstoneFrequencyGuard = [];

	/** @var Player[][] */
	private $chunkSendQueue = [];
	private $chunkSendTasks = [];
	private $chunkSendGeneration = 0;
	private $chunkSendRetryAt = [];
	private $chunkReadRetryAt = [];
	private $chunkErrorLogAt = [];

	private $chunkPopulationQueue = [];
	private $chunkPopulationLock = [];
	private $chunkGenerationQueue = [];
	private $chunkGenerationQueueSize = 8;
	private $chunkPopulationQueueSize = 2;

	private $autoSave = true;

	/** @var BlockMetadataStore */
	private $blockMetadata;

	private $useSections;
	private $blockOrder;

	/** @var Position */
	private $temporalPosition;
	/** @var Vector3 */
	private $temporalVector;

	/** @var \SplFixedArray */
	private $blockStates;

	public $sleepTicks = 0;

	private $chunkTickRadius;
	private $chunkTickList = [];
	private $chunksPerTick;
	private $clearChunksOnTick;
	private $randomTickBlocks = [
		Block::GRASS => Grass::class,
		Block::SAPLING => Sapling::class,
		Block::LEAVES => Leaves::class,
		Block::WHEAT_BLOCK => Wheat::class,
		Block::COCOA_BLOCK => CocoaBlock::class,
		Block::FARMLAND => Farmland::class,
		Block::SNOW_LAYER => SnowLayer::class,
		Block::ICE => Ice::class,
		Block::CACTUS => Cactus::class,
		Block::SUGARCANE_BLOCK => Sugarcane::class,
		Block::RED_MUSHROOM => RedMushroom::class,
		Block::BROWN_MUSHROOM => BrownMushroom::class,
		Block::PUMPKIN_STEM => PumpkinStem::class,
		Block::NETHER_WART_BLOCK => NetherWart::class,
		Block::MELON_STEM => MelonStem::class,
		//Block::VINE => true,
		Block::MYCELIUM => Mycelium::class,
		//Block::COCOA_BLOCK => true,
		Block::CARROT_BLOCK => Carrot::class,
		Block::POTATO_BLOCK => Potato::class,
		Block::LEAVES2 => Leaves2::class,

		Block::BEETROOT_BLOCK => Beetroot::class,
	];

	private $cropGrowthRandomTickBlocks = [
		Block::WHEAT_BLOCK => true,
		Block::COCOA_BLOCK => true,
		Block::CACTUS => true,
		Block::SUGARCANE_BLOCK => true,
		Block::PUMPKIN_STEM => true,
		Block::NETHER_WART_BLOCK => true,
		Block::MELON_STEM => true,
		Block::CARROT_BLOCK => true,
		Block::POTATO_BLOCK => true,
		Block::BEETROOT_BLOCK => true,
	];

	private function shouldSkipCropGrowthRandomTick($blockId) : bool{
		return $this->server->isWorldCropGrowthDisabled($this) and isset($this->cropGrowthRandomTickBlocks[$blockId]);
	}


	/** @var LevelTimings */
	public $timings;

	private $tickRate;
	public $tickRateTime = 0;
	public $tickRateCounter = 0;

	/** @var Generator */
	private $generator;
	/** @var Generator */
	private $generatorInstance;

	/** @var Weather */
	private $weather;

	private $blockTempData = [];

	private $dimension = self::DIMENSION_NORMAL;

	/**
	 * This method is internal use only. Do not use this in plugins
	 *
	 * @param Vector3 $pos
	 * @param         $data
	 */
	public function setBlockTempData(Vector3 $pos, $data = null){
		$index = self::blockHash($pos->x, $pos->y, $pos->z);
		if($data === null){
			unset($this->blockTempData[$index]);
		}else{
			$this->blockTempData[$index] = $data;
		}
	}

	/**
	 * This method is internal use only. Do not use this in plugins
	 *
	 * @param Vector3 $pos
	 * @return int
	 */
	public function getBlockTempData(Vector3 $pos){
		if(isset($this->blockTempData[self::blockHash($pos->x, $pos->y, $pos->z)])){
			return $this->blockTempData[self::blockHash($pos->x, $pos->y, $pos->z)];
		}
		return 0;
	}

	/**
	 * Returns the chunk unique hash/key
	 *
	 * @param int $x
	 * @param int $z
	 *
	 * @return string
	 */
	public static function chunkHash($x, $z){
		return PHP_INT_SIZE === 8 ? ((((int) $x & 0xFFFFFFFF) << 32) | ((int) $z & 0xFFFFFFFF)) : $x . ":" . $z;
	}

	public static function blockHash($x, $y, $z){
		return PHP_INT_SIZE === 8 ? ((((int) $x & 0xFFFFFFF) << 35) | (((int) $y & 0x7f) << 28) | ((int) $z & 0xFFFFFFF)) : $x . ":" . $y . ":" . $z;
	}

	public static function chunkBlockHash($x, $y, $z){
		return ((int) $x << 11) | ((int) $z << 7) | (int) $y;
	}

	public static function getBlockXYZ($hash, &$x, &$y, &$z){
		if(PHP_INT_SIZE === 8){
			$x = ($hash >> 35) << 36 >> 36;
			$y = (($hash >> 28) & 0x7f);// << 57 >> 57; //it's always positive
			$z = ($hash & 0xFFFFFFF) << 36 >> 36;
		}else{
			$hash = explode(":", $hash);
			$x = (int) $hash[0];
			$y = (int) $hash[1];
			$z = (int) $hash[2];
		}
	}

	public static function getXZ($hash, &$x, &$z){
		if(PHP_INT_SIZE === 8){
			$x = ($hash >> 32) << 32 >> 32;
			$z = ($hash & 0xFFFFFFFF) << 32 >> 32;
		}else{
			$hash = explode(":", $hash);
			$x = (int) $hash[0];
			$z = (int) $hash[1];
		}
	}

	public static function generateChunkLoaderId(ChunkLoader $loader){
		if($loader->getLoaderId() === 0 or $loader->getLoaderId() === null or $loader->getLoaderId() === null){
			return self::$chunkLoaderCounter++;
		}else{
			throw new \InvalidStateException("ChunkLoader has a loader id already assigned: " . $loader->getLoaderId());
		}
	}

	/**
	 * Init the default level data
	 *
	 * @param Server $server
	 * @param string $name
	 * @param string $path
	 * @param string $provider Class that extends LevelProvider
	 *
	 * @throws \Throwable
	 */
	public function __construct(Server $server, $name, $path, $provider){
		$this->blockStates = Block::$fullList;
		$this->levelId = static::$levelIdCounter++;
		$this->blockMetadata = new BlockMetadataStore($this);
		$this->server = $server;
		$this->autoSave = $server->getAutoSave();

		/** @var LevelProvider $provider */

		if(is_subclass_of($provider, LevelProvider::class, true)){
			$this->provider = new $provider($this, $path);
		}else{
			throw new LevelException("Provider is not a subclass of LevelProvider");
		}
		$this->server->getLogger()->info($this->server->getLanguage()->translateString("pocketmine.level.preparing", [$this->provider->getName()]));
		$this->generator = Generator::getGenerator($this->provider->getGenerator());

		$this->blockOrder = $provider::getProviderOrder();
		$this->useSections = $provider::usesChunkSection();

		$this->folderName = $name;
		$this->updateQueue = new ReversePriorityQueue();
		$this->updateQueue->setExtractFlags(\SplPriorityQueue::EXTR_BOTH);
		$this->time = (int) $this->provider->getTime();

		$this->chunkTickRadius = min($this->server->getViewDistance(), max(1, (int) $this->server->getProperty("chunk-ticking.tick-radius", 4)));
		$this->chunksPerTick = (int) $this->server->getProperty("chunk-ticking.per-tick", 40);
		$this->chunkGenerationQueueSize = (int) $this->server->getProperty("chunk-generation.queue-size", 8);
		$this->chunkPopulationQueueSize = (int) $this->server->getProperty("chunk-generation.population-queue-size", 2);
		$this->chunkTickList = [];
		$this->clearChunksOnTick = (bool) $this->server->getProperty("chunk-ticking.clear-tick-list", true);
		$this->cacheChunks = (bool) $this->server->getProperty("chunk-sending.cache-chunks", false);

		$this->timings = new LevelTimings($this);
		$this->temporalPosition = new Position(0, 0, 0, $this);
		$this->temporalVector = new Vector3(0, 0, 0);
		$this->tickRate = 1;

		$this->weather = new Weather($this, 0);
		if($this->server->netherEnabled and $this->server->netherName == $this->folderName) $this->setDimension(self::DIMENSION_NETHER);
		else $this->setDimension(self::DIMENSION_NORMAL);
		if($this->server->weatherEnabled and $this->getDimension() == self::DIMENSION_NORMAL){
			WeatherManager::registerLevel($this);
			$this->weather->setCanCalculate(true);
		}else $this->weather->setCanCalculate(false);
	}

	public function setDimension(int $dimension){
		$this->dimension = $dimension;
	}

	public function getDimension() : int{
		return $this->dimension;
	}

	/**
	 * @return Weather
	 */
	public function getWeather(){
		return $this->weather;
	}

	public function getTickRate(){
		return $this->tickRate;
	}

	public function getTickRateTime(){
		return $this->tickRateTime;
	}

	public function setTickRate($tickRate){
		$this->tickRate = (int) $tickRate;
	}

	public function initLevel(){
		$generator = $this->generator;
		$this->generatorInstance = new $generator($this->provider->getGeneratorOptions());
		$this->generatorInstance->init($this, new Random($this->getSeed()));

		$this->registerGenerator();
	}

	public function getWaterHeight() : int{
		if($this->generatorInstance instanceof Generator){
			return $this->generatorInstance->getWaterHeight();
		}
		return 0;
	}

	/**
	 * @return Generator|null
	 */
	public function getGenerator(){
		return $this->generatorInstance;
	}

	public function registerGenerator(){
		$size = $this->server->getScheduler()->getAsyncTaskPoolSize();
		for($i = 0; $i < $size; ++$i){
			$this->server->getScheduler()->scheduleAsyncTaskToWorker(new GeneratorRegisterTask($this, $this->generatorInstance), $i);
		}
	}

	public function unregisterGenerator(){
		$size = $this->server->getScheduler()->getAsyncTaskPoolSize();
		for($i = 0; $i < $size; ++$i){
			$this->server->getScheduler()->scheduleAsyncTaskToWorker(new GeneratorUnregisterTask($this, $this->generatorInstance), $i);
		}
	}

	/**
	 * @return BlockMetadataStore
	 */
	public function getBlockMetadata(){
		return $this->blockMetadata;
	}

	/**
	 * @return Server
	 */
	public function getServer(){
		return $this->server;
	}

	/**
	 * @return LevelProvider
	 */
	final public function getProvider(){
		return $this->provider;
	}

	/**
	 * Returns the unique level identifier
	 *
	 * @return int
	 */
	final public function getId(){
		return $this->levelId;
	}

	public function close(){
		if($this->provider === null){
			return;
		}

		$failures = [];
		if($this->getAutoSave()){
			$failures = $this->saveWorld(true);
		}

		$unloadFailures = 0;
		foreach($this->chunks as $chunk){
			if(!$this->unloadChunk($chunk->getX(), $chunk->getZ(), false, true)){
				++$unloadFailures;
			}
		}
		if($unloadFailures > 0){
			$failures[] = "$unloadFailures chunk(s) failed to unload";
		}
		try{
			$this->unregisterGenerator();
		}catch(\Throwable $e){
			$failures[] = "generator cleanup: " . $e->getMessage();
		}
		try{
			if($this->provider->close() === false){
				$failures[] = "provider close returned false";
			}
		}catch(\Throwable $e){
			$failures[] = "provider close: " . $e->getMessage();
		}
		$this->provider = null;
		$this->chunks = [];
		$this->chunkCache = [];
		$this->chunkSendQueue = [];
		$this->chunkSendTasks = [];
		$this->chunkSendRetryAt = [];
		$this->chunkReadRetryAt = [];
		$this->unloadQueue = [];
		$this->blockMetadata = null;
		$this->blockCache = [];
		$this->blockCacheByChunk = [];
		$this->temporalPosition = null;
		if($failures !== []){
			$this->server->getLogger()->error("World [{$this->folderName}] closed with failures: " . implode("; ", $failures));
		}
	}

	public function addSound(Sound $sound, array $players = null){
		$pk = $sound->encode();

		if($players === null){
			if($pk !== null){
				if(!is_array($pk)){
					$this->addChunkPacket((int) $sound->x >> 4, (int) $sound->z >> 4, $pk);
				}else{
					foreach($pk as $e){
						$this->addChunkPacket((int) $sound->x >> 4, (int) $sound->z >> 4, $e);
					}
				}
			}
		}else{
			if($pk !== null){
				if(!is_array($pk)){
					Server::broadcastPacket($players, $pk);
				}else{
					$this->server->batchPackets($players, $pk, false);
				}
			}
		}
	}

	public function addParticle(Particle $particle, array $players = null){
		$pk = $particle->encode();

		if($players === null){
			if($pk !== null){
				if(!is_array($pk)){
					$this->addChunkPacket((int) $particle->x >> 4, (int) $particle->z >> 4, $pk);
				}else{
					foreach($pk as $e){
						$this->addChunkPacket((int) $particle->x >> 4, (int) $particle->z >> 4, $e);
					}
				}
			}
		}else{
			if($pk !== null){
				if(!is_array($pk)){
					Server::broadcastPacket($players, $pk);
				}else{
					$this->server->batchPackets($players, $pk, false);
				}
			}
		}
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
		$this->autoSave = $value;
	}

	/**
	 * Unloads the current level from memory safely
	 *
	 * @param bool $force default false, force unload of default level
	 *
	 * @return bool
	 */
	public function unload($force = false){

		$ev = new LevelUnloadEvent($this);

		if($this === $this->server->getDefaultLevel() and $force !== true){
			$ev->setCancelled(true);
		}

		$this->server->getPluginManager()->callEvent($ev);

		if(!$force and $ev->isCancelled()){
			return false;
		}

		$this->server->getLogger()->info($this->server->getLanguage()->translateString("pocketmine.level.unloading", [$this->getName()]));
		$defaultLevel = $this->server->getDefaultLevel();
		foreach($this->getPlayers() as $player){
			if($this === $defaultLevel or $defaultLevel === null){
				$player->close($player->getLeaveMessage(), "Forced default level unload");
			}elseif($defaultLevel instanceof Level){
				$player->teleport($this->server->getDefaultLevel()->getSafeSpawn());
			}
		}

		if($this === $defaultLevel){
			$this->server->setDefaultLevel(null);
		}

		if($this->weather != null) WeatherManager::unregisterLevel($this);

		$this->close();

		return true;
	}

	/**
	 * @deprecated Use Level->getChunkPlayers($chunkX, $chunkZ)
	 */
	public function getUsingChunk($chunkX, $chunkZ){
		return $this->getChunkPlayers($chunkX, $chunkZ);
	}

	/**
	 * Gets the players being used in a specific chunk
	 *
	 * @param int $chunkX
	 * @param int $chunkZ
	 *
	 * @return Player[]
	 */
	public function getChunkPlayers($chunkX, $chunkZ){
		return isset($this->playerLoaders[$index = Level::chunkHash($chunkX, $chunkZ)]) ? $this->playerLoaders[$index] : [];
	}

	/**
	 * Gets the chunk loaders being used in a specific chunk
	 *
	 * @param int $chunkX
	 * @param int $chunkZ
	 *
	 * @return ChunkLoader[]
	 */
	public function getChunkLoaders($chunkX, $chunkZ){
		return isset($this->chunkLoaders[$index = Level::chunkHash($chunkX, $chunkZ)]) ? $this->chunkLoaders[$index] : [];
	}

	public function addChunkPacket($chunkX, $chunkZ, DataPacket $packet){
		if(!isset($this->chunkPackets[$index = Level::chunkHash($chunkX, $chunkZ)])){
			$this->chunkPackets[$index] = [$packet];
		}else{
			$this->chunkPackets[$index][] = $packet;
		}
	}

	public function registerChunkLoader(ChunkLoader $loader, $chunkX, $chunkZ, $autoLoad = true){
		$hash = $loader->getLoaderId();

		if(!isset($this->chunkLoaders[$index = Level::chunkHash($chunkX, $chunkZ)])){
			$this->chunkLoaders[$index] = [];
			$this->playerLoaders[$index] = [];
		}elseif(isset($this->chunkLoaders[$index][$hash])){
			return !$autoLoad || $this->loadChunk($chunkX, $chunkZ);
		}

		$this->chunkLoaders[$index][$hash] = $loader;
		if($loader instanceof Player){
			$this->playerLoaders[$index][$hash] = $loader;
		}

		if(!isset($this->loaders[$hash])){
			$this->loaderCounter[$hash] = 1;
			$this->loaders[$hash] = $loader;
		}else{
			++$this->loaderCounter[$hash];
		}

		if($autoLoad){
			$loaded = false;
			try{
				$loaded = $this->loadChunk($chunkX, $chunkZ);
			}finally{
				if(!$loaded){
					$this->unregisterChunkLoader($loader, $chunkX, $chunkZ);
				}
			}
			if(!$loaded){
				return false;
			}
		}
		$this->cancelUnloadChunkRequest($chunkX, $chunkZ);
		return true;
	}

	public function unregisterChunkLoader(ChunkLoader $loader, $chunkX, $chunkZ){
		$index = Level::chunkHash($chunkX, $chunkZ);
		$hash = $loader->getLoaderId();
		unset($this->chunkSendQueue[$index][$hash]);
		if(empty($this->chunkSendQueue[$index])){
			unset($this->chunkSendQueue[$index], $this->chunkSendRetryAt[$index]);
		}
		if(isset($this->chunkLoaders[$index][$hash])){
			unset($this->chunkLoaders[$index][$hash]);
			unset($this->playerLoaders[$index][$hash]);
			if(count($this->chunkLoaders[$index]) === 0){
				unset($this->chunkLoaders[$index]);
				unset($this->playerLoaders[$index]);
				if(isset($this->chunks[$index])){
					$this->unloadChunkRequest($chunkX, $chunkZ, true);
				}
			}

			if(--$this->loaderCounter[$hash] === 0){
				unset($this->loaderCounter[$hash]);
				unset($this->loaders[$hash]);
			}
		}
	}

	/**
	 * WARNING: Do not use this, it's only for internal use.
	 * Changes to this function won't be recorded on the version.
	 */
	public function checkTime(){
		if($this->stopTime == true or $this->server->isWorldDaylightCycleDisabled($this)){
			return;
		}else{
			$this->time += 1;
			//The below code should not be necessary now that AIs for monsters which burn have been fixed
			//Now can allow time to continue to day 2, day 3, day 4, etc.
			/*
			if($this->time > self::TIME_FULL){
				$this->time = 0;
			}
			*/
		}
	}

	/**
	 * WARNING: Do not use this, it's only for internal use.
	 * Changes to this function won't be recorded on the version.
	 */
	public function sendTime(){
		$pk = new SetTimePacket();
		$pk->time = (int) $this->time;
		$pk->started = $this->stopTime == false && !$this->server->isWorldDaylightCycleDisabled($this);

		Server::broadcastPacket($this->players, $pk);
	}

	/**
	 * WARNING: Do not use this, it's only for internal use.
	 * Changes to this function won't be recorded on the version.
	 *
	 * @param int $currentTick
	 *
	 * @return bool
	 */
	public function doTick($currentTick){

		$this->timings->doTick->startTiming();

		$this->checkTime();

		if(++$this->sendTimeTicker === 280){
			$this->sendTime();
			$this->sendTimeTicker = 0;
		}

		$this->weather->calcWeather($currentTick);

		$this->unloadChunks();

		//Do block updates
		$this->timings->doTickPending->startTiming();
		if($this->updateQueue->count() > 0 and $this->updateQueue->current()["priority"] <= $currentTick){
			$block = $this->getBlock($this->updateQueue->extract()["data"]);
			unset($this->updateQueueIndex[Level::blockHash($block->x, $block->y, $block->z)]);
			$block->onUpdate(self::BLOCK_UPDATE_SCHEDULED);
		}
		$this->timings->doTickPending->stopTiming();

		$this->timings->entityTick->startTiming();
		//Update entities that need update
		Timings::$tickEntityTimer->startTiming();
		foreach($this->updateEntities as $id => $entity){
			if($entity->closed or !$entity->onUpdate($currentTick)){
				unset($this->updateEntities[$id]);
			}
		}
		Timings::$tickEntityTimer->stopTiming();
		$this->timings->entityTick->stopTiming();

		$this->timings->tileEntityTick->startTiming();
		Timings::$tickTileEntityTimer->startTiming();
		//Update tiles that need update
		if(count($this->updateTiles) > 0){
			foreach($this->updateTiles as $id => $tile){
				if($tile->onUpdate() !== true){
					unset($this->updateTiles[$id]);
				}
			}
		}
		Timings::$tickTileEntityTimer->stopTiming();
		$this->timings->tileEntityTick->stopTiming();

		$this->timings->doTickTiles->startTiming();
		if(($currentTick % 2) === 0) $this->tickChunks();
		$this->executeQueuedLightUpdates();
		$this->timings->doTickTiles->stopTiming();

		$this->tickNaturalMobSpawning($currentTick);

		if(count($this->changedBlocks) > 0){
			if(count($this->players) > 0){
				foreach($this->changedBlocks as $index => $blocks){
					unset($this->chunkCache[$index]);
					Level::getXZ($index, $chunkX, $chunkZ);
					if(count($blocks) > 512){
						$chunk = $this->getChunk($chunkX, $chunkZ);
						foreach($this->getChunkPlayers($chunkX, $chunkZ) as $p){
							$p->onChunkChanged($chunk);
						}
					}else{
						$this->sendBlocks($this->getChunkPlayers($chunkX, $chunkZ), $blocks, UpdateBlockPacket::FLAG_ALL);
					}
				}
			}else{
				$this->chunkCache = [];
			}

			$this->changedBlocks = [];

		}

		$this->processChunkRequest();

		if($this->sleepTicks > 0 and --$this->sleepTicks <= 0){
			$this->checkSleep();
		}

		foreach($this->moveToSend as $index => $entry){
			Level::getXZ($index, $chunkX, $chunkZ);
			$pk = new MoveEntityPacket();
			$pk->entities = $entry;
			$this->addChunkPacket($chunkX, $chunkZ, $pk);
		}
		$this->moveToSend = [];

		foreach($this->motionToSend as $index => $entry){
			Level::getXZ($index, $chunkX, $chunkZ);
			$pk = new SetEntityMotionPacket();
			$pk->entities = $entry;
			$this->addChunkPacket($chunkX, $chunkZ, $pk);
		}
		$this->motionToSend = [];

		foreach($this->chunkPackets as $index => $entries){
			Level::getXZ($index, $chunkX, $chunkZ);
			$chunkPlayers = $this->getChunkPlayers($chunkX, $chunkZ);
			if(count($chunkPlayers) > 0){
				foreach($entries as $pk){
					Server::broadcastPacket($chunkPlayers, $pk);
				}
			}
		}

		$this->chunkPackets = [];

		$this->timings->doTick->stopTiming();
	}

	public function checkSleep(){
		if(count($this->players) === 0){
			return;
		}

		$resetTime = true;
		foreach($this->getPlayers() as $p){
			if(!$p->isSleeping()){
				$resetTime = false;
				break;
			}
		}

		if($resetTime){
			$time = $this->getTime() % Level::TIME_FULL;

			if($time >= Level::TIME_NIGHT and $time < Level::TIME_SUNRISE){
				$this->setTime($this->getTime() + Level::TIME_FULL - $time);

				foreach($this->getPlayers() as $p){
					$p->stopSleep();
				}
			}
		}
	}

	public function sendBlockExtraData($x, $y, $z, $id, $data, array $targets = null){
		$pk = new LevelEventPacket;
		$pk->evid = LevelEventPacket::EVENT_SET_DATA;
		$pk->x = $x + 0.5;
		$pk->y = $y + 0.5;
		$pk->z = $z + 0.5;
		$pk->data = ((int) $data << 8) | (int) $id;

		Server::broadcastPacket($targets === null ? $this->getChunkPlayers((int) $x >> 4, (int) $z >> 4) : $targets, $pk);
	}

	/**
	 * @param Player[] $target
	 * @param Block[]  $blocks
	 * @param int      $flags
	 * @param bool     $optimizeRebuilds
	 */
	public function sendBlocks(array $target, array $blocks, $flags = UpdateBlockPacket::FLAG_NONE, $optimizeRebuilds = false){
		$pk = new UpdateBlockPacket();

		if($optimizeRebuilds){
			$chunks = [];
			foreach($blocks as $b){
				if($b === null){
					continue;
				}

				$first = false;
				if(!isset($chunks[$index = Level::chunkHash((int) $b->x >> 4, (int) $b->z >> 4)])){
					$chunks[$index] = true;
					$first = true;
				}

				if($b instanceof Block){
					$pk->records[] = [$b->x, $b->z, $b->y, $b->getId(), $b->getDamage(), $first ? $flags : UpdateBlockPacket::FLAG_NONE];
				}else{
					$fullBlock = $this->getFullBlock($b->x, $b->y, $b->z);
					$pk->records[] = [$b->x, $b->z, $b->y, $fullBlock >> 4, $fullBlock & 0xf, $first ? $flags : UpdateBlockPacket::FLAG_NONE];
				}
			}
		}else{
			foreach($blocks as $b){
				if($b === null){
					continue;
				}
				if($b instanceof Block){
					$pk->records[] = [$b->x, $b->z, $b->y, $b->getId(), $b->getDamage(), $flags];
				}else{
					$fullBlock = $this->getFullBlock($b->x, $b->y, $b->z);
					$pk->records[] = [$b->x, $b->z, $b->y, $fullBlock >> 4, $fullBlock & 0xf, $flags];
				}
			}
		}


		Server::broadcastPacket($target, $pk);
	}

	/**
	 * 反矿透：方块被移除后，向六个新暴露的邻居发送真实方块更新。
	 * 客户端收到的 chunk 是混淆后的；只更新被挖掉的方块，会让相邻假矿一直留到
	 * 该格自身发生更新（例如玩家点击它）。
	 */
	private function sendAntiXrayNeighborUpdates(Vector3 $pos){
		if($this->getAntiXrayOptions() === false){
			return;
		}

		$blocks = [];
		$targets = [];
		foreach([[1, 0, 0], [-1, 0, 0], [0, 1, 0], [0, -1, 0], [0, 0, 1], [0, 0, -1]] as $offset){
			$y = $pos->y + $offset[1];
			if($y < 0 or $y >= 128){
				continue;
			}
			$neighbor = $this->getBlock(new Vector3($pos->x + $offset[0], $y, $pos->z + $offset[2]));
			if($neighbor === null){
				continue;
			}
			$blocks[] = $neighbor;
			foreach($this->getChunkPlayers((int) $neighbor->x >> 4, (int) $neighbor->z >> 4) as $loaderId => $player){
				$targets[$loaderId] = $player;
			}
		}

		if(count($blocks) === 0 or count($targets) === 0){
			return;
		}

		$this->sendBlocks(array_values($targets), $blocks, UpdateBlockPacket::FLAG_ALL_PRIORITY);
	}

	public function clearCache($full = false){
		if($full){
			$this->chunkCache = [];
			$this->blockCache = [];
			$this->blockCacheByChunk = [];
		}else{
			if(count($this->chunkCache) > 768){
				$this->chunkCache = [];
			}

			if(count($this->blockCache) > 2048){
				// 保留最近的一半缓存，避免大量 bulk 操作后完全丢失热点缓存
				$this->blockCache = array_slice($this->blockCache, -1024, null, true);
				foreach($this->blockCacheByChunk as $chunkIndex => $indices){
					$indices = array_intersect_key($indices, $this->blockCache);
					if($indices === []){
						unset($this->blockCacheByChunk[$chunkIndex]);
					}else{
						$this->blockCacheByChunk[$chunkIndex] = $indices;
					}
				}
			}

		}

	}

	public function clearChunkCache($chunkX, $chunkZ){
		$this->invalidateChunkSendCache(Level::chunkHash($chunkX, $chunkZ));
	}

	private function invalidateChunkSendCache($index){
		unset($this->chunkCache[$index]);
		// Release the slot so a fresh request can start. The monotonically increasing
		// request token makes any callback from the invalidated task stale.
		unset($this->chunkSendTasks[$index]);
	}

	private function clearChunkBlockCache($chunkIndex){
		foreach($this->blockCacheByChunk[$chunkIndex] ?? [] as $blockIndex => $_){
			unset($this->blockCache[$blockIndex]);
		}
		unset($this->blockCacheByChunk[$chunkIndex]);
	}

	private function invalidateBlockCache($chunkIndex, $blockIndex){
		unset($this->blockCache[$blockIndex], $this->blockCacheByChunk[$chunkIndex][$blockIndex]);
		if(empty($this->blockCacheByChunk[$chunkIndex])){
			unset($this->blockCacheByChunk[$chunkIndex]);
		}
	}

	private function tickChunks(){
		if($this->chunksPerTick <= 0 or count($this->loaders) === 0){
			$this->chunkTickList = [];
			return;
		}

		$chunksPerLoader = min(200, max(1, (int) ((($this->chunksPerTick - count($this->loaders)) / count($this->loaders)) + 0.5)));
		$randRange = 3 + $chunksPerLoader / 30;
		$randRange = (int) ($randRange > $this->chunkTickRadius ? $this->chunkTickRadius : $randRange);

		foreach($this->loaders as $loader){
			$chunkX = (int) $loader->getX() >> 4;
			$chunkZ = (int) $loader->getZ() >> 4;

			$index = Level::chunkHash($chunkX, $chunkZ);
			$existingLoaders = max(0, isset($this->chunkTickList[$index]) ? $this->chunkTickList[$index] : 0);
			$this->chunkTickList[$index] = $existingLoaders + 1;
			for($chunk = 0; $chunk < $chunksPerLoader; ++$chunk){
				$dx = mt_rand(-$randRange, $randRange);
				$dz = mt_rand(-$randRange, $randRange);
				$hash = Level::chunkHash($dx + $chunkX, $dz + $chunkZ);
				if(!isset($this->chunkTickList[$hash]) and isset($this->chunks[$hash])){
					$this->chunkTickList[$hash] = -1;
				}
			}
		}

		$blockTest = 0;

		foreach($this->chunkTickList as $index => $loaders){
			Level::getXZ($index, $chunkX, $chunkZ);


			if(!isset($this->chunks[$index]) or ($chunk = $this->getChunk($chunkX, $chunkZ, false)) === null){
				unset($this->chunkTickList[$index]);
				continue;
			}elseif($loaders <= 0){
				unset($this->chunkTickList[$index]);
			}

			foreach($chunk->getEntities() as $entity){
				$entity->scheduleUpdate();
			}


			if($this->useSections){
				foreach($chunk->getSections() as $section){
					if(!($section instanceof EmptyChunkSection)){
						$Y = $section->getY();
						$k = mt_rand(0, 0x7fffffff);
						for($i = 0; $i < 3; ++$i, $k >>= 10){
							$x = $k & 0x0f;
							$y = ($k >> 8) & 0x0f;
							$z = ($k >> 16) & 0x0f;

							$blockId = $section->getBlockId($x, $y, $z);
							if(isset($this->randomTickBlocks[$blockId]) and !$this->shouldSkipCropGrowthRandomTick($blockId)){
								$class = $this->randomTickBlocks[$blockId];
								/** @var Block $block */
								$block = new $class($section->getBlockData($x, $y, $z));
								$block->x = $chunkX * 16 + $x;
								$block->y = ($Y << 4) + $y;
								$block->z = $chunkZ * 16 + $z;
								$block->level = $this;
								$block->onUpdate(self::BLOCK_UPDATE_RANDOM);
							}
						}
					}
				}
			}else{
				for($Y = 0; $Y < 8 and ($Y < 3 or $blockTest !== 0); ++$Y){
					$blockTest = 0;
					$k = mt_rand(0, 0x7fffffff);
					for($i = 0; $i < 3; ++$i, $k >>= 10){
						$x = $k & 0x0f;
						$y = ($k >> 8) & 0x0f;
						$z = ($k >> 16) & 0x0f;

						$blockTest |= $blockId = $chunk->getBlockId($x, $y + ($Y << 4), $z);
						if(isset($this->randomTickBlocks[$blockId]) and !$this->shouldSkipCropGrowthRandomTick($blockId)){
							$class = $this->randomTickBlocks[$blockId];
							/** @var Block $block */
							$block = new $class($chunk->getBlockData($x, $y + ($Y << 4), $z));
							$block->x = $chunkX * 16 + $x;
							$block->y = ($Y << 4) + $y;
							$block->z = $chunkZ * 16 + $z;
							$block->level = $this;
							$block->onUpdate(self::BLOCK_UPDATE_RANDOM);
						}
					}
				}
			}
		}

		if($this->clearChunksOnTick){
			$this->chunkTickList = [];
		}
	}

	/**
	 * 自然刷怪的保守实现（移植自 InCore-II 的 NaturalMobSpawnRules）。
	 *
	 * 只在玩家附近的地表尝试生成：水面/洞穴/下界空中规则留给后续模块。
	 * 周期取自 ticks-per.monster-spawns / ticks-per.animal-spawns（配置值小于
	 * 难度默认周期时按默认周期，避免每 tick 全量扫描）；上限仍按 spawn-limits.*
	 * 的四类计数生效。
	 */
	private function tickNaturalMobSpawning(int $currentTick){
		if(count($this->players) === 0 or $this->server->isWorldNaturalMobSpawnDisabled($this)){
			return;
		}

		$difficulty = max(0, min(3, (int) $this->server->getDifficulty()));
		$hostileDefaultPeriod = self::getNaturalSpawnPeriodForDifficulty($difficulty);
		$friendlyDefaultPeriod = self::getNaturalSpawnPeriodForDifficulty(2);
		$hostilePeriod = max($hostileDefaultPeriod, (int) $this->server->getProperty("ticks-per.monster-spawns", $hostileDefaultPeriod));
		$friendlyPeriod = max($friendlyDefaultPeriod, (int) $this->server->getProperty("ticks-per.animal-spawns", $friendlyDefaultPeriod));

		$runHostile = $difficulty > 0 && ($currentTick % max(1, $hostilePeriod)) === 0;
		$runFriendly = ($currentTick % max(1, $friendlyPeriod)) === 0;
		if(!$runHostile && !$runFriendly){
			return;
		}

		$limits = [
			NaturalMobSpawnRules::SPAWN_CATEGORY_MONSTERS => (int) $this->server->getProperty("spawn-limits.monsters", 70),
			NaturalMobSpawnRules::SPAWN_CATEGORY_ANIMALS => (int) $this->server->getProperty("spawn-limits.animals", 15),
			NaturalMobSpawnRules::SPAWN_CATEGORY_WATER_ANIMALS => (int) $this->server->getProperty("spawn-limits.water-animals", 5),
			NaturalMobSpawnRules::SPAWN_CATEGORY_AMBIENT => (int) $this->server->getProperty("spawn-limits.ambient", 15)
		];
		$categoryCounts = $this->getNaturalSpawnCategoryCounts();
		$hostileAttempts = max(1, $difficulty);
		$friendlyAttempts = 2;

		foreach($this->players as $player){
			if(!($player instanceof Player) or $player->closed){
				continue;
			}

			if($runHostile){
				for($i = 0; $i < $hostileAttempts; ++$i){
					if($this->tryNaturalLandSpawn($player, true, $limits, $difficulty, $categoryCounts)){
						break;
					}
				}
			}

			if($runFriendly){
				for($i = 0; $i < $friendlyAttempts; ++$i){
					if($this->tryNaturalLandSpawn($player, false, $limits, $difficulty, $categoryCounts)){
						break;
					}
				}
			}
		}
	}

	private static function getNaturalSpawnPeriodForDifficulty(int $difficulty) : int{
		switch(max(0, min(3, $difficulty))){
			case 0:
				return 20 * 60;
			case 1:
				return 20 * 30;
			case 2:
				return 20 * 18;
			case 3:
				return 20 * 12;
			default:
				return 20 * 30;
		}
	}

	/**
	 * @return int[]
	 */
	private function getNaturalSpawnCategoryCounts() : array{
		$counts = [
			NaturalMobSpawnRules::SPAWN_CATEGORY_MONSTERS => 0,
			NaturalMobSpawnRules::SPAWN_CATEGORY_ANIMALS => 0,
			NaturalMobSpawnRules::SPAWN_CATEGORY_WATER_ANIMALS => 0,
			NaturalMobSpawnRules::SPAWN_CATEGORY_AMBIENT => 0
		];

		foreach($this->entities as $entity){
			if(!($entity instanceof Entity)){
				continue;
			}

			$category = NaturalMobSpawnRules::getEntitySpawnCategory((int) $entity::NETWORK_ID);
			if($category !== "" && isset($counts[$category])){
				++$counts[$category];
			}
		}

		return $counts;
	}

	private function countNaturalSpawnEntitiesById(int $entityId) : int{
		$count = 0;
		foreach($this->entities as $entity){
			if($entity instanceof Entity && (int) $entity::NETWORK_ID === $entityId){
				++$count;
			}
		}

		return $count;
	}

	private function tryNaturalLandSpawn(Player $player, bool $hostile, array $limits, int $difficulty, array &$categoryCounts) : bool{
		$angle = deg2rad(mt_rand(0, 359));
		$distance = mt_rand(8, 30);
		$x = (int) floor($player->x + cos($angle) * $distance);
		$z = (int) floor($player->z + sin($angle) * $distance);

		$chunk = $this->getChunk($x >> 4, $z >> 4, false);
		if(!($chunk instanceof FullChunk) or !$chunk->isPopulated()){
			return false;
		}

		$localX = $x & 0x0f;
		$localZ = $z & 0x0f;
		$groundY = (int) $chunk->getHighestBlockAt($localX, $localZ);
		if($groundY < 1 or $groundY > 123){
			return false;
		}
		if($chunk->getBlockId($localX, $groundY + 1, $localZ) !== Block::AIR or $chunk->getBlockId($localX, $groundY + 2, $localZ) !== Block::AIR){
			return false;
		}

		$pos = new Position($x + 0.5, $groundY + 1, $z + 0.5, $this);
		$inVillage = $this->getBiomeId($x, $z) === Biome::VILLAGE;

		if($hostile){
			if(!NaturalMobSpawnRules::canSpawnHostileAt($this, $pos) && !NaturalMobSpawnRules::canSpawnDaytimeDesertHuskAt($this, $pos)){
				return false;
			}
		}elseif(!NaturalMobSpawnRules::canSpawnPassiveAt($this, $pos)){
			return false;
		}

		$entityIds = NaturalMobSpawnRules::selectLandEntityGroupIds($this, $pos, $inVillage);
		if(count($entityIds) === 0){
			return false;
		}

		$spawned = false;
		$index = 0;
		foreach($entityIds as $entityId){
			$entityId = (int) $entityId;
			$position = $index === 0 ? $pos : $this->findNaturalGroupSpawnPosition($pos, $index);
			++$index;
			if(!($position instanceof Position)){
				continue;
			}
			if($hostile !== NaturalMobSpawnRules::isHostileEntityId($entityId)){
				continue;
			}

			$limit = NaturalMobSpawnRules::getEntitySpawnLimit($entityId, $inVillage, $difficulty, $limits);
			if($limit <= 0){
				break;
			}

			if($inVillage && ($entityId === Villager::NETWORK_ID || $entityId === IronGolem::NETWORK_ID)){
				$count = $this->countNaturalSpawnEntitiesById($entityId);
			}else{
				$category = NaturalMobSpawnRules::getEntitySpawnCategory($entityId);
				$count = isset($categoryCounts[$category]) ? $categoryCounts[$category] : $limit;
			}
			if($count >= $limit){
				break;
			}

			if($this->spawnNaturalEntityAt($entityId, $position)){
				$spawned = true;
				$category = NaturalMobSpawnRules::getEntitySpawnCategory($entityId);
				if($category !== "" && isset($categoryCounts[$category])){
					++$categoryCounts[$category];
				}
			}
		}

		return $spawned;
	}

	private function findNaturalGroupSpawnPosition(Position $center, int $index){
		$offsets = [
			[1, 0],
			[-1, 0],
			[0, 1],
			[0, -1],
			[2, 1],
			[-2, -1],
			[1, -2],
			[-1, 2],
			[2, -2],
			[-2, 2]
		];
		$offset = $offsets[($index - 1) % count($offsets)];
		$x = (int) floor($center->x) + $offset[0];
		$z = (int) floor($center->z) + $offset[1];
		$baseY = (int) floor($center->y);

		for($y = $baseY + 1; $y >= $baseY - 3; --$y){
			if($this->getBlockIdAt($x, $y, $z) !== Block::AIR or $this->getBlockIdAt($x, $y + 1, $z) !== Block::AIR){
				continue;
			}
			if(Block::get($this->getBlockIdAt($x, $y - 1, $z))->isNormalBlock()){
				return new Position($x + 0.5, $y, $z + 0.5, $this);
			}
		}

		return null;
	}

	private function spawnNaturalEntityAt(int $entityId, Position $pos) : bool{
		$this->server->getPluginManager()->callEvent($ev = new EntityGenerateEvent($pos, $entityId, EntityGenerateEvent::CAUSE_AI_HOLDER));
		if($ev->isCancelled()){
			return false;
		}

		$pos = $ev->getPosition();
		$chunk = $this->getChunk($pos->getFloorX() >> 4, $pos->getFloorZ() >> 4, false);
		if(!($chunk instanceof FullChunk)){
			return false;
		}

		$nbt = new CompoundTag("", [
			"Pos" => new ListTag("Pos", [
				new DoubleTag("", $pos->x),
				new DoubleTag("", $pos->y),
				new DoubleTag("", $pos->z)
			]),
			"Motion" => new ListTag("Motion", [
				new DoubleTag("", 0),
				new DoubleTag("", 0),
				new DoubleTag("", 0)
			]),
			"Rotation" => new ListTag("Rotation", [
				new FloatTag("", mt_rand() / mt_getrandmax() * 360),
				new FloatTag("", 0)
			])
		]);
		$entity = Entity::createEntity($entityId, $chunk, $nbt);
		if(!($entity instanceof Entity)){
			return false;
		}

		AgeableSpawnHelper::maybeSetBaby($entity, AgeableSpawnHelper::PNX_NATURAL_BABY_CHANCE);
		$entity->spawnToAll();

		return true;
	}

	public function __debugInfo(){
		return [];
	}

	/**
	 * @param bool $force
	 *
	 * @return bool
	 */
	public function save($force = false){
		if(!$this->getAutoSave() and !$force){
			return false;
		}

		$failures = $this->saveWorld(false);
		foreach($failures as $failure){
			$this->logChunkError("save-world", $failure);
		}
		return $failures === [];
	}

	private function saveWorld(bool $closing) : array{
		$failures = [];
		try{
			$this->server->getPluginManager()->callEvent(new LevelSaveEvent($this));
		}catch(\Throwable $e){
			$failures[] = "level save event: " . $e->getMessage();
		}

		$failedChunks = $this->saveLoadedChunks($closing);
		if($failedChunks !== []){
			$failures[] = count($failedChunks) . " chunk(s) failed to save (" . $failedChunks[0] . ")";
		}
		try{
			$this->provider->setTime((int) $this->time);
			if($this->provider instanceof BaseLevelProvider and $this->provider->saveLevelData() === false){
				$failures[] = "level metadata save returned false";
			}
		}catch(\Throwable $e){
			$failures[] = "level metadata save: " . $e->getMessage();
		}
		return $failures;
	}

	public function saveChunks(){
		return $this->saveLoadedChunks(false) === [];
	}

	private function saveLoadedChunks(bool $closing) : array{
		$failures = [];
		foreach($this->chunks as $chunk){
			if($chunk->hasChanged() or ($closing and $this->chunkHasPersistentObjects($chunk))){
				$failure = $this->saveLoadedChunk($chunk);
				if($failure !== null){
					$failures[] = $failure;
				}
			}
		}
		return $failures;
	}

	private function chunkHasPersistentObjects(FullChunk $chunk) : bool{
		if(count($chunk->getTiles()) > 0){
			return true;
		}
		foreach($chunk->getEntities() as $entity){
			if(!$entity instanceof Player){
				return true;
			}
		}
		return false;
	}

	private function saveLoadedChunk(FullChunk $chunk) : ?string{
		$x = $chunk->getX();
		$z = $chunk->getZ();
		try{
			if($this->provider->setChunk($x, $z, $chunk) === false or $this->provider->saveChunk($x, $z) === false){
				throw new ChunkException("provider refused to save chunk");
			}
			$chunk->setChanged(false);
			return null;
		}catch(\Throwable $e){
			$chunk->setChanged();
			$message = "[$x, $z]: " . $e->getMessage();
			$this->logChunkError("save", $message);
			return $message;
		}
	}

	private function logChunkError(string $operation, string $message){
		$now = microtime(true);
		if(($this->chunkErrorLogAt[$operation] ?? 0) <= $now){
			$this->chunkErrorLogAt[$operation] = $now + self::CHUNK_RETRY_DELAY;
			$this->server->getLogger()->error("World [{$this->folderName}] chunk $operation failed: $message");
		}
	}

	/**
	 * @param Vector3 $pos
	 */
	public function updateAround(Vector3 $pos){
		$this->server->getPluginManager()->callEvent($ev = new BlockUpdateEvent($this->getBlock($this->temporalVector->setComponents($pos->x, $pos->y - 1, $pos->z))));
		if(!$ev->isCancelled()){
			$ev->getBlock()->onUpdate(self::BLOCK_UPDATE_NORMAL);
		}

		$this->server->getPluginManager()->callEvent($ev = new BlockUpdateEvent($this->getBlock($this->temporalVector->setComponents($pos->x, $pos->y + 1, $pos->z))));
		if(!$ev->isCancelled()){
			$ev->getBlock()->onUpdate(self::BLOCK_UPDATE_NORMAL);
		}

		$this->server->getPluginManager()->callEvent($ev = new BlockUpdateEvent($this->getBlock($this->temporalVector->setComponents($pos->x - 1, $pos->y, $pos->z))));
		if(!$ev->isCancelled()){
			$ev->getBlock()->onUpdate(self::BLOCK_UPDATE_NORMAL);
		}

		$this->server->getPluginManager()->callEvent($ev = new BlockUpdateEvent($this->getBlock($this->temporalVector->setComponents($pos->x + 1, $pos->y, $pos->z))));
		if(!$ev->isCancelled()){
			$ev->getBlock()->onUpdate(self::BLOCK_UPDATE_NORMAL);
		}

		$this->server->getPluginManager()->callEvent($ev = new BlockUpdateEvent($this->getBlock($this->temporalVector->setComponents($pos->x, $pos->y, $pos->z - 1))));
		if(!$ev->isCancelled()){
			$ev->getBlock()->onUpdate(self::BLOCK_UPDATE_NORMAL);
		}

		$this->server->getPluginManager()->callEvent($ev = new BlockUpdateEvent($this->getBlock($this->temporalVector->setComponents($pos->x, $pos->y, $pos->z + 1))));
		if(!$ev->isCancelled()){
			$ev->getBlock()->onUpdate(self::BLOCK_UPDATE_NORMAL);
		}
	}

	/**
	 * @param Vector3 $pos
	 * @param int     $delay
	 */
	public function scheduleUpdate(Vector3 $pos, $delay){
		if(isset($this->updateQueueIndex[$index = Level::blockHash($pos->x, $pos->y, $pos->z)]) and $this->updateQueueIndex[$index] <= $delay){
			return;
		}
		$this->updateQueueIndex[$index] = $delay;
		$this->updateQueue->insert(new Vector3((int) $pos->x, (int) $pos->y, (int) $pos->z), (int) $delay + $this->server->getTick());
	}

	/**
	 * 移植自 lycore\level\Level，用于红石查询引擎。
	 */
	public function isBlockTickPending(Vector3 $pos, Block $block = null){
		return isset($this->updateQueueIndex[Level::blockHash($pos->x, $pos->y, $pos->z)]);
	}

	public function getRedstonePower(Vector3 $pos, $face){
		$block = $this->getBlock($pos);
		if($block->isPowerSource()){
			return $block->getWeakPower($face);
		}

		return $block->isNormalBlock() ? $this->getStrongPower($pos) : $block->getWeakPower($face);
	}

	public function isSidePowered(Vector3 $pos, $face) : bool{
		return $this->getRedstonePower($pos, $face) > 0;
	}

	public function getStrongPower(Vector3 $pos, $direction = null){
		if($direction !== null){
			return $this->getBlock($pos)->getStrongPower($direction);
		}

		$power = 0;
		foreach(Block::BLOCK_SIDES as $side){
			$sidePower = $this->getBlock($pos->getSide($side))->getStrongPower($side);
			if($sidePower >= 15){
				return 15;
			}
			if($sidePower > $power){
				$power = $sidePower;
			}
		}

		return $power;
	}

	public function isBlockPowered(Vector3 $pos){
		foreach(Block::BLOCK_SIDES as $side){
			if($this->getRedstonePower($pos->getSide($side), $side) > 0){
				return true;
			}
		}

		return false;
	}

	public function updateAroundRedstone(Vector3 $pos, $ignoredFace = null){
		$ignoredFaces = $ignoredFace === null ? [] : (is_array($ignoredFace) ? $ignoredFace : [$ignoredFace]);
		$isRootUpdate = $this->redstoneUpdateDepth === 0;
		++$this->redstoneUpdateDepth;

		try{
			foreach(Block::BLOCK_SIDES as $side){
				if(in_array($side, $ignoredFaces, true)){
					continue;
				}
				$sidePos = $pos->getSide($side);
				$hash = self::blockHash($sidePos->x, $sidePos->y, $sidePos->z);
				$count = isset($this->currentRedstoneUpdate[$hash]) ? $this->currentRedstoneUpdate[$hash] + 1 : 1;
				if($count >= 64){
					continue;
				}
				$this->currentRedstoneUpdate[$hash] = $count;
				$block = $this->getBlock($sidePos);
				if(method_exists($block, "onNeighborChange")){
					$block->onNeighborChange(Vector3::getOppositeSide($side));
				}
				$block->onUpdate(self::BLOCK_UPDATE_REDSTONE);
			}
		}finally{
			--$this->redstoneUpdateDepth;
			if($isRootUpdate){
				$this->currentRedstoneUpdate = [];
				$this->redstoneUpdateDepth = 0;
			}
		}
	}

	public function checkAndHandleHighFrequencyRedstoneTransition(Vector3 $pos, string $stateKey) : bool{
		return false;
	}

	/**
	 * @param AxisAlignedBB $bb
	 * @param bool          $targetFirst
	 *
	 * @return Block[]
	 */
	public function getCollisionBlocks(AxisAlignedBB $bb, $targetFirst = false){
		$minX = Math::floorFloat($bb->minX);
		$minY = Math::floorFloat($bb->minY);
		$minZ = Math::floorFloat($bb->minZ);
		$maxX = Math::ceilFloat($bb->maxX);
		$maxY = Math::ceilFloat($bb->maxY);
		$maxZ = Math::ceilFloat($bb->maxZ);

		$collides = [];

		if($targetFirst){
			for($z = $minZ; $z <= $maxZ; ++$z){
				for($x = $minX; $x <= $maxX; ++$x){
					for($y = $minY; $y <= $maxY; ++$y){
						$block = $this->getBlock($this->temporalVector->setComponents($x, $y, $z));
						if($block->getId() !== 0 and $block->collidesWithBB($bb)){
							return [$block];
						}
					}
				}
			}
		}else{
			for($z = $minZ; $z <= $maxZ; ++$z){
				for($x = $minX; $x <= $maxX; ++$x){
					for($y = $minY; $y <= $maxY; ++$y){
						$block = $this->getBlock($this->temporalVector->setComponents($x, $y, $z));
						if($block->getId() !== 0 and $block->collidesWithBB($bb)){
							$collides[] = $block;
						}
					}
				}
			}
		}


		return $collides;
	}

	/**
	 * @param Vector3 $pos
	 *
	 * @return bool
	 */
	public function isFullBlock(Vector3 $pos){
		if($pos instanceof Block){
			if($pos->isSolid()){
				return true;
			}
			$bb = $pos->getBoundingBox();
		}else{
			$bb = $this->getBlock($pos)->getBoundingBox();
		}

		return $bb !== null and $bb->getAverageEdgeLength() >= 1;
	}

	/**
	 * @param Entity        $entity
	 * @param AxisAlignedBB $bb
	 * @param boolean       $entities
	 *
	 * @return AxisAlignedBB[]
	 */
	public function getCollisionCubes(Entity $entity, AxisAlignedBB $bb, $entities = true){
		$minX = Math::floorFloat($bb->minX);
		// 栅栏、墙等可以伸出方块顶面。
		$minY = Math::floorFloat($bb->minY) - 1;
		$minZ = Math::floorFloat($bb->minZ);
		$maxX = Math::ceilFloat($bb->maxX);
		$maxY = Math::ceilFloat($bb->maxY);
		$maxZ = Math::ceilFloat($bb->maxZ);

		$collides = [];

		for($z = $minZ; $z <= $maxZ; ++$z){
			for($x = $minX; $x <= $maxX; ++$x){
				for($y = $minY; $y <= $maxY; ++$y){
					$block = $this->getBlock($this->temporalVector->setComponents($x, $y, $z));
					if(!$block->canPassThrough() and $block->collidesWithBB($bb)){
						$collides[] = $block->getBoundingBox();
					}
				}
			}
		}

		if($entities){
			foreach($this->getCollidingEntities($bb->grow(0.25, 0.25, 0.25), $entity) as $ent){
				$collides[] = clone $ent->boundingBox;
			}
		}

		return $collides;
	}

	/*
	public function rayTraceBlocks(Vector3 $pos1, Vector3 $pos2, $flag = false, $flag1 = false, $flag2 = false){
		if(!is_nan($pos1->x) and !is_nan($pos1->y) and !is_nan($pos1->z)){
			if(!is_nan($pos2->x) and !is_nan($pos2->y) and !is_nan($pos2->z)){
				$x1 = (int) $pos1->x;
				$y1 = (int) $pos1->y;
				$z1 = (int) $pos1->z;
				$x2 = (int) $pos2->x;
				$y2 = (int) $pos2->y;
				$z2 = (int) $pos2->z;

				$block = $this->getBlock(Vector3::createVector($x1, $y1, $z1));

				if(!$flag1 or $block->getBoundingBox() !== null){
					$ob = $block->calculateIntercept($pos1, $pos2);
					if($ob !== null){
						return $ob;
					}
				}

				$movingObjectPosition = null;

				$k = 200;

				while($k-- >= 0){
					if(is_nan($pos1->x) or is_nan($pos1->y) or is_nan($pos1->z)){
						return null;
					}

					if($x1 === $x2 and $y1 === $y2 and $z1 === $z2){
						return $flag2 ? $movingObjectPosition : null;
					}

					$flag3 = true;
					$flag4 = true;
					$flag5 = true;

					$i = 999;
					$j = 999;
					$k = 999;

					if($x1 > $x2){
						$i = $x2 + 1;
					}elseif($x1 < $x2){
						$i = $x2;
					}else{
						$flag3 = false;
					}

					if($y1 > $y2){
						$j = $y2 + 1;
					}elseif($y1 < $y2){
						$j = $y2;
					}else{
						$flag4 = false;
					}

					if($z1 > $z2){
						$k = $z2 + 1;
					}elseif($z1 < $z2){
						$k = $z2;
					}else{
						$flag5 = false;
					}

					//TODO
				}
			}
		}
	}
	*/

	public function getFullLight(Vector3 $pos){
		if($pos->y < 0){
			return 0;
		}
		if($pos->y >= 128){
			// Above the build limit the overworld has unobstructed sky; the Nether has none.
			return $this->dimension === self::DIMENSION_NORMAL ? 15 : 0;
		}
		$chunk = $this->getChunk((int) $pos->x >> 4, (int) $pos->z >> 4, false);
		$level = 0;
		if($chunk instanceof FullChunk){
			$y = (int) $pos->y;
			$level = $chunk->getBlockSkyLight(((int) $pos->x & 0x0f), $y, ((int) $pos->z & 0x0f));
			//TODO: decrease light level by time of day
			if($level < 15){
				$level = max($level, $chunk->getBlockLight(((int) $pos->x & 0x0f), $y, ((int) $pos->z & 0x0f)));
			}
		}

		return $level;
	}

	/**
	 * @param $x
	 * @param $y
	 * @param $z
	 *
	 * @return int bitmap, (id << 4) | data
	 */
	public function getFullBlock($x, $y, $z){
		if($y < 0 or $y >= 128 or ($chunk = $this->getChunk((int) $x >> 4, (int) $z >> 4, false)) === null){
			return 0;
		}
		return $chunk->getFullBlock((int) $x & 0x0f, (int) $y, (int) $z & 0x0f);
	}

	/**
	 * Gets the Block object on the Vector3 location
	 *
	 * @param Vector3 $pos
	 * @param boolean $cached
	 *
	 * @return Block
	 */
	public function getBlock(Vector3 $pos, $cached = true){
		//保留虚拟调度：Vector3 子类可覆盖 floor()；不能改成标量 floor() 绕过。
		$pos = $pos->floor();
		return $this->getBlockInternal($pos->x, $pos->y, $pos->z, $cached);
	}

	/**
	 * 整数坐标版本的 getBlock()，供 AI 等热路径使用：不构造 Vector3，也不调用 floor()。
	 * 语义与 getBlock() 完全一致（含方块缓存与越界处理），只是坐标必须是方块整数坐标。
	 *
	 * @param int  $x
	 * @param int  $y
	 * @param int  $z
	 * @param bool $cached
	 *
	 * @return Block
	 */
	public function getBlockAt(int $x, int $y, int $z, $cached = true){
		return $this->getBlockInternal($x, $y, $z, $cached);
	}

	/**
	 * getBlock()/getBlockAt() 共用的标量实现。参数不加类型约束，
	 * 以保留 getBlock() 对覆盖 floor() 返回值的原始处理方式。
	 *
	 * @param int|float $x
	 * @param int|float $y
	 * @param int|float $z
	 * @param bool      $cached
	 *
	 * @return Block
	 */
	private function getBlockInternal($x, $y, $z, $cached){
		$index = Level::blockHash($x, $y, $z);
		if($cached and isset($this->blockCache[$index]) and ($block = $this->blockCache[$index])->y == $y){
			return $block;
		}
		$validY = $y >= 0 && $y < 128;
		if($validY and isset($this->chunks[$chunkIndex = Level::chunkHash((int) $x >> 4, (int) $z >> 4)])){
			$fullState = $this->chunks[$chunkIndex]->getFullBlock((int) $x & 0x0f, (int) $y & 0x7f, (int) $z & 0x0f);
		}else{
			$fullState = 0;
		}

		$block = clone $this->blockStates[$fullState & 0xfff];

		$block->x = $x;
		$block->y = $y;
		$block->z = $z;
		$block->level = $this;

		// blockHash 只保留 7 位 Y；不要让越界空气覆盖同列的有效高度。
		if($validY){
			$this->blockCacheByChunk[$chunkIndex][$index] = true;
			$this->blockCache[$index] = $block;
		}
		return $block;
	}

	public function updateAllLight(Vector3 $pos){
		$this->updateBlockSkyLight($pos->x, $pos->y, $pos->z);
		$this->updateBlockLight($pos->x, $pos->y, $pos->z);
	}

	public function updateBlockSkyLight($x, $y, $z){
		//B6: 天空光改动先入队，由 executeQueuedLightUpdates() 在 tick 内统一排空。
		//默认关闭（chunk-ticking.light-updates），关闭时保持历史行为：不更新天空光。
		if(!$this->useQueuedLightUpdates()){
			return;
		}

		if($y < 0 or $y >= 128){
			return;
		}

		$x = (int) $x;
		$y = (int) $y;
		$z = (int) $z;

		$chunk = $this->getChunk($x >> 4, $z >> 4, false);
		if(!($chunk instanceof FullChunk)){
			return;
		}

		if($this->skyLightUpdate === null){
			$this->skyLightUpdate = new SkyLightUpdate($this);
		}

		//整列重算：从顶部按方块透光率衰减，再交给队列做水平扩散
		$localX = $x & 0x0f;
		$localZ = $z & 0x0f;
		$light = 15;
		for($currentY = 127; $currentY >= 0; --$currentY){
			$blockId = $chunk->getBlockId($localX, $currentY, $localZ);
			if($blockId !== Block::AIR){
				$light -= self::getSpreadLightReduction($blockId);
				if($light < 0){
					$light = 0;
				}
			}

			$this->skyLightUpdate->setAndUpdateLight($x, $currentY, $z, $light);
		}
	}

	/**
	 * B6: 与 InCore-II 同名的开关，缺省关闭，避免默认改写世界光照数据。
	 */
	private function useQueuedLightUpdates() : bool{
		return (bool) $this->getServer()->getProperty("chunk-ticking.light-updates", false);
	}

	/**
	 * B6: 方块对天空光的透光衰减（1-15）。
	 */
	private static function getSpreadLightReduction($blockId) : int{
		if(!isset(Block::$lightFilter[$blockId])){
			return 15;
		}

		$filter = (int) Block::$lightFilter[$blockId];
		if($filter < 1){
			return 1;
		}
		if($filter > 15){
			return 15;
		}

		return $filter;
	}

	/**
	 * B6: 排空队列中积压的天空光更新；没有待处理项时是空操作。
	 */
	public function executeQueuedLightUpdates(){
		if($this->skyLightUpdate !== null){
			$this->skyLightUpdate->execute();
			$this->skyLightUpdate = null;
		}
	}

	public function updateBlockLight($x, $y, $z){
		if($y < 0 or $y >= 128){
			return;
		}

		$x = (int) $x;
		$y = (int) $y;
		$z = (int) $z;
		$lightPropagationQueue = new \SplQueue();
		$lightRemovalQueue = new \SplQueue();
		$visited = [];
		$removalVisited = [];

		$oldLevel = $this->getBlockLightAt($x, $y, $z);
		$newLevel = (int) Block::$light[$this->getBlockIdAt($x, $y, $z)];

		if($oldLevel !== $newLevel){
			$this->setBlockLightAt($x, $y, $z, $newLevel);

			if($newLevel < $oldLevel){
				$removalVisited[Level::blockHash($x, $y, $z)] = true;
				$lightRemovalQueue->enqueue([new Vector3($x, $y, $z), $oldLevel]);
			}else{
				$visited[Level::blockHash($x, $y, $z)] = true;
				$lightPropagationQueue->enqueue(new Vector3($x, $y, $z));
			}
		}

		while(!$lightRemovalQueue->isEmpty()){
			/** @var Vector3 $node */
			$val = $lightRemovalQueue->dequeue();
			$node = $val[0];
			$lightLevel = $val[1];

			$this->computeRemoveBlockLight($node->x - 1, $node->y, $node->z, $lightLevel, $lightRemovalQueue, $lightPropagationQueue, $removalVisited, $visited);
			$this->computeRemoveBlockLight($node->x + 1, $node->y, $node->z, $lightLevel, $lightRemovalQueue, $lightPropagationQueue, $removalVisited, $visited);
			$this->computeRemoveBlockLight($node->x, $node->y - 1, $node->z, $lightLevel, $lightRemovalQueue, $lightPropagationQueue, $removalVisited, $visited);
			$this->computeRemoveBlockLight($node->x, $node->y + 1, $node->z, $lightLevel, $lightRemovalQueue, $lightPropagationQueue, $removalVisited, $visited);
			$this->computeRemoveBlockLight($node->x, $node->y, $node->z - 1, $lightLevel, $lightRemovalQueue, $lightPropagationQueue, $removalVisited, $visited);
			$this->computeRemoveBlockLight($node->x, $node->y, $node->z + 1, $lightLevel, $lightRemovalQueue, $lightPropagationQueue, $removalVisited, $visited);
		}

		while(!$lightPropagationQueue->isEmpty()){
			/** @var Vector3 $node */
			$node = $lightPropagationQueue->dequeue();

			$lightLevel = $this->getBlockLightAt($node->x, $node->y, $node->z) - (int) Block::$lightFilter[$this->getBlockIdAt($node->x, $node->y, $node->z)];

			if($lightLevel >= 1){
				$this->computeSpreadBlockLight($node->x - 1, $node->y, $node->z, $lightLevel, $lightPropagationQueue, $visited);
				$this->computeSpreadBlockLight($node->x + 1, $node->y, $node->z, $lightLevel, $lightPropagationQueue, $visited);
				$this->computeSpreadBlockLight($node->x, $node->y - 1, $node->z, $lightLevel, $lightPropagationQueue, $visited);
				$this->computeSpreadBlockLight($node->x, $node->y + 1, $node->z, $lightLevel, $lightPropagationQueue, $visited);
				$this->computeSpreadBlockLight($node->x, $node->y, $node->z - 1, $lightLevel, $lightPropagationQueue, $visited);
				$this->computeSpreadBlockLight($node->x, $node->y, $node->z + 1, $lightLevel, $lightPropagationQueue, $visited);
			}
		}
	}

	private function computeRemoveBlockLight($x, $y, $z, $currentLight, \SplQueue $queue, \SplQueue $spreadQueue, array &$visited, array &$spreadVisited){
		$current = $this->getBlockLightAt($x, $y, $z);

		if($current !== 0 and $current < $currentLight){
			$this->setBlockLightAt($x, $y, $z, 0);

			if(!isset($visited[$index = Level::blockHash($x, $y, $z)])){
				$visited[$index] = true;
				if($current > 1){
					$queue->enqueue([new Vector3($x, $y, $z), $current]);
				}
			}
		}elseif($current >= $currentLight){
			if(!isset($spreadVisited[$index = Level::blockHash($x, $y, $z)])){
				$spreadVisited[$index] = true;
				$spreadQueue->enqueue(new Vector3($x, $y, $z));
			}
		}
	}

	private function computeSpreadBlockLight($x, $y, $z, $currentLight, \SplQueue $queue, array &$visited){
		if($y < 0 or $y >= 128){
			return;
		}
		$current = $this->getBlockLightAt($x, $y, $z);

		if($current < $currentLight){
			$this->setBlockLightAt($x, $y, $z, $currentLight);

			if(!isset($visited[$index = Level::blockHash($x, $y, $z)])){
				$visited[$index] = true;
				if($currentLight > 1){
					$queue->enqueue(new Vector3($x, $y, $z));
				}
			}
		}
	}

	/**
	 * Sets on Vector3 the data from a Block object,
	 * does block updates and puts the changes to the send queue.
	 *
	 * If $direct is true, it'll send changes directly to players. if false, it'll be queued
	 * and the best way to send queued changes will be done in the next tick.
	 * This way big changes can be sent on a single chunk update packet instead of thousands of packets.
	 *
	 * If $update is true, it'll get the neighbour blocks (6 sides) and update them.
	 * If you are doing big changes, you might want to set this to false, then update manually.
	 *
	 * @param Vector3 $pos
	 * @param Block   $block
	 * @param bool    $direct @deprecated
	 * @param bool    $update
	 *
	 * @return bool Whether the block has been updated or not
	 */
	public function setBlock(Vector3 $pos, Block $block, $direct = false, $update = true){
		$pos = $pos->floor();
		if($pos->y < 0 or $pos->y >= 128){
			return false;
		}

		$chunk = $this->getChunk((int) $pos->x >> 4, (int) $pos->z >> 4, true);
		if($chunk === null){
			return false;
		}

		if($chunk->setBlock(((int) $pos->x & 0x0f), ((int) $pos->y & 0x7f), ((int) $pos->z & 0x0f), $block->getId(), $block->getDamage())){
			if(!($pos instanceof Position)){
				$pos = $this->temporalPosition->setComponents($pos->x, $pos->y, $pos->z);
			}

			$block->position($pos);
			$index = Level::chunkHash((int) $pos->x >> 4, (int) $pos->z >> 4);
			$this->invalidateBlockCache($index, Level::blockHash($pos->x, $pos->y, $pos->z));

			if($direct === true){
				$this->sendBlocks($this->getChunkPlayers((int) $pos->x >> 4, (int) $pos->z >> 4), [$block], UpdateBlockPacket::FLAG_ALL_PRIORITY);
				unset($this->chunkCache[$index]);

				// 反矿透：客户端收到的是混淆后的区块。方块被移除后，六个面会新暴露，
				// 如果不主动发送真实方块，客户端会把新暴露的假矿一直保留到该格自身更新。
				if($block->getId() === Block::AIR){
					$this->sendAntiXrayNeighborUpdates($pos);
				}
			}else{
				if(!isset($this->changedBlocks[$index])){
					$this->changedBlocks[$index] = [];
				}

				$this->changedBlocks[$index][Level::blockHash($block->x, $block->y, $block->z)] = clone $block;
			}

			foreach($this->getChunkLoaders((int) $pos->x >> 4, (int) $pos->z >> 4) as $loader){
				$loader->onBlockChanged($block);
			}

			if($update === true){
				$this->updateAllLight($block);

				$this->server->getPluginManager()->callEvent($ev = new BlockUpdateEvent($block));
				if(!$ev->isCancelled()){
					foreach($this->getNearbyEntities(new AxisAlignedBB($block->x - 1, $block->y - 1, $block->z - 1, $block->x + 1, $block->y + 1, $block->z + 1)) as $entity){
						$entity->scheduleUpdate();
					}
					$ev->getBlock()->onUpdate(self::BLOCK_UPDATE_NORMAL);
				}

				$this->updateAround($pos);
			}

			return true;
		}

		return false;
	}

	/**
	 * @param Vector3 $source
	 * @param Item    $item
	 * @param Vector3 $motion
	 * @param int     $delay
	 */
	public function dropItem(Vector3 $source, Item $item, Vector3 $motion = null, $delay = 10){
		$motion = $motion === null ? new Vector3(lcg_value() * 0.2 - 0.1, 0.2, lcg_value() * 0.2 - 0.1) : $motion;
		$itemTag = NBT::putItemHelper($item);
		$itemTag->setName("Item");

		if($item->getId() > 0 and $item->getCount() > 0){
			$itemEntity = Entity::createEntity("Item", $this->getChunk((int) $source->getX() >> 4, (int) $source->getZ() >> 4, true), new CompoundTag("", [
				"Pos" => new ListTag("Pos", [
					new DoubleTag("", $source->getX()),
					new DoubleTag("", $source->getY()),
					new DoubleTag("", $source->getZ())
				]),

				"Motion" => new ListTag("Motion", [
					new DoubleTag("", $motion->x),
					new DoubleTag("", $motion->y),
					new DoubleTag("", $motion->z)
				]),
				"Rotation" => new ListTag("Rotation", [
					new FloatTag("", lcg_value() * 360),
					new FloatTag("", 0)
				]),
				"Health" => new ShortTag("Health", 5),
				"Item" => $itemTag,
				"PickupDelay" => new ShortTag("PickupDelay", $delay)
			]));

			$itemEntity->spawnToAll();
		}
	}

	/**
	 * Tries to break a block using a item, including Player time checks if available
	 * It'll try to lower the durability if Item is a tool, and set it to Air if broken.
	 *
	 * @param Vector3 $vector
	 * @param Item    &$item (if null, can break anything)
	 * @param Player  $player
	 * @param bool    $createParticles
	 *
	 * @return boolean
	 */
	public function useBreakOn(Vector3 $vector, Item &$item = null, Player $player = null, $createParticles = false){
		$target = $this->getBlock($vector);

		if($item === null){
			$item = Item::get(Item::AIR, 0, 0);
		}

		if($player !== null){
			$ev = new BlockBreakEvent($player, $target, $item, $player->isCreative() ? true : false);

			if($player->isAdventure() or $player->isSpectator() or ($player->isSurvival() and $item instanceof Item and !$target->isBreakable($item))){
				$ev->setCancelled();
			}elseif(!$player->isOp() and ($distance = $this->server->getSpawnRadius()) > -1){
				if($this->isSpawnProtectedLocation($target)){ //set it to cancelled so plugins can bypass this
					$ev->setCancelled();
				}
			}
			$this->server->getPluginManager()->callEvent($ev);
			if($ev->isCancelled()){
				return false;
			}

			// 反作弊：方块破坏检测（距离 / 透视）
			if(($ac = $this->server->getAntiCheat()) !== null){
				$ac->onBlockBreak($player, $target);
			}

			/*
			$breakTime = $target->getBreakTime($item);

			if($player->isCreative() and $breakTime > 0.15){
				$breakTime = 0.15;
			}

			if($player->hasEffect(Effect::SWIFTNESS)){
				$breakTime *= 1 - (0.2 * ($player->getEffect(Effect::SWIFTNESS)->getAmplifier() + 1));
			}

			if($player->hasEffect(Effect::MINING_FATIGUE)){
				$breakTime *= 1 + (0.3 * ($player->getEffect(Effect::MINING_FATIGUE)->getAmplifier() + 1));
			}

			$breakTime -= 0.05; //1 tick compensation

			if(!$ev->getInstaBreak() and ($player->lastBreak + $breakTime) > microtime(true)){
				return false;
			}
			*/

			$player->lastBreak = microtime(true);

			$drops = $ev->getDrops();

			if($player->isSurvival() and $this->getServer()->expEnabled){
				$exp = 0;
				if($item->getEnchantmentLevel(Enchantment::TYPE_MINING_SILK_TOUCH) === 0){
					switch($target->getId()){
						case Block::COAL_ORE:
							$exp = mt_rand(0, 2);
							break;
						case Block::DIAMOND_ORE:
						case Block::EMERALD_ORE:
							$exp = mt_rand(3, 7);
							break;
						case Block::NETHER_QUARTZ_ORE:
						case Block::LAPIS_ORE:
							$exp = mt_rand(2, 5);
							break;
						case Block::REDSTONE_ORE:
						case Block::GLOWING_REDSTONE_ORE:
							$exp = mt_rand(1, 5);
							break;
					}
				}
				switch($target->getId()){
					case Block::MONSTER_SPAWNER:
						$exp = mt_rand(15, 43);
						break;
				}
				if($exp > 0){$this->spawnXPOrb($vector->add(0, 1, 0), $exp);}
			}

		}elseif($item !== null and !$target->isBreakable($item)){
			return false;
		}else{
			$drops = $target->getDrops($item); //Fixes tile entities being deleted before getting drops
			foreach($drops as $k => $i){
				if((isset ($i[0])) && (isset ($i[1])) && (isset ($i[2]))) $drops[$k] = Item::get($i[0], $i[1], $i[2]);
			}
		}

		$above = $this->getBlock(new Vector3($target->x, $target->y + 1, $target->z));
		if($above !== null){
			if($above->getId() === Item::FIRE){
				$this->setBlock($above, new Air(), true);
			}
		}

		$tag = $item->getNamedTagEntry("CanDestroy");
		if($tag instanceof ListTag){
			$canBreak = false;
			foreach($tag as $v){
				if($v instanceof StringTag){
					$entry = Item::fromString($v->getValue());
					if($entry->getId() > 0 and $entry->getBlock() !== null and $entry->getBlock()->getId() === $target->getId()){
						$canBreak = true;
						break;
					}
				}
			}

			if(!$canBreak){
				return false;
			}
		}

		if($createParticles){
			$players = $this->getChunkPlayers((int) $target->x >> 4, (int) $target->z >> 4);
			/*if($player !== null){
				unset($players[$player->getLoaderId()]);
			}*/

			$this->addParticle(new DestroyBlockParticle($target->add(0.5), $target), $players);
		}

		$target->onBreak($item);

		$tile = $this->getTile($target);
		if($tile !== null){
			if($tile instanceof InventoryHolder){
				if($tile instanceof Chest){
					$tile->unpair();
				}

				foreach($tile->getInventory()->getContents() as $chestItem){
					$this->dropItem($target, $chestItem);
				}
			}

			$tile->close();
		}

		if($item !== null){
			$item->useOn($target);
			if($item->isTool() and $item->getDamage() >= $item->getMaxDurability()){
				$item = Item::get(Item::AIR, 0, 0);
			}
		}

		if($player === null or $player->isSurvival()){
			foreach($drops as $drop){
				if($drop->getCount() > 0){
					$this->dropItem($vector->add(0.5, 0.5, 0.5), $drop);
				}
			}
		}

		return true;
	}

	/**
	 * Uses a item on a position and face, placing it or activating the block
	 *
	 * @param Vector3 $vector
	 * @param Item    $item
	 * @param int     $face
	 * @param float   $fx     default 0.0
	 * @param float   $fy     default 0.0
	 * @param float   $fz     default 0.0
	 * @param Player  $player default null
	 *
	 * @return boolean
	 */
	public function useItemOn(Vector3 $vector, Item &$item, $face, $fx = 0.0, $fy = 0.0, $fz = 0.0, Player $player = null){
		$target = $this->getBlock($vector);
		$block = $target->getSide($face);

		if($block->y > 127 or $block->y < 0){
			return false;
		}

		if($target->getId() === Item::AIR){
			return false;
		}

		$skipProtocolTargetActivation = false;
		$allowLegacyMappedBlockActivation = false;
		$protocolHiddenHeldItem = false;
		if($player !== null){
			$protocol = (int) $player->getProtocol();
			if(ProtocolCompatibility::isProtocol012($protocol) or ProtocolCompatibility::isProtocol013($protocol)){
				$normalizedItem = ProtocolCompatibility::normalizeClientItemForProtocol($protocol, $item);
				if($normalizedItem !== $item){
					$item = $normalizedItem;
				}

				$itemMeta = $item->getDamage();
				$protocolHiddenHeldItem = ProtocolCompatibility::isHiddenItemForProtocol($protocol, $item->getId(), $itemMeta === null ? 0 : (int) $itemMeta);
				if($protocolHiddenHeldItem and ProtocolCompatibility::hasLegacyItemSurrogateForProtocol($protocol, $item)){
					$protocolHiddenHeldItem = false;
				}
				if(
					($protocolHiddenHeldItem and $target->getId() !== Block::SIGN_POST and $target->getId() !== Block::WALL_SIGN) or
					ProtocolCompatibility::isHiddenBlockIdForProtocol($protocol, $target->getId(), $target->getDamage()) or
					ProtocolCompatibility::isHiddenBlockIdForProtocol($protocol, $block->getId(), $block->getDamage())
				){
					return false;
				}
				$allowLegacyMappedBlockActivation = ProtocolCompatibility::shouldAllowLegacyMappedBlockActivation($protocol, $target->getId());
				$skipProtocolTargetActivation = ProtocolCompatibility::isRestrictedBlockStateForProtocol($protocol, $target->getId(), $target->getDamage()) and
					!$allowLegacyMappedBlockActivation;
			}
		}

		if($player !== null){
			$ev = new PlayerInteractEvent($player, $item, $target, $face, $target->getId() === 0 ? PlayerInteractEvent::RIGHT_CLICK_AIR : PlayerInteractEvent::RIGHT_CLICK_BLOCK);
			if(!$player->isOp() and ($distance = $this->server->getSpawnRadius()) > -1){
				if($this->isSpawnProtectedLocation($target)){ //set it to cancelled so plugins can bypass this
					$ev->setCancelled();
				}
			}
			if($player->isAdventure() or $player->isSpectator()){
				$ev->setCancelled();
			}
			$this->server->getPluginManager()->callEvent($ev);
			if(!$ev->isCancelled()){
				if($protocolHiddenHeldItem){
					return true;
				}
				$target->onUpdate(self::BLOCK_UPDATE_TOUCH);
				if(!$player->isSneaking() or $allowLegacyMappedBlockActivation){
					if(!$skipProtocolTargetActivation and $target->canBeActivated() === true and $target->onActivate($item, $player) === true){
						if($item->getCount() <= 0){
							$item = Item::get(Item::AIR, 0, 0);
						}elseif($item->isTool() and $item->getDamage() >= $item->getMaxDurability()){
							$item = Item::get(Item::AIR, 0, 0);
						}
						return true;
					}
					if($item->canBeActivated() and $item->onActivate($this, $player, $block, $target, $face, $fx, $fy, $fz)){
						if($item->getCount() <= 0){
							$item = Item::get(Item::AIR, 0, 0);
							return true;
						}elseif($item->isTool() and $item->getDamage() >= $item->getMaxDurability()){
							$item = Item::get(Item::AIR, 0, 0);
							return true;
						}
					}
				}
				/*if(!$player->isSneaking() and $target->canBeActivated() === true and $target->onActivate($item, $player) === true){
					return true;
				}

				if(!$player->isSneaking() and $item->canBeActivated() and $item->onActivate($this, $player, $block, $target, $face, $fx, $fy, $fz)){
					if($item->getCount() <= 0){
						$item = Item::get(Item::AIR, 0, 0);

						return true;
					}
				}*/
			}else{
				return false;
			}
		}elseif($target->canBeActivated() === true and $target->onActivate($item, $player) === true){
			return true;
		}

		if($item->canBePlaced()){
			$hand = $item->getBlock();
			$hand->position($block);
		}else{
			return false;
		}

		if(!($block->canBeReplaced() === true or ($hand->getId() === Item::SLAB and $block->getId() === Item::SLAB))){
			return false;
		}

		if($target->canBeReplaced() === true){
			$block = $target;
			$hand->position($block);
			//$face = -1;
		}

		if($hand->isSolid() === true and $hand->getBoundingBox() !== null){
			$entities = $this->getCollidingEntities($hand->getBoundingBox());
			$realCount = 0;
			foreach($entities as $e){
				if($e instanceof Arrow or $e instanceof DroppedItem){
					continue;
				}
				++$realCount;
			}

			if($player !== null){
				if(($diff = $player->getNextPosition()->subtract($player->getPosition())) and $diff->lengthSquared() > 0.00001){
					$bb = $player->getBoundingBox()->getOffsetBoundingBox($diff->x, $diff->y, $diff->z);
					if($hand->getBoundingBox()->intersectsWith($bb)){
						++$realCount;
					}
				}
			}

			if($realCount > 0){
				return false; //Entity in block
			}
		}

		$tag = $item->getNamedTagEntry("CanPlaceOn");
		if($tag instanceof ListTag){
			$canPlace = false;
			foreach($tag as $v){
				if($v instanceof StringTag){
					$entry = Item::fromString($v->getValue());
					if($entry->getId() > 0 and $entry->getBlock() !== null and $entry->getBlock()->getId() === $target->getId()){
						$canPlace = true;
						break;
					}
				}
			}

			if(!$canPlace){
				return false;
			}
		}


		if($player !== null){
			$ev = new BlockPlaceEvent($player, $hand, $block, $target, $item);
			if(!$player->isOp() and ($distance = $this->server->getSpawnRadius()) > -1){
				if($this->isSpawnProtectedLocation($target)){ //set it to cancelled so plugins can bypass this
					$ev->setCancelled();
				}
			}
			$this->server->getPluginManager()->callEvent($ev);
			if($ev->isCancelled()){
				return false;
			}

			// 反作弊：方块放置距离检测
			if(($ac = $this->server->getAntiCheat()) !== null){
				$ac->onBlockPlace($player, $target);
			}
		}

		if($hand->place($item, $block, $target, $face, $fx, $fy, $fz, $player) === false){
			return false;
		}

		if($hand->getId() === Item::SIGN_POST or $hand->getId() === Item::WALL_SIGN){

			$nbt = new CompoundTag("", [
				"id" => new StringTag("id", Tile::SIGN),
				"x" => new IntTag("x", $block->x),
				"y" => new IntTag("y", $block->y),
				"z" => new IntTag("z", $block->z),
				"Text1" => new StringTag("Text1", ""),
				"Text2" => new StringTag("Text2", ""),
				"Text3" => new StringTag("Text3", ""),
				"Text4" => new StringTag("Text4", "")
			]);

			if($player !== null){
				$nbt->Creator = new StringTag("Creator", $player->getRawUniqueId());
			}

			if($item->hasCustomBlockData()){
				foreach($item->getCustomBlockData() as $key => $v){
					$nbt->{$key} = $v;
				}
			}

			Tile::createTile("Sign", $this->getChunk((int) $block->x >> 4, (int) $block->z >> 4), $nbt);
		}
		if ($player != null && $player->isCreative()) {
			$item->setCount($item->getCount());
		} else {
			$item->setCount($item->getCount() - 1);
		}
		if($item->getCount() <= 0){
			$item = Item::get(Item::AIR, 0, 0);
		}

		return true;
	}

	/**
	 * @param int $entityId
	 *
	 * @return Entity
	 */
	public function getEntity($entityId){
		return isset($this->entities[$entityId]) ? $this->entities[$entityId] : null;
	}

	/**
	 * Gets the list of all the entities in this level
	 *
	 * @return Entity[]
	 */
	public function getEntities(){
		return $this->entities;
	}

	/**
	 * Returns the entities colliding the current one inside the AxisAlignedBB
	 *
	 * @param AxisAlignedBB $bb
	 * @param Entity        $entity
	 *
	 * @return Entity[]
	 */
	public function getCollidingEntities(AxisAlignedBB $bb, Entity $entity = null){
		$nearby = [];

		if($entity === null or $entity->canCollide){
			$minX = Math::floorFloat(($bb->minX - 2) / 16);
			$maxX = Math::ceilFloat(($bb->maxX + 2) / 16);
			$minZ = Math::floorFloat(($bb->minZ - 2) / 16);
			$maxZ = Math::ceilFloat(($bb->maxZ + 2) / 16);

			for($x = $minX; $x <= $maxX; ++$x){
				for($z = $minZ; $z <= $maxZ; ++$z){
					foreach($this->getChunkEntities($x, $z) as $ent){
						if($entity == null){
							if($ent->boundingBox->intersectsWith($bb)){
								$nearby[] = $ent;
							}
						}elseif($entity instanceof Entity and $ent !== $entity and $entity->canCollideWith($ent)){
							if($ent->boundingBox->intersectsWith($bb)){
								$nearby[] = $ent;
							}
						}
					}
				}
			}
		}

		return $nearby;
	}

	/**
	 * Returns the entities near the current one inside the AxisAlignedBB
	 *
	 * @param AxisAlignedBB $bb
	 * @param Entity        $entity
	 *
	 * @return Entity[]
	 */
	public function getNearbyEntities(AxisAlignedBB $bb, Entity $entity = null){
		$nearby = [];

		$minX = Math::floorFloat(($bb->minX - 2) / 16);
		$maxX = Math::ceilFloat(($bb->maxX + 2) / 16);
		$minZ = Math::floorFloat(($bb->minZ - 2) / 16);
		$maxZ = Math::ceilFloat(($bb->maxZ + 2) / 16);

		for($x = $minX; $x <= $maxX; ++$x){
			for($z = $minZ; $z <= $maxZ; ++$z){
				foreach($this->getChunkEntities($x, $z) as $ent){
					if($ent !== $entity and $ent->boundingBox->intersectsWith($bb)){
						$nearby[] = $ent;
					}
				}
			}
		}

		return $nearby;
	}

	public function getNearbyExperienceOrb(AxisAlignedBB $bb){
		$nearby = [];

		foreach($this->getNearbyEntities($bb) as $entity){
			if($entity instanceof XPOrb){
				$nearby[] = $entity;
			}
		}

		return $nearby;
	}

	/**
	 * Returns a list of the Tile entities in this level
	 *
	 * @return Tile[]
	 */
	public function getTiles(){
		return $this->tiles;
	}

	/**
	 * @param $tileId
	 *
	 * @return Tile
	 */
	public function getTileById($tileId){
		return isset($this->tiles[$tileId]) ? $this->tiles[$tileId] : null;
	}

	/**
	 * Returns a list of the players in this level
	 *
	 * @return Player[]
	 */
	public function getPlayers(){
		return $this->players;
	}

	/**
	 * @return ChunkLoader[]
	 */
	public function getLoaders(){
		return $this->loaders;
	}

	/**
	 * Returns the Tile in a position, or null if not found
	 *
	 * @param Vector3 $pos
	 *
	 * @return Tile
	 */
	public function getTile(Vector3 $pos){
		$chunk = $this->getChunk((int) $pos->x >> 4, (int) $pos->z >> 4, false);

		if($chunk !== null){
			return $chunk->getTile(((int) $pos->x & 0x0f), ((int) $pos->y & 0xff), ((int) $pos->z & 0x0f));
		}

		return null;
	}

	/**
	 * Returns a list of the entities on a given chunk
	 *
	 * @param int $X
	 * @param int $Z
	 *
	 * @return Entity[]
	 */
	public function getChunkEntities($X, $Z){
		return ($chunk = $this->getChunk($X, $Z)) !== null ? $chunk->getEntities() : [];
	}

	/**
	 * Gives a list of the Tile entities on a given chunk
	 *
	 * @param int $X
	 * @param int $Z
	 *
	 * @return Tile[]
	 */
	public function getChunkTiles($X, $Z){
		return ($chunk = $this->getChunk($X, $Z)) !== null ? $chunk->getTiles() : [];
	}

	/**
	 * Gets the raw block ID. Raw block access reads 0 and ignores writes outside Y=0..127.
	 *
	 * @param int $x
	 * @param int $y
	 * @param int $z
	 *
	 * @return int 0-255
	 */
	public function getBlockIdAt(int $x, int $y, int $z) : int{
		if($y < 0 or $y >= 128 or ($chunk = $this->getChunk($x >> 4, $z >> 4, true)) === null){
			return 0;
		}

		return $chunk->getBlockId($x & 0x0f, $y, $z & 0x0f);
	}

	/**
	 * Sets the raw block id.
	 *
	 * @param int $x
	 * @param int $y
	 * @param int $z
	 * @param int $id 0-255
	 */
	public function setBlockIdAt(int $x, int $y, int $z, int $id){
		if($y < 0 or $y >= 128 or ($chunk = $this->getChunk($x >> 4, $z >> 4, true)) === null){
			return;
		}

		$index = Level::chunkHash($x >> 4, $z >> 4);
		$blockIndex = Level::blockHash($x, $y, $z);
		$this->invalidateBlockCache($index, $blockIndex);
		$chunk->setBlockId($x & 0x0f, $y, $z & 0x0f, $id & 0xff);

		if(!isset($this->changedBlocks[$index])){
			$this->changedBlocks[$index] = [];
		}
		$this->changedBlocks[$index][$blockIndex] = $v = new Vector3($x, $y, $z);
		foreach($this->getChunkLoaders($x >> 4, $z >> 4) as $loader){
			$loader->onBlockChanged($v);
		}
	}

	/**
	 * Gets the raw block extra data
	 *
	 * @param int $x
	 * @param int $y
	 * @param int $z
	 *
	 * @return int 16-bit
	 */
	public function getBlockExtraDataAt($x, $y, $z){
		if($y < 0 or $y >= 128 or ($chunk = $this->getChunk((int) $x >> 4, (int) $z >> 4, true)) === null){
			return 0;
		}
		return $chunk->getBlockExtraData((int) $x & 0x0f, (int) $y, (int) $z & 0x0f);
	}

	/**
	 * Sets the raw block metadata.
	 *
	 * @param int $x
	 * @param int $y
	 * @param int $z
	 * @param int $id
	 * @param int $data
	 */
	public function setBlockExtraDataAt($x, $y, $z, $id, $data){
		if($y < 0 or $y >= 128 or ($chunk = $this->getChunk((int) $x >> 4, (int) $z >> 4, true)) === null){
			return;
		}
		$chunk->setBlockExtraData((int) $x & 0x0f, (int) $y, (int) $z & 0x0f, ((int) $data << 8) | (int) $id);

		$this->sendBlockExtraData((int) $x, (int) $y, (int) $z, (int) $id, (int) $data);
	}

	/**
	 * Gets the raw block metadata
	 *
	 * @param int $x
	 * @param int $y
	 * @param int $z
	 *
	 * @return int 0-15
	 */
	public function getBlockDataAt(int $x, int $y, int $z) : int{
		if($y < 0 or $y >= 128 or ($chunk = $this->getChunk($x >> 4, $z >> 4, true)) === null){
			return 0;
		}
		return $chunk->getBlockData($x & 0x0f, $y, $z & 0x0f);
	}

	/**
	 * Sets the raw block metadata.
	 *
	 * @param int $x
	 * @param int $y
	 * @param int $z
	 * @param int $data 0-15
	 */
	public function setBlockDataAt(int $x, int $y, int $z, int $data){
		if($y < 0 or $y >= 128 or ($chunk = $this->getChunk($x >> 4, $z >> 4, true)) === null){
			return;
		}
		$index = Level::chunkHash($x >> 4, $z >> 4);
		$blockIndex = Level::blockHash($x, $y, $z);
		$this->invalidateBlockCache($index, $blockIndex);
		$chunk->setBlockData($x & 0x0f, $y, $z & 0x0f, $data & 0x0f);

		if(!isset($this->changedBlocks[$index])){
			$this->changedBlocks[$index] = [];
		}
		$this->changedBlocks[$index][$blockIndex] = $v = new Vector3($x, $y, $z);
		foreach($this->getChunkLoaders($x >> 4, $z >> 4) as $loader){
			$loader->onBlockChanged($v);
		}
	}

	/**
	 * Gets the raw block skylight level
	 *
	 * @param int $x
	 * @param int $y
	 * @param int $z
	 *
	 * @return int 0-15
	 */
	public function getBlockSkyLightAt($x, $y, $z){
		if($y < 0 or $y >= 128 or ($chunk = $this->getChunk((int) $x >> 4, (int) $z >> 4, true)) === null){
			return 0;
		}
		return $chunk->getBlockSkyLight((int) $x & 0x0f, (int) $y, (int) $z & 0x0f);
	}

	/**
	 * Sets the raw block skylight level.
	 *
	 * @param int $x
	 * @param int $y
	 * @param int $z
	 * @param int $level 0-15
	 */
	public function setBlockSkyLightAt($x, $y, $z, $level){
		if($y >= 0 and $y < 128 and ($chunk = $this->getChunk((int) $x >> 4, (int) $z >> 4, true)) !== null){
			$chunk->setBlockSkyLight((int) $x & 0x0f, (int) $y, (int) $z & 0x0f, (int) $level & 0x0f);
		}
	}

	/**
	 * Gets the raw block light level
	 *
	 * @param int $x
	 * @param int $y
	 * @param int $z
	 *
	 * @return int 0-15
	 */
	public function getBlockLightAt($x, $y, $z){
		if($y < 0 or $y >= 128 or ($chunk = $this->getChunk((int) $x >> 4, (int) $z >> 4, true)) === null){
			return 0;
		}
		return $chunk->getBlockLight((int) $x & 0x0f, (int) $y, (int) $z & 0x0f);
	}

	/**
	 * Sets the raw block light level.
	 *
	 * @param int $x
	 * @param int $y
	 * @param int $z
	 * @param int $level 0-15
	 */
	public function setBlockLightAt($x, $y, $z, $level){
		if($y >= 0 and $y < 128 and ($chunk = $this->getChunk((int) $x >> 4, (int) $z >> 4, true)) !== null){
			$chunk->setBlockLight((int) $x & 0x0f, (int) $y, (int) $z & 0x0f, (int) $level & 0x0f);
		}
	}

	/**
	 * @param int $x
	 * @param int $z
	 *
	 * @return int
	 */
	public function getBiomeId($x, $z){
		return $this->getChunk((int) $x >> 4, (int) $z >> 4, true)->getBiomeId((int) $x & 0x0f, (int) $z & 0x0f);
	}

	/**
	 * @param int $x
	 * @param int $z
	 *
	 * @return int[]
	 */
	public function getBiomeColor($x, $z){
		return $this->getChunk((int) $x >> 4, (int) $z >> 4, true)->getBiomeColor((int) $x & 0x0f, (int) $z & 0x0f);
	}

	/**
	 * @param int $x
	 * @param int $z
	 *
	 * @return int
	 */
	public function getHeightMap($x, $z){
		return $this->getChunk((int) $x >> 4, (int) $z >> 4, true)->getHeightMap((int) $x & 0x0f, (int) $z & 0x0f);
	}

	/**
	 * @param int $x
	 * @param int $z
	 * @param int $biomeId
	 */
	public function setBiomeId($x, $z, $biomeId){
		$this->getChunk((int) $x >> 4, (int) $z >> 4, true)->setBiomeId((int) $x & 0x0f, (int) $z & 0x0f, $biomeId);
	}

	/**
	 * @param int $x
	 * @param int $z
	 * @param int $R
	 * @param int $G
	 * @param int $B
	 */
	public function setBiomeColor($x, $z, $R, $G, $B){
		$this->getChunk((int) $x >> 4, (int) $z >> 4, true)->setBiomeColor((int) $x & 0x0f, (int) $z & 0x0f, $R, $G, $B);
	}

	/**
	 * @param int $x
	 * @param int $z
	 * @param int $value
	 */
	public function setHeightMap($x, $z, $value){
		$this->getChunk((int) $x >> 4, (int) $z >> 4, true)->setHeightMap((int) $x & 0x0f, (int) $z & 0x0f, $value);
	}

	/**
	 * @return FullChunk[]|Chunk[]
	 */
	public function getChunks(){
		return $this->chunks;
	}

	/** Returns only the in-memory chunk, without reading or generating it. */
	public function getLoadedChunk(int $x, int $z) : ?FullChunk{
		return $this->chunks[self::chunkHash($x, $z)] ?? null;
	}

	/**
	 * Gets the Chunk object
	 *
	 * @param int  $x
	 * @param int  $z
	 * @param bool $create Whether to generate the chunk if it does not exist
	 *
	 * @return FullChunk|Chunk
	 */
	public function getChunk(int $x, int $z, bool $create = false){
		if(isset($this->chunks[$index = Level::chunkHash($x, $z)])){
			return $this->chunks[$index];
		}elseif($this->loadChunk($x, $z, $create)){
			return $this->chunks[$index];
		}

		return null;
	}

	/**
	 * @param int  $x
	 * @param int  $z
	 * @param bool $create
	 *
	 * @return FullChunk|Chunk
	 *
	 * @deprecated
	 */
	public function getChunkAt($x, $z, $create = false){
		return $this->getChunk($x, $z, $create);
	}

	/**
	 * @param int          $x
	 * @param int          $z
	 * @param FullChunk    $chunk
	 * @param int|null     $skipIfChanged BUG-026/028：异步任务构造时记录的区块 mutationCounter 快照
	 *                                    （BaseFullChunk::getMutationCounter()）。回调时若当前区块计数器
	 *                                    与快照不一致，说明异步期间主线程修改过区块，跳过整块覆盖。
	 *                                    null 表示不做比对（保持旧行为）。
	 */
	public function generateChunkCallback($x, $z, FullChunk $chunk, $skipIfChanged = null){
		Timings::$generationCallbackTimer->startTiming();
		if(isset($this->chunkPopulationQueue[$index = Level::chunkHash($x, $z)])){
			$oldChunk = $this->getChunk($x, $z, false);
			for($xx = -1; $xx <= 1; ++$xx){
				for($zz = -1; $zz <= 1; ++$zz){
					unset($this->chunkPopulationLock[Level::chunkHash($x + $xx, $z + $zz)]);
				}
			}
			unset($this->chunkPopulationQueue[$index]);
			//Do not overwrite the chunk if it has been modified after the async task took its snapshot
			if($skipIfChanged !== null and $oldChunk !== null and $oldChunk->getMutationCounter() !== $skipIfChanged){
				Timings::$generationCallbackTimer->stopTiming();
				return;
			}
			$chunk->setProvider($this->provider);
			$this->setChunk($x, $z, $chunk, false);
			$chunk = $this->getChunk($x, $z, false);
			if($chunk !== null and ($oldChunk === null or $oldChunk->isPopulated() === false) and $chunk->isPopulated() and $chunk->getProvider() !== null){
				$this->server->getPluginManager()->callEvent(new ChunkPopulateEvent($chunk));

				foreach($this->getChunkLoaders($x, $z) as $loader){
					$loader->onChunkPopulated($chunk);
				}
			}
		}elseif(isset($this->chunkGenerationQueue[$index]) or isset($this->chunkPopulationLock[$index])){
			$oldChunk = $this->getChunk($x, $z, false);
			unset($this->chunkGenerationQueue[$index]);
			unset($this->chunkPopulationLock[$index]);
			if($skipIfChanged !== null and $oldChunk !== null and $oldChunk->getMutationCounter() !== $skipIfChanged){
				Timings::$generationCallbackTimer->stopTiming();
				return;
			}
			$chunk->setProvider($this->provider);
			$this->setChunk($x, $z, $chunk, false);
		}else{
			$oldChunk = $this->getChunk($x, $z, false);
			if($skipIfChanged !== null and $oldChunk !== null and $oldChunk->getMutationCounter() !== $skipIfChanged){
				Timings::$generationCallbackTimer->stopTiming();
				return;
			}
			$chunk->setProvider($this->provider);
			$this->setChunk($x, $z, $chunk, false);
		}
		Timings::$generationCallbackTimer->stopTiming();
	}

	/**
	 * Cancels a pending chunk population request and releases its locks.
	 * Used when a PopulationTask fails, to avoid the 3x3 area being stuck forever.
	 *
	 * @param int $x
	 * @param int $z
	 */
	public function cancelChunkPopulation($x, $z){
		$index = Level::chunkHash($x, $z);
		if(isset($this->chunkPopulationQueue[$index])){
			unset($this->chunkPopulationQueue[$index]);
			for($xx = -1; $xx <= 1; ++$xx){
				for($zz = -1; $zz <= 1; ++$zz){
					unset($this->chunkPopulationLock[Level::chunkHash($x + $xx, $z + $zz)]);
				}
			}
		}
	}

	/**
	 * Cancels a pending chunk generation request.
	 * Used when a GenerationTask fails, so the chunk can be queued again later.
	 *
	 * @param int $x
	 * @param int $z
	 */
	public function cancelChunkGeneration($x, $z){
		unset($this->chunkGenerationQueue[Level::chunkHash($x, $z)]);
	}

	/**
	 * @param int       $chunkX
	 * @param int       $chunkZ
	 * @param FullChunk $chunk
	 * @param bool      $unload
	 */
	public function setChunk(int $chunkX, int $chunkZ, FullChunk $chunk = null, bool $unload = true){
		if($chunk === null){
			return;
		}
		$index = Level::chunkHash($chunkX, $chunkZ);
		$oldChunk = $this->getChunk($chunkX, $chunkZ, false);
		if($unload and $oldChunk !== null){
			if(!$this->unloadChunk($chunkX, $chunkZ, false, false)){
				return;
			}

			$this->provider->setChunk($chunkX, $chunkZ, $chunk);
			$this->chunks[$index] = $chunk;
		}else{
			$oldEntities = $oldChunk !== null ? $oldChunk->getEntities() : [];
			$oldTiles = $oldChunk !== null ? $oldChunk->getTiles() : [];

			$this->provider->setChunk($chunkX, $chunkZ, $chunk);
			$this->chunks[$index] = $chunk;

			foreach($oldEntities as $entity){
				$chunk->addEntity($entity);
				$entity->chunk = $chunk;
			}

			foreach($oldTiles as $tile){
				$chunk->addTile($tile);
				$tile->chunk = $chunk;
			}
		}

		$this->clearChunkBlockCache($index);
		$this->invalidateChunkSendCache($index);
		if($oldChunk !== $chunk){
			unset($this->changedBlocks[$index]);
		}

		// 移植自 lycore：消费结构延迟标记（刷怪笼实体 / 箱子战利品）
		$this->processDeferredStructureContainers($chunk);

		$chunk->setChanged();

		if(!$this->isChunkInUse($chunkX, $chunkZ)){
			$this->unloadChunkRequest($chunkX, $chunkZ);
		}else{
			foreach($this->getChunkLoaders($chunkX, $chunkZ) as $loader){
				$loader->onChunkChanged($chunk);
			}
		}
	}

	/**
	 * 移植自 lycore：消费结构写入的延迟标记。
	 * - 刷怪笼 marker 存于方块 data：创建/设置 MobSpawner tile 的 EntityId
	 * - 箱子/发射器 marker 存于 block extra data：创建容器 tile 并填充战利品
	 * - 废弃矿井箱子矿车 marker：生成 MinecartChest
	 */
	public function processDeferredStructureContainers(FullChunk $chunk){
		$this->processDeferredSpawnerMarkers($chunk);
		$this->processDeferredStructureChests($chunk);
		$this->processDeferredMineshaftMinecarts($chunk);
		$this->processDeferredStructureMobs($chunk);
	}

	/**
	 * B4: 消费村庄/前哨站/府邸写入的延迟生物标记（移植自 InCore-II）。
	 */
	private function shouldProcessDeferredStructureMobs(FullChunk $chunk) : bool{
		if($this->getDimension() !== self::DIMENSION_NORMAL){
			return false;
		}
		if($chunk->getProvider() === null){
			return false;
		}
		return !$this->server->isWorldNaturalMobSpawnDisabled($this);
	}

	private function processDeferredStructureMobs(FullChunk $chunk){
		$allowed = $this->shouldProcessDeferredStructureMobs($chunk);

		foreach($chunk->getBlockExtraDataArray() as $index => $value){
			$marker = (int) $value;
			$entityId = $this->getDeferredStructureMobEntityId($marker);
			if($entityId === 0){
				continue;
			}

			if(!$allowed){
				//关闭刷怪时也要消费标记: extraData 不随区块落盘, 留着只会让标记丢失得不一致
				$this->getChunkExtraDataXYZ($index, $x, $y, $z);
				$chunk->setBlockExtraData($x, $y, $z, 0);
				continue;
			}

			$this->getChunkExtraDataXYZ($index, $x, $y, $z);
			$worldX = ($chunk->getX() << 4) + $x;
			$worldZ = ($chunk->getZ() << 4) + $z;

			if($marker === PillagerOutpostObject::MARKER_RAIDER_ZOMBIE){
				$nbt = DeferredStructureMobs::createRaiderZombieNBT($worldX + 0.5, $y, $worldZ + 0.5);
			}else{
				$profession = $entityId === Villager::NETWORK_ID
					? DeferredStructureMobs::createVillagerProfession((int) $this->getSeed(), $worldX + 0.5, $worldZ + 0.5)
					: -1;
				$health = $entityId === IronGolem::NETWORK_ID ? DeferredStructureMobs::IRON_GOLEM_HEALTH : DeferredStructureMobs::DEFAULT_HEALTH;
				$nbt = DeferredStructureMobs::createMobNBT($worldX + 0.5, $y, $worldZ + 0.5, $health, $profession);
			}

			$entity = Entity::createEntity($entityId, $chunk, $nbt);
			if($entity !== null){
				if($marker === PillagerOutpostObject::MARKER_RAIDER_ZOMBIE and $entity instanceof Zombie){
					$entity->setMobEquipment(DeferredStructureMobs::createRaiderZombieArmor(), Item::get(Item::AIR, 0, 0));
					$entity->setNameTag(DeferredStructureMobs::RAIDER_ZOMBIE_NAME);
					$entity->setNameTagVisible(true);
				}elseif($entity instanceof Ageable and !($entity instanceof Villager)){
					AgeableSpawnHelper::maybeSetBaby($entity, AgeableSpawnHelper::PNX_NATURAL_BABY_CHANCE);
				}
				$entity->spawnToAll();
			}

			$chunk->setBlockExtraData($x, $y, $z, 0);
		}
	}

	private function getDeferredStructureMobEntityId(int $marker) : int{
		switch($marker){
			case VillagePopulator::MARKER_VILLAGER:
				return Villager::NETWORK_ID;
			case VillagePopulator::MARKER_IRON_GOLEM:
				return IronGolem::NETWORK_ID;
			case PillagerOutpostObject::MARKER_STRAY:
				return Stray::NETWORK_ID;
			case PillagerOutpostObject::MARKER_RAIDER_ZOMBIE:
				return Zombie::NETWORK_ID;
			case WoodlandMansionObject::MARKER_EVOKER:
				return Witch::NETWORK_ID;
			case WoodlandMansionObject::MARKER_VINDICATOR:
				return Zombie::NETWORK_ID;
			case WoodlandMansionObject::MARKER_ALLAY:
				return Bat::NETWORK_ID;
			default:
				return 0;
		}
	}

	private function processDeferredSpawnerMarkers(FullChunk $chunk){
		$spawnerByte = chr(Block::MONSTER_SPAWNER);
		for($x = 0; $x < 16; ++$x){
			for($z = 0; $z < 16; ++$z){
				$column = $chunk->getBlockIdColumn($x, $z);
				if(!is_string($column) or strlen($column) !== 128){
					//非字符串或旧/自定义格式的列长度不固定，无法按列判断，回退逐格扫描。
					$this->processDeferredSpawnerColumn($chunk, $x, $z);
					continue;
				}
				if(strpos($column, $spawnerByte) === false){
					//整列没有刷怪笼方块，跳过该列的逐格查询。
					continue;
				}
				//有候选的列回退逐格读取：处理标记可能同步修改同列方块。
				$this->processDeferredSpawnerColumn($chunk, $x, $z);
			}
		}
	}

	private function processDeferredSpawnerColumn(FullChunk $chunk, int $x, int $z){
		for($y = 0; $y < 128; ++$y){
			if($chunk->getBlockId($x, $y, $z) !== Block::MONSTER_SPAWNER){
				continue;
			}
			$this->processDeferredSpawner($chunk, $x, $y, $z);
		}
	}

	private function processDeferredSpawner(FullChunk $chunk, int $x, int $y, int $z){
		$marker = $chunk->getBlockData($x, $y, $z);
		$entityId = $this->getDeferredSpawnerEntityId($marker);
		if($entityId === 0 && $this->isDeferredSpawnerMarker($marker)){
			$chunk->setBlockData($x, $y, $z, 0);
			return;
		}
		if($entityId === 0){
			return;
		}

		$worldX = ($chunk->getX() << 4) + $x;
		$worldZ = ($chunk->getZ() << 4) + $z;
		$tile = $chunk->getTile($x, $y, $z);

		if($tile instanceof MobSpawnerTile && !$tile->closed){
			$tile->setEntityId($entityId);
		}else{
			Tile::createTile(Tile::MOB_SPAWNER, $chunk, new CompoundTag("", [
				new StringTag("id", Tile::MOB_SPAWNER),
				new IntTag("x", $worldX),
				new IntTag("y", $y),
				new IntTag("z", $worldZ),
				new IntTag("EntityId", $entityId)
			]));
		}

		$chunk->setBlockData($x, $y, $z, 0);
	}

	private function isDeferredSpawnerMarker(int $marker) : bool{
		switch($marker){
			case DungeonPopulator::SPAWNER_MARKER_ZOMBIE:
			case DungeonPopulator::SPAWNER_MARKER_SKELETON:
			case DungeonPopulator::SPAWNER_MARKER_CREEPER:
			case NetherFortressPopulator::SPAWNER_MARKER_BLAZE:
			case StrongholdObject::SPAWNER_MARKER_SILVERFISH:
			case MineshaftPopulator::SPAWNER_MARKER_CAVE_SPIDER:
			case WoodlandMansionObject::SPAWNER_MARKER_SPIDER:
				return true;
			default:
				return false;
		}
	}

	private function getDeferredSpawnerEntityId(int $marker) : int{
		$overworld = $this->getDimension() === self::DIMENSION_NORMAL;
		$nether = $this->getDimension() === self::DIMENSION_NETHER;

		switch($marker){
			case DungeonPopulator::SPAWNER_MARKER_ZOMBIE:
				return $overworld ? Zombie::NETWORK_ID : 0;
			case DungeonPopulator::SPAWNER_MARKER_SKELETON:
				return $overworld ? Skeleton::NETWORK_ID : 0;
			case DungeonPopulator::SPAWNER_MARKER_CREEPER:
				return $overworld ? Creeper::NETWORK_ID : 0;
			case NetherFortressPopulator::SPAWNER_MARKER_BLAZE:
				return $nether ? Blaze::NETWORK_ID : 0;
			case StrongholdObject::SPAWNER_MARKER_SILVERFISH:
				return $overworld ? Silverfish::NETWORK_ID : 0;
			case MineshaftPopulator::SPAWNER_MARKER_CAVE_SPIDER:
				return $overworld ? CaveSpider::NETWORK_ID : 0;
			case WoodlandMansionObject::SPAWNER_MARKER_SPIDER:
				return $overworld ? Spider::NETWORK_ID : 0;
			default:
				return 0;
		}
	}

	private function processDeferredStructureChests(FullChunk $chunk){
		foreach($chunk->getBlockExtraDataArray() as $index => $value){
			if(!$this->isDeferredStructureChestMarker($value)){
				continue;
			}

			$this->getChunkExtraDataXYZ($index, $x, $y, $z);
			if(!$this->isDeferredStructureChestMarkerAllowedForDimension($value)){
				$chunk->setBlockExtraData($x, $y, $z, 0);
				continue;
			}

			$expectedBlock = $value === JungleTempleLoot::DISPENSER_MARKER ? Block::DISPENSER : Block::CHEST;
			if($chunk->getBlockId($x, $y, $z) !== $expectedBlock){
				$chunk->setBlockExtraData($x, $y, $z, 0);
				continue;
			}

			$worldX = ($chunk->getX() << 4) + $x;
			$worldZ = ($chunk->getZ() << 4) + $z;
			$tile = $this->getTile($this->temporalVector->setComponents($worldX, $y, $worldZ));

			if($value === JungleTempleLoot::DISPENSER_MARKER){
				$items = new ListTag("Items", JungleTempleLoot::createDispenserItems($worldX, $y, $worldZ, $this->getSeed()));
				$items->setTagType(NBT::TAG_Compound);
				if($tile instanceof DispenserTile && !$tile->closed){
					$this->populateDeferredDispenser($tile, $items);
				}else{
					Tile::createTile(Tile::DISPENSER, $chunk, new CompoundTag("", [
						new StringTag("id", Tile::DISPENSER),
						new IntTag("x", $worldX),
						new IntTag("y", $y),
						new IntTag("z", $worldZ),
						$items
					]));
				}
				$chunk->setBlockExtraData($x, $y, $z, 0);
				continue;
			}

			if(!($tile instanceof Chest)){
				$items = new ListTag("Items", $this->createDeferredStructureChestItems($value, $worldX, $y, $worldZ));
				$items->setTagType(NBT::TAG_Compound);
				Tile::createTile(Tile::CHEST, $chunk, new CompoundTag("", [
					new StringTag("id", Tile::CHEST),
					new IntTag("x", $worldX),
					new IntTag("y", $y),
					new IntTag("z", $worldZ),
					$items
				]));
			}

			$chunk->setBlockExtraData($x, $y, $z, 0);
		}
	}

	private function populateDeferredDispenser(DispenserTile $tile, ListTag $items){
		if(!$this->isDispenserTileEmpty($tile)){
			return;
		}

		foreach($items as $tag){
			if(!($tag instanceof CompoundTag) || !isset($tag->Slot)){
				continue;
			}
			$slot = (int) $tag["Slot"];
			if($slot < 0 || $slot >= $tile->getSize()){
				continue;
			}
			$tile->getInventory()->setItem($slot, NBT::getItemHelper($tag));
		}
	}

	private function isDispenserTileEmpty(DispenserTile $tile) : bool{
		for($slot = 0; $slot < $tile->getSize(); ++$slot){
			$item = $tile->getInventory()->getItem($slot);
			if($item->getId() !== Item::AIR && $item->getCount() > 0){
				return false;
			}
		}

		return true;
	}

	private function isDeferredStructureChestMarker(int $marker) : bool{
		return $marker === DesertTempleObject::CHEST_MARKER ||
			VillageSmithyChestLoot::isChestMarker($marker) ||
			$marker === PillagerOutpostLoot::CHEST_MARKER ||
			$marker === RuinedPortalLoot::CHEST_MARKER ||
			$marker === JungleTempleLoot::CHEST_MARKER ||
			$marker === JungleTempleLoot::DISPENSER_MARKER ||
			$marker === StrongholdLoot::CORRIDOR_CHEST_MARKER ||
			$marker === StrongholdLoot::CROSSING_CHEST_MARKER ||
			$marker === StrongholdLoot::LIBRARY_CHEST_MARKER ||
			$marker === NetherFortressLoot::CHEST_MARKER ||
			$marker === WoodlandMansionLoot::CHEST_MARKER;
	}

	private function isDeferredStructureChestMarkerAllowedForDimension(int $marker) : bool{
		if($marker === NetherFortressLoot::CHEST_MARKER){
			return $this->getDimension() === self::DIMENSION_NETHER;
		}

		return $this->getDimension() === self::DIMENSION_NORMAL;
	}

	private function createDeferredStructureChestItems(int $marker, int $worldX, int $y, int $worldZ) : array{
		if(VillageSmithyChestLoot::isChestMarker($marker)){
			return VillageSmithyChestLoot::createItemsForMarker($marker, $worldX, $y, $worldZ, $this->getSeed());
		}

		switch($marker){
			case PillagerOutpostLoot::CHEST_MARKER:
				return PillagerOutpostLoot::createItems($worldX, $y, $worldZ, $this->getSeed());
			case RuinedPortalLoot::CHEST_MARKER:
				return RuinedPortalLoot::createItems($worldX, $y, $worldZ, $this->getSeed());
			case JungleTempleLoot::CHEST_MARKER:
				return JungleTempleLoot::createChestItems($worldX, $y, $worldZ, $this->getSeed());
			case StrongholdLoot::CORRIDOR_CHEST_MARKER:
				return StrongholdLoot::createCorridorItems($worldX, $y, $worldZ, $this->getSeed());
			case StrongholdLoot::CROSSING_CHEST_MARKER:
				return StrongholdLoot::createCrossingItems($worldX, $y, $worldZ, $this->getSeed());
			case StrongholdLoot::LIBRARY_CHEST_MARKER:
				return StrongholdLoot::createLibraryItems($worldX, $y, $worldZ, $this->getSeed());
			case NetherFortressLoot::CHEST_MARKER:
				return NetherFortressLoot::createItems($worldX, $y, $worldZ, $this->getSeed());
			case WoodlandMansionLoot::CHEST_MARKER:
				return WoodlandMansionLoot::createItems($worldX, $y, $worldZ, $this->getSeed());
			case DesertTempleObject::CHEST_MARKER:
			default:
				return DesertTempleLoot::createItems($worldX, $y, $worldZ, $this->getSeed());
		}
	}

	private function processDeferredMineshaftMinecarts(FullChunk $chunk){
		if($this->getDimension() !== self::DIMENSION_NORMAL){
			return;
		}

		foreach($chunk->getBlockExtraDataArray() as $index => $value){
			if($value !== MineshaftLoot::CHEST_MINECART_MARKER){
				continue;
			}

			$this->getChunkExtraDataXYZ($index, $x, $y, $z);
			if($chunk->getBlockId($x, $y, $z) !== Block::RAIL){
				$chunk->setBlockExtraData($x, $y, $z, 0);
				continue;
			}

			$worldX = ($chunk->getX() << 4) + $x;
			$worldZ = ($chunk->getZ() << 4) + $z;
			$items = new ListTag("Items", MineshaftLoot::createItems($worldX, $y, $worldZ, $this->getSeed()));
			$items->setTagType(NBT::TAG_Compound);
			$entity = Entity::createEntity(
				MinecartChest::NETWORK_ID,
				$chunk,
				$this->createDeferredMineshaftChestMinecartNBT($worldX + 0.5, $y + 0.0625, $worldZ + 0.5, $items)
			);
			if($entity !== null){
				$entity->spawnToAll();
			}

			$chunk->setBlockExtraData($x, $y, $z, 0);
		}
	}

	private function createDeferredMineshaftChestMinecartNBT(float $x, float $y, float $z, ListTag $items) : CompoundTag{
		return new CompoundTag("", [
			new ListTag("Pos", [
				new DoubleTag("", $x),
				new DoubleTag("", $y),
				new DoubleTag("", $z)
			]),
			new ListTag("Motion", [
				new DoubleTag("", 0),
				new DoubleTag("", 0),
				new DoubleTag("", 0)
			]),
			new ListTag("Rotation", [
				new FloatTag("", 0),
				new FloatTag("", 0)
			]),
			$items
		]);
	}

	private function getChunkExtraDataXYZ(int $hash, &$x, &$y, &$z){
		$x = ($hash >> 11) & 0x0f;
		$z = ($hash >> 7) & 0x0f;
		$y = $hash & 0x7f;
	}

	/**
	 * Directly send a lightning to a player
	 *
	 * @deprecated
	 *
	 * @param int    $x
	 * @param int    $y
	 * @param int    $z
	 * @param Player $p
	 */
	public function sendLighting(int $x, int $y, int $z, Player $p){
		$pk = new AddEntityPacket();
		$pk->type = Lightning::NETWORK_ID;
		$pk->eid = mt_rand(10000000, 100000000);
		$pk->x = $x;
		$pk->y = $y;
		$pk->z = $z;
		$pk->metadata = array(3, 3, 3, 3);
		$p->dataPacket($pk);
	}

	/**
	 * Add a lightning
	 *
	 * @param Vector3 $pos
	 * @return Lightning
	 */
	public function spawnLightning(Vector3 $pos){
		$nbt = new CompoundTag("", [
			"Pos" => new ListTag("Pos", [
				new DoubleTag("", $pos->getX()),
				new DoubleTag("", $pos->getY()),
				new DoubleTag("", $pos->getZ())
			]),
			"Motion" => new ListTag("Motion", [
				new DoubleTag("", 0),
				new DoubleTag("", 0),
				new DoubleTag("", 0)
			]),
			"Rotation" => new ListTag("Rotation", [
				new FloatTag("", 0),
				new FloatTag("", 0)
			]),
		]);

		$chunk = $this->getChunk((int) $pos->x >> 4, (int) $pos->z >> 4, false);

		$lightning = new Lightning($chunk, $nbt);
		$lightning->spawnToAll();

		return $lightning;
	}

	/**
	 * Add an experience orb
	 *
	 * @param Vector3 $pos
	 * @param int     $exp
	 * @return bool|XPOrb
	 */
	public function spawnXPOrb(Vector3 $pos, int $exp = 1){
		if($exp > 0){
			$nbt = new CompoundTag("", [
				"Pos" => new ListTag("Pos", [
					new DoubleTag("", $pos->getX()),
					new DoubleTag("", $pos->getY() + 0.5),
					new DoubleTag("", $pos->getZ())
				]),
				"Motion" => new ListTag("Motion", [
					new DoubleTag("", 0),
					new DoubleTag("", 0),
					new DoubleTag("", 0)
				]),
				"Rotation" => new ListTag("Rotation", [
					new FloatTag("", 0),
					new FloatTag("", 0)
				]),
				"Experience" => new LongTag("Experience", $exp),
			]);

			$chunk = $this->getChunk((int) $pos->x >> 4, (int) $pos->z >> 4, false);

			$expOrb = new XPOrb($chunk, $nbt);
			$expOrb->spawnToAll();

			return $expOrb;
		}
		return false;
	}

	/**
	 * Gets the highest block Y value at a specific $x and $z
	 *
	 * @param int $x
	 * @param int $z
	 *
	 * @return int 0-127
	 */
	public function getHighestBlockAt($x, $z){
		return $this->getChunk((int) $x >> 4, (int) $z >> 4, true)->getHighestBlockAt((int) $x & 0x0f, (int) $z & 0x0f);
	}

	public function canBlockSeeSky(Vector3 $pos){
		return $this->getHighestBlockAt($pos->getFloorX(), $pos->getFloorZ()) < $pos->getY();
	}

	/**
	 * @param int $x
	 * @param int $z
	 *
	 * @return bool
	 */
	public function isChunkLoaded($x, $z){
		return isset($this->chunks[Level::chunkHash($x, $z)]) or $this->provider->isChunkLoaded($x, $z);
	}

	/**
	 * @param int $x
	 * @param int $z
	 *
	 * @return bool
	 */
	public function isChunkGenerated($x, $z){
		$chunk = $this->getChunk($x, $z);
		return $chunk !== null ? $chunk->isGenerated() : false;
	}

	/**
	 * @param int $x
	 * @param int $z
	 *
	 * @return bool
	 */
	public function isChunkPopulated($x, $z){
		$chunk = $this->getChunk($x, $z);
		return $chunk !== null ? $chunk->isPopulated() : false;
	}

	/**
	 * Returns a Position pointing to the spawn
	 *
	 * @return Position
	 */
	public function getSpawnLocation(){
		return Position::fromObject($this->provider->getSpawn(), $this);
	}

	/**
	 * BUG-027：出生点保护半径判定（三处共用：useBreakOn / useItemOn / 方块放置）。
	 * - 无 OP 在线也保护（旧实现 count(ops) > 0 导致公开服保护完全失效，语义反转）；
	 * - 半径统一取 Server::getSpawnRadius()（spawn-protection 为主配置，
	 *   player.spawn-protection-radius 为可选覆盖值，见 Server::getSpawnRadius() 注释）；
	 * - spawn-protection = -1 时禁用保护。
	 *
	 * @param Vector3 $pos 判定的方块位置
	 *
	 * @return bool true = 该位置处于出生点保护半径内
	 */
	public function isSpawnProtectedLocation(Vector3 $pos){
		$distance = $this->server->getSpawnRadius();
		if($distance <= -1){
			return false; //spawn-protection = -1：禁用保护
		}
		$t = new Vector2($pos->x, $pos->z);
		$s = new Vector2($this->getSpawnLocation()->x, $this->getSpawnLocation()->z);

		return $t->distance($s) <= $distance;
	}

	/**
	 * Sets the level spawn location
	 *
	 * @param Vector3 $pos
	 */
	public function setSpawnLocation(Vector3 $pos){
		$previousSpawn = $this->getSpawnLocation();
		$this->provider->setSpawn($pos);
		$this->server->getPluginManager()->callEvent(new SpawnChangeEvent($this, $previousSpawn));
	}

	public function requestChunk($x, $z, Player $player){
		$index = Level::chunkHash($x, $z);
		if($this->isChunkReadDeferred($x, $z)){
			$player->retryChunkSend($this, $x, $z);
			return false;
		}
		if(!isset($this->chunkSendQueue[$index])){
			$this->chunkSendQueue[$index] = [];
		}

		$this->chunkSendQueue[$index][$player->getLoaderId()] = $player;
		return true;
	}

	private function sendChunkFromCache($x, $z){
		$index = Level::chunkHash($x, $z);
		$this->sendQueuedChunk($x, $z, $index, $this->chunkCache[$index]);
	}

	private function sendQueuedChunk($x, $z, $index, $payload, $ordering = FullChunkDataPacket::ORDER_COLUMNS){
		$players = $this->chunkSendQueue[$index] ?? [];
		unset($this->chunkSendQueue[$index], $this->chunkSendTasks[$index], $this->chunkSendRetryAt[$index]);
		foreach($players as $player){
			if($player->isConnected() and $player->getLevel() === $this and isset($player->usedChunks[$index])){
				$player->sendChunk($x, $z, $payload, $ordering);
			}
		}
	}

	private function processChunkRequest(){
		if(count($this->chunkSendQueue) > 0){
			$this->timings->syncChunkSendTimer->startTiming();

			$x = null;
			$z = null;
			$now = microtime(true);
			foreach($this->chunkSendQueue as $index => $players){
				foreach($players as $id => $player){
					if(!$player->isConnected() or $player->getLevel() !== $this or !isset($player->usedChunks[$index])){
						unset($this->chunkSendQueue[$index][$id]);
					}
				}
				if(empty($this->chunkSendQueue[$index])){
					unset($this->chunkSendQueue[$index], $this->chunkSendRetryAt[$index]);
					continue;
				}
				if(isset($this->chunkSendTasks[$index]) or ($this->chunkSendRetryAt[$index] ?? 0) > $now){
					continue;
				}
				Level::getXZ($index, $x, $z);
				if(!isset($this->chunks[$index])){
					foreach($this->chunkSendQueue[$index] as $player){
						$player->retryChunkSend($this, $x, $z);
					}
					unset($this->chunkSendQueue[$index], $this->chunkSendRetryAt[$index]);
					continue;
				}
				$generationToken = ++$this->chunkSendGeneration;
				$this->chunkSendTasks[$index] = $generationToken;
				if(isset($this->chunkCache[$index])){
					$this->sendChunkFromCache($x, $z);
					continue;
				}
				$this->timings->syncChunkSendPrepareTimer->startTiming();
				try{
					$task = $this->provider->requestChunkTask($x, $z, $generationToken);
					if($task !== null){
						$this->server->getScheduler()->scheduleAsyncTask($task);
					}
				}catch(\Throwable $e){
					unset($this->chunkSendTasks[$index]);
					if(!empty($this->chunkSendQueue[$index])){
						$this->chunkSendRetryAt[$index] = $now + self::CHUNK_RETRY_DELAY;
					}
					$this->logChunkError("send", "[$x, $z]: " . $e->getMessage());
				}finally{
					$this->timings->syncChunkSendPrepareTimer->stopTiming();
				}
			}

			$this->timings->syncChunkSendTimer->stopTiming();
		}
	}

	public function chunkRequestCallback($x, $z, $payload, $ordering = FullChunkDataPacket::ORDER_COLUMNS, $requestToken = null){
		$index = Level::chunkHash($x, $z);
		$currentToken = $this->chunkSendTasks[$index] ?? false;
		if(is_int($currentToken)){
			// Internal requests require the exact generation token; stale callbacks
			// must not clear or complete a newer request for the same coordinates.
			if($requestToken === null or $requestToken !== $currentToken){
				return;
			}
		}elseif($requestToken !== null){
			return;
		}
		if($currentToken !== true and !is_int($currentToken) or empty($this->chunkSendQueue[$index]) or !isset($this->chunks[$index])){
			unset($this->chunkSendTasks[$index]);
			return;
		}
		$this->timings->syncChunkSendTimer->startTiming();

		//A1: 反矿透必须在写入 chunkCache 之前完成, 保证缓存与最终发送的 payload 一致
		if(($antiXray = $this->getAntiXrayOptions()) !== false){
			$payload = AntiXrayObfuscator::obfuscateChunkPayload($payload, $antiXray);
		}

		if(!isset($this->chunkCache[$index]) and $this->cacheChunks and $this->server->getMemoryManager()->canUseChunkCache()){
			$this->chunkCache[$index] = Player::getChunkCacheFromData($x, $z, $payload, $ordering);
			$this->sendChunkFromCache($x, $z);
			$this->timings->syncChunkSendTimer->stopTiming();
			return;
		}

		$this->sendQueuedChunk($x, $z, $index, $payload, $ordering);
		$this->timings->syncChunkSendTimer->stopTiming();
	}

	/** Completes a failed asynchronous chunk request only if it is still current. */
	public function chunkRequestFailed($x, $z, $requestToken, $message = "chunk serialization failed"){
		$index = Level::chunkHash($x, $z);
		if(!is_int($requestToken) or ($this->chunkSendTasks[$index] ?? null) !== $requestToken){
			return false;
		}

		unset($this->chunkSendTasks[$index]);
		if(!empty($this->chunkSendQueue[$index])){
			$this->chunkSendRetryAt[$index] = microtime(true) + self::CHUNK_RETRY_DELAY;
		}
		$this->logChunkError("send", "[$x, $z]: " . $message);
		return true;
	}

	/**
	 * A1: 解析反矿透配置, 结果按世界缓存.
	 *
	 * @return array|false false 表示当前世界不启用
	 */
	private function getAntiXrayOptions(){
		if($this->antiXrayOptions !== null){
			return $this->antiXrayOptions;
		}
		$enabled = $this->getServer()->getProperty("anti-xray.enabled", false);
		if(is_string($enabled)){
			//配置里写成 "false"/"no"/"0" 时 (bool) 会得到 true, 这里显式识别
			$enabled = !in_array(strtolower(trim($enabled)), ["", "0", "false", "no", "off"], true);
		}
		if(!$enabled){
			return $this->antiXrayOptions = false;
		}

		$worlds = $this->getServer()->getProperty("anti-xray.worlds", ["world"]);
		if(!is_array($worlds)){
			$worlds = [$worlds];
		}
		$matched = false;
		foreach($worlds as $world){
			if(strcasecmp((string) $world, $this->getFolderName()) === 0 or strcasecmp((string) $world, $this->getName()) === 0){
				$matched = true;
				break;
			}
		}
		if(!$matched){
			return $this->antiXrayOptions = false;
		}

		$isNether = $this->getDimension() === self::DIMENSION_NETHER;
		$options = [
			"mode" => (string) $this->getServer()->getProperty("anti-xray.mode", AntiXrayObfuscator::MODE_OBFUSCATOR),
			"scanChunkHeightLimit" => (int) $this->getServer()->getProperty("anti-xray.scan-chunk-height-limit", 4),
			"fakeBlock" => (int) $this->getServer()->getProperty(
				$isNether ? "anti-xray.nether-fake-block" : "anti-xray.overworld-fake-block",
				$isNether ? Block::NETHERRACK : Block::STONE
			),
		];

		$ores = $this->getServer()->getProperty("anti-xray.ores", []);
		if(is_array($ores) and count($ores) > 0){
			$options["ores"] = $ores;
		}
		$filters = $this->getServer()->getProperty("anti-xray.filters", []);
		if(is_array($filters) and count($filters) > 0){
			$options["filters"] = $filters;
		}

		$this->getServer()->getLogger()->info("反矿透已启用: 世界=\"" . $this->getName() . "\", 模式=" . $options["mode"] . ", 扫描高度=" . $options["scanChunkHeightLimit"] . ", 伪方块=" . $options["fakeBlock"]);

		return $this->antiXrayOptions = $options;
	}

	/**
	 * Removes the entity from the level index
	 *
	 * @param Entity $entity
	 *
	 * @throws LevelException
	 */
	public function removeEntity(Entity $entity){
		if($entity->getLevel() !== $this){
			throw new LevelException("Invalid Entity level");
		}

		//BUG-016: removeEntity 只负责从本世界注销索引, 不 kill 也不 close.
		//Entity::switchLevel() 与 Entity::close() 都会调用本方法: 前者随后会向
		//新世界 addEntity(), 后者自身已处理 despawn/chunk 摘除, 在这里 kill/close
		//会导致跨世界传送的非玩家实体被误杀(并掉经验球), 以及 chunk unload 时
		//对实体做死亡结算. 需要销毁实体的调用方应显式调用 kill()/close().
		if($entity instanceof Player){
			unset($this->players[$entity->getId()]);
			$this->checkSleep();
		}

		unset($this->entities[$entity->getId()]);
		unset($this->updateEntities[$entity->getId()]);
	}

	/**
	 * @param Entity $entity
	 *
	 * @throws LevelException
	 */
	public function addEntity(Entity $entity){
		if($entity->getLevel() !== $this){
			throw new LevelException("Invalid Entity level");
		}
		if($entity instanceof Player){
			$this->players[$entity->getId()] = $entity;
		}
		$this->entities[$entity->getId()] = $entity;
	}

	/**
	 * @param Tile $tile
	 *
	 * @throws LevelException
	 */
	public function addTile(Tile $tile){
		if($tile->getLevel() !== $this){
			throw new LevelException("Invalid Tile level");
		}
		$this->tiles[$tile->getId()] = $tile;
		$this->clearChunkCache((int) $tile->getX() >> 4, (int) $tile->getZ() >> 4);
	}

	/**
	 * @param Tile $tile
	 *
	 * @throws LevelException
	 */
	public function removeTile(Tile $tile){
		if($tile->getLevel() !== $this){
			throw new LevelException("Invalid Tile level");
		}

		unset($this->tiles[$tile->getId()]);
		unset($this->updateTiles[$tile->getId()]);
		$this->clearChunkCache((int) $tile->getX() >> 4, (int) $tile->getZ() >> 4);
	}

	/**
	 * @param int $x
	 * @param int $z
	 *
	 * @return bool
	 */
	public function isChunkInUse($x, $z){
		return isset($this->chunkLoaders[$index = Level::chunkHash($x, $z)]) and count($this->chunkLoaders[$index]) > 0;
	}

	/**
	 * @param int  $x
	 * @param int  $z
	 * @param bool $generate
	 *
	 * @return bool
	 */
	public function loadChunk($x, $z, $generate = true){
		if(isset($this->chunks[$index = Level::chunkHash($x, $z)])){
			return true;
		}
		if($this->isChunkReadDeferred($x, $z)){
			throw new ChunkException("Chunk [$x, $z] is waiting to retry after a load failure");
		}

		$this->timings->syncChunkLoadTimer->startTiming();
		try{
			try{
				return $this->loadChunkFromProvider($x, $z, $index, $generate);
			}catch(ChunkException $e){
				throw $e;
			}catch(\Throwable $e){
				$this->deferChunkRead($index);
				$this->logChunkError("read", "[$x, $z]: " . $e->getMessage());
				throw new ChunkException("Could not initialize chunk [$x, $z]", 0, $e);
			}
		}finally{
			$this->timings->syncChunkLoadTimer->stopTiming();
		}
	}

	private function loadChunkFromProvider($x, $z, $index, $generate) : bool{
		try{
			$chunk = $this->provider->getChunk($x, $z, $generate);
		}catch(\Throwable $e){
			$this->deferChunkRead($index);
			$this->logChunkError("read", "[$x, $z]: " . $e->getMessage());
			throw new ChunkException("Could not read chunk [$x, $z]", 0, $e);
		}
		if($chunk === null){
			if($generate){
				$this->deferChunkRead($index);
				$this->logChunkError("read", "[$x, $z]: provider did not return a chunk with creation enabled");
				throw new ChunkException("Provider could not load or create chunk [$x, $z]");
			}
			return false;
		}
		unset($this->chunkReadRetryAt[$index]);
		$this->cancelUnloadChunkRequest($x, $z);

		if($this->provider->getProviderName() == "mcregion"){
			if($chunk->getBiomeColor(0, 0) == [0, 0, 0]){
				for($bx = 0; $bx < 16; ++$bx){
					for($bz = 0; $bz < 16; ++$bz){
						$biome = Biome::getBiome(Biome::PLAINS);
						$chunk->setBiomeId($bx, $bz, $biome->getId());
						$c = $biome->getColor();
						$chunk->setBiomeColor($bx, $bz, $c >> 16, ($c >> 8) & 0xff, $c & 0xff);
					}
				}
			}
		}

		$this->clearChunkBlockCache($index);
		$this->chunks[$index] = $chunk;
		$chunk->initChunk();

		if($chunk->getProvider() !== null){
			$this->server->getPluginManager()->callEvent(new ChunkLoadEvent($chunk, !$chunk->isGenerated()));
		}else{
			$this->unloadChunk($x, $z, false, false);
			return false;
		}

		if(!$chunk->isLightPopulated() and $chunk->isPopulated() and $this->getServer()->getProperty("chunk-ticking.light-updates", false)){
			$this->getServer()->getScheduler()->scheduleAsyncTask(new LightPopulationTask($this, $chunk));
		}

		if($this->isChunkInUse($x, $z)){
			foreach($this->getChunkLoaders($x, $z) as $loader){
				$loader->onChunkLoaded($chunk);
			}
		}else{
			$this->unloadChunkRequest($x, $z);
		}

		return true;
	}

	/** @internal Skip blocked player queue entries without consuming a send slot. */
	public function isChunkReadDeferred($x, $z) : bool{
		return ($this->chunkReadRetryAt[self::chunkHash($x, $z)] ?? 0) > microtime(true);
	}

	private function deferChunkRead($index){
		unset($this->chunkReadRetryAt[$index]);
		if(count($this->chunkReadRetryAt) >= self::MAX_CHUNK_READ_RETRIES){
			unset($this->chunkReadRetryAt[key($this->chunkReadRetryAt)]);
		}
		$this->chunkReadRetryAt[$index] = microtime(true) + self::CHUNK_RETRY_DELAY;
	}

	private function queueUnloadChunk($x, $z){
		$this->unloadQueue[$index = Level::chunkHash($x, $z)] = microtime(true);
		unset($this->chunkTickList[$index]);
	}

	public function unloadChunkRequest($x, $z, $safe = true){
		if(($safe === true and $this->isChunkInUse($x, $z)) or $this->isSpawnChunk($x, $z)){
			return false;
		}

		$this->queueUnloadChunk($x, $z);

		return true;
	}

	public function cancelUnloadChunkRequest($x, $z){
		unset($this->unloadQueue[Level::chunkHash($x, $z)]);
	}

	public function unloadChunk($x, $z, $safe = true, $trySave = true){
		if(($safe === true and $this->isChunkInUse($x, $z))){
			return false;
		}

		$this->timings->doChunkUnload->startTiming();
		$index = Level::chunkHash($x, $z);
		try{
			$chunk = $this->getLoadedChunk($x, $z);
			if($chunk !== null and $chunk->getProvider() !== null){
				$this->server->getPluginManager()->callEvent($ev = new ChunkUnloadEvent($chunk));
				if($ev->isCancelled()){
					return false;
				}
			}
			if($chunk !== null and $trySave and $this->getAutoSave() and ($chunk->hasChanged() or $this->chunkHasPersistentObjects($chunk))){
				if($this->saveLoadedChunk($chunk) !== null){
					return false;
				}
			}
			if(($chunk !== null or $this->provider->isChunkLoaded($x, $z)) and $this->provider->unloadChunk($x, $z, $safe) === false){
				throw new ChunkException("provider refused to unload chunk");
			}
		}catch(\Throwable $e){
			$this->logChunkError("unload", "[$x, $z]: " . $e->getMessage());
			return false;
		}finally{
			$this->timings->doChunkUnload->stopTiming();
		}

		unset($this->chunks[$index], $this->unloadQueue[$index], $this->chunkTickList[$index], $this->changedBlocks[$index]);
		$this->invalidateChunkSendCache($index);
		$this->clearChunkBlockCache($index);
		if($chunk !== null){
			foreach($this->getChunkLoaders($x, $z) as $loader){
				try{
					$loader->onChunkUnloaded($chunk);
				}catch(\Throwable $e){
					$this->logChunkError("unload notification", "[$x, $z]: " . $e->getMessage());
				}
			}
		}
		return true;
	}

	/**
	 * Returns true if the spawn is part of the spawn
	 *
	 * @param int $X
	 * @param int $Z
	 *
	 * @return bool
	 */
	public function isSpawnChunk($X, $Z){
		$spawnX = (int) $this->provider->getSpawn()->getX() >> 4;
		$spawnZ = (int) $this->provider->getSpawn()->getZ() >> 4;

		return abs($X - $spawnX) <= 1 and abs($Z - $spawnZ) <= 1;
	}

	/**
	 * Returns the raw spawnpoint
	 *
	 * @deprecated
	 * @return Position
	 */
	public function getSpawn(){
		return $this->getSpawnLocation();
	}

	/**
	 * @param Vector3 $spawn default null
	 *
	 * @return bool|Position
	 */
	public function getSafeSpawn($spawn = null){
		if(!($spawn instanceof Vector3) or $spawn->y < 1){
			$spawn = $this->getSpawnLocation();
		}
		if($spawn instanceof Vector3){
			$v = $spawn->floor();

			// 尝试原始位置，如果危险则沿 +X 方向逐步探索，避免出生在岩浆/基岩上
			$dangerIds = [Block::LAVA, Block::STILL_LAVA, Block::FIRE];
			for($step = 0; $step <= 15; $step += 3){
				$wx = $v->x + $step;
				$wz = $v->z;
				$chunk = $this->getChunk($wx >> 4, $wz >> 4, false);
				if($chunk === null){
					continue;
				}
				$x = $wx & 0x0f;
				$z = $wz & 0x0f;
				//从世界顶部向下扫描寻找地表, 而不是从 spawn Y 开始: 当出生点位于
				//地下洞穴/矿洞范围内时, 从 spawn Y 向下会扫到洞穴地板, 导致玩家
				//生成到矿洞里而不是地表上. 同时跳过树叶/树干(避免生成到树顶).
				$bestY = -1;
				$wasAir = true;
				for($yy = 126; $yy > 0; --$yy){
					$b = $chunk->getFullBlock($x, $yy, $z);
					$block = Block::get($b >> 4, $b & 0x0f);
					if($this->isFullBlock($block)){
						if($wasAir and $block->getId() !== Block::LOG and $block->getId() !== Block::LEAVES){
							$bestY = $yy;
							break;
						}
						//树叶/树干等树木部分不视为地表, 继续向下
					}else{
						$wasAir = true;
					}
				}
				//地表过深(明显低于出生海拔, 是洞穴/峡谷底)则跳过该偏移
				if($bestY <= 0 or $bestY < $v->y - 24){
					continue;
				}
				$y = $bestY + 1;

				for(; $y >= 0 and $y < 128; ++$y){
					$b = $chunk->getFullBlock($x, $y + 1, $z);
					$block = Block::get($b >> 4, $b & 0x0f);
					if(!$this->isFullBlock($block)){
						$b = $chunk->getFullBlock($x, $y, $z);
						$block = Block::get($b >> 4, $b & 0x0f);
						if(!$this->isFullBlock($block)){
							$feetId = $chunk->getBlockId($x, $y, $z);
							$headId = $chunk->getBlockId($x, $y + 1, $z);
							if(!in_array($feetId, $dangerIds, true) and !in_array($headId, $dangerIds, true)){
								return new Position($wx, $y === (int) $v->y ? $spawn->y : $y, $wz, $this);
							}
						}
					}else{
						++$y;
					}
				}
			}

			// 所有位置探索完毕仍找不到安全点，保底返回
			return new Position($spawn->x, 64, $spawn->z, $this);
		}

		return false;
	}

	/**
	 * Sets the spawnpoint
	 *
	 * @param Vector3 $pos
	 *
	 * @deprecated
	 */
	public function setSpawn(Vector3 $pos){
		$this->setSpawnLocation($pos);
	}

	/**
	 * Gets the current time
	 *
	 * @return int
	 */
	public function getTime(){
		return (int) $this->time;
	}

	/**
	 * Returns the Level name
	 *
	 * @return string
	 */
	public function getName() : string{
		return $this->provider->getName();
	}

	/**
	 * Returns the Level folder name
	 *
	 * @return string
	 */
	public function getFolderName(){
		return $this->folderName;
	}

	/**
	 * Sets the current time on the level
	 *
	 * @param int $time
	 */
	public function setTime($time){
		$this->time = (int) $time;
		$this->sendTime();
	}

	/**
	 * Stops the time for the level, will not save the lock state to disk
	 */
	public function stopTime(){
		$this->stopTime = true;
		$this->sendTime();
	}

	/**
	 * Start the time again, if it was stopped
	 */
	public function startTime(){
		$this->stopTime = false;
		$this->sendTime();
	}

	/**
	 * Gets the level seed
	 *
	 * @return int
	 */
	public function getSeed(){
		return $this->provider->getSeed();
	}

	/**
	 * Sets the seed for the level
	 *
	 * @param int $seed
	 */
	public function setSeed($seed){
		$this->provider->setSeed($seed);
	}

	public function populateChunk($x, $z, $force = false){
		if(isset($this->chunkPopulationQueue[$index = Level::chunkHash($x, $z)]) or (count($this->chunkPopulationQueue) >= $this->chunkPopulationQueueSize and !$force)){
			return false;
		}

		$chunk = $this->getChunk($x, $z, true);
		if($chunk === null){
			return false;
		}
		if(!$chunk->isPopulated()){
			Timings::$populationTimer->startTiming();
			$populate = true;
			for($xx = -1; $xx <= 1; ++$xx){
				for($zz = -1; $zz <= 1; ++$zz){
					if(isset($this->chunkPopulationLock[Level::chunkHash($x + $xx, $z + $zz)])){
						$populate = false;
						break;
					}
				}
			}

			if($populate){
				if(!isset($this->chunkPopulationQueue[$index])){
					try{
						// 装饰物可能跨越区块边界，必须先确保 3x3 邻居区块都已在内存中，
						// 否则 PopulationTask 的快照会缺少邻居，边界处的树/水池等装饰会被静默截断。
						for($xx = -1; $xx <= 1; ++$xx){
							for($zz = -1; $zz <= 1; ++$zz){
								if($xx === 0 and $zz === 0){
									continue;
								}
								if($this->getChunk($x + $xx, $z + $zz, true) === null){
									throw new ChunkException("Could not load neighbor chunk (" . ($x + $xx) . ", " . ($z + $zz) . ") for population");
								}
							}
						}
						$task = new PopulationTask($this, $chunk);
					}catch(ChunkException $e){
						// A failed neighbor read is not an absent neighbor. Do not schedule a blank snapshot.
						$this->deferChunkRead($index);
						Timings::$populationTimer->stopTiming();
						throw $e;
					}
					$this->chunkPopulationQueue[$index] = true;
					for($xx = -1; $xx <= 1; ++$xx){
						for($zz = -1; $zz <= 1; ++$zz){
							$this->chunkPopulationLock[Level::chunkHash($x + $xx, $z + $zz)] = true;
						}
					}
					$this->server->getScheduler()->scheduleAsyncTask($task);
				}
			}

			Timings::$populationTimer->stopTiming();
			return false;
		}

		return true;
	}

	public function generateChunk($x, $z, $force = false){
		if(count($this->chunkGenerationQueue) >= $this->chunkGenerationQueueSize and !$force){
			return;
		}

		if(!isset($this->chunkGenerationQueue[$index = Level::chunkHash($x, $z)])){
			Timings::$generationTimer->startTiming();
			$this->chunkGenerationQueue[$index] = true;
			$task = new GenerationTask($this, $this->getChunk($x, $z, true));
			$this->server->getScheduler()->scheduleAsyncTask($task);
			Timings::$generationTimer->stopTiming();
		}
	}

	public function regenerateChunk($x, $z){
		$this->unloadChunk($x, $z, false);

		$this->cancelUnloadChunkRequest($x, $z);

		$this->generateChunk($x, $z);
		//TODO: generate & refresh chunk from the generator object
	}

	public function doChunkGarbageCollection(){
		$this->timings->doChunkGC->startTiming();

		$X = null;
		$Z = null;

		foreach($this->chunks as $index => $chunk){
			if(!isset($this->unloadQueue[$index])){
				Level::getXZ($index, $X, $Z);
				if(!$this->isSpawnChunk($X, $Z)){
					$this->unloadChunkRequest($X, $Z, true);
				}
			}
		}

		foreach($this->provider->getLoadedChunks() as $chunk){
			if(!isset($this->chunks[Level::chunkHash($chunk->getX(), $chunk->getZ())])){
				$this->provider->unloadChunk($chunk->getX(), $chunk->getZ(), false);
			}
		}

		$this->provider->doGarbageCollection();

		$this->timings->doChunkGC->stopTiming();
	}

	public function unloadChunks($force = false){
		if(count((array)$this->unloadQueue) > 0){
			$maxUnload = 96;
			$now = microtime(true);
			foreach($this->unloadQueue as $index => $time){
				Level::getXZ($index, $X, $Z);

				if(!$force){
					if($maxUnload <= 0){
						break;
					}elseif($time > ($now - 30)){
						continue;
					}
				}

				--$maxUnload;
				// Keep failed entries queued, but retry them later rather than on every tick.
				if($this->unloadChunk($X, $Z, true)){
					unset($this->unloadQueue[$index]);
				}elseif(isset($this->unloadQueue[$index])){
					$this->unloadQueue[$index] = $now;
				}
			}
		}
	}

	public function setMetadata($metadataKey, MetadataValue $metadataValue){
		$this->server->getLevelMetadata()->setMetadata($this, $metadataKey, $metadataValue);
	}

	public function getMetadata($metadataKey){
		return $this->server->getLevelMetadata()->getMetadata($this, $metadataKey);
	}

	public function hasMetadata($metadataKey){
		return $this->server->getLevelMetadata()->hasMetadata($this, $metadataKey);
	}

	public function removeMetadata($metadataKey, Plugin $plugin){
		$this->server->getLevelMetadata()->removeMetadata($this, $metadataKey, $plugin);
	}

	public function addEntityMotion($chunkX, $chunkZ, $entityId, $x, $y, $z){
		// NaN/INF 进入客户端插值后会污染模型矩阵，表现为巨大的黑色三角面；
		// 宁可丢一帧，也不要把非有限值发给客户端。
		if(!self::isFiniteEntityState($x, $y, $z)){
			$this->server->getLogger()->debug("丢弃非有限 motion：实体 " . $entityId);
			return;
		}

		if(!isset($this->motionToSend[$index = Level::chunkHash($chunkX, $chunkZ)])){
			$this->motionToSend[$index] = [];
		}
		$this->motionToSend[$index][$entityId] = [$entityId, $x, $y, $z];
	}

	public function addEntityMovement($chunkX, $chunkZ, $entityId, $x, $y, $z, $yaw, $pitch, $headYaw = null){
		$headYaw = $headYaw === null ? $yaw : $headYaw;
		if(!self::isFiniteEntityState($x, $y, $z, $yaw, $pitch, $headYaw)){
			$this->server->getLogger()->debug("丢弃非有限 movement：实体 " . $entityId);
			return;
		}

		if(!isset($this->moveToSend[$index = Level::chunkHash($chunkX, $chunkZ)])){
			$this->moveToSend[$index] = [];
		}
		$this->moveToSend[$index][$entityId] = [$entityId, $x, $y, $z, $yaw, $headYaw, $pitch];
	}

	/**
	 * @param mixed ...$values
	 */
	private static function isFiniteEntityState(...$values) : bool{
		foreach($values as $value){
			if(!is_finite((float) $value)){
				return false;
			}
		}
		return true;
	}
}
