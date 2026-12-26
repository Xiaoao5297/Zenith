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

use pocketmine\entity\Entity;
use pocketmine\entity\Mob;

/**
 * 生物视线控制层（对应 Java EntityLookHelper / MCPE LookControl）。
 *
 * 统一管理 headYaw 与 pitch 的限速平滑转向：
 * - 有显式注视目标时，按最大角速度将 headYaw/pitch 转向目标，不干扰身体 yaw；
 * - 无注视目标且无 CONTROL_LOOK 行为接管时，将 headYaw 平滑回正到身体 yaw，
 *   并把 pitch 平滑归零，消除停留期头部僵硬或微抖。
 */
class LookControl{

	public const DEFAULT_YAW_SPEED = 10.0;
	public const DEFAULT_PITCH_SPEED = 10.0;

	/** @var Mob */
	private $entity;

	/** @var bool */
	private $hasWanted = false;

	/** @var float */
	private $wantedX = 0.0;

	/** @var float */
	private $wantedY = 0.0;

	/** @var float */
	private $wantedZ = 0.0;

	/** @var float */
	private $maxYawStep = self::DEFAULT_YAW_SPEED;

	/** @var float */
	private $maxPitchStep = self::DEFAULT_PITCH_SPEED;

	public function __construct(Mob $entity){
		$this->entity = $entity;
	}

	public function setLookAt(
		float $x,
		float $y,
		float $z,
		float $maxYawStep = self::DEFAULT_YAW_SPEED,
		float $maxPitchStep = self::DEFAULT_PITCH_SPEED
	) : void{
		if(!is_finite($x) or !is_finite($y) or !is_finite($z)){
			return;
		}
		$this->wantedX = $x;
		$this->wantedY = $y;
		$this->wantedZ = $z;
		$this->maxYawStep = max(0.1, $maxYawStep);
		$this->maxPitchStep = max(0.1, $maxPitchStep);
		$this->hasWanted = true;
	}

	public function hasWantedLook() : bool{
		return $this->hasWanted;
	}

	public function clear() : void{
		$this->hasWanted = false;
	}

	/**
	 * 每 tick 调用一次，更新 headYaw 与 pitch。
	 */
	public function tick(bool $externallyControlled = false) : void{
		if($this->entity->headYaw === null){
			$this->entity->headYaw = $this->entity->yaw;
		}

		if($this->hasWanted){
			$this->hasWanted = false;

			$dx = $this->wantedX - $this->entity->x;
			$dy = $this->wantedY - ($this->entity->y + $this->entity->getEyeHeight());
			$dz = $this->wantedZ - $this->entity->z;
			$horiz = sqrt($dx * $dx + $dz * $dz);

			if($horiz > 1.0E-4){
				$targetYaw = rad2deg(-atan2($dx, $dz));
				$this->entity->headYaw = Entity::turnTowardAngle($this->entity->headYaw, $targetYaw, $this->maxYawStep);
			}

			if($horiz > 1.0E-4 or abs($dy) > 1.0E-4){
				$targetPitch = max(-90.0, min(90.0, rad2deg(-atan2($dy, $horiz))));
				$this->entity->pitch = self::stepLinear($this->entity->pitch, $targetPitch, $this->maxPitchStep);
			}
			return;
		}

		if(!$externallyControlled){
			$this->entity->headYaw = Entity::turnTowardAngle($this->entity->headYaw, $this->entity->yaw, self::DEFAULT_YAW_SPEED);
			$this->entity->pitch = self::stepLinear($this->entity->pitch, 0.0, self::DEFAULT_PITCH_SPEED);
		}
	}

	private static function stepLinear(float $current, float $target, float $maxStep) : float{
		$delta = $target - $current;
		if(abs($delta) <= $maxStep){
			return $target;
		}
		return $current + ($delta > 0.0 ? $maxStep : -$maxStep);
	}
}
