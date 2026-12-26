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

namespace zenith\generatortiming;

use pocketmine\event\level\GeneratorTimingEvent;
use pocketmine\event\Listener;
use pocketmine\plugin\PluginBase;

/**
 * 开发用 Generator Timing 报告插件。
 *
 * 核心在 debug.generator-timing 开启时，于主线程派发 GeneratorTimingEvent。
 * 本插件只把事件里的标量阶段记录攒批写入插件 data folder，不向 worker 线程
 * 注册任何回调，也不逐条打印日志。文件错误只提示一次，绝不影响区块生成。
 */
class Main extends PluginBase implements Listener{

	/** @var ReportWriter|null */
	private $writer = null;

	/** @var string */
	private $session = "";

	public function onEnable(){
		// 旧核心没有这个事件，registerEvents() 会因反射不到参数类型抛异常。
		// 类加载器在找不到类时可能抛 ClassNotFoundException，所以这里连 class_exists 一起兜住。
		$eventAvailable = false;
		try{
			$eventAvailable = class_exists(GeneratorTimingEvent::class);
		}catch(\Throwable $e){
			$eventAvailable = false;
		}
		if(!$eventAvailable){
			$this->getLogger()->error("ZenithGeneratorTiming 需要包含 GeneratorTimingEvent 的新版 Zenith 核心；"
				. "当前服务器未提供该事件，插件将自动禁用。请升级核心，或从 plugins/ 中移除此插件。");
			try{
				$this->getServer()->getPluginManager()->disablePlugin($this);
			}catch(\Throwable $e){
				// 禁用失败也不能把反射/类加载异常抛回插件启用流程。
			}
			return;
		}

		$this->saveDefaultConfig();
		$config = $this->getConfig();

		$batchSize = max(1, (int) $config->get("batch-size", ReportWriter::DEFAULT_BATCH_SIZE));
		$maxBytes = max(1, (int) $config->get("max-file-bytes", ReportWriter::DEFAULT_MAX_BYTES));
		$maxBackups = max(0, (int) $config->get("max-backups", ReportWriter::DEFAULT_MAX_BACKUPS));

		$this->session = date("c");
		$this->writer = new ReportWriter(
			$this->getDataFolder(),
			$batchSize,
			$maxBytes,
			$maxBackups,
			function($message){
				$this->getLogger()->error("Generator timing 报告 I/O 失败（仅提示一次）：" . $message);
			}
		);

		$this->getServer()->getPluginManager()->registerEvents($this, $this);
		$this->getLogger()->info("Generator timing 报告已启用，写入：" . $this->writer->getFilePath()
			. "（每 {$batchSize} 条刷新，单文件上限 {$maxBytes} 字节）");
	}

	public function onDisable(){
		if($this->writer === null){
			return;
		}
		try{
			$this->writer->flush();
		}catch(\Throwable $e){
			// 诊断写盘不能影响插件/服务器关闭流程。
		}
	}

	/**
	 * @param GeneratorTimingEvent $event
	 */
	public function onGeneratorTiming(GeneratorTimingEvent $event){
		if($this->writer === null){
			return;
		}

		try{
			$stages = [];
			foreach($event->getStages() as $row){
				if(!is_array($row)){
					continue;
				}
				$stages[] = [
					"chunkX" => isset($row["chunkX"]) ? (int) $row["chunkX"] : $event->getChunkX(),
					"chunkZ" => isset($row["chunkZ"]) ? (int) $row["chunkZ"] : $event->getChunkZ(),
					"stage" => isset($row["stage"]) ? (string) $row["stage"] : "",
					"wallMs" => isset($row["wallMs"]) ? (float) $row["wallMs"] : 0.0,
					"memoryDeltaBytes" => isset($row["memoryDeltaBytes"]) ? (int) $row["memoryDeltaBytes"] : 0
				];
			}

			$this->writer->addRecord([
				"session" => $this->session,
				"taskType" => $event->getTaskType(),
				"levelName" => $event->getLevelName(),
				"chunkX" => $event->getChunkX(),
				"chunkZ" => $event->getChunkZ(),
				"stages" => $stages
			]);
		}catch(\Throwable $e){
			// 单个事件的数据异常不应打断主线程的区块回调。
		}
	}

}
