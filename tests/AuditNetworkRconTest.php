<?php

use pocketmine\network\Network;
use pocketmine\network\rcon\RCON;
use pocketmine\network\rcon\RCONConnection;
use pocketmine\network\rcon\RCONInstance;
use pocketmine\Server;
use pocketmine\ThreadManager;

require_once __DIR__ . "/../src/spl/ClassLoader.php";
require_once __DIR__ . "/../src/spl/BaseClassLoader.php";
require_once __DIR__ . "/../src/pocketmine/Thread.php";
require_once __DIR__ . "/../src/pocketmine/ThreadManager.php";
require_once __DIR__ . "/../src/pocketmine/Server.php";
require_once __DIR__ . "/../src/pocketmine/utils/Utils.php";
require_once __DIR__ . "/../src/pocketmine/utils/Binary.php";
require_once __DIR__ . "/../src/pocketmine/network/compat/BatchCodec.php";
require_once __DIR__ . "/../src/pocketmine/network/Network.php";
require_once __DIR__ . "/../src/pocketmine/network/rcon/RCON.php";
require_once __DIR__ . "/../src/pocketmine/network/rcon/RCONConnection.php";
require_once __DIR__ . "/../src/pocketmine/network/rcon/RCONInstance.php";

class AuditNetworkRconOfflineWorker extends RCONInstance{

	public $retired = false;
	public $terminated;
	public $exitedWithFailure = false;
	private $startSuccessfully;

	public function __construct(bool $terminated, bool $startSuccessfully = true){
		$this->terminated = $terminated;
		$this->startSuccessfully = $startSuccessfully;
	}

	public function start(int $options = PTHREADS_INHERIT_ALL) : bool{
		if(!$this->startSuccessfully){
			// Simulate Thread::start() registering before its native start fails.
			ThreadManager::getInstance()->add($this);
		}
		return $this->startSuccessfully;
	}

	public function isReady() : bool{
		return true;
	}

	public function isTerminated() : bool{
		return $this->terminated;
	}

	public function hasExited() : bool{
		return $this->exitedWithFailure;
	}

	public function getFailureReason() : ?string{
		return $this->exitedWithFailure ? "fixture worker initialization failed" : null;
	}

	public function quit(){
		$this->retired = true;
	}
}

class AuditNetworkRconOfflineController extends RCON{

	public $replacement;
	public $attempts = 0;
	public $startSuccessfully = true;

	protected function createWorker() : RCONInstance{
		++$this->attempts;
		return $this->replacement = new AuditNetworkRconOfflineWorker(false, $this->startSuccessfully);
	}
}

/** Execute the real worker entry in a clean pthreads context, without opening a listener. */
class AuditNetworkRconBootstrapWorker extends RCONInstance{

	public $dependenciesAbsent = false;
	public $frameRoundTrip = false;

	public function run() : void{
		$this->dependenciesAbsent = !class_exists(RCONConnection::class, false)
			&& !class_exists(\pocketmine\utils\Binary::class, false) && !class_exists(RCON::class, false)
			&& empty(spl_autoload_functions());
		parent::run();
		if(!$this->isReady() or !socket_create_pair(AF_UNIX, SOCK_STREAM, 0, $sockets)){
			return;
		}
		[$peer, $socket] = $sockets;
		socket_set_nonblock($peer);
		socket_set_nonblock($socket);
		$client = new RCONConnection($socket);
		try{
			$this->frameRoundTrip = RCON::PROTOCOL_VERSION === 3
				&& $client->queuePacket(42, 0, "Ready", 0.0) && $client->flush(0.0) === true
				&& socket_read($peer, 64) === pack("VVV", 15, 42, 0) . "Ready\x00\x00";
		}finally{
			$client->close();
			socket_close($peer);
		}
	}
}

class AuditNetworkRconTest{

	public static function run() : array{
		if(ThreadManager::getInstance() === null){
			ThreadManager::init();
		}
		return array_merge(self::testFrames(), self::testThreadBootstrap(), self::testRecovery());
	}

	private static function frame(int $id, int $type, string $text) : string{
		return pack("VVV", strlen($text) + 10, $id, $type) . $text . "\x00\x00";
	}

	private static function testFrames() : array{
		if(!socket_create_pair(AF_UNIX, SOCK_STREAM, 0, $sockets)){
			return [["local_socket_pair", false, "socket_create_pair failed"]];
		}
		[$peer, $socket] = $sockets;
		socket_set_nonblock($peer);
		socket_set_nonblock($socket);
		$client = new RCONConnection($socket);
		try{
			$first = self::frame(10, 2, "list  ");
			$second = self::frame(11, 9, "3");
			socket_write($peer, substr($first, 0, 2));
			$header = $client->readPacket(1.0);
			socket_write($peer, substr($first, 2, 5));
			$body = $client->readPacket(2.0);
			socket_write($peer, substr($first, 7) . $second);
			$frame1 = $client->readPacket(3.0);
			$frame2 = $client->readPacket(3.0);
			$idle = $client->readPacket(30.0);

			// Use a small send buffer to exercise resumption of a regular long console response.
			socket_set_option($socket, SOL_SOCKET, SO_SNDBUF, 4096);
			$output = str_repeat("Console output\r\n", 4096);
			$queued = $client->queuePacket(10, 0, $output, 40.0);
			$result = $client->flush(40.0);
			$incompleteWrite = $result === null;
			$wire = "";
			for($i = 0; $i < 128; ++$i){
				while(is_string($data = @socket_read($peer, 8192)) and $data !== ""){
					$wire .= $data;
				}
				if($result !== null){
					break;
				}
				$result = $client->flush(40.0);
			}

			// A normally framed request whose sender has not finished transmitting by the deadline.
			socket_write($peer, substr($first, 0, 2));
			$pending = $client->readPacket(50.0);
			socket_write($peer, substr($first, 2, 5));
			$progress = $client->readPacket(54.0);
			$expired = $client->readPacket(55.0);

			$queuedAgain = $client->queuePacket(11, 0, "3", 60.0);
			$writeExpired = $client->flush(65.0);

			return [
				["segmented_frame", $header === null and $body === null and $frame1 === [10, 2, "list  "], "header and body split; trailing spaces preserved"],
				["coalesced_frames", $frame2 === [11, 9, "3"] and $idle === null, "following frame remains intact; an idle reader is not a partial frame"],
				["partial_write", $queued and $incompleteWrite and $result === true and $wire === self::frame(10, 0, $output), "response resumes at the exact byte offset"],
				["absolute_read_deadline", $pending === null and $progress === null and $expired === false, "progress does not reset a frame deadline"],
				["absolute_write_deadline", $queuedAgain and $writeExpired === false, "expired queued response is not sent"],
			];
		}finally{
			$client->close();
			socket_close($peer);
		}
	}

	private static function testThreadBootstrap() : array{
		$worker = new AuditNetworkRconBootstrapWorker(null, null, "");
		$worker->setClassLoader(new BaseClassLoader());
		$worker->close(); // Bootstrap runs, then the production socket loop is skipped.
		try{
			$started = $worker->start(PTHREADS_INHERIT_NONE);
			if($started){
				$worker->quit();
			}
			$pass = $started && $worker->isJoined() && $worker->dependenciesAbsent && $worker->isReady()
				&& $worker->hasExited() && $worker->frameRoundTrip && $worker->getFailureReason() === null;
			return [["worker_thread_bootstrap", $pass, $worker->getFailureReason() ?? "real pthreads entry loaded dependencies without inheritance; local socket pair only"]];
		}finally{
			ThreadManager::getInstance()->remove($worker);
		}
	}

	private static function testRecovery() : array{
		$serverType = new ReflectionClass(Server::class);
		$server = $serverType->newInstanceWithoutConstructor();
		$network = (new ReflectionClass(Network::class))->newInstanceWithoutConstructor();
		$logger = new class{
			public $warnings = [];
			public function warning($message){
				$this->warnings[] = $message;
			}
		};
		foreach(["network" => $network, "playerList" => [], "maxPlayers" => 10, "logger" => $logger] as $name => $value){
			$property = $serverType->getProperty($name);
			$property->setAccessible(true);
			$property->setValue($server, $value);
		}

		$controller = (new ReflectionClass(AuditNetworkRconOfflineController::class))->newInstanceWithoutConstructor();
		$type = new ReflectionClass(RCON::class);
		$old = new AuditNetworkRconOfflineWorker(true);
		foreach(["server" => $server, "threads" => 1, "workers" => [$old]] as $name => $value){
			$property = $type->getProperty($name);
			$property->setAccessible(true);
			$property->setValue($controller, $value);
		}
		$controller->check();
		$replacement = $controller->replacement;
		$controller->check();
		$status = unserialize($replacement->serverStatus, ["allowed_classes" => false]);
		$recovered = $old->retired && $replacement === $controller->replacement && ($status["max"] ?? null) === 10;

		$replacement->exitedWithFailure = true;
		$controller->check();
		$deferred = $replacement->retired && $controller->attempts === 1
			&& strpos($logger->warnings[1] ?? "", "fixture worker initialization failed") !== false;
		$retryAt = $type->getProperty("workerRetryAt");
		$retryAt->setAccessible(true);
		$retryAt->setValue($controller, [0 => 0.0]); // Advance the retry gate without sleeping.
		$controller->startSuccessfully = false;
		$registeredBefore = count(ThreadManager::getInstance()->getAll());
		$controller->check();
		$controller->check();
		$failed = $controller->attempts === 2 && !$controller->replacement->retired
			&& count(ThreadManager::getInstance()->getAll()) === $registeredBefore
			&& count($logger->warnings) === 3 && strpos($logger->warnings[2], "Thread::start() returned false") !== false;
		$retryAt->setValue($controller, [0 => 0.0]);
		$controller->startSuccessfully = true;
		$controller->check();
		$status = unserialize($controller->replacement->serverStatus, ["allowed_classes" => false]);
		$reopened = $controller->attempts === 3 && ($status["max"] ?? null) === 10;

		return [
			["worker_recovery", $recovered, "terminated worker retired; replacement supplied with status"],
			["worker_restart_cooldown", $deferred, "rapid runtime exit diagnosed; replacement deferred"],
			["worker_start_failure", $failed, "unstarted worker deregistered without join; one warning and a deferred retry"],
			["worker_retry_after_failure", $reopened, "empty slot recovers once the retry gate opens"],
		];
	}
}
