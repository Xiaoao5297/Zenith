<?php

/**
 * 离线网络功能测试：RakLib 会话生命周期 + Network 批处理管线。
 *
 * 不启动真实服务器、线程或 UDP 套接字：
 *  - RakLib 使用捕获写入的假 UDPServerSocket、假 RakLibServer 队列和绕过
 *    阻塞构造的 SessionManager 子类，驱动真实的 Session/SessionManager 代码；
 *  - Network 通过反射跳过构造并调用真实 registerPackets()，用假 Player
 *    捕获 handleDataPacket/kick，覆盖 core/v84/v11 批包解码、翻译与错误路径。
 *
 * 依赖：raklib/*、pocketmine/network/Network + 协议包类。
 */

use pocketmine\network\compat\BatchCodec;
use pocketmine\network\DataPacketManager;
use pocketmine\network\Network;
use pocketmine\network\protocol\BatchPacket;
use pocketmine\network\protocol\DataPacket;
use pocketmine\network\protocol\Info;
use pocketmine\network\protocol\TextPacket;
use pocketmine\network\protocol\v11\BatchPacket as BatchPacketV11;
use pocketmine\network\protocol\v11\Info as InfoV11;
use pocketmine\network\protocol\v11\TextPacket as TextPacketV11;
use pocketmine\network\protocol\v84\InfoV84;
use pocketmine\network\protocol\v84\TextPacketV84;
use pocketmine\Player;
use raklib\Binary;
use raklib\protocol\ACK;
use raklib\protocol\CLIENT_CONNECT_DataPacket;
use raklib\protocol\CLIENT_HANDSHAKE_DataPacket;
use raklib\protocol\DATA_PACKET_0;
use raklib\protocol\DATA_PACKET_4;
use raklib\protocol\DataPacket as RakLibDataPacket;
use raklib\protocol\EncapsulatedPacket;
use raklib\protocol\NACK;
use raklib\protocol\OPEN_CONNECTION_REPLY_1;
use raklib\protocol\OPEN_CONNECTION_REPLY_2;
use raklib\protocol\OPEN_CONNECTION_REQUEST_1;
use raklib\protocol\OPEN_CONNECTION_REQUEST_2;
use raklib\protocol\PacketReliability;
use raklib\protocol\PING_DataPacket;
use raklib\protocol\PONG_DataPacket;
use raklib\protocol\UNCONNECTED_PING;
use raklib\protocol\UNCONNECTED_PONG;
use raklib\RakLib;
use raklib\server\Session;
use raklib\server\SessionManager;
use raklib\server\UDPServerSocket;

spl_autoload_register(function($class){
	$roots = [
		"pocketmine\\" => dirname(__DIR__) . "/src/pocketmine/",
		"raklib\\" => dirname(__DIR__) . "/src/raklib/",
	];
	foreach($roots as $prefix => $dir){
		if(strpos($class, $prefix) === 0){
			$path = $dir . str_replace("\\", "/", substr($class, strlen($prefix))) . ".php";
			if(is_file($path)){
				require_once $path;
			}
			return;
		}
	}
});

$functionalNetworkSrc = dirname(__DIR__) . "/src/";
foreach([
	"raklib/RakLib.php",
	"raklib/Binary.php",
	"raklib/server/UDPServerSocket.php",
	"raklib/server/SessionManager.php",
	"raklib/server/Session.php",
	"pocketmine/Player.php",
] as $functionalNetworkFile){
	require_once $functionalNetworkSrc . $functionalNetworkFile;
}
unset($functionalNetworkFile, $functionalNetworkSrc);

if(!defined("pocketmine\\DEBUG")){
	define("pocketmine\\DEBUG", 1);
}

if(!class_exists("FunctionalNetworkOfflineSocket", false)){
	class FunctionalNetworkOfflineSocket extends UDPServerSocket{

		public $request = null;
		public $source = "127.0.0.1";
		public $sourcePort = 19133;
		public $responses = [];
		public $closed = false;

		public function __construct(){
		}

		public function readPacket(&$buffer, &$source, &$port){
			if($this->request === null){
				$buffer = null;
				return 0;
			}
			$buffer = $this->request;
			$source = $this->source;
			$port = $this->sourcePort;
			$this->request = null;
			return strlen($buffer);
		}

		public function writePacket($buffer, $dest, $port){
			$this->responses[] = [$buffer, $dest, $port];
			return strlen($buffer);
		}

		public function close(){
			$this->closed = true;
		}
	}
}

if(!class_exists("FunctionalNetworkOfflineServer", false)){
	class FunctionalNetworkOfflineServer{

		public $port;
		public $threadToMain = [];
		public $mainToThread = [];

		public function __construct($port = 19132){
			$this->port = $port;
		}

		public function getPort(){
			return $this->port;
		}

		public function getLogger(){
			return null;
		}

		public function pushThreadToMainPacket($str){
			$this->threadToMain[] = $str;
		}

		public function readThreadToMainPacket(){
			return array_shift($this->threadToMain);
		}

		public function pushMainToThreadPacket($str){
			$this->mainToThread[] = $str;
		}

		public function readMainToThreadPacket(){
			return array_shift($this->mainToThread);
		}

		public function clearThreadToMain(){
			$this->threadToMain = [];
		}
	}
}

if(!class_exists("FunctionalNetworkOfflineSessionManager", false)){
	class FunctionalNetworkOfflineSessionManager extends SessionManager{

		public function __construct(FunctionalNetworkOfflineSocket $socket, FunctionalNetworkOfflineServer $server){
			$this->socket = $socket;
			$this->server = $server;
			$this->ticks = 1;
			$this->name = "FunctionalNetwork fixture";
			$method = new \ReflectionMethod(SessionManager::class, "registerPackets");
			$method->setAccessible(true);
			$method->invoke($this);
		}

		public function getID(){
			return 424242;
		}
	}
}

if(!class_exists("FunctionalNetworkFakePlayer", false)){
	class FunctionalNetworkFakePlayer extends Player{

		public $captured = [];
		public $kicked = [];

		public function __destruct(){
		}

		public function handleDataPacket(DataPacket $packet){
			$this->captured[] = $packet;
		}

		public function kick($reason = "", $isAdmin = true){
			$this->kicked[] = $reason;
			return true;
		}
	}
}

if(!class_exists("FunctionalNetworkTest", false)){
class FunctionalNetworkTest{

	public static function run() : array{
		return array_merge(
			self::testRakLibDiscovery(),
			self::testRakLibOpenConnection(),
			self::testRakLibClientHandshake(),
			self::testRakLibPing(),
			self::testRakLibReliableOrdering(),
			self::testRakLibOutboundSplit(),
			self::testRakLibInboundSplit(),
			self::testRakLibAckNack(),
			self::testRakLibSequenceEdges(),
			self::testNetworkPacketPool(),
			self::testNetworkCoreBatch(),
			self::testNetworkV84Batch(),
			self::testNetworkV11Batch(),
			self::testNetworkMalformed(),
			self::testNetworkOutboundRoundtrip()
		);
	}

	private static function getPrivate($object, string $class, string $property){
		$ref = new \ReflectionProperty($class, $property);
		$ref->setAccessible(true);
		return $ref->getValue($object);
	}

	private static function callManager(SessionManager $manager, string $method){
		$ref = new \ReflectionMethod(SessionManager::class, $method);
		$ref->setAccessible(true);
		return $ref->invoke($manager);
	}

	private static function sendRaw(FunctionalNetworkOfflineSessionManager $manager, FunctionalNetworkOfflineSocket $socket, string $buffer, $port = null, $source = null){
		if($port !== null){
			$socket->sourcePort = (int) $port;
		}
		if($source !== null){
			$socket->source = $source;
		}
		$socket->request = $buffer;
		self::callManager($manager, "receivePacket");
	}

	private static function encodeAddress(string $address, $port) : string{
		$buffer = chr(4);
		foreach(explode(".", $address) as $part){
			$buffer .= chr((~((int) $part)) & 0xff);
		}
		return $buffer . pack("n", (int) $port);
	}

	private static function decodeAddress(string $buffer, $offset) : array{
		$version = ord($buffer[$offset]);
		if($version !== 4){
			return [null, null, $offset + 1];
		}
		$parts = [];
		for($i = 0; $i < 4; ++$i){
			$parts[] = (~ord($buffer[$offset + 1 + $i])) & 0xff;
		}
		$port = unpack("n", substr($buffer, $offset + 5, 2))[1];
		return [implode(".", $parts), $port, $offset + 7];
	}

	private static function encodeDataPacket($seqNumber, string $payload, $reliability = PacketReliability::UNRELIABLE, $messageIndex = null, $orderIndex = null, $orderChannel = 0, $hasSplit = false, $splitCount = null, $splitID = null, $splitIndex = null) : string{
		$data = new DATA_PACKET_4();
		$data->seqNumber = $seqNumber;
		$enc = new EncapsulatedPacket();
		$enc->reliability = $reliability;
		$enc->buffer = $payload;
		if($messageIndex !== null){
			$enc->messageIndex = $messageIndex;
		}
		if($orderIndex !== null){
			$enc->orderIndex = $orderIndex;
			$enc->orderChannel = $orderChannel;
		}
		if($hasSplit){
			$enc->hasSplit = true;
			$enc->splitCount = $splitCount;
			$enc->splitID = $splitID;
			$enc->splitIndex = $splitIndex;
		}
		$data->packets[] = $enc;
		$data->encode();
		return $data->buffer;
	}

	private static function decodeDataPacket(string $raw) : RakLibDataPacket{
		$id = ord($raw[0]);
		$suffix = strtoupper(dechex($id & 0x0f));
		$class = "raklib\\protocol\\DATA_PACKET_" . $suffix;
		$packet = new $class();
		$packet->buffer = $raw;
		$packet->decode();
		return $packet;
	}

	private static function openSessionForHandshake(SessionManager $manager, FunctionalNetworkOfflineSocket $socket, $port = 19133, $mtu = 1200, $clientID = 789) : Session{
		$first = new OPEN_CONNECTION_REQUEST_1();
		$first->mtuSize = 1200;
		$first->encode();
		self::sendRaw($manager, $socket, $first->buffer, $port);

		$second = new OPEN_CONNECTION_REQUEST_2();
		$second->clientID = $clientID;
		$second->serverAddress = "127.0.0.1";
		$second->serverPort = 19132;
		$second->mtuSize = $mtu;
		$second->encode();
		self::sendRaw($manager, $socket, $second->buffer, $port);

		return $manager->getSession("127.0.0.1", $port);
	}

	private static function encodeClientHandshake(string $address, $port, $sendPing, $sendPong) : string{
		$buffer = chr(CLIENT_HANDSHAKE_DataPacket::$ID);
		$buffer .= self::encodeAddress($address, $port);
		for($i = 0; $i < 10; ++$i){
			$buffer .= self::encodeAddress("0.0.0.0", 0);
		}
		$buffer .= Binary::writeLong($sendPing);
		$buffer .= Binary::writeLong($sendPong);
		return $buffer;
	}

	private static function connectedSession($port = 19133, $mtu = 1200, $clientID = 789, $sendPing = 123456789) : array{
		$socket = new FunctionalNetworkOfflineSocket();
		$socket->sourcePort = $port;
		$server = new FunctionalNetworkOfflineServer(19132);
		$manager = new FunctionalNetworkOfflineSessionManager($socket, $server);
		$session = self::openSessionForHandshake($manager, $socket, $port, $mtu, $clientID);

		$connect = new CLIENT_CONNECT_DataPacket();
		$connect->clientID = $clientID;
		$connect->sendPing = $sendPing;
		$connect->useSecurity = false;
		$connect->encode();
		self::sendRaw($manager, $socket, self::encodeDataPacket(0, $connect->buffer), $port);

		$handshake = self::encodeClientHandshake("127.0.0.1", $server->getPort(), $sendPing, $clientID + 1000);
		self::sendRaw($manager, $socket, self::encodeDataPacket(1, $handshake), $port);

		$session->update(microtime(true));
		$socket->responses = [];
		$server->clearThreadToMain();

		return [$socket, $server, $manager, $session, "127.0.0.1:" . $port, 2];
	}

	private static function parseEncapsulatedEvents(array $events) : array{
		$parsed = [];
		foreach($events as $event){
			if(!is_string($event) or $event === "" or ord($event[0]) !== RakLib::PACKET_ENCAPSULATED){
				continue;
			}
			$offset = 1;
			$idLength = ord($event[$offset++]);
			$identifier = substr($event, $offset, $idLength);
			$offset += $idLength;
			$flags = ord($event[$offset++]);
			$innerOffset = 0;
			$packet = EncapsulatedPacket::fromBinary(substr($event, $offset), true, $innerOffset);
			$parsed[] = ["identifier" => $identifier, "flags" => $flags, "packet" => $packet];
		}
		return $parsed;
	}

	private static function findEventByType(array $events, $type){
		foreach($events as $event){
			if(is_string($event) and $event !== "" and ord($event[0]) === $type){
				return $event;
			}
		}
		return null;
	}

	private static function parseOpenSessionEvent(string $event) : array{
		$offset = 1;
		$len = ord($event[$offset++]);
		$identifier = substr($event, $offset, $len);
		$offset += $len;
		$len = ord($event[$offset++]);
		$address = substr($event, $offset, $len);
		$offset += $len;
		$port = unpack("n", substr($event, $offset, 2))[1];
		$offset += 2;
		$clientID = Binary::readLong(substr($event, $offset, 8));
		return ["identifier" => $identifier, "address" => $address, "port" => $port, "clientID" => $clientID];
	}

	private static function parseCloseSessionEvent(string $event) : array{
		$offset = 1;
		$len = ord($event[$offset++]);
		$identifier = substr($event, $offset, $len);
		$offset += $len;
		$len = ord($event[$offset++]);
		$reason = substr($event, $offset, $len);
		return ["identifier" => $identifier, "reason" => $reason];
	}

	private static function parseAckNotificationEvent(string $event) : array{
		$offset = 1;
		$len = ord($event[$offset++]);
		$identifier = substr($event, $offset, $len);
		$offset += $len;
		$ack = unpack("N", substr($event, $offset, 4))[1];
		return ["identifier" => $identifier, "ack" => $ack];
	}

	private static function newNetwork() : Network{
		$ref = new \ReflectionClass(Network::class);
		$network = $ref->newInstanceWithoutConstructor();
		$method = $ref->getMethod("registerPackets");
		$method->setAccessible(true);
		$method->invoke($network);
		$serverProp = $ref->getProperty("server");
		$serverProp->setAccessible(true);
		$serverProp->setValue($network, new FunctionalNetworkOfflineServer(19132));
		return $network;
	}

	private static function newPlayer(int $protocol) : FunctionalNetworkFakePlayer{
		$ref = new \ReflectionClass(FunctionalNetworkFakePlayer::class);
		/** @var FunctionalNetworkFakePlayer $player */
		$player = $ref->newInstanceWithoutConstructor();
		$prop = new \ReflectionProperty(Player::class, "protocol");
		$prop->setAccessible(true);
		$prop->setValue($player, $protocol);
		return $player;
	}

	private static function framedBatch(array $frames) : BatchPacket{
		$raw = "";
		foreach($frames as $frame){
			$raw .= pack("N", strlen($frame)) . $frame;
		}
		$batch = new BatchPacket();
		$batch->payload = BatchCodec::compress($raw);
		return $batch;
	}

	private static function testRakLibDiscovery() : array{
		$out = [];
		$socket = new FunctionalNetworkOfflineSocket();
		$server = new FunctionalNetworkOfflineServer(19132);
		$manager = new FunctionalNetworkOfflineSessionManager($socket, $server);

		$ping = new UNCONNECTED_PING();
		$ping->pingID = 456;
		$ping->encode();
		self::sendRaw($manager, $socket, $ping->buffer);

		$pongOk = false;
		if(isset($socket->responses[0])){
			$response = $socket->responses[0];
			$raw = $response[0];
			if(strlen($raw) > 0 and ord($raw[0]) === UNCONNECTED_PONG::$ID){
				$pong = new UNCONNECTED_PONG();
				$pong->buffer = $raw;
				$pong->decode();
				$pongOk = $pong->pingID === 456 && $pong->serverID === 424242
					&& $pong->serverName === "FunctionalNetwork fixture"
					&& $response[1] === "127.0.0.1" && $response[2] === 19133;
			}
		}
		$sessions = self::getPrivate($manager, SessionManager::class, "sessions");
		$out[] = ["raklib_discovery_pong", $pongOk && count($socket->responses) === 1, "UNCONNECTED_PING -> UNCONNECTED_PONG fields and UDP destination"];
		$out[] = ["raklib_discovery_no_session", count($sessions) === 0, "discovery does not open a Session"];

		$socket->responses = [];
		self::sendRaw($manager, $socket, chr(UNCONNECTED_PING::$ID) . str_repeat("\x00", 8) . "short-magic-1234");
		$out[] = ["raklib_discovery_malformed_ping", count($socket->responses) === 0
			&& count(self::getPrivate($manager, SessionManager::class, "sessions")) === 0,
			"bad-magic ping dropped silently"];
		return $out;
	}

	private static function testRakLibOpenConnection() : array{
		$out = [];
		$socket = new FunctionalNetworkOfflineSocket();
		$server = new FunctionalNetworkOfflineServer(19132);
		$manager = new FunctionalNetworkOfflineSessionManager($socket, $server);

		$first = new OPEN_CONNECTION_REQUEST_1();
		$first->mtuSize = 1200;
		$first->encode();
		self::sendRaw($manager, $socket, $first->buffer, 19133);

		$reply1Ok = false;
		if(isset($socket->responses[0])){
			$response = $socket->responses[0];
			if(ord($response[0]) === OPEN_CONNECTION_REPLY_1::$ID){
				$reply = new OPEN_CONNECTION_REPLY_1();
				$reply->buffer = $response[0];
				$reply->decode();
				$session = $manager->getSession("127.0.0.1", 19133);
				$reply1Ok = $reply->serverID === 424242 && $reply->mtuSize === 1200
					&& $response[1] === "127.0.0.1" && $response[2] === 19133
					&& $session->getState() === Session::STATE_CONNECTING_1;
			}
		}
		$out[] = ["raklib_open_connection_1", $reply1Ok, "reply 1 serverID/mtu + Session CONNECTING_1"];

		$second = new OPEN_CONNECTION_REQUEST_2();
		$second->clientID = 789;
		$second->serverAddress = "127.0.0.1";
		$second->serverPort = 19132;
		$second->mtuSize = 2000;
		$second->encode();
		self::sendRaw($manager, $socket, $second->buffer, 19133);

		$reply2Ok = false;
		if(isset($socket->responses[1])){
			$response = $socket->responses[1];
			if(ord($response[0]) === OPEN_CONNECTION_REPLY_2::$ID){
				$reply = new OPEN_CONNECTION_REPLY_2();
				$reply->buffer = $response[0];
				$reply->decode();
				$session = $manager->getSession("127.0.0.1", 19133);
				$reply2Ok = $reply->serverID === 424242 && $reply->clientAddress === "127.0.0.1"
					&& $reply->clientPort === 19133 && $reply->mtuSize === 1432
					&& $session->getState() === Session::STATE_CONNECTING_2 && $session->getID() === 789;
			}
		}
		$out[] = ["raklib_open_connection_2", $reply2Ok, "reply 2 address/port/clientID + upper MTU clamp 1432 + CONNECTING_2"];

		$firstSecond = new OPEN_CONNECTION_REQUEST_1();
		$firstSecond->mtuSize = 1200;
		$firstSecond->encode();
		self::sendRaw($manager, $socket, $firstSecond->buffer, 19134);

		$secondSecond = new OPEN_CONNECTION_REQUEST_2();
		$secondSecond->clientID = 790;
		$secondSecond->serverAddress = "127.0.0.1";
		$secondSecond->serverPort = 19132;
		$secondSecond->mtuSize = 100;
		$secondSecond->encode();
		self::sendRaw($manager, $socket, $secondSecond->buffer, 19134);

		$lowerOk = false;
		$lastIndex = count($socket->responses) - 1;
		if($lastIndex >= 0){
			$response = $socket->responses[$lastIndex];
			if(ord($response[0]) === OPEN_CONNECTION_REPLY_2::$ID){
				$reply = new OPEN_CONNECTION_REPLY_2();
				$reply->buffer = $response[0];
				$reply->decode();
				$session = $manager->getSession("127.0.0.1", 19134);
				$lowerOk = $reply->mtuSize === 400 && $reply->clientPort === 19134
					&& $session->getState() === Session::STATE_CONNECTING_2;
			}
		}
		$out[] = ["raklib_mtu_lower_clamp", $lowerOk, "requested MTU 100 clamped to 400 for second session"];
		return $out;
	}

	private static function testRakLibClientHandshake() : array{
		$out = [];
		$socket = new FunctionalNetworkOfflineSocket();
		$server = new FunctionalNetworkOfflineServer(19132);
		$manager = new FunctionalNetworkOfflineSessionManager($socket, $server);
		$session = self::openSessionForHandshake($manager, $socket, 19133, 1200, 789);
		$socket->responses = [];
		$server->clearThreadToMain();

		$sendPing = 123456789;
		$connect = new CLIENT_CONNECT_DataPacket();
		$connect->clientID = 789;
		$connect->sendPing = $sendPing;
		$connect->useSecurity = false;
		$connect->encode();
		self::sendRaw($manager, $socket, self::encodeDataPacket(0, $connect->buffer), 19133);

		$stateBefore = $session->getState();
		$serverHandshakeOk = false;
		if(isset($socket->responses[0])){
			$raw = $socket->responses[0][0];
			if(ord($raw[0]) >= 0x80 and ord($raw[0]) <= 0x8f){
				$data = self::decodeDataPacket($raw);
				if(count($data->packets) === 1 and $data->packets[0] instanceof EncapsulatedPacket){
					$enc = $data->packets[0];
					$buffer = $enc->buffer;
					if(strlen($buffer) === 96 and ord($buffer[0]) === 0x10){
						$address = self::decodeAddress($buffer, 1);
						$ping = Binary::readLong(substr($buffer, 80, 8));
						$pong = Binary::readLong(substr($buffer, 88, 8));
						$serverHandshakeOk = $enc->reliability === PacketReliability::UNRELIABLE
							&& $address[0] === "127.0.0.1" && $address[1] === 19133
							&& $ping === $sendPing && $pong === $sendPing + 1000
							&& $stateBefore === Session::STATE_CONNECTING_2;
					}
				}
			}
		}
		$out[] = ["raklib_client_connect_server_handshake", $serverHandshakeOk,
			"CLIENT_CONNECT (0x09) -> SERVER_HANDSHAKE (0x10) matching ping/pong +1000"];

		$handshake = self::encodeClientHandshake("127.0.0.1", $server->getPort(), 111, 222);
		self::sendRaw($manager, $socket, self::encodeDataPacket(1, $handshake), 19133);

		$stateOk = $session->getState() === Session::STATE_CONNECTED && $session->isTemporal() === false;
		$out[] = ["raklib_client_handshake_state", $stateOk, "CLIENT_HANDSHAKE (0x13) moves Session to CONNECTED non-temporal"];

		$openEvent = self::findEventByType($server->threadToMain, RakLib::PACKET_OPEN_SESSION);
		$openOk = false;
		if($openEvent !== null){
			$info = self::parseOpenSessionEvent($openEvent);
			$openOk = $info["identifier"] === "127.0.0.1:19133" && $info["address"] === "127.0.0.1"
				&& $info["port"] === 19133 && $info["clientID"] === 789;
		}
		$out[] = ["raklib_open_session_stream", $openOk,
			"openSession streams PACKET_OPEN_SESSION with identifier/address/port/clientID"];
		return $out;
	}

	private static function testRakLibPing() : array{
		list($socket, $server, $manager, $session, $sessionId, $nextSeq) = self::connectedSession();
		$socket->responses = [];

		$ping = new PING_DataPacket();
		$ping->pingID = 987654321;
		$ping->encode();
		self::sendRaw($manager, $socket, self::encodeDataPacket($nextSeq, $ping->buffer), 19133);
		$session->update(microtime(true));

		$pongOk = false;
		foreach($socket->responses as $response){
			$raw = $response[0];
			$first = ord($raw[0]);
			if($first >= 0x80 and $first <= 0x8f){
				$data = self::decodeDataPacket($raw);
				foreach($data->packets as $enc){
					if($enc instanceof EncapsulatedPacket and $enc->buffer !== "" and ord($enc->buffer[0]) === PONG_DataPacket::$ID){
						$pong = new PONG_DataPacket();
						$pong->buffer = $enc->buffer;
						$pong->decode();
						$pongOk = $pong->pingID === 987654321 && $enc->reliability === PacketReliability::UNRELIABLE;
					}
				}
			}
		}
		return [["raklib_ping_pong", $pongOk, "PING (0x00) -> PONG (0x03) echoes pingID"]];
	}

	private static function testRakLibReliableOrdering() : array{
		$out = [];
		list($socket, $server, $manager, $session, $sessionId, $nextSeq) = self::connectedSession();
		$server->clearThreadToMain();
		$payload = "\x93" . "\x01\x00\x05Hello";
		self::sendRaw($manager, $socket, self::encodeDataPacket($nextSeq, $payload,
			PacketReliability::RELIABLE_ORDERED, 0, 0, 0), 19133);

		$parsed = self::parseEncapsulatedEvents($server->threadToMain);
		$streamOk = count($parsed) === 1 && $parsed[0]["identifier"] === "127.0.0.1:19133"
			&& $parsed[0]["flags"] === 0 && $parsed[0]["packet"]->buffer === $payload
			&& $parsed[0]["packet"]->reliability === PacketReliability::RELIABLE_ORDERED;
		$out[] = ["raklib_reliable_data_stream", $streamOk,
			"reliable ordered DATA streams exact payload to main thread"];

		list($socket2, $server2, $manager2, $session2, $sessionId2, $nextSeq2) = self::connectedSession();
		$server2->clearThreadToMain();
		self::sendRaw($manager2, $socket2, self::encodeDataPacket($nextSeq2, "\x93SECOND",
			PacketReliability::RELIABLE_ORDERED, 1, 1, 0), 19133);
		$beforeGapFilled = count(self::parseEncapsulatedEvents($server2->threadToMain));

		self::sendRaw($manager2, $socket2, self::encodeDataPacket($nextSeq2 + 1, "\x93FIRST",
			PacketReliability::RELIABLE_ORDERED, 0, 0, 0), 19133);
		$parsed2 = self::parseEncapsulatedEvents($server2->threadToMain);

		self::sendRaw($manager2, $socket2, self::encodeDataPacket($nextSeq2 + 2, "\x93THIRD",
			PacketReliability::RELIABLE_ORDERED, 2, 2, 0), 19133);
		$parsed3 = self::parseEncapsulatedEvents($server2->threadToMain);

		$orderOk = $beforeGapFilled === 0 && count($parsed2) === 2
			&& $parsed2[0]["packet"]->buffer === "\x93FIRST"
			&& $parsed2[1]["packet"]->buffer === "\x93SECOND"
			&& count($parsed3) === 3 && $parsed3[2]["packet"]->buffer === "\x93THIRD";
		$out[] = ["raklib_reliable_ordered_rebuffer", $orderOk,
			"out-of-order messageIndex buffered then delivered in order"];
		return $out;
	}

	private static function testRakLibOutboundSplit() : array{
		list($socket, $server, $manager, $session, $sessionId, $nextSeq) = self::connectedSession(19133, 100, 789);
		$payload = "\x93" . str_repeat("0123456789abcdef", 56) . "END";
		$enc = new EncapsulatedPacket();
		$enc->reliability = PacketReliability::RELIABLE_ORDERED;
		$enc->orderChannel = 0;
		$enc->buffer = $payload;

		$socket->responses = [];
		$session->addEncapsulatedToQueue($enc, RakLib::PRIORITY_NORMAL);

		$count = count($socket->responses);
		$parts = [];
		$splitCount = null;
		$splitID = null;
		$seqs = [];
		$ok = true;
		foreach($socket->responses as $response){
			$raw = $response[0];
			if(ord($raw[0]) !== DATA_PACKET_0::$ID){
				$ok = false;
				break;
			}
			$data = self::decodeDataPacket($raw);
			$seqs[] = $data->seqNumber;
			if(count($data->packets) !== 1 or !$data->packets[0] instanceof EncapsulatedPacket){
				$ok = false;
				break;
			}
			$part = $data->packets[0];
			if(!$part->hasSplit or $part->reliability !== PacketReliability::RELIABLE_ORDERED){
				$ok = false;
				break;
			}
			if($splitCount === null){
				$splitCount = $part->splitCount;
				$splitID = $part->splitID;
			}
			if($part->splitCount !== $splitCount or $part->splitID !== $splitID){
				$ok = false;
				break;
			}
			$parts[$part->splitIndex] = $part->buffer;
		}
		ksort($parts);
		$seqOrderOk = count($seqs) === 3 && $seqs[0] < $seqs[1] && $seqs[1] < $seqs[2];
		$ok = $ok && $count === 3 && $splitCount === 3 && count($parts) === 3
			&& implode("", $parts) === $payload && $seqOrderOk;
		return [["raklib_outbound_split", $ok, "payload > MTU splits into 3 immediate parts reassembling to original"]];
	}

	private static function testRakLibInboundSplit() : array{
		$out = [];
		list($socket, $server, $manager, $session, $sessionId, $nextSeq) = self::connectedSession();
		$server->clearThreadToMain();
		$payload = "\x93" . str_repeat("ABCDEFGHIJ", 70) . "Z";
		$chunks = str_split($payload, 300);
		$count = count($chunks);
		$splitID = 77;
		$seq = $nextSeq;

		self::sendRaw($manager, $socket, self::encodeDataPacket($seq++, $chunks[2],
			PacketReliability::UNRELIABLE, null, null, 0, true, $count, $splitID, 2), 19133);
		self::sendRaw($manager, $socket, self::encodeDataPacket($seq++, $chunks[0],
			PacketReliability::UNRELIABLE, null, null, 0, true, $count, $splitID, 0), 19133);
		$beforeFinal = count(self::parseEncapsulatedEvents($server->threadToMain));

		self::sendRaw($manager, $socket, self::encodeDataPacket($seq++, $chunks[1],
			PacketReliability::UNRELIABLE, null, null, 0, true, $count, $splitID, 1), 19133);
		$parsed = self::parseEncapsulatedEvents($server->threadToMain);
		$reassembleOk = $beforeFinal === 0 && count($parsed) === 1 && $parsed[0]["packet"]->buffer === $payload;
		$out[] = ["raklib_inbound_split_reassembly", $reassembleOk,
			"out-of-order split pieces reassemble and route once"];

		$server->clearThreadToMain();
		self::sendRaw($manager, $socket, self::encodeDataPacket($seq++, "\x93A",
			PacketReliability::UNRELIABLE, null, null, 0, true, 3, 78, 0), 19133);
		self::sendRaw($manager, $socket, self::encodeDataPacket($seq++, "\x93B",
			PacketReliability::UNRELIABLE, null, null, 0, true, 2, 78, 1), 19133);
		$groups = self::getPrivate($session, Session::class, "splitPackets");
		$mismatchOk = count($groups) === 0 && count(self::parseEncapsulatedEvents($server->threadToMain)) === 0;
		$out[] = ["raklib_split_count_mismatch_dropped", $mismatchOk,
			"split group with inconsistent splitCount is discarded"];
		return $out;
	}

	private static function testRakLibAckNack() : array{
		$out = [];
		list($socket, $server, $manager, $session, $sessionId, $nextSeq) = self::connectedSession();
		$socket->responses = [];
		$server->clearThreadToMain();

		$enc = new EncapsulatedPacket();
		$enc->reliability = PacketReliability::RELIABLE;
		$enc->buffer = "\x93ACKTEST";
		$enc->identifierACK = 77;
		$session->addEncapsulatedToQueue($enc, RakLib::PRIORITY_NORMAL | RakLib::FLAG_NEED_ACK);
		$session->sendQueue();

		$ackOk = false;
		if(isset($socket->responses[0])){
			$raw = $socket->responses[0][0];
			if(ord($raw[0]) === DATA_PACKET_4::$ID){
				$data = self::decodeDataPacket($raw);
				$sentSeq = $data->seqNumber;
				$recovery = self::getPrivate($session, Session::class, "recoveryQueue");
				$needAck = self::getPrivate($session, Session::class, "needACK");
				$queued = isset($recovery[$sentSeq]) && isset($needAck[77]) && count($needAck[77]) === 1;

				$ack = new ACK();
				$ack->packets = [$sentSeq];
				$ack->encode();
				self::sendRaw($manager, $socket, $ack->buffer, 19133);

				$recoveryAfter = self::getPrivate($session, Session::class, "recoveryQueue");
				$removed = !isset($recoveryAfter[$sentSeq]);
				$session->update(microtime(true));

				$notify = self::findEventByType($server->threadToMain, RakLib::PACKET_ACK_NOTIFICATION);
				$notifyOk = false;
				if($notify !== null){
					$info = self::parseAckNotificationEvent($notify);
					$notifyOk = $info["identifier"] === "127.0.0.1:19133" && $info["ack"] === 77;
				}
				$ackOk = $queued && $removed && $notifyOk;
			}
		}
		$out[] = ["raklib_ack_clears_recovery", $ackOk,
			"ACK removes recovery entry and emits ACK notification for FLAG_NEED_ACK"];

		$enc2 = new EncapsulatedPacket();
		$enc2->reliability = PacketReliability::RELIABLE;
		$enc2->buffer = "\x93NACKTEST";
		$enc2->identifierACK = 0;
		$socket->responses = [];
		$session->addEncapsulatedToQueue($enc2, RakLib::PRIORITY_NORMAL);
		$session->sendQueue();

		$nackOk = false;
		$giveupOk = false;
		if(isset($socket->responses[0])){
			$firstData = self::decodeDataPacket($socket->responses[0][0]);
			$retrySeq = $firstData->seqNumber;

			// raklib DataPacket 动态属性（retryCount/pendingRetransmit）在 PHP 8.2+ 会触发弃用提示，仅本段抑制。
			$previousLevel = error_reporting();
			error_reporting($previousLevel & ~E_DEPRECATED);
			try{
				$nack = new NACK();
				$nack->packets = [$retrySeq];
				$nack->encode();
				self::sendRaw($manager, $socket, $nack->buffer, 19133);

				$recovery = self::getPrivate($session, Session::class, "recoveryQueue");
				$pending = isset($recovery[$retrySeq]) && !empty($recovery[$retrySeq]->pendingRetransmit)
					&& ($recovery[$retrySeq]->retryCount ?? 0) === 1;
				$session->update(microtime(true));

				$retransmitted = false;
				if(count($socket->responses) >= 2){
					$secondRaw = $socket->responses[1][0];
					if(ord($secondRaw[0]) >= 0x80 and ord($secondRaw[0]) <= 0x8f){
						$secondData = self::decodeDataPacket($secondRaw);
						if($secondData->seqNumber === $retrySeq && count($secondData->packets) === 1
							&& $secondData->packets[0] instanceof EncapsulatedPacket
							&& $secondData->packets[0]->buffer === "\x93NACKTEST"){
							$retransmitted = true;
						}
					}
				}
				$nackOk = $pending && $retransmitted;

				for($attempt = 2; $attempt <= 6; ++$attempt){
					$nack = new NACK();
					$nack->packets = [$retrySeq];
					$nack->encode();
					self::sendRaw($manager, $socket, $nack->buffer, 19133);
					$session->update(microtime(true));
				}
				$recoveryEnd = self::getPrivate($session, Session::class, "recoveryQueue");
				$giveupOk = !isset($recoveryEnd[$retrySeq]) && count($socket->responses) === 6;
			}finally{
				error_reporting($previousLevel);
			}
		}
		$out[] = ["raklib_nack_retransmits", $nackOk, "NACK re-sends the same seq/payload on next update"];
		$out[] = ["raklib_nack_give_up", $giveupOk, "recovery entry dropped after retry limit with no further sends"];
		return $out;
	}

	private static function testRakLibSequenceEdges() : array{
		$out = [];
		list($socket, $server, $manager, $session, $sessionId, $nextSeq) = self::connectedSession();
		$server->clearThreadToMain();

		self::sendRaw($manager, $socket, self::encodeDataPacket($nextSeq, "\x93FIRST",
			PacketReliability::RELIABLE_ORDERED, 0, 0, 0), 19133);
		$firstEvents = self::parseEncapsulatedEvents($server->threadToMain);

		self::sendRaw($manager, $socket, self::encodeDataPacket($nextSeq, "\x93DUP",
			PacketReliability::RELIABLE_ORDERED, 1, 1, 0), 19133);
		$dupEvents = self::parseEncapsulatedEvents($server->threadToMain);
		$duplicateOk = count($firstEvents) === 1 && count($dupEvents) === 1
			&& $dupEvents[0]["packet"]->buffer === "\x93FIRST";
		$out[] = ["raklib_duplicate_seq_ignored", $duplicateOk, "duplicate DATA seqNumber ignored without delivery"];

		self::sendRaw($manager, $socket, self::encodeDataPacket($nextSeq + 2, "\x93SECOND",
			PacketReliability::RELIABLE_ORDERED, 1, 1, 0), 19133);
		$gapEvents = self::parseEncapsulatedEvents($server->threadToMain);

		$socket->responses = [];
		$session->update(microtime(true));
		$nackOk = false;
		$ackOk = false;
		foreach($socket->responses as $response){
			$raw = $response[0];
			if(ord($raw[0]) === NACK::$ID){
				$nack = new NACK();
				$nack->buffer = $raw;
				$nack->decode();
				$nackOk = in_array($nextSeq + 1, $nack->packets, true);
			}elseif(ord($raw[0]) === ACK::$ID){
				$ack = new ACK();
				$ack->buffer = $raw;
				$ack->decode();
				$ackOk = in_array($nextSeq, $ack->packets, true) && in_array($nextSeq + 2, $ack->packets, true);
			}
		}
		$gapOk = $nackOk && $ackOk && count($gapEvents) === 2 && $gapEvents[1]["packet"]->buffer === "\x93SECOND";
		$out[] = ["raklib_sequence_gap_nack", $gapOk, "seq gap creates NACK for missing seq and ACKs received seqs"];

		$server->clearThreadToMain();
		$lastSeq = $nextSeq + 2;
		$jumpSeq = $lastSeq + (Session::$WINDOW_SIZE >> 1) + 1;
		self::sendRaw($manager, $socket, self::encodeDataPacket($jumpSeq, "\x93JUMP",
			PacketReliability::RELIABLE_ORDERED, 2, 2, 0), 19133);

		$sessions = self::getPrivate($manager, SessionManager::class, "sessions");
		$closeEvent = self::findEventByType($server->threadToMain, RakLib::PACKET_CLOSE_SESSION);
		$jumpOk = false;
		if($closeEvent !== null){
			$info = self::parseCloseSessionEvent($closeEvent);
			$jumpOk = count($sessions) === 0 && $info["identifier"] === "127.0.0.1:19133"
				&& $info["reason"] === "abnormal sequence jump"
				&& count(self::parseEncapsulatedEvents($server->threadToMain)) === 0;
		}
		$out[] = ["raklib_abnormal_sequence_jump_disconnects", $jumpOk,
			"abnormal seq jump removes Session and streams PACKET_CLOSE_SESSION"];
		return $out;
	}

	private static function testNetworkPacketPool() : array{
		$out = [];
		$network = self::newNetwork();

		$coreA = $network->getPacket(Info::TEXT_PACKET, 70);
		$coreB = $network->getPacket(Info::TEXT_PACKET, 70);
		$cloneOk = $coreA instanceof TextPacket && $coreB instanceof TextPacket && $coreA !== $coreB;
		if($coreA instanceof TextPacket){
			$coreA->message = "mutated";
			$fresh = $network->getPacket(Info::TEXT_PACKET, 70);
			$cloneOk = $cloneOk && $fresh instanceof TextPacket && $fresh !== $coreA && $fresh->message === null;
		}
		$out[] = ["network_packet_pool_clones", $cloneOk, "getPacket returns fresh cloned packet instances"];

		$v84 = $network->getPacket(InfoV84::TEXT_PACKET, 84);
		$v84b = $network->getPacket(InfoV84::TEXT_PACKET, 84);
		$v11 = $network->getPacket(InfoV11::TEXT_PACKET, 27);
		$v11b = $network->getPacket(InfoV11::TEXT_PACKET, 27);
		$v11Batch = $network->getPacket(InfoV11::BATCH_PACKET, -1);
		$coreBatch = $network->getPacket(Info::BATCH_PACKET, 70);
		$unknownCore = $network->getPacket(0xff, 70);
		$unknownV11 = $network->getPacket(0x01, 27);
		$familiesOk = $v84 instanceof TextPacketV84 && $v84 !== $v84b
			&& $v11 instanceof TextPacketV11 && $v11 !== $v11b
			&& $v11Batch instanceof BatchPacketV11 && $coreBatch instanceof BatchPacket
			&& $unknownCore === null && $unknownV11 === null;
		$out[] = ["network_packet_pool_families", $familiesOk,
			"core/v84/v11 packet IDs resolve and unknown IDs return null"];
		return $out;
	}

	private static function testNetworkCoreBatch() : array{
		$out = [];
		$network = self::newNetwork();
		$player = self::newPlayer(70);

		$text = new TextPacket();
		$text->type = TextPacket::TYPE_CHAT;
		$text->source = "CorePlayer";
		$text->message = "hello core";
		$text->encode();
		$raw = pack("N", strlen($text->getBuffer())) . $text->getBuffer();
		$batch = new BatchPacket();
		$batch->payload = BatchCodec::compress($raw);
		$network->processBatch($batch, $player);

		$coreOk = count($player->captured) === 1 && $player->captured[0] instanceof TextPacket
			&& $player->captured[0]->type === TextPacket::TYPE_CHAT
			&& $player->captured[0]->source === "CorePlayer"
			&& $player->captured[0]->message === "hello core";
		$out[] = ["network_core_batch_dispatch", $coreOk,
			"framed+zlib BatchPacket decodes core TextPacket and dispatches"];

		$first = new TextPacket();
		$first->type = TextPacket::TYPE_CHAT;
		$first->source = "CorePlayer";
		$first->message = "frame one";
		$first->encode();
		$second = new TextPacket();
		$second->type = TextPacket::TYPE_RAW;
		$second->message = "frame two";
		$second->encode();
		$multiRaw = pack("N", strlen($first->getBuffer())) . $first->getBuffer()
			. pack("N", strlen($second->getBuffer())) . $second->getBuffer();
		$multiBatch = new BatchPacket();
		$multiBatch->payload = BatchCodec::compress($multiRaw);
		$multiPlayer = self::newPlayer(70);
		$network->processBatch($multiBatch, $multiPlayer);
		$multiOk = count($multiPlayer->captured) === 2
			&& $multiPlayer->captured[0] instanceof TextPacket && $multiPlayer->captured[0]->message === "frame one"
			&& $multiPlayer->captured[1] instanceof TextPacket && $multiPlayer->captured[1]->message === "frame two";
		$out[] = ["network_core_batch_multiframe", $multiOk,
			"multiple framed packets in one batch dispatch in order"];
		return $out;
	}

	private static function testNetworkV84Batch() : array{
		$network = self::newNetwork();
		$player = self::newPlayer(84);

		$v84 = new TextPacketV84();
		$v84->type = TextPacketV84::TYPE_CHAT;
		$v84->source = "V84Player";
		$v84->message = "hello v84";
		$v84->encode();
		$frame = chr(0xfe) . $v84->getBuffer();
		$raw = pack("N", strlen($frame)) . $frame;
		$batch = new BatchPacket();
		$batch->payload = BatchCodec::compress($raw);
		$network->processBatch($batch, $player);

		$ok = count($player->captured) === 1 && $player->captured[0] instanceof TextPacket
			&& !$player->captured[0] instanceof TextPacketV84
			&& $player->captured[0]->type === TextPacket::TYPE_CHAT
			&& $player->captured[0]->source === "V84Player"
			&& $player->captured[0]->message === "hello v84";
		return [["network_v84_frame_translated", $ok,
			"0xfe + v84 packet ID decoded and translated to core TextPacket"]];
	}

	private static function testNetworkV11Batch() : array{
		$network = self::newNetwork();
		$player = self::newPlayer(27);

		$first = new TextPacketV11();
		$first->type = TextPacketV11::TYPE_CHAT;
		$first->source = "V11Player";
		$first->message = "hello v11";
		$first->encode();
		$second = new TextPacketV11();
		$second->type = TextPacketV11::TYPE_CHAT;
		$second->source = "V11Player";
		$second->message = "second v11";
		$second->encode();

		$raw = $first->getBuffer() . $second->getBuffer();
		$batch = new BatchPacketV11();
		$batch->payload = BatchCodec::compress($raw);
		$network->processBatch($batch, $player);

		$ok = count($player->captured) === 2;
		if($ok){
			$ok = $player->captured[0] instanceof TextPacket
				&& $player->captured[0]->source === "V11Player"
				&& $player->captured[0]->message === "hello v11"
				&& $player->captured[1] instanceof TextPacket
				&& $player->captured[1]->source === "V11Player"
				&& $player->captured[1]->message === "second v11";
		}
		return [["network_v11_batch_translated", $ok,
			"bare v11 packets in zlib batch translated to core TextPacket in order"]];
	}

	private static function testNetworkMalformed() : array{
		$out = [];

		$network = self::newNetwork();
		$player = self::newPlayer(70);
		$batch = new BatchPacket();
		$batch->payload = "\x78\x9c\xff\xff\xff\xff\xff\xff\xff\xff";
		$network->processBatch($batch, $player);
		$buckets = self::getPrivate($network, Network::class, "batchDecompressBuckets");
		$hash = spl_object_hash($player);
		$violations = isset($buckets[$hash]) ? $buckets[$hash]["violations"] : -1;
		$out[] = ["network_invalid_compression_rejected", count($player->captured) === 0
			&& count($player->kicked) === 0 && $violations === 1,
			"corrupt compressed payload rejected and counted as decompression violation"];

		$network = self::newNetwork();
		$player = self::newPlayer(70);
		$batch = new BatchPacket();
		$batch->payload = BatchCodec::compress(pack("N", 100) . "abc");
		$network->processBatch($batch, $player);
		$out[] = ["network_malformed_framed_length_rejected", count($player->captured) === 0
			&& count(self::getPrivate($network, Network::class, "malformedPacketCounters")) === 0,
			"truncated/oversized frame length safely stops without dispatch"];

		$network = self::newNetwork();
		$player = self::newPlayer(70);
		$batch = self::framedBatch([chr(0xff) . "junk"]);
		$network->processBatch($batch, $player);
		$out[] = ["network_unknown_packet_id_rejected", count($player->captured) === 0
			&& count(self::getPrivate($network, Network::class, "malformedPacketCounters")) === 0,
			"unknown core packet ID skipped without dispatch"];

		$network = self::newNetwork();
		$player = self::newPlayer(70);
		$batch = self::framedBatch([chr(Info::BATCH_PACKET) . "nested"]);
		$network->processBatch($batch, $player);
		$counters = self::getPrivate($network, Network::class, "malformedPacketCounters");
		$hash = spl_object_hash($player);
		$count = isset($counters[$hash]) ? $counters[$hash]["count"] : -1;
		$out[] = ["network_nested_batch_rejected", count($player->captured) === 0
			&& count($player->kicked) === 0 && $count === 1,
			"BatchPacket inside BatchPacket rejected and increments malformed counter"];

		$network = self::newNetwork();
		$player = self::newPlayer(70);
		$batch = self::framedBatch([chr(Info::BATCH_PACKET) . "nested"]);
		for($i = 0; $i < Network::MALFORMED_PACKET_KICK_THRESHOLD; ++$i){
			$network->processBatch($batch, $player);
		}
		$out[] = ["network_malformed_threshold_kicks", count($player->captured) === 0
			&& count($player->kicked) === 1 && $player->kicked[0] === "malformed packets",
			"repeated malformed packets reach threshold and invoke kick"];

		$network = self::newNetwork();
		$player = self::newPlayer(27);
		$v11Batch = new BatchPacketV11();
		$v11Batch->payload = BatchCodec::compress(chr(InfoV11::BATCH_PACKET) . "nested");
		$network->processBatch($v11Batch, $player);
		$counters = self::getPrivate($network, Network::class, "malformedPacketCounters");
		$hash = spl_object_hash($player);
		$count = isset($counters[$hash]) ? $counters[$hash]["count"] : -1;
		$out[] = ["network_v11_nested_batch_rejected", count($player->captured) === 0 && $count === 1,
			"v11 BatchPacket inside BatchPacket rejected and counted"];
		return $out;
	}

	private static function testNetworkOutboundRoundtrip() : array{
		$core = new TextPacket();
		$core->type = TextPacket::TYPE_CHAT;
		$core->source = "Outbound";
		$core->message = "roundtrip payload";
		$core->encode();

		$v84Ok = false;
		$v84 = DataPacketManager::toProtocol015Packet($core);
		if($v84 instanceof TextPacketV84){
			$v84->encode();
			$decoded = new TextPacketV84();
			$decoded->setBuffer($v84->getBuffer(), 1);
			$decoded->decode();
			$v84Ok = $decoded->type === TextPacket::TYPE_CHAT
				&& $decoded->source === "Outbound" && $decoded->message === "roundtrip payload";
		}

		$v11Ok = false;
		$v11 = DataPacketManager::toProtocol011Packet($core);
		if($v11 instanceof TextPacketV11){
			$v11->encode();
			$decoded = new TextPacketV11();
			$decoded->setBuffer($v11->getBuffer(), 1);
			$decoded->decode();
			$v11Ok = $decoded->type === TextPacket::TYPE_CHAT
				&& $decoded->source === "Outbound" && $decoded->message === "roundtrip payload";
		}
		return [["network_outbound_translate_roundtrip", $v84Ok && $v11Ok,
			"core TextPacket -> v84/v11 encode/decode roundtrip preserves fields"]];
	}
}
}
