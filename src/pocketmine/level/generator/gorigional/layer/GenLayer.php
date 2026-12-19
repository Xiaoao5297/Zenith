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


namespace pocketmine\level\generator\gorigional\layer;

use pocketmine\level\generator\gorigional\Int64;

/**
 * 移植自 SCAXE-GO-CE pkg/level/generator/gorigional/layer/layer.go。
 */
abstract class GenLayer{
	const BIOME_OCEAN = 0;
	const BIOME_PLAINS = 1;
	const BIOME_DESERT = 2;
	const BIOME_EXTREME_HILLS = 3;
	const BIOME_FOREST = 4;
	const BIOME_TAIGA = 5;
	const BIOME_SWAMPLAND = 6;
	const BIOME_RIVER = 7;
	const BIOME_HELL = 8;
	const BIOME_SKY = 9;
	const BIOME_FROZEN_OCEAN = 10;
	const BIOME_FROZEN_RIVER = 11;
	const BIOME_ICE_PLAINS = 12;
	const BIOME_ICE_MOUNTAINS = 13;
	const BIOME_MUSHROOM_ISLAND = 14;
	const BIOME_MUSHROOM_ISLAND_SHORE = 15;
	const BIOME_BEACH = 16;
	const BIOME_DESERT_HILLS = 17;
	const BIOME_FOREST_HILLS = 18;
	const BIOME_TAIGA_HILLS = 19;
	const BIOME_EXTREME_HILLS_EDGE = 20;
	const BIOME_JUNGLE = 21;
	const BIOME_JUNGLE_HILLS = 22;
	const BIOME_JUNGLE_EDGE = 23;
	const BIOME_DEEP_OCEAN = 24;
	const BIOME_STONE_BEACH = 25;
	const BIOME_COLD_BEACH = 26;
	const BIOME_BIRCH_FOREST = 27;
	const BIOME_BIRCH_FOREST_HILLS = 28;
	const BIOME_ROOFED_FOREST = 29;
	const BIOME_COLD_TAIGA = 30;
	const BIOME_COLD_TAIGA_HILLS = 31;
	const BIOME_MEGA_TAIGA = 32;
	const BIOME_MEGA_TAIGA_HILLS = 33;
	const BIOME_EXTREME_HILLS_PLUS = 34;
	const BIOME_SAVANNA = 35;
	const BIOME_SAVANNA_PLATEAU = 36;
	const BIOME_MESA = 37;
	const BIOME_MESA_PLATEAU_F = 38;
	const BIOME_MESA_PLATEAU = 39;

	/**
	 * 跨 epoch 复用的上界：每个层实例最多保留一个“最近的完整请求矩形”，
	 * 且只有面积不超过该值时才保留。图层图数量固定（当前约 44 层），
	 * 所以总上界固定，不随已访问区块数量增长；超过上限的请求只走本 epoch 的 memo。
	 */
	private const REUSE_RECT_LIMIT = 512;

	/**
	 * 本 epoch 内候选矩形（用于包含复用）的条数上限。真实生成每层每 epoch
	 * 只有个位数请求；64 条远高于稳态工作集，同时把 getContainedInts()
	 * 的扫描和元数据内存钉死。淘汰只会少一次复用，不影响 $memo 的精确命中。
	 */
	private const REUSE_MEMO_RECTS_LIMIT = 64;

	/** @var GenLayer|null */
	protected $parent;
	/** @var int */
	protected $baseSeed;
	/** @var int */
	protected $worldGenSeed = 0;
	/** @var int */
	protected $chunkSeed = 0;

	/** @var bool 诊断/测试开关：false 时跳过包含/相邻复用；精确 epoch memo 仍生效。 */
	private static $reuseEnabled = true;
	/** @var int */
	private static $containmentHits = 0;
	/** @var int */
	private static $adjacentHits = 0;
	/** @var int */
	private static $fullComputes = 0;

	public function __construct($baseSeed, GenLayer $parent = null){
		$this->baseSeed = $baseSeed;
		$this->baseSeed = self::mixSeed($this->baseSeed, $baseSeed);
		$this->baseSeed = self::mixSeed($this->baseSeed, $baseSeed);
		$this->baseSeed = self::mixSeed($this->baseSeed, $baseSeed);
		$this->parent = $parent;
	}

	public static function mixSeed($current, $add){
		$inner = Int64::add(Int64::mul($current, 6364136223846793005), 1442695040888963407);
		$current = Int64::mul($current, $inner);
		$current = Int64::add($current, $add);
		return $current;
	}

	public function initWorldGenSeed($seed){
		$this->worldGenSeed = $seed;
		if($this->parent !== null){
			$this->parent->initWorldGenSeed($seed);
		}

		$this->worldGenSeed = self::mixSeed($this->worldGenSeed, $this->baseSeed);
		$this->worldGenSeed = self::mixSeed($this->worldGenSeed, $this->baseSeed);
		$this->worldGenSeed = self::mixSeed($this->worldGenSeed, $this->baseSeed);
		$this->memo = [];
		$this->memoRects = [];
		$this->memoEpoch = -1;
		$this->lastRect = null;
		$this->lastRectArea = 0;
	}

	protected function initChunkSeed($x, $z){
		$this->chunkSeed = $this->worldGenSeed;
		$this->chunkSeed = self::mixSeed($this->chunkSeed, $x);
		$this->chunkSeed = self::mixSeed($this->chunkSeed, $z);
		$this->chunkSeed = self::mixSeed($this->chunkSeed, $x);
		$this->chunkSeed = self::mixSeed($this->chunkSeed, $z);
	}

	protected function nextInt($max){
		$val = ($this->chunkSeed >> 24) % $max;
		if($val < 0){
			$val += $max;
		}

		$inner = Int64::add(Int64::mul($this->chunkSeed, 6364136223846793005), 1442695040888963407);
		$this->chunkSeed = Int64::mul($this->chunkSeed, $inner);
		$this->chunkSeed = Int64::add($this->chunkSeed, $this->worldGenSeed);

		return $val;
	}

	protected function selectRandom(...$choices){
		return $choices[$this->nextInt(count($choices))];
	}

	public static function magnify($seed, GenLayer $parent, $times){
		$layer = $parent;
		for($i = 0; $i < $times; $i++){
			$layer = new GenLayerZoom($seed + $i, $layer);
		}
		return $layer;
	}

	/** @var int */
	private static $epoch = 0;
	/** @var array */
	private $memo = [];
	/** @var array 本 epoch 内已算过的矩形：[x, z, width, depth, 结果数组] */
	private $memoRects = [];
	/** @var int */
	private $memoEpoch = -1;
	/** @var array|null 上一个 epoch 的最近矩形：[x, z, width, depth, 结果数组] */
	private $lastRect = null;
	/** @var int */
	private $lastRectArea = 0;

	public static function newEpoch(){
		self::$epoch++;
	}

	/**
	 * 诊断/测试开关：关闭后跳过包含/相邻矩形复用，但保留精确 epoch memo。
	 * 要获取未命中任何缓存的参考路径，请创建新图层实例或开始新 epoch。
	 * @param bool $enabled
	 */
	public static function setReuseEnabled($enabled){
		self::$reuseEnabled = (bool) $enabled;
	}

	public static function isReuseEnabled(){
		return self::$reuseEnabled;
	}

	/**
	 * 清空复用统计（不清各层实例的 memo / lastRect；memo 由 epoch 自动管理）。
	 */
	public static function resetReuseStats(){
		self::$containmentHits = 0;
		self::$adjacentHits = 0;
		self::$fullComputes = 0;
	}

	/**
	 * @return array
	 */
	public static function getReuseStats(){
		return [
			"enabled" => self::$reuseEnabled,
			"rectLimit" => self::REUSE_RECT_LIMIT,
			"memoRectsLimit" => self::REUSE_MEMO_RECTS_LIMIT,
			"containmentHits" => self::$containmentHits,
			"adjacentHits" => self::$adjacentHits,
			"fullComputes" => self::$fullComputes,
		];
	}

	final public function getInts($x, $z, $width, $depth){
		if($this->memoEpoch !== self::$epoch){
			$this->memo = [];
			$this->memoRects = [];
			$this->memoEpoch = self::$epoch;
		}

		$key = $x . ',' . $z . ',' . $width . ',' . $depth;
		if(isset($this->memo[$key])){
			return $this->memo[$key];
		}

		if(self::$reuseEnabled){
			$contained = $this->getContainedInts($x, $z, $width, $depth);
			if($contained !== null){
				++self::$containmentHits;
				$this->memo[$key] = $contained;
				return $contained;
			}

			$adjacent = $this->getAdjacentInts($x, $z, $width, $depth);
			if($adjacent !== null){
				++self::$adjacentHits;
				$this->memo[$key] = $adjacent;
				$this->addMemoRect($x, $z, $width, $depth, $adjacent);
				$this->rememberRect($x, $z, $width, $depth, $adjacent);
				return $adjacent;
			}
		}

		++self::$fullComputes;
		$result = $this->getIntsInternal($x, $z, $width, $depth);
		$this->memo[$key] = $result;
		if(self::$reuseEnabled){
			$this->addMemoRect($x, $z, $width, $depth, $result);
			$this->rememberRect($x, $z, $width, $depth, $result);
		}

		return $result;
	}

	/**
	 * 记录一个本 epoch 候选矩形；超过上限时淘汰最旧的一条。
	 * 只影响 getContainedInts() 的复用机会，不触碰 $memo 的精确矩形语义：
	 * 被淘汰的矩形再次精确命中时仍直接来自 $memo。
	 *
	 * @param int[] $result
	 */
	private function addMemoRect($x, $z, $width, $depth, array $result){
		$this->memoRects[] = [$x, $z, $width, $depth, $result];
		if(count($this->memoRects) > self::REUSE_MEMO_RECTS_LIMIT){
			array_shift($this->memoRects);
		}
	}

	/**
	 * 若本 epoch 已算过包含请求矩形的更大矩形，直接切出子矩形。
	 * 前提是每个格点只由 (worldGenSeed, 绝对坐标) 决定；负坐标、
	 * 跨矩形边界的整格切取不改变任何格点值。
	 *
	 * @return int[]|null
	 */
	private function getContainedInts($x, $z, $width, $depth){
		foreach($this->memoRects as $rect){
			if($x < $rect[0] || $z < $rect[1] || $x + $width > $rect[0] + $rect[2] || $z + $depth > $rect[1] + $rect[3]){
				continue;
			}

			$result = array_fill(0, $width * $depth, 0);
			self::copyBlock($result, $width, $rect[4], $rect[2], $x - $rect[0], $z - $rect[1], $width, $depth, 0, 0);

			return $result;
		}

		return null;
	}

	/**
	 * 跨 epoch：若上一个最近矩形与本请求在一条轴上完全对齐
	 * （同 z 起点/深度，或同 x 起点/宽度），只补算另一轴上不重叠的条带。
	 * 这样只重算未重叠的边，而不是整块。
	 * 两轴都错位（对角相邻）或没有重叠时返回 null，退回完整计算。
	 *
	 * @return int[]|null
	 */
	private function getAdjacentInts($x, $z, $width, $depth){
		if($this->lastRect === null || $this->lastRectArea > self::REUSE_RECT_LIMIT){
			return null;
		}

		list($oldX, $oldZ, $oldWidth, $oldDepth, $source) = $this->lastRect;

		if($oldZ === $z && $oldDepth === $depth){
			$overlapStart = max($oldX, $x);
			$overlapEnd = min($oldX + $oldWidth, $x + $width);
			if($overlapStart >= $overlapEnd){
				return null;
			}

			$strips = [];
			if($oldX > $x){
				$strips[] = [$x, $z, $oldX - $x, $depth, 0];
			}
			if($oldX + $oldWidth < $x + $width){
				$stripStart = $oldX + $oldWidth;
				$strips[] = [$stripStart, $z, $x + $width - $stripStart, $depth, $stripStart - $x];
			}

			$result = array_fill(0, $width * $depth, 0);
			self::copyBlock($result, $width, $source, $oldWidth, $overlapStart - $oldX, 0, $overlapEnd - $overlapStart, $depth, $overlapStart - $x, 0);
			foreach($strips as $strip){
				++self::$fullComputes;
				$data = $this->getIntsInternal($strip[0], $strip[1], $strip[2], $strip[3]);
				self::copyBlock($result, $width, $data, $strip[2], 0, 0, $strip[2], $strip[3], $strip[4], 0);
			}

			return $result;
		}

		if($oldX === $x && $oldWidth === $width){
			$overlapStart = max($oldZ, $z);
			$overlapEnd = min($oldZ + $oldDepth, $z + $depth);
			if($overlapStart >= $overlapEnd){
				return null;
			}

			$strips = [];
			if($oldZ > $z){
				$strips[] = [$x, $z, $width, $oldZ - $z, 0];
			}
			if($oldZ + $oldDepth < $z + $depth){
				$stripStart = $oldZ + $oldDepth;
				$strips[] = [$x, $stripStart, $width, $z + $depth - $stripStart, $stripStart - $z];
			}

			$result = array_fill(0, $width * $depth, 0);
			self::copyBlock($result, $width, $source, $oldWidth, 0, $overlapStart - $oldZ, $width, $overlapEnd - $overlapStart, 0, $overlapStart - $z);
			foreach($strips as $strip){
				++self::$fullComputes;
				$data = $this->getIntsInternal($strip[0], $strip[1], $strip[2], $strip[3]);
				self::copyBlock($result, $width, $data, $strip[2], 0, 0, $strip[2], $strip[3], 0, $strip[4]);
			}

			return $result;
		}

		return null;
	}

	/**
	 * 只保留面积不超过上限的最近结果；与其重叠的较小请求不会顶掉它，
	 * 避免丢失跨 epoch 复用的主体。
	 */
	private function rememberRect($x, $z, $width, $depth, array $result){
		$area = $width * $depth;
		if($area > self::REUSE_RECT_LIMIT){
			return;
		}
		if($this->lastRect !== null && $this->lastRectArea > $area){
			$overlaps = $x < $this->lastRect[0] + $this->lastRect[2] && $this->lastRect[0] < $x + $width
				&& $z < $this->lastRect[1] + $this->lastRect[3] && $this->lastRect[1] < $z + $depth;
			if($overlaps){
				return;
			}
		}

		$this->lastRect = [$x, $z, $width, $depth, $result];
		$this->lastRectArea = $area;
	}

	/**
	 * 把 source 中以 ($sourceX,$sourceZ) 为左上角的一块矩形复制到 result。
	 *
	 * @param int[] $result
	 * @param int[] $source
	 */
	private static function copyBlock(array &$result, $resultWidth, array $source, $sourceWidth, $sourceX, $sourceZ, $blockWidth, $blockDepth, $destX, $destZ){
		for($row = 0; $row < $blockDepth; ++$row){
			$sourceIndex = ($sourceZ + $row) * $sourceWidth + $sourceX;
			$resultIndex = ($destZ + $row) * $resultWidth + $destX;
			for($col = 0; $col < $blockWidth; ++$col){
				$result[$resultIndex + $col] = $source[$sourceIndex + $col];
			}
		}
	}

	/**
	 * @return int[]
	 */
	abstract protected function getIntsInternal($x, $z, $width, $depth);
}
