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
 * 区块生成基准脚本（可离线运行，不需要启动服务器）。
 *
 * 用法：
 *   php73 tools/bench_chunk.php
 *   php73 tools/bench_chunk.php --seed=12345 --chunks=64 --repeat=3
 *   php73 tools/bench_chunk.php --xhprof --out=/tmp/opencode/bench
 *
 * 开启 --xhprof 时用临时加载的扩展：
 *   php73 -n -d extension=/tmp/xhprof-2.3.10/extension/modules/xhprof.so \
 *       tools/bench_chunk.php --xhprof --out=/tmp/opencode/bench
 *
 * 本脚本只做测量，不修改任何源码/配置/世界。
 */

$root = dirname(__DIR__);

// 复用测试里的离线桩（ChunkManager 桩 + FullChunk 桩），它们已在 CI 中使用。
require_once $root . "/tests/GorigionalChunkTest.php";

$options = [
	"seed" => 12345,
	"chunks" => 16,
	"start-x" => 0,
	"start-z" => 0,
	"repeat" => 1,
	"warmup" => 1,
	"xhprof" => false,
	"out" => null,
];

foreach(array_slice($argv, 1) as $arg){
	if(preg_match('/^--([a-z0-9-]+)(?:=(.*))?$/', $arg, $m) !== 1){
		fwrite(STDERR, "无法识别的参数: $arg\n");
		exit(2);
	}
	$key = $m[1];
	$value = $m[2] ?? true;
	switch($key){
		case "seed":
		case "chunks":
		case "start-x":
		case "start-z":
		case "repeat":
		case "warmup":
			$options[$key] = (int) $value;
			break;
		case "xhprof":
			$options["xhprof"] = $value === true ? true : (bool) (int) $value;
			break;
		case "out":
			$options["out"] = (string) $value;
			break;
		default:
			fwrite(STDERR, "未知参数: --$key\n");
			exit(2);
	}
}

$seed = max(0, $options["seed"]);
$chunkCount = max(1, $options["chunks"]);
$repeat = max(1, $options["repeat"]);
$warmup = max(0, $options["warmup"]);

$xhprof = $options["xhprof"];
if($xhprof and !extension_loaded("xhprof")){
	fwrite(STDERR, "--xhprof 需要临时加载扩展：\n");
	fwrite(STDERR, "  php73 -n -d extension=/tmp/xhprof-2.3.10/extension/modules/xhprof.so tools/bench_chunk.php --xhprof\n");
	exit(2);
}

$outDir = $options["out"];
if($outDir !== null){
	if(!is_dir($outDir) and !mkdir($outDir, 0777, true)){
		fwrite(STDERR, "无法创建输出目录: $outDir\n");
		exit(2);
	}
}

/**
 * 生成网格坐标，保证每次运行的顺序完全一致。
 */
function benchCoordinates(int $startX, int $startZ, int $count) : array{
	$coords = [];
	$side = (int) ceil(sqrt($count));
	for($i = 0; $i < $count; $i++){
		$coords[] = [$startX + ($i % $side), $startZ + intdiv($i, $side)];
	}
	return $coords;
}

function stats(array $values) : array{
	sort($values, SORT_NUMERIC);
	$n = count($values);
	$sum = array_sum($values);
	$median = $n % 2 === 1 ? $values[intdiv($n, 2)] : ($values[$n / 2 - 1] + $values[$n / 2]) / 2;
	$p95Index = max(0, (int) ceil($n * 0.95) - 1);
	return [
		"count" => $n,
		"mean" => $sum / $n,
		"median" => $median,
		"p95" => $values[$p95Index],
		"min" => $values[0],
		"max" => $values[$n - 1],
	];
}

function formatMs(float $seconds) : string{
	return number_format($seconds * 1000, 2) . " ms";
}

$level = new GorigionalTestLevel($seed);
$generator = new \pocketmine\level\generator\gorigional\Gorigional([]);
$generator->init($level, new \pocketmine\utils\Random($seed));

$coords = benchCoordinates($options["start-x"], $options["start-z"], $chunkCount);

printf(
	"seed=%d chunks=%d repeat=%d start=(%d,%d) warmup=%d xhprof=%s\n",
	$seed, $chunkCount, $repeat, $options["start-x"], $options["start-z"], $warmup, $xhprof ? "on" : "off"
);

for($i = 0; $i < $warmup; $i++){
	[$x, $z] = $coords[$i % count($coords)];
	$generator->generateChunk($x, $z);
}
if($warmup > 0){
	echo "warmup: " . $warmup . " chunk(s)\n";
}

if($xhprof){
	xhprof_enable(XHPROF_FLAGS_CPU | XHPROF_FLAGS_MEMORY);
}

$perChunk = [];
$runTotals = [];
$memoryPeak = memory_get_peak_usage(false);

for($r = 0; $r < $repeat; $r++){
	$runStart = microtime(true);
	$runMemory = memory_get_usage(false);
	foreach($coords as [$x, $z]){
		$t0 = microtime(true);
		$generator->generateChunk($x, $z);
		$perChunk[] = microtime(true) - $t0;
	}
	$runTotal = microtime(true) - $runStart;
	$runTotals[] = $runTotal;
	$memoryPeak = max($memoryPeak, memory_get_peak_usage(false));
	printf(
		"run %d: total=%s mean=%s\n",
		$r + 1,
		formatMs($runTotal),
		formatMs($runTotal / count($coords))
	);
}

$xhprofData = null;
if($xhprof){
	$xhprofData = xhprof_disable();
}

$chunkStats = stats($perChunk);
$runStats = stats($runTotals);

echo "chunk time:  mean=" . formatMs($chunkStats["mean"])
	. " median=" . formatMs($chunkStats["median"])
	. " p95=" . formatMs($chunkStats["p95"])
	. " min=" . formatMs($chunkStats["min"])
	. " max=" . formatMs($chunkStats["max"]) . "\n";
echo "run total:   mean=" . formatMs($runStats["mean"])
	. " median=" . formatMs($runStats["median"])
	. " min=" . formatMs($runStats["min"])
	. " max=" . formatMs($runStats["max"]) . "\n";
echo "memory peak: " . number_format($memoryPeak / 1048576, 2) . " MiB\n";

$summary = [
	"seed" => $seed,
	"chunks" => $chunkCount,
	"repeat" => $repeat,
	"start" => [$options["start-x"], $options["start-z"]],
	"xhprof" => $xhprof,
	"chunk_seconds" => $chunkStats,
	"run_seconds" => $runStats,
	"memory_peak_bytes" => $memoryPeak,
	"php" => PHP_VERSION,
	"zts" => (bool) PHP_ZTS,
];

if($outDir !== null){
	file_put_contents($outDir . "/bench.json", json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

	if($xhprofData !== null){
		file_put_contents($outDir . "/xhprof_raw.json", json_encode($xhprofData, JSON_UNESCAPED_SLASHES) . "\n");

		// 简单的函数汇总，方便没有 UI 时先看热点。
		$flat = [];
		foreach($xhprofData as $key => $row){
			if(strpos($key, "==>") !== false){
				continue;
			}
			$flat[$key] = [
				"calls" => $row["ct"] ?? 0,
				"wall" => $row["wt"] ?? 0,
				"cpu" => $row["cpu"] ?? 0,
				"memory" => $row["mem"] ?? 0,
			];
		}
		uasort($flat, function($a, $b){
			return $b["wall"] <=> $a["wall"];
		});

		$lines = [];
		$lines[] = "seed=$seed chunks=$chunkCount repeat=$repeat";
		$lines[] = str_pad("function", 60) . str_pad("calls", 10, " ", STR_PAD_LEFT)
			. str_pad("wall(ms)", 14, " ", STR_PAD_LEFT) . str_pad("cpu(ms)", 14, " ", STR_PAD_LEFT);
		$i = 0;
		foreach($flat as $name => $row){
			if($i++ >= 40){
				break;
			}
			$lines[] = str_pad(substr($name, 0, 59), 60)
				. str_pad((string) $row["calls"], 10, " ", STR_PAD_LEFT)
				. str_pad(number_format($row["wall"] / 1000, 2), 14, " ", STR_PAD_LEFT)
				. str_pad(number_format($row["cpu"] / 1000, 2), 14, " ", STR_PAD_LEFT);
		}
		file_put_contents($outDir . "/xhprof_top.txt", implode("\n", $lines) . "\n");
		echo "xhprof:      " . $outDir . "/xhprof_raw.json + xhprof_top.txt\n";
	}
	echo "saved:       " . $outDir . "/bench.json\n";
}
