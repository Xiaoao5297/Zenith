<?php

/*
 *   _  __   __  _   _  ___  _  _  _
 *  | |/ /  / / | | | ||_ _|| \| || |
 *  | ' /  / /  | |_| | | | | .` || |__
 *  |_|\_\ /_/   \___/ |___||_|\_||____|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author Xiaoao
 * @link https://github.com/Xiaoao5297/Zenith
 */

/**
 * A1/A3 回归：Level 整数热路径与刷怪笼列扫描。
 *
 * 真实 Level 路径、Anvil 区块和 Level 子类桩都放在独立子进程里执行，
 * 避免 Block::init()、Tile 注册和测试桩类污染同一个测试进程。
 */

class CoreBlockLookupPerformanceTest{

	public static function run() : array{
		$script = "<?php\n" . '$root = ' . var_export(dirname(__DIR__), true) . ";\n" . self::childScript();
		$descriptors = [
			0 => ["pipe", "r"],
			1 => ["pipe", "w"],
			2 => ["pipe", "w"]
		];
		$pipes = [];
		$process = proc_open(escapeshellarg(PHP_BINARY), $descriptors, $pipes, dirname(__DIR__));
		if(!is_resource($process)){
			return [["subprocess_start", false, "无法启动 PHP 子进程"]];
		}

		fwrite($pipes[0], $script);
		fclose($pipes[0]);
		$stdout = stream_get_contents($pipes[1]);
		fclose($pipes[1]);
		$stderr = stream_get_contents($pipes[2]);
		fclose($pipes[2]);
		$exit = proc_close($process);

		$results = self::parseOutput($stdout);
		if($results !== null and count($results) > 0){
			return $results;
		}

		return [["subprocess_result", false, "php 子进程没有返回结果（exit " . $exit . "）: " . trim($stderr . " " . $stdout)]];
	}

	private static function parseOutput(string $stdout) : ?array{
		foreach(explode("\n", $stdout) as $line){
			if(strpos($line, "__RESULT__") === 0){
				$decoded = json_decode(substr($line, strlen("__RESULT__")), true);
				if(!is_array($decoded)){
					return [["subprocess_json", false, "子进程结果不是合法 JSON"]];
				}

				$out = [];
				foreach($decoded as $item){
					if(is_array($item) and count($item) >= 3){
						$out[] = [(string) $item[0], (bool) $item[1], (string) $item[2]];
					}
				}
				return $out;
			}
			if(strpos($line, "__ERROR__") === 0){
				return [["subprocess_execution", false, trim(substr($line, strlen("__ERROR__")))]];
			}
		}

		return null;
	}

	private static function childScript() : string{
		return <<<'CHILD'
ini_set("display_errors", "stderr");
error_reporting(E_ALL);

spl_autoload_register(function($class) use ($root){
	$prefix = "pocketmine\\";
	if(strpos($class, $prefix) !== 0){
		return;
	}
	$path = $root . "/src/pocketmine/" . str_replace("\\", "/", substr($class, strlen($prefix))) . ".php";
	if(is_file($path)){
		require_once $path;
	}
});

trait CorePerfLookupCounters{

	public $idCalls = 0;
	public $idColumnCalls = 0;
	public $dataCalls = 0;

	public function resetCounters(){
		$this->idCalls = 0;
		$this->idColumnCalls = 0;
		$this->dataCalls = 0;
	}

	public function getBlockId($x, $y, $z){
		++$this->idCalls;
		return parent::getBlockId($x, $y, $z);
	}

	public function getBlockIdColumn($x, $z){
		++$this->idColumnCalls;
		return parent::getBlockIdColumn($x, $z);
	}

	public function getBlockData($x, $y, $z){
		++$this->dataCalls;
		return parent::getBlockData($x, $y, $z);
	}

	public function peekData($x, $y, $z){
		return parent::getBlockData($x, $y, $z);
	}
}

class CorePerfChunk extends \pocketmine\level\format\anvil\Chunk{

	use CorePerfLookupCounters;

	public static function make($x, $z){
		$chunk = new static(\pocketmine\level\format\anvil\Anvil::class, null);
		$chunk->setX($x);
		$chunk->setZ($z);
		for($y = 0; $y < 8; ++$y){
			$chunk->sections[$y] = \pocketmine\level\format\anvil\Anvil::createChunkSection($y);
		}
		return $chunk;
	}
}

class CorePerfMcRegionChunk extends \pocketmine\level\format\mcregion\Chunk{

	use CorePerfLookupCounters;

	public static function make($x, $z){
		$nbt = new \pocketmine\nbt\tag\CompoundTag("", [
			"xPos" => new \pocketmine\nbt\tag\IntTag("xPos", $x),
			"zPos" => new \pocketmine\nbt\tag\IntTag("zPos", $z)
		]);
		return new static(\pocketmine\level\format\mcregion\McRegion::class, $nbt);
	}
}

class CorePerfLevelDbChunk extends \pocketmine\level\format\leveldb\Chunk{

	use CorePerfLookupCounters;

	public static function make($x, $z){
		$terrain = str_repeat("\x00", 32768)
			. str_repeat("\x00", 16384)
			. str_repeat("\xff", 16384)
			. str_repeat("\x00", 16384)
			. str_repeat("\x00", 256)
			. str_repeat("\x00", 1024);
		return new static(\pocketmine\level\format\leveldb\LevelDB::class, $x, $z, $terrain);
	}
}

class CorePerfShortColumnChunk extends CorePerfChunk{

	public function getBlockIdColumn($x, $z){
		return substr(parent::getBlockIdColumn($x, $z), 0, 64);
	}
}

class CorePerfNonStringColumnChunk extends CorePerfChunk{

	public function getBlockIdColumn($x, $z){
		++$this->idColumnCalls;
		return null;
	}
}

class CorePerfFloorVector extends \pocketmine\math\Vector3{

	public $floorCalls = 0;

	public function floor(){
		++$this->floorCalls;
		return new \pocketmine\math\Vector3((int) floor($this->x) + 1, (int) floor($this->y), (int) floor($this->z));
	}
}

class CorePerfSpawnerTile extends \pocketmine\tile\MobSpawner{

	public $assignedEntityId = null;

	public function setEntityId(int $id){
		$this->assignedEntityId = $id;
	}
}

/** 覆盖 getBlock() 的测试桩：NodeEvaluator 必须继续走 Vector3 覆盖路径。 */
class CorePerfOverrideLevel extends \pocketmine\level\Level{

	public $getBlockCalls = 0;
	public $groundY;

	public function __construct($groundY){
		$this->groundY = $groundY;
	}

	public function getBlock(\pocketmine\math\Vector3 $pos, $cached = true){
		++$this->getBlockCalls;
		$x = (int) floor($pos->x);
		$y = (int) floor($pos->y);
		$z = (int) floor($pos->z);
		$id = $y < $this->groundY ? \pocketmine\block\Block::STONE : \pocketmine\block\Block::AIR;
		return \pocketmine\block\Block::get($id, 0, new \pocketmine\level\Position($x, $y, $z, $this));
	}

	public function getBlockAt(int $x, int $y, int $z, $cached = true){
		throw new \RuntimeException("getBlockAt must not be used when getBlock is overridden");
	}
}

/** 未覆盖 getBlock() 的真实 Level：NodeEvaluator 应走整数 getBlockAt()。 */
class CorePerfIntegerLevel extends \pocketmine\level\Level{

	public $getBlockAtCalls = 0;

	public function getBlockAt(int $x, int $y, int $z, $cached = true){
		++$this->getBlockAtCalls;
		return parent::getBlockAt($x, $y, $z, $cached);
	}
}

$results = [];
$add = function($name, $pass, $detail = "") use (&$results){
	$results[] = [$name, (bool) $pass, $detail];
};

$makeLevel = function(array $chunks, $dimension = 0, $className = null){
	$className = $className === null ? \pocketmine\level\Level::class : $className;
	$objectClass = new \ReflectionClass($className);
	$level = $objectClass->newInstanceWithoutConstructor();
	$baseClass = new \ReflectionClass(\pocketmine\level\Level::class);
	$set = function($name, $value) use ($baseClass, $level){
		$prop = $baseClass->getProperty($name);
		$prop->setAccessible(true);
		$prop->setValue($level, $value);
	};
	$set("blockStates", \pocketmine\block\Block::$fullList);
	$set("chunks", $chunks);
	$set("blockCache", []);
	$set("chunkCache", []);
	$set("chunkLoaders", []);
	$set("playerLoaders", []);
	$set("changedBlocks", []);
	$set("dimension", $dimension);
	return $level;
};

try{
	\pocketmine\block\Block::init();

	// --- 真实 Level::getBlock / getBlockAt ---
	$chunk = CorePerfChunk::make(0, 0);
	$chunk->setBlockId(5, 64, 5, \pocketmine\block\Block::STONE);
	$chunk->setBlockId(5, 63, 5, \pocketmine\block\Block::STONE);
	$chunk->setBlockId(6, 65, 6, \pocketmine\block\Block::STONE);
	$chunk->setBlockId(0, 127, 0, \pocketmine\block\Block::STONE);
	$level = $makeLevel([\pocketmine\level\Level::chunkHash(0, 0) => $chunk]);

	$b = $level->getBlock(new \pocketmine\math\Vector3(5, 64, 5));
	$add("real_level_integer_lookup", $b->getId() === \pocketmine\block\Block::STONE and $b->x === 5 and $b->y === 64 and $b->z === 5, "id/x/y/z");
	$bAgain = $level->getBlock(new \pocketmine\math\Vector3(5, 64, 5));
	$add("real_level_block_cache", $bAgain === $b, "同一坐标返回同一缓存对象");
	$bDirect = $level->getBlockAt(5, 64, 5);
	$add("integer_path_matches_vector", $bDirect === $b and $bDirect->getId() === $b->getId(), "getBlockAt 与 getBlock 结果一致");
	$bFloat = $level->getBlock(new \pocketmine\math\Vector3(5.9, 64.9, 5.1));
	$add("floor_vector_matches_integer", $bFloat->getId() === $b->getId() and $bFloat->x === 5 and $bFloat->y === 64 and $bFloat->z === 5, "浮点 Vector3 落到整数方块");
	$floorVector = new CorePerfFloorVector(5, 65, 6);
	$bOverriddenFloor = $level->getBlock($floorVector);
	$add("getblock_virtual_floor", $floorVector->floorCalls === 1 and $bOverriddenFloor->getId() === \pocketmine\block\Block::STONE and $bOverriddenFloor->x === 6 and $bOverriddenFloor->y === 65 and $bOverriddenFloor->z === 6, "保留 Vector3::floor() 覆盖并采用其返回值");

	$outHigh = $level->getBlock(new \pocketmine\math\Vector3(5, 128, 5));
	$add("upper_y_boundary", $outHigh->getId() === \pocketmine\block\Block::AIR and $outHigh->y === 128, "Y=128 越界为空气");
	$outLow = $level->getBlock(new \pocketmine\math\Vector3(5, -1, 5));
	$add("lower_y_boundary", $outLow->getId() === \pocketmine\block\Block::AIR and $outLow->y === -1, "Y=-1 越界为空气");
	$top = $level->getBlock(new \pocketmine\math\Vector3(0, 127, 0));
	$add("inner_y_boundary", $top->getId() === \pocketmine\block\Block::STONE and $top->y === 127, "Y=127 仍在世界内");

	$level->setBlockIdAt(5, 64, 5, \pocketmine\block\Block::DIRT);
	$bUpdated = $level->getBlock(new \pocketmine\math\Vector3(5, 64, 5));
	$add("cache_invalidated_on_update", $bUpdated->getId() === \pocketmine\block\Block::DIRT and $bUpdated !== $b, "setBlockIdAt 后返回新方块");

	// --- 负坐标 ---
	$negChunk = CorePerfChunk::make(-1, -1);
	$negChunk->setBlockId(15, 64, 15, \pocketmine\block\Block::STONE);
	$negLevel = $makeLevel([\pocketmine\level\Level::chunkHash(-1, -1) => $negChunk]);
	$neg = $negLevel->getBlock(new \pocketmine\math\Vector3(-1, 64, -1));
	$add("negative_coordinates", $neg->getId() === \pocketmine\block\Block::STONE and $neg->x === -1 and $neg->z === -1, "负坐标映射到 local 15");
	$negAt = $negLevel->getBlockAt(-1, 64, -1);
	$add("negative_integer_path", $negAt === $neg, "getBlockAt 负坐标命中同一缓存");

	// --- NodeEvaluator 真实路径：getBlockAt、动态形状 ---
	$chunk2 = CorePerfChunk::make(0, 0);
	$chunk2->setBlockId(5, 63, 5, \pocketmine\block\Block::STONE);
	$level2 = $makeLevel([\pocketmine\level\Level::chunkHash(0, 0) => $chunk2], 0, CorePerfIntegerLevel::class);
	$evaluator = new \pocketmine\entity\ai\navigation\NodeEvaluator($level2);
	$walkBefore = $evaluator->isWalkable(5, 64, 5, 1.8);
	$atCalls = $level2->getBlockAtCalls;
	$level2->setBlockIdAt(5, 63, 5, \pocketmine\block\Block::AIR);
	$walkAfter = $evaluator->isWalkable(5, 64, 5, 1.8);
	$add("evaluator_real_path_dynamic", $walkBefore === true and $walkAfter === false, "地面移除后可走性变化");
	$add("evaluator_uses_integer_lookup", $atCalls > 0, "真实 Level 走 getBlockAt，调用 " . $atCalls . " 次");

	// --- 覆盖 getBlock() 的测试桩必须继续生效 ---
	$overrideLevel = new CorePerfOverrideLevel(64);
	$overrideEvaluator = new \pocketmine\entity\ai\navigation\NodeEvaluator($overrideLevel);
	$overrideWalk = $overrideEvaluator->isWalkable(0, 64, 0, 1.8);
	$add("evaluator_preserves_getblock_override", $overrideWalk === true and $overrideLevel->getBlockCalls > 0, "覆盖 getBlock() 的桩仍被调用 " . $overrideLevel->getBlockCalls . " 次");

	// --- 刷怪笼列扫描 ---
	$spawnerMethod = (new \ReflectionClass(\pocketmine\level\Level::class))->getMethod("processDeferredSpawnerMarkers");
	$spawnerMethod->setAccessible(true);
	$spawnerLevel = $makeLevel([]);

	$chunkEmpty = CorePerfChunk::make(0, 0);
	$chunkEmpty->resetCounters();
	$spawnerMethod->invoke($spawnerLevel, $chunkEmpty);
	$add("scan_empty_chunk_skips_blocks", $chunkEmpty->idColumnCalls === 256 and $chunkEmpty->idCalls === 0 and $chunkEmpty->dataCalls === 0, "空区块只做 256 次列查询");

	$chunkA = CorePerfChunk::make(0, 0);
	$chunkA->setBlockId(1, 10, 1, \pocketmine\block\Block::MONSTER_SPAWNER);
	$chunkA->setBlockData(1, 10, 1, 0);
	$chunkA->setBlockId(2, 20, 2, \pocketmine\block\Block::MONSTER_SPAWNER);
	$chunkA->setBlockData(2, 20, 2, 0);
	$chunkA->resetCounters();
	$spawnerMethod->invoke($spawnerLevel, $chunkA);
	$add("scan_no_marker_columns", $chunkA->idColumnCalls === 256 and $chunkA->idCalls === 256 and $chunkA->dataCalls === 2, "256 列 + 2 个候选列逐格 + 2 次 data");
	$add("scan_ordinary_spawner_untouched", $chunkA->peekData(1, 10, 1) === 0 and $chunkA->peekData(2, 20, 2) === 0 and count($chunkA->getTiles()) === 0, "data 保持 0，无 tile");

	$chunkB = CorePerfChunk::make(0, 0);
	$chunkB->setBlockId(3, 5, 3, \pocketmine\block\Block::MONSTER_SPAWNER);
	$chunkB->setBlockData(3, 5, 3, 4); // Blaze marker: overworld 下 entityId=0，但必须重置
	$chunkB->setBlockId(4, 6, 4, \pocketmine\block\Block::MONSTER_SPAWNER);
	$chunkB->setBlockData(4, 6, 4, 1); // zombie marker
	$chunkB->setBlockId(5, 7, 5, \pocketmine\block\Block::MONSTER_SPAWNER);
	$chunkB->setBlockData(5, 7, 5, 0);
	$tile = (new \ReflectionClass(CorePerfSpawnerTile::class))->newInstanceWithoutConstructor();
	$tile->id = 9001;
	$tile->x = 4;
	$tile->y = 6;
	$tile->z = 4;
	$tile->closed = false;
	$chunkB->addTile($tile);
	$chunkB->resetCounters();
	$spawnerMethod->invoke($spawnerLevel, $chunkB);
	$add("scan_marker_reset_without_entity", $chunkB->peekData(3, 5, 3) === 0, "Blaze marker 在 overworld 被消费");
	$add("scan_existing_spawner_tile", $tile->assignedEntityId === \pocketmine\entity\Zombie::NETWORK_ID and $chunkB->peekData(4, 6, 4) === 0, "已有 MobSpawner tile 设置 EntityId 并清 data");
	$add("scan_multiple_markers", $chunkB->idCalls === 384 and $chunkB->dataCalls === 3, "3 个候选列，3 次 data");

	$chunkC = CorePerfChunk::make(0, 0);
	$chunkC->setBlockId(0, 0, 0, \pocketmine\block\Block::MONSTER_SPAWNER);
	$chunkC->setBlockData(0, 0, 0, 1);
	$chunkC->setBlockId(15, 127, 15, \pocketmine\block\Block::MONSTER_SPAWNER);
	$chunkC->setBlockData(15, 127, 15, 2);
	$chunkC->resetCounters();
	$spawnerMethod->invoke($spawnerLevel, $chunkC);
	$add("scan_boundary_columns", $chunkC->peekData(0, 0, 0) === 0 and $chunkC->peekData(15, 127, 15) === 0, "x/z=0 与 x/z=15/y=127 均处理");

	$chunkD = CorePerfChunk::make(0, 0);
	$chunkD->setBlockId(7, 9, 7, \pocketmine\block\Block::MONSTER_SPAWNER);
	$chunkD->setBlockData(7, 9, 7, 1);
	$chunkD->resetCounters();
	$spawnerMethod->invoke($spawnerLevel, $chunkD);
	$add("scan_candidate_column_live", $chunkD->peekData(7, 9, 7) === 0 and $chunkD->idCalls === 128, "有候选列回退逐格");

	$chunkE = CorePerfShortColumnChunk::make(0, 0);
	$chunkE->setBlockId(9, 11, 9, \pocketmine\block\Block::MONSTER_SPAWNER);
	$chunkE->setBlockData(9, 11, 9, 1);
	$chunkE->resetCounters();
	$spawnerMethod->invoke($spawnerLevel, $chunkE);
	$add("scan_short_column_format", $chunkE->peekData(9, 11, 9) === 0 and $chunkE->idCalls === 32768, "非 128 字节列回退 256x128 逐格");

	$chunkF = CorePerfNonStringColumnChunk::make(0, 0);
	$chunkF->setBlockId(10, 12, 10, \pocketmine\block\Block::MONSTER_SPAWNER);
	$chunkF->setBlockData(10, 12, 10, 1);
	$chunkF->resetCounters();
	$spawnerMethod->invoke($spawnerLevel, $chunkF);
	$add("scan_non_string_column_format", $chunkF->peekData(10, 12, 10) === 0 and $chunkF->idCalls === 32768, "非字符串列回退逐格扫描");

	$chunkG = CorePerfMcRegionChunk::make(0, 0);
	$chunkG->setBlockId(11, 13, 11, \pocketmine\block\Block::MONSTER_SPAWNER);
	$chunkG->setBlockData(11, 13, 11, 1);
	$chunkG->resetCounters();
	$spawnerMethod->invoke($spawnerLevel, $chunkG);
	$add("scan_real_mcregion_format", $chunkG->peekData(11, 13, 11) === 0 and $chunkG->idColumnCalls === 256 and $chunkG->idCalls === 128, "真实 McRegion 区块按列扫描");

	$chunkH = CorePerfLevelDbChunk::make(0, 0);
	$chunkH->setBlockId(12, 14, 12, \pocketmine\block\Block::MONSTER_SPAWNER);
	$chunkH->setBlockData(12, 14, 12, 1);
	$chunkH->resetCounters();
	$spawnerMethod->invoke($spawnerLevel, $chunkH);
	$add("scan_real_leveldb_format", $chunkH->peekData(12, 14, 12) === 0 and $chunkH->idColumnCalls === 256 and $chunkH->idCalls === 128, "真实 LevelDB 区块按列扫描");

	echo "__RESULT__" . json_encode($results) . "\n";
}catch(\Throwable $e){
	echo "__ERROR__" . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n";
}
CHILD;
	}
}
