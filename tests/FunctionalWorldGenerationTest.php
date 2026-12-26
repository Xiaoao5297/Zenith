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
 * 核心世界生成功能测试（不启动服务端）。
 *
 * 使用真实的 Generator::init() + generateChunk() 验证内置生成器的功能契约：
 *  - 生成器注册表与未知名称回退；
 *  - Flat 默认层序、生物群系与出生点；
 *  - Void 单方块与生物群系；
 *  - Normal 基岩层、海平面、水体、生物群系颜色、确定性与种子差异；
 *  - Nether 上下基岩、岩浆高度、光照与种子差异；
 *  - Skyworld 主岛地表/基岩、远方空区块与确定性；
 *  - Ender 末地石、中心与远方差异、确定性；
 *  - Gorigional 基岩、洞穴、地表起伏与确定性。
 *
 * 用最小 ChunkManager + BaseFullChunk 替身充当运行环境，不触发 populateChunk。
 */

use pocketmine\block\Block;
use pocketmine\item\Item;
use pocketmine\level\ChunkManager;
use pocketmine\level\format\generic\BaseFullChunk;
use pocketmine\level\generator\biome\Biome;
use pocketmine\level\generator\ender\Ender;
use pocketmine\level\generator\Flat;
use pocketmine\level\generator\Generator;
use pocketmine\level\generator\gorigional\Gorigional;
use pocketmine\level\generator\hell\Nether;
use pocketmine\level\generator\normal\Normal;
use pocketmine\level\generator\skyworld\Skyworld;
use pocketmine\level\generator\VoidGS;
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

class FunctionalWorldTestChunk extends BaseFullChunk{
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
		return new FunctionalWorldTestChunk($chunkX, $chunkZ);
	}

	/** 导出整块方块 ID，便于比较两次生成结果 */
	public function dumpBlocks(){
		return $this->blocks;
	}

	/** 导出整块方块光，便于比较两次生成结果 */
	public function dumpBlockLight(){
		return $this->blockLight;
	}
}

class FunctionalWorldTestLevel implements ChunkManager{
	/** @var int */
	private $seed;
	/** @var FunctionalWorldTestChunk[] */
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
			$this->chunks[$key] = new FunctionalWorldTestChunk($chunkX, $chunkZ);
		}

		return $this->chunks[$key];
	}

	public function setChunk(int $chunkX, int $chunkZ, \pocketmine\level\format\FullChunk $chunk = null){
		$this->chunks[$chunkX . ":" . $chunkZ] = $chunk;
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
		$x = (int) $x;
		$y = (int) $y;
		$z = (int) $z;
		if($y < 0 or $y >= 128){
			return 0;
		}
		$chunk = $this->getChunk($x >> 4, $z >> 4);
		return $chunk->getBlockLight($x & 15, $y, $z & 15);
	}

	public function setBlockLightAt($x, $y, $z, $level){
		$x = (int) $x;
		$y = (int) $y;
		$z = (int) $z;
		if($y < 0 or $y >= 128){
			return;
		}
		$chunk = $this->getChunk($x >> 4, $z >> 4);
		$chunk->setBlockLight($x & 15, $y, $z & 15, (int) $level);
	}

	public function updateBlockLight($x, $y, $z){
	}
}

class FunctionalWorldGenerationTest{
	/** @var bool */
	private static $bootstrapped = false;

	public static function run() : array{
		self::bootstrap();

		return array_merge(
			self::testGeneratorRegistry(),
			self::testFlat(),
			self::testVoid(),
			self::testNormal(),
			self::testNether(),
			self::testSkyworld(),
			self::testEnder(),
			self::testGorigional()
		);
	}

	private static function bootstrap(){
		if(self::$bootstrapped){
			return;
		}
		self::$bootstrapped = true;

		Block::init();
		Item::init();
		Biome::init();
	}

	private static function testGeneratorRegistry() : array{
		$results = [];

		$builtins = [
			"flat" => Flat::class,
			"normal" => Normal::class,
			"default" => Normal::class,
			"hell" => Nether::class,
			"nether" => Nether::class,
			"void" => VoidGS::class,
			"gorigional" => Gorigional::class,
			"ender" => Ender::class,
			"skyworld" => Skyworld::class,
		];

		foreach($builtins as $name => $class){
			// 已注册时 addGenerator 返回 false，这里按 Server 启动流程幂等注册即可。
			Generator::addGenerator($class, $name);
		}

		foreach($builtins as $name => $class){
			$actual = Generator::getGenerator($name);
			$results[] = ["registry_" . $name, $actual === $class, "expected " . $class . ", got " . $actual];
		}

		$unknown = Generator::getGenerator("definitely_unknown_generator");
		$results[] = ["registry_unknown_falls_back_to_normal", $unknown === Normal::class, "got " . $unknown];

		$upper = Generator::getGenerator("FLAT");
		$results[] = ["registry_case_insensitive", $upper === Flat::class, "FLAT -> " . $upper];

		$list = Generator::getGeneratorList();
		$missing = array_diff(array_keys($builtins), $list);
		$results[] = [
			"registry_list_contains_builtins",
			count($missing) === 0,
			count($missing) === 0 ? count($list) . " generators" : "missing: " . implode(",", $missing)
		];

		return $results;
	}

	private static function testFlat() : array{
		$results = [];
		$seed = 1001;
		$level = new FunctionalWorldTestLevel($seed);
		$generator = new Flat([]);
		$generator->init($level, new Random($seed));

		$coords = [[0, 0], [1, 0], [-1, 1]];
		foreach($coords as $coord){
			$generator->generateChunk($coord[0], $coord[1]);
		}

		$expectedLayers = [
			0 => Block::BEDROCK,
			1 => Block::DIRT,
			2 => Block::DIRT,
			3 => Block::GRASS,
		];
		$biomeColor = Biome::getBiome(Biome::PLAINS)->getColor();
		$expectedR = ($biomeColor >> 16) & 0xff;
		$expectedG = ($biomeColor >> 8) & 0xff;
		$expectedB = $biomeColor & 0xff;

		$layersOk = true;
		$biomeOk = true;
		$coordsOk = true;
		foreach($coords as $coord){
			$chunk = $level->getChunk($coord[0], $coord[1]);
			if($chunk === null or $chunk->getX() !== $coord[0] or $chunk->getZ() !== $coord[1]){
				$coordsOk = false;
				continue;
			}

			for($x = 0; $x < 16; ++$x){
				for($z = 0; $z < 16; ++$z){
					if($chunk->getBiomeId($x, $z) !== Biome::PLAINS){
						$biomeOk = false;
					}
					$color = $chunk->getBiomeColor($x, $z);
					if($color[0] !== $expectedR or $color[1] !== $expectedG or $color[2] !== $expectedB){
						$biomeOk = false;
					}

					for($y = 0; $y < 128; ++$y){
						$expected = isset($expectedLayers[$y]) ? $expectedLayers[$y] : Block::AIR;
						if($chunk->getBlockId($x, $y, $z) !== $expected){
							$layersOk = false;
						}
					}
				}
			}
		}

		$spawn = $generator->getSpawn();
		$origin = $level->getChunk(0, 0);
		$firstAirY = -1;
		for($y = 0; $y < 128; ++$y){
			if($origin->getBlockId(0, $y, 0) === Block::AIR){
				$firstAirY = $y;
				break;
			}
		}

		$results[] = [
			"flat_default_layers",
			$layersOk,
			"y0=bedrock, y1-2=dirt, y3=grass, y>=4=air across " . count($coords) . " chunks"
		];
		$results[] = [
			"flat_biome_and_color",
			$biomeOk,
			"biome=" . Biome::PLAINS . ", color=" . $expectedR . "/" . $expectedG . "/" . $expectedB
		];
		$results[] = [
			"flat_chunk_coords",
			$coordsOk,
			"X/Z set for " . count($coords) . " chunk coords"
		];
		$results[] = [
			"flat_spawn_floor_level",
			$firstAirY === 4 and (int) $spawn->y === $firstAirY,
			"spawn y=" . $spawn->y . ", first air y=" . $firstAirY
		];

		return $results;
	}

	private static function testVoid() : array{
		$results = [];
		$seed = 1002;
		$level = new FunctionalWorldTestLevel($seed);
		$generator = new VoidGS([]);
		$generator->init($level, new Random($seed));

		$coords = [[0, 0], [-2, 3]];
		foreach($coords as $coord){
			$generator->generateChunk($coord[0], $coord[1]);
		}

		$biomeColor = Biome::getBiome(Biome::PLAINS)->getColor();
		$expectedR = ($biomeColor >> 16) & 0xff;
		$expectedG = ($biomeColor >> 8) & 0xff;
		$expectedB = $biomeColor & 0xff;

		$singleBlockOk = true;
		$biomeOk = true;
		$coordsOk = true;
		foreach($coords as $coord){
			$chunk = $level->getChunk($coord[0], $coord[1]);
			if($chunk === null or $chunk->getX() !== $coord[0] or $chunk->getZ() !== $coord[1]){
				$coordsOk = false;
				continue;
			}

			$nonAir = 0;
			$positionOk = false;
			for($x = 0; $x < 16; ++$x){
				for($z = 0; $z < 16; ++$z){
					if($chunk->getBiomeId($x, $z) !== Biome::PLAINS){
						$biomeOk = false;
					}
					$color = $chunk->getBiomeColor($x, $z);
					if($color[0] !== $expectedR or $color[1] !== $expectedG or $color[2] !== $expectedB){
						$biomeOk = false;
					}

					for($y = 0; $y < 128; ++$y){
						$id = $chunk->getBlockId($x, $y, $z);
						if($id !== Block::AIR){
							++$nonAir;
							if($x === 8 and $y === 64 and $z === 8 and $id === Block::GRASS){
								$positionOk = true;
							}
						}
					}
				}
			}

			if($nonAir !== 1 or !$positionOk){
				$singleBlockOk = false;
			}
		}

		$spawn = $generator->getSpawn();
		$spawnOk = (int) $spawn->x === 128 and (int) $spawn->y === 72 and (int) $spawn->z === 128;

		$results[] = ["void_single_grass_block", $singleBlockOk, "only grass at (8,64,8) in " . count($coords) . " chunks"];
		$results[] = [
			"void_biome_and_color",
			$biomeOk,
			"biome=" . Biome::PLAINS . ", color=" . $expectedR . "/" . $expectedG . "/" . $expectedB
		];
		$results[] = ["void_spawn_point", $spawnOk, "spawn=" . $spawn->x . "," . $spawn->y . "," . $spawn->z];
		$results[] = ["void_chunk_coords", $coordsOk, "X/Z set for " . count($coords) . " chunk coords"];

		return $results;
	}

	private static function testNormal() : array{
		$results = [];
		$seed = 2;
		$level = new FunctionalWorldTestLevel($seed);
		$generator = new Normal([]);
		$generator->init($level, new Random($seed));

		$coords = [[0, 0], [1, 0], [-1, 1]];
		foreach($coords as $coord){
			$generator->generateChunk($coord[0], $coord[1]);
		}

		$bedrockAtY0 = true;
		$bedrockAbove5 = false;
		$stoneOk = true;
		$airOk = true;
		$liquidHeightOk = true;
		$biomeOk = true;
		$colorOk = true;
		$idRangeOk = true;
		$coordsOk = true;
		$totalWater = 0;
		$totalLava = 0;
		$totalStone = 0;
		$totalAir = 0;

		foreach($coords as $coord){
			$chunk = $level->getChunk($coord[0], $coord[1]);
			if($chunk === null or $chunk->getX() !== $coord[0] or $chunk->getZ() !== $coord[1]){
				$coordsOk = false;
				continue;
			}

			$chunkStone = 0;
			$chunkAir = 0;
			for($x = 0; $x < 16; ++$x){
				for($z = 0; $z < 16; ++$z){
					if($chunk->getBiomeId($x, $z) <= 0){
						$biomeOk = false;
					}
					$color = $chunk->getBiomeColor($x, $z);
					for($i = 0; $i < 3; ++$i){
						if($color[$i] < 0 or $color[$i] > 255){
							$colorOk = false;
						}
					}

					if($chunk->getBlockId($x, 0, $z) !== Block::BEDROCK){
						$bedrockAtY0 = false;
					}

					for($y = 0; $y < 128; ++$y){
						$id = $chunk->getBlockId($x, $y, $z);
						if($id < 0 or $id > 255){
							$idRangeOk = false;
						}
						if($id === Block::BEDROCK and $y > 5){
							$bedrockAbove5 = true;
						}
						if($id === Block::STONE){
							++$chunkStone;
						}
						if($id === Block::AIR){
							++$chunkAir;
						}
						if($id === Block::WATER or $id === Block::STILL_WATER){
							++$totalWater;
							if($y > 50){
								$liquidHeightOk = false;
							}
						}
						if($id === Block::LAVA){
							++$totalLava;
							if($y > 50){
								$liquidHeightOk = false;
							}
						}
					}
				}
			}

			if($chunkStone === 0){
				$stoneOk = false;
			}
			if($chunkAir === 0){
				$airOk = false;
			}
			$totalStone += $chunkStone;
			$totalAir += $chunkAir;
		}

		$waterHeight = $generator->getWaterHeight();

		$results[] = [
			"normal_bedrock_at_y0_every_column",
			$bedrockAtY0,
			"3 chunks x 256 columns"
		];
		$results[] = [
			"normal_bedrock_only_within_y5",
			!$bedrockAbove5,
			$bedrockAbove5 ? "found bedrock above y=5" : "no bedrock above y=5"
		];
		$results[] = [
			"normal_stone_and_air_present",
			$stoneOk and $airOk and $totalStone > 0 and $totalAir > 0,
			"stone=" . $totalStone . ", air=" . $totalAir
		];
		$results[] = [
			"normal_water_present_and_not_above_sea_level",
			$totalWater > 0 and $liquidHeightOk,
			"water=" . $totalWater . ", lava=" . $totalLava . ", waterHeight=" . $waterHeight
		];
		$results[] = [
			"normal_biome_ids_and_colors",
			$biomeOk and $colorOk,
			"biome ids > 0, colors within 0..255"
		];
		$results[] = ["normal_block_ids_in_byte_range", $idRangeOk, "all scanned block ids within 0..255"];
		$results[] = ["normal_chunk_coords", $coordsOk, "X/Z set for " . count($coords) . " chunk coords"];
		$results[] = ["normal_sea_level_is_50", $waterHeight === 50, "getWaterHeight()=" . $waterHeight];

		$before = $level->getChunk(0, 0)->dumpBlocks();
		$levelSame = new FunctionalWorldTestLevel($seed);
		$generatorSame = new Normal([]);
		$generatorSame->init($levelSame, new Random($seed));
		$generatorSame->generateChunk(0, 0);
		$after = $levelSame->getChunk(0, 0)->dumpBlocks();
		$results[] = [
			"normal_deterministic_same_seed",
			$before === $after,
			strlen($before) . " block bytes"
		];

		$otherSeed = 424242;
		$levelOther = new FunctionalWorldTestLevel($otherSeed);
		$generatorOther = new Normal([]);
		$generatorOther->init($levelOther, new Random($otherSeed));
		$generatorOther->generateChunk(0, 0);
		$other = $levelOther->getChunk(0, 0)->dumpBlocks();
		$results[] = [
			"normal_different_seed_changes_blocks",
			$before !== $other,
			"seed " . $seed . " != seed " . $otherSeed
		];

		return $results;
	}

	private static function testNether() : array{
		$results = [];
		$seed = 515151;
		$level = new FunctionalWorldTestLevel($seed);
		$generator = new Nether([]);
		$generator->init($level, new Random($seed));
		$generator->generateChunk(0, 0);

		$chunk = $level->getChunk(0, 0);

		$bedrockY0 = 0;
		$bedrockY127 = 0;
		$netherrack = 0;
		$lava = 0;
		$lavaAbove32 = 0;
		$air = 0;
		$lightCells = 0;
		$lightAboveLavaOk = true;
		$biomeOk = true;

		for($x = 0; $x < 16; ++$x){
			for($z = 0; $z < 16; ++$z){
				if($chunk->getBiomeId($x, $z) !== Biome::HELL){
					$biomeOk = false;
				}
				if($chunk->getBlockId($x, 0, $z) === Block::BEDROCK){
					++$bedrockY0;
				}
				if($chunk->getBlockId($x, 127, $z) === Block::BEDROCK){
					++$bedrockY127;
				}

				for($y = 0; $y < 128; ++$y){
					$id = $chunk->getBlockId($x, $y, $z);
					if($id === Block::NETHERRACK){
						++$netherrack;
					}elseif($id === Block::LAVA){
						++$lava;
						if($y > 32){
							++$lavaAbove32;
						}
						if($y + 1 < 128 and $chunk->getBlockLight($x, $y + 1, $z) !== 15){
							$lightAboveLavaOk = false;
						}
					}elseif($id === Block::AIR){
						++$air;
					}

					if($chunk->getBlockLight($x, $y, $z) > 0){
						++$lightCells;
					}
				}
			}
		}

		$results[] = [
			"nether_bedrock_floor_and_ceiling",
			$bedrockY0 === 256 and $bedrockY127 === 256,
			"y=0: " . $bedrockY0 . "/256, y=127: " . $bedrockY127 . "/256"
		];
		$results[] = ["nether_netherrack_present", $netherrack > 0, "netherrack=" . $netherrack];
		$results[] = ["nether_air_present", $air > 0, "air=" . $air];
		$results[] = [
			"nether_lava_below_y32",
			$lava > 0 and $lavaAbove32 === 0,
			"lava=" . $lava . ", above y=32: " . $lavaAbove32
		];
		$results[] = [
			"nether_lava_light_15_above",
			$lightCells > 0 and $lightAboveLavaOk,
			"lit blocks=" . $lightCells . ", lava light ok=" . ($lightAboveLavaOk ? "yes" : "no")
		];
		$results[] = ["nether_biome_is_hell", $biomeOk, "biome=" . Biome::HELL];

		$beforeBlocks = $chunk->dumpBlocks();
		$beforeLight = $chunk->dumpBlockLight();
		$levelSame = new FunctionalWorldTestLevel($seed);
		$generatorSame = new Nether([]);
		$generatorSame->init($levelSame, new Random($seed));
		$generatorSame->generateChunk(0, 0);
		$sameChunk = $levelSame->getChunk(0, 0);
		$results[] = [
			"nether_deterministic_same_seed",
			$beforeBlocks === $sameChunk->dumpBlocks() and $beforeLight === $sameChunk->dumpBlockLight(),
			strlen($beforeBlocks) . " block bytes + light bytes"
		];

		$otherSeed = 515152;
		$levelOther = new FunctionalWorldTestLevel($otherSeed);
		$generatorOther = new Nether([]);
		$generatorOther->init($levelOther, new Random($otherSeed));
		$generatorOther->generateChunk(0, 0);
		$otherBlocks = $levelOther->getChunk(0, 0)->dumpBlocks();
		$results[] = [
			"nether_different_seed_changes_blocks",
			$beforeBlocks !== $otherBlocks,
			"seed " . $seed . " != seed " . $otherSeed
		];

		return $results;
	}

	private static function testSkyworld() : array{
		$results = [];
		$seed = 1;
		$level = new FunctionalWorldTestLevel($seed);
		$generator = new Skyworld([]);
		$generator->init($level, new Random($seed));
		$generator->generateChunk(0, 0);
		$generator->generateChunk(40, 40);

		$origin = $level->getChunk(0, 0);
		$far = $level->getChunk(40, 40);

		$columnsWithGround = 0;
		$solidBlocks = 0;
		$surfaceOk = true;
		$bedrockCount = 0;
		$bedrockMaxY = -1;
		$bedrockOnlyLow = true;
		$lowestSolidY = 128;
		$biomeOk = true;
		$colorOk = true;

		for($x = 0; $x < 16; ++$x){
			for($z = 0; $z < 16; ++$z){
				if($origin->getBiomeId($x, $z) <= 0){
					$biomeOk = false;
				}
				$color = $origin->getBiomeColor($x, $z);
				for($i = 0; $i < 3; ++$i){
					if($color[$i] < 0 or $color[$i] > 255){
						$colorOk = false;
					}
				}

				$top = -1;
				for($y = 127; $y >= 0; --$y){
					$id = $origin->getBlockId($x, $y, $z);
					if($id !== Block::AIR){
						$top = $y;
						break;
					}
				}

				if($top >= 0){
					++$columnsWithGround;
					$topId = $origin->getBlockId($x, $top, $z);
					$belowId = $top > 0 ? $origin->getBlockId($x, $top - 1, $z) : -1;
					if($topId !== Block::GRASS or $belowId !== Block::DIRT){
						$surfaceOk = false;
					}
				}

				for($y = 0; $y < 128; ++$y){
					$id = $origin->getBlockId($x, $y, $z);
					if($id !== Block::AIR){
						++$solidBlocks;
						if($y < $lowestSolidY){
							$lowestSolidY = $y;
						}
					}
					if($id === Block::BEDROCK){
						++$bedrockCount;
						if($y > $bedrockMaxY){
							$bedrockMaxY = $y;
						}
						if($y > 3){
							$bedrockOnlyLow = false;
						}
					}
				}
			}
		}

		$farNonAir = 0;
		for($x = 0; $x < 16; ++$x){
			for($z = 0; $z < 16; ++$z){
				for($y = 0; $y < 128; ++$y){
					if($far->getBlockId($x, $y, $z) !== Block::AIR){
						++$farNonAir;
					}
				}
			}
		}

		$results[] = [
			"skyworld_origin_has_solid_terrain",
			$columnsWithGround > 0 and $solidBlocks > 1000,
			"columns=" . $columnsWithGround . "/256, solid=" . $solidBlocks
		];
		$results[] = [
			"skyworld_origin_top_grass_over_dirt",
			$columnsWithGround > 0 and $surfaceOk,
			"top solid = grass, block below = dirt"
		];
		$results[] = [
			"skyworld_origin_bedrock_low",
			$bedrockCount > 0 and $bedrockOnlyLow and $bedrockMaxY <= 3 and $lowestSolidY <= 3,
			"bedrock=" . $bedrockCount . ", max bedrock y=" . $bedrockMaxY . ", lowest solid y=" . $lowestSolidY
		];
		$results[] = [
			"skyworld_origin_biome_and_color",
			$biomeOk and $colorOk,
			"biome ids > 0, colors within 0..255"
		];
		$results[] = [
			"skyworld_far_chunk_all_air",
			$farNonAir === 0 and $far->getX() === 40 and $far->getZ() === 40,
			"far chunk (40,40) non-air=" . $farNonAir
		];

		$before = $origin->dumpBlocks();
		$levelSame = new FunctionalWorldTestLevel($seed);
		$generatorSame = new Skyworld([]);
		$generatorSame->init($levelSame, new Random($seed));
		$generatorSame->generateChunk(0, 0);
		$results[] = [
			"skyworld_deterministic_same_seed",
			$before === $levelSame->getChunk(0, 0)->dumpBlocks(),
			strlen($before) . " block bytes"
		];

		$otherSeed = 1003;
		$levelOther = new FunctionalWorldTestLevel($otherSeed);
		$generatorOther = new Skyworld([]);
		$generatorOther->init($levelOther, new Random($otherSeed));
		$generatorOther->generateChunk(0, 0);
		$other = $levelOther->getChunk(0, 0)->dumpBlocks();
		$results[] = [
			"skyworld_different_seed_changes_blocks",
			$before !== $other,
			"seed " . $seed . " != seed " . $otherSeed
		];

		return $results;
	}

	private static function testEnder() : array{
		$results = [];
		$seed = 424242;
		$level = new FunctionalWorldTestLevel($seed);
		$generator = new Ender([]);
		$generator->init($level, new Random($seed));
		$generator->generateChunk(0, 0);
		$generator->generateChunk(80, 80);

		$origin = $level->getChunk(0, 0);
		$far = $level->getChunk(80, 80);

		$originEndStone = 0;
		$originNonEndStone = 0;
		$farEndStone = 0;
		$farNonEndStone = 0;
		$biomeOk = true;
		foreach([[0, 0, $origin], [80, 80, $far]] as $entry){
			$chunk = $entry[2];
			for($x = 0; $x < 16; ++$x){
				for($z = 0; $z < 16; ++$z){
					if($chunk->getBiomeId($x, $z) <= 0){
						$biomeOk = false;
					}
					for($y = 0; $y < 128; ++$y){
						$id = $chunk->getBlockId($x, $y, $z);
						if($id === Block::AIR){
							continue;
						}
						if($id === Block::END_STONE){
							if($entry[0] === 0){
								++$originEndStone;
							}else{
								++$farEndStone;
							}
						}else{
							if($entry[0] === 0){
								++$originNonEndStone;
							}else{
								++$farNonEndStone;
							}
						}
					}
				}
			}
		}

		$results[] = [
			"ender_origin_has_end_stone",
			$originEndStone > 1000 and $originNonEndStone === 0,
			"end_stone=" . $originEndStone . ", other=" . $originNonEndStone
		];
		$results[] = [
			"ender_far_chunk_non_air_is_end_stone",
			$farNonEndStone === 0,
			"end_stone=" . $farEndStone . ", other=" . $farNonEndStone
		];
		$results[] = [
			"ender_center_has_more_than_far",
			$originEndStone > 0 and $farEndStone * 10 < $originEndStone,
			"origin=" . $originEndStone . ", far(80,80)=" . $farEndStone
		];
		$results[] = ["ender_biome_set", $biomeOk, "biome ids > 0"];

		$before = $origin->dumpBlocks();
		$levelSame = new FunctionalWorldTestLevel($seed);
		$generatorSame = new Ender([]);
		$generatorSame->init($levelSame, new Random($seed));
		$generatorSame->generateChunk(0, 0);
		$results[] = [
			"ender_deterministic_same_seed",
			$before === $levelSame->getChunk(0, 0)->dumpBlocks(),
			strlen($before) . " block bytes"
		];

		$otherSeed = 424243;
		$levelOther = new FunctionalWorldTestLevel($otherSeed);
		$generatorOther = new Ender([]);
		$generatorOther->init($levelOther, new Random($otherSeed));
		$generatorOther->generateChunk(0, 0);
		$other = $levelOther->getChunk(0, 0)->dumpBlocks();
		$results[] = [
			"ender_different_seed_changes_blocks",
			$before !== $other,
			"seed " . $seed . " != seed " . $otherSeed
		];

		return $results;
	}

	private static function testGorigional() : array{
		$results = [];
		$seed = 1234;
		$level = new FunctionalWorldTestLevel($seed);
		$generator = new Gorigional([]);
		$generator->init($level, new Random($seed));
		$generator->generateChunk(0, 0);

		$chunk = $level->getChunk(0, 0);

		$bedrockY0 = 0;
		$bedrockCount = 0;
		$bedrockAbove5 = 0;
		$stone = 0;
		$airBelow50 = 0;
		$heights = [];
		for($x = 0; $x < 16; ++$x){
			for($z = 0; $z < 16; ++$z){
				if($chunk->getBlockId($x, 0, $z) === Block::BEDROCK){
					++$bedrockY0;
				}
				$top = -1;
				for($y = 0; $y < 128; ++$y){
					$id = $chunk->getBlockId($x, $y, $z);
					if($id !== Block::AIR){
						$top = $y;
					}
					if($id === Block::BEDROCK){
						++$bedrockCount;
						if($y > 5){
							++$bedrockAbove5;
						}
					}
					if($id === Block::STONE){
						++$stone;
					}
					if($y < 50 and $id === Block::AIR){
						++$airBelow50;
					}
				}
				$heights[] = $top;
			}
		}

		$minHeight = min($heights);
		$maxHeight = max($heights);

		$results[] = [
			"gorigional_bedrock_layers",
			$bedrockY0 === 256 and $bedrockAbove5 === 0 and $bedrockCount > 0,
			"y0 columns=" . $bedrockY0 . "/256, above y=5: " . $bedrockAbove5 . ", total=" . $bedrockCount
		];
		$results[] = ["gorigional_stone_present", $stone > 1000, "stone=" . $stone];
		$results[] = ["gorigional_caves_air_below_50", $airBelow50 > 100, "air below y=50: " . $airBelow50];
		$results[] = [
			"gorigional_surface_variation",
			($maxHeight - $minHeight) >= 2,
			"top y range " . $minHeight . ".." . $maxHeight
		];

		$before = $chunk->dumpBlocks();
		$levelSame = new FunctionalWorldTestLevel($seed);
		$generatorSame = new Gorigional([]);
		$generatorSame->init($levelSame, new Random($seed));
		$generatorSame->generateChunk(0, 0);
		$results[] = [
			"gorigional_deterministic_same_seed",
			$before === $levelSame->getChunk(0, 0)->dumpBlocks(),
			strlen($before) . " block bytes"
		];

		$otherSeed = 1235;
		$levelOther = new FunctionalWorldTestLevel($otherSeed);
		$generatorOther = new Gorigional([]);
		$generatorOther->init($levelOther, new Random($otherSeed));
		$generatorOther->generateChunk(0, 0);
		$other = $levelOther->getChunk(0, 0)->dumpBlocks();
		$results[] = [
			"gorigional_different_seed_changes_blocks",
			$before !== $other,
			"seed " . $seed . " != seed " . $otherSeed
		];

		return $results;
	}
}
