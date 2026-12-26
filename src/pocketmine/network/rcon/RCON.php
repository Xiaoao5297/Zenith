<?php

/**
 * Implementation of the Source RCON Protocol to allow remote console commands
 * Source: https://developer.valvesoftware.com/wiki/Source_RCON_Protocol
 *
 * Implementation of the GeniRCON Protocol to allow full remote console access
 * Source: https://github.com/iTXTech/GeniRCON
 */
namespace pocketmine\network\rcon;

use pocketmine\command\RemoteConsoleCommandSender;
use pocketmine\event\server\RemoteServerCommandEvent;
use pocketmine\ThreadManager;
use pocketmine\utils\Utils;
use pocketmine\Server;

class RCON{
	const PROTOCOL_VERSION = 3;
	private const WORKER_RETRY_DELAY = 5.0;

	/** @var Server */
	private $server;
	private $socket;
	private $password;
	private $threads = 0;
	/** @var RCONInstance[] */
	private $workers = [];
	/** @var float[] Earliest retry time per slot, in monotonic seconds. */
	private $workerRetryAt = [];
	private $clientsPerThread;

	public function __construct(Server $server, $password, $port = 19132, $interface = "0.0.0.0", $threads = 1, $clientsPerThread = 50){
		$this->server = $server;
		$this->workers = [];
		$this->password = (string) $password;
		if($this->password === ""){
			$this->server->getLogger()->critical("RCON can't be started: Empty password");
			$this->threads = 0;
			return;
		}
		$this->server->getLogger()->info("Starting remote control listener");
		$this->threads = (int) max(1, $threads);
		$this->clientsPerThread = (int) max(1, $clientsPerThread);
		$this->socket = socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
		if($this->socket === false or !socket_bind($this->socket, $interface, (int) $port) or !socket_listen($this->socket)){
			$this->server->getLogger()->critical("RCON can't be started: " . socket_strerror(socket_last_error()));
			if(is_resource($this->socket)){
				socket_close($this->socket);
			}
			$this->threads = 0;
			return;
		}
		// Multiple workers share this listener; readiness does not guarantee accept will succeed.
		if(!socket_set_nonblock($this->socket)){
			$this->server->getLogger()->critical("RCON can't be started: " . socket_strerror(socket_last_error($this->socket)));
			socket_close($this->socket);
			$this->threads = 0;
			return;
		}

		for($n = 0; $n < $this->threads; ++$n){
			$this->startWorker($n, self::now());
		}
		if($this->workers === []){
			$this->server->getLogger()->critical("RCON can't be started: no worker started; closing the listener");
			$this->stop();
			return;
		}
		socket_getsockname($this->socket, $addr, $port);
		$this->server->getLogger()->info("RCON listening on $addr:$port (" . count($this->workers) . "/" . $this->threads . " workers started)");
	}

	protected function createWorker() : RCONInstance{
		return new RCONInstance($this->server->getLogger(), $this->socket, $this->password, $this->clientsPerThread);
	}

	private function startWorker(int $slot, float $now){
		$this->workerRetryAt[$slot] = $now + self::WORKER_RETRY_DELAY;
		$worker = null;
		try{
			$worker = $this->createWorker();
			if(@$worker->start() !== true){
				throw new \RuntimeException("Thread::start() returned false");
			}
			$this->workers[$slot] = $worker;
		}catch(\Throwable $e){
			if($worker !== null){
				if($worker->isStarted()){
					$worker->close();
					$worker->quit();
				}else{
					// Thread::start() registers first; Thread::quit() would try to join an unstarted thread.
					$manager = ThreadManager::getInstance();
					if($manager !== null){
						$manager->remove($worker);
					}
				}
			}
			$this->server->getLogger()->warning("RCON worker #" . ($slot + 1) . " failed to start: " . $e->getMessage());
		}
	}

	private static function now() : float{
		return hrtime(true) / 1000000000;
	}

	public function stop(){
		foreach($this->workers as $worker){
			$worker->close();
		}
		foreach($this->workers as $worker){
			$worker->quit();
		}
		$this->workers = [];
		$this->workerRetryAt = [];
		if(is_resource($this->socket)){
			socket_close($this->socket);
		}
		$this->threads = 0;
	}

	public function check(){
		if($this->threads === 0){
			return;
		}
		$d = Utils::getRealMemoryUsage();

		$u = Utils::getMemoryUsage(true);
		$usage = round(($u[0] / 1024) / 1024, 2) . "/" . round(($d[0] / 1024) / 1024, 2) . "/" . round(($u[1] / 1024) / 1024, 2) . "/" . round(($u[2] / 1024) / 1024, 2) . " MB @ " . Utils::getThreadCount() . " threads";
		$serverStatus = serialize([
			"online" => count($this->server->getOnlinePlayers()),
			"max" => $this->server->getMaxPlayers(),
			"upload" => round($this->server->getNetwork()->getUpload() / 1024, 2),
			"download" => round($this->server->getNetwork()->getDownload() / 1024, 2),
			"tps" => $this->server->getTicksPerSecondAverage(),
			"load" => $this->server->getTickUsageAverage(),
			"usage" => $usage
		]);
		$now = self::now();
		for($n = 0; $n < $this->threads; ++$n){
			$worker = $this->workers[$n] ?? null;
			if($worker !== null and ($worker->hasExited() or $worker->isTerminated())){
				$reason = $worker->getFailureReason() ?? ($worker->isReady() ? "thread exited" : "thread exited before initializing");
				$worker->quit();
				unset($this->workers[$n]);
				$worker = null;
				$this->server->getLogger()->warning("RCON worker #" . ($n + 1) . " stopped: " . $reason . "; scheduling replacement");
			}
			if($worker === null and $now >= ($this->workerRetryAt[$n] ?? 0)){
				$this->startWorker($n, $now);
				$worker = $this->workers[$n] ?? null;
			}
			if($worker === null or !$worker->isReady()){
				continue;
			}
			$worker->serverStatus = $serverStatus;
			if($worker->isWaiting()){
				/*
				 * Dispatch under the worker's monitor so the whole command/response
				 * handoff is atomic: the worker cannot observe a half-written state,
				 * and a stale or foreign response can never be mistaken for the
				 * answer to the pending command.
				 */
				$worker->synchronized(function(RCONInstance $thread){
					if(!$thread->isWaiting()){
						return; //Worker already timed out or finished between the two checks
					}
					if($thread->cmd !== "" and !$thread->responseReady){
						$response = new RemoteConsoleCommandSender();
						$command = $thread->cmd;

						$this->server->getPluginManager()->callEvent($ev = new RemoteServerCommandEvent($response, $command));

						if(!$ev->isCancelled()){
							$this->server->dispatchCommand($ev->getSender(), $ev->getCommand());
						}

						$thread->response = $response->getMessage();
						$thread->responseReady = true;
						$thread->notify();
					}
				}, $worker);
			}
		}
	}

}
