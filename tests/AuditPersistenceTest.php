<?php

use pocketmine\level\format\anvil\Anvil;
use pocketmine\level\format\anvil\RegionLoader as AnvilRegion;
use pocketmine\level\format\leveldb\LevelDB as BedrockProvider;
use pocketmine\level\format\LevelProviderManager;
use pocketmine\level\format\mcregion\McRegion;
use pocketmine\level\format\mcregion\RegionLoader;
use pocketmine\nbt\NBT;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\scheduler\FileWriteTask;
use pocketmine\scheduler\ServerScheduler;
use pocketmine\Server;
use pocketmine\utils\ChunkException;
use pocketmine\utils\Config;
use pocketmine\utils\LevelException;

class AuditPersistenceTest{

	public static function run() : array{
		if(!defined("ENDIANNESS")){
			define("ENDIANNESS", pack("d", 1) === "\77\360\0\0\0\0\0\0" ? 1 : 0);
		}
		$src = dirname(__DIR__) . "/src/";
		foreach(["Logger", "ThreadedLogger", "ClassLoader", "BaseClassLoader"] as $file){
			require_once $src . "spl/$file.php";
		}
		foreach(["Tag", "NamedTag", "EndTag", "ByteTag", "ShortTag", "IntTag", "LongTag", "FloatTag", "DoubleTag", "ByteArrayTag", "StringTag", "IntArrayTag", "ListTag", "CompoundTag"] as $tag){
			require_once $src . "pocketmine/nbt/tag/$tag.php";
		}
		foreach([
		"utils/Binary", "utils/BinaryStream", "utils/ChunkException", "utils/ServerException", "utils/LevelException", "utils/Config",
			"utils/Utils", "utils/ReversePriorityQueue", "nbt/NBT", "Server", "Worker", "ThreadManager", "event/HandlerList", "event/Timings",
			"scheduler/AsyncTask", "scheduler/AsyncWorker", "scheduler/AsyncPool", "scheduler/FileWriteTask", "scheduler/ServerScheduler",
			"level/format/LevelProvider", "level/format/FullChunk", "level/format/Chunk", "level/format/ChunkSection", "level/format/generic/BaseLevelProvider",
			"level/format/generic/BaseFullChunk", "level/format/generic/BaseChunk", "level/format/generic/EmptyChunkSection",
			"level/format/mcregion/McRegion", "level/format/mcregion/Chunk", "level/format/mcregion/RegionLoader",
			"level/format/anvil/Anvil", "level/format/anvil/Chunk", "level/format/anvil/ChunkSection", "level/format/anvil/RegionLoader", "level/format/leveldb/LevelDB"
		] as $file){
			require_once $src . "pocketmine/$file.php";
		}
		$dir = sys_get_temp_dir() . "/zenith-persistence-" . uniqid() . "/";
		mkdir($dir);
		try{
			return array_merge(self::formatRoutingTests(), self::diskTests($dir), self::schedulerTests($dir));
		}finally{
			foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry){
				$entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
			}
			rmdir($dir);
		}
	}

	private static function formatRoutingTests() : array{
		return [
			["default_legacy_leveldb_fallback", Server::resolveLevelProviderName("leveldb", false, true, false) === "mcregion", "only an auto-created missing default world falls back"],
			["explicit_leveldb_stays_explicit", Server::resolveLevelProviderName("leveldb", false, false, false) === null, "explicit requests never silently switch formats"],
			["existing_leveldb_path_is_preserved", Server::resolveLevelProviderName("leveldb", false, true, true) === null, "any existing target path blocks fallback and generation"],
			["available_leveldb_stays_leveldb", Server::resolveLevelProviderName("LevelDB", true, true, false) === "leveldb", "a registered Bedrock provider remains selectable"]
		];
	}

	private static function diskTests(string $dir) : array{
		$results = [];
		$provider = (new ReflectionClass(BedrockProvider::class))->newInstanceWithoutConstructor();
		self::set($provider, "db", new AuditPersistenceLevelDBStub());
		$provider->putChecked("key", "value");
		$provider->deleteChecked("key");
		$writeChecks = true;
		foreach(["putChecked", "deleteChecked"] as $method){
			$stub = new AuditPersistenceLevelDBStub();
			$stub->result = false;
			self::set($provider, "db", $stub);
			try{
				$method === "putChecked" ? $provider->putChecked("key", "value") : $provider->deleteChecked("key");
				$writeChecks = false;
			}catch(LevelException $e){
				$writeChecks = $writeChecks && strpos($e->getMessage(), "LevelDB failed to") === 0;
			}
		}
		$results[] = ["leveldb_write_failures_propagate", $writeChecks, "false return values from optional LevelDB put/delete become visible exceptions"];
		$nbt = new NBT(NBT::BIG_ENDIAN);
		$tag = new CompoundTag("", [new IntTag("Counter", 42)]);
		$nbt->setData($tag);
		$raw = $nbt->write();
		foreach([ZLIB_ENCODING_GZIP, ZLIB_ENCODING_DEFLATE] as $compression){
			$nbt->readCompressed($nbt->writeCompressed($compression), $compression, strlen($raw));
			$results[] = ["disk_nbt_round_trip_$compression", $nbt->getData()["Counter"] === 42, "legal NBT fits an exact output budget"];
		}
		try{
			$nbt->readCompressed($nbt->writeCompressed(), ZLIB_ENCODING_GZIP, strlen($raw) - 1);
			$limited = false;
		}catch(UnexpectedValueException $e){
			$limited = true;
		}
		$results[] = ["disk_nbt_budget", $limited, "a legal record needs a sufficiently large configured budget"];

		$path = $dir . "level.dat";
		BedrockProvider::writeLevelDataFile($path, $tag);
		$data = file_get_contents($path);
		$results[] = ["bedrock_metadata_round_trip", unpack("Vversion/Vlength", $data) === ["version" => 3, "length" => strlen($data) - 8] && BedrockProvider::readLevelDataFile($path)["Counter"] === 42, "little-endian level.dat works independently of LevelDB"];
		if(!BedrockProvider::hasBedrockLevelDB()){
			try{
				BedrockProvider::generate($dir . "bedrock", "Bedrock", 42, "");
				$optional = false;
			}catch(LevelException $e){
				$optional = strpos($e->getMessage(), "optional") !== false && !file_exists($dir . "bedrock");
			}
			$results[] = ["bedrock_requires_optional_zlib_driver", $optional, "generic or absent extension does not alter disk"];
		}

		mkdir($dir . "region");
		foreach([[McRegion::class, RegionLoader::class, "mcr"], [Anvil::class, AnvilRegion::class, "mca"]] as [$providerType, $loader, $ext]){
			$provider = (new ReflectionClass($providerType))->newInstanceWithoutConstructor();
			self::set($provider, "path", $dir);
			$region = new $loader($provider, 0, 0);
			$chunk = $provider->getEmptyChunk(0, 0);
			$chunk->setBlock(1, 2, 3, 5, 0);
			$region->writeChunk($chunk);
			$region->close();
			$region = new $loader($provider, 0, 0);
			$results[] = ["region_round_trip_$ext", $region->readChunk(0, 0)->getBlockId(1, 2, 3) === 5 && $region->readChunk(1, 0) === null, "valid chunk and missing entry survive reopen"];
			$region->close();
			// Simulate interrupted creation with a prefix of our own valid file, not a crafted index.
			$original = substr(file_get_contents($dir . "region/r.0.0.$ext"), 0, 4160);
			$partial = $dir . "region/r.1.0.$ext";
			file_put_contents($partial, $original);
			try{
				new $loader($provider, 1, 0);
				$refused = false;
			}catch(ChunkException $e){
				$refused = strpos($e->getMessage(), "Incomplete region header") !== false;
			}
			$results[] = ["region_partial_header_retained_$ext", $refused && file_get_contents($partial) === $original, "interrupted creation preserves original bytes"];
			$original = substr(file_get_contents($dir . "region/r.0.0.$ext"), 0, 8192);
			$partial = $dir . "region/r.2.0.$ext";
			file_put_contents($partial, $original);
			try{
				new $loader($provider, 2, 0);
				$refused = false;
			}catch(ChunkException $e){
				$refused = strpos($e->getMessage(), "Out-of-bounds region entry") !== false;
			}
			$results[] = ["region_truncated_sector_retained_$ext", $refused && file_get_contents($partial) === $original, "interrupted save with a valid index but missing sector is not rebuilt"];
		}
		return $results;
	}

	private static function schedulerTests(string $dir) : array{
		if(!extension_loaded("pthreads") and !extension_loaded("pmmpthread")){
			return [["async_persistence", true, "not exercised: PHP runtime lacks a threading extension"]];
		}
		$logger = new class extends ThreadedLogger{
			public $messages = "";
			public function emergency($message){ $this->log("emergency", $message); }
			public function alert($message){ $this->log("alert", $message); }
			public function critical($message){ $this->log("critical", $message); }
			public function error($message){ $this->log("error", $message); }
			public function warning($message){ $this->log("warning", $message); }
			public function notice($message){ $this->log("notice", $message); }
			public function info($message){ $this->log("info", $message); }
			public function debug($message){ $this->log("debug", $message); }
			public function log($level, $message){ $this->messages .= "$level: $message\n"; }
			public function logException(Throwable $e, $trace = null){ $this->error($e->getMessage()); }
		};
		$server = (new ReflectionClass(Server::class))->newInstanceWithoutConstructor();
		self::set($server, "logger", $logger);
		self::set($server, "autoloader", new BaseClassLoader());
		self::set($server, "dataPath", $dir);
		$previousServer = Server::getInstanceOrNull();
		$previousManager = \pocketmine\ThreadManager::getInstance();
		$previousTimer = \pocketmine\event\Timings::$schedulerAsyncTimer;
		self::set($server, "instance", $server, Server::class);
		\pocketmine\ThreadManager::init();
		try{
			$scheduler = new ServerScheduler();
			self::set($server, "scheduler", $scheduler, Server::class);
			\pocketmine\event\Timings::$schedulerAsyncTimer = new class{
				public function startTiming(){}
				public function stopTiming(){}
			};
			$path = $dir . "player.dat";
			$scheduler->scheduleAsyncTaskToWorker(new FileWriteTask($path, "old"), 0);
			$scheduler->scheduleAsyncTaskToWorker(new FileWriteTask($dir . "./player.dat", "new"), 1);
			$scheduler->waitForFileWrites($path);
			$results[] = ["async_same_path_fifo", file_get_contents($path) === "new", "aliases and explicit worker selections preserve ordering"];
			$server->writePersistentFile($path, "async", true);
			$server->writePersistentFile($path, "sync");
			$results[] = ["async_then_sync", file_get_contents($path) === "sync", "a synchronous save supersedes its earlier async snapshot"];
			$server->saveOfflinePlayerData("Alice", new CompoundTag("", [new IntTag("Counter", 1)]), true);
			$server->saveOfflinePlayerData("alice", new CompoundTag("", [new IntTag("Counter", 2)]), true);
			$results[] = ["player_read_waits_for_latest_snapshot", $server->getOfflinePlayerData("ALICE")["Counter"] === 2, "legal player NBT round-trips through the async save and synchronous load"];
			$players = $dir . "players/";
			if(!is_dir($players)){
				mkdir($players);
			}
			$legacy = $players . "olduser.yml";
			$dataFile = $players . "olduser.dat";
			$legacyContents = "gamemode: 1\nposition:\n  level: world\n  x: 12.5\n  \"y\": 70\n  z: -3\nspawn:\n  level: world\n  x: 1\n  \"y\": 65\n  z: 2\ninventory:\n  0: [5, 2, 3]\nhotbar:\n  0: 0\narmor:\n  0: [298, 0]\nachievements:\n  openInventory: true\n";
			file_put_contents($legacy, $legacyContents);
			$profile = new CompoundTag("", [
				new IntTag("playerGameType", 0),
				new pocketmine\nbt\tag\StringTag("Level", "world"),
				new pocketmine\nbt\tag\ListTag("Pos", []),
				new pocketmine\nbt\tag\ListTag("Inventory", []),
				new CompoundTag("Achievements", [])
			]);
			$profile["Pos"]->setTagType(NBT::TAG_Double);
			$profile["Inventory"]->setTagType(NBT::TAG_Compound);
			$import = new ReflectionMethod(Server::class, "importLegacyPlayerData");
			$import->setAccessible(true);
			$import->invoke($server, $legacy, $profile);
			$migrate = new ReflectionMethod(Server::class, "publishLegacyPlayerMigration");
			$migrate->setAccessible(true);
			$verified = $migrate->invoke($server, $legacy, $dataFile, "olduser", $profile);
			$migrationOk = $verified["playerGameType"] === 1 && $verified["Pos"][0] === 12.5 && $verified["Inventory"][0]["id"] === 5 && $verified["Inventory"][0]["Slot"] === 9 && !file_exists($legacy) && is_file($legacy . ".old");
			$results[] = ["legacy_yaml_profile_migrated_and_archived", $migrationOk, "verified dat is published before the legacy source is archived"];
			$failedLegacy = $players . "failuser.yml";
			$failedData = $players . "failuser.dat";
			file_put_contents($failedLegacy, $legacyContents);
			mkdir($failedData);
			try{
				$migrate->invoke($server, $failedLegacy, $failedData, "failuser", $profile);
				$migrationFailed = false;
			}catch(ReflectionException $e){
				$migrationFailed = false;
			}catch(RuntimeException $e){
				$migrationFailed = true;
			}
			$results[] = ["failed_legacy_migration_keeps_yaml", $migrationFailed && file_get_contents($failedLegacy) === $legacyContents && is_dir($failedData), "ordinary target publication failure does not remove legacy data"];
			$blocked = $dir . "blocked.json";
			mkdir($blocked);
			$scheduler->scheduleAsyncTask(new FileWriteTask($blocked, "cannot replace directory"));
			$scheduler->waitForFileWrites($blocked);
			$results[] = ["async_error_reaches_main_thread", strpos($scheduler->getFileWriteError($blocked) ?? "", "rename:") === 0 && strpos($logger->messages, $blocked) !== false && glob($blocked . ".tmp.*") === [], "failed publication keeps target and records path/stage"];
			rmdir($blocked);
			$server->writePersistentFile($blocked, "retry");
			$results[] = ["successful_retry_clears_error", $scheduler->getFileWriteError($blocked) === null, "failure marker clears only following success"];
			$config = new Config($dir . "config.json", Config::JSON, ["name" => "saved"]);
			$config->set("name", "latest");
			$config->save(true);
			$config->reload();
			$results[] = ["config_reload_waits_for_latest_snapshot", $config->get("name") === "latest", "reload waits for async save to publish"];
			$task = new class extends \pocketmine\scheduler\AsyncTask{
				public function onRun(){}
				public function onCompletion(Server $server){
					throw new RuntimeException("test callback failure");
				}
			};
			$scheduler->scheduleAsyncTask($task);
			$deadline = microtime(true) + 2;
			do{
				$scheduler->mainThreadHeartbeat(1);
				usleep(1000);
			}while(strpos($logger->messages, "test callback failure") === false && microtime(true) < $deadline);
			$scheduler->mainThreadHeartbeat(2);
			$results[] = ["callback_exception_collected_once", substr_count($logger->messages, "test callback failure") === 1, "a throwing completion is logged once and does not escape the heartbeat"];
			$config->set("name", "shutdown");
			$config->save(true);
			mkdir($dir . "shutdown-blocked");
			$scheduler->scheduleAsyncTask(new FileWriteTask($dir . "shutdown-blocked", "not published"));
			$server->forceShutdown();
			$results[] = ["shutdown_drains_pending_config_save", json_decode(file_get_contents($dir . "config.json"), true) === ["name" => "shutdown"], "final async save confirmed before task cancellation"];
			$results[] = ["shutdown_reports_unsaved_paths", strpos($logger->messages, "Unsaved at shutdown: " . $dir . "shutdown-blocked") !== false, "shutdown logs final publication failure"];
			unlink($dir . "config.json");
			mkdir($dir . "config.json");
			$results[] = ["sync_config_save_reports_failure", !$config->save(), "synchronous failure is not reported as success"];
			return $results;
		}finally{
			foreach(\pocketmine\ThreadManager::getInstance()->getAll() as $worker){
				// Worker::shutdown() joins the actual pthread before restoring the test globals.
				$worker->shutdown();
				\pocketmine\ThreadManager::getInstance()->remove($worker);
			}
			self::set($server, "instance", $previousServer, Server::class);
			self::set(null, "instance", $previousManager, \pocketmine\ThreadManager::class);
			\pocketmine\event\Timings::$schedulerAsyncTimer = $previousTimer;
		}
	}

	private static function set($object, string $property, $value, ?string $owner = null) : void{
		$ref = new ReflectionProperty($owner ?? get_class($object), $property);
		$ref->setAccessible(true);
		$ref->setValue($object, $value);
	}
}

class AuditPersistenceLevelDBStub{
	public $result = true;
	public function put($key, $value){ return $this->result; }
	public function delete($key){ return $this->result; }
}
