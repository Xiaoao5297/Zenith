<?php

/*
 *  _  __   __
 * | |/ /__| |_ _  _ _ _  _ ___
 * | ' </ -_)  _| || | ' \/ -_)
 * |_|\_\___|\__|\_,_|_||_\___|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 *
 * @author Xiaoao
 * @link https://github.com/Xiaoao5297/Zenith
 */

namespace zenith\xhprof;

use pocketmine\scheduler\PluginTask;

/**
 * 每个 tick 运行一次的状态机：
 * 预热结束后，在某个 tick 的调度器阶段打开 XHProf，
 * 到下一个 tick 的调度器阶段关闭并保存，得到一个完整 tick 的样本。
 */
class SampleTask extends PluginTask{

	/** @var int */
	private $warmupLeft;
	/** @var int */
	private $nextSampleTick = 0;
	/** @var bool */
	private $capturing = false;
	/** @var int */
	private $collected = 0;

	public function __construct(Main $owner){
		parent::__construct($owner);
		$this->warmupLeft = $owner->getWarmupTicks();
	}

	public function onRun($currentTick){
		/** @var Main $owner */
		$owner = $this->getOwner();

		if($this->capturing){
			$data = xhprof_disable();
			$this->capturing = false;
			$owner->mergeSample($data, $currentTick);
			$this->collected++;
			$owner->getLogger()->info("XHProf 样本 {$this->collected}/" . $owner->getSampleCount() . "（tick {$currentTick}）");

			if($this->collected >= $owner->getSampleCount()){
				$owner->finish($currentTick);
				$this->getHandler()->cancel();
				return;
			}
			$this->nextSampleTick = $currentTick + $owner->getIntervalTicks();
			return;
		}

		if($this->warmupLeft > 0){
			$this->warmupLeft--;
			return;
		}

		if($currentTick < $this->nextSampleTick){
			return;
		}

		xhprof_enable($owner->getFlags());
		$this->capturing = true;
	}

}
