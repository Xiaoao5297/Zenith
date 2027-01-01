<?php

/**
 * Issue #15 回归测试：0.12/0.13 旧协议包格式、v11 Timings 兼容、RakLib 重传属性。
 *
 * 不启动服务器，只直接编码/解码协议类。
 */

use pocketmine\event\Timings;
use pocketmine\inventory\ShapedRecipe;
use pocketmine\item\Item;
use pocketmine\network\protocol\AdventureSettingsPacket;
use pocketmine\network\protocol\ContainerOpenPacket;
use pocketmine\network\protocol\CraftingDataPacket;
use pocketmine\network\protocol\LoginPacket;
use pocketmine\network\protocol\PlayerListPacket;
use pocketmine\network\protocol\StartGamePacket;
use pocketmine\utils\BinaryStream;
use pocketmine\utils\UUID;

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

if(!defined("ENDIANNESS")){
	define("ENDIANNESS", pack("d", 1) === "\77\360\0\0\0\0\0\0" ? 1 : 0);
}

class Issue15LegacyProtocolTest{

	public static function run() : array{
		return array_merge(
			self::testContainerOpen(),
			self::testAdventureSettings(),
			self::testStartGame(),
			self::testLogin013(),
			self::testPlayerList(),
			self::testCraftingShapedOrder(),
			self::testRakLibRetransmitProperties(),
			self::testTimingsSignatures()
		);
	}

	private static function testContainerOpen() : array{
		$out = [];
		foreach([34, 38] as $protocol){
			$pk = new ContainerOpenPacket();
			$pk->windowid = 2;
			$pk->type = 0;
			$pk->slots = 27;
			$pk->x = 10;
			$pk->y = 64;
			$pk->z = 65;
			$pk->setProtocol($protocol);
			$pk->encode();
			$out[] = ["container_open_no_entity_" . $protocol,
				$pk->buffer === hex2bin("b50200001b0000000a0000004000000041"),
				bin2hex($pk->buffer)];
		}
		$pk = new ContainerOpenPacket();
		$pk->windowid = 2;
		$pk->type = 0;
		$pk->slots = 27;
		$pk->x = 10;
		$pk->y = 64;
		$pk->z = 65;
		$pk->entityId = 99;
		$pk->setProtocol(70);
		$pk->encode();
		$out[] = ["container_open_entity_70", strlen($pk->buffer) === 25 and substr($pk->buffer, -8) === pack("J", 99), bin2hex($pk->buffer)];
		return $out;
	}

	private static function testAdventureSettings() : array{
		$out = [];
		foreach([34, 38, 41] as $protocol){
			$pk = new AdventureSettingsPacket();
			$pk->flags = 0x80;
			$pk->userPermission = 2;
			$pk->globalPermission = 2;
			$pk->setProtocol($protocol);
			$pk->encode();
			$out[] = ["adventure_settings_legacy_" . $protocol,
				$pk->buffer === chr(0xbc) . pack("N", 0x80),
				bin2hex($pk->buffer)];
		}
		$pk = new AdventureSettingsPacket();
		$pk->flags = 0x80;
		$pk->userPermission = 2;
		$pk->globalPermission = 3;
		$pk->setProtocol(70);
		$pk->encode();
		$out[] = ["adventure_settings_modern_70",
			$pk->buffer === chr(0xbc) . pack("N", 0x80) . pack("N", 2) . pack("N", 3),
			bin2hex($pk->buffer)];
		return $out;
	}

	private static function testStartGame() : array{
		$out = [];
		foreach([34, 38, 41] as $protocol){
			$pk = self::startGame();
			$pk->setProtocol($protocol);
			$pk->encode();
			$out[] = ["start_game_legacy_" . $protocol,
				strlen($pk->buffer) === 47 and substr($pk->buffer, -1) === "\x00",
				"len=" . strlen($pk->buffer)];
		}
		$pk = self::startGame();
		$pk->unknown = "X";
		$pk->setProtocol(70);
		$pk->encode();
		$out[] = ["start_game_modern_70",
			substr($pk->buffer, -6) === "\x01\x01\x00" . pack("n", 1) . "X",
			bin2hex(substr($pk->buffer, -6))];
		return $out;
	}

	private static function startGame() : StartGamePacket{
		$pk = new StartGamePacket();
		$pk->seed = 1;
		$pk->dimension = 0;
		$pk->generator = 1;
		$pk->gamemode = 0;
		$pk->eid = 0;
		$pk->spawnX = 0;
		$pk->spawnY = 64;
		$pk->spawnZ = 0;
		$pk->x = 0.0;
		$pk->y = 64.0;
		$pk->z = 0.0;
		return $pk;
	}

	private static function testLogin013() : array{
		$out = [];
		foreach([[34, 0, "Standard_Steve"], [34, 1, "Standard_Alex"]] as [$protocol, $slim, $name]){
			$skin = "SKIN";
			$buf = pack("n", 6) . "Tester"
				. pack("N", $protocol) . pack("N", $protocol)
				. pack("N2", 0, 123)
				. str_repeat("\x00", 16)
				. pack("n", 0) . pack("n", 0)
				. chr($slim) . pack("n", strlen($skin)) . $skin;
			$pk = new LoginPacket();
			$pk->setBuffer(chr(0x8f) . $buf, 1);
			$pk->decode();
			$out[] = ["login_012_" . $slim,
				$pk->username === "Tester" and $pk->protocol1 === $protocol
				and $pk->skin === $skin and $pk->skinName === $name and $pk->slim === ($slim === 1)
				and $pk->clientId === 123,
				"skinName={$pk->skinName} skin={$pk->skin}"];
		}
		// 0.13.1+ (协议 38/39): skinName + skin
		$skin = "SKIN";
		$buf = pack("n", 6) . "Tester"
			. pack("N", 38) . pack("N", 38)
			. pack("N2", 0, 123)
			. str_repeat("\x00", 16)
			. pack("n", 0) . pack("n", 0)
			. pack("n", 14) . "Standard_Steve"
			. pack("n", strlen($skin)) . $skin;
		$pk = new LoginPacket();
		$pk->setBuffer(chr(0x8f) . $buf, 1);
		$pk->decode();
		$out[] = ["login_0131_new_skin_format",
			$pk->username === "Tester" and $pk->protocol1 === 38
			and $pk->skin === $skin and $pk->skinName === "Standard_Steve" and $pk->slim === false
			and $pk->clientId === 123,
			"skinName={$pk->skinName} skin={$pk->skin}"];

		// 0.13.0 默认 Steve 的旧字节 [slim=0][extra=0] 与空 skinName 字符串等价，保持兼容
		$buf = pack("n", 6) . "Tester"
			. pack("N", 38) . pack("N", 38)
			. pack("N2", 0, 123)
			. str_repeat("\x00", 16)
			. pack("n", 0) . pack("n", 0)
			. "\x00\x00" . pack("n", strlen($skin)) . $skin;
		$pk = new LoginPacket();
		$pk->setBuffer(chr(0x8f) . $buf, 1);
		$pk->decode();
		$out[] = ["login_0130_steve_compat",
			$pk->skin === $skin and $pk->skinName === "" and $pk->clientId === 123,
			"skinName='{$pk->skinName}' skin={$pk->skin}"];
		return $out;
	}

	private static function testPlayerList() : array{
		$out = [];
		$uuid = UUID::fromData("issue15");
		$skin = "SKIN";

		// 0.12 (协议 34): UUID, eid, name, isSlim byte, skin
		$pk = new PlayerListPacket();
		$pk->type = PlayerListPacket::TYPE_ADD;
		$pk->entries[] = [$uuid, 123, "Steve", "Standard_Alex", $skin];
		$pk->setProtocol(34);
		$pk->encode();
		$offset = 1 + 1 + 4 + 16 + 8;
		$nameLen = unpack("n", substr($pk->buffer, $offset, 2))[1];
		$name = substr($pk->buffer, $offset + 2, $nameLen);
		$offset += 2 + $nameLen;
		$tail = substr($pk->buffer, $offset);
		$out[] = ["player_list_legacy_34",
			$name === "Steve" and $tail === "\x01" . pack("n", strlen($skin)) . $skin,
			"name=$name tail=" . bin2hex($tail)];

		// 0.13.1+ / 0.14+: UUID, eid, name, skinName string, skin
		$pk = new PlayerListPacket();
		$pk->type = PlayerListPacket::TYPE_ADD;
		$pk->entries[] = [$uuid, 123, "Steve", "Standard_Alex", $skin];
		$pk->setProtocol(38);
		$pk->encode();
		$out[] = ["player_list_0131_new_skin_format",
			substr($pk->buffer, $offset) === pack("n", 13) . "Standard_Alex" . pack("n", strlen($skin)) . $skin,
			bin2hex(substr($pk->buffer, $offset))];

		// 0.13.0 默认 Steve: 空 skinName 字符串 [00 00] 与旧 [isSlim=0][extra=0] 字节兼容
		$pk = new PlayerListPacket();
		$pk->type = PlayerListPacket::TYPE_ADD;
		$pk->entries[] = [$uuid, 123, "Steve", "", $skin];
		$pk->setProtocol(38);
		$pk->encode();
		$out[] = ["player_list_0130_steve_compat",
			substr($pk->buffer, $offset) === "\x00\x00" . pack("n", strlen($skin)) . $skin,
			bin2hex(substr($pk->buffer, $offset))];

		// 0.14 (协议 70) 保持新格式
		$pk = new PlayerListPacket();
		$pk->type = PlayerListPacket::TYPE_ADD;
		$pk->entries[] = [$uuid, 123, "Steve", "Standard_Steve", $skin];
		$pk->setProtocol(70);
		$pk->encode();
		$out[] = ["player_list_modern_70",
			substr($pk->buffer, $offset) === pack("n", 14) . "Standard_Steve" . pack("n", strlen($skin)) . $skin,
			bin2hex(substr($pk->buffer, $offset))];
		return $out;
	}

	private static function testCraftingShapedOrder() : array{
		$recipe = new ShapedRecipe(Item::get(Item::STICK, 0, 4), "ABC");
		$recipe->setIngredient("A", Item::get(Item::STONE, 0, 1));
		$recipe->setIngredient("B", Item::get(Item::DIRT, 0, 1));
		$recipe->setIngredient("C", Item::get(Item::SAND, 0, 1));
		$recipe->setId(UUID::fromData("recipe15"));

		$pk = new CraftingDataPacket();
		$pk->cleanRecipes = true;
		$pk->addShapedRecipe($recipe);
		$pk->setProtocol(38);
		$pk->encode();

		if(strlen($pk->buffer) < 13){
			return [["crafting_shaped_013", false, "buffer too short"]];
		}
		$len = unpack("N", substr($pk->buffer, 9, 4))[1];
		$body = substr($pk->buffer, 13, $len);
		$stream = new BinaryStream($body);
		$width = $stream->getInt();
		$height = $stream->getInt();
		$items = [];
		for($i = 0; $i < 3; ++$i){
			$items[] = $stream->getSlot(true)->getId();
		}
		return [[
			"crafting_shaped_013_order",
			$width === 3 and $height === 1
				and $items === [Item::STONE, Item::DIRT, Item::SAND]
				and $stream->getOffset() < strlen($body),
			"width=$width height=$height items=" . implode(",", $items)
		]];
	}

	private static function testRakLibRetransmitProperties() : array{
		$pk = new \raklib\protocol\DATA_PACKET_0();
		$declared = property_exists($pk, "pendingRetransmit") and property_exists($pk, "retryCount");
		$pk->pendingRetransmit = true;
		$pk->retryCount = 4;
		$assigned = $pk->pendingRetransmit === true and $pk->retryCount === 4;
		$pk->clean();
		return [[
			"raklib_retransmit_properties",
			$declared and $assigned and $pk->pendingRetransmit === false and $pk->retryCount === 0,
			"declared=" . ($declared ? "1" : "0") . " clean=" . var_export($pk->pendingRetransmit, true) . "/" . $pk->retryCount
		]];
	}

	private static function testTimingsSignatures() : array{
		$out = [];
		foreach(["getReceiveDataPacketTimings", "getSendDataPacketTimings"] as $method){
			$rm = new ReflectionMethod(Timings::class, $method);
			$param = $rm->getParameters()[0];
			$out[] = ["timings_" . $method,
				$param->getType() === null and $rm->isStatic() and $rm->isPublic(),
				$param->getType() === null ? "untyped" : (string) $param->getType()];
		}
		return $out;
	}
}
