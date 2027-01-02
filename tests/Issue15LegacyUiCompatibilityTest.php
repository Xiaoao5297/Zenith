<?php

/**
 * Issue #15 回归测试：0.12/0.13 容器窗口协议兼容。
 */

use pocketmine\inventory\InventoryType;
use pocketmine\Player;
use pocketmine\item\Item;
use pocketmine\network\protocol\FullChunkDataPacket;
use pocketmine\network\protocol\LevelEventPacket;
use pocketmine\network\protocol\UpdateBlockPacket;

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

class Issue15LegacyUiCompatibilityFakeServer{
	public $networkCompressionLevel = 6;

	public function removePlayer($player){
	}
}

class Issue15LegacyUiCompatibilityTest{
	public static function run() : array{
		InventoryType::init();
		$out = [];
		$legacy = [34, 37, 38, 39];
		$modern = [41, 70];

		foreach([
			InventoryType::CHEST => 0,
			InventoryType::DOUBLE_CHEST => 0,
			InventoryType::PLAYER => 0,
			InventoryType::FURNACE => 2,
			InventoryType::CRAFTING => 1,
			InventoryType::WORKBENCH => 1,
			InventoryType::STONECUTTER => 1,
			InventoryType::ENCHANT_TABLE => 4,
			InventoryType::BREWING_STAND => 5,
			InventoryType::ANVIL => 6,
			InventoryType::DISPENSER => 6,
			InventoryType::DROPPER => 7,
			InventoryType::HOPPER => 8,
		] as $type => $expected){
			$inventoryType = InventoryType::get($type);
			$actual = $inventoryType === null ? null : $inventoryType->getNetworkTypeForProtocol(38);
			$out[] = ["legacy_window_type_" . $type, $actual === $expected, "expected=" . $expected . " actual=" . var_export($actual, true)];
		}

		foreach($legacy as $protocol){
			$enchant = InventoryType::get(InventoryType::ENCHANT_TABLE)->getNetworkTypeForProtocol($protocol);
			$brewing = InventoryType::get(InventoryType::BREWING_STAND)->getNetworkTypeForProtocol($protocol);
			$anvil = InventoryType::get(InventoryType::ANVIL)->getNetworkTypeForProtocol($protocol);
			$out[] = ["legacy_special_windows_" . $protocol, $enchant === 4 and $brewing === 5 and $anvil === 6, "enchant=" . $enchant . " brewing=" . $brewing . " anvil=" . $anvil];
		}

		foreach($modern as $protocol){
			$enchant = InventoryType::get(InventoryType::ENCHANT_TABLE)->getNetworkTypeForProtocol($protocol);
			$brewing = InventoryType::get(InventoryType::BREWING_STAND)->getNetworkTypeForProtocol($protocol);
			$anvil = InventoryType::get(InventoryType::ANVIL)->getNetworkTypeForProtocol($protocol);
			$out[] = ["modern_special_windows_" . $protocol, $enchant === 3 and $brewing === 4 and $anvil === 5, "enchant=" . $enchant . " brewing=" . $brewing . " anvil=" . $anvil];
		}

		$out = array_merge($out, self::testLegacyOutgoingBlockMapping());

		return $out;
	}

	private static function testLegacyOutgoingBlockMapping() : array{
		$out = [];
		$legacyPlayer = self::newPlayerForProtocol(38);
		$update = new UpdateBlockPacket();
		$update->records = [[10, 20, 64, Item::PISTON, 0, UpdateBlockPacket::FLAG_ALL]];
		$mappedUpdate = $legacyPlayer->prepareProtocol013OutgoingPacket($update);
		$record = $mappedUpdate->records[0];
		$out[] = ["legacy_update_block_mapping", $record[3] === 4 and $record[4] === 0, "id={$record[3]} meta={$record[4]}"];

		$payload = chr(Item::PISTON) . str_repeat("\0", 32768 - 1 + 16384);
		$chunk = new FullChunkDataPacket();
		$chunk->chunkX = 1;
		$chunk->chunkZ = 2;
		$chunk->data = $payload;
		$mappedChunk = $legacyPlayer->prepareProtocol013OutgoingPacket($chunk);
		$out[] = ["legacy_chunk_block_mapping", ord($mappedChunk->data[0]) === 4, "first_id=" . ord($mappedChunk->data[0])];

		$event = new LevelEventPacket();
		$event->evid = LevelEventPacket::EVENT_PARTICLE_DESTROY;
		$event->data = Item::PISTON;
		$mappedEvent = $legacyPlayer->prepareProtocol013OutgoingPacket($event);
		$out[] = ["legacy_level_event_mapping", ($mappedEvent->data & 0xfff) === 4, "data=" . $mappedEvent->data];

		$modernPlayer = self::newPlayerForProtocol(70);
		$modernUpdate = $modernPlayer->prepareProtocol013OutgoingPacket($update);
		$modernRecord = $modernUpdate->records[0];
		$out[] = ["modern_update_block_unchanged", $modernUpdate === $update and $modernRecord[3] === Item::PISTON and $modernRecord[4] === 0, "id={$modernRecord[3]} meta={$modernRecord[4]}"];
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
		$server->setValue($player, new Issue15LegacyUiCompatibilityFakeServer());
		return $player;
	}
}
