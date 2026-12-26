<?php

namespace pocketmine\level\format\leveldb;

use pocketmine\level\format\FullChunk;
use pocketmine\level\format\generic\BaseLevelProvider;
use pocketmine\level\generator\Generator;
use pocketmine\level\Level;
use pocketmine\nbt\NBT;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\LongTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\network\protocol\FullChunkDataPacket;
use pocketmine\tile\Spawnable;
use pocketmine\utils\Binary;
use pocketmine\utils\BinaryStream;
use pocketmine\utils\ChunkException;
use pocketmine\utils\LevelException;
use pocketmine\utils\Utils;

class LevelDB extends BaseLevelProvider{

	const ENTRY_VERSION = "v";
	const NEW_VERSION = "\x2c"; //since 1.16.100? word","
	
	const ENTRY_FLAGS = "f";
	const ENTRY_EXTRA_DATA = "4";
	const ENTRY_TICKS = "3";
	const ENTRY_ENTITIES = "2";
	const ENTRY_TILES = "1";
	const ENTRY_TERRAIN = "0";

	/** @var Chunk[] */
	protected $chunks = [];

	/** @var \LevelDB */
	protected $db;

	public function __construct(Level $level, $path){
		self::requireBedrockLevelDB();
		$this->level = $level;
		$this->path = rtrim($path, "/\\") . DIRECTORY_SEPARATOR;
		$this->levelData = self::readLevelDataFile($this->path . "level.dat");

		if(!isset($this->levelData->generatorName)){
			$this->levelData->generatorName = new StringTag("generatorName", Generator::getGenerator("DEFAULT"));
		}

		if(!isset($this->levelData->generatorOptions)){
			$this->levelData->generatorOptions = new StringTag("generatorOptions", "");
		}

		$this->db = new \LevelDB($this->path . "db", [
			"compression" => LEVELDB_ZLIB_COMPRESSION,
			"create_if_missing" => false
		]);
		try{
			if($this->readVersion(0, 0) === -1){
				throw new LevelException("Not Compatible decompressor(世界版本太新)");
			}
		}catch(\Throwable $e){
			$this->db->close();
			throw $e;
		}
	}

	public static function hasBedrockLevelDB() : bool{
		return extension_loaded("leveldb") && class_exists("LevelDB", false) && defined("LEVELDB_ZLIB_COMPRESSION");
	}

	private static function requireBedrockLevelDB() : void{
		if(!self::hasBedrockLevelDB()){
			throw new LevelException("Bedrock worlds require the optional LevelDB extension with zlib compression support");
		}
	}

	public static function getProviderName(){
		return "leveldb";
	}

	public static function getProviderOrder(){
		return self::ORDER_ZXY;
	}

	public static function usesChunkSection(){
		return false;
	}

	public static function isValid($path){
		$levelDat = $path . "/level.dat";
		$dbPath = $path . "/db/";
		if(!is_file($levelDat) or !is_dir($dbPath) or !is_file($dbPath . "CURRENT")){
			return false;
		}
		try{
			self::readLevelDataFile($levelDat);
			return true;
		}catch(\Throwable $e){
			return false;
		}
	}

	public static function generate($path, $name, $seed, $generator, array $options = []){
		self::requireBedrockLevelDB();
		$path = self::prepareGenerationPath($path);
		//TODO, add extra details
		$levelData = new CompoundTag("", [
			"hardcore" => new ByteTag("hardcore", 0),
			"initialized" => new ByteTag("initialized", 1),
			"GameType" => new IntTag("GameType", 0),
			"generatorVersion" => new IntTag("generatorVersion", 1), //2 in MCPE
			"SpawnX" => new IntTag("SpawnX", 128),
			"SpawnY" => new IntTag("SpawnY", 70),
			"SpawnZ" => new IntTag("SpawnZ", 128),
			"version" => new IntTag("version", 19133),
			"DayTime" => new IntTag("DayTime", 0),
			"LastPlayed" => new LongTag("LastPlayed", microtime(true) * 1000),
			"RandomSeed" => new LongTag("RandomSeed", $seed),
			"SizeOnDisk" => new LongTag("SizeOnDisk", 0),
			"Time" => new LongTag("Time", 0),
			"generatorName" => new StringTag("generatorName", Generator::getGeneratorName($generator)),
			"generatorOptions" => new StringTag("generatorOptions", isset($options["preset"]) ? $options["preset"] : ""),
			"LevelName" => new StringTag("LevelName", $name),
			"GameRules" => new CompoundTag("GameRules", []),
			//生存斧添加NBT
			"Platform" => new IntTag("Platform", 2), //总为2
			"Generator" => new IntTag("Generator", 1), //0:有限世界 1:无限世界 2:超平坦
			"StorageVersion" => new IntTag("StorageVersion", 4), //基岩版存储工具版本，0.14.1是4, 1.19为8。
			"NetworkVersion" => new IntTag("NetworkVersion", 45), //网络协议版本号,这里使用0.14.0的
			"currentTick" => new LongTag("currentTick", 0), //游戏刻
			"spawnMobs" => new ByteTag("spawnMobs", 0), //怪物生成
			"eduLevel" => new ByteTag("eduLevel", 0) //教育版世界
			
			//"LastPlayed" => new LongTag("LastPlayed", 0), //玩家在最后一次退出游戏时的Unix时间戳
			//"worldStartCount" => new LongTag("worldStartCount", 0), //最后一次打开存档时的时间
		]);
		$db = new \LevelDB($path . "db", ["compression" => LEVELDB_ZLIB_COMPRESSION, "create_if_missing" => true]);
		$db->close();
		// Publish only after the database initialized; preserve any partial directory on failure.
		self::writeLevelDataFile($path . "level.dat", $levelData);
	}

	public function saveLevelData(){
		self::writeLevelDataFile($this->getPath() . "level.dat", $this->levelData);
	}

	/** Read Bedrock metadata independently of the optional database extension. */
	public static function readLevelDataFile(string $path) : CompoundTag{
		$buffer = @file_get_contents($path, false, null, 0, NBT::MAX_LEVEL_NBT_BYTES + 9);
		if(!is_string($buffer) or strlen($buffer) <= 8 or strlen($buffer) > NBT::MAX_LEVEL_NBT_BYTES + 8 or
			Binary::readLInt(substr($buffer, 0, 4)) <= 0 or Binary::readLInt(substr($buffer, 4, 4)) !== strlen($buffer) - 8){
			throw new LevelException("Invalid or oversized LevelDB metadata in $path");
		}
		$nbt = new NBT(NBT::LITTLE_ENDIAN);
		$nbt->readDiskRoot(substr($buffer, 8));
		$data = $nbt->getData();
		if(!($data instanceof CompoundTag)){
			throw new LevelException("Invalid LevelDB metadata root in $path");
		}
		return $data;
	}

	public static function writeLevelDataFile(string $path, CompoundTag $levelData) : void{
		$nbt = new NBT(NBT::LITTLE_ENDIAN);
		$nbt->setData($levelData);
		$buffer = $nbt->write();
		if(!is_string($buffer) or strlen($buffer) > NBT::MAX_LEVEL_NBT_BYTES){
			throw new LevelException("Could not encode LevelDB metadata within the byte budget for $path");
		}
		if(!Utils::atomicWriteFile($path, Binary::writeLInt(3) . Binary::writeLInt(strlen($buffer)) . $buffer, $error)){
			throw new LevelException("Could not publish $path: $error");
		}
	}

	public function requestChunkTask($x, $z){
		$requestToken = func_num_args() > 2 ? func_get_arg(2) : null;
		$chunk = $this->getChunk($x, $z, false);
		if(!($chunk instanceof Chunk)){
			throw new ChunkException("Invalid Chunk sent");
		}

		$tiles = "";
		$nbt = new NBT(NBT::LITTLE_ENDIAN);
		foreach($chunk->getTiles() as $tile){
			if($tile instanceof Spawnable){
				$nbt->setData($tile->getSpawnCompound());
				$tiles .= $nbt->write();
			}
		}

		$heightmap = pack("C*", ...$chunk->getHeightMapArray());
		$biomeColors = pack("N*", ...$chunk->getBiomeColorArray());

		$extraData = new BinaryStream();
		$extraData->putLInt(count($chunk->getBlockExtraDataArray()));
		foreach($chunk->getBlockExtraDataArray() as $key => $value){
			$extraData->putLInt($key);
			$extraData->putLShort($value);
		}

		$ordered = $chunk->getBlockIdArray() .
			$chunk->getBlockDataArray() .
			$chunk->getBlockSkyLightArray() .
			$chunk->getBlockLightArray() .
			$heightmap .
			$biomeColors .
			$extraData->getBuffer() .
			$tiles;

		$this->getLevel()->chunkRequestCallback($x, $z, $ordered, FullChunkDataPacket::ORDER_COLUMNS, $requestToken);

		return null;
	}

	public function unloadChunks(){
		foreach($this->chunks as $chunk){
			$this->unloadChunk($chunk->getX(), $chunk->getZ(), false);
		}
		$this->chunks = [];
	}

	public function getGenerator(){
		return $this->levelData["generatorName"];
	}

	public function getGeneratorOptions(){
		return ["preset" => $this->levelData["generatorOptions"]];
	}

	public function getLoadedChunks(){
		return $this->chunks;
	}

	public function isChunkLoaded($x, $z){
		return isset($this->chunks[Level::chunkHash($x, $z)]);
	}

	public function saveChunks(){
		foreach($this->chunks as $chunk){
			$this->saveChunk($chunk->getX(), $chunk->getZ());
		}
	}

	public function loadChunk($chunkX, $chunkZ, $create = false){
		if(isset($this->chunks[$index = Level::chunkHash($chunkX, $chunkZ)])){
			return true;
		}

		$this->level->timings->syncChunkLoadDataTimer->startTiming();
		$chunk = $this->readChunk($chunkX, $chunkZ);
		if($chunk === null and $create){
			$chunk = Chunk::getEmptyChunk($chunkX, $chunkZ, $this);
		}
		$this->level->timings->syncChunkLoadDataTimer->stopTiming();

		if($chunk !== null){
			$this->chunks[$index] = $chunk;
			return true;
		}else{
			return false;
		}
	}

	/**
	 * @param      $chunkX
	 * @param      $chunkZ
	 *
	 * @return Chunk
	 */
	private function readChunk($chunkX, $chunkZ){
		$index = LevelDB::chunkIndex($chunkX, $chunkZ);

		if(!$this->chunkExists($chunkX, $chunkZ) or ($data = $this->db->get($index . self::ENTRY_TERRAIN)) === false){
			return null;
		}

		$flags = $this->db->get($index . self::ENTRY_FLAGS);
		if($flags === false){
			$flags = "\x03";
		}

		return Chunk::fromBinary($index . $data . $flags, $this);
	}

	private function writeChunk(Chunk $chunk){
		$binary = $chunk->toBinary(true);
		$index = LevelDB::chunkIndex($chunk->getX(), $chunk->getZ());
		if(!is_string($binary) or strlen($binary) < 9){
			throw new ChunkException("Could not encode LevelDB chunk " . $chunk->getX() . "," . $chunk->getZ());
		}
		$this->putChecked($index . self::ENTRY_TERRAIN, substr($binary, 8, -1));
		$this->putChecked($index . self::ENTRY_FLAGS, substr($binary, -1));
		$this->putChecked($index . self::ENTRY_VERSION, "\x02");
	}

	/** Propagate an extension write failure so callers do not mark a chunk as saved. */
	public function putChecked(string $key, string $value) : void{
		if($this->db->put($key, $value) !== true){
			throw new LevelException("LevelDB failed to write key " . bin2hex($key));
		}
	}

	public function deleteChecked(string $key) : void{
		if($this->db->delete($key) !== true){
			throw new LevelException("LevelDB failed to delete key " . bin2hex($key));
		}
	}

	public function unloadChunk($x, $z, $safe = true){
		$chunk = isset($this->chunks[$index = Level::chunkHash($x, $z)]) ? $this->chunks[$index] : null;
		if($chunk instanceof FullChunk and $chunk->unload(false, $safe)){
			unset($this->chunks[$index]);
			return true;
		}

		return false;
	}

	public function saveChunk($x, $z){
		if($this->isChunkLoaded($x, $z)){
			$this->writeChunk($this->getChunk($x, $z));

			return true;
		}

		return false;
	}

	/**
	 * @param int  $chunkX
	 * @param int  $chunkZ
	 * @param bool $create
	 *
	 * @return Chunk
	 */
	public function getChunk($chunkX, $chunkZ, $create = false){
		$index = Level::chunkHash($chunkX, $chunkZ);
		if(isset($this->chunks[$index])){
			return $this->chunks[$index];
		}else{
			$this->loadChunk($chunkX, $chunkZ, $create);

			return isset($this->chunks[$index]) ? $this->chunks[$index] : null;
		}
	}

	/**
	 * @return \LevelDB
	 */
	public function getDatabase(){
		return $this->db;
	}

	public function setChunk($chunkX, $chunkZ, FullChunk $chunk){
		if(!($chunk instanceof Chunk)){
			throw new ChunkException("Invalid Chunk class");
		}

		$chunk->setProvider($this);

		$chunk->setX($chunkX);
		$chunk->setZ($chunkZ);

		if(isset($this->chunks[$index = Level::chunkHash($chunkX, $chunkZ)]) and $this->chunks[$index] !== $chunk){
			$this->unloadChunk($chunkX, $chunkZ, false);
		}

		$this->chunks[$index] = $chunk;
	}

	public static function createChunkSection($Y){
		return null;
	}

	public static function chunkIndex($chunkX, $chunkZ){
		return Binary::writeLInt($chunkX) . Binary::writeLInt($chunkZ);
	}

	private function chunkExists($chunkX, $chunkZ){
		return $this->db->get(LevelDB::chunkIndex($chunkX, $chunkZ) . self::ENTRY_VERSION) !== false;
	}

	public function isChunkGenerated($chunkX, $chunkZ){
		if($this->chunkExists($chunkX, $chunkZ) and ($chunk = $this->getChunk($chunkX, $chunkZ, false)) !== null){
			return true;
		}

		return false;
	}

	public function isChunkPopulated($chunkX, $chunkZ){
		$chunk = $this->getChunk($chunkX, $chunkZ);
		if($chunk instanceof FullChunk){
			return $chunk->isPopulated();
		}else{
			return false;
		}
	}

	public function close(){
		$this->unloadChunks();
		$this->db->close();
		$this->level = null;
	}
	
	//Some API5.0.0 function
	
	private function readVersion(int $chunkX, int $chunkZ){
		$index = self::chunkIndex($chunkX, $chunkZ);
		try{
			$chunkVersionRaw = $this->db->get($index . self::NEW_VERSION);
		}catch(\Throwable $e){
			if($e->getMessage() == "Not implemented: encountered a block compressed with an unknown decompressor"){
				return -1;
			}
			throw $e;
		}
		if($chunkVersionRaw === false){
			$chunkVersionRaw = $this->db->get($index . self::ENTRY_VERSION);
			if($chunkVersionRaw === false){
				return null;
			}
		}

		return ord((string) $chunkVersionRaw);
	}
}
