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

use pocketmine\level\generator\noise\bukkit as Bukkit;
use pocketmine\level\generator\noise\glowstone as Glowstone;
use pocketmine\level\generator\object\GenisysObject;
use pocketmine\utils\Random;

require_once __DIR__ . "/../src/pocketmine/utils/Random.php";
require_once __DIR__ . "/../src/pocketmine/level/generator/object/Object.php";

require_once __DIR__ . "/../src/pocketmine/level/generator/noise/bukkit/NoiseGenerator.php";
require_once __DIR__ . "/../src/pocketmine/level/generator/noise/bukkit/BasePerlinNoiseGenerator.php";
require_once __DIR__ . "/../src/pocketmine/level/generator/noise/bukkit/PerlinNoiseGenerator.php";
require_once __DIR__ . "/../src/pocketmine/level/generator/noise/bukkit/SimplexNoiseGenerator.php";
require_once __DIR__ . "/../src/pocketmine/level/generator/noise/bukkit/BaseOctaveGenerator.php";
require_once __DIR__ . "/../src/pocketmine/level/generator/noise/bukkit/OctaveGenerator.php";
require_once __DIR__ . "/../src/pocketmine/level/generator/noise/bukkit/SimplexOctaveGenerator.php";
require_once __DIR__ . "/../src/pocketmine/level/generator/noise/glowstone/PerlinNoise.php";
require_once __DIR__ . "/../src/pocketmine/level/generator/noise/glowstone/SimplexNoise.php";
require_once __DIR__ . "/../src/pocketmine/level/generator/noise/glowstone/PerlinOctaveGenerator.php";
require_once __DIR__ . "/../src/pocketmine/level/generator/noise/glowstone/SimplexOctaveGenerator.php";

class AuditCompatibilityNoiseTest{

	public static function run() : array{
		// Normal sampling must not emit notices or warnings on PHP 7.3.
		set_error_handler(static function(int $severity, string $message, string $file, int $line){
			throw new \ErrorException($message, 0, $severity, $file, $line);
		}, E_NOTICE | E_WARNING);
		try{
			return self::checkLegacyApi();
		}finally{
			restore_error_handler();
		}
	}

	private static function checkLegacyApi() : array{
		$results = [];
		$base = new \ReflectionClass(GenisysObject::class);
		$object = new class extends GenisysObject{};
		$results[] = ["generatorObject", $base->isAbstract() && $object instanceof GenisysObject, "legacy include and renamed abstract base load together"];

		[$x, $y, $z, $w] = [-1.25, 2.5, 0.75, 1.75];
		$perlin = Bukkit\PerlinNoiseGenerator::getInstance();
		$simplex = Bukkit\SimplexNoiseGenerator::getInstance();
		$results[] = ["bukkitPerlinSingleton", $perlin instanceof Bukkit\BasePerlinNoiseGenerator
			&& $perlin === Bukkit\PerlinNoiseGenerator::getInstance()
			&& abs(Bukkit\PerlinNoiseGenerator::getNoise3d($x, $y, $z) - (-0.16121816635131836)) < 1.0e-12, "unseeded singleton uses the standard permutation and zero offsets"];
		$results[] = ["bukkitSimplexSingleton", $simplex instanceof Bukkit\BasePerlinNoiseGenerator
			&& $simplex === Bukkit\SimplexNoiseGenerator::getInstance()
			&& is_finite(Bukkit\SimplexNoiseGenerator::getNoise3d($x, $y))
			&& is_finite(Bukkit\SimplexNoiseGenerator::getNoise3d($x, $y, $z))
			&& is_finite(Bukkit\SimplexNoiseGenerator::getNoise($x, $y, $z, $w)), "unseeded 2D, 3D and 4D entry points work"];

		$octaves = new Bukkit\SimplexOctaveGenerator(new Random(12345), 2);
		$octaves->setScale(0.5);
		$first = $octaves->getOctaves();
		$second = $octaves->getOctaves();
		$results[] = ["bukkitOctaveContract", $octaves instanceof Bukkit\BaseOctaveGenerator
			&& [$octaves->getXScale(), $octaves->getYScale(), $octaves->getZScale(), $octaves->getWScale()] === [0.5, 0.5, 0.5, 0.5]
			&& count($first) === 2 && $first[0] instanceof Bukkit\SimplexNoiseGenerator && $first[0] !== $second[0], "axis scales and cloned octave instances"];
		$expected3d = ($first[0]->noise3d($x * 0.5, $y * 0.5, $z * 0.5) + 0.5 * $first[1]->noise3d($x, $y, $z)) / 1.5;
		$expected4d = ($first[0]->noise($x * 0.5, $y * 0.5, $z * 0.5, $w * 0.5) + 0.5 * $first[1]->noise($x, $y, $z, $w)) / 1.5;
		$results[] = ["bukkitOctaveSampling", $octaves->octaveNoise($x, $y, $z, 2.0, 0.5, true) === $expected3d
			&& $octaves->noise($x, $y, $z, $w, 2.0, 0.5, true) === $expected4d, "3D and 4D public methods match direct octave sampling"];

		foreach([
			"Perlin" => [Glowstone\PerlinOctaveGenerator::class, Glowstone\PerlinNoise::class],
			"Simplex" => [Glowstone\SimplexOctaveGenerator::class, Glowstone\SimplexNoise::class]
		] as $name => [$factory, $noiseClass]){
			$generator = $factory::fromRandomAndOctaves(new Random(12345), 2, 3, 1, 2);
			$layers = $generator->getOctaves();
			$results[] = ["glowstone" . $name . "Factory", get_class($generator) === $factory
				&& $generator instanceof Glowstone\PerlinOctaveGenerator && $generator instanceof Bukkit\OctaveGenerator
				&& count($layers) === 2 && get_class($layers[0]) === $noiseClass && $layers[0] instanceof Bukkit\BasePerlinNoiseGenerator
				&& is_finite($generator->noise($x, $y, $z, 2.0, 0.5, true)), "factory returns the expected subclass and seeded noise layers"];
			foreach([1, 2] as $sizeY){
				$generator->setSizeY($sizeY);
				$samples = $generator->getFractalBrownianMotion($x, $y, $z, 2.0, 0.5);
				$expectedSize = $generator->getSizeX() * $sizeY * $generator->getSizeZ();
				$results[] = ["glowstone" . $name . "GridY" . $sizeY, count($samples) === $expectedSize
					&& count(array_filter($samples, "is_finite")) === $expectedSize && min($samples) !== max($samples), "rectangular sampling returns finite, varying values"];
			}
		}
		return $results;
	}
}
