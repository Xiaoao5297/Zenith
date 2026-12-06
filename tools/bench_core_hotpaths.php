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
use pocketmine\entity\ai\navigation\NodeEvaluator;
use pocketmine\entity\ai\navigation\PathNavigate;
use pocketmine\level\format\mcregion\Chunk;
use pocketmine\level\Level;
use pocketmine\math\Vector3;

// Offline, fixed fixtures: this does not measure full-server ticks or RSS.
$source = realpath(($argv[1] ?? dirname(__DIR__)) . "/src");
$iterations = filter_var($argv[2] ?? 150, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
if(PHP_SAPI !== "cli" || $source === false || !is_file($source . "/pocketmine/level/Level.php") || $iterations === false){
	fwrite(STDERR, "Usage: php73 tools/bench_core_hotpaths.php [repo-root] [positive-iterations]\n");
	exit(2);
}
spl_autoload_register(function(string $class) use ($source) : void{
	$path = $source . "/" . str_replace("\\", "/", $class) . ".php";
	if(is_file($path)){
		require_once $path;
	}
});

function setBenchmarkProperty(ReflectionClass $class, object $object, string $name, $value) : void{
	$property = $class->getProperty($name);
	$property->setAccessible(true);
	$property->setValue($object, $value);
}

Block::init();
$levelClass = new ReflectionClass(Level::class);
$level = $levelClass->newInstanceWithoutConstructor();
$states = [];
foreach([Block::AIR, Block::STONE, Block::STONE_SLAB, Block::WATER] as $id){
	for($meta = 0; $meta < 16; ++$meta){
		$states[($id << 4) | $meta] = Block::get($id, $meta);
	}
}
setBenchmarkProperty($levelClass, $level, "blockStates", $states);
$chunks = [];
for($cx = -1; $cx <= 1; ++$cx){
	for($cz = -1; $cz <= 1; ++$cz){
		$chunk = Chunk::getEmptyChunk($cx, $cz);
		for($x = 0; $x < 16; ++$x){
			for($z = 0; $z < 16; ++$z){
				$chunk->setBlockId($x, 63, $z, Block::STONE);
			}
		}
		$chunks[Level::chunkHash($cx, $cz)] = $chunk;
	}
}
$center = $chunks[Level::chunkHash(0, 0)];
for($z = 1; $z <= 10; ++$z){
	$center->setBlockId(6, 64, $z, Block::STONE);
	$center->setBlockId(6, 65, $z, Block::STONE);
}
for($x = 9; $x <= 14; ++$x){
	$center->setBlockId($x, 64, 2, Block::STONE_SLAB);
	$center->setBlockId($x, 64, 6, Block::WATER);
}
setBenchmarkProperty($levelClass, $level, "chunks", $chunks);

$navClass = new ReflectionClass(PathNavigate::class);
$navigation = $navClass->newInstanceWithoutConstructor();
foreach(["evaluator" => new NodeEvaluator($level), "horizontalRange" => 32, "verticalRange" => 8, "maxIterations" => 800, "waterCost" => 2.0] as $name => $value){
	setBenchmarkProperty($navClass, $navigation, $name, $value);
}
$find = $navClass->getMethod("findPath");
$find->setAccessible(true);
$routes = [
	[new Vector3(-3, 64, -4), new Vector3(3, 64, -4), 1.8, 0.6],
	[new Vector3(2, 64, 5), new Vector3(13, 64, 5), 2.9, 0.6],
	[new Vector3(8, 64, 2), new Vector3(13, 65, 2), 1.8, 0.6],
	[new Vector3(9, 64, 4), new Vector3(14, 64, 8), 1.8, 0.6]
];
$firstPaths = [];
$start = microtime(true);
for($i = 0; $i < $iterations; ++$i){
	foreach($routes as $route){
		$path = $find->invokeArgs($navigation, $route);
		if($path === null){
			throw new RuntimeException("Expected a path for every fixed route");
		}
		if($i === 0){
			$points = [];
			foreach($path->getPoints() as $point){
				$points[] = [$point->x, $point->y, $point->z];
			}
			$firstPaths[] = [$path->isPartial(), $points];
		}
	}
}
$aiMs = (microtime(true) - $start) * 1000;

$scan = $levelClass->getMethod("processDeferredSpawnerMarkers");
$scan->setAccessible(true);
$center->setBlockId(13, 127, 15, Block::MONSTER_SPAWNER);
$empty = $chunks[Level::chunkHash(1, 1)];
$start = microtime(true);
for($i = 0; $i < $iterations; ++$i){
	$scan->invoke($level, $empty);
	$scan->invoke($level, $center);
}
$scanMs = (microtime(true) - $start) * 1000;

echo json_encode([
	"php" => PHP_VERSION,
	"paths" => $iterations * count($routes), "ai_ms" => round($aiMs, 3), "path_sha256" => hash("sha256", serialize($firstPaths)),
	"scans" => $iterations * 2, "scan_ms" => round($scanMs, 3), "ordinary_spawner_meta" => $center->getBlockData(13, 127, 15),
	"peak_heap_bytes" => memory_get_peak_usage(false)
], JSON_PRETTY_PRINT), PHP_EOL;
