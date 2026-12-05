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

/**
 * 把 XHProf 的调用边（caller==>callee）汇总成可读的热点报告。
 *
 * xhprof 2.3.10 只返回 main() 自身条目与所有调用边，没有每个函数的
 * children 层级，因此 inclusive 时间按“所有指向该函数的边”求和，
 * self 时间再用“该函数指向子函数的边”扣减。
 */
class Report{

	/**
	 * @param array $edges
	 * @return string
	 */
	public static function build(array $edges){
		$inclusive = [];
		$self = [];
		$callCount = [];
		$childTime = [];
		$childCount = [];

		foreach($edges as $edge => $metrics){
			$wt = isset($metrics["wt"]) ? (float) $metrics["wt"] : 0.0;
			$ct = isset($metrics["ct"]) ? (int) $metrics["ct"] : 0;

			if(strpos($edge, "==>") === false){
				// main() 自身条目：整个采样窗口的总墙钟时间。
				$inclusive[$edge] = (isset($inclusive[$edge]) ? $inclusive[$edge] : 0.0) + $wt;
				$callCount[$edge] = $ct;
				continue;
			}

			list($caller, $callee) = explode("==>", $edge, 2);
			if(!isset($inclusive[$callee])){
				$inclusive[$callee] = 0.0;
				$callCount[$callee] = 0;
			}
			if(!isset($inclusive[$caller])){
				$inclusive[$caller] = 0.0;
				$callCount[$caller] = 0;
			}
			$inclusive[$callee] += $wt;
			$callCount[$callee] += $ct;
			$childTime[$caller] = (isset($childTime[$caller]) ? $childTime[$caller] : 0.0) + $wt;
			$childCount[$caller] = (isset($childCount[$caller]) ? $childCount[$caller] : 0) + $ct;
		}

		foreach($inclusive as $function => $time){
			$children = isset($childTime[$function]) ? $childTime[$function] : 0.0;
			$value = $time - $children;
			$self[$function] = $value > 0 ? $value : 0.0;
		}

		$lines = [];
		$lines[] = "Zenith XHProf 采样报告";
		$lines[] = "生成时间：" . date("Y-m-d H:i:s");
		$lines[] = "说明：wt/cpu 单位为毫秒，mu/pmu 单位为 KB（每个采样 tick 内的累计值）。";
		$lines[] = "xhprof 本身会显著放大耗时，本报告只用于比较相对占比。";
		$lines[] = "";

		$lines[] = "=== Self 时间 Top 60 ===";
		$lines[] = self::table($self, $callCount, 60);

		$lines[] = "=== Inclusive 时间 Top 40 ===";
		$lines[] = self::table($inclusive, $callCount, 40);

		$lines[] = "=== 调用次数 Top 40 ===";
		$sorted = $callCount;
		arsort($sorted);
		$rows = 0;
		foreach($sorted as $function => $count){
			$lines[] = sprintf("%8d  %s", $count, $function);
			if(++$rows >= 40){
				break;
			}
		}

		return implode("\n", $lines) . "\n";
	}

	/**
	 * @param array $times
	 * @param array $counts
	 * @param int $limit
	 * @return string
	 */
	private static function table(array $times, array $counts, $limit){
		arsort($times);
		$lines = [];
		$lines[] = sprintf("%12s  %10s  %s", "时间(ms)", "调用次数", "函数");
		$rows = 0;
		foreach($times as $function => $microseconds){
			$lines[] = sprintf("%12.2f  %10d  %s", $microseconds / 1000.0, isset($counts[$function]) ? $counts[$function] : 0, $function);
			if(++$rows >= $limit){
				break;
			}
		}
		return implode("\n", $lines);
	}

}
