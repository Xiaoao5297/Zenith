<?php

/*
 * 方块 ID 转换（Java 1.8.9）
 *
 * 核心（PMMP 0.14 ID 体系）与 Java 1.8.9 的方块 ID 表基本一致（0.13+ 起
 * 采用 PC 1.7/1.8 的 ID 表），绝大多数方块直接直通。
 * 仅处理两类差异：
 *   1. PE 特有方块（Java 1.8.9 没有对应 ID，直发会导致客户端渲染异常）
 *   2. 越界 ID 兜底（降级为石头）
 */

namespace pocketmine\network\java\translator;

class BlockConverter{

	/**
	 * PE 特有方块 -> Java 1.8.9 可渲染替代（[id, meta]）。
	 * 仅列出确认为 PE/0.14 独有的 ID，不要把 PC 也有的 ID 写进来。
	 */
	private const PE_ONLY_BLOCK_IDS = [
		247 => [0, 0],  // 下界反应核（PE 特有）-> 空气
		246 => [0, 0],  // 发光的红石矿更新实验块（PE 特有）-> 空气
	];

	/**
	 * PE/核心方块 ID -> Java 1.8.9 编码值（javaId = id<<4 | meta）
	 */
	public static function toJava(int $id, int $meta = 0) : int{
		if(isset(self::PE_ONLY_BLOCK_IDS[$id])){
			[$id, $meta] = self::PE_ONLY_BLOCK_IDS[$id];
		}
		if($id < 0 or $id > 255){
			$id = 1; // 石头兜底
		}

		return ($id << 4) | ($meta & 0x0F);
	}

	/**
	 * Java 1.8.9 方块 ID -> PE/核心方块 ID + meta
	 *
	 * @return int[]
	 */
	public static function toPE(int $javaId) : array{
		$id = $javaId >> 4;
		$meta = $javaId & 0x0F;
		if($id < 0 or $id > 255){
			$id = 1;
		}

		return [$id, $meta];
	}
}
