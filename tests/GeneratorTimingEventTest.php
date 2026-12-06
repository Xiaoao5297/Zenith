<?php

namespace pocketmine\level\generator\gorigional\object{
	function microtime($asFloat = false){
		$GLOBALS["decorationTimingMicrotimeCalls"] = isset($GLOBALS["decorationTimingMicrotimeCalls"]) ? $GLOBALS["decorationTimingMicrotimeCalls"] + 1 : 1;
		return \microtime($asFloat);
	}

	function memory_get_usage($realUsage = false){
		$GLOBALS["decorationTimingMemoryCalls"] = isset($GLOBALS["decorationTimingMemoryCalls"]) ? $GLOBALS["decorationTimingMemoryCalls"] + 1 : 1;
		return \memory_get_usage($realUsage);
	}
}

namespace{
	use pocketmine\event\level\GeneratorTimingEvent;
	use pocketmine\level\generator\gorigional\Gorigional;
	use pocketmine\level\generator\gorigional\object\Decorator;

	$srcDir = dirname(__DIR__) . "/src/pocketmine";
	spl_autoload_register(function($class) use ($srcDir){
		if(strpos($class, "pocketmine\\") !== 0){
			return;
		}
		$path = $srcDir . "/" . str_replace("\\", "/", substr($class, 10)) . ".php";
		if(is_file($path)){
			require_once $path;
		}
	});

	/**
	 * GeneratorTimingEvent 访问器与 Gorigional/Decorator 采集开关的离线测试。
	 * 不启动服务端、不进入异步 worker。
	 */
	class GeneratorTimingEventTest{
		public static function run() : array{
			$out = [];

			$stages = [
				["chunkX" => 2, "chunkZ" => -3, "stage" => "terrain", "wallMs" => 1.5, "memoryDeltaBytes" => 1024],
				["chunkX" => 2, "chunkZ" => -3, "stage" => "caves", "wallMs" => 0.25, "memoryDeltaBytes" => -512]
			];
			$event = new GeneratorTimingEvent("generation", "world", 2, -3, $stages);
			$out[] = ["event_task_type", $event->getTaskType() === "generation", $event->getTaskType()];
			$out[] = ["event_level_name", $event->getLevelName() === "world", $event->getLevelName()];
			$out[] = ["event_chunk_x", $event->getChunkX() === 2, $event->getChunkX()];
			$out[] = ["event_chunk_z", $event->getChunkZ() === -3, $event->getChunkZ()];
			$out[] = ["event_stages", $event->getStages() === $stages, count($event->getStages()) . " stages"];

			$row = $event->getStages()[0];
			$scalar = true;
			foreach(["chunkX", "chunkZ", "stage", "wallMs", "memoryDeltaBytes"] as $key){
				if(!array_key_exists($key, $row) or !is_scalar($row[$key])){
					$scalar = false;
					break;
				}
			}
			$out[] = ["stage_rows_scalar", $scalar, implode(",", array_keys($row))];

			$generator = new Gorigional([]);
			$out[] = ["timing_disabled_by_default", !$generator->isTimingEnabled(), "enabled=" . ($generator->isTimingEnabled() ? "1" : "0")];

			$generator->recordExternalTiming(4, 5, "disabled-stage", microtime(true), memory_get_usage(false));
			$out[] = ["timing_disabled_records_empty", $generator->takeTimingRecords() === [], "records"];

			$generator->setTimingEnabled(true);
			$generator->recordExternalTiming(4, 5, "post-heightmap", microtime(true), memory_get_usage(false));
			$records = $generator->takeTimingRecords();
			$record = count($records) === 1 ? $records[0] : null;
			$valid = $record !== null
				and $record["chunkX"] === 4
				and $record["chunkZ"] === 5
				and $record["stage"] === "post-heightmap"
				and is_float($record["wallMs"])
				and is_int($record["memoryDeltaBytes"]);
			$out[] = ["timing_enabled_record", $valid, $record === null ? "missing" : $record["stage"]];
			$out[] = ["timing_take_resets", $generator->takeTimingRecords() === [], "after take"];

			$markMethod = new \ReflectionMethod(Decorator::class, "timingMark");
			$markMethod->setAccessible(true);

			Decorator::setTimingCallback(null);
			$GLOBALS["decorationTimingMicrotimeCalls"] = 0;
			$GLOBALS["decorationTimingMemoryCalls"] = 0;
			$mark = $markMethod->invoke(null);
			$out[] = [
				"decorator_disabled_no_probe",
				$mark === [null, null] and $GLOBALS["decorationTimingMicrotimeCalls"] === 0 and $GLOBALS["decorationTimingMemoryCalls"] === 0,
				"microtime=" . $GLOBALS["decorationTimingMicrotimeCalls"] . " memory=" . $GLOBALS["decorationTimingMemoryCalls"]
			];

			Decorator::setTimingCallback(function(){});
			$GLOBALS["decorationTimingMicrotimeCalls"] = 0;
			$GLOBALS["decorationTimingMemoryCalls"] = 0;
			$mark = $markMethod->invoke(null);
			$out[] = [
				"decorator_enabled_probes_once",
				is_float($mark[0]) and is_int($mark[1]) and $GLOBALS["decorationTimingMicrotimeCalls"] === 1 and $GLOBALS["decorationTimingMemoryCalls"] === 1,
				"microtime=" . $GLOBALS["decorationTimingMicrotimeCalls"] . " memory=" . $GLOBALS["decorationTimingMemoryCalls"]
			];

			Decorator::setTimingCallback(function(){});
			$generator->setTimingEnabled(false);
			$out[] = ["disabled_resets_stale_callback", !Decorator::hasTimingCallback(), "callback installed=" . (Decorator::hasTimingCallback() ? "1" : "0")];

			$generator->setTimingEnabled(true);
			$out[] = ["enabled_installs_callback", Decorator::hasTimingCallback(), "callback installed=" . (Decorator::hasTimingCallback() ? "1" : "0")];

			$generator->setTimingEnabled(false);
			$out[] = ["disabled_clears_callback_again", !Decorator::hasTimingCallback(), "callback installed=" . (Decorator::hasTimingCallback() ? "1" : "0")];

			return $out;
		}
	}
}
