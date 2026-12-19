<?php

/*
 *  _  __   __
 * | |/ /__| |_ _  _ _ _  _ ___
 * | ' </ -_)  _| || | ' \/ -_)
 * |_|\_\___|\__|\_,_|_||_\___|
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
 * GenLayer 重叠采样复用的离线等价测试。
 *
 * 复用分两层，前提都是“每个格点只由 (worldGenSeed, 绝对坐标) 决定”：
 *  - 同一 epoch 内：请求矩形被已算过的更大矩形完全包含时，直接切子矩形；
 *  - 跨 epoch：相邻区块在一条轴上完全对齐时，只补算错位那一条边。
 *
 * 本测试把复用路径与关闭复用的旧路径逐格对比，并覆盖负坐标、任意矩形
 * 边界、请求顺序、epoch、同实例换种子、两个世界实例交错、以及保留内存
 * 上界（每层最多一个 <= REUSE_RECT_LIMIT 格的矩形，不随区块数增长）。
 */

use pocketmine\level\generator\gorigional\layer\GenLayer;
use pocketmine\level\generator\gorigional\layer\GenLayerVoronoiZoom;
use pocketmine\level\generator\gorigional\layer\LayerFactory;

$layerDir = dirname(__DIR__) . "/src/pocketmine/level/generator/gorigional";
require_once $layerDir . "/Int64.php";
require_once $layerDir . "/layer/GenLayer.php";
foreach(glob($layerDir . "/layer/*.php") as $layerFile){
	require_once $layerFile;
}

class GenLayerReuseTest{

	/** @var int */
	private static function rectLimit(){
		$const = new ReflectionClassConstant(GenLayer::class, "REUSE_RECT_LIMIT");
		return $const->getValue();
	}

	/** @var int */
	private static function memoRectsLimit(){
		$const = new ReflectionClassConstant(GenLayer::class, "REUSE_MEMO_RECTS_LIMIT");
		return $const->getValue();
	}

	/** @var int */
	private static function memoRectCount(GenLayer $layer){
		$property = new ReflectionProperty(GenLayer::class, "memoRects");
		$property->setAccessible(true);
		return count($property->getValue($layer));
	}

	/**
	 * 旧计算路径：关闭复用，每个请求前 newEpoch() 清 memo。
	 * @param int[] $queries 每项 [rootIndex, x, z, width, depth]
	 * @return int[][] 按查询下标返回结果
	 */
	private static function reference($seed, array $queries){
		$previous = GenLayer::isReuseEnabled();
		GenLayer::setReuseEnabled(false);
		$layers = LayerFactory::initializeAll($seed);
		$out = [];
		foreach($queries as $index => $query){
			GenLayer::newEpoch();
			$out[$index] = $layers[$query[0]]->getInts($query[1], $query[2], $query[3], $query[4]);
		}
		GenLayer::setReuseEnabled($previous);
		return $out;
	}

	/**
	 * 复用路径：按给定顺序执行查询，每个 chunk 请求前 newEpoch()。
	 * @param int[] $order 查询下标顺序
	 * @return int[][]
	 */
	private static function cached($seed, array $queries, array $order){
		GenLayer::setReuseEnabled(true);
		$layers = LayerFactory::initializeAll($seed);
		$out = [];
		foreach($order as $index){
			$query = $queries[$index];
			GenLayer::newEpoch();
			$out[$index] = $layers[$query[0]]->getInts($query[1], $query[2], $query[3], $query[4]);
		}
		return $out;
	}

	/**
	 * @param int[][] $expected
	 * @param int[][] $actual
	 * @return string 差异描述，空串表示逐项相同
	 */
	private static function diffResults(array $expected, array $actual){
		$bad = "";
		foreach($expected as $index => $array){
			if(!isset($actual[$index])){
				$bad .= " 缺失查询[$index]";
				continue;
			}
			if($actual[$index] !== $array){
				$bad .= " 查询[$index]不一致";
				if(count($actual[$index]) !== count($array)){
					$bad .= "(长度 " . count($actual[$index]) . "≠" . count($array) . ")";
				}else{
					foreach($array as $i => $value){
						if($actual[$index][$i] !== $value){
							$bad .= " 首差@$i:{$actual[$index][$i]}≠$value";
							break;
						}
					}
				}
			}
		}
		return $bad;
	}

	/**
	 * 收集一个图层图里的所有 GenLayer 实例（含 parent / river / 双链）。
	 * @return GenLayer[]
	 */
	private static function collectLayers(GenLayer $root){
		$seen = [];
		$stack = [$root];
		$layers = [];
		while(count($stack) > 0){
			$layer = array_pop($stack);
			$id = spl_object_hash($layer);
			if(isset($seen[$id])){
				continue;
			}
			$seen[$id] = true;
			$layers[] = $layer;

			$reflection = new ReflectionObject($layer);
			while($reflection !== false){
				foreach($reflection->getProperties() as $property){
					if($property->isStatic()){
						continue;
					}
					$property->setAccessible(true);
					$value = $property->getValue($layer);
					if($value instanceof GenLayer){
						$stack[] = $value;
					}
				}
				$reflection = $reflection->getParentClass();
			}
		}
		return $layers;
	}

	/**
	 * @param GenLayer[] $layers
	 * @return int[] [保留矩形的层数, 保留格数总和, 超过上限的层数]
	 */
	private static function retainedBounds(array $layers){
		$property = new ReflectionProperty(GenLayer::class, "lastRect");
		$property->setAccessible(true);
		$limit = self::rectLimit();
		$withRect = 0;
		$cells = 0;
		$overLimit = 0;
		foreach($layers as $layer){
			$rect = $property->getValue($layer);
			if($rect === null){
				continue;
			}
			++$withRect;
			$area = $rect[2] * $rect[3];
			$cells += $area;
			if($area > $limit){
				++$overLimit;
			}
		}
		return [$withRect, $cells, $overLimit];
	}

	private static function voronoiCoverage() : array{
		$parent = new class(1) extends GenLayer{
			protected function getIntsInternal($x, $z, $width, $depth){
				$result = [];
				for($row = 0; $row < $depth; ++$row){
					for($col = 0; $col < $width; ++$col){
						$result[] = 1 + (($x + $col) & 3) + 4 * (($z + $row) & 3);
					}
				}
				return $result;
			}
		};
		$layer = new class(10, $parent) extends GenLayerVoronoiZoom{
			public $queries = [];

			protected function getIntsInternal($x, $z, $width, $depth){
				$this->queries[] = [$x, $z, $width, $depth];
				return parent::getIntsInternal($x, $z, $width, $depth);
			}
		};
		$layer->initWorldGenSeed(424242);
		$slice = function(array $grid, int $x, int $z, int $width, int $depth) : array{
			$result = [];
			for($row = 0; $row < $depth; ++$row){
				for($col = 0; $col < $width; ++$col){
					$result[] = $grid[($z + 8 + $row) * 16 + $x + 8 + $col];
				}
			}
			return $result;
		};

		$previous = GenLayer::isReuseEnabled();
		GenLayer::setReuseEnabled(false);
		GenLayer::newEpoch();
		$grid = $layer->getInts(-8, -8, 16, 16);
		$failures = 0;
		$first = "";
		for($z = -4; $z <= -1; ++$z){
			for($x = -4; $x <= -1; ++$x){
				for($depth = 1; $depth <= 8; ++$depth){
					for($width = 1; $width <= 8; ++$width){
						GenLayer::newEpoch();
						$actual = $layer->getInts($x, $z, $width, $depth);
						if(in_array(0, $actual, true) || $actual !== $slice($grid, $x, $z, $width, $depth)){
							if(++$failures === 1){
								$first = " first=($x,$z) {$width}x$depth: " . implode(",", $actual);
							}
						}
					}
				}
			}
		}

		GenLayer::setReuseEnabled(true);
		GenLayer::newEpoch();
		$layer->getInts(-8, -8, 16, 16);
		$layer->queries = [];
		GenLayer::resetReuseStats();
		$contained = $layer->getInts(-3, -2, 2, 3);
		$containedOk = $contained === $slice($grid, -3, -2, 2, 3) && $layer->queries === [] && GenLayer::getReuseStats()["containmentHits"] === 1;
		// These requests share a z range; the missing x strip
		// begins at phase 3 and is two cells wide, which used to leave a hole.
		$layer->initWorldGenSeed(424242);
		GenLayer::newEpoch();
		$layer->getInts(-7, -2, 4, 3);
		GenLayer::newEpoch();
		$layer->queries = [];
		$adjacent = $layer->getInts(-5, -2, 4, 3);
		$adjacentOk = $adjacent === $slice($grid, -5, -2, 4, 3) && $layer->queries === [[-3, -2, 2, 3]];
		GenLayer::setReuseEnabled($previous);

		return [
			["voronoi_fills_all_phases_and_sizes", $failures === 0, "1024 rectangles, mismatches=$failures$first"],
			["voronoi_edge_subrect_can_reuse_larger_result", $containedOk, "phase 3 x phase 0, 2x3 result and containment hit"],
			["voronoi_edge_strip_can_reuse_overlap", $adjacentOk, "phase 3, width-2 strip and adjacent hit"],
		];
	}

	public static function run() : array{
		$out = [];
		$previousReuse = GenLayer::isReuseEnabled();

		// ===== 1. 固定查询集：复用 vs 旧路径逐项相同（多 seed / 负坐标 / 边界） =====
		$queries = [];
		$chunks = [[-4, -4], [-1, 0], [0, 0], [2, -3], [5, 4]];
		foreach($chunks as $chunk){
			list($cx, $cz) = $chunk;
			// 与 Gorigional 每区块的两次调用完全一致。
			$queries[] = [0, $cx * 4 - 2, $cz * 4 - 2, 10, 10];
			$queries[] = [1, $cx * 16 - 1, $cz * 16 - 1, 18, 18];
		}
		// 额外的任意矩形：非 4 对齐、1 格、奇偶混合、跨原点。
		$queries[] = [0, -1, -1, 1, 1];
		$queries[] = [0, -3, 2, 7, 3];
		$queries[] = [0, 3, -5, 2, 8];
		$queries[] = [1, -2, -2, 5, 5];
		$queries[] = [1, 5, -7, 3, 11];

		$seeds = [0, 12345, -987654321];
		$forward = range(0, count($queries) - 1);
		$reverse = array_reverse($forward);
		$isolationQueries = array_slice($queries, 0, 8);
		$isolationOrder = range(0, count($isolationQueries) - 1);

		foreach($seeds as $seed){
			$expected = self::reference($seed, $queries);
			$bad = self::diffResults($expected, self::cached($seed, $queries, $forward));
			$out[] = ["forward_matches_old_seed_$seed", $bad === "", $bad === "" ? count($queries) . " 个请求逐格相同" : $bad];

			$bad = self::diffResults($expected, self::cached($seed, $queries, $reverse));
			$out[] = ["reverse_order_matches_old_seed_$seed", $bad === "", $bad === "" ? "反向顺序仍逐格相同" : $bad];
		}

		// ===== 2. 子矩形 == 大矩形切片；Voronoi 不受请求相位影响 =====
		$previous = GenLayer::isReuseEnabled();
		GenLayer::setReuseEnabled(false);
		$layers = LayerFactory::initializeAll(424242);
		$bigByRoot = [];
		foreach([0, 1] as $root){
			GenLayer::newEpoch();
			$bigByRoot[$root] = $layers[$root]->getInts(-8, -8, 16, 16);
		}
		$safeSubs = [
			[0, -7, -6, 5, 4],
			[0, -8, -8, 1, 1],
			[0, 0, 0, 1, 1],
			[0, -1, -1, 3, 3],
			[0, 7, 7, 1, 1],
			[1, -4, -4, 8, 8],
			[1, -3, -3, 5, 5],
			[1, 0, 0, 4, 4],
		];
		$bad = "";
		foreach($safeSubs as $sub){
			GenLayer::newEpoch();
			$subResult = $layers[$sub[0]]->getInts($sub[1], $sub[2], $sub[3], $sub[4]);
			$bigResult = $bigByRoot[$sub[0]];
			for($row = 0; $row < $sub[4]; ++$row){
				for($col = 0; $col < $sub[3]; ++$col){
					$bigIndex = ($sub[2] + 8 + $row) * 16 + ($sub[1] + 8 + $col);
					$subIndex = $row * $sub[3] + $col;
					if($subResult[$subIndex] !== $bigResult[$bigIndex]){
						$bad .= " root{$sub[0]}($sub[1],$sub[2],$sub[3],$sub[4]) @($col,$row)";
						break 2;
					}
				}
			}
		}
		GenLayer::setReuseEnabled($previous);
		$out[] = ["safe_subrect_equals_big_slice", $bad === "", $bad === "" ? "8 个安全子矩形与大矩形逐格一致" : ltrim($bad)];

		$out = array_merge($out, self::voronoiCoverage());

		// ===== 3. 跨 epoch 的相邻复用：整行正/反/乱序都等于旧路径 =====
		$rowChunks = [];
		for($x = -2; $x <= 2; ++$x){
			for($z = -1; $z <= 0; ++$z){
				$rowChunks[] = [$x, $z];
			}
		}
		$rowQueries = [];
		foreach($rowChunks as $chunk){
			list($cx, $cz) = $chunk;
			$rowQueries[] = [0, $cx * 4 - 2, $cz * 4 - 2, 10, 10];
			$rowQueries[] = [1, $cx * 16 - 1, $cz * 16 - 1, 18, 18];
		}
		$rowForward = range(0, count($rowQueries) - 1);
		$rowReverse = array_reverse($rowForward);
		// 固定置换：先所有 voronoi 再所有 river，打乱两层之间的交错顺序。
		$rowGrouped = [];
		for($i = 1; $i < count($rowQueries); $i += 2){
			$rowGrouped[] = $i;
		}
		for($i = 0; $i < count($rowQueries); $i += 2){
			$rowGrouped[] = $i;
		}
		$rowExpected = self::reference(777, $rowQueries);
		$bad = self::diffResults($rowExpected, self::cached(777, $rowQueries, $rowForward));
		$out[] = ["adjacent_chunks_forward", $bad === "", $bad === "" ? count($rowQueries) . " 个请求逐格相同" : $bad];
		$bad = self::diffResults($rowExpected, self::cached(777, $rowQueries, $rowReverse));
		$out[] = ["adjacent_chunks_reverse", $bad === "", $bad === "" ? "反向生成逐格相同" : $bad];
		$bad = self::diffResults($rowExpected, self::cached(777, $rowQueries, $rowGrouped));
		$out[] = ["adjacent_chunks_cross_root_order", $bad === "", $bad === "" ? "跨层交错顺序逐格相同" : $bad];

		// 统计：复用路径应确实命中包含与相邻复用。
		GenLayer::resetReuseStats();
		self::cached(777, $rowQueries, $rowForward);
		$stats = GenLayer::getReuseStats();
		$hitsOk = $stats["containmentHits"] > 0 && $stats["adjacentHits"] > 0 && $stats["fullComputes"] > 0;
		$out[] = ["reuse_stats_show_hits", $hitsOk, "containment={$stats["containmentHits"]} adjacent={$stats["adjacentHits"]} full={$stats["fullComputes"]} limit={$stats["rectLimit"]}"];

		// 包含复用的直接用例：同 epoch 先取安全大矩形，再取其子矩形。
		$containmentLayer = LayerFactory::initializeAll(9981);
		GenLayer::resetReuseStats();
		GenLayer::newEpoch();
		$containmentLayer[0]->getInts(-8, -8, 16, 16);
		$contained = $containmentLayer[0]->getInts(-3, -2, 5, 4);
		$containmentExpected = self::reference(9981, [[0, -3, -2, 5, 4]]);
		$containmentStats = GenLayer::getReuseStats();
		$out[] = ["same_epoch_contained_rect_reuses_exact_slice", $contained === $containmentExpected[0] && $containmentStats["containmentHits"] > 0,
			"包含命中={$containmentStats["containmentHits"]}，子矩形与旧路径逐格相同"];

		// ===== 4. 相邻平移链：任意 shift 都等于未复用路径 =====
		$shiftQueries = [];
		foreach([[1, -7, -5, 18, 18], [0, -5, -3, 10, 10]] as $base){
			for($shift = -12; $shift <= 12; $shift += 3){
				if($shift === 0){
					continue;
				}
				$shiftQueries[] = [$base[0], $base[1] + $shift, $base[2], $base[3], $base[4]];
				$shiftQueries[] = [$base[0], $base[1], $base[2] + $shift, $base[3], $base[4]];
			}
		}
		$shiftExpected = self::reference(31337, $shiftQueries);
		$bad = self::diffResults($shiftExpected, self::cached(31337, $shiftQueries, range(0, count($shiftQueries) - 1)));
		$out[] = ["adjacent_shift_chain_matches_old", $bad === "", $bad === "" ? count($shiftQueries) . " 个平移请求逐格相同" : $bad];

		// ===== 5. 伪随机矩形序列：任意大小/边界/顺序都等于旧路径 =====
		$rngState = 20261206;
		$rand = function($min, $max) use (&$rngState){
			$rngState = (($rngState * 1103515245) + 12345) & 0x7FFFFFFF;
			return $min + ($rngState % ($max - $min + 1));
		};
		$randomQueries = [];
		for($i = 0; $i < 24; ++$i){
			$randomQueries[] = [$rand(0, 1), $rand(-30, 30), $rand(-30, 30), $rand(1, 12), $rand(1, 12)];
		}
		$randomExpected = self::reference(5150, $randomQueries);
		$bad = self::diffResults($randomExpected, self::cached(5150, $randomQueries, range(0, count($randomQueries) - 1)));
		$out[] = ["random_rectangles_match_old", $bad === "", $bad === "" ? count($randomQueries) . " 个随机矩形逐格相同" : $bad];

		// ===== 6. 同实例换种子：清空旧 state，结果等于新种子的旧路径 =====
		GenLayer::setReuseEnabled(true);
		$shared = LayerFactory::initializeAll(111);
		GenLayer::resetReuseStats();
		GenLayer::newEpoch();
		$shared[$isolationQueries[0][0]]->getInts($isolationQueries[0][1], $isolationQueries[0][2], $isolationQueries[0][3], $isolationQueries[0][4]);

		$shared[0]->initWorldGenSeed(222);
		$shared[1]->initWorldGenSeed(222);
		$expected222 = self::reference(222, $isolationQueries);
		$bad = "";
		foreach($isolationQueries as $index => $query){
			GenLayer::newEpoch();
			if($shared[$query[0]]->getInts($query[1], $query[2], $query[3], $query[4]) !== $expected222[$index]){
				$bad .= " seed222[$index]";
			}
		}

		$shared[0]->initWorldGenSeed(111);
		$shared[1]->initWorldGenSeed(111);
		$expected111 = self::reference(111, $isolationQueries);
		foreach($isolationQueries as $index => $query){
			GenLayer::newEpoch();
			if($shared[$query[0]]->getInts($query[1], $query[2], $query[3], $query[4]) !== $expected111[$index]){
				$bad .= " seed111[$index]";
			}
		}
		$out[] = ["reseed_invalidates_retained_state", $bad === "", $bad === "" ? "111→222→111 均逐格一致" : ltrim($bad)];

		// ===== 7. 两个世界实例交错：互不串味 =====
		GenLayer::setReuseEnabled(true);
		GenLayer::resetReuseStats();
		$worldA = LayerFactory::initializeAll(-333);
		$worldB = LayerFactory::initializeAll(4444);
		$expectedA = self::reference(-333, $isolationQueries);
		$expectedB = self::reference(4444, $isolationQueries);
		$bad = "";
		foreach($isolationOrder as $index){
			$query = $isolationQueries[$index];
			GenLayer::newEpoch();
			if($worldA[$query[0]]->getInts($query[1], $query[2], $query[3], $query[4]) !== $expectedA[$index]){
				$bad .= " A[$index]";
			}
			GenLayer::newEpoch();
			if($worldB[$query[0]]->getInts($query[1], $query[2], $query[3], $query[4]) !== $expectedB[$index]){
				$bad .= " B[$index]";
			}
		}
		$out[] = ["world_instances_are_isolated", $bad === "", $bad === "" ? "交错请求后 A/B 仍各自逐格一致" : ltrim($bad)];

		// ===== 8. 内存上界：保留矩形数/格数不随访问区块增长 =====
		GenLayer::setReuseEnabled(true);
		GenLayer::resetReuseStats();
		$bounded = LayerFactory::initializeAll(20261206);
		$allLayers = self::collectLayers($bounded[1]);
		$limit = self::rectLimit();
		$bad = "";
		$maxWithRect = 0;
		$maxCells = 0;
		$scattered = [];
		for($i = 0; $i < 24; ++$i){
			$scattered[] = [$i * 7 - 40, $i * 5 - 30];
		}
		foreach($scattered as $chunk){
			list($cx, $cz) = $chunk;
			GenLayer::newEpoch();
			$bounded[0]->getInts($cx * 4 - 2, $cz * 4 - 2, 10, 10);
			GenLayer::newEpoch();
			$bounded[1]->getInts($cx * 16 - 1, $cz * 16 - 1, 18, 18);
			list($withRect, $cells, $overLimit) = self::retainedBounds($allLayers);
			$maxWithRect = max($maxWithRect, $withRect);
			$maxCells = max($maxCells, $cells);
			if($overLimit !== 0){
				$bad .= " 超限矩形:$overLimit";
			}
		}
		$layerCount = count($allLayers);
		$boundOk = $bad === "" && $maxWithRect <= $layerCount && $maxCells <= $layerCount * $limit;
		$out[] = ["retained_cache_is_bounded", $boundOk, "层数=$layerCount 保留=$maxWithRect 最多格=$maxCells 上界=" . ($layerCount * $limit)];

		// 超过 REUSE_RECT_LIMIT 的大请求不进入跨 epoch 的 lastRect。
		$large = LayerFactory::initializeAll(5);
		GenLayer::newEpoch();
		$largeResult = $large[0]->getInts(0, 0, 30, 30);
		$largeLayers = self::collectLayers($large[0]);
		list(, , $largeOver) = self::retainedBounds($largeLayers);
		$rootRectProperty = new ReflectionProperty(GenLayer::class, "lastRect");
		$rootRectProperty->setAccessible(true);
		$rootRect = $rootRectProperty->getValue($large[0]);
		$expectedLarge = self::reference(5, [[0, 0, 0, 30, 30]]);
		$out[] = ["oversized_rect_not_retained_cross_epoch", $largeResult === $expectedLarge[0] && $rootRect === null && $largeOver === 0, "900 格请求结果一致，根层 lastRect 未保留，子层均未进入跨 epoch 缓存"];

		// ===== 9. 本 epoch 候选矩形条数有界；淘汰只减复用，不影响精确 memo =====
		GenLayer::setReuseEnabled(true);
		GenLayer::resetReuseStats();
		$memoCap = self::memoRectsLimit();
		$burstQueries = [];
		for($i = 0; $i < $memoCap + 16; ++$i){
			// 彼此在 x 轴相距 20 格、宽 ≤ 6，互不包含也不相邻，每个都会新增候选。
			$burstQueries[] = [0, -4 + $i * 20, -3 + ($i % 7) * 10, 2 + ($i % 5), 2 + ($i % 4)];
		}
		$burstExpected = self::reference(24680, $burstQueries);
		$burstLayers = LayerFactory::initializeAll(24680);
		// 全部查询留在同一个 epoch 内，专门压候选矩形列表的旧增长路径。
		GenLayer::newEpoch();
		$bad = "";
		foreach($burstQueries as $index => $query){
			if($burstLayers[$query[0]]->getInts($query[1], $query[2], $query[3], $query[4]) !== $burstExpected[$index]){
				$bad .= " [$index]";
			}
		}
		$retainedCandidates = self::memoRectCount($burstLayers[0]);
		$out[] = ["memo_rect_candidates_are_bounded", $bad === "" && $retainedCandidates === $memoCap,
			"same_epoch_queries=" . count($burstQueries) . " retained=$retainedCandidates cap=$memoCap diff=" . ($bad === "" ? "none" : ltrim($bad))];

		// 第一条早已被候选列表淘汰，但 $memo 仍应精确命中：结果不重算、计数器不变。
		$statsBefore = GenLayer::getReuseStats();
		$firstAgain = $burstLayers[0]->getInts($burstQueries[0][1], $burstQueries[0][2], $burstQueries[0][3], $burstQueries[0][4]);
		$statsAfter = GenLayer::getReuseStats();
		$out[] = ["memo_rect_eviction_keeps_exact_memo", $firstAgain === $burstExpected[0] && $statsBefore === $statsAfter,
			$statsBefore === $statsAfter ? "淘汰候选后精确重复请求仍直接来自 \$memo" : "精确命中触发了重算"];

		// ===== 10. epoch 丢弃 memo 后重算一致（不依赖上一 epoch 的 memo） =====
		GenLayer::setReuseEnabled(true);
		GenLayer::resetReuseStats();
		$combo = LayerFactory::initializeAll(98765);
		$q = $queries[0];
		GenLayer::newEpoch();
		$first = $combo[$q[0]]->getInts($q[1], $q[2], $q[3], $q[4]);
		GenLayer::newEpoch();
		$far = $combo[0]->getInts(400, -400, 10, 10);
		unset($far);
		GenLayer::newEpoch();
		$again = $combo[$q[0]]->getInts($q[1], $q[2], $q[3], $q[4]);
		$expectedCombo = self::reference(98765, [$q]);
		$out[] = ["recompute_after_epoch_change", $first === $expectedCombo[0] && $again === $expectedCombo[0], "旧路径、首算、跨远点后重算三者相同"];

		GenLayer::setReuseEnabled($previousReuse);
		return $out;
	}
}
