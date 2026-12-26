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

use pocketmine\plugin\PluginBase;

/**
 * 开发用 XHProf 采样插件。
 *
 * 每隔 interval-ticks 个 tick 打开一次 XHProf，并在下一个 tick 关闭，
 * 因此每个样本覆盖一个完整的服务器 tick（调度器 -> 世界 tick -> 实体/方块更新）。
 * 采样结束后把原始调用边数据与热点报告写到插件数据目录，
 * 用户只需要把 xhprof_merged.json / xhprof_top.txt 发回来。
 */
class Main extends PluginBase{

	/** @var int */
	private $sampleCount = 12;
	/** @var int */
	private $warmupTicks = 200;
	/** @var int */
	private $intervalTicks = 100;
	/** @var int */
	private $flags = 3;
	/** @var array */
	private $edges = [];
	/** @var array */
	private $sampleMeta = [];
	/** @var bool */
	private $cancelled = false;

	public function onEnable(){
		if(!extension_loaded("xhprof")){
			$this->getLogger()->error("没有加载 xhprof 扩展，插件已停用。");
			$this->getLogger()->error("启动参数示例：php73 -d extension=/tmp/xhprof-2.3.10/extension/modules/xhprof.so src/pocketmine/PocketMine.php");
			$this->getServer()->getPluginManager()->disablePlugin($this);
			return;
		}

		$this->saveDefaultConfig();
		$config = $this->getConfig();
		$this->sampleCount = max(1, (int) $config->get("samples", 12));
		$this->warmupTicks = max(0, (int) $config->get("warmup-ticks", 200));
		$this->intervalTicks = max(1, (int) $config->get("interval-ticks", 100));
		$this->flags = (int) $config->get("flags", 3);

		$this->getServer()->getScheduler()->scheduleRepeatingTask(new SampleTask($this), 1);
		$this->getLogger()->info("XHProf 采样已排期：warmup {$this->warmupTicks} tick，"
			. "{$this->sampleCount} 个样本，间隔 {$this->intervalTicks} tick。");
	}

	public function onDisable(){
		if($this->cancelled){
			return;
		}
		$this->cancelled = true;
	}

	/** @return int */
	public function getSampleCount(){
		return $this->sampleCount;
	}

	/** @return int */
	public function getWarmupTicks(){
		return $this->warmupTicks;
	}

	/** @return int */
	public function getIntervalTicks(){
		return $this->intervalTicks;
	}

	/** @return int */
	public function getFlags(){
		return $this->flags;
	}

	/**
	 * 合并一个 tick 的 xhprof_disable() 结果。
	 *
	 * @param array $data
	 * @param int $tick
	 */
	public function mergeSample($data, $tick){
		if(!is_array($data)){
			return;
		}

		$edgeCount = 0;
		$totalWt = 0.0;
		foreach($data as $edge => $metrics){
			if(!is_array($metrics)){
				continue;
			}
			if(!isset($this->edges[$edge])){
				$this->edges[$edge] = [
					"ct" => 0,
					"wt" => 0.0,
					"cpu" => 0.0,
					"mu" => 0.0,
					"pmu" => 0.0
				];
			}
			$target = &$this->edges[$edge];
			foreach(["ct", "wt", "cpu", "mu", "pmu"] as $key){
				if(isset($metrics[$key])){
					$target[$key] += $metrics[$key];
				}
			}
			unset($target);
			$edgeCount++;
			if(isset($metrics["wt"]) and $edge === "main()"){
				$totalWt += $metrics["wt"];
			}
		}

		$this->sampleMeta[] = [
			"tick" => $tick,
			"edges" => $edgeCount,
			"tickWallMs" => round($totalWt / 1000.0, 2)
		];
	}

	/**
	 * 采样完成：写原始数据与热点报告。
	 *
	 * @param int $tick
	 */
	public function finish($tick){
		$dir = $this->getDataFolder();
		if(!is_dir($dir)){
			@mkdir($dir, 0777, true);
		}

		$report = Report::build($this->edges);

		$payload = [
			"plugin" => "ZenithXHProf",
			"version" => "1.0.0",
			"createdAt" => date("c"),
			"finishedTick" => $tick,
			"phpVersion" => PHP_VERSION,
			"zts" => (bool) PHP_ZTS,
			"serverVersion" => $this->getServer()->getVersion(),
			"samples" => $this->sampleMeta,
			"peakMemoryMiB" => round(memory_get_peak_usage(false) / 1048576.0, 2),
			"peakRealMemoryMiB" => round(memory_get_peak_usage(true) / 1048576.0, 2),
			"edges" => $this->edges
		];

		$jsonPath = $dir . "xhprof_merged.json";
		$textPath = $dir . "xhprof_top.txt";
		file_put_contents($jsonPath, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
		file_put_contents($textPath, $report);

		$this->getLogger()->info("XHProf 采样完成，原始数据：{$jsonPath}");
		$this->getLogger()->info("热点报告：{$textPath}");
	}

}
