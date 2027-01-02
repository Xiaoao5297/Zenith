<?php

/**
 * 实体 / TileEntity / 玩家数据持久化与多区块边界一致性离线功能测试。
 *
 * 覆盖：
 *  - 实体生产工厂（Entity::createEntity）与 saveNBT 字段；
 *  - TileEntity 经真实 Anvil / McRegion 区域文件保存、重载与方块一致性；
 *  - 区块实体经区域文件保存重载；
 *  - 掉落物实体 NBT 经区块加载路径恢复物品堆叠数量/伤害/自定义 NBT；
 *  - Server::saveOfflinePlayerData / getOfflinePlayerData 读写与覆盖循环；
 *  - 相邻区块边界方块/元数据/光照/群系在区域文件中的隔离与一致性；
 *  - 损坏/未知实体与 TileEntity 记录不阻塞同区块有效记录加载。
 *
 * 不启动服务端、网络或线程；所有临时目录在 finally 中清理。
 */

use pocketmine\block\Block;
use pocketmine\entity\Arrow;
use pocketmine\entity\Entity;
use pocketmine\entity\FallingSand;
use pocketmine\entity\Item as DroppedItem;
use pocketmine\entity\PrimedTNT;
use pocketmine\entity\XPOrb;
use pocketmine\inventory\InventoryType;
use pocketmine\item\Item;
use pocketmine\level\format\anvil\Anvil;
use pocketmine\level\generator\biome\Biome;
use pocketmine\level\format\anvil\Chunk as AnvilChunk;
use pocketmine\level\format\anvil\RegionLoader as AnvilRegionLoader;
use pocketmine\level\format\FullChunk;
use pocketmine\level\format\mcregion\Chunk as McRegionChunk;
use pocketmine\level\format\mcregion\McRegion;
use pocketmine\level\format\mcregion\RegionLoader as McRegionRegionLoader;
use pocketmine\level\Level;
use pocketmine\level\Position;
use pocketmine\math\Vector3;
use pocketmine\nbt\NBT;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\DoubleTag;
use pocketmine\nbt\tag\FloatTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\LongTag;
use pocketmine\nbt\tag\ShortTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\nbt\tag\Tag;
use pocketmine\Server;
use pocketmine\tile\Chest;
use pocketmine\tile\FlowerPot;
use pocketmine\tile\Furnace;
use pocketmine\tile\Sign;
use pocketmine\tile\Tile;

foreach(["Logger", "ThreadedLogger", "ClassLoader", "BaseClassLoader"] as $splFile){
	require_once dirname(__DIR__) . "/src/spl/" . $splFile . ".php";
}

spl_autoload_register(function($class){
	if(strpos($class, "pocketmine\\") === 0){
		$file = dirname(__DIR__) . "/src/" . str_replace("\\", "/", $class) . ".php";
		if(is_file($file)){
			require_once $file;
		}
	}
});

class FunctionalEntityPersistenceTimer{
	public function startTiming(){
	}

	public function stopTiming(){
	}
}

class FunctionalEntityPersistenceLogger{
	public $messages = [];

	public function emergency($message){
		$this->log("emergency", $message);
	}

	public function alert($message){
		$this->log("alert", $message);
	}

	public function critical($message){
		$this->log("critical", $message);
	}

	public function error($message){
		$this->log("error", $message);
	}

	public function warning($message){
		$this->log("warning", $message);
	}

	public function notice($message){
		$this->log("notice", $message);
	}

	public function info($message){
		$this->log("info", $message);
	}

	public function debug($message){
		$this->log("debug", $message);
	}

	public function log($level, $message){
		$this->messages[] = (string) $level . ": " . (string) $message;
	}

	public function logException(\Throwable $e, $trace = null){
		$this->error($e->getMessage());
	}
}

class FunctionalEntityPersistenceServer extends Server{
	public $events = [];
	public $messages = [];

	public function __construct(){
	}

	public function getPluginManager(){
		return $this;
	}

	public function callEvent($event){
		$this->events[] = is_object($event) ? get_class($event) : (string) $event;
		return $event;
	}

	public function getLogger(){
		return $this;
	}

	public function emergency($message){
		$this->messages[] = (string) $message;
	}

	public function alert($message){
		$this->messages[] = (string) $message;
	}

	public function critical($message){
		$this->messages[] = (string) $message;
	}

	public function error($message){
		$this->messages[] = (string) $message;
	}

	public function warning($message){
		$this->messages[] = (string) $message;
	}

	public function notice($message){
		$this->messages[] = (string) $message;
	}

	public function info($message){
		$this->messages[] = (string) $message;
	}

	public function debug($message){
		$this->messages[] = (string) $message;
	}

	public function log($level, $message){
		$this->messages[] = (string) $level . ": " . (string) $message;
	}

	public function logException(\Throwable $e, $trace = null){
		$this->error($e->getMessage());
	}

	public function getTick(){
		return 0;
	}

	public function getDifficulty(){
		return 1;
	}

	public function getProperty($variable, $defaultValue = null){
		return $defaultValue;
	}

	public function isWorldNaturalMobSpawnDisabled($level) : bool{
		return true;
	}

	public function getCraftingManager(){
		return null;
	}
}

class FunctionalEntityPersistenceTest{

	public static function run() : array{
		if(!defined("ENDIANNESS")){
			define("ENDIANNESS", pack("d", 1) === "\77\360\0\0\0\0\0\0" ? 1 : 0);
		}
		if(!defined("pocketmine\\DEBUG")){
			define("pocketmine\\DEBUG", 0);
		}
		Block::init();
		Item::init();
		InventoryType::init();
		Biome::init();

		$entityKnown = self::snapshotStatic(Entity::class, "knownEntities");
		$entityShort = self::snapshotStatic(Entity::class, "shortNames");
		$tileKnown = self::snapshotStatic(Tile::class, "knownTiles");
		$tileShort = self::snapshotStatic(Tile::class, "shortNames");
		$entityCount = Entity::$entityCount;
		$tileCount = Tile::$tileCount;

		foreach([DroppedItem::class, Arrow::class, XPOrb::class, FallingSand::class, PrimedTNT::class] as $class){
			Entity::registerEntity($class);
		}
		foreach([Chest::class, Furnace::class, Sign::class, FlowerPot::class] as $class){
			Tile::registerTile($class);
		}

		$dir = sys_get_temp_dir() . "/zenith-functional-entity-persistence-" . uniqid("", true) . "/";
		if(!file_exists($dir) and !mkdir($dir, 0777, true) and !is_dir($dir)){
			return [["temp_dir_created", false, "could not create " . $dir]];
		}

		try{
			$tests = [
				"item_stack_nbt_helper_roundtrip" => "testItemStackNbtHelperRoundtrip",
				"entity_item_factory_and_scalar_roundtrip" => "testEntityItemFactoryAndScalarRoundtrip",
				"entity_arrow_nbt_roundtrip" => "testEntityArrowNbtRoundtrip",
				"entity_xp_orb_nbt_roundtrip" => "testEntityXpOrbNbtRoundtrip",
				"entity_falling_sand_fields" => "testEntityFallingSandFields",
				"tile_entities_region_roundtrip_anvil" => "testTileEntitiesAnvil",
				"tile_entities_region_roundtrip_mcr" => "testTileEntitiesMcr",
				"entity_chunk_region_roundtrip_anvil" => "testEntityChunkRoundtripAnvil",
				"entity_chunk_region_roundtrip_mcr" => "testEntityChunkRoundtripMcr",
				"dropped_item_entity_chunk_load" => "testDroppedItemChunkLoad",
				"player_data_save_reload_loop" => "testPlayerDataSaveReloadLoop",
				"player_data_overwrite_and_fresh_server_read" => "testPlayerDataOverwrite",
				"player_data_invalid_name_rejected" => "testPlayerDataInvalidName",
				"multi_chunk_boundary_persistence_anvil" => "testMultiChunkBoundaryAnvil",
				"multi_chunk_boundary_persistence_mcr" => "testMultiChunkBoundaryMcr",
				"malformed_chunk_entity_tile_entries_anvil" => "testMalformedChunkEntriesAnvil",
				"malformed_chunk_entity_tile_entries_mcr" => "testMalformedChunkEntriesMcr",
			];
			$results = [];
			foreach($tests as $name => $method){
				$results[] = self::check($name, function() use ($dir, $method){
					return self::$method($dir);
				});
			}
			return $results;
		}finally{
			self::restoreStatic(Entity::class, "knownEntities", $entityKnown);
			self::restoreStatic(Entity::class, "shortNames", $entityShort);
			self::restoreStatic(Tile::class, "knownTiles", $tileKnown);
			self::restoreStatic(Tile::class, "shortNames", $tileShort);
			Entity::$entityCount = $entityCount;
			Tile::$tileCount = $tileCount;
			self::removeDirectory($dir);
		}
	}

	private static function check(string $name, callable $callback) : array{
		try{
			$result = $callback();
			if(is_array($result) and count($result) === 2){
				return [$name, (bool) $result[0], (string) $result[1]];
			}
			return [$name, false, "invalid test result"];
		}catch(\Throwable $e){
			return [$name, false, get_class($e) . ": " . $e->getMessage() . " @ " . basename($e->getFile()) . ":" . $e->getLine()];
		}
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

	private static function set($object, string $property, $value, ?string $owner = null) : void{
		$ref = new ReflectionProperty($owner ?? get_class($object), $property);
		$ref->setAccessible(true);
		$ref->setValue($object, $value);
	}

	private static function preparePath(string $path) : string{
		$path = rtrim($path, "/\\") . "/";
		if(!is_dir($path . "region")){
			mkdir($path . "region", 0777, true);
		}
		return $path;
	}

	private static function timings(){
		$timer = new FunctionalEntityPersistenceTimer();
		return (object) [
			"syncChunkLoadEntitiesTimer" => $timer,
			"syncChunkLoadTileEntitiesTimer" => $timer,
			"syncChunkLoadTimer" => $timer,
			"syncChunkLoadDataTimer" => $timer,
			"syncChunkSendTimer" => $timer,
			"syncChunkSendPrepareTimer" => $timer,
		];
	}

	private static function createFixture(string $path, string $label, string $providerClass) : array{
		$server = new FunctionalEntityPersistenceServer();
		$provider = (new ReflectionClass($providerClass))->newInstanceWithoutConstructor();
		self::set($provider, "path", $path);
		$level = (new ReflectionClass(Level::class))->newInstanceWithoutConstructor();
		self::set($level, "server", $server);
		self::set($level, "provider", $provider);
		self::set($level, "folderName", $label);
		self::set($level, "temporalVector", new Vector3());
		self::set($level, "temporalPosition", new Position(0, 0, 0, $level));
		$level->timings = self::timings();
		self::set($provider, "level", $level);
		return [$provider, $level, $server];
	}

	private static function loaderClass(string $providerClass) : string{
		return $providerClass === Anvil::class ? AnvilRegionLoader::class : McRegionRegionLoader::class;
	}

	private static function chunkClass(string $providerClass) : string{
		return $providerClass === Anvil::class ? AnvilChunk::class : McRegionChunk::class;
	}

	private static function stackWithTag() : Item{
		$item = Item::get(Item::DYE, 4, 9);
		$item->setCustomName("Lucky Dye");
		$tags = $item->getNamedTag();
		$tags->Origin = new StringTag("Origin", "Zenith");
		$tags->Weight = new IntTag("Weight", 7);
		$item->setNamedTag($tags);
		return $item;
	}

	private static function entityNbt($id, float $x, float $y, float $z, array $extra = []) : CompoundTag{
		$tags = [];
		if($id !== null){
			$tags[] = new StringTag("id", $id);
		}
		$tags[] = new ListTag("Pos", [
			new DoubleTag("", $x),
			new DoubleTag("", $y),
			new DoubleTag("", $z)
		]);
		$tags[] = new ListTag("Motion", [
			new DoubleTag("", 0.0),
			new DoubleTag("", 0.0),
			new DoubleTag("", 0.0)
		]);
		$tags[] = new ListTag("Rotation", [
			new FloatTag("", 0.0),
			new FloatTag("", 0.0)
		]);
		foreach($extra as $tag){
			$tags[] = $tag;
		}
		return new CompoundTag("", $tags);
	}

	private static function tileNbt(string $id, int $x, int $y, int $z, array $extra = []) : CompoundTag{
		$tags = [
			new StringTag("id", $id),
			new IntTag("x", $x),
			new IntTag("y", $y),
			new IntTag("z", $z)
		];
		foreach($extra as $tag){
			$tags[] = $tag;
		}
		return new CompoundTag("", $tags);
	}

	private static function itemTag(Item $item, string $name = "Item") : CompoundTag{
		$tag = NBT::putItemHelper($item);
		$tag->setName($name);
		return $tag;
	}

	private static function tagValues($list) : array{
		$values = [];
		if($list instanceof ListTag){
			foreach($list->getValue() as $tag){
				$values[] = $tag instanceof Tag ? $tag->getValue() : null;
			}
		}
		return $values;
	}

	private static function closeEnough(array $actual, array $expected, float $epsilon = 0.000001) : bool{
		if(count($actual) !== count($expected)){
			return false;
		}
		foreach($expected as $i => $value){
			if(!isset($actual[$i]) or abs((float) $actual[$i] - (float) $value) > $epsilon){
				return false;
			}
		}
		return true;
	}

	private static function rawChunk(string $providerClass, string $path, string $label, CompoundTag $levelNbt) : array{
		list($provider, $level, $server) = self::createFixture($path, $label, $providerClass);
		$writer = new NBT(NBT::BIG_ENDIAN);
		$writer->setData(new CompoundTag("", ["Level" => $levelNbt]));
		$data = $writer->writeCompressed(ZLIB_ENCODING_DEFLATE, 7, NBT::MAX_CHUNK_NBT_BYTES);
		$chunkClass = self::chunkClass($providerClass);
		$chunk = $chunkClass::fromBinary($data, $provider);
		if(!($chunk instanceof FullChunk)){
			throw new \RuntimeException("raw chunk NBT was not accepted by " . $chunkClass);
		}
		return [$chunk, $provider, $level, $server];
	}

	private static function testItemStackNbtHelperRoundtrip(string $dir) : array{
		$item = self::stackWithTag();
		$holder = new CompoundTag("", []);
		$holder->Item = self::itemTag($item);
		$writer = new NBT(NBT::BIG_ENDIAN);
		$writer->setData($holder);
		$reader = new NBT(NBT::BIG_ENDIAN);
		$reader->read($writer->write());
		$root = $reader->getData();
		if(!($root instanceof CompoundTag) or !isset($root->Item) or !($root->Item instanceof CompoundTag)){
			return [false, "named item compound tag did not survive NBT write/read"];
		}
		$loaded = NBT::getItemHelper($root->Item);
		$tags = $loaded->getNamedTag();
		$ok = $loaded->getId() === Item::DYE
			and $loaded->getDamage() === 4
			and $loaded->getCount() === 9
			and $loaded->getCustomName() === "Lucky Dye"
			and is_array($tags) === false
			and $tags instanceof CompoundTag
			and isset($tags->Origin) and $tags->Origin->getValue() === "Zenith"
			and isset($tags->Weight) and (int) $tags->Weight->getValue() === 7;
		return [$ok, $ok ? "count/damage/custom name/NBT round-trip" : "item stack helper mismatch"];
	}

	private static function testEntityItemFactoryAndScalarRoundtrip(string $dir) : array{
		$path = self::preparePath($dir . "entity-item/");
		list($provider, $level, $server) = self::createFixture($path, "entity-item", McRegion::class);
		$chunk = $provider->getEmptyChunk(0, 0);
		$stack = self::stackWithTag();
		$nbt = self::entityNbt("Item", 10.25, 64.5, 3.75, [
			new ListTag("Motion", [
				new DoubleTag("", 0.15),
				new DoubleTag("", -0.05),
				new DoubleTag("", 0.25)
			]),
			new ListTag("Rotation", [
				new FloatTag("", 45.5),
				new FloatTag("", -12.25)
			]),
			new ShortTag("Health", 3),
			new ShortTag("Age", 123),
			new ShortTag("PickupDelay", 15),
			new StringTag("Owner", "alice"),
			new StringTag("Thrower", "bob"),
			self::itemTag($stack),
			new StringTag("CustomName", "Named Drop"),
			new StringTag("CustomNameVisible", "1")
		]);
		$entity = Entity::createEntity("Item", $chunk, $nbt);
		if(!($entity instanceof DroppedItem)){
			return [false, "Entity::createEntity(\"Item\") did not return a dropped item"];
		}
		try{
			$initialOk = !$entity->closed
				and abs($entity->getX() - 10.25) < 0.000001
				and abs($entity->getY() - 64.5) < 0.000001
				and abs($entity->getZ() - 3.75) < 0.000001
				and $entity->getHealth() === 3
				and $entity->getPickupDelay() === 15
				and $entity->getOwner() === "alice"
				and $entity->getThrower() === "bob"
				and $entity->getNameTag() === "Named Drop"
				and $entity->isNameTagVisible() === true
				and $entity->getItem()->getId() === Item::DYE
				and $entity->getItem()->getDamage() === 4
				and $entity->getItem()->getCount() === 9
				and $entity->getItem()->getCustomName() === "Lucky Dye";

			$entity->x = 12.5;
			$entity->y = 66.25;
			$entity->z = 4.75;
			$entity->setMotion(new Vector3(-0.2, 0.1, 0.3));
			$entity->setRotation(90.0, 15.0);
			$entity->setHealth(4);
			$entity->setPickupDelay(7);
			$entity->setOwner("carol");
			$entity->setThrower("dave");
			$entity->setNameTag("Renamed Drop");
			$entity->setNameTagVisible(false);
			$entity->saveNBT();

			$writer = new NBT(NBT::BIG_ENDIAN);
			$writer->setData($entity->namedtag);
			$reader = new NBT(NBT::BIG_ENDIAN);
			$reader->read($writer->write());
			$tag = $reader->getData();
			$savedItem = ($tag instanceof CompoundTag and isset($tag->Item) and $tag->Item instanceof CompoundTag) ? NBT::getItemHelper($tag->Item) : null;
			$savedItemTags = $savedItem instanceof Item ? $savedItem->getNamedTag() : null;
			$savedOk = $tag instanceof CompoundTag
				and isset($tag->id) and $tag->id instanceof StringTag and $tag->id->getValue() === "Item"
				and isset($tag->Pos) and $tag->Pos instanceof ListTag and $tag->Pos->getTagType() === NBT::TAG_Double
				and self::closeEnough(self::tagValues($tag->Pos), [12.5, 66.25, 4.75])
				and isset($tag->Motion) and $tag->Motion instanceof ListTag and $tag->Motion->getTagType() === NBT::TAG_Double
				and self::closeEnough(self::tagValues($tag->Motion), [-0.2, 0.1, 0.3])
				and isset($tag->Rotation) and $tag->Rotation instanceof ListTag and $tag->Rotation->getTagType() === NBT::TAG_Float
				and self::closeEnough(self::tagValues($tag->Rotation), [90.0, 15.0], 0.01)
				and isset($tag->Health) and $tag->Health instanceof ShortTag and (int) $tag->Health->getValue() === 4
				and isset($tag->Age) and $tag->Age instanceof ShortTag and (int) $tag->Age->getValue() === 123
				and isset($tag->PickupDelay) and $tag->PickupDelay instanceof ShortTag and (int) $tag->PickupDelay->getValue() === 7
				and isset($tag->Owner) and $tag->Owner instanceof StringTag and $tag->Owner->getValue() === "carol"
				and isset($tag->Thrower) and $tag->Thrower instanceof StringTag and $tag->Thrower->getValue() === "dave"
				and isset($tag->CustomName) and $tag->CustomName instanceof StringTag and $tag->CustomName->getValue() === "Renamed Drop"
				and isset($tag->CustomNameVisible) and (string) $tag->CustomNameVisible->getValue() === ""
				and isset($tag->Item) and $tag->Item instanceof CompoundTag and $tag->Item->getName() === "Item"
				and isset($tag->Item->id) and $tag->Item->id instanceof ShortTag and (int) $tag->Item->id->getValue() === Item::DYE
				and isset($tag->Item->Count) and $tag->Item->Count instanceof ByteTag and (int) $tag->Item->Count->getValue() === 9
				and isset($tag->Item->Damage) and $tag->Item->Damage instanceof ShortTag and (int) $tag->Item->Damage->getValue() === 4
				and isset($tag->Item->tag) and $tag->Item->tag instanceof CompoundTag and $tag->Item->tag->getName() === "tag"
				and isset($tag->Item->tag->display) and $tag->Item->tag->display instanceof CompoundTag
				and isset($tag->Item->tag->display->Name) and $tag->Item->tag->display->Name instanceof StringTag
					and $tag->Item->tag->display->Name->getValue() === "Lucky Dye"
				and isset($tag->Item->tag->Origin) and $tag->Item->tag->Origin instanceof StringTag
					and $tag->Item->tag->Origin->getValue() === "Zenith"
				and isset($tag->Item->tag->Weight) and $tag->Item->tag->Weight instanceof IntTag
					and (int) $tag->Item->tag->Weight->getValue() === 7
				and $savedItem instanceof Item
				and $savedItem->getId() === Item::DYE
				and $savedItem->getDamage() === 4
				and $savedItem->getCount() === 9
				and $savedItem->getCustomName() === "Lucky Dye"
				and $savedItemTags instanceof CompoundTag
				and isset($savedItemTags->Origin) and $savedItemTags->Origin->getValue() === "Zenith"
				and isset($savedItemTags->Weight) and (int) $savedItemTags->Weight->getValue() === 7;

			$ok = $initialOk and $savedOk;
			$detail = $ok
				? "production factory fields, scalar NBT and named Item compound tag survive (position/motion/rotation/health/age/owner/thrower/name/item id/count/damage/custom tag)"
				: "initial=" . (int) $initialOk . " savedScalars=" . (int) $savedOk;
			return [$ok, $detail];
		}finally{
			if(!$entity->closed){
				$entity->close();
			}
		}
	}

	private static function testEntityArrowNbtRoundtrip(string $dir) : array{
		$path = self::preparePath($dir . "entity-arrow/");
		list($provider, $level, $server) = self::createFixture($path, "entity-arrow", McRegion::class);
		$chunk = $provider->getEmptyChunk(0, 0);
		$nbt = self::entityNbt("Arrow", 3.5, 70.25, 2.5, [
			new ShortTag("Age", 450),
			new ShortTag("Potion", 0)
		]);
		$entity = Entity::createEntity("Arrow", $chunk, $nbt);
		if(!($entity instanceof Arrow)){
			return [false, "Entity::createEntity(\"Arrow\") did not return an arrow"];
		}
		try{
			$entity->x = 4.25;
			$entity->y = 71.5;
			$entity->z = 1.75;
			$entity->setMotion(new Vector3(0.3, -0.1, 0.2));
			$entity->saveNBT();
			$writer = new NBT(NBT::BIG_ENDIAN);
			$writer->setData($entity->namedtag);
			$raw = $writer->write();
			$reader = new NBT(NBT::BIG_ENDIAN);
			$reader->read($raw);
			$tag = $reader->getData();
			$savedOk = $tag instanceof CompoundTag
				and isset($tag->id) and $tag->id->getValue() === "Arrow"
				and self::closeEnough(self::tagValues($tag->Pos), [4.25, 71.5, 1.75])
				and self::closeEnough(self::tagValues($tag->Motion), [0.3, -0.1, 0.2])
				and isset($tag->Age) and (int) $tag->Age->getValue() === 450
				and isset($tag->Potion) and (int) $tag->Potion->getValue() === 0;
			if(!$savedOk){
				return [false, "saved Arrow NBT fields mismatch"];
			}
		}finally{
			if(!$entity->closed){
				$entity->close();
			}
		}

		list($provider2, $level2, $server2) = self::createFixture(self::preparePath($dir . "entity-arrow-reload/"), "entity-arrow-reload", McRegion::class);
		$chunk2 = $provider2->getEmptyChunk(0, 0);
		$reloaded = Entity::createEntity("Arrow", $chunk2, $tag);
		if(!($reloaded instanceof Arrow)){
			return [false, "reloaded Arrow factory failed"];
		}
		try{
			$ok = !$reloaded->closed
				and abs($reloaded->getX() - 4.25) < 0.000001
				and abs($reloaded->getY() - 71.5) < 0.000001
				and abs($reloaded->getZ() - 1.75) < 0.000001
				and self::closeEnough([$reloaded->motionX, $reloaded->motionY, $reloaded->motionZ], [0.3, -0.1, 0.2])
				and (int) $reloaded->namedtag["Age"] === 450
				and $reloaded->getPotionId() === 0
				and $reloaded->getArrowItem()->getId() === Item::ARROW;
			return [$ok, $ok ? "arrow position/motion/age/potion survive NBT and factory reload" : "reloaded arrow fields mismatch"];
		}finally{
			if(!$reloaded->closed){
				$reloaded->close();
			}
		}
	}

	private static function testEntityXpOrbNbtRoundtrip(string $dir) : array{
		$path = self::preparePath($dir . "entity-xp/");
		list($provider, $level, $server) = self::createFixture($path, "entity-xp", McRegion::class);
		$chunk = $provider->getEmptyChunk(0, 0);
		$nbt = self::entityNbt("XPOrb", 7.5, 68.0, 9.5, [
			new LongTag("Experience", 17)
		]);
		$entity = Entity::createEntity("XPOrb", $chunk, $nbt);
		if(!($entity instanceof XPOrb)){
			return [false, "Entity::createEntity(\"XPOrb\") did not return an xp orb"];
		}
		try{
			$initial = $entity->getExperience() === 17;
			$entity->x = 8.75;
			$entity->y = 69.5;
			$entity->z = 10.25;
			$entity->saveNBT();
			$writer = new NBT(NBT::BIG_ENDIAN);
			$writer->setData($entity->namedtag);
			$raw = $writer->write();
			$reader = new NBT(NBT::BIG_ENDIAN);
			$reader->read($raw);
			$tag = $reader->getData();
			$savedOk = $tag instanceof CompoundTag
				and isset($tag->id) and $tag->id->getValue() === "XPOrb"
				and self::closeEnough(self::tagValues($tag->Pos), [8.75, 69.5, 10.25])
				and isset($tag->Experience) and (int) $tag->Experience->getValue() === 17;
			if(!$initial or !$savedOk){
				return [false, "initial=" . (int) $initial . " saved=" . (int) $savedOk];
			}
		}finally{
			if(!$entity->closed){
				$entity->close();
			}
		}

		list($provider2, $level2, $server2) = self::createFixture(self::preparePath($dir . "entity-xp-reload/"), "entity-xp-reload", McRegion::class);
		$chunk2 = $provider2->getEmptyChunk(0, 0);
		$reloaded = Entity::createEntity("XPOrb", $chunk2, $tag);
		if(!($reloaded instanceof XPOrb)){
			return [false, "reloaded XPOrb factory failed"];
		}
		try{
			$ok = !$reloaded->closed
				and $reloaded->getExperience() === 17
				and abs($reloaded->getX() - 8.75) < 0.000001
				and abs($reloaded->getY() - 69.5) < 0.000001
				and abs($reloaded->getZ() - 10.25) < 0.000001;
			return [$ok, $ok ? "xp orb value/position survive NBT and factory reload" : "reloaded xp orb fields mismatch"];
		}finally{
			if(!$reloaded->closed){
				$reloaded->close();
			}
		}
	}

	private static function testEntityFallingSandFields(string $dir) : array{
		$path = self::preparePath($dir . "entity-sand/");
		list($provider, $level, $server) = self::createFixture($path, "entity-sand", McRegion::class);
		$chunk = $provider->getEmptyChunk(0, 0);
		$nbt = self::entityNbt("FallingSand", 5.5, 70.0, 6.5, [
			new IntTag("TileID", Block::SAND),
			new ByteTag("Data", 2)
		]);
		$entity = Entity::createEntity("FallingSand", $chunk, $nbt);
		if(!($entity instanceof FallingSand)){
			return [false, "Entity::createEntity(\"FallingSand\") did not return falling sand"];
		}
		try{
			$entity->saveNBT();
			$ok = !$entity->closed
				and $entity->getBlock() === Block::SAND
				and $entity->getDamage() === 2
				and isset($entity->namedtag->TileID) and $entity->namedtag->TileID instanceof IntTag
				and isset($entity->namedtag->Data) and $entity->namedtag->Data instanceof ByteTag
				and (int) $entity->namedtag["TileID"] === Block::SAND
				and (int) $entity->namedtag["Data"] === 2;
			return [$ok, $ok ? "falling sand block id/damage load and saveNBT tags" : "falling sand fields mismatch"];
		}finally{
			if(!$entity->closed){
				$entity->close();
			}
		}
	}

	private static function tileFixture(string $dir, string $label, string $providerClass, bool $reload) : array{
		$path = self::preparePath($dir . $label . "/");
		list($provider, $level, $server) = self::createFixture($path, $label, $providerClass);
		if(!$reload){
			$chunk = $provider->getEmptyChunk(0, 0);
			$chunk->setBlock(2, 64, 3, Block::CHEST, 2);
			$chunk->setBlock(4, 64, 3, Block::FURNACE, 3);
			$chunk->setBlock(6, 64, 3, Block::SIGN_POST, 4);
			$chunk->setBlock(8, 64, 3, Block::FLOWER_POT_BLOCK, 1);
			$chunk->setGenerated(true);
			$chunk->setPopulated(true);
			$chunk->setLightPopulated(true);

			$chest = Tile::createTile(Tile::CHEST, $chunk, self::tileNbt(Tile::CHEST, 2, 64, 3));
			if(!($chest instanceof Chest)){
				throw new \RuntimeException("could not create chest tile");
			}
			$chest->setName("Loot Chest");
			$chest->getInventory()->setItem(0, self::stackWithTag());
			$chest->getInventory()->setItem(10, Item::get(Item::DIAMOND, 0, 7));

			$furnace = Tile::createTile(Tile::FURNACE, $chunk, self::tileNbt(Tile::FURNACE, 4, 64, 3, [
				new ShortTag("BurnTime", 80),
				new ShortTag("CookTime", 10),
				new ShortTag("MaxTime", 80)
			]));
			if(!($furnace instanceof Furnace)){
				throw new \RuntimeException("could not create furnace tile");
			}
			$furnace->getInventory()->setSmelting(Item::get(Item::IRON_ORE, 0, 2));
			$furnace->getInventory()->setFuel(Item::get(Item::COAL, 0, 3));

			$sign = Tile::createTile(Tile::SIGN, $chunk, self::tileNbt(Tile::SIGN, 6, 64, 3));
			if(!($sign instanceof Sign)){
				throw new \RuntimeException("could not create sign tile");
			}
			$sign->setText("First line", "第二行", "Third", "Fourth");

			$pot = Tile::createTile(Tile::FLOWER_POT, $chunk, self::tileNbt(Tile::FLOWER_POT, 8, 64, 3, [
				new ShortTag("item", 0),
				new IntTag("mData", 0)
			]));
			if(!($pot instanceof FlowerPot)){
				throw new \RuntimeException("could not create flower pot tile");
			}
			$pot->setFlowerPotData(Item::RED_FLOWER, 3);

			$loaderClass = self::loaderClass($providerClass);
			$loader = new $loaderClass($provider, 0, 0);
			try{
				$loader->writeChunk($chunk);
			}finally{
				foreach($chunk->getTiles() as $tile){
					$tile->close();
				}
				$loader->close();
			}
			return [true, "saved"];
		}

		$loaderClass = self::loaderClass($providerClass);
		$reader = new $loaderClass($provider, 0, 0);
		$loaded = null;
		try{
			$loaded = $reader->readChunk(0, 0);
			if(!($loaded instanceof FullChunk)){
				return [false, "tile chunk missing after region reopen"];
			}
			$loaded->initChunk();
			$failures = [];
			if($loaded->getX() !== 0 or $loaded->getZ() !== 0){
				$failures[] = "chunk coords";
			}
			if(!$loaded->isGenerated() or !$loaded->isPopulated() or !$loaded->isLightPopulated()){
				$failures[] = "chunk flags";
			}
			$blocks = [
				[2, 3, Block::CHEST, 2],
				[4, 3, Block::FURNACE, 3],
				[6, 3, Block::SIGN_POST, 4],
				[8, 3, Block::FLOWER_POT_BLOCK, 1]
			];
			foreach($blocks as $block){
				if($loaded->getBlockId($block[0], 64, $block[1]) !== $block[2]
					or $loaded->getBlockData($block[0], 64, $block[1]) !== $block[3]
				){
					$failures[] = "block " . $block[0] . ",64," . $block[1];
				}
			}
			$chest2 = $loaded->getTile(2, 64, 3);
			if(!($chest2 instanceof Chest)
				or $chest2->getX() !== 2 or $chest2->getY() !== 64 or $chest2->getZ() !== 3
				or $chest2->getName() !== "Loot Chest"
			){
				$failures[] = "chest tile identity";
			}else{
				$stack = $chest2->getInventory()->getItem(0);
				$tags = $stack->getNamedTag();
				if($stack->getId() !== Item::DYE or $stack->getDamage() !== 4 or $stack->getCount() !== 9
					or $stack->getCustomName() !== "Lucky Dye"
					or !($tags instanceof CompoundTag)
					or !isset($tags->Origin) or $tags->Origin->getValue() !== "Zenith"
					or !isset($tags->Weight) or (int) $tags->Weight->getValue() !== 7
				){
					$failures[] = "chest item 0";
				}
				$diamond = $chest2->getInventory()->getItem(10);
				if($diamond->getId() !== Item::DIAMOND or $diamond->getCount() !== 7){
					$failures[] = "chest item 10";
				}
			}
			$furnace2 = $loaded->getTile(4, 64, 3);
			if(!($furnace2 instanceof Furnace)
				or (int) $furnace2->namedtag["BurnTime"] !== 80
				or (int) $furnace2->namedtag["CookTime"] !== 10
				or (int) $furnace2->namedtag["MaxTime"] !== 80
				or $furnace2->getInventory()->getSmelting()->getId() !== Item::IRON_ORE
				or $furnace2->getInventory()->getSmelting()->getCount() !== 2
				or $furnace2->getInventory()->getFuel()->getId() !== Item::COAL
				or $furnace2->getInventory()->getFuel()->getCount() !== 3
			){
				$failures[] = "furnace tile/items/progress";
			}
			$sign2 = $loaded->getTile(6, 64, 3);
			if(!($sign2 instanceof Sign)
				or $sign2->getText() !== ["First line", "第二行", "Third", "Fourth"]
			){
				$failures[] = "sign text";
			}
			$pot2 = $loaded->getTile(8, 64, 3);
			if(!($pot2 instanceof FlowerPot)
				or $pot2->getFlowerPotItem() !== Item::RED_FLOWER
				or $pot2->getFlowerPotData() !== 3
			){
				$failures[] = "flower pot";
			}
			if($loaded->getTile(1, 64, 1) !== null){
				$failures[] = "phantom tile";
			}
			if(count($failures) > 0){
				return [false, implode(", ", array_slice($failures, 0, 4))];
			}
			return [true, "chest/furnace/sign/flower pot survive region round-trip with blocks and items"];
		}finally{
			if($loaded instanceof FullChunk){
				foreach($loaded->getTiles() as $tile){
					$tile->close();
				}
				foreach($loaded->getEntities() as $entity){
					if(!$entity->closed){
						$entity->close();
					}
				}
			}
			$reader->close();
		}
	}

	private static function testTileEntitiesAnvil(string $dir) : array{
		$write = self::tileFixture($dir, "tiles-anvil", Anvil::class, false);
		if(!$write[0]){
			return $write;
		}
		return self::tileFixture($dir, "tiles-anvil", Anvil::class, true);
	}

	private static function testTileEntitiesMcr(string $dir) : array{
		$write = self::tileFixture($dir, "tiles-mcr", McRegion::class, false);
		if(!$write[0]){
			return $write;
		}
		return self::tileFixture($dir, "tiles-mcr", McRegion::class, true);
	}

	private static function entityChunkCase(string $dir, string $label, string $providerClass) : array{
		$path = self::preparePath($dir . $label . "/");
		list($provider, $level, $server) = self::createFixture($path, $label, $providerClass);
		$chunk = $provider->getEmptyChunk(0, 0);
		$arrow = Entity::createEntity("Arrow", $chunk, self::entityNbt("Arrow", 3.5, 65.0, 3.5, [
			new ShortTag("Age", 91),
			new ShortTag("Potion", 0)
		]));
		$orb = Entity::createEntity("XPOrb", $chunk, self::entityNbt("XPOrb", 6.5, 66.0, 6.5, [
			new LongTag("Experience", 12)
		]));
		$tnt = Entity::createEntity("PrimedTNT", $chunk, self::entityNbt("PrimedTNT", 9.5, 67.0, 9.5, [
			new ByteTag("Fuse", 45)
		]));
		if(!($arrow instanceof Arrow) or !($orb instanceof XPOrb) or !($tnt instanceof PrimedTNT)){
			return [false, "entity factories failed for chunk fixture"];
		}
		$arrow->x = 3.75;
		$arrow->setMotion(new Vector3(0.05, 0.1, -0.15));
		$orb->x = 6.25;
		$loaderClass = self::loaderClass($providerClass);
		$loader = new $loaderClass($provider, 0, 0);
		try{
			$loader->writeChunk($chunk);
		}finally{
			$loader->close();
		}
		foreach([$arrow, $orb, $tnt] as $entity){
			if(!$entity->closed){
				$entity->close();
			}
		}

		list($provider2, $level2, $server2) = self::createFixture($path, $label . "-reload", $providerClass);
		$reader = new $loaderClass($provider2, 0, 0);
		$loaded = null;
		try{
			$loaded = $reader->readChunk(0, 0);
			if(!($loaded instanceof FullChunk)){
				return [false, "entity chunk missing after reopen"];
			}
			$loaded->initChunk();
			$entities = $loaded->getEntities();
			if(count($entities) !== 3){
				return [false, "expected 3 entities after reload, got " . count($entities)];
			}
			$foundArrow = null;
			$foundOrb = null;
			$foundTnt = null;
			foreach($entities as $entity){
				if($entity instanceof Arrow){
					$foundArrow = $entity;
				}elseif($entity instanceof XPOrb){
					$foundOrb = $entity;
				}elseif($entity instanceof PrimedTNT){
					$foundTnt = $entity;
				}
			}
			$ok = $foundArrow !== null and $foundOrb !== null and $foundTnt !== null
				and abs($foundArrow->getX() - 3.75) < 0.000001
				and abs($foundArrow->motionZ - (-0.15)) < 0.000001
				and (int) $foundArrow->namedtag["Age"] === 91
				and $foundArrow->getPotionId() === 0
				and abs($foundOrb->getX() - 6.25) < 0.000001
				and $foundOrb->getExperience() === 12
				and abs($foundTnt->getX() - 9.5) < 0.000001
				and (int) $foundTnt->namedtag["Fuse"] === 45;
			return [$ok, $ok ? "arrow/xp orb/primed tnt survive chunk save/reload" : "reloaded chunk entity fields mismatch"];
		}finally{
			if($loaded instanceof FullChunk){
				foreach($loaded->getEntities() as $entity){
					if(!$entity->closed){
						$entity->close();
					}
				}
			}
			$reader->close();
		}
	}

	private static function testEntityChunkRoundtripAnvil(string $dir) : array{
		return self::entityChunkCase($dir, "entity-chunk-anvil", Anvil::class);
	}

	private static function testEntityChunkRoundtripMcr(string $dir) : array{
		return self::entityChunkCase($dir, "entity-chunk-mcr", McRegion::class);
	}

	private static function droppedItemChunkCase(string $dir, string $label, string $providerClass) : array{
		$path = self::preparePath($dir . $label . "/");
		list($provider, $level, $server) = self::createFixture($path, $label, $providerClass);
		$chunk = $provider->getEmptyChunk(0, 0);
		if(!($chunk instanceof FullChunk)){
			return [false, "could not create empty chunk for dropped item fixture"];
		}
		self::set($level, "chunks", [Level::chunkHash(0, 0) => $chunk]);
		$stack = self::stackWithTag();
		$loaderClass = self::loaderClass($providerClass);
		try{
			$level->dropItem(new Vector3(5.5, 65.0, 5.5), $stack, new Vector3(-0.2, 0.1, 0.3), 12);
			$created = $chunk->getEntities();
			if(count($created) !== 1){
				return [false, "production Level::dropItem created " . count($created) . " entities"];
			}
			$entity = reset($created);
			if(!($entity instanceof DroppedItem)){
				return [false, "production Level::dropItem did not create a dropped item entity"];
			}
			$entity->x = 12.5;
			$entity->y = 66.25;
			$entity->z = 4.75;
			$entity->setMotion(new Vector3(-0.2, 0.1, 0.3));
			$entity->setRotation(90.0, 15.0);
			$entity->setHealth(3);
			self::set($entity, "age", 42, Entity::class);
			$entity->setPickupDelay(4);
			$entity->setOwner("owner");
			$entity->setThrower("thrower");
			$entity->setNameTag("Dropped Stack");
			$entity->setNameTagVisible(true);

			$entity->saveNBT();
			$savedItemTag = isset($entity->namedtag->Item) ? $entity->namedtag->Item : null;
			$savedOk = $savedItemTag instanceof CompoundTag
				and $savedItemTag->getName() === "Item"
				and isset($savedItemTag->id) and $savedItemTag->id instanceof ShortTag and (int) $savedItemTag->id->getValue() === Item::DYE
				and isset($savedItemTag->Count) and $savedItemTag->Count instanceof ByteTag and (int) $savedItemTag->Count->getValue() === 9
				and isset($savedItemTag->Damage) and $savedItemTag->Damage instanceof ShortTag and (int) $savedItemTag->Damage->getValue() === 4
				and isset($savedItemTag->tag) and $savedItemTag->tag instanceof CompoundTag and $savedItemTag->tag->getName() === "tag"
				and isset($savedItemTag->tag->Origin) and $savedItemTag->tag->Origin instanceof StringTag
					and $savedItemTag->tag->Origin->getValue() === "Zenith"
				and isset($savedItemTag->tag->Weight) and $savedItemTag->tag->Weight instanceof IntTag
					and (int) $savedItemTag->tag->Weight->getValue() === 7;
			if(!$savedOk){
				return [false, "production Item::saveNBT did not write a named Item compound with stack fields"];
			}

			$loader = new $loaderClass($provider, 0, 0);
			try{
				$loader->writeChunk($chunk);
			}finally{
				$loader->close();
			}
		}finally{
			foreach($chunk->getEntities() as $createdEntity){
				if(!$createdEntity->closed){
					$createdEntity->close();
				}
			}
		}

		list($provider2, $level2, $server2) = self::createFixture($path, $label . "-reload", $providerClass);
		$reader = new $loaderClass($provider2, 0, 0);
		$loaded = null;
		try{
			$loaded = $reader->readChunk(0, 0);
			if(!($loaded instanceof FullChunk)){
				return [false, "dropped item chunk missing after region reopen"];
			}
			$loaded->initChunk();
			$list = $loaded->getEntities();
			if(count($list) !== 1){
				return [false, "expected 1 dropped item entity after region reload, got " . count($list)];
			}
			$entity = reset($list);
			$stack = $entity instanceof DroppedItem ? $entity->getItem() : null;
			$tags = $stack instanceof Item ? $stack->getNamedTag() : null;
			$reloadedItemTag = ($entity instanceof DroppedItem and isset($entity->namedtag->Item)) ? $entity->namedtag->Item : null;
			$ok = $entity instanceof DroppedItem
				and !$entity->closed
				and abs($entity->getX() - 12.5) < 0.000001
				and abs($entity->getY() - 66.25) < 0.000001
				and abs($entity->getZ() - 4.75) < 0.000001
				and self::closeEnough([$entity->motionX, $entity->motionY, $entity->motionZ], [-0.2, 0.1, 0.3])
				and abs($entity->getYaw() - 90.0) < 0.01
				and abs($entity->getPitch() - 15.0) < 0.01
				and $entity->getHealth() === 3
				and isset($entity->namedtag->Age) and $entity->namedtag->Age instanceof ShortTag and (int) $entity->namedtag["Age"] === 42
				and $entity->getPickupDelay() === 4
				and $entity->getOwner() === "owner"
				and $entity->getThrower() === "thrower"
				and $entity->getNameTag() === "Dropped Stack"
				and $entity->isNameTagVisible() === true
				and $reloadedItemTag instanceof CompoundTag and $reloadedItemTag->getName() === "Item"
				and $stack instanceof Item
				and $stack->getId() === Item::DYE
				and $stack->getDamage() === 4
				and $stack->getCount() === 9
				and $stack->getCustomName() === "Lucky Dye"
				and $tags instanceof CompoundTag
				and isset($tags->Origin) and $tags->Origin->getValue() === "Zenith"
				and isset($tags->Weight) and (int) $tags->Weight->getValue() === 7;
			return [$ok, $ok ? "production dropped item saveNBT, chunk Entities NBT and region reopen preserve position/motion/rotation/health/age/pickup/owner/thrower/name and item stack/custom NBT" : "dropped item reloaded fields mismatch"];
		}finally{
			if($loaded instanceof FullChunk){
				foreach($loaded->getEntities() as $entity){
					if(!$entity->closed){
						$entity->close();
					}
				}
			}
			$reader->close();
		}
	}

	private static function testDroppedItemChunkLoad(string $dir) : array{
		$anvil = self::droppedItemChunkCase($dir, "dropped-load-anvil", Anvil::class);
		if(!$anvil[0]){
			return [false, "anvil: " . $anvil[1]];
		}
		$mcr = self::droppedItemChunkCase($dir, "dropped-load-mcr", McRegion::class);
		if(!$mcr[0]){
			return [false, "mcr: " . $mcr[1]];
		}
		return [true, "both formats round-trip production dropped item saveNBT through chunk Entities NBT and region reopen"];
	}

	private static function playerNbt(int $health, int $gamemode, array $pos, bool $withSecondSlot = false) : CompoundTag{
		$inventory = new ListTag("Inventory", []);
		$inventory->setTagType(NBT::TAG_Compound);
		$inventory[0] = NBT::putItemHelper(self::stackWithTag(), 0);
		if($withSecondSlot){
			$inventory[1] = NBT::putItemHelper(Item::get(Item::DIAMOND, 0, 7), 1);
		}
		return new CompoundTag("", [
			new StringTag("NameTag", "Alice"),
			new StringTag("Level", "world"),
			new ListTag("Pos", [
				new DoubleTag("", $pos[0]),
				new DoubleTag("", $pos[1]),
				new DoubleTag("", $pos[2])
			]),
			new ListTag("Motion", [
				new DoubleTag("", 0.1),
				new DoubleTag("", -0.2),
				new DoubleTag("", 0.3)
			]),
			new ListTag("Rotation", [
				new FloatTag("", 45.0),
				new FloatTag("", 10.0)
			]),
			$inventory,
			new ShortTag("Health", $health),
			new ShortTag("Hunger", 19),
			new IntTag("playerGameType", $gamemode),
			new ByteTag("OnGround", 1),
			new IntTag("XpLevel", 9),
			new LongTag("Experience", 1234),
			new StringTag("SpawnLevel", "world"),
			new IntTag("SpawnX", 32),
			new IntTag("SpawnY", 64),
			new IntTag("SpawnZ", -16),
			new CompoundTag("CustomData", [
				new IntTag("Deaths", 3),
				new StringTag("Title", "Keeper")
			])
		]);
	}

	private static function createPlayerServer(string $dataPath, FunctionalEntityPersistenceLogger $logger) : Server{
		$server = (new ReflectionClass(Server::class))->newInstanceWithoutConstructor();
		self::set($server, "logger", $logger);
		self::set($server, "autoloader", new BaseClassLoader());
		self::set($server, "dataPath", rtrim($dataPath, "/\\") . "/");
		return $server;
	}

	private static function validatePlayerData(CompoundTag $data, int $health, int $gamemode, array $pos, bool $withSecondSlot) : array{
		$failures = [];
		if(isset($data->Pos) and $data->Pos instanceof ListTag and $data->Pos->getTagType() === NBT::TAG_Double){
			if(!self::closeEnough(self::tagValues($data->Pos), $pos)){
				$failures[] = "Pos values";
			}
		}else{
			$failures[] = "Pos type";
		}
		if(!isset($data->Inventory) or !($data->Inventory instanceof ListTag) or $data->Inventory->getTagType() !== NBT::TAG_Compound){
			$failures[] = "Inventory list";
		}else{
			$expectedCount = $withSecondSlot ? 2 : 1;
			if($data->Inventory->getCount() !== $expectedCount){
				$failures[] = "Inventory count";
			}else{
				$first = NBT::getItemHelper($data->Inventory[0]);
				$firstTags = $first->getNamedTag();
				if($first->getId() !== Item::DYE or $first->getDamage() !== 4 or $first->getCount() !== 9
					or $first->getCustomName() !== "Lucky Dye"
					or !($firstTags instanceof CompoundTag)
					or !isset($firstTags->Origin) or $firstTags->Origin->getValue() !== "Zenith"
				){
					$failures[] = "Inventory item 0";
				}
				if($withSecondSlot){
					$second = NBT::getItemHelper($data->Inventory[1]);
					if($second->getId() !== Item::DIAMOND or $second->getCount() !== 7){
						$failures[] = "Inventory item 1";
					}
				}
			}
		}
		if(!isset($data->Health) or !($data->Health instanceof ShortTag) or (int) $data->Health->getValue() !== $health){
			$failures[] = "Health";
		}
		if(!isset($data->playerGameType) or !($data->playerGameType instanceof IntTag) or (int) $data->playerGameType->getValue() !== $gamemode){
			$failures[] = "playerGameType";
		}
		if(!isset($data->Level) or $data->Level->getValue() !== "world"
			or !isset($data->SpawnLevel) or $data->SpawnLevel->getValue() !== "world"
			or !isset($data->SpawnX) or (int) $data->SpawnX->getValue() !== 32
			or !isset($data->SpawnY) or (int) $data->SpawnY->getValue() !== 64
			or !isset($data->SpawnZ) or (int) $data->SpawnZ->getValue() !== -16
			or !isset($data->Experience) or !($data->Experience instanceof LongTag) or (int) $data->Experience->getValue() !== 1234
		){
			$failures[] = "world/spawn/experience";
		}
		if(!isset($data->CustomData) or !($data->CustomData instanceof CompoundTag)
			or !isset($data->CustomData->Deaths) or (int) $data->CustomData->Deaths->getValue() !== 3
			or !isset($data->CustomData->Title) or $data->CustomData->Title->getValue() !== "Keeper"
		){
			$failures[] = "custom data";
		}
		return $failures;
	}

	private static function testPlayerDataSaveReloadLoop(string $dir) : array{
		$dataPath = $dir . "player-data/";
		mkdir($dataPath . "players", 0777, true);
		$logger = new FunctionalEntityPersistenceLogger();
		$server = self::createPlayerServer($dataPath, $logger);
		$nbt = self::playerNbt(17, 2, [12.5, 70.25, -3.75]);
		if(!$server->saveOfflinePlayerData("Alice", $nbt)){
			return [false, "saveOfflinePlayerData returned false: " . implode(" | ", $logger->messages)];
		}
		$file = $dataPath . "players/alice.dat";
		if(!is_file($file) or filesize($file) === 0){
			return [false, "normalized player dat file was not written"];
		}
		$reader = new NBT(NBT::BIG_ENDIAN);
		$reader->readCompressedFile($file, NBT::MAX_PLAYER_NBT_BYTES);
		$root = $reader->getData();
		if(!($root instanceof CompoundTag)){
			return [false, "player dat root is not a compound tag"];
		}
		$loaded = $server->getOfflinePlayerData("ALICE");
		$failures = self::validatePlayerData($loaded, 17, 2, [12.5, 70.25, -3.75], false);
		if($loaded["NameTag"] !== "Alice"){
			$failures[] = "NameTag";
		}
		if(count($failures) > 0){
			return [false, implode(", ", $failures)];
		}
		return [true, "gzip NBT file and getOfflinePlayerData round-trip position/inventory/health/gamemode/spawn/custom data"];
	}

	private static function testPlayerDataOverwrite(string $dir) : array{
		$dataPath = $dir . "player-data-overwrite/";
		mkdir($dataPath . "players", 0777, true);
		$logger = new FunctionalEntityPersistenceLogger();
		$server = self::createPlayerServer($dataPath, $logger);
		if(!$server->saveOfflinePlayerData("Alice", self::playerNbt(17, 2, [12.5, 70.25, -3.75], false))){
			return [false, "first save failed"];
		}
		$updated = self::playerNbt(13, 0, [100.5, 72.75, 64.25], true);
		if(!$server->saveOfflinePlayerData("alice", $updated)){
			return [false, "second save failed"];
		}
		$freshLogger = new FunctionalEntityPersistenceLogger();
		$freshServer = self::createPlayerServer($dataPath, $freshLogger);
		$loaded = $freshServer->getOfflinePlayerData("ALICE");
		$failures = self::validatePlayerData($loaded, 13, 0, [100.5, 72.75, 64.25], true);
		if($loaded["NameTag"] !== "Alice"){
			$failures[] = "NameTag";
		}
		if(count($failures) > 0){
			return [false, implode(", ", $failures)];
		}
		return [true, "second save overwrites same normalized player file and fresh Server instance reads updated data"];
	}

	private static function testPlayerDataInvalidName(string $dir) : array{
		$dataPath = $dir . "player-data-invalid/";
		mkdir($dataPath . "players", 0777, true);
		$logger = new FunctionalEntityPersistenceLogger();
		$server = self::createPlayerServer($dataPath, $logger);
		$saved = $server->saveOfflinePlayerData("../escape", new CompoundTag("", [new IntTag("Counter", 1)]));
		$escaped = $dataPath . "escape.dat";
		$logged = false;
		foreach($logger->messages as $message){
			if(strpos($message, "拒绝非法玩家名保存") !== false){
				$logged = true;
			}
		}
		$ok = $saved === false and !file_exists($escaped) and $logged;
		return [$ok, $ok ? "path-like player name rejected and no file written outside players/" : "invalid name result=" . var_export($saved, true) . " file=" . (int) file_exists($escaped) . " logged=" . (int) $logged];
	}

	private static function boundaryChunkCase(string $dir, string $label, string $providerClass) : array{
		$path = self::preparePath($dir . $label . "/");
		list($provider, $level, $server) = self::createFixture($path, $label, $providerClass);
		$coords = [[0, 0], [1, 0], [0, 1]];
		$points = [[0, 0], [15, 0], [0, 15], [15, 15]];
		$yValues = [0, 64, 127];
		$chunks = [];
		$chunkMap = [];
		foreach($coords as $coord){
			$chunk = $provider->getEmptyChunk($coord[0], $coord[1]);
			$key = $coord[0] . ":" . $coord[1];
			$chunks[$key] = $chunk;
			$chunkMap[Level::chunkHash($coord[0], $coord[1])] = $chunk;
		}
		self::set($level, "chunks", $chunkMap);

		$expectedBlocks = [];
		$expectedBiomes = [];
		$expectedHeights = [];
		foreach($coords as $c => $coord){
			$key = $coord[0] . ":" . $coord[1];
			$chunk = $chunks[$key];
			foreach($points as $p => $point){
				list($lx, $lz) = $point;
				$ax = ($coord[0] << 4) + $lx;
				$az = ($coord[1] << 4) + $lz;
				$biome = (($c * 53 + $p * 17) % 240) + 1;
				$r = (10 + $c * 50 + $p * 7) % 256;
				$g = (20 + $c * 30 + $p * 11) % 256;
				$b = (30 + $c * 70 + $p * 13) % 256;
				$height = 10 + $c * 20 + $p * 15;
				$chunk->setBiomeColor($lx, $lz, $r, $g, $b);
				$level->setBiomeId($ax, $az, $biome);
				$level->setHeightMap($ax, $az, $height);
				$expectedBiomes[$key][$p] = [
					"x" => $lx,
					"z" => $lz,
					"biome" => $biome,
					"r" => $r,
					"g" => $g,
					"b" => $b
				];
				$expectedHeights[$key][$p] = ["x" => $lx, "z" => $lz, "height" => $height];
				foreach($yValues as $k => $y){
					$id = 1 + (($c * 6 + $p * 3 + $k) % 200);
					$meta = ($c * 5 + $p * 2 + $k) % 16;
					$sky = 15 - (($c * 3 + $p + $k) % 16);
					$light = ($c * 4 + $p * 3 + $k + 1) % 16;
					$level->setBlockIdAt($ax, $y, $az, $id);
					$level->setBlockDataAt($ax, $y, $az, $meta);
					$level->setBlockSkyLightAt($ax, $y, $az, $sky);
					$level->setBlockLightAt($ax, $y, $az, $light);
					$expectedBlocks[$key][$p][$k] = [
						"x" => $lx,
						"z" => $lz,
						"y" => $y,
						"id" => $id,
						"meta" => $meta,
						"sky" => $sky,
						"light" => $light
					];
				}
			}
			$chunk->setGenerated(true);
			$chunk->setPopulated(true);
			$chunk->setLightPopulated(true);
		}

		$chunk00 = $chunks["0:0"];
		$chunk10 = $chunks["1:0"];
		$chunk01 = $chunks["0:1"];

		$chunk00->setBlock(4, 64, 4, Block::FLOWER_POT_BLOCK, 1);
		$pot = Tile::createTile(Tile::FLOWER_POT, $chunk00, self::tileNbt(Tile::FLOWER_POT, 4, 64, 4, [
			new ShortTag("item", 0),
			new IntTag("mData", 0)
		]));
		if(!($pot instanceof FlowerPot)){
			return [false, "boundary chunk (0,0) tile creation failed"];
		}
		$pot->setFlowerPotData(Item::RED_FLOWER, 2);
		$orb0 = Entity::createEntity("XPOrb", $chunk00, self::entityNbt("XPOrb", 5.5, 66.0, 5.5, [
			new LongTag("Experience", 9)
		]));
		if(!($orb0 instanceof XPOrb)){
			return [false, "boundary chunk (0,0) entity creation failed"];
		}

		$chunk10->setBlock(4, 64, 4, Block::CHEST, 2);
		$chest = Tile::createTile(Tile::CHEST, $chunk10, self::tileNbt(Tile::CHEST, 20, 64, 4));
		if(!($chest instanceof Chest)){
			return [false, "boundary chunk (1,0) tile creation failed"];
		}
		$chest->getInventory()->setItem(0, Item::get(Item::DIAMOND, 0, 4));
		$arrow = Entity::createEntity("Arrow", $chunk10, self::entityNbt("Arrow", 17.5, 66.0, 6.5, [
			new ShortTag("Age", 55),
			new ShortTag("Potion", 0)
		]));
		if(!($arrow instanceof Arrow)){
			return [false, "boundary chunk (1,0) entity creation failed"];
		}

		$chunk01->setBlock(4, 64, 4, Block::SIGN_POST, 0);
		$sign = Tile::createTile(Tile::SIGN, $chunk01, self::tileNbt(Tile::SIGN, 4, 64, 20));
		if(!($sign instanceof Sign)){
			return [false, "boundary chunk (0,1) tile creation failed"];
		}
		$sign->setText("Boundary", "Sign", "Across", "Chunks");
		$orb1 = Entity::createEntity("XPOrb", $chunk01, self::entityNbt("XPOrb", 6.5, 67.0, 22.5, [
			new LongTag("Experience", 13)
		]));
		if(!($orb1 instanceof XPOrb)){
			return [false, "boundary chunk (0,1) entity creation failed"];
		}

		$loaderClass = self::loaderClass($providerClass);
		$loader = new $loaderClass($provider, 0, 0);
		try{
			foreach($chunks as $chunk){
				$loader->writeChunk($chunk);
			}
		}finally{
			$loader->close();
		}
		foreach($chunks as $chunk){
			foreach($chunk->getTiles() as $tile){
				$tile->close();
			}
			foreach($chunk->getEntities() as $entity){
				if(!$entity->closed){
					$entity->close();
				}
			}
		}

		list($provider2, $level2, $server2) = self::createFixture($path, $label . "-reload", $providerClass);
		$reader = new $loaderClass($provider2, 0, 0);
		$loaded = [];
		try{
			foreach($coords as $coord){
				$key = $coord[0] . ":" . $coord[1];
				$chunk = $reader->readChunk($coord[0], $coord[1]);
				if(!($chunk instanceof FullChunk)){
					return [false, "missing chunk " . $key . " after reopen"];
				}
				$loaded[$key] = $chunk;
			}
			foreach($loaded as $chunk){
				$chunk->initChunk();
			}
			$failures = [];
			foreach($coords as $coord){
				$key = $coord[0] . ":" . $coord[1];
				$chunk = $loaded[$key];
				if($chunk->getX() !== $coord[0] or $chunk->getZ() !== $coord[1]){
					$failures[] = "coord " . $key;
				}
				if(!$chunk->isGenerated() or !$chunk->isPopulated() or !$chunk->isLightPopulated()){
					$failures[] = "flags " . $key;
				}
				foreach($expectedBlocks[$key] as $p => $yList){
					foreach($yList as $exp){
						$x = $exp["x"];
						$y = $exp["y"];
						$z = $exp["z"];
						if($chunk->getBlockId($x, $y, $z) !== $exp["id"]
							or $chunk->getBlockData($x, $y, $z) !== $exp["meta"]
							or $chunk->getBlockSkyLight($x, $y, $z) !== $exp["sky"]
							or $chunk->getBlockLight($x, $y, $z) !== $exp["light"]
						){
							$failures[] = "block " . $key . "@" . $x . "," . $y . "," . $z;
						}
					}
				}
				foreach($expectedBiomes[$key] as $exp){
					if($chunk->getBiomeId($exp["x"], $exp["z"]) !== $exp["biome"]
						or $chunk->getBiomeColor($exp["x"], $exp["z"]) !== [$exp["r"], $exp["g"], $exp["b"]]
					){
						$failures[] = "biome " . $key . "@" . $exp["x"] . "," . $exp["z"];
					}
				}
				foreach($expectedHeights[$key] as $exp){
					if($chunk->getHeightMap($exp["x"], $exp["z"]) !== $exp["height"]){
						$failures[] = "height " . $key . "@" . $exp["x"] . "," . $exp["z"];
					}
				}
				if($chunk->getBlockId(7, 64, 7) !== 0
					or $chunk->getBlockData(7, 64, 7) !== 0
					or $chunk->getBlockSkyLight(7, 64, 7) !== 15
					or $chunk->getBlockLight(7, 64, 7) !== 0
					or $chunk->getBiomeId(7, 7) !== 0
				){
					$failures[] = "untouched default " . $key;
				}
			}
			$c00 = $loaded["0:0"];
			$c10 = $loaded["1:0"];
			$c01 = $loaded["0:1"];
			$xNeighborDistinct = $c00->getBlockId(15, 64, 15) !== $c10->getBlockId(0, 64, 15)
				and $c00->getBlockData(15, 64, 15) !== $c10->getBlockData(0, 64, 15)
				and $c00->getBlockSkyLight(15, 64, 15) !== $c10->getBlockSkyLight(0, 64, 15)
				and $c00->getBlockLight(15, 64, 15) !== $c10->getBlockLight(0, 64, 15)
				and $c00->getBiomeId(15, 15) !== $c10->getBiomeId(0, 15);
			$zNeighborDistinct = $c00->getBlockId(15, 64, 15) !== $c01->getBlockId(15, 64, 0)
				and $c00->getBlockData(15, 64, 15) !== $c01->getBlockData(15, 64, 0)
				and $c00->getBlockSkyLight(15, 64, 15) !== $c01->getBlockSkyLight(15, 64, 0)
				and $c00->getBlockLight(15, 64, 15) !== $c01->getBlockLight(15, 64, 0)
				and $c00->getBiomeId(15, 15) !== $c01->getBiomeId(15, 0);
			if(!$xNeighborDistinct){
				$failures[] = "x neighbor bleed";
			}
			if(!$zNeighborDistinct){
				$failures[] = "z neighbor bleed";
			}
			$chunk00Tile = $c00->getTile(4, 64, 4);
			$chunk10Tile = $c10->getTile(4, 64, 4);
			$chunk01Tile = $c01->getTile(4, 64, 4);
			if(!($chunk00Tile instanceof FlowerPot)
				or $chunk00Tile->getFlowerPotItem() !== Item::RED_FLOWER
				or $chunk00Tile->getFlowerPotData() !== 2
			){
				$failures[] = "chunk (0,0) tile";
			}
			if(!($chunk10Tile instanceof Chest)
				or $chunk10Tile->getInventory()->getItem(0)->getId() !== Item::DIAMOND
				or $chunk10Tile->getInventory()->getItem(0)->getCount() !== 4
			){
				$failures[] = "chunk (1,0) tile";
			}
			if(!($chunk01Tile instanceof Sign)
				or $chunk01Tile->getText() !== ["Boundary", "Sign", "Across", "Chunks"]
			){
				$failures[] = "chunk (0,1) tile";
			}
			$orbA = null;
			foreach($c00->getEntities() as $entity){
				if($entity instanceof XPOrb){
					$orbA = $entity;
				}
			}
			$arrowB = null;
			foreach($c10->getEntities() as $entity){
				if($entity instanceof Arrow){
					$arrowB = $entity;
				}
			}
			$orbC = null;
			foreach($c01->getEntities() as $entity){
				if($entity instanceof XPOrb){
					$orbC = $entity;
				}
			}
			if($orbA === null or $orbA->getExperience() !== 9){
				$failures[] = "chunk (0,0) entity";
			}
			if($arrowB === null or (int) $arrowB->namedtag["Age"] !== 55){
				$failures[] = "chunk (1,0) entity";
			}
			if($orbC === null or $orbC->getExperience() !== 13){
				$failures[] = "chunk (0,1) entity";
			}
			if(count($failures) > 0){
				return [false, implode(", ", array_slice($failures, 0, 5))];
			}
			return [true, "3 chunks around origin keep distinct boundary block/meta/light/biome alongside tiles and entities"];
		}finally{
			foreach($loaded as $chunk){
				foreach($chunk->getTiles() as $tile){
					$tile->close();
				}
				foreach($chunk->getEntities() as $entity){
					if(!$entity->closed){
						$entity->close();
					}
				}
			}
			$reader->close();
		}
	}

	private static function testMultiChunkBoundaryAnvil(string $dir) : array{
		return self::boundaryChunkCase($dir, "boundary-anvil", Anvil::class);
	}

	private static function testMultiChunkBoundaryMcr(string $dir) : array{
		return self::boundaryChunkCase($dir, "boundary-mcr", McRegion::class);
	}

	private static function malformedChunkCase(string $dir, string $label, string $providerClass) : array{
		$path = self::preparePath($dir . $label . "/");
		$validItem = self::entityNbt("Item", 5.5, 65.0, 5.5, [
			new ShortTag("Health", 5),
			new ShortTag("Age", 20),
			new ShortTag("PickupDelay", 4),
			self::itemTag(self::stackWithTag())
		]);
		$missingIdEntity = self::entityNbt(null, 2.5, 65.0, 2.5);
		$unknownEntity = self::entityNbt("FunctionalEntityPersistenceUnknownEntity", 3.5, 65.0, 3.5);
		$wrongChunkEntity = self::entityNbt("Item", 100.5, 65.0, 5.5, [
			new ShortTag("Health", 5),
			self::itemTag(Item::get(Item::STONE, 0, 1))
		]);
		$badItemEntity = self::entityNbt("Item", 4.5, 65.0, 4.5, [
			new ShortTag("Health", 5)
		]);
		$entities = new ListTag("Entities", [
			$validItem,
			$missingIdEntity,
			$unknownEntity,
			$wrongChunkEntity,
			$badItemEntity
		]);
		$entities->setTagType(NBT::TAG_Compound);

		$items = new ListTag("Items", []);
		$items->setTagType(NBT::TAG_Compound);
		$items[0] = NBT::putItemHelper(Item::get(Item::STONE, 0, 3), 0);
		$validChest = self::tileNbt(Tile::CHEST, 2, 64, 3, [$items]);
		$missingIdTile = new CompoundTag("", [
			new IntTag("x", 3),
			new IntTag("y", 64),
			new IntTag("z", 3)
		]);
		$unknownTile = self::tileNbt("FunctionalEntityPersistenceUnknownTile", 4, 64, 3);
		$wrongChunkTile = self::tileNbt(Tile::CHEST, 40, 64, 3);
		$recoveredChest = self::tileNbt(Tile::CHEST, 5, 64, 3, [
			new StringTag("Items", "not-a-list")
		]);
		$tiles = new ListTag("TileEntities", [
			$validChest,
			$missingIdTile,
			$unknownTile,
			$wrongChunkTile,
			$recoveredChest
		]);
		$tiles->setTagType(NBT::TAG_Compound);
		$levelNbt = new CompoundTag("Level", [
			new IntTag("xPos", 0),
			new IntTag("zPos", 0),
			$entities,
			$tiles
		]);
		list($chunk, $provider, $level, $server) = self::rawChunk($providerClass, $path, $label, $levelNbt);
		$chunk->initChunk();
		try{
			$failures = [];
			$entityList = $chunk->getEntities();
			if(count($entityList) !== 1){
				$failures[] = "entity count=" . count($entityList);
			}else{
				$entity = reset($entityList);
				if(!($entity instanceof DroppedItem)
					or $entity->getItem()->getId() !== Item::DYE
					or $entity->getItem()->getDamage() !== 4
					or $entity->getItem()->getCount() !== 9
					or $entity->getPickupDelay() !== 4
				){
					$failures[] = "valid sibling entity";
				}
			}
			$tileList = $chunk->getTiles();
			if(count($tileList) !== 2){
				$failures[] = "tile count=" . count($tileList);
			}
			$valid = $chunk->getTile(2, 64, 3);
			if(!($valid instanceof Chest) or $valid->getItem(0)->getId() !== Item::STONE or $valid->getItem(0)->getCount() !== 3){
				$failures[] = "valid sibling chest";
			}
			$recovered = $chunk->getTile(5, 64, 3);
			if(!($recovered instanceof Chest) or $recovered->getItem(0)->getId() !== Item::AIR){
				$failures[] = "recovered malformed chest";
			}
			if(!$chunk->hasChanged()){
				$failures[] = "skipped invalid entries did not mark chunk changed";
			}
			if(count($failures) > 0){
				return [false, implode(", ", $failures)];
			}
			return [true, "missing/unknown/wrong-chunk/broken entries skipped without blocking valid sibling entity and chest"];
		}finally{
			foreach($chunk->getTiles() as $tile){
				$tile->close();
			}
			foreach($chunk->getEntities() as $entity){
				if(!$entity->closed){
					$entity->close();
				}
			}
		}
	}

	private static function testMalformedChunkEntriesAnvil(string $dir) : array{
		return self::malformedChunkCase($dir, "malformed-anvil", Anvil::class);
	}

	private static function testMalformedChunkEntriesMcr(string $dir) : array{
		return self::malformedChunkCase($dir, "malformed-mcr", McRegion::class);
	}

	private static function removeDirectory(string $dir){
		if(!file_exists($dir)){
			return;
		}
		if(is_file($dir) or is_link($dir)){
			@unlink($dir);
			return;
		}
		foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry){
			if($entry->isDir() and !$entry->isLink()){
				@rmdir($entry->getPathname());
			}else{
				@unlink($entry->getPathname());
			}
		}
		@rmdir($dir);
	}
}
