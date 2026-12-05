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
 * 末影人高度检测回归测试。
 *
 * 客户端末影人模型是 0.6 x 2.9 格，但服务端碰撞箱只有 1.8 格。
 * 如果按普通生物的 2 层做移动检测，末影人会走进 2 格高的隧道，
 * 客户端模型就会穿过天花板。这里验证 Mob::getBodyLayers() 与
 * 寻路/移动检测都按 3 层处理末影人。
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

class EndermanClearanceTestLevel extends \pocketmine\level\Level{

	/** @var callable (x,y,z) => bool 是否固体 */
	private $solidFn;

	public function __construct(callable $solidFn){
		$this->solidFn = $solidFn;
	}

	public function getBlockIdAt(int $x, int $y, int $z) : int{
		return ($this->solidFn)($x, $y, $z) ? 1 : 0;
	}

	public function getBlockDataAt(int $x, int $y, int $z) : int{
		return 0;
	}

	public function getBlock(\pocketmine\math\Vector3 $pos, $cached = true){
		$x = (int) floor($pos->x);
		$y = (int) floor($pos->y);
		$z = (int) floor($pos->z);
		// 带 Position：Block 的碰撞盒按世界坐标计算。
		return \pocketmine\block\Block::get($this->getBlockIdAt($x, $y, $z), 0, new \pocketmine\level\Position($x, $y, $z, $this));
	}

	public function getTickRate(){
		return 1;
	}
}

class EndermanClearanceTestMob extends \pocketmine\entity\Mob{

	/** @var int 测试用身体层数 */
	public $testBodyLayers = 2;

	public function __construct(){
		// 绕过 Entity::__construct()：测试只需要移动检测用到的字段。
		$this->closed = true;
		$this->width = 0.6;
		$this->height = 1.8;
		$this->behaviorsEnabled = false;
		$this->justCreated = true;
		$this->boundingBox = new \pocketmine\math\AxisAlignedBB(0, 0, 0, 0.6, 1.8, 0.6);
	}

	public function getBodyLayers() : int{
		return $this->testBodyLayers;
	}

	public function setLevelForTest(\pocketmine\level\Level $level) : void{
		$this->level = $level;
	}

	public function getName(){
		return "EndermanClearanceTestMob";
	}

	public function close(){
		$this->closed = true;
	}

	public function isInsideOfWater(){
		return false;
	}

	protected function checkChunks(){
	}

	protected function updateFallState($distanceThisTick, $onGround){
	}
}

class EndermanClearanceTestEnderman extends \pocketmine\entity\Enderman{

	public function __construct(){
		// 只为验证 getBodyLayers()，不初始化实体状态。
		$this->closed = true;
	}

	public function close(){
		$this->closed = true;
	}
}

class EndermanClearanceTest{

	public static function run() : array{
		$out = [];

		if(\pocketmine\block\Block::$fullList === null){
			\pocketmine\block\Block::init();
		}

		// 1) 末影人声明自己需要 3 层；普通生物仍是 2 层。
		$enderman = new EndermanClearanceTestEnderman();
		$out[] = ["enderman_body_layers_is_three", $enderman->getBodyLayers() === 3, "layers=" . $enderman->getBodyLayers()];

		$normal = new EndermanClearanceTestMob();
		$out[] = ["normal_mob_body_layers_is_two", $normal->getBodyLayers() === 2, "layers=" . $normal->getBodyLayers()];

		// 2) NodeEvaluator：2 格净空的隧道对末影人不可走，对普通生物可走。
		//    地面在 y<64，天花板在 y=66，脚底格是 y=64（净空 y=64、65 两格）。
		$level = new EndermanClearanceTestLevel(function($x, $y, $z){
			return $y < 64 or $y === 66;
		});
		$evaluator = new \pocketmine\entity\ai\navigation\NodeEvaluator($level);
		$out[] = ["evaluator_allows_two_blocks", $evaluator->isWalkable(0, 64, 0, 2) === true, "2 层 -> 应可通行"];
		$out[] = ["evaluator_rejects_two_blocks_for_enderman", $evaluator->isWalkable(0, 64, 0, 3) === false, "3 层 -> 2 格净空应拒绝"];

		// 3) 移动检测：同一地形下，3 层生物不应走进 2 格隧道。
		$tunnelMob = new EndermanClearanceTestMob();
		$tunnelMob->testBodyLayers = 3;
		$tunnelMob->setLevelForTest($level);
		$tunnelMob->closed = false;
		$tunnelMob->setPosition(new \pocketmine\level\Position(0.5, 64.0, 0.5, $level));
		$tunnelMob->onGround = true;
		$tunnelMob->ticksLived = 0;

		$blockedForEnderman = $tunnelMob->moveInDirection(new \pocketmine\math\Vector3(1, 0, 0), 0.2);

		$normalMob = new EndermanClearanceTestMob();
		$normalMob->testBodyLayers = 2;
		$normalMob->setLevelForTest($level);
		$normalMob->closed = false;
		$normalMob->setPosition(new \pocketmine\level\Position(0.5, 64.0, 0.5, $level));
		$normalMob->onGround = true;
		$normalMob->ticksLived = 0;

		$allowedForNormal = $normalMob->moveInDirection(new \pocketmine\math\Vector3(1, 0, 0), 0.2);

		$out[] = ["enderman_refuses_two_block_tunnel", $blockedForEnderman === false, "返回 " . var_export($blockedForEnderman, true)];
		$out[] = ["normal_mob_allows_two_block_tunnel", $allowedForNormal === true, "返回 " . var_export($allowedForNormal, true)];

		// 4) 寻路侧也必须使用 getBodyLayers()，否则 A* 仍会把末影人导进矮隧道。
		$pathSource = file_get_contents(dirname(__DIR__) . "/src/pocketmine/entity/ai/navigation/PathNavigate.php");
		$out[] = ["pathfinding_uses_body_layers", substr_count($pathSource, "getBodyLayers()") >= 2, "PathNavigate 中 getBodyLayers() 出现 " . substr_count($pathSource, "getBodyLayers()") . " 次"];

		$mobSource = file_get_contents(dirname(__DIR__) . "/src/pocketmine/entity/Mob.php");
		$out[] = ["move_uses_body_layers", substr_count($mobSource, "getBodyLayers()") >= 3, "Mob::moveInDirection 必须按 getBodyLayers() 检查头顶（出现 " . substr_count($mobSource, "getBodyLayers()") . " 次）"];

		return $out;
	}
}
