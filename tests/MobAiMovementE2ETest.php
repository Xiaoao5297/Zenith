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
 * 生物 AI 与移动系统全链路 E2E 回归测试。
 *
 * 与只测单个函数的离线单测不同，本套件完整驱动：
 *   Mob::onUpdate($tick)
 *     -> TargetSelector / GoalSelector
 *     -> PathNavigate -> MoveControl / JumpControl / LookControl
 *     -> Creature::travel() -> Entity::move() (真实 AABB 碰撞)
 *     -> Mob::afterTravel() (pushAwayFromPlayers)
 *     -> Entity::updateMovement() -> Level::addEntityMovement() (捕包)
 *
 * 直接对真实物理轨迹与发往客户端的移动包序列做端到端断言。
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

class MobE2ETestChunk{
	private $cx;
	private $cz;
	public function __construct(int $cx = 0, int $cz = 0){
		$this->cx = $cx;
		$this->cz = $cz;
	}
	public function getX() : int{ return $this->cx; }
	public function getZ() : int{ return $this->cz; }
	public function removeEntity(\pocketmine\entity\Entity $e){}
	public function addEntity(\pocketmine\entity\Entity $e){}
}

class MobE2ETestTimings{
	public function startTiming() : void{}
	public function stopTiming() : void{}
}

class MobE2ETestLevel extends \pocketmine\level\Level{

	/** @var callable (int $x, int $y, int $z) => int blockId */
	public $blockFn;

	/** @var array 捕获的 MoveEntityPacket 序列 */
	public $movementPackets = [];

	/** @var array 捕获的 SetEntityMotionPacket 序列 */
	public $motionPackets = [];

	/** @var array 场景里的玩家列表 */
	public $testPlayers = [];

	public function __construct($blockFn){
		$this->blockFn = $blockFn;
	}

	public function getBlockIdAt(int $x, int $y, int $z) : int{
		return ($this->blockFn)($x, $y, $z);
	}

	public function getBlockDataAt(int $x, int $y, int $z) : int{
		return 0;
	}

	public function getBlock(\pocketmine\math\Vector3 $pos, $cached = true){
		$pos = $pos->floor();
		$id = $this->getBlockIdAt((int) $pos->x, (int) $pos->y, (int) $pos->z);
		return \pocketmine\block\Block::get($id, 0, new \pocketmine\level\Position($pos->x, $pos->y, $pos->z, $this));
	}

	public function getTickRate(){
		return 1;
	}

	public function getServer(){
		return \pocketmine\Server::getInstance();
	}

	public function getChunk(int $x, int $z, bool $create = false){
		return new MobE2ETestChunk($x, $z);
	}

	public function getPlayers(){
		return $this->testPlayers;
	}

	public function addEntityMovement($chunkX, $chunkZ, $entityId, $x, $y, $z, $yaw, $pitch, $headYaw = null){
		$this->movementPackets[] = [
			"eid" => $entityId,
			"x" => $x,
			"y" => $y,
			"z" => $z,
			"yaw" => $yaw,
			"pitch" => $pitch,
			"headYaw" => $headYaw,
		];
	}

	public function addEntityMotion($chunkX, $chunkZ, $entityId, $x, $y, $z){
		$this->motionPackets[] = [
			"eid" => $entityId,
			"mx" => $x,
			"my" => $y,
			"mz" => $z,
		];
	}

	public function getCollisionCubes(\pocketmine\entity\Entity $entity, \pocketmine\math\AxisAlignedBB $bb, $entities = true){
		$cubes = [];
		$minX = (int) floor($bb->minX);
		$maxX = (int) ceil($bb->maxX);
		$minY = (int) floor($bb->minY);
		$maxY = (int) ceil($bb->maxY);
		$minZ = (int) floor($bb->minZ);
		$maxZ = (int) ceil($bb->maxZ);
		for($y = $minY; $y <= $maxY; ++$y){
			for($z = $minZ; $z <= $maxZ; ++$z){
				for($x = $minX; $x <= $maxX; ++$x){
					$block = $this->getBlock(new \pocketmine\math\Vector3($x, $y, $z));
					if($block->canPassThrough()){
						continue;
					}
					$box = $block->getBoundingBox();
					if($box !== null and $box->intersectsWith($bb)){
						$cubes[] = $box;
					}
				}
			}
		}
		return $cubes;
	}
}

class MobE2ETestPlayer extends \pocketmine\Player{
	public function __construct(float $x, float $y, float $z){
		$this->closed = false;
		$this->x = $x;
		$this->y = $y;
		$this->z = $z;
		$this->width = 0.6;
		$this->height = 1.8;
		$this->health = 20;
	}
	public function isAlive(){ return !$this->closed and $this->health > 0; }
	public function isSpectator() : bool{ return false; }
	public function __destruct(){}
}

class MobE2ETestMob extends \pocketmine\entity\Mob{

	public $forceWater = false;

	public function __construct(MobE2ETestLevel $level, float $x, float $y, float $z){
		$this->id = 1001;
		$this->server = \pocketmine\Server::getInstance();
		$this->level = $level;
		$this->chunk = new MobE2ETestChunk(0, 0);
		$this->timings = new MobE2ETestTimings();
		$this->temporalVector = new \pocketmine\math\Vector3(0, 0, 0);
		$this->closed = false;
		$this->justCreated = false;
		$this->health = 20;
		$this->maxHealth = 20;
		$this->width = 0.6;
		$this->length = 0.6;
		$this->height = 1.8;
		$this->eyeHeight = 1.62;
		$this->gravity = 0.08;
		$this->drag = 0.02;
		$this->x = $x;
		$this->y = $y;
		$this->z = $z;
		$this->lastX = $x;
		$this->lastY = $y;
		$this->lastZ = $z;
		$this->yaw = 0.0;
		$this->pitch = 0.0;
		$this->headYaw = 0.0;
		$this->lastYaw = 0.0;
		$this->lastPitch = 0.0;
		$this->lastHeadYaw = 0.0;
		$this->motionX = 0.0;
		$this->motionY = 0.0;
		$this->motionZ = 0.0;
		$this->lastMotionX = 0.0;
		$this->lastMotionY = 0.0;
		$this->lastMotionZ = 0.0;
		$this->onGround = true;
		$this->ticksLived = 0;
		$this->lastUpdate = 0;
		$this->behaviorsEnabled = true;
		$this->boundingBox = new \pocketmine\math\AxisAlignedBB(
			$x - $this->width / 2,
			$y,
			$z - $this->width / 2,
			$x + $this->width / 2,
			$y + $this->height,
			$z + $this->width / 2
		);
	}

	public function setKnockbackTicks(int $ticks) : void{
		$this->knockbackTicks = $ticks;
	}

	public function setMotion(\pocketmine\math\Vector3 $motion){
		$this->motionX = $motion->x;
		$this->motionY = $motion->y;
		$this->motionZ = $motion->z;
		return true;
	}

	public function getName(){
		return "MobE2ETestMob";
	}

	public function isAlive(){
		return !$this->closed and $this->health > 0;
	}

	public function isInsideOfWater(){
		if($this->forceWater){
			return true;
		}
		$id = $this->level->getBlockIdAt((int) floor($this->x), (int) floor($this->y), (int) floor($this->z));
		return $id === 8 or $id === 9;
	}

	public function entityBaseTick($tickDiff = 1){
		$this->ticksLived += $tickDiff;
		if($this->knockbackTicks > 0){
			$this->knockbackTicks = max(0, $this->knockbackTicks - $tickDiff);
		}
		return true;
	}

	public function close(){
		$this->closed = true;
	}

	public function __destruct(){}
}

class MobE2EScriptedGoal extends \pocketmine\entity\ai\behavior\Behavior{
	private $name;
	private $priority;
	private $flags;
	private $canStart;
	private $canContinue;
	private $interruptible;
	public $ticks = 0;
	public $starts = 0;
	public $ends = 0;
	private $onTickCb;

	public function __construct(
		\pocketmine\entity\Mob $mob,
		string $name,
		int $priority,
		int $flags,
		bool $canStart = true,
		bool $canContinue = true,
		bool $interruptible = true,
		$onTickCb = null
	){
		parent::__construct($mob);
		$this->name = $name;
		$this->priority = $priority;
		$this->flags = $flags;
		$this->canStart = $canStart;
		$this->canContinue = $canContinue;
		$this->interruptible = $interruptible;
		$this->onTickCb = $onTickCb;
	}

	public function setActive(bool $active) : void{
		$this->canStart = $active;
		$this->canContinue = $active;
	}

	public function getName() : string{ return $this->name; }
	public function getPriority() : int{ return $this->priority; }
	public function getControlFlags() : int{ return $this->flags; }
	public function canInterrupt() : bool{ return $this->interruptible; }
	public function shouldStart() : bool{ return $this->canStart; }
	public function canContinue() : bool{ return $this->canContinue; }
	public function onStart() : void{ ++$this->starts; }
	public function onEnd() : void{ ++$this->ends; }
	public function onTick() : void{
		++$this->ticks;
		if($this->onTickCb !== null){
			call_user_func($this->onTickCb, $this->entity);
		}
	}
}

class MobAiMovementE2ETest{

	private static function initServerStub() : void{
		$ref = new ReflectionClass(\pocketmine\Server::class);
		$prop = $ref->getProperty("instance");
		$prop->setAccessible(true);
		$stub = $ref->newInstanceWithoutConstructor();
		$stub->destroyBlockParticle = false;
		$stub->aiConfig = [
			"pathfinding-range" => 32,
			"pathfinding-vertical-range" => 8,
			"pathfinding-max-iterations" => 800,
			"pathfinding-water-cost" => 2.0,
		];
		$prop->setValue(null, $stub);
	}

	private static function angleDiff(float $a, float $b) : float{
		$d = fmod($a - $b, 360.0);
		if($d > 180.0){
			$d -= 360.0;
		}elseif($d < -180.0){
			$d += 360.0;
		}
		return abs($d);
	}

	public static function run() : array{
		self::initServerStub();
		\pocketmine\event\Timings::init();
		\pocketmine\block\Block::init();
		$out = [];

		// ===== E2E 1: 平地直线导航全链路捕包 =====
		$flatLevel = new MobE2ETestLevel(function(int $x, int $y, int $z) : int{
			return $y < 64 ? 1 : 0;
		});
		$mob = new MobE2ETestMob($flatLevel, 0.5, 64.0, 0.5);
		$mob->yaw = -90.0;
		$mob->headYaw = -90.0;
		$mob->lastYaw = -90.0;
		$mob->lastHeadYaw = -90.0;
		$mob->getNavigator()->moveTo(new \pocketmine\math\Vector3(6.5, 64.0, 0.5), 0.35);

		$allFinite = true;
		$maxYawDelta = 0.0;
		$prevYaw = $mob->yaw;
		$backtrack = false;
		$prevX = $mob->x;
		for($t = 1; $t <= 60; ++$t){
			$mob->onUpdate($t);
			if(!is_finite($mob->x) or !is_finite($mob->y) or !is_finite($mob->z)){
				$allFinite = false;
			}
			$maxYawDelta = max($maxYawDelta, self::angleDiff($mob->yaw, $prevYaw));
			if($mob->x < $prevX - 0.05){
				$backtrack = true;
			}
			$prevYaw = $mob->yaw;
			$prevX = $mob->x;
		}
		$out[] = ["e2e_flat_reaches_target", abs($mob->x - 6.5) < 1.0 and abs($mob->y - 64.0) < 0.01, sprintf("x=%.2f y=%.2f", $mob->x, $mob->y)];
		$out[] = ["e2e_flat_no_backtrack_or_nan", $allFinite and !$backtrack and $maxYawDelta <= 30.01, sprintf("maxYawDelta=%.1f", $maxYawDelta)];
		$out[] = ["e2e_flat_emits_packets", count($flatLevel->movementPackets) >= 10, "packets=" . count($flatLevel->movementPackets)];
		$out[] = ["e2e_flat_no_motion_spam", count($flatLevel->motionPackets) === 0, "motionPackets=" . count($flatLevel->motionPackets)];

		// ===== E2E 2: 1 格台阶完整 Creature::onUpdate 攀爬（验证起跳不被清零） =====
		$stepLevel = new MobE2ETestLevel(function(int $x, int $y, int $z) : int{
			$ground = $x >= 3 ? 65 : 64;
			return $y < $ground ? 1 : 0;
		});
		$stepMob = new MobE2ETestMob($stepLevel, 0.5, 64.0, 0.5);
		$stepMob->yaw = -90.0;
		$stepMob->headYaw = -90.0;
		$stepMob->getNavigator()->moveTo(new \pocketmine\math\Vector3(5.5, 65.0, 0.5), 0.35);

		$jumpedInAir = false;
		for($t = 1; $t <= 80; ++$t){
			$stepMob->onUpdate($t);
			if($stepMob->y > 64.15){
				$jumpedInAir = true;
			}
		}
		$out[] = ["e2e_step_jump_not_zeroed", $jumpedInAir, sprintf("y=%.2f", $stepMob->y)];
		$out[] = ["e2e_step_climbs_to_y65", $stepMob->x >= 4.0 and abs($stepMob->y - 65.0) < 0.05, sprintf("pos=(%.2f, %.2f, %.2f)", $stepMob->x, $stepMob->y, $stepMob->z)];

		// ===== E2E 3: 静止原地转头必须触发 MoveEntityPacket（修复 or/and 优先级 bug） =====
		$lookLevel = new MobE2ETestLevel(function(int $x, int $y, int $z) : int{
			return $y < 64 ? 1 : 0;
		});
		$lookMob = new MobE2ETestMob($lookLevel, 0.5, 64.0, 0.5);
		$lookMob->getLookControl()->setLookAt(5.5, 65.62, 0.5, 15.0, 10.0);
		$lookMob->onUpdate(1);
		$out[] = [
			"e2e_stationary_head_turn_sends_packet",
			count($lookLevel->movementPackets) === 1 and abs($lookLevel->movementPackets[0]["headYaw"]) > 1.0,
			"packets=" . count($lookLevel->movementPackets)
		];

		// ===== E2E 4: 贴脸玩家推离必须在发包前完成（消除 1 tick 穿模回弹） =====
		$pushLevel = new MobE2ETestLevel(function(int $x, int $y, int $z) : int{
			return $y < 64 ? 1 : 0;
		});
		$player = new MobE2ETestPlayer(2.0, 64.0, 2.0);
		$pushLevel->testPlayers = [$player];
		$pushMob = new MobE2ETestMob($pushLevel, 2.05, 64.0, 2.0);
		$pushMob->onUpdate(1);
		$minClear = ($pushMob->width + $player->width) / 2 + \pocketmine\entity\Mob::PLAYER_CLEARANCE;
		$sentPacket = $pushLevel->movementPackets[count($pushLevel->movementPackets) - 1] ?? null;
		$sentDist = $sentPacket === null ? 0.0 : sqrt(($sentPacket["x"] - $player->x) ** 2 + ($sentPacket["z"] - $player->z) ** 2);
		$out[] = [
			"e2e_push_away_before_packet",
			$sentPacket !== null and $sentDist >= $minClear - 0.02,
			sprintf("sentDist=%.2f minClear=%.2f", $sentDist, $minClear)
		];

		// ===== E2E 5: 绕 2 格墙 A* 寻路 + 平滑转弯 =====
		$wallLevel = new MobE2ETestLevel(function(int $x, int $y, int $z) : int{
			if($y < 64){
				return 1;
			}
			// x=3, z in [-2..2], y in [64, 65] 建一堵 2 格高墙
			if($x === 3 and $z >= -2 and $z <= 2 and ($y === 64 or $y === 65)){
				return 1;
			}
			return 0;
		});
		$wallMob = new MobE2ETestMob($wallLevel, 0.5, 64.0, 0.5);
		$wallMob->getNavigator()->moveTo(new \pocketmine\math\Vector3(6.5, 64.0, 0.5), 0.35);
		$clippedWall = false;
		for($t = 1; $t <= 160; ++$t){
			$wallMob->onUpdate($t);
			$bx = (int) floor($wallMob->x);
			$bz = (int) floor($wallMob->z);
			if($bx === 3 and $bz >= -2 and $bz <= 2){
				$clippedWall = true;
			}
		}
		$out[] = ["e2e_wall_detour_reaches_goal", !$clippedWall and $wallMob->distance(new \pocketmine\math\Vector3(6.5, 64.0, 0.5)) < 1.5, sprintf("pos=(%.2f, %.2f, %.2f)", $wallMob->x, $wallMob->y, $wallMob->z)];

		// ===== E2E 6: 击退期间 AI 短路，物理抛物线完整保留 =====
		$kbLevel = new MobE2ETestLevel(function(int $x, int $y, int $z) : int{
			return $y < 64 ? 1 : 0;
		});
		$kbMob = new MobE2ETestMob($kbLevel, 0.5, 64.0, 0.5);
		$kbMob->yaw = -90.0;
		$kbMob->getNavigator()->moveTo(new \pocketmine\math\Vector3(10.5, 64.0, 0.5), 0.35);
		$kbMob->onUpdate(1);
		// 模拟向 -X 方向击退 + 向上 0.4
		$kbMob->motionX = -0.4;
		$kbMob->motionY = 0.4;
		$kbMob->motionZ = 0.0;
		$kbMob->setKnockbackTicks(10);
		$peakY = $kbMob->y;
		$minX = $kbMob->x;
		for($t = 2; $t <= 12; ++$t){
			$kbMob->onUpdate($t);
			$peakY = max($peakY, $kbMob->y);
			$minX = min($minX, $kbMob->x);
		}
		$out[] = ["e2e_knockback_parabola_and_ai_yield", $peakY > 64.5 and $minX < 0.0, sprintf("peakY=%.2f minX=%.2f", $peakY, $minX)];

		// ===== E2E 7: GoalSelector 高优先级确定性抢占（不交替抽搐） =====
		$goalLevel = new MobE2ETestLevel(function(int $x, int $y, int $z) : int{
			return $y < 64 ? 1 : 0;
		});
		$goalMob = new MobE2ETestMob($goalLevel, 0.5, 64.0, 0.5);
		$lowMove = new MobE2EScriptedGoal($goalMob, "LowStroll", 5, \pocketmine\entity\ai\behavior\Behavior::CONTROL_MOVE, true, true, true);
		$highFlee = new MobE2EScriptedGoal($goalMob, "HighFlee", 1, \pocketmine\entity\ai\behavior\Behavior::CONTROL_MOVE, false, false, true);
		$lookGoal = new MobE2EScriptedGoal($goalMob, "Look", 6, \pocketmine\entity\ai\behavior\Behavior::CONTROL_LOOK, true, true, true);
		$goalMob->addBehavior($lowMove);
		$goalMob->addBehavior($highFlee);
		$goalMob->addBehavior($lookGoal);

		$goalMob->onUpdate(1);
		$step1Ok = ($lowMove->ticks === 1 and $highFlee->ticks === 0 and $lookGoal->ticks === 1);

		$highFlee->setActive(true);
		for($t = 2; $t <= 6; ++$t){
			$goalMob->onUpdate($t);
		}
		$step2Ok = ($highFlee->ticks === 5 and $lowMove->ends === 1 and $lowMove->ticks === 1 and $lookGoal->ticks === 6);
		$out[] = ["e2e_goal_selector_preempts_cleanly", $step1Ok and $step2Ok, sprintf("low=%d high=%d look=%d", $lowMove->ticks, $highFlee->ticks, $lookGoal->ticks)];

		// ===== E2E 8: MoveControl autoTurn 直接移动不倒退、不横滑 =====
		$turnLevel = new MobE2ETestLevel(function(int $x, int $y, int $z) : int{
			return $y < 64 ? 1 : 0;
		});
		$turnMob = new MobE2ETestMob($turnLevel, 0.5, 64.0, 0.5);
		$turnMob->yaw = 180.0; // 初始背对目标（-Z）
		$targetPos = new \pocketmine\math\Vector3(5.5, 64.0, 0.5); // 目标在 +X
		for($t = 1; $t <= 45; ++$t){
			$turnMob->getMoveControl()->setWantedPosition($targetPos, 0.35, true);
			$turnMob->onUpdate($t);
		}
		$out[] = ["e2e_move_control_auto_turn_reaches_target", $turnMob->distance($targetPos) < 1.0, sprintf("pos=(%.2f, %.2f) yaw=%.1f", $turnMob->x, $turnMob->z, $turnMob->yaw)];

		// ===== E2E 9: TargetSelector 独立于 GoalSelector 协同工作 =====
		$targetLevel = new MobE2ETestLevel(function(int $x, int $y, int $z) : int{
			return $y < 64 ? 1 : 0;
		});
		$targetMob = new MobE2ETestMob($targetLevel, 0.5, 64.0, 0.5);
		$targetGoal = new MobE2EScriptedGoal($targetMob, "SelectTarget", 1, \pocketmine\entity\ai\behavior\Behavior::CONTROL_TARGET, true, true, true);
		$moveGoal = new MobE2EScriptedGoal($targetMob, "Chase", 2, \pocketmine\entity\ai\behavior\Behavior::CONTROL_MOVE, true, true, true);
		$targetMob->addTargetGoal($targetGoal);
		$targetMob->addBehavior($moveGoal);
		for($t = 1; $t <= 5; ++$t){
			$targetMob->onUpdate($t);
		}
		$out[] = ["e2e_target_selector_runs_independently", $targetGoal->ticks === 5 and $moveGoal->ticks === 5, sprintf("target=%d move=%d", $targetGoal->ticks, $moveGoal->ticks)];

		// ===== E2E 10: 水中 FloatGoal 上浮且不火箭弹飞 =====
		$waterLevel = new MobE2ETestLevel(function(int $x, int $y, int $z) : int{
			if($y < 60){
				return 1;
			}
			if($y <= 63){
				return 9; // 水
			}
			return 0;
		});
		$waterMob = new MobE2ETestMob($waterLevel, 0.5, 60.5, 0.5);
		$waterMob->onGround = false;
		$waterMob->addBehavior(new \pocketmine\entity\ai\behavior\FloatGoal($waterMob));
		$maxWaterY = $waterMob->y;
		for($t = 1; $t <= 100; ++$t){
			$waterMob->onUpdate($t);
			$maxWaterY = max($maxWaterY, $waterMob->y);
		}
		$out[] = ["e2e_water_float_rises_without_rocket", $maxWaterY > 61.5 and $maxWaterY < 66.0, sprintf("maxWaterY=%.2f", $maxWaterY)];

		// ===== E2E 11: 水中击退仍保留抛物线抬升与水平击退（不只平移） =====
		$wkbMob = new MobE2ETestMob($waterLevel, 0.5, 61.0, 0.5);
		$wkbMob->onGround = false;
		$wkbMob->motionY = -0.15;
		$wkbMob->knockBack($player, 4, -1.0, 0.0, 0.4);
		$wkbPeakY = $wkbMob->y;
		$wkbMinX = $wkbMob->x;
		for($t = 1; $t <= 10; ++$t){
			$wkbMob->onUpdate($t);
			$wkbPeakY = max($wkbPeakY, $wkbMob->y);
			$wkbMinX = min($wkbMinX, $wkbMob->x);
		}
		$out[] = ["e2e_water_knockback_lifts_and_pushes", $wkbPeakY > 61.5 and $wkbMinX < 0.0, sprintf("peakY=%.2f minX=%.2f", $wkbPeakY, $wkbMinX)];

		return $out;
	}
}
