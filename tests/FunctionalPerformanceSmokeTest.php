<?php

/***
 *  _____                _  __   __
 * /__  /  ___   ____   (_)/ /_ / /_
 *   / /  / _ \ / __ \ / // __// __ \
 *  / /__/  __// / / // // /_ / / / /
 * /____/\___//_/ /_//_/ \__//_/ /_/
 *
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author Xiaoao
 * @link https://github.com/Xiaoao5297/Zenith
 *
 *
 */

/**
 * 核心性能/稳定性冒烟测试（固定负载，不启动服务端）。
 *
 * 覆盖：
 *  - Gorigional / Normal 固定种子少量区块生成耗时、输出完整性与确定性；
 *  - BatchCodec 压缩/流式解压/帧遍历的吞吐、顺序与错误路径；
 *  - A* 寻路固定迷宫负载的耗时、路径有效性与确定性；
 *  - 批量解码与区块生成循环前后的内存护栏。
 *
 * 时间/内存阈值故意放宽（通常比实测慢一个数量级），只用于捕获数量级退化
 * 或持续泄漏，并在 detail 中记录实测值，避免不同机器抖动导致失败。
 */

use pocketmine\block\Block;
use pocketmine\entity\ai\navigation\NodeEvaluator;
use pocketmine\entity\ai\navigation\Path;
use pocketmine\entity\ai\navigation\PathNavigate;
use pocketmine\item\Item;
use pocketmine\level\ChunkManager;
use pocketmine\level\format\generic\BaseFullChunk;
use pocketmine\level\generator\biome\Biome;
use pocketmine\level\generator\gorigional\Gorigional;
use pocketmine\level\generator\normal\Normal;
use pocketmine\level\Level;
use pocketmine\level\Position;
use pocketmine\math\Vector3;
use pocketmine\network\compat\BatchCodec;
use pocketmine\utils\Random;

$functionalPerformanceSrcDir = dirname(__DIR__) . "/src/pocketmine";
spl_autoload_register(function($class) use ($functionalPerformanceSrcDir){
	if(strpos($class, "pocketmine\\") !== 0){
		return;
	}
	$path = $functionalPerformanceSrcDir . "/" . str_replace("\\", "/", substr($class, 10)) . ".php";
	if(is_file($path)){
		require_once $path;
	}
});

class FunctionalPerformanceChunk extends BaseFullChunk{
	/** @var bool */
	private $populated = false;
	/** @var bool */
	private $generated = false;

	public function __construct($x, $z){
		parent::__construct(
			null, $x, $z,
			str_repeat("\x00", 32768),
			str_repeat("\x00", 16384),
			str_repeat("\xff", 32768),
			str_repeat("\x00", 32768)
		);
	}

	private function index($x, $y, $z){
		return ($x << 11) | ($z << 7) | $y;
	}

	public function getBlock($x, $y, $z, &$blockId, &$meta = null){
		$full = $this->getFullBlock($x, $y, $z);
		$blockId = $full & 0xff;
		$meta = $full >> 8;
	}

	public function getFullBlock($x, $y, $z){
		$i = $this->index($x, $y, $z);
		$j = $i >> 1;
		if(($y & 1) === 0){
			return ord($this->blocks[$i]) | ((ord($this->data[$j]) & 0x0f) << 8);
		}

		return ord($this->blocks[$i]) | (((ord($this->data[$j]) >> 4) & 0x0f) << 8);
	}

	public function setBlock($x, $y, $z, $blockId = null, $meta = null, $backwash = false){
		$i = $this->index($x, $y, $z);
		if($blockId !== null){
			$this->blocks[$i] = chr($blockId & 0xff);
		}
		if($meta !== null){
			$j = $i >> 1;
			$old = ord($this->data[$j]);
			if(($y & 1) === 0){
				$this->data[$j] = chr(($old & 0xf0) | ($meta & 0x0f));
			}else{
				$this->data[$j] = chr((($meta & 0x0f) << 4) | ($old & 0x0f));
			}
		}

		return true;
	}

	public function getBlockId($x, $y, $z){
		return ord($this->blocks[$this->index($x, $y, $z)]);
	}

	public function setBlockId($x, $y, $z, $id){
		$this->blocks[$this->index($x, $y, $z)] = chr($id & 0xff);
	}

	public function getBlockData($x, $y, $z){
		$j = $this->index($x, $y, $z) >> 1;
		$data = ord($this->data[$j]);
		if(($y & 1) === 0){
			return $data & 0x0f;
		}

		return ($data >> 4) & 0x0f;
	}

	public function setBlockData($x, $y, $z, $data){
		$j = $this->index($x, $y, $z) >> 1;
		$old = ord($this->data[$j]);
		if(($y & 1) === 0){
			$this->data[$j] = chr(($old & 0xf0) | ($data & 0x0f));
		}else{
			$this->data[$j] = chr((($data & 0x0f) << 4) | ($old & 0x0f));
		}
	}

	public function getBlockSkyLight($x, $y, $z){
		$i = ($x << 10) | ($z << 6) | ($y >> 1);
		$sl = ord($this->skyLight[$i]);
		if(($y & 1) === 0){
			return $sl & 0x0f;
		}

		return ($sl >> 4) & 0x0f;
	}

	public function setBlockSkyLight($x, $y, $z, $level){
		$i = ($x << 10) | ($z << 6) | ($y >> 1);
		$old = ord($this->skyLight[$i]);
		if(($y & 1) === 0){
			$this->skyLight[$i] = chr(($old & 0xf0) | ($level & 0x0f));
		}else{
			$this->skyLight[$i] = chr((($level & 0x0f) << 4) | ($old & 0x0f));
		}
	}

	public function getBlockLight($x, $y, $z){
		$i = ($x << 10) | ($z << 6) | ($y >> 1);
		$l = ord($this->blockLight[$i]);
		if(($y & 1) === 0){
			return $l & 0x0f;
		}

		return ($l >> 4) & 0x0f;
	}

	public function setBlockLight($x, $y, $z, $level){
		$i = ($x << 10) | ($z << 6) | ($y >> 1);
		$old = ord($this->blockLight[$i]);
		if(($y & 1) === 0){
			$this->blockLight[$i] = chr(($old & 0xf0) | ($level & 0x0f));
		}else{
			$this->blockLight[$i] = chr((($level & 0x0f) << 4) | ($old & 0x0f));
		}
	}

	public function getBlockIdColumn($x, $z){
		return substr($this->blocks, ($x << 11) + ($z << 7), 128);
	}

	public function getBlockDataColumn($x, $z){
		return substr($this->data, ($x << 10) + ($z << 6), 64);
	}

	public function getBlockSkyLightColumn($x, $z){
		return substr($this->skyLight, ($x << 10) + ($z << 6), 64);
	}

	public function getBlockLightColumn($x, $z){
		return substr($this->blockLight, ($x << 10) + ($z << 6), 64);
	}

	public function isPopulated(){
		return $this->populated;
	}

	public function setPopulated($value = true){
		$this->populated = (bool) $value;
	}

	public function isGenerated(){
		return $this->generated;
	}

	public function setGenerated($value = true){
		$this->generated = (bool) $value;
	}

	public function toBinary(){
		return "";
	}

	public static function fromBinary($data, \pocketmine\level\format\LevelProvider $provider = null){
		return null;
	}

	public static function getEmptyChunk($chunkX, $chunkZ, \pocketmine\level\format\LevelProvider $provider = null){
		return new FunctionalPerformanceChunk($chunkX, $chunkZ);
	}

	/** 导出整块方块 ID，便于比较两次生成结果 */
	public function dumpBlocks(){
		return $this->blocks;
	}
}

class FunctionalPerformanceLevel implements ChunkManager{
	/** @var int */
	private $seed;
	/** @var FunctionalPerformanceChunk[] */
	private $chunks = [];

	public function __construct($seed){
		$this->seed = $seed;
	}

	public function getSeed(){
		return $this->seed;
	}

	public function getChunk(int $chunkX, int $chunkZ){
		$key = $chunkX . ":" . $chunkZ;
		if(!isset($this->chunks[$key])){
			$this->chunks[$key] = new FunctionalPerformanceChunk($chunkX, $chunkZ);
		}

		return $this->chunks[$key];
	}

	public function setChunk(int $chunkX, int $chunkZ, \pocketmine\level\format\FullChunk $chunk = null){
		if($chunk === null){
			unset($this->chunks[$chunkX . ":" . $chunkZ]);
		}else{
			$this->chunks[$chunkX . ":" . $chunkZ] = $chunk;
		}
	}

	public function getBlockIdAt(int $x, int $y, int $z) : int{
		if($y < 0 or $y >= 128){
			return Block::AIR;
		}
		$chunk = $this->getChunk($x >> 4, $z >> 4);
		return $chunk->getBlockId($x & 15, $y, $z & 15);
	}

	public function setBlockIdAt(int $x, int $y, int $z, $id){
		if($y < 0 or $y >= 128){
			return;
		}
		$chunk = $this->getChunk($x >> 4, $z >> 4);
		$chunk->setBlockId($x & 15, $y, $z & 15, $id);
	}

	public function getBlockDataAt(int $x, int $y, int $z) : int{
		if($y < 0 or $y >= 128){
			return 0;
		}
		$chunk = $this->getChunk($x >> 4, $z >> 4);
		return $chunk->getBlockData($x & 15, $y, $z & 15);
	}

	public function setBlockDataAt(int $x, int $y, int $z, $data){
		if($y < 0 or $y >= 128){
			return;
		}
		$chunk = $this->getChunk($x >> 4, $z >> 4);
		$chunk->setBlockData($x & 15, $y, $z & 15, $data);
	}

	public function getBlockLightAt($x, $y, $z){
		return 0;
	}

	public function setBlockLightAt($x, $y, $z, $level){
	}

	public function updateBlockLight($x, $y, $z){
	}
}

/**
 * 寻路用的桩 Level：地面固定在 y=64，$solid(x, z) 为 true 的列在 y=64..66
 *（三格高）生成墙体，足够覆盖 A* 的四向绕行与台阶逻辑。
 */
class FunctionalPerformancePathLevel extends Level{
	/** @var callable (x, z) => bool */
	public $solid;

	public function __construct($solid){
		$this->solid = $solid;
	}

	public function getBlockIdAt(int $x, int $y, int $z) : int{
		if($y < 64){
			return Block::STONE;
		}
		if($y <= 66 and ($this->solid)($x, $z)){
			return Block::STONE;
		}
		return Block::AIR;
	}

	public function getBlockDataAt(int $x, int $y, int $z) : int{
		return 0;
	}

	public function getBlock(Vector3 $pos, $cached = true){
		$x = (int) floor($pos->x);
		$y = (int) floor($pos->y);
		$z = (int) floor($pos->z);
		return Block::get(
			$this->getBlockIdAt($x, $y, $z),
			$this->getBlockDataAt($x, $y, $z),
			new Position($x, $y, $z, $this)
		);
	}

	public function getTickRate(){
		return 1;
	}

	public function getCollisionCubes(\pocketmine\entity\Entity $entity, \pocketmine\math\AxisAlignedBB $bb, $entities = true){
		return [];
	}
}

class FunctionalPerformanceSmokeTest{

	const CHUNK_TIME_BOUND = 15.0;
	const BATCH_FRAME_COUNT = 300;
	const BATCH_ROUNDS = 100;
	const BATCH_TIME_BOUND = 5.0;
	const BATCH_ERROR_TIME_BOUND = 5.0;
	const PATH_ROUNDS = 10;
	const PATH_TIME_BOUND = 10.0;
	const PATH_EDGE_TIME_BOUND = 2.0;
	const MEMORY_BATCH_ITERATIONS = 400;
	const MEMORY_BATCH_TIME_BOUND = 5.0;
	const MEMORY_BATCH_DELTA_BOUND = 16777216; // 16MB
	const MEMORY_CHUNK_ITERATIONS = 3;
	const MEMORY_CHUNK_TIME_BOUND = 15.0;
	const MEMORY_CHUNK_DELTA_BOUND = 16777216; // 16MB

	/** @var bool */
	private static $bootstrapped = false;

	public static function run() : array{
		self::bootstrap();

		return [
			self::testGorigionalGenerationWorkload(),
			self::testNormalGenerationWorkload(),
			self::testBatchDecodeWorkload(),
			self::testBatchErrorPaths(),
			self::testPathfindingWorkload(),
			self::testPathfindingEdgeCases(),
			self::testBatchMemoryGuardrail(),
			self::testChunkMemoryGuardrail()
		];
	}

	private static function bootstrap(){
		if(self::$bootstrapped){
			return;
		}
		self::$bootstrapped = true;

		Block::init();
		Item::init();
		if(!self::biomesInitialized()){
			Biome::init();
		}
	}

	private static function biomesInitialized() : bool{
		$prop = new \ReflectionProperty(Biome::class, "biomes");
		$prop->setAccessible(true);
		$biomes = $prop->getValue();
		return is_array($biomes) and count($biomes) > 0;
	}

	private static function testGorigionalGenerationWorkload() : array{
		$seed = 1234;
		$coords = [[0, 0], [1, 0]];
		$first = self::runChunkWorkload(Gorigional::class, $seed, $coords);
		$second = self::runChunkWorkload(Gorigional::class, $seed, $coords);

		$deterministic = $first["hash"] === $second["hash"];
		$withinTime = $first["seconds"] < self::CHUNK_TIME_BOUND and $second["seconds"] < self::CHUNK_TIME_BOUND;
		$pass = $first["valid"] and $second["valid"] and $deterministic and $withinTime;
		$detail = "2 chunks x2 runs seed=" . $seed
			. ", first=" . sprintf("%.3f", $first["seconds"]) . "s"
			. ", second=" . sprintf("%.3f", $second["seconds"]) . "s"
			. " (bound<" . sprintf("%.1f", self::CHUNK_TIME_BOUND) . "s/run)"
			. ", deterministic=" . ($deterministic ? "yes" : "no")
			. ", " . $first["detail"];

		return ["gorigional_generation_workload", $pass, $detail];
	}

	private static function testNormalGenerationWorkload() : array{
		$seed = 2;
		$coords = [[0, 0], [1, 0]];
		$first = self::runChunkWorkload(Normal::class, $seed, $coords);
		$second = self::runChunkWorkload(Normal::class, $seed, $coords);

		$deterministic = $first["hash"] === $second["hash"];
		$withinTime = $first["seconds"] < self::CHUNK_TIME_BOUND and $second["seconds"] < self::CHUNK_TIME_BOUND;
		$pass = $first["valid"] and $second["valid"] and $deterministic and $withinTime;
		$detail = "2 chunks x2 runs seed=" . $seed
			. ", first=" . sprintf("%.3f", $first["seconds"]) . "s"
			. ", second=" . sprintf("%.3f", $second["seconds"]) . "s"
			. " (bound<" . sprintf("%.1f", self::CHUNK_TIME_BOUND) . "s/run)"
			. ", deterministic=" . ($deterministic ? "yes" : "no")
			. ", " . $first["detail"];

		return ["normal_generation_workload", $pass, $detail];
	}

	private static function runChunkWorkload($generatorClass, $seed, array $coords) : array{
		$start = microtime(true);
		$level = new FunctionalPerformanceLevel($seed);
		$generator = new $generatorClass([]);
		$generator->init($level, new Random($seed));
		foreach($coords as $coord){
			$generator->generateChunk($coord[0], $coord[1]);
		}
		$elapsed = microtime(true) - $start;

		$inspection = self::inspectGeneratedChunks($level, $coords);
		return [
			"seconds" => $elapsed,
			"valid" => $inspection[0],
			"hash" => $inspection[1],
			"detail" => $inspection[2]
		];
	}

	private static function inspectGeneratedChunks(FunctionalPerformanceLevel $level, array $coords) : array{
		$hash = hash_init("sha256");
		$coordsOk = true;
		$bedrockOk = true;
		$stone = 0;
		$air = 0;
		$bytes = 0;

		foreach($coords as $coord){
			$chunk = $level->getChunk($coord[0], $coord[1]);
			if($chunk === null or $chunk->getX() !== $coord[0] or $chunk->getZ() !== $coord[1]){
				$coordsOk = false;
				continue;
			}

			$blocks = $chunk->dumpBlocks();
			$bytes += strlen($blocks);
			if(strlen($blocks) !== 32768){
				$coordsOk = false;
			}
			hash_update($hash, $coord[0] . ":" . $coord[1] . ":");
			hash_update($hash, $blocks);

			for($x = 0; $x < 16; ++$x){
				for($z = 0; $z < 16; ++$z){
					if($chunk->getBlockId($x, 0, $z) !== Block::BEDROCK){
						$bedrockOk = false;
					}
					for($y = 0; $y < 128; ++$y){
						$id = $chunk->getBlockId($x, $y, $z);
						if($id === Block::STONE){
							++$stone;
						}elseif($id === Block::AIR){
							++$air;
						}
					}
				}
			}
		}

		$hashValue = hash_final($hash);
		$valid = $coordsOk and $bedrockOk and $bytes === count($coords) * 32768 and $stone > 1000 and $air > 0;
		$detail = "coords=" . ($coordsOk ? "ok" : "bad")
			. " bedrockY0=" . ($bedrockOk ? "ok" : "bad")
			. " stone=" . $stone
			. " air=" . $air
			. " bytes=" . $bytes
			. " sha256=" . substr($hashValue, 0, 16);

		return [$valid, $hashValue, $detail];
	}

	/**
	 * @return array{0: string[], 1: string} [帧体列表, 带长度前缀的完整批包负载]
	 */
	private static function buildBatchWorkload() : array{
		$frames = [];
		$raw = "";
		for($i = 0; $i < self::BATCH_FRAME_COUNT; ++$i){
			$length = 256 + ($i % 128);
			$body = "";
			for($j = 0; $j < $length; ++$j){
				$body .= chr((($i * 53 + $j * 29) ^ ($j >> 2)) & 0xff);
			}
			$frames[] = $body;
			$raw .= pack("N", $length) . $body;
		}

		return [$frames, $raw];
	}

	private static function testBatchDecodeWorkload() : array{
		list($frames, $raw) = self::buildBatchWorkload();
		$expectedFrameHash = hash("sha256", implode("", $frames));
		$compressed = BatchCodec::compress($raw);
		$singleDecodeOk = BatchCodec::streamingDecompress($compressed, BatchCodec::MAX_PAYLOAD) === $raw;

		$start = microtime(true);
		$allRoundsOk = true;
		$roundHash = "";
		$totalFrames = 0;
		for($round = 0; $round < self::BATCH_ROUNDS; ++$round){
			$payload = BatchCodec::streamingDecompress($compressed, BatchCodec::MAX_PAYLOAD);
			if($payload !== $raw){
				$allRoundsOk = false;
				continue;
			}

			$index = 0;
			$roundOk = true;
			$hashContext = hash_init("sha256");
			BatchCodec::forEachFramed($payload, function($buffer) use (&$index, $frames, &$roundOk, $hashContext){
				if(!isset($frames[$index]) or $frames[$index] !== $buffer){
					$roundOk = false;
				}
				hash_update($hashContext, $buffer);
				++$index;
			});
			$currentHash = hash_final($hashContext);
			if(!$roundOk or $index !== count($frames)){
				$allRoundsOk = false;
			}
			if($round === 0){
				$roundHash = $currentHash;
			}elseif($roundHash !== $currentHash){
				$allRoundsOk = false;
			}
			$totalFrames += $index;
		}
		$elapsed = microtime(true) - $start;

		$pass = $singleDecodeOk
			and $allRoundsOk
			and $roundHash === $expectedFrameHash
			and $totalFrames === self::BATCH_ROUNDS * self::BATCH_FRAME_COUNT
			and $elapsed < self::BATCH_TIME_BOUND;
		$detail = self::BATCH_FRAME_COUNT . " frames, raw=" . strlen($raw) . "B, compressed=" . strlen($compressed) . "B"
			. ", " . self::BATCH_ROUNDS . " rounds/" . $totalFrames . " frames in " . sprintf("%.3f", $elapsed) . "s"
			. " (bound<" . sprintf("%.1f", self::BATCH_TIME_BOUND) . "s)"
			. ", order/content=" . ($allRoundsOk ? "ok" : "bad")
			. ", sha256=" . substr($roundHash, 0, 16);

		return ["batch_decode_workload", $pass, $detail];
	}

	private static function testBatchErrorPaths() : array{
		$start = microtime(true);

		$oversizedRaw = str_repeat("\0", BatchCodec::MAX_PAYLOAD + 262144);
		$bomb = BatchCodec::compress($oversizedRaw);
		unset($oversizedRaw);
		$bombRejected = BatchCodec::streamingDecompress($bomb, BatchCodec::MAX_PAYLOAD) === false;

		$smallCompressed = BatchCodec::compress(str_repeat("x", 1024));
		$overMaxRejected = BatchCodec::streamingDecompress($smallCompressed, 512) === false;
		$truncatedRejected = BatchCodec::streamingDecompress(substr($smallCompressed, 0, 8), BatchCodec::MAX_PAYLOAD) === false;
		$emptyRejected = BatchCodec::streamingDecompress("", BatchCodec::MAX_PAYLOAD) === false;

		$malformed = [
			substr(pack("N", 10) . "abc", 0, 5),
			pack("N", 0) . "abc",
			pack("N", 10) . "abc",
			"abc"
		];
		$frameHits = 0;
		foreach($malformed as $payload){
			BatchCodec::forEachFramed($payload, function($buffer) use (&$frameHits){
				++$frameHits;
			});
		}

		$elapsed = microtime(true) - $start;
		$pass = $bombRejected
			and $overMaxRejected
			and $truncatedRejected
			and $emptyRejected
			and $frameHits === 0
			and $elapsed < self::BATCH_ERROR_TIME_BOUND;
		$detail = "bomb(MAX_PAYLOAD+256KB zeros) compressed=" . strlen($bomb) . "B rejected=" . ($bombRejected ? "yes" : "no")
			. ", overMax=" . ($overMaxRejected ? "yes" : "no")
			. ", truncated=" . ($truncatedRejected ? "yes" : "no")
			. ", empty=" . ($emptyRejected ? "yes" : "no")
			. ", malformedFrameHits=" . $frameHits
			. ", elapsed=" . sprintf("%.4f", $elapsed) . "s"
			. " (bound<" . sprintf("%.1f", self::BATCH_ERROR_TIME_BOUND) . "s)";

		return ["batch_error_paths_fast", $pass, $detail];
	}

	private static function buildMazeWalls() : array{
		$gaps = [4 => 2, 8 => 6, 12 => 10, 16 => 14, 20 => 18];
		$walls = [];
		for($x = 0; $x < 24; ++$x){
			for($z = 0; $z < 24; ++$z){
				foreach($gaps as $wallX => $gapStart){
					if($x === $wallX and ($z < $gapStart or $z > $gapStart + 2)){
						$walls[$x . ":" . $z] = true;
						break;
					}
				}
			}
		}

		return $walls;
	}

	private static function testPathfindingWorkload() : array{
		$walls = self::buildMazeWalls();
		$solid = function($x, $z) use ($walls){
			return isset($walls[$x . ":" . $z]);
		};
		$level = new FunctionalPerformancePathLevel($solid);
		$from = new Vector3(0.5, 64, 0.5);
		$to = new Vector3(23.5, 64, 23.5);

		$start = microtime(true);
		$firstPath = null;
		$firstSignature = "";
		$deterministic = true;
		for($round = 0; $round < self::PATH_ROUNDS; ++$round){
			$navigator = self::newPathNavigator($level);
			$path = self::findPath($navigator, $from, $to);
			if($round === 0){
				$firstPath = $path;
				$firstSignature = self::pathSignature($path);
			}elseif(self::pathSignature($path) !== $firstSignature){
				$deterministic = false;
			}
		}
		$elapsed = microtime(true) - $start;
		$validation = self::validateMazePath($level, $firstPath, $to);

		$pass = $validation[0]
			and $deterministic
			and $elapsed < self::PATH_TIME_BOUND;
		$detail = self::PATH_ROUNDS . " searches in " . sprintf("%.3f", $elapsed) . "s"
			. " (bound<" . sprintf("%.1f", self::PATH_TIME_BOUND) . "s)"
			. ", deterministic=" . ($deterministic ? "yes" : "no")
			. ", " . $validation[1]
			. ", path sha256=" . substr(hash("sha256", $firstSignature), 0, 16);

		return ["pathfinding_workload", $pass, $detail];
	}

	private static function testPathfindingEdgeCases() : array{
		$start = microtime(true);

		$flat = new FunctionalPerformancePathLevel(function($x, $z){
			return false;
		});
		$flatNavigator = self::newPathNavigator($flat);
		$sameStartGoal = self::findPath($flatNavigator, new Vector3(0.5, 64, 0.5), new Vector3(0.5, 64, 0.5));

		$blocked = new FunctionalPerformancePathLevel(function($x, $z){
			return $x === 5 and $z === 0;
		});
		$blockedNavigator = self::newPathNavigator($blocked);
		$blockedGoal = self::findPath($blockedNavigator, new Vector3(0.5, 64, 0.5), new Vector3(5.5, 64, 0.5));

		$elapsed = microtime(true) - $start;
		$pass = $sameStartGoal === null and $blockedGoal === null and $elapsed < self::PATH_EDGE_TIME_BOUND;
		$detail = "sameStartGoal=" . ($sameStartGoal === null ? "null" : "unexpected")
			. ", blockedGoal=" . ($blockedGoal === null ? "null" : "unexpected")
			. ", elapsed=" . sprintf("%.4f", $elapsed) . "s"
			. " (bound<" . sprintf("%.1f", self::PATH_EDGE_TIME_BOUND) . "s)";

		return ["pathfinding_edge_cases_fast", $pass, $detail];
	}

	private static function newPathNavigator(FunctionalPerformancePathLevel $level) : PathNavigate{
		$class = new \ReflectionClass(PathNavigate::class);
		$navigator = $class->newInstanceWithoutConstructor();

		$set = function($name, $value) use ($class, $navigator){
			$prop = $class->getProperty($name);
			$prop->setAccessible(true);
			$prop->setValue($navigator, $value);
		};

		$set("evaluator", new NodeEvaluator($level));
		$set("horizontalRange", 32);
		$set("verticalRange", 8);
		$set("maxIterations", 3000);
		$set("waterCost", 2.0);

		return $navigator;
	}

	private static function findPath(PathNavigate $navigator, Vector3 $from, Vector3 $to) : ?Path{
		$method = (new \ReflectionClass(PathNavigate::class))->getMethod("findPath");
		$method->setAccessible(true);
		/** @var Path|null $path */
		$path = $method->invoke($navigator, $from, $to, 1.8, 0.6);
		return $path;
	}

	private static function pathSignature(?Path $path) : string{
		if($path === null){
			return "null";
		}
		$parts = [];
		foreach($path->getPoints() as $point){
			$parts[] = $point->x . ":" . $point->y . ":" . $point->z;
		}
		return implode(";", $parts);
	}

	private static function validateMazePath(FunctionalPerformancePathLevel $level, ?Path $path, Vector3 $goal) : array{
		if($path === null){
			return [false, "path=null"];
		}
		$points = $path->getPoints();
		$count = count($points);
		if($count === 0){
			return [false, "points=0"];
		}

		$end = $path->getEndPoint();
		$endpointOk = $end !== null
			and self::near($end->x, $goal->x)
			and self::near($end->y, $goal->y)
			and self::near($end->z, $goal->z);

		$standable = true;
		$stepsOk = true;
		$maxStep = 0.0;
		$i = 0;
		foreach($points as $point){
			$bx = (int) floor($point->x);
			$by = (int) floor($point->y);
			$bz = (int) floor($point->z);
			if($by < 1
				or $level->getBlockIdAt($bx, $by - 1, $bz) === 0
				or $level->getBlockIdAt($bx, $by, $bz) !== 0
				or $level->getBlockIdAt($bx, $by + 1, $bz) !== 0){
				$standable = false;
			}
			if($i > 0){
				$prev = $points[$i - 1];
				$step = abs($point->x - $prev->x) + abs($point->y - $prev->y) + abs($point->z - $prev->z);
				$maxStep = max($maxStep, $step);
				if($step > 1.000001){
					$stepsOk = false;
				}
			}
			++$i;
		}

		$partial = $path->isPartial();
		$valid = $endpointOk
			and $standable
			and $stepsOk
			and !$partial
			and $count >= 24
			and $count <= 256;
		$detail = "points=" . $count
			. " endpoint=" . ($endpointOk ? "ok" : "bad")
			. " standable=" . ($standable ? "ok" : "bad")
			. " maxStep=" . sprintf("%.3f", $maxStep)
			. " partial=" . ($partial ? "yes" : "no");

		return [$valid, $detail];
	}

	private static function near($a, $b) : bool{
		return abs($a - $b) < 0.000001;
	}

	private static function decodeBatchOnce($compressed, $expectedRaw) : bool{
		$payload = BatchCodec::streamingDecompress($compressed, BatchCodec::MAX_PAYLOAD);
		if($payload !== $expectedRaw){
			return false;
		}
		$count = 0;
		BatchCodec::forEachFramed($payload, function($buffer) use (&$count){
			++$count;
		});

		return $count === self::BATCH_FRAME_COUNT;
	}

	private static function testBatchMemoryGuardrail() : array{
		list($frames, $raw) = self::buildBatchWorkload();
		unset($frames);
		$compressed = BatchCodec::compress($raw);

		// 预热一次，确保编解码器与相关类已加载，不计入基线与时间。
		self::decodeBatchOnce($compressed, $raw);
		gc_collect_cycles();
		$before = memory_get_usage();

		$start = microtime(true);
		$ok = true;
		for($i = 0; $i < self::MEMORY_BATCH_ITERATIONS; ++$i){
			if(!self::decodeBatchOnce($compressed, $raw)){
				$ok = false;
				break;
			}
		}
		$elapsed = microtime(true) - $start;
		gc_collect_cycles();
		$after = memory_get_usage();
		$delta = $after - $before;

		$pass = $ok
			and $elapsed < self::MEMORY_BATCH_TIME_BOUND
			and $delta < self::MEMORY_BATCH_DELTA_BOUND;
		$detail = self::MEMORY_BATCH_ITERATIONS . " decodes in " . sprintf("%.3f", $elapsed) . "s"
			. " (bound<" . sprintf("%.1f", self::MEMORY_BATCH_TIME_BOUND) . "s)"
			. ", ok=" . ($ok ? "yes" : "no")
			. ", memory delta=" . self::formatBytes($delta)
			. " (bound<" . self::formatBytes(self::MEMORY_BATCH_DELTA_BOUND) . ")";

		return ["memory_guardrail_batch_decode", $pass, $detail];
	}

	private static function testChunkMemoryGuardrail() : array{
		$seed = 1234;
		$coords = [[1, 0]];

		// 预热一次，确保生成器/图层静态缓存已建立。
		self::runChunkWorkload(Gorigional::class, $seed, $coords);
		gc_collect_cycles();
		$before = memory_get_usage();

		$start = microtime(true);
		$hashes = [];
		for($i = 0; $i < self::MEMORY_CHUNK_ITERATIONS; ++$i){
			$result = self::runChunkWorkload(Gorigional::class, $seed, $coords);
			$hashes[] = $result["hash"];
		}
		$elapsed = microtime(true) - $start;
		$consistent = count($hashes) === self::MEMORY_CHUNK_ITERATIONS
			and count(array_unique($hashes)) === 1;
		unset($result, $hashes);
		gc_collect_cycles();
		$after = memory_get_usage();
		$delta = $after - $before;

		$pass = $consistent
			and $elapsed < self::MEMORY_CHUNK_TIME_BOUND
			and $delta < self::MEMORY_CHUNK_DELTA_BOUND;
		$detail = self::MEMORY_CHUNK_ITERATIONS . " Gorigional generations in " . sprintf("%.3f", $elapsed) . "s"
			. " (bound<" . sprintf("%.1f", self::MEMORY_CHUNK_TIME_BOUND) . "s)"
			. ", consistent=" . ($consistent ? "yes" : "no")
			. ", memory delta=" . self::formatBytes($delta)
			. " (bound<" . self::formatBytes(self::MEMORY_CHUNK_DELTA_BOUND) . ")";

		return ["memory_guardrail_chunk_generation", $pass, $detail];
	}

	private static function formatBytes($bytes) : string{
		if($bytes >= 1048576 or $bytes <= -1048576){
			return sprintf("%.2fMB", $bytes / 1048576);
		}
		if($bytes >= 1024 or $bytes <= -1024){
			return sprintf("%.1fKB", $bytes / 1024);
		}
		return $bytes . "B";
	}
}
