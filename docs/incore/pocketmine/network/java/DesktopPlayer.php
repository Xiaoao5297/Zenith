<?php

/*
 * Java 版互通玩家：扩展核心 Player，由 JavaInterface 管理，
 * 核心服务器看到的是一个伪装成 0.14 协议的客户端。
 */

namespace pocketmine\network\java;

use pocketmine\Player;
use pocketmine\utils\UUID;

class DesktopPlayer extends Player{

	/** @var JavaSession */
	public $javaSession = null;

	public function isJavaPlayer() : bool{
		return true;
	}

	/**
	 * 生成 Java 离线模式一致的 UUID（OfflinePlayer:<name> 的 MD5）
	 */
	public static function javaOfflineUUID(string $username) : UUID{
		return UUID::fromString(\strtoupper(\md5("OfflinePlayer:" . $username)));
	}

	/**
	 * 将 UUID 二进制（16 字节）格式化为 Java 客户端要求的标准 36 字符字符串
	 * （8-4-4-4-12，连字符分隔）。不依赖 PMMP UUID::toString()（它在 version 字段
	 * 存在时会输出 37 字符长，触发 Java 客户端 "string length > 36" 报错导致掉线）。
	 */
	public static function formatJavaUUIDString(string $uuidBinary) : string{
		$hex = \bin2hex($uuidBinary);
		return \substr($hex, 0, 8) . "-"
			. \substr($hex, 8, 4) . "-"
			. \substr($hex, 12, 4) . "-"
			. \substr($hex, 16, 4) . "-"
			. \substr($hex, 20, 12);
	}
}
