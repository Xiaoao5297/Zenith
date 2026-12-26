<?php

/*
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author Xiaoao
 * @link https://github.com/Xiaoao5297/Zenith
 */

use pocketmine\level\generator\gorigional\JavaRandom;
use pocketmine\level\generator\gorigional\McpeRandom;
use pocketmine\level\generator\gorigional\noise\ImprovedNoise;
use pocketmine\level\generator\gorigional\noise\OctavesNoise;

require_once __DIR__ . "/../src/pocketmine/level/generator/gorigional/RandomSource.php";
require_once __DIR__ . "/../src/pocketmine/level/generator/gorigional/JavaRandom.php";
require_once __DIR__ . "/../src/pocketmine/level/generator/gorigional/McpeRandom.php";
require_once __DIR__ . "/../src/pocketmine/level/generator/gorigional/noise/ImprovedNoise.php";
require_once __DIR__ . "/../src/pocketmine/level/generator/gorigional/noise/OctavesNoise.php";

class ImprovedNoiseHotPathTest{

	/**
	 * SHA-256 of big-endian doubles from the unchanged d71cb76336587bd54acc7884b26f5bc06c507553 implementation.
	 * Packing every sample preserves its exact bits and the x/z/y output order.
	 */
	public static function run() : array{
		$results = [];
		// Each entry contains seed, populateNoiseArray arguments, initial value and baseline hash.
		$directCases = [
			"negativeOffsets" => [12345, [-513.25, -384.75, -769.5, 3, 9, 4, 0.375, 0.625, 0.125, 1.0], 0.0, "0baa7f1127b0c47e17bba2c5a6d86033a3efe0f8f8aa9efe8ace9b609e7bc0bb"],
			"heightmapSameCell" => [0, [32.0, 0.0, -48.0, 5, 17, 5, 0.01, 0.0625, 0.015625, 0.125], 0.0, "a81de9a6f06f975cd2d5475377cadd505d1afe1aead9b3942f9679f3ae97dba0"],
			"crossingCells" => [-98765, [-1024.125, -2048.5, 4096.75, 4, 8, 3, 2.75, 1.125, 0.33, 0.5], 0.0, "20cbd6fb203918d2039d293f55c428569d9552ffa1e4ed6b4f129380fefe06cf"],
			"negativeScales" => [42, [-512.0, -512.0, -512.0, 2, 7, 3, -0.25, -0.375, -1.5, 2.0], 0.0, "c730b89683f8ac496740f9ff428828cbb5c77f038c2cdec858b5cb907c786510"],
			"constantYAccumulate" => [2147483647, [0.125, -600.25, 0.5, 3, 6, 2, 0.5, 0.0, 0.75, 0.25], 1.25, "740929a31d309537fa0c187417b70920695016bb0b3cb7921587556d480f9b1f"],
			"wrappedYIndex" => [7, [-256.5, -1024.25, 256.75, 2, 5, 2, 1.0, 256.0, 1.0, 1.0], -0.375, "b88c8806e8914f566e66e150d3496d267fb15ad647d6fed0fce1256b7e5480ee"],
			"singleColumn" => [13579, [-33.75, -1000.125, 19.5, 1, 3, 1, 0.0, 0.2, 0.0, 0.0625], 0.0, "26c489413a37b5b5fd961418083eef2c1a561d349df9460b6b403ba006d604fc"],
			"twoDimensional" => [24680, [-512.5, -999.0, -768.25, 4, 1, 3, 0.125, 2.0, 0.75, 0.5], 0.5, "5c2445fccae1174640835ac7d901f560a0f0dff7ce7cf806d7fb9667af16a352"]
		];
		foreach($directCases as $name => [$seed, $args, $initial, $expected]){
			$noise = new ImprovedNoise(new McpeRandom($seed));
			$samples = array_fill(0, $args[3] * $args[4] * $args[5], $initial);
			$noise->populateNoiseArray($samples, ...$args);
			$actual = hash("sha256", pack("E*", ...$samples));
			$results[] = [$name, $actual === $expected, count($samples) . " samples, SHA-256 " . $actual];
		}

		// Use the normal octave entry point to exercise repeated additive calls at shrinking scales.
		$octaveCases = [
			"eightOctaves" => [12345, 8, [-16, -8, 32, 5, 17, 5, 8.55515, 4.277575, 8.55515], "aa891595894ca566bf8fb208aaddc4a780e4b9e2f046a8ed388f9bdbfb2d79f5"],
			"sixteenOctavesNegative" => [-42, 16, [-160, -32, -240, 5, 17, 5, 684.412, 684.412, 684.412], "7e535bf080d6d8144ae89fc98d6fd31f0dacdd59ac1d7dab99e123206fe4694a"],
			"fractionalOctaves" => [0, 4, [-3.25, 2.5, -9.75, 3, 7, 2, 0.125, 0.2, 0.375], "d9593f0d179797c516b921d85f63723a901a2d26ff9eaf7c3a549361882194b1"],
			"wrappedOctaveOffsets" => [987654321, 3, [-33554435, -1000, 33554439, 2, 4, 3, 1.25, 0.5, 2.75], "3897d5cd35bf0d226aded62505ae6d636f549ae74a20d2621b98cf25e4527248"]
		];
		foreach($octaveCases as $name => [$seed, $octaves, $args, $expected]){
			$noise = new OctavesNoise(new JavaRandom($seed), $octaves);
			$samples = null;
			$noise->generateNoiseOctaves($samples, ...$args);
			$actual = hash("sha256", pack("E*", ...$samples));
			$results[] = [$name, $actual === $expected, count($samples) . " samples, SHA-256 " . $actual];
		}
		return $results;
	}
}
