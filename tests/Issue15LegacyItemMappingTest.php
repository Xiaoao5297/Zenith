<?php

/**
 * Issue #15 回归测试：0.12/0.13 旧协议物品映射与容器槽位编码。
 *
 * 不启动服务器，只直接调用物品兼容映射和协议包编码。
 */

use pocketmine\item\Item;
use pocketmine\Player;
use pocketmine\network\protocol\ContainerSetContentPacket;
use pocketmine\network\protocol\ContainerSetSlotPacket;
use pocketmine\network\protocol\ProtocolCompatibility;

spl_autoload_register(function($class){
	$prefixes = [
		"pocketmine\\" => dirname(__DIR__) . "/src/pocketmine/",
		"raklib\\" => dirname(__DIR__) . "/src/raklib/",
	];
	foreach($prefixes as $prefix => $directory){
		if(strpos($class, $prefix) === 0){
			$path = $directory . str_replace("\\", "/", substr($class, strlen($prefix))) . ".php";
			if(is_file($path)){
				require_once $path;
			}
			return;
		}
	}
});

class Issue15LegacyItemMappingFakeServer{
	public function removePlayer($player){
	}
}

if(!defined("ENDIANNESS")){
	define("ENDIANNESS", pack("d", 1) === "\77\360\0\0\0\0\0\0" ? 1 : 0);
}

class Issue15LegacyItemMappingTest{

	public static function run() : array{
		return array_merge(
			self::testLegacyItemMapping(),
			self::testModernItemMappingUnchanged(),
			self::testPlayerOutgoingMapping(),
			self::testClientNormalization(),
			self::testContainerPacketEncoding()
		);
	}

	private static function testLegacyItemMapping() : array{
		$out = [];
		foreach([34, 37] as $protocol){
			$source = Item::get(Item::PISTON, 0, 3);
			$mapped = ProtocolCompatibility::mapItemForProtocol($protocol, $source);
			$out[] = ["map_piston_for_protocol_" . $protocol,
				$mapped->getId() === Item::FURNACE
					and $mapped->getDamage() === 1
					and $mapped->getCount() === 3,
				"id={$mapped->getId()} meta={$mapped->getDamage()} count={$mapped->getCount()}"];
		}
		return $out;
	}

	private static function testModernItemMappingUnchanged() : array{
		$source = Item::get(Item::PISTON, 0, 3);
		$player = self::newPlayerForProtocol(70);
		$packet = new ContainerSetSlotPacket();
		$packet->windowid = 1;
		$packet->slot = 0;
		$packet->hotbarSlot = 0;
		$packet->item = $source;
		$mappedPacket = $player->prepareProtocol013OutgoingPacket($packet);
		$mapped = $mappedPacket->item;
		return [[
			"map_piston_for_protocol_70_unchanged",
			$mappedPacket === $packet
				and $mapped->getId() === Item::PISTON
				and $mapped->getDamage() === 0
				and $mapped->getCount() === 3,
			"id={$mapped->getId()} meta={$mapped->getDamage()} count={$mapped->getCount()}"
		]];
	}

	private static function testPlayerOutgoingMapping() : array{
		$out = [];
		foreach([ContainerSetContentPacket::SPECIAL_INVENTORY, ContainerSetContentPacket::SPECIAL_ARMOR, ContainerSetContentPacket::SPECIAL_CREATIVE, 1] as $windowId){
			$player = self::newPlayerForProtocol(37);
			$packet = new ContainerSetContentPacket();
			$packet->windowid = $windowId;
			$packet->slots = [Item::get(Item::PISTON, 0, 3)];
			$packet->__encapsulatedPacket = "stale";
			$mappedPacket = $player->prepareProtocol013OutgoingPacket($packet);
			$item = $mappedPacket->slots[0];
			$out[] = [
				"player_outgoing_content_mapping_window_" . $windowId,
				$mappedPacket !== $packet and
					$item->getId() === Item::FURNACE and $item->getDamage() === 1 and
					!isset($mappedPacket->__encapsulatedPacket),
				"window={$windowId} id={$item->getId()} meta={$item->getDamage()}"
			];
		}

		foreach([ContainerSetContentPacket::SPECIAL_INVENTORY, ContainerSetContentPacket::SPECIAL_ARMOR, ContainerSetContentPacket::SPECIAL_CREATIVE, 1] as $windowId){
			$player = self::newPlayerForProtocol(37);
			$packet = new ContainerSetSlotPacket();
			$packet->windowid = $windowId;
			$packet->slot = 0;
			$packet->hotbarSlot = 0;
			$packet->item = Item::get(Item::PISTON, 0, 3);
			$mappedPacket = $player->prepareProtocol013OutgoingPacket($packet);
			$item = $mappedPacket->item;
			$out[] = [
				"player_outgoing_slot_mapping_window_" . $windowId,
				$mappedPacket !== $packet and
					$item->getId() === Item::FURNACE and $item->getDamage() === 1,
				"window={$windowId} id={$item->getId()} meta={$item->getDamage()}"
			];
		}
		return $out;
	}

	private static function newPlayerForProtocol(int $protocol) : Player{
		$reflection = new ReflectionClass(Player::class);
		$player = $reflection->newInstanceWithoutConstructor();
		$property = $reflection->getProperty("protocol");
		$property->setAccessible(true);
		$property->setValue($player, $protocol);
		$connected = $reflection->getProperty("connected");
		$connected->setAccessible(true);
		$connected->setValue($player, false);
		$server = $reflection->getProperty("server");
		$server->setAccessible(true);
		$server->setValue($player, new Issue15LegacyItemMappingFakeServer());
		return $player;
	}

	private static function testClientNormalization() : array{
		$out = [];
		foreach([34, 37] as $protocol){
			$serverItem = Item::get(Item::PISTON, 0, 3);
			$clientItem = ProtocolCompatibility::mapItemForProtocol($protocol, $serverItem);
			$unrelatedItem = Item::get(Item::FURNACE, 0, 3);
			$out[] = ["client_normalization_matches_" . $protocol,
				ProtocolCompatibility::itemsMatchAfterClientNormalization($protocol, $serverItem, $clientItem),
				"server={$serverItem->getId()}:{$serverItem->getDamage()} client={$clientItem->getId()}:{$clientItem->getDamage()}"];
			$out[] = ["client_normalization_rejects_unrelated_" . $protocol,
				!ProtocolCompatibility::itemsMatchAfterClientNormalization($protocol, $serverItem, $unrelatedItem),
				"server={$serverItem->getId()}:{$serverItem->getDamage()} unrelated={$unrelatedItem->getId()}:{$unrelatedItem->getDamage()}"];
		}
		return $out;
	}

	private static function testContainerPacketEncoding() : array{
		$out = [];
		foreach([34, 37] as $protocol){
			$source = Item::get(Item::PISTON, 0, 3);
			$mapped = ProtocolCompatibility::mapItemForProtocol($protocol, $source, true);

			$content = new ContainerSetContentPacket();
			$content->windowid = 1;
			$content->slots = [$mapped];
			$content->setProtocol($protocol);
			$content->encode();
			$decodedContent = new ContainerSetContentPacket();
			$decodedContent->setProtocol($protocol);
			$decodedContent->setBuffer($content->buffer, 1);
			$decodedContent->decode();
			$contentItem = $decodedContent->slots[0];
			$out[] = ["container_content_mapped_item_" . $protocol,
				$contentItem->getId() === Item::FURNACE
					and $contentItem->getDamage() === 1
					and $contentItem->getCount() === 3,
				"id={$contentItem->getId()} meta={$contentItem->getDamage()} count={$contentItem->getCount()}"];

			$slot = new ContainerSetSlotPacket();
			$slot->windowid = 1;
			$slot->slot = 2;
			$slot->hotbarSlot = 0;
			$slot->item = $mapped;
			$slot->setProtocol($protocol);
			$slot->encode();
			$decodedSlot = new ContainerSetSlotPacket();
			$decodedSlot->setProtocol($protocol);
			$decodedSlot->setBuffer($slot->buffer, 1);
			$decodedSlot->decode();
			$slotItem = $decodedSlot->item;
			$out[] = ["container_slot_mapped_item_" . $protocol,
				$slotItem->getId() === Item::FURNACE
					and $slotItem->getDamage() === 1
					and $slotItem->getCount() === 3,
				"id={$slotItem->getId()} meta={$slotItem->getDamage()} count={$slotItem->getCount()}"];
		}
		return $out;
	}
}
