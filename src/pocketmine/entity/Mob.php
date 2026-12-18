<?php

namespace pocketmine\entity;

use pocketmine\entity\ai\behavior\Behavior;
use pocketmine\entity\ai\behavior\FloatGoal;
use pocketmine\entity\ai\control\GoalSelector;
use pocketmine\entity\ai\control\JumpControl;
use pocketmine\entity\ai\control\LookControl;
use pocketmine\entity\ai\control\MoveControl;
use pocketmine\entity\ai\navigation\NodeEvaluator;
use pocketmine\entity\ai\navigation\PathNavigate;
use pocketmine\level\Level;
use pocketmine\math\Vector3;
use pocketmine\Player;
use pocketmine\utils\Random;

abstract class Mob extends Creature{

	/**
	 * 生物与玩家中心之间必须保持的额外水平空隙（格）。
	 *
	 * 玩家的第一人称相机位于身体中心，客户端模型通常比服务端的
	 * width/height 更大（末影人客户端是 0.6 x 2.9，服务端是 0.3 x 1.8）。
	 * 距离过近时相机会落在模型内部，被近裁剪面切开的模型会渲染成
	 * 一直延伸到准心的黑色三角。0.4 是让相机退出模型并留出摆臂余量。
	 */
	const PLAYER_CLEARANCE = 0.4;

	/**
	 * 提前起跳时使用的竖直速度。
	 *
	 * 0.42 的跳跃在当前离散重力（先减 0.08 再移动）下最高只能到约 0.9 格，
	 * 从半格远起跳时不一定能赶在贴到台阶侧面前越过 1 格顶面。0.5 的峰值
	 * 约 1.3 格，能在探测到台阶后的 3~8 tick 内稳定越过。
	 */
	const EARLY_STEP_JUMP = 0.5;

	/**
	 * 跨 1 格台阶的高度；1 格台阶由 Entity::move() 自动抬升，
	 * 不触发 0.42 跳跃，0.42 只在 stepHeight 不足时兜底。
	 */
	protected $stepHeight = 1.0;

	/** @var Behavior[] 兼容旧子类/测试直接读取的属性镜像 */
	protected $behaviors = [];

	/** @var Behavior[] 当前正在运行的行为（与 GoalSelector 同步） */
	protected $runningBehaviors = [];

	/** @var Behavior|null 当前优先级最高的行为（兼容旧接口） */
	protected $currentBehavior = null;

	/** @var Random */
	public $random;

	/** @var bool */
	protected $behaviorsEnabled = false;

	/** @var bool 当前是否有行为在控制视线（避免寻路覆盖 lookAt） */
	private $lookControlled = false;

	/** @var GoalSelector|null 行动行为仲裁器 */
	private $goalSelector = null;

	/** @var GoalSelector|null 目标选择仲裁器（独立于行动列表） */
	private $targetSelector = null;

	/** @var PathNavigate|null */
	private $navigator = null;

	/** @var MoveControl|null 懒加载：行为/寻路只声明目标，motion 由它统一施加 */
	private $moveControl = null;

	/** @var JumpControl|null 懒加载：统一跳跃意图控制 */
	private $jumpControl = null;

	/** @var LookControl|null 懒加载：统一头部与视角控制 */
	private $lookControl = null;

	/** @var NodeEvaluator|null 复用的地形评估器（随 Level 切换重建） */
	private $nodeEvaluator = null;

	/** @var Level|null 与 $nodeEvaluator 绑定的世界实例 */
	private $nodeEvaluatorLevel = null;

	/** @var int 上一次由 moveInDirection() 写入 motion 的 tick */
	private $lastMoveTick = -1;

	public function getGoalSelector() : GoalSelector{
		if($this->goalSelector === null){
			$this->goalSelector = new GoalSelector();
		}
		return $this->goalSelector;
	}

	public function getTargetSelector() : GoalSelector{
		if($this->targetSelector === null){
			$this->targetSelector = new GoalSelector();
		}
		return $this->targetSelector;
	}

	public function getNavigator() : PathNavigate{
		if($this->navigator === null){
			$this->navigator = new PathNavigate($this);
		}
		return $this->navigator;
	}

	public function getMoveControl() : MoveControl{
		if($this->moveControl === null){
			$this->moveControl = new MoveControl($this);
		}
		return $this->moveControl;
	}

	public function getJumpControl() : JumpControl{
		if($this->jumpControl === null){
			$this->jumpControl = new JumpControl($this);
		}
		return $this->jumpControl;
	}

	public function getLookControl() : LookControl{
		if($this->lookControl === null){
			$this->lookControl = new LookControl($this);
		}
		return $this->lookControl;
	}

	public function initEntity(){
		parent::initEntity();
		$this->random = new Random();
		$this->behaviorsEnabled = $this->level->getServer()->aiEnabled;

		// 原版所有 Mob 都带 float goal（优先级 0，不占控制位），这里统一注册，
		// 避免每个动物各写一遍；水中且不在地面时才生效。
		$this->addBehavior(new FloatGoal($this));
	}

	public function onUpdate($currentTick){
		if($this->closed){
			return false;
		}

		// 死亡后仍然要让 Creature/Entity 处理 deadTicks、despawn 和 close，
		// 否则尸体会永远留在 updateEntities 里。
		if(!$this->isAlive()){
			$this->stopAllBehaviors();
			if($this->navigator !== null){
				$this->navigator->clearPath();
			}
			if($this->jumpControl !== null){
				$this->jumpControl->clear();
			}
			if($this->lookControl !== null){
				$this->lookControl->clear();
			}
			return parent::onUpdate($currentTick);
		}

		if($this->behaviorsEnabled){
			$this->tickBehaviors();
		}

		// 导航更新（在 Behavior 更新之后、物理步进之前输出移动目标）
		if($this->navigator !== null){
			$this->navigator->update();
		}

		// 统一移动层：本 tick 只在这里（或首次 moveInDirection）写一次 motion。
		if($this->moveControl !== null){
			$this->moveControl->tick();
		}

		// 统一视线层：平滑更新 headYaw/pitch，避免停留期微抖或头身分离僵硬。
		if($this->behaviorsEnabled){
			$this->getLookControl()->tick($this->lookControlled);
		}

		$return = parent::onUpdate($currentTick);

		// Entity::onUpdate() 的默认返回值通常为 false；Level 会据此把实体从
		// updateEntities 移除，只有随机区块 tick 才会重新 scheduleUpdate()。
		// 活着的生物必须每 tick 留在更新队列里，与原版一致。
		return $return || !$this->closed;
	}

	/**
	 * 物理步进前消费跳跃意图。
	 */
	protected function beforeTravel() : void{
		if($this->jumpControl !== null){
			$this->jumpControl->tick();
		}
	}

	/**
	 * 物理步进后、Entity::updateMovement() 发包前执行玩家分离推离，
	 * 确保客户端收到的坐标已经是合法的推离后位置，消除 1 tick 穿模回弹。
	 */
	protected function afterTravel() : void{
		if(!$this->closed and $this->isAlive()){
			$this->pushAwayFromPlayers();
		}
	}

	/**
	 * 生物同步发包：普通行走只发送 MoveEntityPacket，不发送 SetEntityMotionPacket，
	 * 避免 MCPE 0.14 客户端位置插值与速度外推互相打架导致高频抽搐；
	 * 仅在击退窗口内下发 motion 包以呈现真实抛物线击退。
	 */
	protected function updateMovement(){
		$diffPosition = ($this->x - $this->lastX) ** 2 + ($this->y - $this->lastY) ** 2 + ($this->z - $this->lastZ) ** 2;
		$diffRotation = ($this->yaw - $this->lastYaw) ** 2 + ($this->pitch - $this->lastPitch) ** 2 + ($this->headYaw - $this->lastHeadYaw) ** 2;

		if($diffPosition > 0.0004 or $diffRotation > 6.25){
			$this->lastX = $this->x;
			$this->lastY = $this->y;
			$this->lastZ = $this->z;

			$this->lastYaw = $this->yaw;
			$this->lastPitch = $this->pitch;
			$this->lastHeadYaw = $this->headYaw;

			$this->level->addEntityMovement($this->chunk->getX(), $this->chunk->getZ(), $this->id, $this->x, $this->getNetworkY(), $this->z, $this->yaw, $this->pitch, $this->headYaw);
		}

		if($this->isKnockedBack() or $this->motionY > 0.2){
			$diffMotion = ($this->motionX - $this->lastMotionX) ** 2 + ($this->motionY - $this->lastMotionY) ** 2 + ($this->motionZ - $this->lastMotionZ) ** 2;
			if($diffMotion > 0.0025){
				$this->lastMotionX = $this->motionX;
				$this->lastMotionY = $this->motionY;
				$this->lastMotionZ = $this->motionZ;
				$this->level->addEntityMotion($this->chunk->getX(), $this->chunk->getZ(), $this->id, $this->motionX, $this->motionY, $this->motionZ);
			}
		}else{
			$this->lastMotionX = $this->motionX;
			$this->lastMotionY = $this->motionY;
			$this->lastMotionZ = $this->motionZ;
		}
	}

	/**
	 * 把生物从与其重叠的玩家身上水平推开。
	 *
	 * 只移动生物、不移动玩家：直接改玩家坐标会造成客户端回拉/橡皮筋。
	 */
	protected function pushAwayFromPlayers() : void{
		if($this->level === null or $this->justCreated){
			return;
		}

		foreach($this->level->getPlayers() as $player){
			if(!($player instanceof Player) or $player->closed or !$player->isAlive() or $player->isSpectator()){
				continue;
			}

			// 先做廉价的距离筛选。
			if(abs($this->x - $player->x) > 3.0 or abs($this->z - $player->z) > 3.0){
				continue;
			}

			// 不能只判断服务端包围盒相交：玩家的相机在 eyeHeight（1.62），
			// 而客户端模型（例如末影人是 0.6 x 2.9）比服务端 width/height 更大，
			// 两个包围盒还没相交时相机就已经在模型内部了。
			$minDistance = ($this->width + $player->width) / 2 + self::PLAYER_CLEARANCE;
			$dx = $this->x - $player->x;
			$dz = $this->z - $player->z;
			if(abs($dx) > $minDistance or abs($dz) > $minDistance){
				continue;
			}
			if($this->y >= $player->y + $player->height or $this->y + $this->height <= $player->y){
				continue;
			}

			$push = self::separationPush($dx, $dz, $minDistance);
			if($push === null){
				continue;
			}

			list($normalX, $normalZ, $distance) = $push;

			// 用实体自身的移动解算推开，避免把生物直接塞进墙里。
			$beforeX = $this->x;
			$beforeZ = $this->z;
			$this->move($normalX * $distance, 0, $normalZ * $distance);
			if(abs($this->x - $beforeX) < 1.0E-4 and abs($this->z - $beforeZ) < 1.0E-4){
				// 完全被墙挡住，推不动；保持原样，交给行为/寻路处理。
				continue;
			}

			// 去掉朝玩家内部的速度分量，否则下一 tick 又会贴回去。
			$inward = $this->motionX * $normalX + $this->motionZ * $normalZ;
			if($inward < 0){
				$this->motionX -= $inward * $normalX;
				$this->motionZ -= $inward * $normalZ;
			}
		}
	}

	/**
	 * 计算两个重叠实体的水平分离量（纯函数，方便离线测试）。
	 *
	 * @param float $dx          生物中心相对玩家中心的 X 偏移
	 * @param float $dz          生物中心相对玩家中心的 Z 偏移
	 * @param float $minDistance 两个中心允许的最小水平距离
	 *
	 * @return float[]|null [单位法线X, 单位法线Z, 需要推开的距离]；已经分开则返回 null
	 */
	public static function separationPush(float $dx, float $dz, float $minDistance) : ?array{
		if($minDistance <= 0){
			return null;
		}

		$distanceSquared = $dx * $dx + $dz * $dz;
		if($distanceSquared < 1.0E-8){
			// 两者中心完全重合：固定沿 +X 推开，避免除零产生 NaN/NAN 坐标。
			return [1.0, 0.0, $minDistance];
		}

		$distance = sqrt($distanceSquared);
		if($distance >= $minDistance){
			return null;
		}

		return [$dx / $distance, $dz / $distance, $minDistance - $distance];
	}

	/**
	 * 依次更新 targetSelector 与 goalSelector，并同步兼容镜像字段。
	 */
	private function tickBehaviors() : void{
		if($this->targetSelector !== null){
			$this->targetSelector->tick();
		}

		$selector = $this->getGoalSelector();
		$selector->tick();
		$this->syncSelectorState($selector);
	}

	private function stopAllBehaviors() : void{
		if($this->targetSelector !== null){
			$this->targetSelector->stopAll();
		}
		if($this->goalSelector !== null){
			$this->goalSelector->stopAll();
		}
		$this->runningBehaviors = [];
		$this->currentBehavior = null;
		$this->lookControlled = false;
	}

	private function syncSelectorState(GoalSelector $selector) : void{
		$this->behaviors = $selector->getGoals();
		$this->runningBehaviors = $selector->getRunningGoals();
		$this->currentBehavior = $selector->getCurrentGoal();
		$this->lookControlled = $selector->isControlFlagActive(Behavior::CONTROL_LOOK);
	}

	public function isLookControlled() : bool{
		return $this->lookControlled;
	}

	public function getCurrentBehavior(){
		return $this->currentBehavior;
	}

	/** @return Behavior[] */
	public function getRunningBehaviors() : array{
		return $this->runningBehaviors;
	}

	public function addBehavior(Behavior $behavior){
		$selector = $this->getGoalSelector();
		$selector->addGoal($behavior);
		$this->behaviors = $selector->getGoals();
	}

	public function addTargetGoal(Behavior $behavior) : void{
		$this->getTargetSelector()->addGoal($behavior);
	}

	public function setBehavior(int $index, Behavior $behavior){
		$selector = $this->getGoalSelector();
		$selector->setGoal($index, $behavior);
		$this->behaviors = $selector->getGoals();
	}

	public function removeBehavior(int $index){
		$selector = $this->getGoalSelector();
		$selector->removeGoal($index);
		$this->syncSelectorState($selector);
	}

	public function isBehaviorsEnabled() : bool{
		return $this->behaviorsEnabled;
	}

	/**
	 * 是否有正在运行、且声明了 CONTROL_MOVE 的行为。
	 * FloatGoal / RestrictSunGoal 这类不占控制位的 Goal 不算，
	 * 否则 FlyingAnimal 会把它们误判成“移动已被行为接管”。
	 */
	public function isMovementControlled() : bool{
		if($this->goalSelector !== null){
			return $this->goalSelector->isControlFlagActive(Behavior::CONTROL_MOVE);
		}
		foreach($this->runningBehaviors as $behavior){
			if(($behavior->getControlFlags() & Behavior::CONTROL_MOVE) !== 0){
				return true;
			}
		}
		return false;
	}

	public function setBehaviorsEnabled(bool $enabled = true){
		$this->behaviorsEnabled = $enabled;
		if(!$enabled){
			$this->stopAllBehaviors();
			if($this->navigator !== null){
				$this->navigator->clearPath();
			}
			if($this->jumpControl !== null){
				$this->jumpControl->clear();
			}
			if($this->lookControl !== null){
				$this->lookControl->clear();
			}
		}
	}

	// ===== 地形感知移动（供 Behavior 与 PathNavigate 使用）=====

	/**
	 * 身体需要占用的方块层数（脚底那一层算第 1 层）。
	 *
	 * 默认按碰撞箱高度向上取整：1.8 格高的普通生物是 2 层。
	 * 末影人等"客户端模型明显高于碰撞箱"的生物可以覆写，
	 * 让寻路和移动检测按真实模型高度留出空间，避免钻进矮隧道。
	 *
	 * @return int
	 */
	public function getBodyLayers() : int{
		return max(1, (int) ceil($this->height));
	}

	/**
	 * 本 tick 是否还可以写入一次 motion。
	 * 同一 tick 内只允许第一次调用生效，后续调用视为“已被其他来源占用”，
	 * 防止行为层与寻路层在同一 tick 互相覆盖。
	 */
	public function canApplyMove() : bool{
		if($this->lastMoveTick === $this->ticksLived){
			return false;
		}
		$this->lastMoveTick = $this->ticksLived;
		return true;
	}

	private function getNodeEvaluator(Level $level) : NodeEvaluator{
		if($this->nodeEvaluator === null or $this->nodeEvaluatorLevel !== $level){
			$this->nodeEvaluator = new NodeEvaluator($level);
			$this->nodeEvaluatorLevel = $level;
		}
		return $this->nodeEvaluator;
	}

	/**
	 * 智能水平移动（自动应对地形、台阶、落差检测）
	 * @param Vector3 $direction 水平方向单位向量（仅 x/z 有效）
	 * @param float   $speed     移动速度（motion 大小）
	 * @return bool true=移动成功（或本 tick 已有其他来源写过 motion），false=被阻挡
	 */
	public function moveInDirection(Vector3 $direction, float $speed) : bool{
		$level = $this->getLevel();
		if($level === null){
			return false;
		}

		if($this->isKnockedBack()){
			// 击退窗口内由 knockBack() 的 motion 主导，AI 不要覆盖。
			return true;
		}

		if(!$this->canApplyMove()){
			// 本 tick 的 motion 已经由更早的调用写入，保留第一份结果。
			return true;
		}

		// 水中上浮由 FloatGoal 统一控制（头部露水面即停止），不在此硬写 0.12 防止水面蹦哒。

		// 探测前方约半格，用于发现墙、断崖和危险方块。
		// 探测到墙时也要继续施加水平 motion，让 Entity::move() 的碰撞逻辑
		// 把移动削成贴墙/沿墙滑行；否则生物会停在离墙半格处，然后每 10 tick
		// 重算一次路径，看起来像原地回弹、走不到位。
		$probe = $speed + 0.5;
		$x = $this->x + $direction->x * $probe;
		$z = $this->z + $direction->z * $probe;
		$evaluator = $this->getNodeEvaluator($level);
		$groundY = $evaluator->findGroundY($x, $this->y, $z, $this->getBodyLayers(), $this->width, max(1.2, $this->stepHeight), 1.1);
		$blocked = false;
		if($groundY === null){
			$blocked = !$evaluator->isBodyClear($x, $this->y, $z, $this->getBodyLayers(), $this->width, false);
			if(!$blocked and (!$this->isInsideOfWater() or !$evaluator->isBodyClear($x, $this->y, $z, $this->height, $this->width))){
				$this->motionX = $this->motionZ = 0.0;
				return false;
			}
		}

		// 对标量速度做惯性平滑过渡，同时保持速度方向与身体朝向严格一致（零侧滑）
		$currentSpeed = sqrt($this->motionX * $this->motionX + $this->motionZ * $this->motionZ);
		$blendedSpeed = $currentSpeed * 0.3 + $speed * 0.7;
		$this->motionX = $direction->x * $blendedSpeed;
		$this->motionZ = $direction->z * $blendedSpeed;

		// 台阶判断要用脚底的实际高度差：贴地时 y 与 floor(y) 可能差一点点，
		// 只比较 (groundY - floor(y)) 会让生物每 tick 都触发一次跳跃。
		$dx = (int) floor($x);
		$dy = (int) floor($this->y);
		$dz = (int) floor($z);
		$inWater = $this->isInsideOfWater();
		if($groundY !== null and $this->onGround and !$inWater){
			$stepUp = $groundY - $this->y;
			$stepBlock = $level->getBlock(new Vector3($dx, $dy, $dz));
			$stepTop = $stepBlock->getBoundingBox();
			$stepRise = $stepTop === null ? 0.0 : $stepTop->maxY - $this->y;

			if($stepUp > 0.01 and $stepUp <= $this->stepHeight + 0.001 and $stepRise >= 0.9){
				// 提前起跳：探测列是整格台阶时，通过 JumpControl 登记并在本 tick 生效。
				$this->getJumpControl()->requestJump(self::EARLY_STEP_JUMP);
				$this->motionY = max($this->motionY, self::EARLY_STEP_JUMP);
			}elseif(self::needsStepJump($this->y, $groundY, $this->onGround, $inWater, $this->stepHeight)){
				$this->getJumpControl()->requestJump(JumpControl::DEFAULT_JUMP_VELOCITY);
				$this->motionY = max($this->motionY, JumpControl::DEFAULT_JUMP_VELOCITY);
			}
		}elseif($groundY !== null and $groundY - $this->y < -1.1 and $this->onGround){
			$this->motionY = -0.15;
		}

		// 返回 false 让 MoveControl 累计 blockedTicks，到阈值后重算路径。
		return !$blocked;
	}

	/**
	 * 是否需要为台阶起跳（兜底）。
	 *
	 * @param float $feetY      实体脚底 y
	 * @param float $groundY    目标列可站立的地面 y
	 * @param bool  $onGround
	 * @param bool  $inWater
	 * @param float $stepHeight 实体自身可跨越的高度
	 * @return bool
	 */
	public static function needsStepJump(float $feetY, float $groundY, bool $onGround, bool $inWater, float $stepHeight = 1.0) : bool{
		if(!$onGround or $inWater){
			return false;
		}

		$stepUp = $groundY - $feetY;

		return $stepUp > $stepHeight + 0.001 and $stepUp <= 1.2;
	}

	/**
	 * 静态地形检测：获取目标位置的地面 Y
	 * @return int|null 可站立的地面 Y 点，null=无法通行
	 */
	public static function pickGroundY(Level $level, int $x, int $dy, int $z, float $height = 1.8, float $width = 0.6) : ?int{
		$ground = (new NodeEvaluator($level))->findGroundY($x + 0.5, $dy, $z + 0.5, $height, $width, 1.0, 2.0);
		return $ground === null ? null : (int) ceil($ground);
	}
}
