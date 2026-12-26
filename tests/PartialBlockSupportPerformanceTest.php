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

use pocketmine\block\Block;
use pocketmine\entity\Entity;
use pocketmine\level\Level;
use pocketmine\level\Position;
use pocketmine\math\AxisAlignedBB;
use pocketmine\math\Math;
use pocketmine\math\Vector3;

/**
 * 部分方块支撑恢复的性能回归。
 *
 * 优化只做等价变形：只有精确的 Level::class 使用整数 getBlockAt() 热路径，
 * 改写 getBlock() 的子类继续走原 getBlock(new Vector3)。不做高度夹紧，
 * 因为旧实现先查 blockCache 再看高度，子类也可能合成越界方块。当候选
 * 顶面不可能超过已记录的最高支撑时，仅对精确 Level 跳过 canOccupy 查询。
 *
 * 这里内置一份未优化的参考实现，对半砖、上下半砖、楼梯、负坐标、世界
 * 上下边界等场景做新旧差分；子类路径验证查询数与结果不变，精确 Level
 * 路径验证 getBlockAt() 与 getBlock() 的缓存/越界语义一致。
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

class PartialBlockSupportTestLevel extends Level{

	/** @var int[] "x:y:z" => [id, meta] */
	private $blocks = [];

	/** @var int */
	public $getBlockCalls = 0;

	/** @var int */
	public $collisionCubeCalls = 0;

	/** @var bool[] 传给 getBlock 的坐标对象 id，用于确认仍走原 Vector3 路径 */
	public $getBlockInputIds = [];

	/** @var bool 子类测试可合成世界高度外的方块，验证不会被静默夹紧 */
	public $synthesizeOutsideWorld = false;

	public function __construct(){}

	public function resetCounters(){
		$this->getBlockCalls = 0;
		$this->collisionCubeCalls = 0;
		$this->getBlockInputIds = [];
	}

	public function countGetBlockInputIds() : int{
		return count($this->getBlockInputIds);
	}

	public function addBlock($x, $y, $z, $id, $meta = 0){
		$this->blocks[$x . ":" . $y . ":" . $z] = [$id, $meta];
	}

	public function getBlockIdAt(int $x, int $y, int $z) : int{
		$key = $x . ":" . $y . ":" . $z;
		return isset($this->blocks[$key]) ? $this->blocks[$key][0] : Block::AIR;
	}

	public function getBlockDataAt(int $x, int $y, int $z) : int{
		$key = $x . ":" . $y . ":" . $z;
		return isset($this->blocks[$key]) ? $this->blocks[$key][1] : 0;
	}

	public function getBlock(Vector3 $pos, $cached = true){
		++$this->getBlockCalls;
		$this->getBlockInputIds[spl_object_id($pos)] = true;
		$pos = $pos->floor();
		// 默认与 Level::getBlock 一致：世界高度外一律空气；打开合成开关后
		// 允许子类在越界坐标返回方块，模拟改写 getBlock 的实现。
		if(!$this->synthesizeOutsideWorld and ($pos->y < 0 or $pos->y >= 128)){
			return Block::get(Block::AIR, 0, new Position($pos->x, $pos->y, $pos->z, $this));
		}

		$key = $pos->x . ":" . $pos->y . ":" . $pos->z;
		if(isset($this->blocks[$key])){
			list($id, $meta) = $this->blocks[$key];
		}else{
			$id = Block::AIR;
			$meta = 0;
		}

		return Block::get($id, $meta, new Position($pos->x, $pos->y, $pos->z, $this));
	}

	public function getBlockAt(int $x, int $y, int $z, $cached = true){
		// Entity 只允许对精确的 Level 类走整数热路径；改写 getBlock 的子类
		// 若被调用到这里说明等价性保护失效。
		throw new \LogicException("override-backed Level must keep using getBlock(new Vector3)");
	}

	public function getCollisionCubes(Entity $entity, AxisAlignedBB $bb, $entities = true){
		++$this->collisionCubeCalls;
		// 复制 Level::getCollisionCubes 的完整方块判定（不包含实体）。
		$minX = Math::floorFloat($bb->minX);
		$minY = Math::floorFloat($bb->minY) - 1;
		$minZ = Math::floorFloat($bb->minZ);
		$maxX = Math::ceilFloat($bb->maxX);
		$maxY = Math::ceilFloat($bb->maxY);
		$maxZ = Math::ceilFloat($bb->maxZ);

		$collides = [];
		for($z = $minZ; $z <= $maxZ; ++$z){
			for($x = $minX; $x <= $maxX; ++$x){
				for($y = $minY; $y <= $maxY; ++$y){
					$block = $this->getBlock(new Vector3($x, $y, $z));
					if(!$block->canPassThrough() and $block->collidesWithBB($bb)){
						$collides[] = $block->getBoundingBox();
					}
				}
			}
		}

		return $collides;
	}

	public function getTickRate(){
		return 1;
	}
}

class PartialBlockSupportTestEntity extends Entity{
	public $behaviorsEnabled = false;

	public function __construct(){
		// 绕过 Entity::__construct()：测试只依赖 movement / 支撑判定字段。
		$this->closed = true;
		$this->width = 0.6;
		$this->height = 1.8;
		$this->behaviorsEnabled = false;
		$this->justCreated = true;
		$this->temporalVector = new Vector3();
		$this->boundingBox = new AxisAlignedBB(0, 0, 0, 0.6, 1.8, 0.6);
	}

	public function setLevelForTest(Level $level){
		$this->level = $level;
	}

	public function setKnockbackTicks($ticks){
		$this->knockbackTicks = $ticks;
	}

	public function setFootBox($minX, $footY, $minZ){
		$this->boundingBox = new AxisAlignedBB($minX, $footY, $minZ, $minX + $this->width, $footY + $this->height, $minZ + $this->width);
		$this->x = $minX + $this->width / 2;
		$this->y = $footY;
		$this->z = $minZ + $this->width / 2;
	}

	public function getName(){
		return "PartialBlockSupportTestEntity";
	}

	public function close(){
		$this->closed = true;
	}

	public function isInsideOfWater(){
		return false;
	}

	protected function checkChunks(){}

	protected function updateFallState($distanceThisTick, $onGround){}

	public function runFindEmbedded($maxRecoverDistance = 1.0){
		return parent::findEmbeddedPartialBlockGroundSupportY($maxRecoverDistance);
	}

	public function runFindPartial($epsilon = self::PARTIAL_BLOCK_GROUND_EPSILON){
		return parent::findPartialBlockGroundSupportY($epsilon);
	}

	public function runRecover($maxRecoverDistance = 1.0) : bool{
		return parent::recoverPartialBlockStandingHeight($maxRecoverDistance);
	}

	public function runCanOccupy($standingY) : bool{
		return parent::canOccupyPartialBlockStandingY($standingY);
	}

	/**
	 * 优化前的 findEmbeddedPartialBlockGroundSupportY() 原样副本，用于差分。
	 */
	public function referenceFindEmbedded($maxRecoverDistance = 1.0){
		if(!($this->boundingBox instanceof AxisAlignedBB) or $this->level === null){
			return null;
		}

		$footY = $this->boundingBox->minY;
		$maxRecoverDistance = max(self::PARTIAL_BLOCK_GROUND_EPSILON, (float) $maxRecoverDistance + self::PARTIAL_BLOCK_GROUND_EPSILON);
		$probe = new AxisAlignedBB(
			$this->boundingBox->minX,
			$footY - self::THIN_BLOCK_GROUND_EPSILON,
			$this->boundingBox->minZ,
			$this->boundingBox->maxX,
			$footY + $maxRecoverDistance + self::THIN_BLOCK_GROUND_EPSILON,
			$this->boundingBox->maxZ
		);

		$minX = Math::floorFloat($probe->minX);
		$maxX = Math::ceilFloat($probe->maxX);
		$minY = Math::floorFloat($probe->minY);
		$maxY = Math::ceilFloat($probe->maxY);
		$minZ = Math::floorFloat($probe->minZ);
		$maxZ = Math::ceilFloat($probe->maxZ);
		$highestTop = null;

		for($x = $minX; $x <= $maxX; ++$x){
			for($y = $minY; $y <= $maxY; ++$y){
				for($z = $minZ; $z <= $maxZ; ++$z){
					$block = $this->level->getBlock(new Vector3($x, $y, $z));
					if($block->getId() === Block::AIR or $block->canPassThrough()){
						continue;
					}

					foreach($block->getCollisionBoxes($probe) as $bb){
						if(!$this->entityFootprintIntersectsGroundSupport($bb)){
							continue;
						}

						$height = $bb->maxY - $bb->minY;
						if($height >= 1.0 - self::THIN_BLOCK_GROUND_EPSILON){
							continue;
						}

						$rise = $bb->maxY - $footY;
						if($rise <= self::THIN_BLOCK_GROUND_EPSILON or $rise > $maxRecoverDistance + self::THIN_BLOCK_GROUND_EPSILON){
							continue;
						}

						if($footY < $bb->minY - self::PARTIAL_BLOCK_GROUND_EPSILON){
							continue;
						}

						if(!$this->canOccupyPartialBlockStandingY($bb->maxY)){
							continue;
						}

						$highestTop = $highestTop === null ? $bb->maxY : max($highestTop, $bb->maxY);
					}
				}
			}
		}

		return $highestTop;
	}

	/**
	 * 优化前的 findPartialBlockGroundSupportY() 原样副本，用于差分。
	 */
	public function referenceFindPartial($epsilon = self::PARTIAL_BLOCK_GROUND_EPSILON){
		if(!($this->boundingBox instanceof AxisAlignedBB) or $this->level === null){
			return null;
		}

		$footY = $this->boundingBox->minY;
		$probe = new AxisAlignedBB(
			$this->boundingBox->minX,
			$footY - $epsilon,
			$this->boundingBox->minZ,
			$this->boundingBox->maxX,
			$footY + $epsilon,
			$this->boundingBox->maxZ
		);

		$minX = Math::floorFloat($probe->minX);
		$maxX = Math::ceilFloat($probe->maxX);
		$minY = Math::floorFloat($probe->minY);
		$maxY = Math::ceilFloat($probe->maxY);
		$minZ = Math::floorFloat($probe->minZ);
		$maxZ = Math::ceilFloat($probe->maxZ);
		$highestTop = null;

		for($x = $minX; $x <= $maxX; ++$x){
			for($y = $minY; $y <= $maxY; ++$y){
				for($z = $minZ; $z <= $maxZ; ++$z){
					$block = $this->level->getBlock(new Vector3($x, $y, $z));
					if($block->getId() === Block::AIR){
						continue;
					}

					foreach($block->getCollisionBoxes($probe) as $bb){
						if(!$this->entityFootprintIntersectsGroundSupport($bb)){
							continue;
						}
						if($this->shouldSnapEntityFootToSupportTop($footY, $bb, $epsilon)){
							$highestTop = $highestTop === null ? $bb->maxY : max($highestTop, $bb->maxY);
						}
					}
				}
			}
		}

		return $highestTop;
	}
}

class PartialBlockSupportPerformanceTest{

	private static function sameSupport($a, $b) : bool{
		if($a === null or $b === null){
			return $a === null and $b === null;
		}
		return abs($a - $b) < 1e-9;
	}

	/**
	 * @param array $blocks [x, y, z, id, meta]
	 */
	private static function makeLevel(array $blocks) : PartialBlockSupportTestLevel{
		$level = new PartialBlockSupportTestLevel();
		foreach($blocks as $block){
			$level->addBlock($block[0], $block[1], $block[2], $block[3], isset($block[4]) ? $block[4] : 0);
		}
		return $level;
	}

	/**
	 * 构造一个“精确 Level::class”的实例，不启动服务器、不带区块：
	 * 只靠反射准备好 getBlockAt() 需要的 blockStates / blockCache / chunks。
	 *
	 * @return Level
	 */
	private static function makeExactLevel(){
		$reflection = new \ReflectionClass(Level::class);
		$level = $reflection->newInstanceWithoutConstructor();

		$states = new \SplFixedArray(4096);
		$air = Block::get(Block::AIR, 0);
		for($i = 0; $i < 4096; ++$i){
			$states[$i] = $air;
		}

		self::setLevelProperty($level, "blockStates", $states);
		self::setLevelProperty($level, "blockCache", []);
		self::setLevelProperty($level, "chunks", []);
		self::setLevelProperty($level, "temporalVector", new Vector3());

		return $level;
	}

	private static function setLevelProperty(Level $level, $name, $value){
		$prop = new \ReflectionProperty(Level::class, $name);
		$prop->setAccessible(true);
		$prop->setValue($level, $value);
	}

	private static function getLevelProperty(Level $level, $name){
		$prop = new \ReflectionProperty(Level::class, $name);
		$prop->setAccessible(true);
		return $prop->getValue($level);
	}

	private static function injectRealLevelCache(Level $level, $x, $y, $z, $id){
		$block = Block::get($id, 0, new Position($x, $y, $z, $level));
		$cache = self::getLevelProperty($level, "blockCache");
		$cache[Level::blockHash($x, $y, $z)] = $block;
		self::setLevelProperty($level, "blockCache", $cache);
		return true;
	}

	/**
	 * 新旧实现差分。返回 [是否一致, 说明, 旧查询数, 新查询数]。
	 */
	private static function diffScenario($name, $minX, $footY, $minZ, array $blocks, $expectedEmbedded, $expectedPartial){
		$level = self::makeLevel($blocks);
		$entity = new PartialBlockSupportTestEntity();
		$entity->setLevelForTest($level);
		$entity->setFootBox($minX, $footY, $minZ);

		$level->resetCounters();
		$newEmbedded = $entity->runFindEmbedded();
		$newCalls = $level->getBlockCalls;

		$level->resetCounters();
		$oldEmbedded = $entity->referenceFindEmbedded();
		$oldCalls = $level->getBlockCalls;

		$newPartial = $entity->runFindPartial();
		$oldPartial = $entity->referenceFindPartial();

		$ok = self::sameSupport($newEmbedded, $oldEmbedded);
		$ok = ($ok and self::sameSupport($newPartial, $oldPartial));
		$ok = ($ok and self::sameSupport($newEmbedded, $expectedEmbedded));
		$ok = ($ok and self::sameSupport($newPartial, $expectedPartial));

		$detail = "embedded=" . var_export($newEmbedded, true) . " partial=" . var_export($newPartial, true)
			. " oldEmbedded=" . var_export($oldEmbedded, true) . " oldPartial=" . var_export($oldPartial, true)
			. " queries old/new=" . $oldCalls . "/" . $newCalls;

		return [$name, $ok, $detail, $oldCalls, $newCalls];
	}

	private static function differentialOnly($minX, $footY, $minZ, array $blocks) : bool{
		$level = self::makeLevel($blocks);
		$entity = new PartialBlockSupportTestEntity();
		$entity->setLevelForTest($level);
		$entity->setFootBox($minX, $footY, $minZ);
		return self::sameSupport($entity->runFindEmbedded(), $entity->referenceFindEmbedded()) &&
			self::sameSupport($entity->runFindPartial(), $entity->referenceFindPartial());
	}

	private static function assertRecover($name, $minX, $footY, $minZ, array $blocks, $expectedFootY, array $options = []){
		$level = self::makeLevel($blocks);
		$entity = new PartialBlockSupportTestEntity();
		$entity->setLevelForTest($level);
		$entity->setFootBox($minX, $footY, $minZ);
		$entity->onGround = isset($options["onGround"]) ? $options["onGround"] : false;
		$entity->motionY = isset($options["motionY"]) ? $options["motionY"] : 0.0;
		$entity->setKnockbackTicks(isset($options["knockbackTicks"]) ? $options["knockbackTicks"] : 0);

		$beforeBlocksAround = ["stale" => true];
		$prop = new \ReflectionProperty(Entity::class, "blocksAround");
		$prop->setAccessible(true);
		$prop->setValue($entity, $beforeBlocksAround);

		$changed = $entity->runRecover();

		$ok = $changed;
		$ok = ($ok and abs($entity->boundingBox->minY - $expectedFootY) < 1e-9);
		$ok = ($ok and $entity->onGround === true);
		$ok = ($ok and $entity->isCollided === true);
		$ok = ($ok and $entity->isCollidedVertically === true);
		$ok = ($ok and $prop->getValue($entity) === null);

		if(isset($options["expectMotionY"])){
			$ok = ($ok and abs($entity->motionY - $options["expectMotionY"]) < 1e-9);
		}

		$detail = "foot=" . round($entity->boundingBox->minY, 4) . " changed=" . var_export($changed, true)
			. " motionY=" . var_export($entity->motionY, true) . " blocksAround=" . var_export($prop->getValue($entity), true);

		return [$name, $ok, $detail];
	}

	public static function run() : array{
		$out = [];

		if(Block::$fullList === null){
			Block::init();
		}

		if(\pocketmine\event\Timings::$entityMoveTimer === null){
			\pocketmine\event\Timings::$entityMoveTimer = new class{
				public function startTiming($id = null){}
				public function stopTiming($id = null){}
			};
		}

		$slab = Block::SLAB;
		$stone = Block::STONE;
		$stairs = Block::WOOD_STAIRS;
		$doubleSlab = Block::DOUBLE_SLAB;

		// ===== 新旧差分 =====
		$diff = [
			// 空气、完整方块
			["air", 0.2, 64.0, 0.2, [], null, null],
			["full_floor", 0.2, 64.0, 0.2, [[0, 63, 0, $stone]], null, 64.0],
			// 下半砖：脚底嵌入 0.3，吸附到 64.5
			["lower_slab_same_cell", 0.2, 64.2, 0.2, [[0, 64, 0, $slab, 0]], 64.5, null],
			// 下方半砖顶面低于脚底，不应向下吸附
			["lower_slab_below", 0.2, 64.2, 0.2, [[0, 63, 0, $slab, 0]], null, null],
			// 上半砖：脚底嵌入上半格，吸附到 64
			["upper_slab", 0.2, 63.7, 0.2, [[0, 63, 0, $slab, 8]], 64.0, null],
			// 楼梯：脚底只嵌入下半格时吸附到 64.5；上半格底面比脚底更高，
			// 不属于“嵌入”，保持原有判定。
			["stair_bottom", 0.2, 64.2, 0.2, [[0, 64, 0, $stairs, 0]], 64.5, null],
			// 倒置楼梯：脚底 63.6 时吸附到完整上半格的 64
			["stair_upside_down", 0.2, 63.6, 0.2, [[0, 63, 0, $stairs, 4]], 64.0, null],
			// 负坐标
			["negative_coords", -1.2, 63.2, -1.2, [[-1, 63, -1, $slab, 0]], 63.5, null],
			// 头顶被完整方块挡住时不能站立，恢复应放弃
			["ceiling_blocks", 0.2, 63.2, 0.2, [[0, 63, 0, $slab, 0], [0, 64, 0, $stone]], null, null],
			// 双半砖是完整高度，嵌入恢复应交给碰撞解算
			["double_slab", 0.2, 64.0, 0.2, [[0, 63, 0, $doubleSlab]], null, 64.0],
			// 世界下边界 / 上边界：不夹紧，等价于旧 getBlock 语义
			["world_bottom", 0.2, 0.0, 0.2, [[0, 0, 0, $slab, 0]], 0.5, null],
			["world_top", 0.2, 127.0, 0.2, [[0, 127, 0, $slab, 0]], 127.5, null],
			// 脚底高于顶面，不吸附
			["foot_above_top", 0.2, 63.6, 0.2, [[0, 63, 0, $slab, 0]], null, null],
		];

		$workload = [];
		foreach($diff as $case){
			list($name, $ok, $detail, $oldCalls, $newCalls) = self::diffScenario($case[0], $case[1], $case[2], $case[3], $case[4], $case[5], $case[6]);
			$out[] = ["diff_" . $name, $ok, $detail];
			if($name === "world_bottom" or $name === "world_top"){
				$workload[$name] = [$oldCalls, $newCalls];
			}
		}

		// 改写 getBlock 的子类不再被夹紧，边界场景的查询数与参考实现完全一致。
		$out[] = ["subclass_queries_match_reference", (count($workload) === 2
			and $workload["world_bottom"][0] === $workload["world_bottom"][1]
			and $workload["world_top"][0] === $workload["world_top"][1]),
			"world_bottom old/new=" . implode("/", $workload["world_bottom"]) . " world_top old/new=" . implode("/", $workload["world_top"])];

		// 子类可以在 y<0 合成方块；旧的夹紧实现会漏掉它，现在必须保持原语义。
		$synthLevel = self::makeLevel([[0, -1, 0, $slab, 0]]);
		$synthLevel->synthesizeOutsideWorld = true;
		$synthEntity = new PartialBlockSupportTestEntity();
		$synthEntity->setLevelForTest($synthLevel);
		$synthEntity->setFootBox(0.2, -1.05, 0.2);
		$synthSupport = $synthEntity->runFindEmbedded();
		$out[] = ["no_clamp_preserves_override_synthesis", abs($synthSupport - (-0.5)) < 1e-9,
			"subclass slab at y=-1 -> embedded=" . var_export($synthSupport, true)];

		// ===== 精确 Level 的整数热路径等价性 =====
		$realLevel = self::makeExactLevel();
		$out[] = ["real_level_is_exact", get_class($realLevel) === Level::class, "get_class=" . get_class($realLevel)];

		$inBlockAt = $realLevel->getBlockAt(3, 64, -2);
		$inBlockVector = $realLevel->getBlock(new Vector3(3, 64, -2));
		$out[] = ["real_getBlockAt_matches_getBlock", ($inBlockAt->getId() === $inBlockVector->getId()
			and $inBlockAt->x === 3 and $inBlockAt->y === 64 and $inBlockAt->z === -2
			and $realLevel->getBlockAt(3, 64, -2) === $inBlockAt),
			"in-bounds air/cache identity"];

		$out[] = ["real_getBlockAt_out_of_bounds_air", $realLevel->getBlockAt(0, -1, 0)->getId() === Block::AIR
			and $realLevel->getBlockAt(0, 128, 0)->getId() === Block::AIR,
			"y=-1 / y=128 -> air"];

		// getBlock 先查 blockCache 再看高度；整数热路径必须保持这个顺序，
		// 否则越界坐标上的已缓存方块会被当成空气。
		$out[] = ["real_cache_before_bounds", (self::injectRealLevelCache($realLevel, 4, 300, 5, Block::STONE)
			and $realLevel->getBlockAt(4, 300, 5)->getId() === Block::STONE
			and $realLevel->getBlock(new Vector3(4, 300, 5))->getId() === Block::STONE),
			"cached stone at y=300 returned by both APIs"];

		$realEntity = new PartialBlockSupportTestEntity();
		$realEntity->setLevelForTest($realLevel);
		$realEntity->setFootBox(0.2, 64.0, 0.2);
		$realSupport = $realEntity->runFindEmbedded();
		$out[] = ["real_level_hot_path_runs", $realSupport === null,
			"empty real Level embedded=" . var_export($realSupport, true)];

		// 运行时无法直接观察精确 Level 分支的调用，这里固定住热路径形状：
		// 必须有 exact-class 守卫，且只在守卫命中时调用整数 API。
		$entitySrc = file_get_contents(dirname(__DIR__) . "/src/pocketmine/entity/Entity.php");
		$out[] = ["entity_exact_level_hot_path", (strpos($entitySrc, 'get_class($level) === Level::class') !== false
			and strpos($entitySrc, '$level->getBlockAt($x, $y, $z)') !== false),
			"exact-class guard + getBlockAt present"];

		// 大范围新旧差分：不同脚底高度、方块类型、所在层与负/正足迹。
		$footHeights = [-0.5, 0.0, 63.2, 63.5, 63.6, 63.999, 64.0, 64.2, 64.5, 127.0, 127.5, 128.2];
		$templates = [
			[Block::STONE, 0],
			[Block::SLAB, 0],
			[Block::SLAB, 8],
			[Block::WOOD_STAIRS, 0],
			[Block::WOOD_STAIRS, 4],
			[Block::DOUBLE_SLAB, 0],
		];
		$gridTotal = 0;
		$gridBad = 0;
		$firstBad = "";
		foreach($footHeights as $foot){
			$base = (int) floor($foot);
			foreach($templates as $template){
				foreach([-1, 0, 1] as $dy){
					foreach([0.2, -1.2] as $minX){
						$minZ = $minX < 0 ? -1.2 : 0.2;
						$blocks = [[$minX < 0 ? -1 : 0, $base + $dy, $minX < 0 ? -1 : 0, $template[0], $template[1]]];
						++$gridTotal;
						if(!self::differentialOnly($minX, $foot, $minZ, $blocks)){
							++$gridBad;
							if($firstBad === ""){
								$firstBad = "foot=" . $foot . " minX=" . $minX . " block=" . $template[0] . ":" . $template[1] . " dy=" . $dy;
							}
						}
					}
				}
			}
		}
		$out[] = ["grid_differential", $gridBad === 0, "cases=" . $gridTotal . " mismatches=" . $gridBad . ($firstBad === "" ? "" : " first=" . $firstBad)];

		// ===== 定点恢复语义 =====
		$out[] = self::assertRecover("recover_lower_slab", 0.2, 64.2, 0.2, [[0, 64, 0, $slab, 0]], 64.5);
		$out[] = self::assertRecover("recover_upper_slab", 0.2, 63.7, 0.2, [[0, 63, 0, $slab, 8]], 64.0);
		$out[] = self::assertRecover("recover_stairs", 0.2, 64.2, 0.2, [[0, 64, 0, $stairs, 0]], 64.5);
		$out[] = self::assertRecover("recover_negative_coords", -1.2, 63.2, -1.2, [[-1, 63, -1, $slab, 0]], 63.5);
		$out[] = self::assertRecover("recover_world_bottom", 0.2, 0.0, 0.2, [[0, 0, 0, $slab, 0]], 0.5);
		$out[] = self::assertRecover("recover_world_top", 0.2, 127.0, 0.2, [[0, 127, 0, $slab, 0]], 127.5);

		// 击退窗口内吸附高度，但不能把竖直速度清零。
		$out[] = self::assertRecover("recover_preserves_knockback_motion", 0.2, 64.2, 0.2, [[0, 64, 0, $slab, 0]], 64.5, [
			"knockbackTicks" => 5,
			"motionY" => -0.3,
			"expectMotionY" => -0.3,
		]);

		// 非击退状态吸附后清零 motionY，且缓存失效。
		$out[] = self::assertRecover("recover_settles_motion", 0.2, 64.2, 0.2, [[0, 64, 0, $slab, 0]], 64.5, [
			"motionY" => -0.3,
			"expectMotionY" => 0.0,
		]);

		// 头顶有方块时不能站立。
		$level = self::makeLevel([[0, 63, 0, $slab, 0], [0, 64, 0, $stone]]);
		$blocked = new PartialBlockSupportTestEntity();
		$blocked->setLevelForTest($level);
		$blocked->setFootBox(0.2, 63.2, 0.2);
		$out[] = ["can_occupy_rejects_ceiling", $blocked->runCanOccupy(63.5) === false, "站在 63.5 时应与 64 的完整方块相交"];

		// ===== 多次 move：站在半砖上不下沉、不抖动 =====
		$level = self::makeLevel([[0, 63, 0, $slab, 0]]);
		$mob = new PartialBlockSupportTestEntity();
		$mob->setLevelForTest($level);
		$mob->setFootBox(0.2, 63.5, 0.2);
		$mob->onGround = true;
		$mob->motionY = 0.0;
		$mob->move(0, 0, 0);
		$mob->move(0, 0, 0);
		$idleFoot = $mob->boundingBox->minY;
		$mob->motionY = -0.08;
		$mob->move(0, -0.08, 0);
		$mob->move(0, -0.08, 0);
		$moveFoot = $mob->boundingBox->minY;
		$out[] = ["multi_move_idle_stays_on_slab", abs($idleFoot - 63.5) < 1e-9, "idle foot=" . $idleFoot];
		$out[] = ["multi_move_down_stays_on_slab", (abs($moveFoot - 63.5) < 1e-9 and $mob->onGround === true), "move foot=" . $moveFoot . " onGround=" . var_export($mob->onGround, true)];

		return $out;
	}
}
