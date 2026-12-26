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


namespace pocketmine\level\generator\gorigional\structure;

use pocketmine\level\generator\gorigional\JavaRandom;
use pocketmine\level\generator\gorigional\layer\GenLayer;

/**
 * 移植自 Java 1.7.10 WorldChunkManager 的生物群系查询部分。
 * getBiome 走 voronoi(1:1) 层；findBiomePosition 走 riverMix(1:4) 层（与 Java 一致）。
 */
class WorldChunkManager{
	/** @var GenLayer */
	private $riverLayer;
	/** @var GenLayer */
	private $voronoiLayer;
	/** @var int[][] */
	private $cache = [];

	public function __construct(GenLayer $riverLayer, GenLayer $voronoiLayer){
		$this->riverLayer = $riverLayer;
		$this->voronoiLayer = $voronoiLayer;
	}

	public function getBiome($x, $z){
		$cx = (int) $x >> 4;
		$cz = (int) $z >> 4;
		$key = $cx . ':' . $cz;

		if(!isset($this->cache[$key])){
			$this->cache[$key] = $this->voronoiLayer->getInts((int) $cx << 4, (int) $cz << 4, 16, 16);
		}

		return $this->cache[$key][((int) $z & 15) * 16 + ((int) $x & 15)] & 0xFF;
	}

	/**
	 * 复用 replaceBiomeBlocks() 已经算好的 16×16 voronoi 群系数组。
	 * 数组布局必须与 GenLayer::getInts() 一致：index = (z & 15) * 16 + (x & 15)。
	 */
	public function primeBiomeCache($chunkX, $chunkZ, array $biomeIDs){
		if(count($biomeIDs) !== 256){
			return;
		}
		$this->cache[$chunkX . ':' . $chunkZ] = $biomeIDs;
	}

	/**
	 * 对应 Java WorldChunkManager.func_76940_a（areBiomesViable）：
	 * 在中心周围 radius 格范围内按 1:4 群系层采样，确认全部属于允许群系。
	 */
	public function isBiomeAllowed($x, $z, $radius, array $allowedIDs){
		$l = ((int) ($x - $radius)) >> 2;
		$i1 = ((int) ($z - $radius)) >> 2;
		$j1 = ((int) ($x + $radius)) >> 2;
		$k1 = ((int) ($z + $radius)) >> 2;
		$l1 = $j1 - $l + 1;
		$i2 = $k1 - $i1 + 1;

		$ints = $this->riverLayer->getInts($l, $i1, $l1, $i2);
		for($i = 0; $i < $l1 * $i2; $i++){
			if(!in_array($ints[$i] & 0xFF, $allowedIDs, true)){
				return false;
			}
		}
		return true;
	}

	/**
	 * 对应 WorldChunkManager.func_150795_a：在半径 radius 内找允许群系的最近位置。
	 * @param int[] $allowedIDs
	 * @return int[]|null [x, 0, z]
	 */
	public function findBiomePosition($x, $z, $radius, array $allowedIDs, JavaRandom $random){
		$l = ((int) ($x - $radius)) >> 2;
		$i1 = ((int) ($z - $radius)) >> 2;
		$j1 = ((int) ($x + $radius)) >> 2;
		$k1 = ((int) ($z + $radius)) >> 2;
		$l1 = $j1 - $l + 1;
		$i2 = $k1 - $i1 + 1;

		$ints = $this->riverLayer->getInts($l, $i1, $l1, $i2);
		$position = null;
		$j2 = 0;

		for($k2 = 0; $k2 < $l1 * $i2; $k2++){
			$l2 = ((int) ($l + $k2 % $l1)) << 2;
			$i3 = ((int) ($i1 + intdiv($k2, $l1))) << 2;
			$id = $ints[$k2] & 0xFF;

			if(in_array($id, $allowedIDs, true) && ($position === null || $random->nextBoundedInt($j2 + 1) === 0)){
				$position = [$l2, 0, $i3];
				$j2++;
			}
		}

		return $position;
	}
}
