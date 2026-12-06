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

/**
 * GenLayer 种子运算的离线等价测试。
 *
 * 背景：旧 Int64::mul 用 16 位分肢，每个 64 位乘法要 10 次整数乘法；
 * 新实现改用 24/24/16 位三段，只保留分肢下标和 < 3 的 6 个乘积项。
 * 这里同时保存旧公式参考实现和独立的固定金样（由 Python 以 mod 2^64 计算），
 * 覆盖负数、PHP 整数边界、种子 0/12345、负坐标和 nextInt 序列。
 */
use pocketmine\level\generator\gorigional\Int64;
use pocketmine\level\generator\gorigional\layer\GenLayer;

require_once dirname(__DIR__) . "/src/pocketmine/level/generator/gorigional/Int64.php";
require_once dirname(__DIR__) . "/src/pocketmine/level/generator/gorigional/layer/GenLayer.php";

/**
 * 暴露 protected 种子方法，只用于本测试。
 */
class GenLayerSeedPerfLayer extends GenLayer{

	public function testInitWorldGenSeed($seed){
		$this->initWorldGenSeed($seed);
	}

	public function testInitChunkSeed($x, $z){
		$this->initChunkSeed($x, $z);
	}

	public function testNextInt($max){
		return $this->nextInt($max);
	}

	public function getChunkSeed(){
		return $this->chunkSeed;
	}

	public function getWorldGenSeed(){
		return $this->worldGenSeed;
	}

	protected function getIntsInternal($x, $z, $width, $depth){
		return [];
	}
}

class GenLayerSeedPerformanceTest{

	const C = 6364136223846793005;
	const A = 1442695040888963407;

	/** 旧 16 位分肢公式，作为参考实现保留。 */
	private static function refMul($a, $b){
		$a0 = $a & 0xFFFF; $a1 = ($a >> 16) & 0xFFFF; $a2 = ($a >> 32) & 0xFFFF; $a3 = ($a >> 48) & 0xFFFF;
		$b0 = $b & 0xFFFF; $b1 = ($b >> 16) & 0xFFFF; $b2 = ($b >> 32) & 0xFFFF; $b3 = ($b >> 48) & 0xFFFF;

		$r0 = $a0 * $b0;
		$r1 = $a0 * $b1 + $a1 * $b0;
		$r2 = $a0 * $b2 + $a1 * $b1 + $a2 * $b0;
		$r3 = $a0 * $b3 + $a1 * $b2 + $a2 * $b1 + $a3 * $b0;

		$c = $r0 >> 16; $r0 &= 0xFFFF;
		$r1 += $c; $c = $r1 >> 16; $r1 &= 0xFFFF;
		$r2 += $c; $c = $r2 >> 16; $r2 &= 0xFFFF;
		$r3 += $c; $r3 &= 0xFFFF;

		return $r0 | ($r1 << 16) | ($r2 << 32) | ($r3 << 48);
	}

	private static function refAdd($a, $b){
		$lo = ($a & 0xFFFFFFFF) + ($b & 0xFFFFFFFF);
		$hi = (($a >> 32) & 0xFFFFFFFF) + (($b >> 32) & 0xFFFFFFFF) + ($lo >> 32);
		return (($hi & 0xFFFFFFFF) << 32) | ($lo & 0xFFFFFFFF);
	}

	private static function refMix($current, $add){
		$inner = self::refAdd(self::refMul($current, self::C), self::A);
		$current = self::refMul($current, $inner);
		return self::refAdd($current, $add);
	}

	private static function refNextInt(&$seed, $worldGenSeed, $max){
		$val = ($seed >> 24) % $max;
		if($val < 0){
			$val += $max;
		}
		$seed = self::refMix($seed, $worldGenSeed);
		return $val;
	}

	private static function randomInt64(){
		$hi = mt_rand();
		$lo = mt_rand();
		$value = ($hi << 32) | ($lo & 0xFFFFFFFF);
		if((mt_rand() & 1) === 1){
			$value = -$value - 1;
		}
		return $value;
	}

	private static function newLayer($seed){
		$layer = new GenLayerSeedPerfLayer($seed);
		$layer->testInitWorldGenSeed($seed);
		return $layer;
	}

	public static function run() : array{
		$out = [];

		// ===== 1. Int64::mul 边界与独立金样 =====
		$mulGoldens = [
			[0, 0, 0],
			[1, 1, 1],
			[-1, -1, 1],
			[-1, 1, -1],
			[PHP_INT_MAX, PHP_INT_MAX, 1],
			[PHP_INT_MAX, PHP_INT_MIN, PHP_INT_MIN],
			[PHP_INT_MIN, PHP_INT_MIN, 0],
			[PHP_INT_MIN, -1, PHP_INT_MIN],
			[self::C, self::A, 433315962919513059],
			[self::C, self::C, 7520897724310334953],
			[self::A, self::A, 6076509438580274785],
			[-2, 3, -6],
			[0x0123456789ABCDEF, -0x0FEDCBA987654321, -2459930256624457935],
		];
		$ok = true;
		$bad = "";
		foreach($mulGoldens as [$a, $b, $expected]){
			$actual = Int64::mul($a, $b);
			if($actual !== $expected){
				$ok = false;
				$bad .= " ($a*$b=$actual, 期望 $expected)";
			}
		}
		$out[] = ["mul_boundary_goldens", $ok, $ok ? "13 组边界/常量金样一致" : ltrim($bad)];

		// ===== 2. Int64::add 边界与独立金样 =====
		$addGoldens = [
			[0, 0, 0],
			[-1, 1, 0],
			[-1, -1, -2],
			[PHP_INT_MAX, 1, PHP_INT_MIN],
			[PHP_INT_MIN, -1, PHP_INT_MAX],
			[PHP_INT_MAX, PHP_INT_MAX, -2],
			[self::C, self::A, 7806831264735756412],
			[0x0123456789ABCDEF, 0x0FEDCBA987654321, 1229782938247303440],
		];
		$ok = true;
		$bad = "";
		foreach($addGoldens as [$a, $b, $expected]){
			$actual = Int64::add($a, $b);
			if($actual !== $expected){
				$ok = false;
				$bad .= " ($a+$b=$actual, 期望 $expected)";
			}
		}
		$out[] = ["add_boundary_goldens", $ok, $ok ? "8 组边界/常量金样一致" : ltrim($bad)];

		// ===== 3. 随机有符号 64 位输入对旧公式逐项一致 =====
		mt_srand(20261205);
		$mulDiff = 0;
		$addDiff = 0;
		for($i = 0; $i < 400; ++$i){
			$a = self::randomInt64();
			$b = self::randomInt64();
			if(Int64::mul($a, $b) !== self::refMul($a, $b)){
				++$mulDiff;
			}
			if(Int64::add($a, $b) !== self::refAdd($a, $b)){
				++$addDiff;
			}
		}
		$out[] = ["mul_random_matches_old_formula", $mulDiff === 0, "400 组有符号输入，差异 $mulDiff"];
		$out[] = ["add_random_matches_old_formula", $addDiff === 0, "400 组有符号输入，差异 $addDiff"];

		// ===== 4. mixSeed 金样（含负数/边界）与随机参考一致 =====
		$mixGoldens = [
			[0, 0, 0],
			[1, 2, 7806831264735756414],
			[-1, 3, 4921441182957829601],
			[PHP_INT_MIN, -1, PHP_INT_MAX],
			[-1, -1, 4921441182957829597],
			[12345, -98765, -4650592213636611353],
		];
		$ok = true;
		$bad = "";
		foreach($mixGoldens as [$current, $add, $expected]){
			$actual = GenLayer::mixSeed($current, $add);
			if($actual !== $expected){
				$ok = false;
				$bad .= " mix($current,$add)=$actual 期望 $expected";
			}
		}
		$out[] = ["mix_seed_goldens", $ok, $ok ? "6 组金样一致" : ltrim($bad)];

		$mixDiff = 0;
		for($i = 0; $i < 400; ++$i){
			$current = self::randomInt64();
			$add = self::randomInt64();
			if(GenLayer::mixSeed($current, $add) !== self::refMix($current, $add)){
				++$mixDiff;
			}
		}
		$out[] = ["mix_seed_random_matches_old_formula", $mixDiff === 0, "400 组有符号输入，差异 $mixDiff"];

		// ===== 5. initWorldGenSeed / initChunkSeed 与固定序列金样 =====
		$coords = [[0, 0], [1, 0], [-1, 0], [0, -1], [123, -456], [-2147483648, 2147483647]];
		$chunkGoldens = [
			0 => [0, -3097287547467104000, -9081932340531128672, -8103123741146454859, 1827128288843336800, -4669388157833288523],
			12345 => [-5987183178099576484, -2709847761090326948, 6710089932570413468, -8630748900904911431, 1781006831332784220, 6584441618717752761],
		];
		$ok = true;
		$bad = "";
		foreach($chunkGoldens as $seed => $expectedSeeds){
			foreach($coords as $index => [$x, $z]){
				$layer = self::newLayer($seed);
				$layer->testInitChunkSeed($x, $z);
				$actual = $layer->getChunkSeed();
				if($actual !== $expectedSeeds[$index]){
					$ok = false;
					$bad .= " seed=$seed($x,$z)=$actual 期望 {$expectedSeeds[$index]}";
				}
			}
		}
		$out[] = ["chunk_seed_goldens", $ok, $ok ? "seed 0/12345 × 6 组坐标一致" : ltrim($bad)];

		// nextInt(4) 五连抽与抽后 chunkSeed 金样。
		$nextGoldens = [
			0 => [
				[[0, 0, 0, 0, 0], 0],
				[[1, 1, 3, 0, 2], -5884931444774138112],
				[[0, 3, 3, 3, 0], -7390696700879751328],
				[[1, 0, 3, 3, 3], -9209686143757513056],
				[[3, 3, 2, 3, 0], 6053092803949116832],
				[[1, 0, 3, 3, 3], -4734706039553847648],
			],
			12345 => [
				[[0, 1, 3, 3, 2], 3864765511591360605],
				[[0, 3, 1, 1, 0], 2123718194616546141],
				[[1, 0, 2, 1, 1], 2322247412128677405],
				[[3, 0, 3, 2, 1], -6524570147103846563],
				[[0, 2, 3, 3, 3], -4433919690740156067],
				[[3, 0, 3, 2, 1], -7129130044336517283],
			],
		];
		$ok = true;
		$bad = "";
		foreach($nextGoldens as $seed => $rows){
			foreach($coords as $index => [$x, $z]){
				$layer = self::newLayer($seed);
				$layer->testInitChunkSeed($x, $z);
				$values = [];
				for($i = 0; $i < 5; ++$i){
					$values[] = $layer->testNextInt(4);
				}
				if($values !== $rows[$index][0] or $layer->getChunkSeed() !== $rows[$index][1]){
					$ok = false;
					$bad .= " seed=$seed($x,$z)=" . implode(",", $values) . "/" . $layer->getChunkSeed()
						. " 期望 " . implode(",", $rows[$index][0]) . "/{$rows[$index][1]}";
				}
			}
		}
		$out[] = ["next_int_sequence_goldens", $ok, $ok ? "seed 0/12345 × 6 组坐标，5 连抽及后续种子一致" : ltrim($bad)];

		// ===== 6. nextInt 在多种上限下与旧公式逐次一致 =====
		$maxes = [1, 2, 3, 4, 7, 16, 100];
		$nextDiff = 0;
		foreach([0, 12345] as $seed){
			foreach($coords as [$x, $z]){
				foreach($maxes as $max){
					$layer = self::newLayer($seed);
					$layer->testInitChunkSeed($x, $z);
					$worldRef = $layer->getWorldGenSeed();
					$stateRef = $worldRef;
					foreach([$x, $z, $x, $z] as $value){
						$stateRef = self::refMix($stateRef, $value);
					}
					if($layer->getChunkSeed() !== $stateRef){
						++$nextDiff;
					}
					for($i = 0; $i < 5; ++$i){
						$expected = self::refNextInt($stateRef, $worldRef, $max);
						if($layer->testNextInt($max) !== $expected){
							++$nextDiff;
						}
					}
					// chunkSeed 演进也必须与参考实现一致。
					if($layer->getChunkSeed() !== $stateRef){
						++$nextDiff;
					}
				}
			}
		}
		$out[] = ["next_int_random_limits_match_old_formula", $nextDiff === 0, "2 种子 × 6 坐标 × 7 种上限 × 5 抽，差异 $nextDiff"];

		return $out;
	}
}
