<?php

use pocketmine\network\RakLibInterface;
use raklib\protocol\OPEN_CONNECTION_REPLY_1;
use raklib\protocol\OPEN_CONNECTION_REPLY_2;
use raklib\protocol\OPEN_CONNECTION_REQUEST_1;
use raklib\protocol\OPEN_CONNECTION_REQUEST_2;
use raklib\protocol\Packet;
use raklib\protocol\UNCONNECTED_PING;
use raklib\protocol\UNCONNECTED_PONG;
use raklib\server\ServerHandler;
use raklib\server\SessionManager;
use raklib\server\UDPServerSocket;

$src = __DIR__ . "/../src/";
foreach([
	"pocketmine/network/SourceInterface", "pocketmine/network/AdvancedSourceInterface",
	"raklib/RakLib", "raklib/Binary", "raklib/server/ServerInstance", "raklib/server/ServerHandler",
	"pocketmine/network/RakLibInterface", "raklib/server/UDPServerSocket", "raklib/server/SessionManager", "raklib/server/Session",
	"raklib/protocol/Packet", "raklib/protocol/DataPacket", "raklib/protocol/DATA_PACKET_4",
	"raklib/protocol/OPEN_CONNECTION_REQUEST_1", "raklib/protocol/OPEN_CONNECTION_REQUEST_2",
	"raklib/protocol/OPEN_CONNECTION_REPLY_1", "raklib/protocol/OPEN_CONNECTION_REPLY_2",
	"raklib/protocol/UNCONNECTED_PING", "raklib/protocol/UNCONNECTED_PONG",
] as $class){
	require_once $src . $class . ".php";
}
unset($class, $src);

class AuditNetworkOfflineDatagrams extends UDPServerSocket{

	public $request;
	public $responses = [];

	public function __construct(){
	}

	public function readPacket(&$buffer, &$source, &$port){
		$buffer = $this->request;
		$source = "127.0.0.1";
		$port = 19133;
		return strlen($buffer);
	}

	public function writePacket($buffer, $dest, $port){
		$this->responses[] = [$buffer, $dest, $port];
		return strlen($buffer);
	}
}

class AuditNetworkOfflineSessionManager extends SessionManager{

	public function __construct(AuditNetworkOfflineDatagrams $socket){
		$this->socket = $socket;
		$this->ticks = 1; // Skip periodic stats on this isolated tick.
		$this->name = "Offline fixture";
		$this->packetPool = [
			OPEN_CONNECTION_REQUEST_1::$ID => new OPEN_CONNECTION_REQUEST_1(),
			OPEN_CONNECTION_REQUEST_2::$ID => new OPEN_CONNECTION_REQUEST_2(),
		];
	}

	public function getID(){
		return 123;
	}

	public function getPort(){
		return 19132;
	}
}

class AuditNetworkOfflineBlockHandler extends ServerHandler{

	public $blocks = [];

	public function __construct(){
	}

	public function blockAddress($address, $timeout){
		$this->blocks[] = [$address, $timeout];
	}
}

class AuditNetworkRakLibTest{

	public static function run() : array{
		$socket = new AuditNetworkOfflineDatagrams();
		$manager = new AuditNetworkOfflineSessionManager($socket);
		$ping = new UNCONNECTED_PING();
		$ping->pingID = 456;
		$first = new OPEN_CONNECTION_REQUEST_1();
		$first->mtuSize = 1200;
		$second = new OPEN_CONNECTION_REQUEST_2();
		$second->clientID = 789;
		$second->serverAddress = "127.0.0.1";
		$second->serverPort = 19132;
		$second->mtuSize = 1200;
		$type = new ReflectionClass(SessionManager::class);
		$receive = $type->getMethod("receivePacket");
		$receive->setAccessible(true);
		$tick = $type->getMethod("tick");
		$tick->setAccessible(true);
		$send = function(Packet $packet) use ($socket, $manager, $receive){
			$packet->encode();
			$socket->request = $packet->buffer;
			$receive->invoke($manager);
		};

		$budget = $type->getProperty("discoveryRemaining");
		$budget->setAccessible(true);
		$budget->setValue($manager, 1);
		$send($ping);
		$send($ping);
		$bounded = count($socket->responses) === 1;

		$handshakes = $type->getProperty("handshakeRemaining");
		$handshakes->setAccessible(true);
		$handshakes->setValue($manager, 1);
		$send($first);
		$send($second);
		$separate = count($socket->responses) === 2;
		$tick->invoke($manager);
		$send($second); // A legitimate retry completes the opening sequence after refill.
		$send($ping);
		$discovery = new UNCONNECTED_PONG();
		$reply1 = new OPEN_CONNECTION_REPLY_1();
		$reply2 = new OPEN_CONNECTION_REPLY_2();
		$accepted = count($socket->responses) === 4;
		if($accepted){
			foreach([$discovery, $reply1, $reply2] as $index => $response){
				[$response->buffer, $dest, $port] = $socket->responses[$index];
				$accepted = $accepted && ord($response->buffer[0]) === $response::$ID && $dest === "127.0.0.1" && $port === 19133;
				$response->decode();
			}
			$accepted = $accepted && $discovery->pingID === 456 && $discovery->serverName === "Offline fixture"
				&& $reply1->mtuSize === 1200 && $reply2->mtuSize === 1200 && $reply2->clientPort === 19133
				&& $socket->responses[3] === $socket->responses[0];
		}

		$interfaceType = new ReflectionClass(RakLibInterface::class);
		$interface = $interfaceType->newInstanceWithoutConstructor();
		$handler = new AuditNetworkOfflineBlockHandler();
		$property = $interfaceType->getProperty("interface");
		$property->setAccessible(true);
		$property->setValue($interface, $handler);
		$interface->blockAddress("192.0.2.1", 30);
		return [
			["discovery_budget", $bounded, "second discovery request waits for the next tick"],
			["independent_open_budget", $separate, "discovery exhaustion does not consume opening allowance"],
			["legacy_discovery_and_opening", $accepted, "normal discovery and both opening replies retain wire fields across a retry"],
			["raklib_block_forwarding", $handler->blocks === [["192.0.2.1", 30]], "core block still delegates its address and timeout without OS integration"],
		];
	}
}
