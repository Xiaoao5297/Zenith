<?php

/**
 * Issue #15 回归测试：Server 广播的大包按接收者协议分别编码。
 *
 * 通过真实 Server::broadcastPacket() -> batchPackets() 路径验证核心、0.12
 * 和 0.11 接收者收到的 BatchPacket 负载格式。
 */

use pocketmine\Server;
use pocketmine\event\Timings;
use pocketmine\network\Network;
use pocketmine\network\protocol\BatchPacket;
use pocketmine\network\protocol\ContainerSetContentPacket;
use pocketmine\network\protocol\Info;
use pocketmine\network\protocol\StartGamePacket;
use pocketmine\item\Item;
use pocketmine\Player;
use pocketmine\utils\Binary;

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

class Issue15BroadcastFakeServer extends Server{

	/** @var array<string, Issue15BroadcastFakePlayer> */
	private $testPlayers = [];

	public function setTestPlayer(Issue15BroadcastFakePlayer $player, string $identifier){
		$this->testPlayers[$identifier] = $player;
	}

	public function broadcastPacketsCallback($data, array $identifiers){
		$packet = new BatchPacket();
		$packet->payload = $data;
		$packet->encode();
		foreach($identifiers as $identifier){
			if(isset($this->testPlayers[$identifier])){
				$this->testPlayers[$identifier]->received[] = $packet;
			}
		}
	}

	public function broadcastPacketsCallbackV11($data, array $identifiers){
		$packet = new \pocketmine\network\protocol\v11\BatchPacket();
		$packet->payload = $data;
		$packet->encode();
		foreach($identifiers as $identifier){
			if(isset($this->testPlayers[$identifier])){
				$this->testPlayers[$identifier]->received[] = $packet;
			}
		}
	}
}

class Issue15BroadcastFakePlayer extends Player{
	/** @var int */
	private $testProtocol;

	/** @var bool */
	private $testConnected = true;

	/** @var array */
	public $received = [];

	public function __construct($protocol){
		$this->testProtocol = $protocol;
		$property = new ReflectionProperty(Player::class, "protocol");
		$property->setAccessible(true);
		$property->setValue($this, $protocol);
	}

	public function __destruct(){
	}

	public function getProtocol(){
		return $this->testProtocol;
	}

	public function isConnected() : bool{
		return $this->testConnected;
	}

	public function dataPacket($packet, $needACK = false){
		$this->received[] = $packet;
		return true;
	}

	public function dataPacketProtocol011(\pocketmine\network\protocol\v11\DataPacket $packet, $needACK = false, $immediate = false){
		$this->received[] = $packet;
		return true;
	}
}

class Issue15BroadcastRegressionTest{

	public static function run() : array{
		$property = new ReflectionProperty(Server::class, "instance");
		$property->setAccessible(true);
		$previous = $property->getValue();
		try{
			return [
				self::testMixedProtocolBroadcast(),
				self::testProtocol011Translation(),
				self::testLegacyContainerBroadcastMapping(),
			];
		}finally{
			$property->setValue(null, $previous);
		}
	}

	private static function testMixedProtocolBroadcast() : array{
		$server = self::newServer();
		$legacy = new Issue15BroadcastFakePlayer(34);
		$modern = new Issue15BroadcastFakePlayer(70);
		$server->setTestPlayer($legacy, "legacy");
		$server->setTestPlayer($modern, "modern");
		self::setServerPlayers($server, [$legacy, $modern], ["legacy", "modern"]);

		$packet = self::startGamePacket();
		$oldThreshold = Network::$BATCH_THRESHOLD;
		Network::$BATCH_THRESHOLD = 512;
		try{
			Server::broadcastPacket([$legacy, $modern], $packet);
		}finally{
			Network::$BATCH_THRESHOLD = $oldThreshold;
		}

		$legacyBatch = $legacy->received[0] ?? null;
		$modernBatch = $modern->received[0] ?? null;
		$legacyPayload = $legacyBatch instanceof BatchPacket ? self::batchPayload($legacyBatch) : "";
		$modernPayload = $modernBatch instanceof BatchPacket ? self::batchPayload($modernBatch) : "";
		$legacyPacket = self::payloadPacket($legacyPayload);
		$modernPacket = self::payloadPacket($modernPayload);

		$pass = $legacy->received[0] instanceof BatchPacket
			and $modern->received[0] instanceof BatchPacket
			and strlen($legacyPacket) === 47
			and $legacyPacket[0] === chr(Info::START_GAME_PACKET)
			and strlen($modernPacket) > 600
			and $modernPacket[0] === chr(Info::START_GAME_PACKET)
			and substr($modernPacket, -602) === pack("n", 600) . str_repeat("X", 600);
		return [
			"broadcast_mixed_protocol_batch",
			$pass,
			"legacy_len=" . strlen($legacyPacket) . " modern_len=" . strlen($modernPacket),
		];
	}

	private static function testProtocol011Translation() : array{
		$server = self::newServer();
		$legacy011 = new Issue15BroadcastFakePlayer(27);
		$server->setTestPlayer($legacy011, "legacy011");
		self::setServerPlayers($server, [$legacy011], ["legacy011"]);

		$packet = self::startGamePacket();
		$oldThreshold = Network::$BATCH_THRESHOLD;
		Network::$BATCH_THRESHOLD = 512;
		try{
			Server::broadcastPacket([$legacy011], $packet);
		}finally{
			Network::$BATCH_THRESHOLD = $oldThreshold;
		}

		$batch = $legacy011->received[0] ?? null;
		$payload = $batch instanceof \pocketmine\network\protocol\v11\BatchPacket ? zlib_decode($batch->payload) : false;
		$pass = $batch instanceof \pocketmine\network\protocol\v11\BatchPacket
			and strlen((string) $payload) === 45
			and $payload[0] === chr(\pocketmine\network\protocol\v11\Info::START_GAME_PACKET);
		return [
			"broadcast_protocol_011_batch",
			$pass,
			"packet_len=" . strlen((string) $payload),
		];
	}

	private static function testLegacyContainerBroadcastMapping() : array{
		$server = self::newServer();
		$legacy = new Issue15BroadcastFakePlayer(37);
		$server->setTestPlayer($legacy, "legacy013");
		self::setServerPlayers($server, [$legacy], ["legacy013"]);

		$packet = new ContainerSetContentPacket();
		$packet->windowid = 1;
		$packet->slots = [Item::get(Item::PISTON, 0, 3)];
		$oldThreshold = Network::$BATCH_THRESHOLD;
		Network::$BATCH_THRESHOLD = 0;
		try{
			Server::broadcastPacket([$legacy], $packet);
		}finally{
			Network::$BATCH_THRESHOLD = $oldThreshold;
		}

		$batch = $legacy->received[0] ?? null;
		$payload = $batch instanceof BatchPacket ? self::batchPayload($batch) : "";
		$encoded = self::payloadPacket($payload);
		$decoded = new ContainerSetContentPacket();
		$decoded->setProtocol(37);
		if(strlen($encoded) > 1){
			$decoded->setBuffer($encoded, 1);
			$decoded->decode();
		}
		$item = $decoded->slots[0] ?? Item::get(Item::AIR, 0, 0);
		$pass = $batch instanceof BatchPacket and
			$item->getId() === Item::FURNACE and $item->getDamage() === 1 and $item->getCount() === 3;
		return [
			"broadcast_legacy_container_mapping",
			$pass,
			"id=" . $item->getId() . " meta=" . $item->getDamage() . " count=" . $item->getCount(),
		];
	}

	private static function startGamePacket() : StartGamePacket{
		$packet = new StartGamePacket();
		$packet->seed = 1;
		$packet->dimension = 0;
		$packet->generator = 1;
		$packet->gamemode = 0;
		$packet->eid = 0;
		$packet->spawnX = 0;
		$packet->spawnY = 64;
		$packet->spawnZ = 0;
		$packet->x = 0.0;
		$packet->y = 64.0;
		$packet->z = 0.0;
		$packet->unknown = str_repeat("X", 600);
		return $packet;
	}

	private static function newServer() : Issue15BroadcastFakeServer{
		$server = (new ReflectionClass(Issue15BroadcastFakeServer::class))->newInstanceWithoutConstructor();
		$compression = new ReflectionProperty(Server::class, "networkCompressionAsync");
		$compression->setAccessible(true);
		$compression->setValue($server, false);
		$timings = new ReflectionProperty(Timings::class, "playerNetworkTimer");
		$timings->setAccessible(true);
		if(!$timings->getValue() instanceof \pocketmine\event\TimingsHandler){
			Timings::init();
		}
		return $server;
	}

	private static function setServerPlayers(Issue15BroadcastFakeServer $server, array $players, array $identifiers){
		$property = new ReflectionProperty(Server::class, "identifiers");
		$property->setAccessible(true);
		$map = [];
		foreach($players as $i => $player){
			$map[spl_object_hash($player)] = $identifiers[$i];
		}
		$property->setValue($server, $map);

		$static = new ReflectionProperty(Server::class, "instance");
		$static->setAccessible(true);
		$static->setValue(null, $server);
	}

	private static function batchPayload($packet) : string{
		return zlib_decode($packet->payload);
	}

	private static function payloadPacket(string $payload) : string{
		if(strlen($payload) < 4){
			return "";
		}
		$length = Binary::readInt(substr($payload, 0, 4));
		return substr($payload, 4, $length);
	}
}
