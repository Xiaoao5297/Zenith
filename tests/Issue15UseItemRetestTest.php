<?php

use pocketmine\network\protocol\UseItemPacket;
use pocketmine\network\protocol\v11\UseItemPacket as UseItemPacketV11;
use pocketmine\network\protocol\v84\UseItemPacketV84;
use pocketmine\network\compat\translators\V015Translator;
use pocketmine\utils\Binary;

spl_autoload_register(function($class){
	foreach(["pocketmine\\" => dirname(__DIR__) . "/src/pocketmine/", "raklib\\" => dirname(__DIR__) . "/src/raklib/"] as $prefix => $directory){
		if(strpos($class, $prefix) === 0){
			$path = $directory . str_replace("\\", "/", substr($class, strlen($prefix))) . ".php";
			if(is_file($path)){
				require_once $path;
			}
			return;
		}
	}
});

if(!defined("ENDIANNESS")){
	define("ENDIANNESS", pack("d", 1) === "\77\360\0\0\0\0\0\0" ? 1 : 0);
}

class Issue15UseItemRetestTest{
	public static function run() : array{
		$out = [];
		$legacy = new UseItemPacketV11();
		$legacy->setBuffer(pack("NNNCnn", 12, 64, 15, 1, 5, 2) . str_repeat("\0", 8 + 24), 0);
		$legacy->decode();
		$core = $legacy->toCurrentPacket();
		$core->decodeAdditional(27);
		$out[] = ["translated_v11_item_preserved", $core->item->getId() === 5 && $core->item->getDamage() === 2 && $core->x === 12, "id=" . $core->item->getId() . " meta=" . $core->item->getDamage()];
		foreach([34, 38, 70] as $protocol){
			$packet = new UseItemPacket();
			$prefix = pack("NNNC", 12, 64, 15, 1) . str_repeat(Binary::writeFloat(0.0), 6);
			$slot = pack("nCn", 5, 3, 2) . pack("n", 0);
			$packet->setBuffer($prefix . ($protocol >= 70 ? pack("N", 4) : "") . $slot, 0);
			$packet->decode();
			$packet->decodeAdditional($protocol);
			$out[] = ["core_delayed_item_" . $protocol, $packet->item->getId() === 5 && $packet->item->getDamage() === 2 && $packet->item->getCount() === 3 && $packet->slot === ($protocol >= 70 ? 4 : -1), "id=" . $packet->item->getId() . " slot=" . $packet->slot];
		}
		$reused = new UseItemPacket();
		foreach([5, 6] as $id){
			$reused->setBuffer($prefix . pack("NnCnn", 4, $id, 3, 2, 0), 0);
			$reused->decode();
			$reused->decodeAdditional(70);
			$out[] = ["reused_core_item_" . $id, $reused->item->getId() === $id && $reused->getOffset() === strlen($reused->buffer), "id=" . $reused->item->getId()];
		}
		$v84 = new UseItemPacketV84();
		$v84->setBuffer($prefix . pack("NnCnn", 4, 5, 3, 2, 0), 0);
		$v84->decode();
		$translated = V015Translator::toCorePacketV84($v84);
		$translated->decodeAdditional(84);
		$out[] = ["translated_v84_item_preserved", $translated->item->getId() === 5 && $translated->slot === 4, "id=" . $translated->item->getId() . " slot=" . $translated->slot];
		return $out;
	}
}
