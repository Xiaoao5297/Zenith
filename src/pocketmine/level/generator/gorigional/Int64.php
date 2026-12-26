<?php

/***
 *  _____                _  __   __
 * /__  /  ___   ____   (_)/ /_ / /_
 *   / /  / _ \ / __ \ / // __// __ \
 *  / /__/  __// / / // // /_ / / / /
 * /____/\___//_/ /_//_/ \__//_/ /_/
 *
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author Xiaoao
 * @link https://github.com/Xiaoao5297/Zenith
 *
 *
*/


namespace pocketmine\level\generator\gorigional;

/**
 * 64 位整数环绕运算辅助。
 * PHP 整数相乘溢出会变成 float，因此这里用分肢手动实现 mod 2^64 的乘法与加法，
 * 以对应 Go int64 的环绕语义。移植自 SCAXE-GO-CE 的 int64 运算。
 */
final class Int64{
	const MASK32 = 0xFFFFFFFF;
	const MASK16 = 0xFFFF;

	/**
	 * 低 64 位乘法。
	 * 把操作数拆成 24/24/16 位三段：2^64 只保留分肢下标和 < 3 的乘积项，
	 * 因此只需 1 + 2 + 3 = 6 次乘法，且各中间值远小于 2^63，不会触发浮点转换。
	 * 对负数使用算术右移后按位与，取到的仍是该段的原始比特。
	 */
	public static function mul($a, $b){
		// 局部字面量避免每次调用重复取类常量。
		$m24 = 0xFFFFFF; $m16 = 0xFFFF;
		$a0 = $a & $m24; $a1 = ($a >> 24) & $m24; $a2 = ($a >> 48) & $m16;
		$b0 = $b & $m24; $b1 = ($b >> 24) & $m24; $b2 = ($b >> 48) & $m16;

		$r0 = $a0 * $b0;
		$r1 = $a0 * $b1 + $a1 * $b0;
		$r2 = $a0 * $b2 + $a1 * $b1 + $a2 * $b0;

		$c = $r0 >> 24; $r0 &= $m24;
		$r1 += $c; $c = $r1 >> 24; $r1 &= $m24;
		$r2 += $c; $r2 &= $m16;

		return $r0 | ($r1 << 24) | ($r2 << 48);
	}

	public static function add($a, $b){
		$lo = ($a & self::MASK32) + ($b & self::MASK32);
		$hi = (($a >> 32) & self::MASK32) + (($b >> 32) & self::MASK32) + ($lo >> 32);
		return (($hi & self::MASK32) << 32) | ($lo & self::MASK32);
	}

	public static function multiplyAdd($a, $mul, $add){
		return self::add(self::mul($a, $mul), $add);
	}
}
