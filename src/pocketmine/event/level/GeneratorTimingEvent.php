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

namespace pocketmine\event\level;

use pocketmine\event\Event;

/**
 * 异步区块生成任务完成后在主线程派发的地形阶段采样事件。
 *
 * 仅在 `debug.generator-timing` 开启时产生。stage 行为标量数组：
 * `chunkX`, `chunkZ`, `stage`, `wallMs`, `memoryDeltaBytes`。
 */
class GeneratorTimingEvent extends Event{
	public static $handlerList = null;

	/** @var string */
	private $taskType;
	/** @var string */
	private $levelName;
	/** @var int */
	private $chunkX;
	/** @var int */
	private $chunkZ;
	/** @var array[] */
	private $stages;

	/**
	 * @param string  $taskType  "generation" 或 "population"
	 * @param string  $levelName
	 * @param int     $chunkX
	 * @param int     $chunkZ
	 * @param array[] $stages
	 */
	public function __construct($taskType, $levelName, $chunkX, $chunkZ, array $stages){
		$this->taskType = (string) $taskType;
		$this->levelName = (string) $levelName;
		$this->chunkX = (int) $chunkX;
		$this->chunkZ = (int) $chunkZ;
		$this->stages = $stages;
	}

	/**
	 * @return string
	 */
	public function getTaskType(){
		return $this->taskType;
	}

	/**
	 * @return string
	 */
	public function getLevelName(){
		return $this->levelName;
	}

	/**
	 * @return int
	 */
	public function getChunkX(){
		return $this->chunkX;
	}

	/**
	 * @return int
	 */
	public function getChunkZ(){
		return $this->chunkZ;
	}

	/**
	 * @return array[]
	 */
	public function getStages(){
		return $this->stages;
	}
}
