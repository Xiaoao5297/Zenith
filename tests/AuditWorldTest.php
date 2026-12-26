<?php

use pocketmine\block\Block;
use pocketmine\entity\Boat;
use pocketmine\entity\Entity;
use pocketmine\entity\Minecart;
use pocketmine\event\TimingsHandler;
use pocketmine\inventory\CraftingManager;
use pocketmine\inventory\InventoryType;
use pocketmine\item\Item;
use pocketmine\level\format\anvil\Anvil;
use pocketmine\level\format\anvil\Chunk;
use pocketmine\level\format\FullChunk;
use pocketmine\level\Level;
use pocketmine\level\Position;
use pocketmine\level\SimpleChunkManager;
use pocketmine\math\Vector3;
use pocketmine\nbt\NBT;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\ShortTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\network\protocol\SetEntityLinkPacket;
use pocketmine\Player;
use pocketmine\Server;
use pocketmine\tile\BrewingStand;
use pocketmine\tile\Chest;
use pocketmine\tile\Dispenser;
use pocketmine\tile\Dropper;
use pocketmine\tile\Furnace;
use pocketmine\tile\Hopper;
use pocketmine\tile\ItemFrame;
use pocketmine\tile\MobSpawner;
use pocketmine\utils\Binary;

spl_autoload_register(function($class){
	if(strpos($class, "pocketmine\\") === 0){
		$file = dirname(__DIR__) . "/src/" . str_replace("\\", "/", $class) . ".php";
		if(is_file($file)){
			require_once $file;
		}
	}
});

class AuditWorldMemoryProvider extends Anvil{
	public $lookups = 0;
	public $failReads = false;
	public $failSaves = false;
	public $failUnloads = false;
	public $closeCalls = 0;
	public $sendFailures = 0;
	public $sendCalls = 0;
	public $requestTokens = [];

	public function __construct(Level $level, $path = null){
		$this->level = $level;
	}

	public function getChunk($x, $z, $create = false){
		++$this->lookups;
		if($this->failReads){
			throw new \RuntimeException("mock read failure");
		}
		$index = Level::chunkHash($x, $z);
		if(isset($this->chunks[$index])){
			return $this->chunks[$index];
		}
		if($create){
			$chunk = Chunk::getEmptyChunk($x, $z, $this);
			$this->chunks[$index] = $chunk;
			return $chunk;
		}
		return null;
	}

	public function getName() : string{
		return "audit-world";
	}

	public function setChunk($x, $z, FullChunk $chunk){
		$chunk->setProvider($this);
		$this->chunks[Level::chunkHash($x, $z)] = $chunk;
	}

	public function unloadChunk($x, $z, $safe = true){
		if($this->failUnloads){
			return false;
		}
		unset($this->chunks[Level::chunkHash($x, $z)]);
		return true;
	}

	public function saveChunk($x, $z){
		return !$this->failSaves && isset($this->chunks[Level::chunkHash($x, $z)]);
	}

	public function setTime($time){
	}

	public function saveLevelData(){
		return true;
	}

	public function close(){
		++$this->closeCalls;
	}

	public function requestChunkTask($x, $z, $generationToken = null){
		++$this->sendCalls;
		$this->requestTokens[] = $generationToken;
		if($this->sendFailures > 0){
			--$this->sendFailures;
			throw new \RuntimeException("mock send request failure");
		}
		return new stdClass();
	}

	public static function getProviderName(){
		return "mock";
	}

	public function getSpawn(){
		return new Vector3();
	}
}

class AuditWorldServer extends Server{
	public $messages = [];
	public $callbackLevel;
	private $scheduler;
	public $scheduledTasks = 0;

	public function __construct(){
		$this->redstoneEnabled = false;
		$this->scheduler = new class{
			public $scheduled = 0;
			public $tasks = [];

			public function getAsyncTaskPoolSize(){
				return 0;
			}

			public function scheduleAsyncTask($task){
				++$this->scheduled;
				$this->tasks[] = $task;
			}
		};
	}

	public function getPluginManager(){
		return $this;
	}

	public function callEvent($event){
	}

	public function getLogger(){
		return $this;
	}

	public function error($message){
		$this->messages[] = (string) $message;
	}

	public function getScheduler(){
		return $this->scheduler;
	}

	public function scheduledTasks(){
		return $this->scheduler->scheduled;
	}

	public function getProperty($key, $defaultValue = null){
		return $defaultValue;
	}

	public function isWorldNaturalMobSpawnDisabled($level) : bool{
		return false;
	}

	public function getCraftingManager(){
		return (new ReflectionClass(CraftingManager::class))->newInstanceWithoutConstructor();
	}

	public function getLevel($levelId){
		return $this->callbackLevel;
	}
}

class AuditWorldRider extends Player{
	public $links = [];
	public $sentChunks = [];
	public $health = 20;

	public function __construct(Level $level){
		$this->setLevel($level);
		$this->server = $level->getServer();
		$this->id = 101;
		$this->health = 20;
		self::playerProperty("loaderId")->setValue($this, 101);
		self::playerProperty("loadQueue")->setValue($this, []);
		self::playerProperty("usedChunks")->setValue($this, []);
		self::playerProperty("chunksPerTick")->setValue($this, 1);
		self::playerProperty("spawned")->setValue($this, true);
		self::playerProperty("teleportPosition")->setValue($this, null);
	}

	private static function playerProperty($name){
		$property = new ReflectionProperty(Player::class, $name);
		$property->setAccessible(true);
		return $property;
	}

	public function dataPacket($packet, $needACK = false){
		if($packet instanceof SetEntityLinkPacket){
			$this->links[] = [$packet->from, $packet->to, $packet->type];
		}
		return true;
	}

	public function sendChunk($x, $z, $payload, $ordering = \pocketmine\network\protocol\FullChunkDataPacket::ORDER_COLUMNS){
		$this->sentChunks[] = [$x, $z, $payload, $ordering];
	}

	public function isConnected() : bool{
		return true;
	}

	public function __destruct(){
	}
}

trait AuditWorldVehiclePhysics{
	public $health = 10;
	public function __construct(Level $level){
		$this->setLevel($level);
		$this->server = $level->getServer();
		$this->id = 102;
		$this->health = 10;
		$this->x = 2.5;
		$this->y = 63;
		$this->z = 3.5;
		$this->lastUpdate = 0;
		$this->timings = new TimingsHandler("audit world vehicle");
		$this->temporalVector = new Vector3();
	}

	public function move($dx, $dy, $dz){
		$this->onGround = true;
	}

	public function updateMovement(){
	}

	public function __destruct(){
	}
}

class AuditWorldBoat extends Boat{
	use AuditWorldVehiclePhysics;

	public function entityBaseTick($tickDiff = 1){
		return true;
	}

	public function isInsideOfWater(){
		return false;
	}

	public function getDrops(){
		return [];
	}
}

class AuditWorldMinecart extends Minecart{
	use AuditWorldVehiclePhysics;

	protected function checkObstruction($x, $y, $z){
		return false;
	}
}

class AuditWorldLowFrictionBlock extends \pocketmine\block\Stone{
	public function getFrictionFactor(){
		return 0.9;
	}
}

class AuditWorldTest{
	private static function property(string $class, string $name) : ReflectionProperty{
		$property = new ReflectionProperty($class, $name);
		$property->setAccessible(true);
		return $property;
	}

	private static function world() : Level{
		$level = (new ReflectionClass(Level::class))->newInstanceWithoutConstructor();
		$server = new AuditWorldServer();
		$server->callbackLevel = $level;
		self::property(Level::class, "server")->setValue($level, $server);
		self::property(Level::class, "provider")->setValue($level, new AuditWorldMemoryProvider($level));
		self::property(Level::class, "folderName")->setValue($level, "audit-world");
		self::property(Level::class, "temporalVector")->setValue($level, new Vector3());
		self::property(Level::class, "temporalPosition")->setValue($level, new Position(0, 0, 0, $level));
		$states = array_fill(0, 4096, Block::get(Block::AIR));
		foreach([Block::STONE, Block::DIRT, Block::WATER, Block::STILL_WATER, Block::SPONGE] as $id){
			for($data = 0; $data < 16; ++$data){
				$states[($id << 4) | $data] = Block::get($id, $data);
			}
		}
		$states[(Block::STONE << 4) | 4] = new AuditWorldLowFrictionBlock(4);
		self::property(Level::class, "blockStates")->setValue($level, $states);
		$timer = new TimingsHandler("audit world chunk");
		$level->timings = (object) [
			"syncChunkLoadTimer" => $timer,
			"doChunkUnload" => $timer,
			"syncChunkSendTimer" => $timer,
			"syncChunkSendPrepareTimer" => $timer,
			"syncChunkLoadEntitiesTimer" => $timer,
			"syncChunkLoadTileEntitiesTimer" => $timer
		];
		return $level;
	}

	private static function tileData(int $x, array $fields) : CompoundTag{
		return new CompoundTag("", array_merge([new IntTag("x", $x), new IntTag("y", 60), new IntTag("z", 4)], $fields));
	}

	public static function run() : array{
		if(!defined("ENDIANNESS")){
			define("ENDIANNESS", pack("S", 1) === "\x01\x00" ? Binary::LITTLE_ENDIAN : Binary::BIG_ENDIAN);
		}
		Block::init();
		Item::init();
		InventoryType::init();
		\pocketmine\event\Timings::$playerChunkSendTimer = new TimingsHandler("audit player chunk send");
		$level = self::world();
		$provider = $level->getProvider();
		$chunk = Chunk::getEmptyChunk(0, 0, $provider);
		$level->setChunk(0, 0, $chunk, false);
		$simple = new SimpleChunkManager(17);
		$simple->setChunk(0, 0, Chunk::getEmptyChunk(0, 0));
		$out = [];

		foreach(["level" => $level, "worker" => $simple] as $label => $world){
			$world->setBlockIdAt(1, 0, 1, Block::DIRT);
			$world->setBlockDataAt(1, 0, 1, 2);
			$world->setBlockLightAt(1, 0, 1, 5);
			$world->setBlockIdAt(1, 127, 1, Block::STONE);
			$world->setBlockDataAt(1, 127, 1, 3);
			$world->setBlockLightAt(1, 127, 1, 9);
			$reads = true;
			foreach([-1, 128] as $y){
				$reads = $reads && $world->getBlockIdAt(1, $y, 1) === Block::AIR && $world->getBlockDataAt(1, $y, 1) === 0 && $world->getBlockLightAt(1, $y, 1) === 0;
				$world->setBlockIdAt(1, $y, 1, Block::AIR);
				$world->setBlockDataAt(1, $y, 1, 0);
				$world->setBlockLightAt(1, $y, 1, 0);
			}
			$out[] = ["raw_" . $label . "_height", $reads && $world->getBlockIdAt(1, 0, 1) === Block::DIRT && $world->getBlockDataAt(1, 0, 1) === 2 && $world->getBlockLightAt(1, 0, 1) === 5 && $world->getBlockIdAt(1, 127, 1) === Block::STONE && $world->getBlockDataAt(1, 127, 1) === 3 && $world->getBlockLightAt(1, 127, 1) === 9, "Y=0 and Y=127 are independent of out-of-range reads and writes"];
		}
		$level->setBlockSkyLightAt(1, 0, 1, 7);
		$level->setBlockExtraDataAt(1, 0, 1, 3, 5);
		$lookups = $provider->lookups;
		$heightRead = $level->getBlockSkyLightAt(1, 128, 1) === 0 && $level->getBlockExtraDataAt(1, 128, 1) === 0;
		$level->setBlockSkyLightAt(1, 128, 1, 0);
		$level->setBlockExtraDataAt(1, 128, 1, 0, 0);
		$out[] = ["raw_extra_and_skylight_height", $heightRead && $provider->lookups === $lookups && $level->getBlockSkyLightAt(1, 0, 1) === 7 && $level->getBlockExtraDataAt(1, 0, 1) === 0x0503, "no provider lookup for out-of-height writes"];
		$top = $level->getBlockAt(1, 127, 1);
		$out[] = ["object_block_cache_height", $top->getId() === Block::STONE && $level->getBlockAt(1, -1, 1)->getId() === Block::AIR && $level->getBlockAt(1, 127, 1) === $top, "boundary reads do not alias cached blocks"];
		$level->setBlockSkyLightAt(1, 0, 1, 6);
		$level->setBlockSkyLightAt(1, 127, 1, 8);
		$fullChecks = [$level->getFullBlock(1, 0, 1), $level->getFullBlock(1, 127, 1), $level->getFullBlock(1, -1, 1), $level->getFullBlock(1, 128, 1), $level->getFullLight(new Vector3(1, 0, 1)), $level->getFullLight(new Vector3(1, 127, 1)), $level->getFullLight(new Vector3(1, -1, 1)), $level->getFullLight(new Vector3(1, 128, 1))];
		$out[] = ["full_block_and_light_y_bounds", $fullChecks === [(Block::DIRT << 4 | 2), (Block::STONE << 4 | 3), 0, 0, 6, 9, 0, 15], "exact height endpoints and explicit open-sky boundary: " . json_encode($fullChecks)];
		$level->setDimension(Level::DIMENSION_NETHER);
		$out[] = ["nether_has_no_sky_above_height", $level->getFullLight(new Vector3(1, 128, 1)) === 0, "dimension-specific upper boundary"];
		$missing = self::world();
		$out[] = ["missing_chunk_full_block_and_light", $missing->getFullBlock(0, 64, 0) === 0 && $missing->getFullLight(new Vector3(0, 64, 0)) === 0, "no dereference of absent chunk"];

		$neighbor = $level->getBlockAt(-1, 63, 1);
		$replacement = Chunk::getEmptyChunk(0, 0, $provider);
		$replacement->setBlockId(1, 127, 1, Block::DIRT);
		$level->setChunk(0, 0, $replacement, false);
		$out[] = ["chunk_replacement_invalidates_only_its_blocks", $level->getBlockAt(1, 127, 1)->getId() === Block::DIRT && $level->getBlockAt(-1, 63, 1) === $neighbor, "replacement leaves neighbor cache entries intact"];
		$level->unloadChunk(0, 0, false, false);
		$empty = $level->getBlockAt(1, 127, 1);
		$provider->setChunk(0, 0, $chunk);
		$loaded = $level->loadChunk(0, 0, false);
		$out[] = ["chunk_unload_and_reload_invalidates_cached_air", $empty->getId() === Block::AIR && $loaded && $level->getBlockAt(1, 127, 1)->getId() === Block::STONE, "unloaded placeholder is evicted when the chunk loads"];
		$level->setBlockDataAt(1, 127, 1, 4);
		$out[] = ["raw_write_invalidates_cached_damage", $level->getBlockAt(1, 127, 1)->getDamage() === 4, "cached state tracks valid raw writes"];
		for($y = 0; $y < 128; ++$y){
			for($x = 0; $x < 16; ++$x){
				$level->getBlockAt($x, $y, 2);
			}
		}
		$neighbor = $level->getBlockAt(-1, 63, 2);
		$level->setBlockDataAt(1, 127, 1, 4);
		$hot = $level->getBlockAt(1, 127, 1);
		$level->clearCache();
		$keptHot = $level->getBlockAt(1, 127, 1) === $hot;
		$level->setChunk(0, 0, $replacement, true);
		$out[] = ["chunk_cache_index_survives_partial_trim", $keptHot && $level->getBlockAt(1, 127, 1)->getId() === Block::DIRT && $level->getBlockAt(-1, 63, 2) === $neighbor, "periodic trim keeps recent blocks and later chunk eviction stays selective"];
		$level->setChunk(0, 0, $chunk, false);
		$pos = new Vector3(1, 0, 1);
		$falsey = true;
		foreach([false, "0", "", [], 0] as $value){
			$level->setBlockTempData($pos, "previous");
			$level->setBlockTempData($pos, $value);
			$falsey = $falsey && $level->getBlockTempData($pos) === $value;
		}
		$level->setBlockTempData($pos, null);
		$out[] = ["temporary_block_data_strict_null", $falsey && self::property(Level::class, "blockTempData")->getValue($level) === [], "non-null falsey values survive; null removes the entry"];

		self::vehicles($out, $level);
		self::sponge($out, $level);
		self::tiles($out, $chunk);
		self::storage($out, $level);
		self::chunkReadAndSend($out);
		self::populationNeighborPreload($out);
		return $out;
	}

	private static function vehicles(array &$out, Level $level){
		$rider = new AuditWorldRider($level);
		$boat = new AuditWorldBoat($level);
		$rider->linkEntity($boat);
		$boat->onUpdate(4);
		$out[] = ["boat_tick_preserves_riding", $rider->getLinkedEntity() === $boat && $boat->getLinkedEntity() === $rider && $boat->getLinkedType() === 1, "normal ticking preserves both links"];
		$rider->setLinked(0, $boat);
		$out[] = ["rider_dismount_clears_both_sides", $rider->getLinkedEntity() === null && $boat->getLinkedEntity() === null && end($rider->links) === [$boat->getId(), 0, 3], "legacy client-local unlink packet is unchanged"];
		$rider->linkEntity($boat);
		self::property(Entity::class, "linkedType")->setValue($boat, 0);
		// Player::close() invokes this parent cleanup after disconnecting its interface state.
		(new ReflectionMethod(Entity::class, "close"))->invoke($rider);
		$out[] = ["rider_disconnect_cleans_half_link", $rider->getLinkedEntity() === null && $boat->getLinkedEntity() === null && $rider->getLinkedType() === 0 && $boat->getLinkedType() === 0, "Entity::close clears both references even with a zero link type"];
		$rider = new AuditWorldRider($level);
		$rider->linkEntity($boat);
		$boat->close();
		$out[] = ["closing_vehicle_cleans_link", $rider->getLinkedEntity() === null && $boat->getLinkedEntity() === null && end($rider->links) === [$boat->getId(), 0, 3], "rider receives normal unlink notification"];
		$boat = new AuditWorldBoat($level);
		$rider->linkEntity($boat);
		self::property(Entity::class, "linkedEntity")->setValue($rider, null);
		$rider->setLinked(0, $boat);
		$out[] = ["dismount_cleans_reverse_only_link", $rider->getLinkedType() === 0 && $boat->getLinkedEntity() === null && $boat->getLinkedType() === 0, "a missing reference does not leave a stale ride type"];

		$cart = new AuditWorldMinecart($level);
		$level->setBlockIdAt(2, 62, 3, Block::STONE);
		$level->setBlockDataAt(2, 62, 3, 4);
		$cart->motionX = 1;
		$cart->onUpdate(5);
		$out[] = ["minecart_uses_ground_under_its_z", abs($cart->motionX - 0.81) < 0.00001, "ground friction 0.9 times drag multiplier 0.9"];
	}

	private static function sponge(array &$out, Level $level){
		$sponge = Block::get(Block::SPONGE, 0, new Position(6, 62, 6, $level));
		$level->setBlockIdAt(6, 62, 7, Block::WATER);
		$level->setBlockIdAt(7, 62, 6, Block::STILL_WATER);
		$level->setBlockIdAt(6, 62, 8, Block::DIRT);
		$placed = $sponge->place(Item::get(Block::SPONGE), $sponge, $sponge, 0, 0, 0, 0);
		$out[] = ["sponge_place_absorbs_both_kinds_of_water", $placed && $level->getBlockIdAt(6, 62, 7) === Block::AIR && $level->getBlockIdAt(7, 62, 6) === Block::AIR && $level->getBlockIdAt(6, 62, 8) === Block::DIRT, "both waters removed, land preserved"];
		$level->setBlockIdAt(7, 62, 6, Block::STILL_WATER);
		$sponge->onUpdate(Level::BLOCK_UPDATE_NORMAL);
		$out[] = ["sponge_neighbor_update_absorbs_still_water", $level->getBlockIdAt(7, 62, 6) === Block::AIR, "normal neighbor update"];
		$out[] = ["unplaced_block_has_no_metadata", Block::get(Block::DIRT)->hasMetadata("test") === false, "explicit false for detached blocks"];
		self::property(Level::class, "blockMetadata")->setValue($level, new class{
			public function hasMetadata(Block $block, $key){
				return $block->getId() === Block::SPONGE && $key === "present";
			}
		});
		$out[] = ["placed_block_returns_metadata_lookup", $sponge->hasMetadata("present") === true && $sponge->hasMetadata("absent") === false, "propagates positive and negative lookups"];
	}

	private static function tiles(array &$out, Chunk $chunk){
		$legacy = self::tileData(0, [new ShortTag("BurnTime", 80), new ShortTag("CookTime", 10)]);
		$furnace = new Furnace($chunk, $legacy);
		$furnace->saveNBT();
		$codec = new NBT(NBT::LITTLE_ENDIAN);
		$codec->setData($furnace->namedtag);
		$roundTrip = new NBT(NBT::LITTLE_ENDIAN);
		$roundTrip->read($codec->write());
		$data = $roundTrip->getData();
		$out[] = ["legacy_furnace_progress_nbt_round_trip", $data["MaxTime"] === 80 && $data["BurnTime"] === 80 && $data["CookTime"] === 10, "distinct MaxTime and BurnTime tags survive serialization"];
		$furnace->close();
		$furnace = new Furnace($chunk, $data);
		$furnace->onUpdate();
		$out[] = ["legacy_furnace_can_resume_ticking", $furnace->namedtag["BurnTime"] === 79 && $furnace->namedtag["BurnTicks"] === 198, "progress resumes with the preserved denominator"];
		$furnace->close();
		$badMax = new Furnace($chunk, self::tileData(0, [new ShortTag("BurnTime", 60), new ShortTag("MaxTime", 0)]));
		$badMax->onUpdate();
		$out[] = ["furnace_incomplete_progress_has_positive_denominator", $badMax->namedtag["MaxTime"] === 60 && $badMax->namedtag["BurnTicks"] > 0, "an incomplete saved progress record is normalized"];
		$badMax->close();

		$stone = Item::get(Block::STONE);
		foreach([Furnace::class, Chest::class, Dispenser::class, Dropper::class, Hopper::class, BrewingStand::class] as $x => $class){
			$items = new ListTag("Items", [NBT::putItemHelper($stone, 1), NBT::putItemHelper(Item::get(Block::DIRT), 1), new StringTag("", "unreadable saved entry")]);
			$tile = new $class($chunk, self::tileData($x, [$items]));
			$size = $tile->getSize();
			$valid = $tile->getItem(1)->getId() === Block::STONE && $tile->namedtag->Items->getCount() === 1;
			for($i = 0; $i < $size; ++$i){
				$valid = $tile->setItem($i, $stone) && $valid;
			}
			$valid = $valid && !$tile->setItem($size, $stone) && !$tile->setItem(-1, $stone) && $tile->getItem($size)->getId() === Block::AIR && $tile->namedtag->Items->getCount() === $size;
			$tile->setItem($size - 1, Item::get(Block::AIR));
			$out[] = ["container_slots_" . (new ReflectionClass($class))->getShortName(), $valid && $tile->setItem($size - 1, $stone) && $tile->getItem($size - 1)->getId() === Block::STONE, "normal slots and sparse-list reuse; first valid duplicate wins"];
			$tile->close();
		}
		$frame = new ItemFrame($chunk, self::tileData(0, [new StringTag("Item", "unreadable saved item")]));
		$out[] = ["item_frame_recovers_missing_item_record", $frame->getItem()->getId() === Block::AIR && !isset($frame->getSpawnCompound()->Item), "empty frame can be read and spawned"];
		$frame->close();
		$spawner = new MobSpawner($chunk, self::tileData(0, [new IntTag("MinSpawnDelay", 80), new IntTag("MaxSpawnDelay", 20)]));
		$out[] = ["spawner_recovers_unordered_delay", $spawner->getDelay() === 80 && $spawner->getMaxSpawnDelay() === 80, "keeps minimum from the saved range"];
		$spawner->close();
	}

	private static function storage(array &$out, Level $level){
		$provider = $level->getProvider();
		$chunk = $level->getLoadedChunk(0, 0);
		$chunk->setChanged();
		$provider->failSaves = true;
		$out[] = ["failed_save_preserves_dirty_chunk", !$level->saveChunks() && $chunk->hasChanged(), "false return leaves dirty marker intact"];
		$provider->failSaves = false;
		$provider->setChunk($chunk->getX(), $chunk->getZ(), $chunk);
		$out[] = ["save_retry_clears_dirty_chunk", $level->saveChunks() && !$chunk->hasChanged(), "same chunk saves on normal retry"];

		$provider->failSaves = true;
		$chunk->setChanged();
		$unloaded = $level->unloadChunk(0, 0, false, true);
		$out[] = ["failed_unload_preserves_chunk_and_retry_queue", !$unloaded && $level->getLoadedChunk(0, 0) === $chunk && $chunk->hasChanged(), "dirty world chunk remains available after save refusal (result=" . var_export($unloaded, true) . ")"];
		$provider->failSaves = false;
		$provider->failUnloads = true;
		$refused = $level->unloadChunk(0, 0, false, false);
		$out[] = ["provider_unload_refusal_preserves_world_chunk", !$refused && $level->getLoadedChunk(0, 0) === $chunk, "false unload result is not treated as success (result=" . var_export($refused, true) . ")"];
		$provider->failUnloads = false;
		$provider->setChunk(0, 0, $chunk);
		$provider->failSaves = true;
		$level->close();
		$closed = $provider->closeCalls === 1 && $chunk->hasChanged() && $level->getLoadedChunk(0, 0) === null;
		$out[] = ["close_attempts_provider_after_chunk_failure", $closed, "later provider close is attempted and failure is reported (calls=" . $provider->closeCalls . ", dirty=" . (int) $chunk->hasChanged() . ")"];
	}

	private static function chunkReadAndSend(array &$out){
		$level = self::world();
		$provider = $level->getProvider();
		$loader = new AuditWorldRider($level);
		$provider->failReads = true;
		$thrown = false;
		try{
			$level->registerChunkLoader($loader, 4, 5, true);
		}catch(\pocketmine\utils\ChunkException $e){
			$thrown = true;
		}
		$out[] = ["failed_chunk_read_rolls_back_loader", $thrown && !$level->isChunkInUse(4, 5) && $level->isChunkReadDeferred(4, 5), "read error is distinct from absent chunk; retry is deferred"];
		$provider->failReads = false;
		self::property(Level::class, "chunkReadRetryAt")->setValue($level, []);
		$provider->setChunk(4, 5, Chunk::getEmptyChunk(4, 5, $provider));
		$loaded = $level->registerChunkLoader($loader, 4, 5, true);
		$out[] = ["chunk_read_registration_can_retry", $loaded && $level->isChunkInUse(4, 5) && $level->getLoadedChunk(4, 5) instanceof FullChunk, "successful retry registers and loads normally"];

		$index = Level::chunkHash(4, 5);
		$level->unregisterChunkLoader($loader, 4, 5);
		$level->unloadChunk(4, 5, false, false);
		self::property(Player::class, "loadQueue")->setValue($loader, [$index => true]);
		$provider->failReads = true;
		$sendNext = new ReflectionMethod(Player::class, "sendNextChunk");
		$sendNext->setAccessible(true);
		$sendNext->invoke($loader);
		$playerQueue = self::property(Player::class, "loadQueue")->getValue($loader);
		$readFailureContained = $provider->failReads && !$level->isChunkInUse(4, 5) && $level->getLoadedChunk(4, 5) === null && isset($playerQueue[$index]);
		$out[] = ["player_chunk_send_contains_read_error", $readFailureContained, "failure does not stop this player's tick or discard its queue entry"];

		$provider->failReads = false;
		$provider->setChunk(4, 5, Chunk::getEmptyChunk(4, 5, $provider));
		self::property(Level::class, "chunks")->setValue($level, [$index => $provider->getChunk(4, 5)]);
		$otherIndex = Level::chunkHash(6, 5);
		$provider->setChunk(6, 5, Chunk::getEmptyChunk(6, 5, $provider));
		$chunks = self::property(Level::class, "chunks")->getValue($level);
		$chunks[$otherIndex] = $provider->getChunk(6, 5);
		self::property(Level::class, "chunks")->setValue($level, $chunks);
		$provider->sendFailures = 1;
		$queue = [
			$index => [$loader->getLoaderId() => $loader],
			$otherIndex => [$loader->getLoaderId() => $loader]
		];
		self::property(Level::class, "chunkSendQueue")->setValue($level, $queue);
		self::property(Level::class, "chunkSendTasks")->setValue($level, []);
		$loader->usedChunks[$index] = false;
		$loader->usedChunks[$otherIndex] = false;
		$sendRequests = new ReflectionMethod(Level::class, "processChunkRequest");
		$sendRequests->setAccessible(true);
		$sendRequests->invoke($level);
		$tasks = self::property(Level::class, "chunkSendTasks")->getValue($level);
		$retryAt = self::property(Level::class, "chunkSendRetryAt")->getValue($level);
		$out[] = ["chunk_send_failure_releases_task_for_retry", !isset($tasks[$index]) && isset($retryAt[$index]) && $level->getLoadedChunk(4, 5) instanceof FullChunk, "sync exception clears in-flight state and retains valid chunk"];
		$out[] = ["chunk_send_failure_does_not_abort_other_chunks", $provider->sendCalls === 2 && $level->getServer()->scheduledTasks() === 1, "a later normal chunk request is still scheduled"];
		self::property(Level::class, "chunkSendRetryAt")->setValue($level, []);
		self::property(Level::class, "chunkSendTasks")->setValue($level, []);
		$callsBeforeRetry = $provider->sendCalls;
		$scheduledBeforeRetry = $level->getServer()->scheduledTasks();
		$sendRequests->invoke($level);
		$tasks = self::property(Level::class, "chunkSendTasks")->getValue($level);
		$callsAfterRetry = $provider->sendCalls;
		$scheduledAfterRetry = $level->getServer()->scheduledTasks();
		$retryRegistered = isset($tasks[$index]);
		$otherChunkContinued = isset($tasks[$otherIndex]);
		$out[] = [
			"chunk_send_retry_does_not_require_reregistration",
			$callsAfterRetry - $callsBeforeRetry === 2 and $retryRegistered and $otherChunkContinued and $scheduledAfterRetry - $scheduledBeforeRetry === 2,
			"retry call delta=" . ($callsAfterRetry - $callsBeforeRetry) . ", retry task=" . (int) $retryRegistered . ", other chunk task=" . (int) $otherChunkContinued . ", scheduled delta=" . ($scheduledAfterRetry - $scheduledBeforeRetry)
		];
		self::property(Level::class, "chunkSendQueue")->setValue($level, [$index => [$loader->getLoaderId() => $loader]]);
		self::property(Level::class, "chunkSendTasks")->setValue($level, []);
		self::property(Level::class, "chunkSendRetryAt")->setValue($level, []);
		$sendRequests->invoke($level);
		$failureTasks = self::property(Level::class, "chunkSendTasks")->getValue($level);
		$failedToken = $failureTasks[$index] ?? null;
		$failureHandled = $level->chunkRequestFailed(4, 5, $failedToken, "test serialization failure");
		$retryAt = self::property(Level::class, "chunkSendRetryAt")->getValue($level);
		$releasedTasks = self::property(Level::class, "chunkSendTasks")->getValue($level);
		$currentFailureSchedulesRetry = $failureHandled && !isset($releasedTasks[$index]) && isset($retryAt[$index]) && $retryAt[$index] > microtime(true);
		self::property(Level::class, "chunkSendRetryAt")->setValue($level, []);
		$sendRequests->invoke($level);
		$newFailureTasks = self::property(Level::class, "chunkSendTasks")->getValue($level);
		$newFailureToken = $newFailureTasks[$index] ?? null;
		$staleFailureHandled = $level->chunkRequestFailed(4, 5, $failedToken, "stale serialization failure");
		$afterStaleFailure = self::property(Level::class, "chunkSendTasks")->getValue($level);
		$retryAfterStaleFailure = self::property(Level::class, "chunkSendRetryAt")->getValue($level);
		$out[] = [
			"chunk_async_failure_releases_current_and_ignores_stale",
			is_int($failedToken) and is_int($newFailureToken) and $newFailureToken > $failedToken and $currentFailureSchedulesRetry and !$staleFailureHandled and ($afterStaleFailure[$index] ?? null) === $newFailureToken and !isset($retryAfterStaleFailure[$index]),
			"current failure scheduled retry=" . (int) $currentFailureSchedulesRetry . ", stale failure accepted=" . (int) $staleFailureHandled . ", newer token preserved=" . (int) (($afterStaleFailure[$index] ?? null) === $newFailureToken)
		];
		$out = array_merge($out, self::asyncChunkTaskFailures($level, $provider->getChunk(4, 5)));
		self::property(Level::class, "chunkSendQueue")->setValue($level, [
			$index => [$loader->getLoaderId() => $loader],
			$otherIndex => [$loader->getLoaderId() => $loader]
		]);
		self::property(Level::class, "chunkSendTasks")->setValue($level, []);
		self::property(Level::class, "chunkSendRetryAt")->setValue($level, []);
		$sendRequests->invoke($level);
		$tokens = self::property(Level::class, "chunkSendTasks")->getValue($level);
		$retryToken = $tokens[$index] ?? null;
		$otherToken = $tokens[$otherIndex] ?? null;
		$beforeStaleCallback = count($loader->sentChunks);
		$level->chunkRequestCallback(4, 5, "stale-payload", \pocketmine\network\protocol\FullChunkDataPacket::ORDER_COLUMNS, $retryToken - 1);
		$afterStale = self::property(Level::class, "chunkSendTasks")->getValue($level);
		$out[] = ["chunk_callback_rejects_stale_generation", count($loader->sentChunks) === $beforeStaleCallback && ($afterStale[$index] ?? null) === $retryToken, "old callback neither sends nor clears current token"];
		$level->chunkRequestCallback(6, 5, "continuation-payload", \pocketmine\network\protocol\FullChunkDataPacket::ORDER_COLUMNS, $otherToken);
		$afterOther = self::property(Level::class, "chunkSendTasks")->getValue($level);
		$out[] = ["chunk_callback_accepts_matching_generation", count($loader->sentChunks) === $beforeStaleCallback + 1 && !isset($afterOther[$otherIndex]), "sends=" . count($loader->sentChunks) . ", before=" . $beforeStaleCallback . ", other task cleared=" . (int) !isset($afterOther[$otherIndex])];
		$level->chunkRequestCallback(4, 5, "retry-payload", \pocketmine\network\protocol\FullChunkDataPacket::ORDER_COLUMNS, $retryToken);
		$afterRetry = self::property(Level::class, "chunkSendTasks")->getValue($level);
		$out[] = ["chunk_retry_callback_completes_current_generation", count($loader->sentChunks) === $beforeStaleCallback + 2 && !isset($afterRetry[$index]), "sends=" . count($loader->sentChunks) . ", before=" . $beforeStaleCallback . ", retry task cleared=" . (int) !isset($afterRetry[$index])];
		self::property(Level::class, "chunkSendQueue")->setValue($level, [$index => [$loader->getLoaderId() => $loader]]);
		self::property(Level::class, "chunkSendTasks")->setValue($level, []);
		$sendRequests->invoke($level);
		$oldToken = self::property(Level::class, "chunkSendTasks")->getValue($level)[$index] ?? null;
		$callsBeforeInvalidation = $provider->sendCalls;
		$level->clearChunkCache(4, 5);
		$releasedTasks = self::property(Level::class, "chunkSendTasks")->getValue($level);
		$level->chunkRequestCallback(4, 5, "invalidated-payload", \pocketmine\network\protocol\FullChunkDataPacket::ORDER_COLUMNS, $oldToken);
		$ignoredOldCallback = count($loader->sentChunks) === $beforeStaleCallback + 2 && !isset($releasedTasks[$index]);
		$sendRequests->invoke($level);
		$newTasks = self::property(Level::class, "chunkSendTasks")->getValue($level);
		$newToken = $newTasks[$index] ?? null;
		$sendRequests->invoke($level);
		$noDuplicateRequest = $provider->sendCalls === $callsBeforeInvalidation + 1;
		$level->chunkRequestCallback(4, 5, "current-payload", \pocketmine\network\protocol\FullChunkDataPacket::ORDER_COLUMNS, $newToken);
		$completedTasks = self::property(Level::class, "chunkSendTasks")->getValue($level);
		$out[] = [
			"chunk_cache_invalidation_releases_and_replaces_request",
			is_int($oldToken) and is_int($newToken) and $newToken > $oldToken and $ignoredOldCallback and $noDuplicateRequest and !isset($completedTasks[$index]) and count($loader->sentChunks) === $beforeStaleCallback + 3,
			"old token=" . var_export($oldToken, true) . ", new token=" . var_export($newToken, true) . ", stale ignored=" . (int) $ignoredOldCallback . ", retry call delta=" . ($provider->sendCalls - $callsBeforeInvalidation) . ", matching callback cleared task=" . (int) !isset($completedTasks[$index]) . ", sends=" . count($loader->sentChunks)
		];
		$pendingForRemoval = [
			$index => [$loader->getLoaderId() => $loader],
			$otherIndex => [$loader->getLoaderId() => $loader]
		];
		self::property(Level::class, "chunkSendQueue")->setValue($level, $pendingForRemoval);
		$level->unregisterChunkLoader($loader, 4, 5);
		$pending = self::property(Level::class, "chunkSendQueue")->getValue($level);
		$out[] = ["chunk_loader_removal_clears_pending_send", !isset($pending[$index]) && isset($pending[$otherIndex]), "only the removed chunk's player reference is released"];
	}

	private static function populationNeighborPreload(array &$out){
		$previousTimer = \pocketmine\event\Timings::$populationTimer;
		\pocketmine\event\Timings::$populationTimer = new class{
			public function startTiming(){
			}
			public function stopTiming(){
			}
		};
		try{
			$level = self::world();
			$server = $level->getServer();
			$level->populateChunk(0, 0, true);
			$scheduler = $server->getScheduler();
			$tasks = $scheduler->tasks;
			$task = $tasks[0] ?? null;
			$loadedRaw = $task instanceof \pocketmine\level\generator\PopulationTask ? $task->chunkLoaded : null;
			$loaded = is_string($loadedRaw) ? @unserialize($loadedRaw) : null;
			$allLoaded = is_array($loaded) and count($loaded) === 9;
			if($allLoaded){
				foreach($loaded as $value){
					if($value !== true){
						$allLoaded = false;
						break;
					}
				}
			}
			$neighborsLoaded = true;
			for($xx = -1; $xx <= 1; ++$xx){
				for($zz = -1; $zz <= 1; ++$zz){
					if(!$level->isChunkLoaded($xx, $zz)){
						$neighborsLoaded = false;
					}
				}
			}
			$out[] = ["population_preloads_3x3_neighbors", $allLoaded and $neighborsLoaded and $server->scheduledTasks() === 1, "all 3x3 chunks are loaded before the population snapshot so edge decorations are written back"];

			$level2 = self::world();
			$server2 = $level2->getServer();
			$provider2 = $level2->getProvider();
			$level2->getChunk(0, 0, true);
			$provider2->failReads = true;
			$threw = false;
			try{
				$level2->populateChunk(0, 0, true);
			}catch(\pocketmine\utils\ChunkException $e){
				$threw = true;
			}
			$queue = self::property(Level::class, "chunkPopulationQueue")->getValue($level2);
			$locks = self::property(Level::class, "chunkPopulationLock")->getValue($level2);
			$deferred = $level2->isChunkReadDeferred(0, 0);
			$out[] = ["population_neighbor_failure_defers_center", $threw and $server2->scheduledTasks() === 0 and $queue === [] and $locks === [] and $deferred, "a failed neighbor load aborts the population snapshot and defers the center chunk"];
		}finally{
			\pocketmine\event\Timings::$populationTimer = $previousTimer;
		}
	}

	private static function asyncChunkTaskFailures(Level $level, Chunk $anvilChunk) : array{
		$out = [];
		$index = Level::chunkHash(4, 5);
		$loader = new AuditWorldRider($level);
		$state = [];
		foreach(["chunkSendQueue", "chunkSendTasks", "chunkSendRetryAt"] as $propertyName){
			$state[$propertyName] = self::property(Level::class, $propertyName)->getValue($level);
		}
		$classes = [
			"anvil" => \pocketmine\level\format\anvil\ChunkRequestTask::class,
			"mcregion" => \pocketmine\level\format\mcregion\ChunkRequestTask::class
		];
		foreach($classes as $name => $taskClass){
			$chunk = $name === "anvil" ? $anvilChunk : \pocketmine\level\format\mcregion\Chunk::getEmptyChunk(4, 5);
			$token = $name === "anvil" ? 7001 : 7002;
			self::property(Level::class, "chunkSendQueue")->setValue($level, [$index => [$loader->getLoaderId() => $loader]]);
			self::property(Level::class, "chunkSendTasks")->setValue($level, [$index => $token]);
			self::property(Level::class, "chunkSendRetryAt")->setValue($level, []);
			if($name === "anvil"){
				$task = new class($level, $chunk, $token) extends \pocketmine\level\format\anvil\ChunkRequestTask{
					protected function getTiles() : string{
						throw new \RuntimeException("mock chunk serialization failure");
					}
				};
			}else{
				$task = new class($level, $chunk, $token) extends \pocketmine\level\format\mcregion\ChunkRequestTask{
					protected function getTiles() : string{
						throw new \RuntimeException("mock chunk serialization failure");
					}
				};
			}
			$task->run();
			$notCrashed = !$task->isCrashed() && $task->isFinished() && $task->hasResult();
			$task->onCompletion($level->getServer());
			$tasks = self::property(Level::class, "chunkSendTasks")->getValue($level);
			$retryAt = self::property(Level::class, "chunkSendRetryAt")->getValue($level);
			$out[] = [
				"{$name}_chunk_task_failure_completion",
				$notCrashed && !isset($tasks[$index]) && isset($retryAt[$index]) && $retryAt[$index] > microtime(true),
				"caught failure finished=" . (int) $task->isFinished() . ", crashed=" . (int) $task->isCrashed() . ", retry scheduled=" . (int) isset($retryAt[$index])
			];
		}
		foreach($state as $propertyName => $value){
			self::property(Level::class, $propertyName)->setValue($level, $value);
		}
		return $out;
	}
}
