<?php

/*
 * 物品 ID 转换（PE/核心 <-> Java 1.8）
 *
 * 核心物品 ID 与 Java 1.8.9 一致（PMMP 0.13+ 采用 PC 物品 ID 表），
 * 仅少量 PE 特有/差异 ID 需要映射。
 */

namespace pocketmine\network\java\translator;

use pocketmine\item\Item;

class ItemConverter{

	/** vanilla 1.8.9 槽位里"无 NBT"的写法：writeShort(-1) = 0xFF 0xFF */
	private const NO_NBT = "\xff\xff";

	/** 空槽的 itemId：writeShort(-1) = 0xFF 0xFF，读作无符号即 0xFFFF */
	private const EMPTY_SLOT_ID = 0xFFFF;

	/**
	 * 核心 Item -> Java 1.8.9 槽位编码
	 *
	 * vanilla 1.8.9 槽位（PacketBuffer.writeItemStackToBuffer）：
	 *   short itemId        (-1 = 空槽)
	 *   byte  count         (仅 itemId >= 0)
	 *   short damage        (仅 itemId >= 0)
	 *   short nbtLength     (仅 itemId >= 0；**-1 = 无 NBT**，不是单个 0x00 字节)
	 *   byte[] nbt          (仅 nbtLength >= 0)
	 *
	 * 无 NBT 时 writeCompoundTag(null) 写的是 writeShort(-1)，即 2 字节 0xFF 0xFF。
	 * 早期这里只写 1 个 "\x00"，客户端会把它当成 nbtLength 的高字节去读，
	 * 后续字段整体错位（物品栏显示异常）。
	 */
	public static function toJava(Item $item) : string{
		$id = $item->getId();
		$javaId = self::$peToJava[$id] ?? $id;
		if($javaId <= 0 or $javaId > 32767){
			$javaId = -1;
		}
		if($javaId === -1){
			return \pack("n", -1); // 空槽
		}

		return \pack("n", $javaId)
			. \chr($item->getCount())
			. \pack("n", $item->getDamage() & 0xFFFF)
			. self::NO_NBT; // -1 = 无 NBT（2 字节 0xFF 0xFF）
	}

	/**
	 * 解码 Java 1.8.9 槽位 -> 核心 Item（null 表示空槽）
	 *
	 * 与 toJava() 严格对称：nbtLength 是 **short**，0xFFFF(-1) 表示无 NBT。
	 * 早期实现只看第 1 个字节：无 NBT 时首字节是 0xFF，被当成"有 NBT"，
	 * 于是读出 nbtLength = 65535 并跳过 65537 字节 —— C08 后续的
	 * cursorX/Y/Z 全部读飞，放置方块直接失效。
	 */
	public static function fromJava(string $buffer, int &$offset) : ?Item{
		$length = \strlen($buffer);
		if($offset + 2 > $length){
			return null;
		}

		$id = \unpack("n", \substr($buffer, $offset, 2))[1];
		$offset += 2;
		if($id === self::EMPTY_SLOT_ID){
			return null; // 空槽：后面没有 count/damage/NBT
		}

		if($offset + 5 > $length){ // count(1) + damage(2) + nbtLength(2)
			$offset = $length;
			return null;
		}

		$count = \ord($buffer[$offset++]);
		$damage = \unpack("n", \substr($buffer, $offset, 2))[1];
		$offset += 2;

		$nbtLength = \unpack("n", \substr($buffer, $offset, 2))[1];
		$offset += 2;
		if($nbtLength !== 0xFFFF){ // -1 = 无 NBT；否则跳过 NBT 数据
			$offset += $nbtLength;
			if($offset > $length){
				$offset = $length;
			}
		}

		$peId = self::$javaToPe[$id] ?? $id;
		if($peId <= 0){
			return null;
		}

		return Item::get($peId, $damage, $count);
	}

	private static $peToJava = [];
	private static $javaToPe = [];
}
