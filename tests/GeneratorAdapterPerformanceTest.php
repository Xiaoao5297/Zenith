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
 * ChunkManagerAdapter 的差分与工作量测试（不启动服务端）。
 *
 * 覆盖：
 *  - 3×3 区块缓存：同一轮装饰内重复访问不再反复 ChunkManager::getChunk()；
 *  - 缓存有界（最多 9 个），不缓存 null，缺少的区块随后出现时仍能被查到；
 *  - clearChunkCache() 后旧缓存释放，持久 GeneratorWorld 在任务前后清空；
 *  - getTopSolidOrLiquidBlock 用整列字节串代替逐格 getBlockId，结果逐列一致；
 *  - 短列/非字符串 getBlockIdColumn 回退到逐格查询，保留旧语义；
 *  - 256 字节完整列按旧世界 y=0..127 扫描；
 *  - y<0 / y>=128、y0 顶层、空气列、跨区块、负坐标和动态 setBlock 语义；
 *  - 用 Gorigional 真实地形跑同一入口差分，输出不受优化影响。
 */

use pocketmine\block\Block;
use pocketmine\level\ChunkManager;
use pocketmine\level\format\generic\BaseFullChunk;
use pocketmine\level\generator\gorigional\Gorigional;
use pocketmine\level\generator\gorigional\object\ChunkManagerAdapter;
use pocketmine\level\generator\gorigional\structure\GeneratorWorld;
use pocketmine\utils\Random;

$srcDir = dirname(__DIR__) . "/src/pocketmine";
spl_autoload_register(function($class) use ($srcDir){
	if(strpos($class, "pocketmine\\") !== 0){
		return;
	}
	$path = $srcDir . "/" . str_replace("\\", "/", substr($class, 10)) . ".php";
	if(is_file($path)){
		require_once $path;
	}
});

class GeneratorAdapterPerfTestChunk extends BaseFullChunk{
	/** @var bool */
	private $populated = false;
	/** @var bool */
	private $generated = false;

	/** @var int */
	public $getBlockIdCalls = 0;
	/** @var int */
	public $getBlockIdColumnCalls = 0;
	/** @var string string|short|nonstring */
	public $columnMode = "string";
	/** @var int */
	public $shortColumnLength = 128;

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

	public function resetCounters(){
		$this->getBlockIdCalls = 0;
		$this->getBlockIdColumnCalls = 0;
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
		$this->getBlockIdCalls++;
		$i = $this->index($x, $y, $z);
		return isset($this->blocks[$i]) ? ord($this->blocks[$i]) : 0;
	}

	public function truncateBlocks($length){
		$this->blocks = substr($this->blocks, 0, $length);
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
		$this->getBlockIdColumnCalls++;
		if($this->columnMode === "nonstring"){
			return null;
		}
		$offset = ($x << 11) + ($z << 7);
		if($this->columnMode === "long"){
			return substr($this->blocks, $offset, 128) . str_repeat("\xff", 128);
		}
		$length = $this->columnMode === "short" ? $this->shortColumnLength : 128;
		return substr($this->blocks, $offset, $length);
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
		return new GeneratorAdapterPerfTestChunk($chunkX, $chunkZ);
	}
}

class GeneratorAdapterPerfTestManager implements ChunkManager{
	/** @var int */
	private $seed;
	/** @var GeneratorAdapterPerfTestChunk[] */
	public $chunks = [];
	/** @var int */
	public $lookups = 0;
	/** @var bool */
	public $autoCreate = false;

	public function __construct($seed = 1234, $autoCreate = false){
		$this->seed = $seed;
		$this->autoCreate = $autoCreate;
	}

	public function getSeed(){
		return $this->seed;
	}

	public function getChunk(int $chunkX, int $chunkZ){
		$this->lookups++;
		$key = $chunkX . ":" . $chunkZ;
		if(!isset($this->chunks[$key])){
			if(!$this->autoCreate){
				return null;
			}
			$this->chunks[$key] = new GeneratorAdapterPerfTestChunk($chunkX, $chunkZ);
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
		$chunk = $this->getChunk($x >> 4, $z >> 4);
		return $chunk === null ? 0 : $chunk->getBlockId($x & 15, $y, $z & 15);
	}

	public function setBlockIdAt(int $x, int $y, int $z, int $id){
		$chunk = $this->getChunk($x >> 4, $z >> 4);
		if($chunk !== null){
			$chunk->setBlockId($x & 15, $y, $z & 15, $id);
		}
	}

	public function getBlockDataAt(int $x, int $y, int $z) : int{
		$chunk = $this->getChunk($x >> 4, $z >> 4);
		return $chunk === null ? 0 : $chunk->getBlockData($x & 15, $y, $z & 15);
	}

	public function setBlockDataAt(int $x, int $y, int $z, int $data){
		$chunk = $this->getChunk($x >> 4, $z >> 4);
		if($chunk !== null){
			$chunk->setBlockData($x & 15, $y, $z & 15, $data);
		}
	}

	public function getBlockLightAt($x, $y, $z){
		$chunk = $this->getChunk($x >> 4, $z >> 4);
		return $chunk === null ? 0 : $chunk->getBlockLight($x & 15, $y, $z & 15);
	}

	public function setBlockLightAt($x, $y, $z, $level){
		$chunk = $this->getChunk($x >> 4, $z >> 4);
		if($chunk !== null){
			$chunk->setBlockLight($x & 15, $y, $z & 15, $level);
		}
	}

	public function updateBlockLight($x, $y, $z){
	}
}

class GeneratorAdapterPerformanceTest{
	/**
	 * 优化前的逐格扫描，作为 getTopSolidOrLiquidBlock 的参照实现。
	 */
	private static function legacyTop(GeneratorAdapterPerfTestChunk $chunk, $lx, $lz){
		for($y = 127; $y >= 0; $y--){
			if($chunk->getBlockId($lx, $y, $lz) !== 0){
				return $y;
			}
		}

		return 0;
	}

	private static function clearColumn(GeneratorAdapterPerfTestChunk $chunk, $lx, $lz){
		for($y = 0; $y < 128; $y++){
			$chunk->setBlockId($lx, $y, $lz, 0);
		}
	}

	private static function fillColumn(GeneratorAdapterPerfTestChunk $chunk, $lx, $lz, $fromY, $toY, $id){
		for($y = $fromY; $y <= $toY; $y++){
			$chunk->setBlockId($lx, $y, $lz, $id);
		}
	}

	/**
	 * 合成 3×3 测试地形：高度变化、空气列、水列、整列实心、y0 顶层。
	 */
	private static function buildSyntheticChunk($cx, $cz){
		$chunk = new GeneratorAdapterPerfTestChunk($cx, $cz);
		for($lx = 0; $lx < 16; $lx++){
			for($lz = 0; $lz < 16; $lz++){
				$k = ($cx * 131 + $cz * 197 + $lx * 17 + $lz * 31);
				if($k < 0){
					$k = -$k;
				}
				$top = 30 + ($k % 80);
				if(($k % 13) === 0){
					continue;
				}
				if(($k % 23) === 0){
					$top = 127;
				}
				self::fillColumn($chunk, $lx, $lz, 0, $top, Block::STONE);
				if($top < 63 && ($k % 5) !== 0){
					self::fillColumn($chunk, $lx, $lz, $top + 1, 63, Block::STILL_WATER);
				}
			}
		}

		// 固定边界样例，便于复现 y0 / 空列 / 水柱 / 满列。
		self::clearColumn($chunk, 0, 0);
		$chunk->setBlockId(0, 0, 0, Block::BEDROCK);
		self::clearColumn($chunk, 1, 0);
		self::clearColumn($chunk, 2, 0);
		$chunk->setBlockId(2, 63, 0, Block::STILL_WATER);
		self::clearColumn($chunk, 3, 0);
		self::fillColumn($chunk, 3, 0, 0, 127, Block::STONE);
		self::clearColumn($chunk, 4, 0);
		self::fillColumn($chunk, 4, 0, 0, 70, Block::STONE);

		return $chunk;
	}

	public static function run() : array{
		$out = [];

		// --- 跨区块 / 负坐标 / 边界差分 ---
		$manager = new GeneratorAdapterPerfTestManager();
		for($cx = -1; $cx <= 1; $cx++){
			for($cz = -1; $cz <= 1; $cz++){
				$manager->setChunk($cx, $cz, self::buildSyntheticChunk($cx, $cz));
			}
		}
		$adapter = new ChunkManagerAdapter($manager, true);
		$checked = 0;
		$mismatch = "";
		for($cx = -1; $cx <= 1; $cx++){
			for($cz = -1; $cz <= 1; $cz++){
				$chunk = $manager->getChunk($cx, $cz);
				for($lx = 0; $lx < 16; $lx++){
					for($lz = 0; $lz < 16; $lz++){
						$expected = self::legacyTop($chunk, $lx, $lz);
						$actual = $adapter->getTopSolidOrLiquidBlock($cx * 16 + $lx, $cz * 16 + $lz);
						if($actual !== $expected && $mismatch === ""){
							$mismatch = "($cx,$cz,$lx,$lz) expected=$expected actual=$actual";
						}
						$checked++;
					}
				}
			}
		}
		$out[] = ["top_solid_matches_legacy_across_chunks", $mismatch === "", $mismatch === "" ? $checked . " columns" : $mismatch];

		// --- 工作量证据：整列查询替代逐格 getBlockId ---
		$workManager = new GeneratorAdapterPerfTestManager();
		$workChunk = self::buildSyntheticChunk(0, 0);
		$workManager->setChunk(0, 0, $workChunk);
		$workAdapter = new ChunkManagerAdapter($workManager, true);
		$workChunk->resetCounters();
		$workAdapter->getTopSolidOrLiquidBlock(16 * 0 + 3, 16 * 0 + 0); // 满列，历史上要扫 128 次
		$workAdapter->getTopSolidOrLiquidBlock(16 * 0 + 1, 16 * 0 + 0); // 空列，同样要扫 128 次
		$out[] = [
			"top_solid_uses_column_scan",
			$workChunk->getBlockIdCalls === 0 && $workChunk->getBlockIdColumnCalls === 2,
			"getBlockId=" . $workChunk->getBlockIdCalls . " getBlockIdColumn=" . $workChunk->getBlockIdColumnCalls . " (legacy would be up to 256 getBlockId)"
		];

		// --- 动态写入立即可见 ---
		$dynManager = new GeneratorAdapterPerfTestManager();
		$dynChunk = self::buildSyntheticChunk(0, 0);
		$dynManager->setChunk(0, 0, $dynChunk);
		$dynAdapter = new ChunkManagerAdapter($dynManager, true);
		$wx = 16 * 0 + 4;
		$wz = 16 * 0 + 0;
		$before = $dynAdapter->getTopSolidOrLiquidBlock($wx, $wz);
		$dynAdapter->setBlock($wx, 100, $wz, Block::STONE, 0);
		$raised = $dynAdapter->getTopSolidOrLiquidBlock($wx, $wz);
		$dynAdapter->setBlock($wx, 100, $wz, Block::AIR, 0);
		$restored = $dynAdapter->getTopSolidOrLiquidBlock($wx, $wz);
		$dynAdapter->setBlock($wx, -1, $wz, Block::STONE, 0);
		$dynAdapter->setBlock($wx, 128, $wz, Block::STONE, 0);
		$outOfRange = $dynAdapter->getBlockId($wx, 128, $wz) === 0 && $dynAdapter->getBlockId($wx, -1, $wz) === 0;
		$out[] = [
			"top_solid_dynamic_writes",
			$before === 70 && $raised === 100 && $restored === 70 && $outOfRange,
			"before=$before raised=$raised restored=$restored y_bounds=" . ($outOfRange ? "ok" : "bad")
		];

		// --- 缺块：返回 0，且 null 不进入多区块缓存 ---
		$missManager = new GeneratorAdapterPerfTestManager();
		$missAdapter = new ChunkManagerAdapter($missManager, true);
		$miss1 = $missAdapter->getBlockId(0, 10, 0);
		$miss2 = $missAdapter->getTopSolidOrLiquidBlock(0, 0);
		$missAdapter->getBlockId(5 * 16, 10, 0); // 切到另一个缺失区块
		$lateChunk = new GeneratorAdapterPerfTestChunk(0, 0);
		$lateChunk->setBlockId(0, 10, 0, Block::STONE);
		$missManager->setChunk(0, 0, $lateChunk);
		$late = $missAdapter->getBlockId(0, 10, 0);
		$out[] = [
			"missing_chunk_not_cached_as_null",
			$miss1 === 0 && $miss2 === 0 && $late === Block::STONE,
			"missing=$miss1 top=$miss2 late=$late"
		];

		// --- clearChunkCache() 释放旧对象并让下一次访问重新查询 ---
		$clearManager = new GeneratorAdapterPerfTestManager();
		$oldChunk = new GeneratorAdapterPerfTestChunk(0, 0);
		$oldChunk->setBlockId(0, 5, 0, 11);
		$clearManager->setChunk(0, 0, $oldChunk);
		$clearAdapter = new ChunkManagerAdapter($clearManager, true);
		$oldValue = $clearAdapter->getBlockId(0, 5, 0);
		$newChunk = new GeneratorAdapterPerfTestChunk(0, 0);
		$newChunk->setBlockId(0, 5, 0, 22);
		$clearManager->setChunk(0, 0, $newChunk);
		$lookupsBeforeClear = $clearManager->lookups;
		$clearAdapter->clearChunkCache();
		$clearCacheProp = new ReflectionProperty(ChunkManagerAdapter::class, "chunkCache");
		$clearCacheProp->setAccessible(true);
		$clearLastProp = new ReflectionProperty(ChunkManagerAdapter::class, "lastChunk");
		$clearLastProp->setAccessible(true);
		$released = count($clearCacheProp->getValue($clearAdapter)) === 0 && $clearLastProp->getValue($clearAdapter) === null;
		$newValue = $clearAdapter->getBlockId(0, 5, 0);
		$out[] = [
			"chunk_cache_clear_releases",
			$oldValue === 11 && $newValue === 22 && $released && $clearManager->lookups === $lookupsBeforeClear + 1,
			"old=$oldValue new=$newValue released=" . ($released ? "yes" : "no")
		];

		// --- 短存储回归：列短于 128 时退回逐格查询，结果仍与旧实现一致 ---
		$shortManager = new GeneratorAdapterPerfTestManager();
		$shortChunk = new GeneratorAdapterPerfTestChunk(0, 0);
		$shortChunk->setBlockId(0, 50, 0, Block::STONE);
		$shortChunk->truncateBlocks(100); // 实际存储短于 128
		$shortChunk->columnMode = "short";
		$shortChunk->shortColumnLength = 100;
		$shortManager->setChunk(0, 0, $shortChunk);
		$shortAdapter = new ChunkManagerAdapter($shortManager, true);
		$shortExpected = self::legacyTop($shortChunk, 0, 0);
		$shortChunk->resetCounters();
		$shortActual = $shortAdapter->getTopSolidOrLiquidBlock(0, 0);
		$out[] = [
			"top_solid_short_storage_matches_legacy",
			$shortExpected === 50 && $shortActual === $shortExpected && $shortChunk->getBlockIdCalls > 0,
			"truncated=100 expected=$shortExpected actual=$shortActual block=" . $shortChunk->getBlockIdCalls
		];

		// --- 短列高位回归：接口不保证短列缺失的高位是空气 ---
		$highManager = new GeneratorAdapterPerfTestManager();
		$highChunk = new GeneratorAdapterPerfTestChunk(0, 0);
		$highChunk->setBlockId(0, 120, 0, Block::STONE);
		$highChunk->columnMode = "short";
		$highChunk->shortColumnLength = 8; // 只报告 y=0..7，但 y=120 仍有方块
		$highManager->setChunk(0, 0, $highChunk);
		$highAdapter = new ChunkManagerAdapter($highManager, true);
		$highExpected = self::legacyTop($highChunk, 0, 0);
		$highChunk->resetCounters();
		$highActual = $highAdapter->getTopSolidOrLiquidBlock(0, 0);
		$out[] = [
			"top_solid_short_column_falls_back_for_high_block",
			$highExpected === 120 && $highActual === 120 && $highChunk->getBlockIdCalls > 0,
			"expected=$highExpected actual=$highActual block=" . $highChunk->getBlockIdCalls
		];

		// --- 256 字节完整列：只认旧世界 y=0..127 ---
		$longManager = new GeneratorAdapterPerfTestManager();
		$longChunk = new GeneratorAdapterPerfTestChunk(0, 0);
		self::fillColumn($longChunk, 0, 0, 0, 70, Block::STONE);
		$longChunk->columnMode = "long"; // 128..255 全是 0xff
		$longManager->setChunk(0, 0, $longChunk);
		$longAdapter = new ChunkManagerAdapter($longManager, true);
		$longExpected = self::legacyTop($longChunk, 0, 0);
		$longChunk->resetCounters();
		$longActual = $longAdapter->getTopSolidOrLiquidBlock(0, 0);
		$out[] = [
			"top_solid_256_byte_column_caps_at_127",
			$longExpected === 70 && $longActual === 70 && $longChunk->getBlockIdCalls === 0 && $longChunk->getBlockIdColumnCalls === 1,
			"expected=$longExpected actual=$longActual block=" . $longChunk->getBlockIdCalls . " column=" . $longChunk->getBlockIdColumnCalls
		];

		// --- 非字符串列回归：退回逐格 getBlockId，保持旧实现语义 ---
		$nonStringManager = new GeneratorAdapterPerfTestManager();
		$nonStringChunk = new GeneratorAdapterPerfTestChunk(0, 0);
		self::fillColumn($nonStringChunk, 0, 0, 0, 70, Block::STONE);
		$nonStringChunk->columnMode = "nonstring";
		$nonStringManager->setChunk(0, 0, $nonStringChunk);
		$nonStringAdapter = new ChunkManagerAdapter($nonStringManager, true);
		$nonStringExpected = self::legacyTop($nonStringChunk, 0, 0);
		$nonStringChunk->resetCounters();
		$nonStringActual = $nonStringAdapter->getTopSolidOrLiquidBlock(0, 0);
		$out[] = [
			"top_solid_nonstring_column_fallback",
			$nonStringExpected === 70 && $nonStringActual === 70 && $nonStringChunk->getBlockIdColumnCalls === 1 && $nonStringChunk->getBlockIdCalls > 0,
			"expected=$nonStringExpected actual=$nonStringActual column=" . $nonStringChunk->getBlockIdColumnCalls . " block=" . $nonStringChunk->getBlockIdCalls
		];

		// --- 3×3 缓存：第二轮遍历 0 次新增 getChunk ---
		$cacheManager = new GeneratorAdapterPerfTestManager();
		$expectedIDs = [];
		$idx = 0;
		for($cx = -1; $cx <= 1; $cx++){
			for($cz = -1; $cz <= 1; $cz++){
				$chunk = self::buildSyntheticChunk($cx, $cz);
				$id = 40 + $idx;
				$chunk->setBlockId(0, 5, 0, $id);
				$expectedIDs[$cx . ":" . $cz] = $id;
				$cacheManager->setChunk($cx, $cz, $chunk);
				$idx++;
			}
		}
		$cacheAdapter = new ChunkManagerAdapter($cacheManager, true);
		$firstOK = true;
		for($cx = -1; $cx <= 1; $cx++){
			for($cz = -1; $cz <= 1; $cz++){
				if($cacheAdapter->getBlockId($cx * 16, 5, $cz * 16) !== $expectedIDs[$cx . ":" . $cz]){
					$firstOK = false;
				}
			}
		}
		$afterFirst = $cacheManager->lookups;
		for($cx = -1; $cx <= 1; $cx++){
			for($cz = -1; $cz <= 1; $cz++){
				if($cacheAdapter->getBlockId($cx * 16, 5, $cz * 16) !== $expectedIDs[$cx . ":" . $cz]){
					$firstOK = false;
				}
			}
		}
		$afterSecond = $cacheManager->lookups;
		$out[] = [
			"chunk_cache_3x3_reuses_lookups",
			$firstOK && $afterFirst === 9 && $afterSecond === 9,
			"first_pass=$afterFirst second_pass=$afterSecond (single-entry cache would be 18)"
		];

		// --- 持久 adapter 保持旧的单区块行为（不默认启用 9 项缓存） ---
		$singleManager = new GeneratorAdapterPerfTestManager();
		for($cx = -1; $cx <= 1; $cx++){
			for($cz = -1; $cz <= 1; $cz++){
				$singleManager->setChunk($cx, $cz, self::buildSyntheticChunk($cx, $cz));
			}
		}
		$singleAdapter = new ChunkManagerAdapter($singleManager);
		for($pass = 0; $pass < 2; $pass++){
			for($cx = -1; $cx <= 1; $cx++){
				for($cz = -1; $cz <= 1; $cz++){
					$singleAdapter->getBlockId($cx * 16, 0, $cz * 16);
				}
			}
		}
		$singleCacheProp = new ReflectionProperty(ChunkManagerAdapter::class, "chunkCache");
		$singleCacheProp->setAccessible(true);
		$singleCacheSize = count($singleCacheProp->getValue($singleAdapter));
		$out[] = [
			"chunk_cache_single_mode_keeps_legacy_behavior",
			$singleManager->lookups === 18 && $singleCacheSize === 0,
			"lookups=" . $singleManager->lookups . " (two passes of 9 chunk switches) cache=$singleCacheSize"
		];

		// --- 有界缓存：超过 9 个区块后淘汰并重新查询 ---
		$boundManager = new GeneratorAdapterPerfTestManager();
		for($cx = 0; $cx < 10; $cx++){
			$boundManager->setChunk($cx, 20, self::buildSyntheticChunk($cx, 20));
		}
		$boundAdapter = new ChunkManagerAdapter($boundManager, true);
		for($cx = 0; $cx < 10; $cx++){
			$boundAdapter->getBlockId($cx * 16, 0, 20 * 16);
		}
		$afterTen = $boundManager->lookups;
		$boundAdapter->getBlockId(0, 0, 20 * 16); // 最早的 (-1) 应已被淘汰
		$afterEvictedAgain = $boundManager->lookups;
		$boundAdapter->getBlockId(9 * 16, 0, 20 * 16); // 最后访问的区块仍在缓存（但 last 是 chunk 0）
		$afterCachedLast = $boundManager->lookups;

		$cacheProp = new ReflectionProperty(ChunkManagerAdapter::class, "chunkCache");
		$cacheProp->setAccessible(true);
		$keyProp = new ReflectionProperty(ChunkManagerAdapter::class, "chunkCacheKeys");
		$keyProp->setAccessible(true);
		$cacheSize = count($cacheProp->getValue($boundAdapter));
		$keySize = count($keyProp->getValue($boundAdapter));
		$out[] = [
			"chunk_cache_bounded",
			$afterTen === 10 && $afterEvictedAgain === 11 && $afterCachedLast === 11 && $cacheSize <= 9 && $keySize <= 9,
			"lookups=$afterTen->$afterEvictedAgain->$afterCachedLast cache=$cacheSize keys=$keySize"
		];

		// --- 真实地形：Gorigional 生成后同一入口差分 ---
		$realManager = new GeneratorAdapterPerfTestManager(1234, true);
		$generator = new Gorigional([]);
		$generator->init($realManager, new Random(1234));
		$realCoordinates = [[0, 0], [-1, 0]];
		foreach($realCoordinates as $coords){
			$generator->generateChunk($coords[0], $coords[1]);
		}
		$realAdapter = new ChunkManagerAdapter($realManager, true);
		$realChecked = 0;
		$realMismatch = "";
		$blockMismatch = "";
		foreach($realCoordinates as $coords){
			$cx = $coords[0];
			$cz = $coords[1];
			$chunk = $realManager->getChunk($cx, $cz);
			for($lx = 0; $lx < 16; $lx++){
				for($lz = 0; $lz < 16; $lz++){
					$expected = self::legacyTop($chunk, $lx, $lz);
					$actual = $realAdapter->getTopSolidOrLiquidBlock($cx * 16 + $lx, $cz * 16 + $lz);
					if($actual !== $expected && $realMismatch === ""){
						$realMismatch = "top ($cx,$cz,$lx,$lz) expected=$expected actual=$actual";
					}
					$realChecked++;
				}
			}
			foreach([0, 1, 30, 63, 100, 127] as $y){
				for($lx = 0; $lx < 16; $lx++){
					for($lz = 0; $lz < 16; $lz++){
						$expected = $chunk->getBlockId($lx, $y, $lz);
						$actual = $realAdapter->getBlockId($cx * 16 + $lx, $y, $cz * 16 + $lz);
						if($actual !== $expected && $blockMismatch === ""){
							$blockMismatch = "block ($cx,$cz,$lx,$y,$lz) expected=$expected actual=$actual";
						}
					}
				}
			}
		}
		$out[] = [
			"real_terrain_differential",
			$realMismatch === "" && $blockMismatch === "",
			$realMismatch === "" && $blockMismatch === "" ? $realChecked . " columns x " . count($realCoordinates) . " chunks" : ($realMismatch . " " . $blockMismatch)
		];

		// --- 持久 GeneratorWorld 的 adapter 在 populate 结束后不保留旧区块 ---
		$generator->populateChunk(0, 0);
		$worldProp = new ReflectionProperty(Gorigional::class, "world");
		$worldProp->setAccessible(true);
		$world = $worldProp->getValue($generator);
		$worldBlocksProp = new ReflectionProperty(GeneratorWorld::class, "blocks");
		$worldBlocksProp->setAccessible(true);
		$worldAdapter = $worldBlocksProp->getValue($world);
		$persistentCacheProp = new ReflectionProperty(ChunkManagerAdapter::class, "chunkCache");
		$persistentCacheProp->setAccessible(true);
		$persistentLastProp = new ReflectionProperty(ChunkManagerAdapter::class, "lastChunk");
		$persistentLastProp->setAccessible(true);
		$persistentCache = $persistentCacheProp->getValue($worldAdapter);
		$persistentLast = $persistentLastProp->getValue($worldAdapter);
		$out[] = [
			"persistent_world_cache_cleared",
			count($persistentCache) === 0 && $persistentLast === null,
			"cache=" . count($persistentCache) . " last=" . ($persistentLast === null ? "null" : get_class($persistentLast))
		];

		return $out;
	}
}
