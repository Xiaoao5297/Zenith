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
 * @author Xiaoao
 * @link https://github.com/Xiaoao5297/Zenith
 */

declare(strict_types=1);

use pocketmine\block\Block;
use pocketmine\level\format\mcregion\Chunk;
use pocketmine\level\generator\gorigional\Gorigional;
use pocketmine\level\generator\PopulationTask;
use pocketmine\level\Level;
use pocketmine\level\SimpleChunkManager;
use pocketmine\utils\Random;

// Synchronous worker-code benchmark, not a full-server tick benchmark.
$source = realpath(($argv[1] ?? dirname(__DIR__)) . "/src");
$repeats = filter_var($argv[2] ?? 1, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
$profile = ($argv[3] ?? "") === "--xhprof";
if(PHP_SAPI !== "cli" || $source === false || !is_file($source . "/pocketmine/level/generator/PopulationTask.php") || $repeats === false || !extension_loaded("pthreads") || (isset($argv[3]) && (!$profile || !function_exists("xhprof_enable")))){
	fwrite(STDERR, "Usage: php73 tools/bench_core_worldgen.php [repo-root] [positive-repeats] [--xhprof]\n");
	fwrite(STDERR, "--xhprof requires a PHP process with the XHProf extension already loaded.\n");
	exit(2);
}
spl_autoload_register(function(string $class) use ($source) : void{
	$path = $source . "/" . str_replace("\\", "/", $class) . ".php";
	if(is_file($path)){
		require_once $path;
	}
});

// Only supplies the loaded-neighbor snapshots that PopulationTask needs.
class BenchmarkPopulationServer{
	public function getProperty($name, $defaultValue = null){
		return $defaultValue;
	}
}

class BenchmarkPopulationLevel extends Level{
	private static $benchmarkServer;
	private $chunksForBenchmark = [];

	public function __construct(int $cx, int $cz, bool $withNeighbors){
		if($withNeighbors){
			for($z = -1; $z <= 1; ++$z){
				for($x = -1; $x <= 1; ++$x){
					if($x !== 0 || $z !== 0){
						$this->chunksForBenchmark[($cx + $x) . ":" . ($cz + $z)] = Chunk::getEmptyChunk($cx + $x, $cz + $z);
					}
				}
			}
		}
	}

	public function getName() : string{
		return "benchmark";
	}

	public function getServer(){
		if(self::$benchmarkServer === null){
			self::$benchmarkServer = new BenchmarkPopulationServer();
		}

		return self::$benchmarkServer;
	}

	public function getChunk(int $x, int $z, bool $create = false){
		return $this->chunksForBenchmark[$x . ":" . $z] ?? null;
	}
}

class TimedBenchmarkGenerator extends Gorigional{
	public $milliseconds = [];

	public function generateChunk($chunkX, $chunkZ){
		$start = microtime(true);
		parent::generateChunk($chunkX, $chunkZ);
		$this->logExternalTiming($chunkX, $chunkZ, "generate", $start, null);
	}

	public function populateChunk($chunkX, $chunkZ){
		$start = microtime(true);
		parent::populateChunk($chunkX, $chunkZ);
		$this->logExternalTiming($chunkX, $chunkZ, "populate", $start, null);
	}

	public function logExternalTiming($chunkX, $chunkZ, $stage, $startTime, $startMemory){
		$this->milliseconds[$stage] = ($this->milliseconds[$stage] ?? 0.0) + (microtime(true) - $startTime) * 1000;
	}
}

Block::init();
$scenarios = [[0, 0, 0, false], [0, -1, 0, false], [12345, -11, 7, false], [12345, -1, -1, true]];
$report = [];
$totals = [];
$profileEdges = null;
foreach($scenarios as [$seed, $x, $z, $neighbors]){
	$manager = new SimpleChunkManager($seed);
	$generator = new TimedBenchmarkGenerator();
	$generator->init($manager, new Random($seed));
	// The fixture has no Level ID. Use the same interpolated key as AsyncTask.
	$level = new BenchmarkPopulationLevel($x, $z, $neighbors);
	$key = "generation.level" . $level->getId();
	$store = [$key . ".manager" => $manager, $key . ".generator" => $generator];
	$hash = null;
	for($i = 0; $i < $repeats; ++$i){
		$task = new PopulationTask($level, Chunk::getEmptyChunk($x, $z));
		$generator->milliseconds = [];
		// One isolated worker invocation only; do not compare profiler wall time.
		$sampleProfile = $profile && $profileEdges === null;
		if($sampleProfile){
			xhprof_enable(XHPROF_FLAGS_NO_BUILTINS);
		}
		$start = microtime(true);
		$task->onRun();
		$totals[] = (microtime(true) - $start) * 1000;
		if($sampleProfile){
			$profileEdges = xhprof_disable();
		}
		if(!$task->state || !is_string($task->chunk) || $task->deferredSpawners === "" || $task->deferredChests === "" || (ord($task->chunk[strlen($task->chunk) - 1]) & 7) !== 7){
			throw new RuntimeException($task->errorMessage ?? "Population task did not finish all stages");
		}
		$payload = [$task->chunk, $task->deferredChests, $task->deferredSpawners];
		for($index = 0; $index < 9; ++$index){
			if($index !== 4){
				$payload[] = $task->{"chunk" . $index};
			}
		}
		$current = hash("sha256", serialize($payload));
		if($hash !== null && $current !== $hash){
			throw new RuntimeException("Nondeterministic output for seed $seed at ($x,$z)");
		}
		$hash = $current;
		$report[] = ["seed" => $seed, "x" => $x, "z" => $z, "neighbors" => $neighbors, "sha256" => $hash,
			"total_ms" => round(end($totals), 3), "stage_ms" => array_map(function(float $ms) : float{ return round($ms, 3); }, $generator->milliseconds)];
	}
	unset($task, $store, $manager, $generator, $payload);
	gc_collect_cycles();
}

$output = ["php" => PHP_VERSION, "samples" => $report,
	"mean_ms" => $profile ? null : round(array_sum($totals) / count($totals), 3),
	"peak_heap_bytes" => memory_get_peak_usage(false), "peak_allocator_bytes" => memory_get_peak_usage(true)];
if($profile){
	$output["xhprof_first_sample_edges"] = $profileEdges;
}
echo json_encode($output, JSON_PRETTY_PRINT), PHP_EOL;
