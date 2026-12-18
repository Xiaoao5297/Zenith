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

namespace pocketmine\entity\ai\control;

use pocketmine\entity\Mob;

/**
 * 生物跳跃控制层（对应 Java EntityJumpHelper / MCPE JumpControl）。
 *
 * 行为层与移动层只通过 requestJump() 声明起跳意图，
 * 由统一物理步进（Creature::travel）在地面且未处于击退状态时消费，
 * 避免同一 tick 内多处覆盖 motionY 或起跳速度被地面清零逻辑吞掉。
 */
class JumpControl{

	/** 标准生物起跳初速度 */
	public const DEFAULT_JUMP_VELOCITY = 0.42;

	/** @var Mob */
	private $entity;

	/** @var bool */
	private $pendingJump = false;

	/** @var float */
	private $pendingVelocity = 0.0;

	public function __construct(Mob $entity){
		$this->entity = $entity;
	}

	/**
	 * 请求本 tick 起跳；同 tick 多次请求保留更高的有效速度。
	 */
	public function requestJump(float $velocity = self::DEFAULT_JUMP_VELOCITY) : void{
		if($velocity <= 0.0 or !is_finite($velocity)){
			return;
		}
		if(!$this->pendingJump or $velocity > $this->pendingVelocity){
			$this->pendingJump = true;
			$this->pendingVelocity = $velocity;
		}
	}

	public function hasPendingJump() : bool{
		return $this->pendingJump;
	}

	public function getPendingVelocity() : float{
		return $this->pendingVelocity;
	}

	/**
	 * 消费跳跃请求并应用到实体（只在贴地且未被击退时生效）。
	 *
	 * @return bool true 表示本 tick 实际触发了起跳
	 */
	public function tick() : bool{
		if(!$this->pendingJump){
			return false;
		}

		$velocity = $this->pendingVelocity;
		$this->clear();

		if($this->entity->isKnockedBack() or !$this->entity->onGround){
			return false;
		}

		$this->entity->motionY = max($this->entity->motionY, $velocity);
		return true;
	}

	public function clear() : void{
		$this->pendingJump = false;
		$this->pendingVelocity = 0.0;
	}
}
