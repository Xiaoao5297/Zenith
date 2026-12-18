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

use pocketmine\entity\ai\behavior\Behavior;

/**
 * 独立的行为/目标仲裁器（对应 Java EntityAITasks / MCPE GoalSelector）。
 *
 * 负责按优先级排序，并依据 CONTROL_MOVE / CONTROL_LOOK / CONTROL_JUMP / CONTROL_TARGET
 * 互斥位决定哪些 Behavior 可以并行运行、哪些会被高优先级行为抢占。
 */
class GoalSelector{

	/** @var Behavior[] 按优先级升序排列（数值越小优先级越高） */
	private $goals = [];

	/** @var Behavior[] 当前正在运行的行为 */
	private $runningGoals = [];

	/** @var Behavior|null 当前最高优先级的运行中行为 */
	private $currentGoal = null;

	/** @var int 当前所有运行中行为占用的控制位并集 */
	private $activeControlFlags = 0;

	public function addGoal(Behavior $goal) : void{
		$this->goals[] = $goal;
		$this->sortGoals();
	}

	public function setGoal(int $index, Behavior $goal) : void{
		$this->goals[$index] = $goal;
		$this->sortGoals();
	}

	public function removeGoal(int $index) : void{
		if(isset($this->goals[$index])){
			$removed = $this->goals[$index];
			foreach($this->runningGoals as $runningIndex => $running){
				if($running === $removed){
					$running->onEnd();
					unset($this->runningGoals[$runningIndex]);
				}
			}
			$this->runningGoals = array_values($this->runningGoals);
			unset($this->goals[$index]);
			$this->goals = array_values($this->goals);
			$this->refreshSummary();
		}
	}

	/**
	 * 每 tick 调度一次：停止失效行为 -> 尝试启动/抢占高优先级行为 -> 执行 onTick()。
	 */
	public function tick() : void{
		$running = $this->runningGoals;

		// 1. 停止已经不再满足继续条件的行为
		foreach($running as $index => $goal){
			if(!$goal->canContinue()){
				$goal->onEnd();
				unset($running[$index]);
			}
		}
		$running = array_values($running);

		// 2. 按优先级尝试启动新行为，必要时抢占低优先级且可打断的行为
		foreach($this->goals as $candidate){
			if(in_array($candidate, $running, true)){
				continue;
			}
			if(!$this->canStartGoal($candidate, $running)){
				continue;
			}
			if(!$candidate->shouldStart()){
				continue;
			}

			$candidateFlags = $candidate->getControlFlags();
			if($candidateFlags !== 0){
				foreach($running as $index => $other){
					if(($other->getControlFlags() & $candidateFlags) !== 0 and $other->getPriority() > $candidate->getPriority()){
						$other->onEnd();
						unset($running[$index]);
					}
				}
				$running = array_values($running);
			}

			$candidate->onStart();
			$running[] = $candidate;
		}

		// 3. 更新所有正在运行的行为
		foreach($running as $goal){
			$goal->onTick();
		}

		$this->runningGoals = $running;
		$this->refreshSummary();
	}

	public function stopAll() : void{
		foreach($this->runningGoals as $goal){
			$goal->onEnd();
		}
		$this->runningGoals = [];
		$this->currentGoal = null;
		$this->activeControlFlags = 0;
	}

	/** @return Behavior[] */
	public function getGoals() : array{
		return $this->goals;
	}

	/** @return Behavior[] */
	public function getRunningGoals() : array{
		return $this->runningGoals;
	}

	public function getCurrentGoal() : ?Behavior{
		return $this->currentGoal;
	}

	public function isControlFlagActive(int $flag) : bool{
		return ($this->activeControlFlags & $flag) !== 0;
	}

	private function canStartGoal(Behavior $candidate, array $running) : bool{
		$candidateFlags = $candidate->getControlFlags();
		if($candidateFlags === 0){
			return true;
		}

		foreach($running as $other){
			if(($other->getControlFlags() & $candidateFlags) === 0){
				continue;
			}
			if($other->getPriority() <= $candidate->getPriority()){
				return false;
			}
			if(!$other->canInterrupt()){
				return false;
			}
		}

		return true;
	}

	private function sortGoals() : void{
		usort($this->goals, function(Behavior $a, Behavior $b) : int{
			return $a->getPriority() <=> $b->getPriority();
		});
	}

	private function refreshSummary() : void{
		$this->currentGoal = null;
		$this->activeControlFlags = 0;
		foreach($this->runningGoals as $goal){
			if($this->currentGoal === null or $goal->getPriority() < $this->currentGoal->getPriority()){
				$this->currentGoal = $goal;
			}
			$this->activeControlFlags |= $goal->getControlFlags();
		}
	}
}
