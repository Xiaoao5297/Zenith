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
 * A* 单次搜索内重复查询的离线回归测试。
 *
 * 背景：PathNavigate::findPath() 在同步搜索内会对同一个邻居反复取移动代价，
 * 重建路径时也会重新查已经查过的承托高度。优化后这些结果在单次搜索内复用，
 * 但路径、平局顺序、部分路径和世界更新后的结果必须与旧实现逐点一致。
 *
 * 用子类 NodeEvaluator 统计 PathNavigate 发出的现有公开调用：
 * - 不依赖任何新增的 NodeEvaluator 接口或计数器；
 * - 缓存只活在单次搜索内，不能跨搜索复用。
 */
spl_autoload_register(function($class){
	$prefix = "pocketmine\\";
	if(strpos($class, $prefix) !== 0){
		return;
	}
	$path = dirname(__DIR__) . "/src/pocketmine/" . str_replace("\\", "/", substr($class, strlen($prefix))) . ".php";
	if(is_file($path)){
		require_once $path;
	}
});

use pocketmine\block\Block;
use pocketmine\entity\ai\navigation\NodeEvaluator;
use pocketmine\entity\ai\navigation\Path;
use pocketmine\entity\ai\navigation\PathNavigate;
use pocketmine\level\Level;
use pocketmine\level\Position;
use pocketmine\math\Vector3;

/**
 * 只提供方块查询的桩 Level；$solidFn 用来搭墙。
 */
class PathSearchPerfLevel extends Level{

	/** @var callable (x, z) => 地面 y */
	public $groundFn;

	/** @var callable|null (x, y, z) => bool */
	public $solidFn;

	public function __construct($groundFn, $solidFn = null){
		$this->groundFn = $groundFn;
		$this->solidFn = $solidFn;
	}

	public function getBlockIdAt(int $x, int $y, int $z) : int{
		if($this->solidFn !== null and ($this->solidFn)($x, $y, $z)){
			return 1;
		}
		return $y < ($this->groundFn)($x, $z) ? 1 : 0;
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

/**
 * 记录 PathNavigate 对 NodeEvaluator 现有公开方法的调用次数。
 */
class PathSearchPerfEvaluator extends NodeEvaluator{

	/** @var string[] */
	public $findGroundCalls = [];

	/** @var string[] */
	public $costCalls = [];

	public function findGroundY(float $x, float $y, float $z, float $height, float $width, float $maxRise, float $maxDrop) : ?float{
		$this->findGroundCalls[] = $x . ',' . $y . ',' . $z . ',' . $height . ',' . $width . ',' . $maxRise . ',' . $maxDrop;
		return parent::findGroundY($x, $y, $z, $height, $width, $maxRise, $maxDrop);
	}

	public function getCost(int $x, int $y, int $z, float $waterCost = 2.0) : float{
		$this->costCalls[] = $x . ',' . $y . ',' . $z;
		return parent::getCost($x, $y, $z, $waterCost);
	}

	public function resetCalls() : void{
		$this->findGroundCalls = [];
		$this->costCalls = [];
	}
}

/**
 * 用 y 派生一个人造结果，专门验证缓存键是否受 ini precision 影响。
 */
class PathSearchPrecisionEvaluator extends NodeEvaluator{

	/** @var int */
	public $calls = 0;

	public function findGroundY(float $x, float $y, float $z, float $height, float $width, float $maxRise, float $maxDrop) : ?float{
		++$this->calls;
		return $y + 0.125;
	}
}

class PathSearchPerformanceTest{

	private static function near(float $a, float $b) : bool{
		return abs($a - $b) < 0.000001;
	}

	/**
	 * 绕过 PathNavigate::__construct()（它读取 Server），只注入 findPath() 需要的字段。
	 *
	 * @return array{0: PathNavigate, 1: PathSearchPerfEvaluator}
	 */
	private static function newNavigator(Level $level, int $horizontalRange = 32) : array{
		$class = new \ReflectionClass(PathNavigate::class);
		$nav = $class->newInstanceWithoutConstructor();
		$evaluator = new PathSearchPerfEvaluator($level);

		$set = function(string $name, $value) use ($class, $nav) : void{
			$prop = $class->getProperty($name);
			$prop->setAccessible(true);
			$prop->setValue($nav, $value);
		};

		$set("evaluator", $evaluator);
		$set("horizontalRange", $horizontalRange);
		$set("verticalRange", 8);
		$set("maxIterations", 800);
		$set("waterCost", 2.0);

		return [$nav, $evaluator];
	}

	private static function setPrivate(PathNavigate $nav, string $name, $value) : void{
		$prop = (new \ReflectionClass(PathNavigate::class))->getProperty($name);
		$prop->setAccessible(true);
		$prop->setValue($nav, $value);
	}

	/**
	 * 直接调用私有缓存方法，检查键是否与 ini precision 无关。
	 */
	private static function cachedGround(PathNavigate $nav, array &$cache, float $x, float $y, float $z, float $height, float $width, float $maxRise, float $maxDrop) : ?float{
		$method = (new \ReflectionClass(PathNavigate::class))->getMethod("getCachedGroundY");
		$method->setAccessible(true);
		$closure = $method->getClosure($nav);
		return $closure($cache, $x, $y, $z, $height, $width, $maxRise, $maxDrop);
	}

	private static function findPath(PathNavigate $nav, Vector3 $from, Vector3 $to, float $width = 0.6) : ?Path{
		$method = (new \ReflectionClass(PathNavigate::class))->getMethod("findPath");
		$method->setAccessible(true);
		/** @var Path|null $path */
		$path = $method->invoke($nav, $from, $to, 1.8, $width);
		return $path;
	}

	private static function pathString(?Path $path) : string{
		if($path === null){
			return "null";
		}
		$parts = [];
		foreach($path->getPoints() as $point){
			$parts[] = $point->x . ":" . $point->y . ":" . $point->z;
		}
		return implode(";", $parts);
	}

	/**
	 * 一次搜索内，同一参数的 findGroundY / 同一节点的 getCost 不应重复。
	 */
	private static function noDuplicateCalls(PathSearchPerfEvaluator $evaluator) : bool{
		return count($evaluator->findGroundCalls) === count(array_unique($evaluator->findGroundCalls))
			&& count($evaluator->costCalls) === count(array_unique($evaluator->costCalls));
	}

	private static function queryDetail(PathSearchPerfEvaluator $evaluator) : string{
		return "findGround=" . count($evaluator->findGroundCalls)
			. " (unique " . count(array_unique($evaluator->findGroundCalls)) . ")"
			. ", getCost=" . count($evaluator->costCalls)
			. " (unique " . count(array_unique($evaluator->costCalls)) . ")";
	}

	public static function run() : array{
		$out = [];

		if(Block::$fullList === null){
			Block::init();
		}

		// ===== 1. 平地：路径不变，重复查询被复用 =====
		$flat = new PathSearchPerfLevel(function(int $x, int $z) : int{
			return 64;
		});
		[$nav, $evaluator] = self::newNavigator($flat);
		$path = self::findPath($nav, new Vector3(0.5, 64, 0.5), new Vector3(6.5, 64, 0.5));
		$expected = "1.5:64:0.5;2.5:64:0.5;3.5:64:0.5;4.5:64:0.5;5.5:64:0.5;6.5:64:0.5";
		$out[] = ["flat_path_unchanged", self::pathString($path) === $expected,
			"路径 = " . self::pathString($path)];
		$out[] = ["flat_queries_memoized", self::noDuplicateCalls($evaluator),
			self::queryDetail($evaluator) . "（旧实现 findGround=37）"];
		$out[] = ["flat_ground_calls_in_range", count($evaluator->findGroundCalls) === 27,
			"findGround 调用 = " . count($evaluator->findGroundCalls) . "（旧实现 37）"];

		// ===== 2. 斜向平局：逐点结果与旧实现一致 =====
		$diagonal = new PathSearchPerfLevel(function(int $x, int $z) : int{
			return 64;
		});
		[$diagonalNav, $diagonalEvaluator] = self::newNavigator($diagonal);
		$diagonalPath = self::findPath($diagonalNav, new Vector3(0.5, 64, 0.5), new Vector3(3.5, 64, 3.5));
		$expected = "1.5:64:0.5;1.5:64:1.5;1.5:64:2.5;2.5:64:2.5;3.5:64:2.5;3.5:64:3.5";
		$out[] = ["diagonal_tie_path_unchanged", self::pathString($diagonalPath) === $expected,
			"路径 = " . self::pathString($diagonalPath)];
		$out[] = ["diagonal_queries_memoized", self::noDuplicateCalls($diagonalEvaluator),
			self::queryDetail($diagonalEvaluator) . "（旧实现 findGround=82, getCost=38）"];
		$out[] = ["diagonal_cost_calls_reduced",
			count($diagonalEvaluator->costCalls) === 29 and count($diagonalEvaluator->findGroundCalls) === 46,
			"findGround=" . count($diagonalEvaluator->findGroundCalls) . ", getCost=" . count($diagonalEvaluator->costCalls)
			. "（旧实现 82 / 38）"];

		// ===== 3. 绕墙：路径不变，查询减少 =====
		$walled = new PathSearchPerfLevel(
			function(int $x, int $z) : int{
				return 64;
			},
			function(int $x, int $y, int $z) : bool{
				return $x === 3 and $z >= -2 and $z <= 2 and $y >= 64 and $y <= 66;
			}
		);
		[$wallNav, $wallEvaluator] = self::newNavigator($walled);
		$wallPath = self::findPath($wallNav, new Vector3(0.5, 64, 0.5), new Vector3(5.5, 64, 0.5));
		$expected = "1.5:64:0.5;2.5:64:0.5;2.5:64:-0.5;2.5:64:-1.5;2.5:64:-2.5;3.5:64:-2.5;4.5:64:-2.5;4.5:64:-1.5;4.5:64:-0.5;5.5:64:-0.5;5.5:64:0.5";
		$out[] = ["wall_path_unchanged", self::pathString($wallPath) === $expected,
			"路径 = " . self::pathString($wallPath)];
		$out[] = ["wall_queries_memoized", self::noDuplicateCalls($wallEvaluator),
			self::queryDetail($wallEvaluator) . "（旧实现 findGround=252, getCost=109）"];
		$out[] = ["wall_queries_reduced",
			count($wallEvaluator->findGroundCalls) === 129 and count($wallEvaluator->costCalls) === 74,
			"findGround=" . count($wallEvaluator->findGroundCalls) . ", getCost=" . count($wallEvaluator->costCalls)
			. "（旧实现 252 / 109）"];

		// ===== 4. 迭代预算不变：限制次数时仍返回部分路径 =====
		$budgetLevel = new PathSearchPerfLevel(function(int $x, int $z) : int{
			return 64;
		});
		[$budgetNav, $budgetEvaluator] = self::newNavigator($budgetLevel);
		self::setPrivate($budgetNav, "maxIterations", 5);
		$budgetPath = self::findPath($budgetNav, new Vector3(0.5, 64, 0.5), new Vector3(20.5, 64, 0.5));
		$out[] = ["iteration_budget_still_respected",
			$budgetPath !== null and $budgetPath->isPartial() and $budgetPath->getPointCount() <= 5,
			$budgetPath === null ? "null"
				: ($budgetPath->isPartial() ? "partial" : "full") . " 路点数=" . $budgetPath->getPointCount()];
		$out[] = ["iteration_budget_queries_memoized", self::noDuplicateCalls($budgetEvaluator),
			self::queryDetail($budgetEvaluator)];

		// ===== 5. 部分路径：结果不变，重复搜索仍确定且不串缓存 =====
		$blocked = new PathSearchPerfLevel(
			function(int $x, int $z) : int{
				return 64;
			},
			function(int $x, int $y, int $z) : bool{
				return $x === 3 and $y >= 64 and $y <= 66;
			}
		);
		[$partialNav, $partialEvaluator] = self::newNavigator($blocked, 5);
		$partialPath = self::findPath($partialNav, new Vector3(0.5, 64, 0.5), new Vector3(5.5, 64, 0.5));
		$out[] = ["partial_path_unchanged",
			$partialPath !== null and $partialPath->isPartial()
				and self::pathString($partialPath) === "1.5:64:0.5;2.5:64:0.5",
			($partialPath === null ? "null" : ($partialPath->isPartial() ? "partial " : "full ") . self::pathString($partialPath))];
		$firstFindCalls = count($partialEvaluator->findGroundCalls);
		$firstCostCalls = count($partialEvaluator->costCalls);
		$out[] = ["partial_queries_memoized", self::noDuplicateCalls($partialEvaluator),
			self::queryDetail($partialEvaluator) . "（旧实现 findGround=443, getCost=157）"];
		$out[] = ["partial_queries_reduced", $firstFindCalls === 215 and $firstCostCalls === 87,
			"findGround=" . $firstFindCalls . ", getCost=" . $firstCostCalls . "（旧实现 443 / 157）"];

		$partialEvaluator->resetCalls();
		$partialAgain = self::findPath($partialNav, new Vector3(0.5, 64, 0.5), new Vector3(5.5, 64, 0.5));
		$out[] = ["partial_repeat_deterministic", self::pathString($partialAgain) === self::pathString($partialPath),
			"再次搜索路径 = " . self::pathString($partialAgain)];
		$out[] = ["partial_repeat_query_counts_stable",
			self::noDuplicateCalls($partialEvaluator)
				and count($partialEvaluator->findGroundCalls) === $firstFindCalls
				and count($partialEvaluator->costCalls) === $firstCostCalls,
			"再次搜索 " . self::queryDetail($partialEvaluator) . "（首次 " . $firstFindCalls . " / " . $firstCostCalls . "）"];

		// ===== 6. 世界更新后：缓存只在单次搜索内有效 =====
		$raised = false;
		$mutable = new PathSearchPerfLevel(function(int $x, int $z) use (&$raised) : int{
			return ($raised and $x >= 3) ? 65 : 64;
		});
		[$mutableNav, $mutableEvaluator] = self::newNavigator($mutable);
		$before = self::findPath($mutableNav, new Vector3(0.5, 64, 0.5), new Vector3(5.5, 64, 0.5));
		$beforeEnd = $before !== null ? $before->getEndPoint() : null;

		$raised = true;
		$staleTarget = self::findPath($mutableNav, new Vector3(0.5, 64, 0.5), new Vector3(5.5, 64, 0.5));
		$mutableEvaluator->resetCalls();
		$after = self::findPath($mutableNav, new Vector3(0.5, 64, 0.5), new Vector3(5.5, 65, 0.5));
		$afterEnd = $after !== null ? $after->getEndPoint() : null;
		$out[] = ["world_update_invalidates_ground_cache",
			$beforeEnd !== null and self::near($beforeEnd->y, 64.0)
				and $staleTarget === null
				and $afterEnd !== null and self::near($afterEnd->y, 65.0),
			"更新前终点 y=" . ($beforeEnd === null ? "null" : $beforeEnd->y)
				. ", 抬高后旧目标=" . ($staleTarget === null ? "null" : self::pathString($staleTarget))
				. ", 新目标终点 y=" . ($afterEnd === null ? "null" : $afterEnd->y)];
		$out[] = ["world_update_queries_still_memoized", self::noDuplicateCalls($mutableEvaluator),
			self::queryDetail($mutableEvaluator)];

		// ===== 7. ini precision 不应把不同的分数承托高度混成同一缓存项 =====
		$oldPrecision = ini_get("precision");
		try{
			foreach([1, 2] as $precision){
				ini_set("precision", (string) $precision);

				$probeLevel = new PathSearchPerfLevel(function(int $x, int $z) : int{
					return 64;
				});
				[$probeNav, ] = self::newNavigator($probeLevel);
				$probeEvaluator = new PathSearchPrecisionEvaluator($probeLevel);
				self::setPrivate($probeNav, "evaluator", $probeEvaluator);

				$cache = [];
				$first = self::cachedGround($probeNav, $cache, 0.5, 64.1, 0.5, 1.8, 0.6, 0.0, 0.999);
				$second = self::cachedGround($probeNav, $cache, 0.5, 64.2, 0.5, 1.8, 0.6, 0.0, 0.999);

				$legacyKey = function(float $y) : string{
					return 0.5 . ',' . $y . ',' . 0.5 . ',' . 1.8 . ',' . 0.6 . ',' . 0.0 . ',' . 0.999;
				};
				$out[] = [
					"precision_" . $precision . "_key_is_exact",
					$first !== null and $second !== null
						and self::near($first, 64.225) and self::near($second, 64.325)
						and $probeEvaluator->calls === 2,
					"precision=$precision 第一次=" . ($first === null ? "null" : sprintf("%.6f", $first))
						. ", 第二次=" . ($second === null ? "null" : sprintf("%.6f", $second))
						. ", 求值次数=" . $probeEvaluator->calls
						. ", 旧字符串键是否混用=" . ($legacyKey(64.1) === $legacyKey(64.2) ? "是" : "否")
				];
			}
		}finally{
			ini_set("precision", $oldPrecision);
		}

		return $out;
	}
}
