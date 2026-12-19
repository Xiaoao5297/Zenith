<?php

/***
 *  _____                _  __   __
 * /__  /  ___   ____   (_)/ /_ / /_
 *   / /  / _ \ / __ \ / // __// __ \
 *  / /__/  __// / / // // /_ / / / /
 * /____/\___//_/ /_//_/ \__//_/ /_/
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author Xiaoao
 * @link https://github.com/Xiaoao5297/Zenith
 */

use pocketmine\block\Block;
use pocketmine\level\format\mcregion\Chunk;
use pocketmine\level\generator\gorigional\Gorigional;
use pocketmine\level\generator\gorigional\layer\GenLayer;
use pocketmine\level\generator\gorigional\object\ChunkManagerAdapter;
use pocketmine\level\SimpleChunkManager;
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

class FreezeSnowPlacementTest{

	public static function run() : array{
		Block::init();
		$supportCheck = new ReflectionMethod(Gorigional::class, "isSnowSupportBlock");
		$supportCheck->setAccessible(true);
		$canSupport = function($blockId) use ($supportCheck){
			return $supportCheck->invoke(null, $blockId);
		};
		$out = [
			["ice_is_not_snow_support", !$canSupport(Block::ICE), "雪层不应放在普通冰上"],
			["packed_ice_is_not_snow_support", !$canSupport(Block::PACKED_ICE), "雪层不应放在浮冰上"],
			["air_is_not_snow_support", !$canSupport(Block::AIR), "空气不是雪层支撑"],
			["water_is_not_snow_support", !$canSupport(Block::STILL_WATER), "水不是雪层支撑"],
			["stone_remains_snow_support", $canSupport(Block::STONE), "石头仍可支撑雪层"],
			["snow_block_remains_snow_support", $canSupport(Block::SNOW_BLOCK), "完整雪块仍可支撑雪层"],
			["leaves_follow_existing_solid_rule", $canSupport(Block::LEAVES), "本次只修复冰类例外，保留原有叶子固体判定"],
		];

		return array_merge($out, self::runFreezeChunk());
	}

	private static function runFreezeChunk() : array{
		$seed = 1234;
		$level = new SimpleChunkManager($seed);
		$generator = new Gorigional([]);
		$generator->init($level, new Random($seed));

		$worldProperty = new ReflectionProperty(Gorigional::class, "world");
		$worldProperty->setAccessible(true);
		$biomeManager = $worldProperty->getValue($generator)->getBiomeManager();
		$chunkX = -2;
		$chunkZ = -3;
		// 固定冷群系；空区块默认方块光照为 0，目标高度不依赖温度噪声。
		$biomeIds = array_fill(0, 256, GenLayer::BIOME_ICE_PLAINS);
		for($cx = $chunkX; $cx <= $chunkX + 1; $cx++){
			for($cz = $chunkZ; $cz <= $chunkZ + 1; $cz++){
				$level->setChunk($cx, $cz, Chunk::getEmptyChunk($cx, $cz));
				$biomeManager->primeBiomeCache($cx, $cz, $biomeIds);
			}
		}

		// 实际扫描区域为 x=-24..-9、z=-40..-25，横跨四个负坐标区块。
		$y = 63;
		$columns = [
			["freeze_chunk_water_freezes_without_snow", -24, -40, Block::STILL_WATER, Block::ICE, Block::AIR],
			["freeze_chunk_ice_stays_bare", -16, -40, Block::ICE, Block::ICE, Block::AIR],
			["freeze_chunk_packed_ice_stays_bare", -24, -32, Block::PACKED_ICE, Block::PACKED_ICE, Block::AIR],
			["freeze_chunk_stone_gets_snow", -9, -25, Block::STONE, Block::STONE, Block::SNOW_LAYER],
			["freeze_chunk_before_shifted_x_stays_bare", -25, -40, Block::STONE, Block::STONE, Block::AIR],
			["freeze_chunk_after_shifted_z_stays_bare", -9, -24, Block::STONE, Block::STONE, Block::AIR],
		];
		foreach($columns as [, $x, $z, $initial]){
			$level->setBlockIdAt($x, $y, $z, $initial);
		}

		$freezeChunk = new ReflectionMethod(Gorigional::class, "freezeChunk");
		$freezeChunk->setAccessible(true);
		$freezeChunk->invoke($generator, new ChunkManagerAdapter($level, true), $chunkX, $chunkZ);

		$out = [];
		foreach($columns as [$name, $x, $z, , $expectedTop, $expectedAbove]){
			$top = $level->getBlockIdAt($x, $y, $z);
			$above = $level->getBlockIdAt($x, $y + 1, $z);
			$out[] = [
				$name,
				$top === $expectedTop && $above === $expectedAbove,
				"($x,$y,$z) top=$top/$expectedTop above=$above/$expectedAbove"
			];
		}
		return $out;
	}
}
