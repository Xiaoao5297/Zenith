<?php

namespace pocketmine\entity\ai\navigation;

use pocketmine\entity\ai\control\MoveControl;
use pocketmine\entity\Mob;
use pocketmine\math\Vector3;
use pocketmine\Server;

class PathNavigate{

	private const STATE_IDLE = 0;
	private const STATE_PATH_FOLLOWING = 1;
	private const STATE_FALLBACK = 2;

	/** 每 tick 拉直视线时，最多回看多少个路点（防止长路径上每 tick 做 O(n²) 采样） */
	private const SHORTCUT_LOOKAHEAD = 12;

	/** @var Mob */
	private $entity;

	/** @var NodeEvaluator */
	private $evaluator;

	/** @var Path|null */
	private $path;

	/** @var Vector3|null */
	private $target;

	/** @var float */
	private $speed = 0.35;

	/** @var int */
	private $state = self::STATE_IDLE;

	/** @var int */
	private $retryCount = 0;

	/** @var int */
	private $recalcCooldown = 0;

	/** @var int */
	private $tickCounter = 0;

	/** @var Vector3|null 上一次进度检查的位置 */
	private $lastProgressPos;

	/** @var int */
	private $lastProgressTick = 0;

	/** @var int */
	private $horizontalRange;

	/** @var int */
	private $verticalRange;

	/** @var int */
	private $maxIterations;

	/** @var float */
	private $waterCost;

	public function __construct(Mob $entity){
		$this->entity = $entity;
		$this->evaluator = new NodeEvaluator($entity->getLevel());

		$config = Server::getInstance()->aiConfig;
		$this->horizontalRange = (int) ($config["pathfinding-range"] ?? 32);
		$this->verticalRange = (int) ($config["pathfinding-vertical-range"] ?? 8);
		$this->maxIterations = (int) ($config["pathfinding-max-iterations"] ?? 800);
		$this->waterCost = (float) ($config["pathfinding-water-cost"] ?? 2.0);

		// blockedTicks 统一由 MoveControl 计数（它才是真正施加 motion 的一层），
		// 这里只接收“连续被挡”的回调，避免两处各记一份导致重算时机翻倍。
		$this->entity->getMoveControl()->setBlockedHandler(function(MoveControl $control) : void{
			if($this->state === self::STATE_PATH_FOLLOWING){
				$this->recalculatePath();
			}elseif($this->state === self::STATE_FALLBACK){
				$this->clearPath();
			}
		});
	}

	/**
	 * 设置寻路目标，由 Behavior 调用。
	 * 目标没有明显移动时不会每 tick 重算路径。
	 */
	public function moveTo(Vector3 $target, float $speed) : void{
		if(!$this->entity->isBehaviorsEnabled()){
			return;
		}

		$this->target = $target;
		$this->speed = $speed;

		if($this->state === self::STATE_FALLBACK){
			return;
		}

		if($this->state === self::STATE_PATH_FOLLOWING){
			if($this->path !== null and !$this->path->isDone()){
				$end = $this->path->getEndPoint();
				if($end !== null and $end->distance($target) <= 1.5){
					return;
				}
				if($this->recalcCooldown > 0){
					--$this->recalcCooldown;
					return;
				}
				$this->recalculatePath();
				$this->recalcCooldown = 10;
				return;
			}

			if($this->entity->distance($target) < 1.0){
				$this->clearPath();
				return;
			}
			if($this->recalcCooldown > 0){
				--$this->recalcCooldown;
				return;
			}
			$this->recalculatePath();
			$this->recalcCooldown = 10;
			return;
		}

		$this->state = self::STATE_PATH_FOLLOWING;
		$this->retryCount = 0;
		$this->recalculatePath();
	}

	/**
	 * 由 Mob::onUpdate() 每 tick 调用
	 */
	public function update() : void{
		if($this->state === self::STATE_IDLE){
			return;
		}

		++$this->tickCounter;

		if($this->state === self::STATE_PATH_FOLLOWING){
			$this->updatePathFollowing();
		}elseif($this->state === self::STATE_FALLBACK){
			$this->updateFallback();
		}
	}

	private function updatePathFollowing() : void{
		if($this->path === null or $this->path->isDone()){
			if($this->target !== null and $this->entity->distance($this->target) > 1.0){
				$this->recalculatePath();
			}else{
				$this->clearPath();
			}
			return;
		}

		$pos = $this->entity->getPosition();
		$this->checkStuck($pos);
		if($this->state !== self::STATE_PATH_FOLLOWING){
			return;
		}

		$waypoint = $this->path->getCurrentPoint();
		if($waypoint === null){
			$this->clearPath();
			return;
		}

		// 宽实体也不能在还没到拐角时跳过路点。
		$advanceDistance = min(0.6, max(0.4, $this->entity->width / 2));
		while(($waypoint = $this->path->getCurrentPoint()) !== null){
			$horizontal = sqrt(($waypoint->x - $pos->x) ** 2 + ($waypoint->z - $pos->z) ** 2);
			$vertical = abs($waypoint->y - $pos->y);
			if($horizontal >= $advanceDistance or $vertical > 0.55){
				break;
			}
			$this->path->advance();
		}

		if($this->path->isDone()){
			if($this->target !== null and $this->entity->distance($this->target) > 1.0){
				$this->recalculatePath();
			}else{
				$this->clearPath();
			}
			return;
		}

		// 原版每 tick 都从实体当前位置做一次视线拉直（PathNavigate.func_75508_h）。
		// 只在推进路点时做会让 A* 的 90 度折线保留下来，到拐角才突然改方向。
		$this->tryShortcut($pos);

		$waypoint = $this->path->getCurrentPoint();
		if($waypoint === null){
			$this->clearPath();
			return;
		}

		$this->moveToward($waypoint);
	}

	private function updateFallback() : void{
		if($this->target === null){
			$this->clearPath();
			return;
		}

		$pos = $this->entity->getPosition();
		$dx = $this->target->x - $pos->x;
		$dz = $this->target->z - $pos->z;
		$len = sqrt($dx * $dx + $dz * $dz);

		if($len < 0.8){
			$this->clearPath();
			return;
		}

		$dx /= $len;
		$dz /= $len;

		// 身体始终朝移动方向转（头由 look 行为单独控制，不再和移动抢 yaw）
		$this->turnToward(-atan2($dx, $dz) * (180 / M_PI));

		// 只声明目标，motion 由 MoveControl 每 tick 统一施加；
		// 被挡计数也在 MoveControl 里，这里不再重复。
		$this->entity->getMoveControl()->setWantedPosition($this->target, $this->speed);
	}

	private function moveToward(Vector3 $waypoint) : void{
		$pos = $this->entity->getPosition();
		$dx = $waypoint->x - $pos->x;
		$dy = $waypoint->y - $pos->y;
		$dz = $waypoint->z - $pos->z;

		$horizontalDist = sqrt($dx * $dx + $dz * $dz);
		if($horizontalDist <= 0.35){
			// 已经贴到路点上，本 tick 不再施加水平速度：
			// 否则下一 tick 的方向会指回路点另一侧，表现为“走一步退半步”。
			return;
		}

		// 平滑转向，每 tick 最多 30 度；有 LOOK 行为时让 lookAt 控制朝向
		// 身体始终朝移动方向转（头由 look 行为单独控制，不再和移动抢 yaw）
		$this->turnToward(-atan2($dx, $dz) * (180 / M_PI));

		// 只声明目标，motion 由 MoveControl 每 tick 统一施加（含水中 0.3 系数）。
		// 被挡计数交给 MoveControl::blockedHandler，避免与导航层重复计数。
		$this->entity->getMoveControl()->setWantedPosition($waypoint, $this->speed);
	}

	private function turnToward(float $targetYaw) : void{
		$delta = $targetYaw - $this->entity->yaw;
		while($delta > 180){
			$delta -= 360;
		}
		while($delta < -180){
			$delta += 360;
		}
		if($delta > 30){
			$delta = 30;
		}elseif($delta < -30){
			$delta = -30;
		}
		$this->entity->yaw = $this->normalizeAngle($this->entity->yaw + $delta);
	}

	private function normalizeAngle(float $angle) : float{
		while($angle > 180){
			$angle -= 360;
		}
		while($angle < -180){
			$angle += 360;
		}
		return $angle;
	}

	/**
	 * 每 100 tick 检查一次是否真的在前进。
	 * 比“5 tick 位移小于 0.1 就重算”稳定得多。
	 */
	private function checkStuck(Vector3 $pos) : void{
		if($this->lastProgressPos === null){
			$this->lastProgressPos = new Vector3($pos->x, $pos->y, $pos->z);
			$this->lastProgressTick = $this->tickCounter;
			return;
		}

		if($this->tickCounter - $this->lastProgressTick < 100){
			return;
		}

		if($pos->distance($this->lastProgressPos) < 1.5){
			$this->lastProgressPos = new Vector3($pos->x, $pos->y, $pos->z);
			$this->lastProgressTick = $this->tickCounter;
			$this->recalculatePath();
			return;
		}

		$this->lastProgressPos = new Vector3($pos->x, $pos->y, $pos->z);
		$this->lastProgressTick = $this->tickCounter;
	}

	/**
	 * 从当前实体位置往回找最远的可视路点，直接跳过去，避免贴着 A* 折线走。
	 *
	 * 对应原版 PathNavigate.func_75508_h()：每 tick 都从实体当前位置做视线检查，
	 * 而不是等到走进某个路点半径才做。这样直角折线会在转弯前就被拉直。
	 */
	private function tryShortcut(Vector3 $from) : void{
		if($this->path === null){
			return;
		}
		$points = $this->path->getPoints();
		$count = count($points);
		$index = $this->path->getCurrentIndex();
		if($index >= $count - 1){
			return;
		}

		// 先试路径终点：开阔地形一步到位；被墙挡住时只在附近回看，
		// 避免超长路径上每个候选点都做一次逐格采样。
		$end = $count - 1;
		if($this->canMoveDirectly($from, $points[$end])){
			$this->path->setCurrentIndex($end);
			return;
		}

		$limit = min($end - 1, $index + self::SHORTCUT_LOOKAHEAD);
		for($i = $limit; $i > $index; --$i){
			if($this->canMoveDirectly($from, $points[$i])){
				$this->path->setCurrentIndex($i);
				return;
			}
		}
	}

	/**
	 * 寻路需要预留的身体层数。
	 *
	 * Mob 使用自己的 getBodyLayers()（末影人 3 层，普通生物 2 层）；
	 * 测试桩等非 Mob 实体回退到碰撞箱高度。
	 *
	 * @return float
	 */
	private function getBodyLayers() : float{
		if($this->entity instanceof Mob){
			return $this->entity->getBodyLayers();
		}

		return max(1, (int) ceil($this->entity->height));
	}

	private function canMoveDirectly(Vector3 $from, Vector3 $to) : bool{
		$dx = $to->x - $from->x;
		$dy = $to->y - $from->y;
		$dz = $to->z - $from->z;
		$horizontal = sqrt($dx * $dx + $dz * $dz);
		if(abs($dy) > 0.55){
			return false;
		}
		if($horizontal < 0.001){
			return true;
		}

		$width = $this->entity->width;
		$steps = max(1, (int) ceil($horizontal / 0.25));
		$height = $this->getBodyLayers();

		for($i = 1; $i <= $steps; ++$i){
			$t = $i / $steps;
			if($this->evaluator->findGroundY($from->x + $dx * $t, $from->y, $from->z + $dz * $t, $height, $width, 0.51, 0.51) === null){
				return false;
			}
		}

		return true;
	}

	/**
	 * A* 寻路计算
	 */
	private function recalculatePath() : void{
		if($this->target === null){
			$this->fallbackToStraight();
			return;
		}

		++$this->retryCount;
		$from = $this->entity->getPosition();
		$to = $this->target;
		$entityHeight = $this->getBodyLayers();

		if($this->posKey($from) === $this->posKey($to) or $this->entity->distance($this->target) < 1.0){
			$this->clearPath();
			return;
		}

		$result = $this->findPath($from, $to, $entityHeight, $this->entity->width);

		if($result !== null and $result->getPointCount() > 0){
			if($result->isPartial() and $this->retryCount >= 2){
				$this->fallbackToStraight();
				return;
			}

			$this->path = $result;
			$this->state = self::STATE_PATH_FOLLOWING;
			if(!$result->isPartial()){
				$this->retryCount = 0;
			}
			$this->lastProgressPos = new Vector3($this->entity->x, $this->entity->y, $this->entity->z);
			$this->lastProgressTick = $this->tickCounter;
			$this->tryShortcut($this->entity->getPosition());
			return;
		}

		if($this->retryCount < 2){
			return;
		}

		$this->fallbackToStraight();
	}

	private function fallbackToStraight() : void{
		$this->path = null;
		$this->state = self::STATE_FALLBACK;
		$this->retryCount = 0;
	}

	public function clearPath() : void{
		$this->path = null;
		$this->target = null;
		$this->state = self::STATE_IDLE;
		// 同时取消 MoveControl 里残留的目标，否则清空路径后生物还会再走一小段。
		$this->entity->getMoveControl()->clearWanted();
		$this->retryCount = 0;
		$this->recalcCooldown = 0;
		$this->lastProgressPos = null;
		$this->lastProgressTick = 0;
	}

	public function hasPath() : bool{
		return $this->path !== null and !$this->path->isDone();
	}

	public function isDone() : bool{
		if($this->state === self::STATE_IDLE){
			return true;
		}
		// FALLBACK 状态没有 Path，但仍在直线移动，不能算完成
		if($this->state === self::STATE_FALLBACK){
			return false;
		}
		return $this->path === null or $this->path->isDone();
	}

	public function getTarget() : ?Vector3{
		return $this->target;
	}

	/**
	 * A* 搜索算法
	 * @return Path|null
	 */
	private function findPath(Vector3 $from, Vector3 $to, float $entityHeight, float $width) : ?Path{
		// 缓存只在本次同步搜索内有效；世界在调用期间不会更新。
		$groundCache = [];
		$costCache = [];

		$startKey = $this->posKey($from);
		$goalKey = $this->posKey($to);

		if($startKey === $goalKey){
			return null;
		}

		[$sx, $sy, $sz] = $this->keyPos($startKey);
		[$gx, $gy, $gz] = $this->keyPos($goalKey);
		if($this->getCachedGroundY($groundCache, $gx + 0.5, $gy, $gz + 0.5, $entityHeight, $width, 0.0, 0.999) === null){
			return null;
		}
		$open = new \SplPriorityQueue();
		$open->setExtractFlags(\SplPriorityQueue::EXTR_BOTH);

		$gScore = [$startKey => 0.0];
		$cameFrom = [];
		$closed = [];

		$startH = $this->heuristic($sx, $sy, $sz, $gx, $gy, $gz);
		$open->insert($startKey, -$startH);

		$closestKey = $startKey;
		$closestH = $startH;
		$iterations = 0;

		while(!$open->isEmpty()){
			if(++$iterations > $this->maxIterations){
				break;
			}

			$item = $open->extract();
			$currentKey = $item["data"];
			if(isset($closed[$currentKey])){
				continue;
			}
			$closed[$currentKey] = true;

			[$cx, $cy, $cz] = $this->keyPos($currentKey);
			$currentH = $this->heuristic($cx, $cy, $cz, $gx, $gy, $gz);
			if($currentH < $closestH){
				$closestH = $currentH;
				$closestKey = $currentKey;
			}

			if($currentKey === $goalKey){
				return $this->reconstructPath($cameFrom, $currentKey, $entityHeight, $width, false, $groundCache);
			}

			foreach($this->getNeighbors($cx, $cy, $cz, $entityHeight, $width, $groundCache) as $neighbor){
				[$nx, $ny, $nz] = $neighbor;

				if(abs($nx - $sx) > $this->horizontalRange or
				   abs($nz - $sz) > $this->horizontalRange or
				   abs($ny - $sy) > $this->verticalRange){
					continue;
				}

				$neighborKey = $this->posKeyFromInt($nx, $ny, $nz);
				if(isset($closed[$neighborKey])){
					continue;
				}

				$moveCost = $ny > $cy ? 1.5 : ($ny < $cy ? 1.2 : 1.0);
				$blockCost = $this->getCachedCost($costCache, $neighborKey, $nx, $ny, $nz);
				$tentativeG = $gScore[$currentKey] + $moveCost * $blockCost;

				if(!isset($gScore[$neighborKey]) or $tentativeG < $gScore[$neighborKey]){
					$cameFrom[$neighborKey] = $currentKey;
					$gScore[$neighborKey] = $tentativeG;
					$f = $tentativeG + $this->heuristic($nx, $ny, $nz, $gx, $gy, $gz);
					$open->insert($neighborKey, -$f);
				}
			}
		}

		// 找不到完整路径时，返回通往“离目标最近节点”的部分路径
		if($closestKey !== $startKey){
			return $this->reconstructPath($cameFrom, $closestKey, $entityHeight, $width, true, $groundCache);
		}

		return null;
	}

	/**
	 * 获取邻居节点（4 方向 + 上下一格）
	 */
	private function getNeighbors(int $x, int $y, int $z, float $entityHeight, float $width, array &$groundCache) : array{
		$neighbors = [];
		$dirs = [[1, 0], [-1, 0], [0, 1], [0, -1]];
		$ground = $this->getCachedGroundY($groundCache, $x + 0.5, $y, $z + 0.5, $entityHeight, $width, 0.0, 0.999) ?? $y;

		foreach($dirs as [$dx, $dz]){
			$nx = $x + $dx;
			$nz = $z + $dz;

			$next = $this->getCachedGroundY($groundCache, $nx + 0.5, $ground, $nz + 0.5, $entityHeight, $width, 1.0, 1.0);
			if($next === null){
				continue;
			}
			$upper = max($ground, $next);
			if(($ground < $next and !$this->evaluator->isBodyClear($x + 0.5, $upper, $z + 0.5, $entityHeight, $width))
				or ($ground > $next and !$this->evaluator->isBodyClear($nx + 0.5, $upper, $nz + 0.5, $entityHeight, $width))
				or !$this->evaluator->isBodyClear(($x + $nx + 1) / 2, $upper, ($z + $nz + 1) / 2, $entityHeight, $width)){
				continue;
			}
			$neighbors[] = [$nx, (int) ceil($next), $nz];
		}

		return $neighbors;
	}

	/**
	 * 单次搜索内复用 findGroundY 结果。
	 * 世界在同步搜索期间不会变化，相同参数的查询结果必然相同。
	 *
	 * 键用二进制 double 拼接，避免 string 转换受 ini precision 影响而把
	 * 不同的分数高度（如 64.1 与 64.2）混成同一个缓存项。
	 */
	private function getCachedGroundY(array &$cache, float $x, float $y, float $z, float $height, float $width, float $maxRise, float $maxDrop) : ?float{
		$key = "g" . pack('d*', $x, $y, $z, $height, $width, $maxRise, $maxDrop);
		if(!array_key_exists($key, $cache)){
			$cache[$key] = $this->evaluator->findGroundY($x, $y, $z, $height, $width, $maxRise, $maxDrop);
		}
		return $cache[$key];
	}

	/**
	 * 单次搜索内复用同一节点的移动代价（getBlockId -> getCost）。
	 */
	private function getCachedCost(array &$cache, string $key, int $x, int $y, int $z) : float{
		if(!array_key_exists($key, $cache)){
			$cache[$key] = $this->evaluator->getCost($x, $y, $z, $this->waterCost);
		}
		return $cache[$key];
	}

	/**
	 * 启发式距离（octile + 垂直），直接用整数节点坐标，避免每个邻居构造 Vector3。
	 */
	private function heuristic(int $ax, int $ay, int $az, int $bx, int $by, int $bz) : float{
		$dx = abs($ax - $bx);
		$dz = abs($az - $bz);
		$dy = abs($ay - $by);
		return max($dx, $dz) + 0.5 * min($dx, $dz) + $dy;
	}

	/**
	 * 从 cameFrom 重建路径
	 */
	private function reconstructPath(array $cameFrom, string $currentKey, float $height, float $width, bool $partial, array &$groundCache) : Path{
		$points = [];
		$key = $currentKey;

		while(isset($cameFrom[$key])){
			[$x, $y, $z] = $this->keyPos($key);
			$ground = $this->getCachedGroundY($groundCache, $x + 0.5, $y, $z + 0.5, $height, $width, 0.0, 0.999);
			array_unshift($points, new Vector3($x + 0.5, $ground !== null && $ground < $y ? $ground : $y, $z + 0.5));
			$key = $cameFrom[$key];
		}

		// cameFrom 链在起点处结束，循环不会把起点加入 points，
		// 因此这里不需要再移除第一个路点。
		return new Path($points, $partial);
	}

	private function posKey(Vector3 $pos) : string{
		return $this->posKeyFromInt((int) floor($pos->x), (int) ceil($pos->y - 0.00001), (int) floor($pos->z));
	}

	private function posKeyFromInt(int $x, int $y, int $z) : string{
		return $x . ',' . $y . ',' . $z;
	}

	private function keyPos(string $key) : array{
		$parts = explode(',', $key);
		return [(int) $parts[0], (int) $parts[1], (int) $parts[2]];
	}
}
