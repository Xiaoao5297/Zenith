<?php

namespace pocketmine\network\rcon;

use pocketmine\Thread;
use pocketmine\utils\Binary;
use pocketmine\utils\MainLogger;

require_once __DIR__ . "/../../../spl/ThreadCompat.php";

class RCONInstance extends Thread{
	private const AUTHENTICATING = 0;
	private const AUTHENTICATED = 1;
	private const CLOSE_AFTER_REPLY = -1;
	private const COMMAND_TIMEOUT = 5.0;

	public $stop;
	public $cmd;
	public $response;
	/** @var bool true once the main thread has filled $response for the pending command */
	public $responseReady;
	private $socket;
	private $password;
	private $maxClients;
	private $waiting;
	private $ready = false;
	private $exited = false;
	private $failureReason;

	/** @var MainLogger */
	private $logger;

	public $serverStatus = "a:0:{}";

	public function isWaiting(){
		return $this->waiting === true;
	}


	public function __construct($logger, $socket, $password, $maxClients = 50){
		$this->logger = $logger;
		$this->stop = false;
		$this->cmd = "";
		$this->response = "";
		$this->responseReady = false;
		$this->socket = $socket;
		$this->password = $password;
		$this->maxClients = (int) $maxClients;
	}

	public function isReady() : bool{
		return $this->ready;
	}

	public function hasExited() : bool{
		return $this->exited;
	}

	public function getFailureReason() : ?string{
		return $this->failureReason;
	}

	public function close(){
		$this->synchronized(function(){
			$this->stop = true;
			$this->notify();
		});
	}

	public function run() : void{
		// Keep client sockets and frame buffers local to their worker, not in shared thread state.
		$clients = [];
		$listener = $this->socket;
		try{
			// The parent thread's autoload registrations are not inherited by pthreads.
			if(!class_exists(RCONConnection::class, false)){
				require_once __DIR__ . "/RCONConnection.php";
			}
			if(!class_exists(Binary::class, false)){
				require_once __DIR__ . "/../../utils/Binary.php";
			}
			if(!class_exists(RCON::class, false)){
				require_once __DIR__ . "/RCON.php";
			}
			$this->ready = true;
			while(!$this->stop){
				usleep(2000);
				$r = [$listener];
				$w = null;
				$e = null;
				if(!$this->stop and socket_select($r, $w, $e, 0) === 1 and ($socket = @socket_accept($listener)) !== false){
					if(count($clients) < $this->maxClients and socket_set_nonblock($socket)){
						socket_set_option($socket, SOL_SOCKET, SO_KEEPALIVE, 1);
						$clients[] = [new RCONConnection($socket), self::AUTHENTICATING, self::now() + RCONConnection::FRAME_TIMEOUT];
					}else{
						socket_close($socket);
					}
				}
				foreach($clients as $n => [$client, $status, $authDeadline]){
					if($this->stop){
						break;
					}
					$now = self::now();
					$flushed = $client->flush($now);
					if($flushed === null){
						continue;
					}
					if($flushed === false or $status === self::CLOSE_AFTER_REPLY or ($status === self::AUTHENTICATING and $now >= $authDeadline)){
						$client->close();
						unset($clients[$n]);
						continue;
					}
					$packet = $client->readPacket($now);
					if($packet === null){
						continue;
					}
					if($packet === false or !$this->handlePacket($client, $status, $packet)){
						$client->close();
						unset($clients[$n]);
					}else{
						$clients[$n][1] = $status;
					}
				}
			}
		}catch(\Throwable $e){
			$this->failureReason = get_class($e) . ": " . $e->getMessage();
		}finally{
			foreach($clients as [$client]){
				$client->close();
			}
			$this->exited = true;
		}
	}

	private function handlePacket(RCONConnection $client, int &$status, array $packet) : bool{
		[$requestID, $packetType, $payload] = $packet;
		switch($packetType){
			case 9: // Protocol check
				if($status !== self::AUTHENTICATED){
					return false;
				}
				if($payload == RCON::PROTOCOL_VERSION){
					$this->logger->setSendMsg(true); // GeniRCON output
				}
				return $client->queuePacket($requestID, 0, (string) RCON::PROTOCOL_VERSION, self::now());
			case 4: // Logger
				if($status !== self::AUTHENTICATED){
					return false;
				}
				$res = [
					"serverStatus" => unserialize($this->serverStatus, ["allowed_classes" => false]),
					"logger" => str_replace("\n", "\r\n", trim((string) $this->logger->getMessages()))
				];
				return $client->queuePacket($requestID, 0, serialize($res), self::now());
			case 3: // Login
				if($status !== self::AUTHENTICATING){
					return false;
				}
				$status = hash_equals($this->password, $payload) ? self::AUTHENTICATED : self::CLOSE_AFTER_REPLY;
				return $client->queuePacket($status === self::AUTHENTICATED ? $requestID : -1, 2, "", self::now());
			case 2: // Command
				if($status !== self::AUTHENTICATED){
					return false;
				}
				if($payload === ""){
					return true;
				}
				// Keep the command/response handoff atomic, but perform socket I/O outside the monitor.
				$out = $this->synchronized(function() use ($payload){
					if($this->stop){
						return "";
					}
					$this->cmd = ltrim((string) $payload);
					$this->response = "";
					$this->responseReady = false;
					$this->waiting = true;
					// Bound the response wait, not main-thread command or plugin execution.
					$deadline = self::now() + self::COMMAND_TIMEOUT;
					while(!$this->responseReady and !$this->stop and ($remaining = $deadline - self::now()) > 0){
						// pthreads wait() takes microseconds; recheck the predicate after every wakeup.
						$this->wait((int) ceil($remaining * 1000000));
					}
					$this->waiting = false;
					$out = $this->responseReady ? $this->response : "Server busy, try again later";
					$this->cmd = "";
					$this->response = "";
					$this->responseReady = false;
					return $out;
				});
				return $client->queuePacket($requestID, 0, str_replace("\n", "\r\n", trim((string) $out)), self::now());
		}
		return true;
	}

	private static function now() : float{
		return hrtime(true) / 1000000000;
	}

	public function getThreadName(){
		return "RCON";
	}
}
