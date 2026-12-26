<?php

/*
 *
 *  ____            _        _   __  __ _                  __  __ ____
 * |  _ \ ___   ___| | _____| |_|  \/  (_)_ __   ___      |  \/  |  _ \
 * | |_) / _ \ / __| |/ / _ \ __| |\/| | | '_ \ / _ \_____| |\/| | |_) |
 * |  __/ (_) | (__|   <  __/ |_| |  | | | | | |  __/_____| |  | |  __/
 * |_|   \___/ \___|_|\_\___|\__|_|  |_|_|_| |_|\___|     |_|  |_|_|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author PocketMine Team
 * @link http://www.pocketmine.net/
 *
 *
*/

namespace pocketmine\scheduler;

use pocketmine\event\Timings;
use pocketmine\Server;

class AsyncPool{

	/** @var Server */
	private $server;

	protected $size;

	/** @var AsyncTask[] */
	private $tasks = [];
	/** @var int[] */
	private $taskWorkers = [];

	/** @var AsyncWorker[] */
	private $workers = [];
	/** @var int[] */
	private $workerUsage = [];

	/** @var int[][] File writes waiting for collection, by destination and task ID */
	private $fileWrites = [];
	/** @var string[] */
	private $fileWriteKeys = [];
	/** @var string[] Latest finished failures, cleared only by a successful write */
	private $fileWriteErrors = [];

	public function __construct(Server $server, $size){
		$this->server = $server;
		$this->size = (int) $size;

		for($i = 0; $i < $this->size; ++$i){
			$this->workerUsage[$i] = 0;
			$this->workers[$i] = new AsyncWorker($this->server->getLogger(), $i + 1);
			$this->workers[$i]->setClassLoader($this->server->getLoader());
			$this->workers[$i]->start();
		}
	}

	public function getSize(){
		return $this->size;
	}

	public function increaseSize($newSize){
		$newSize = (int) $newSize;
		if($newSize > $this->size){
			for($i = $this->size; $i < $newSize; ++$i){
				$this->workerUsage[$i] = 0;
				$this->workers[$i] = new AsyncWorker($this->server->getLogger(), $i + 1);
				$this->workers[$i]->setClassLoader($this->server->getLoader());
				$this->workers[$i]->start();
			}
			$this->size = $newSize;
		}
	}

	public function submitTaskToWorker(AsyncTask $task, $worker){
		if(isset($this->tasks[$task->getTaskId()]) or $task->isGarbage()){
			return;
		}

		$worker = (int) $worker;
		if($worker < 0 or $worker >= $this->size){
			throw new \InvalidArgumentException("Invalid worker $worker");
		}

		$id = $task->getTaskId();
		$key = null;
		if($task instanceof FileWriteTask){
			$key = \pocketmine\utils\Utils::getFileWriteKey($task->getPath());
			if(isset($this->fileWrites[$key])){
				// FIFO on the same worker, even with an explicit worker or a pool resize.
				$worker = reset($this->fileWrites[$key]);
			}
		}
		try{
			if($this->workers[$worker]->isTerminated() or $this->workers[$worker]->isShutdown() or !$this->workers[$worker]->stack($task)){
				throw new \RuntimeException("Async worker $worker could not accept task");
			}
		}catch(\Throwable $e){
			if($key !== null){
				$this->waitForFileWrites($task->getPath());
				$this->fileWriteErrors[$key] = "queue: " . $e->getMessage();
			}
			throw $e;
		}
		$this->tasks[$id] = $task;
		$this->workerUsage[$worker]++;
		$this->taskWorkers[$id] = $worker;
		if($key !== null){
			$this->fileWrites[$key][$id] = $worker;
			$this->fileWriteKeys[$id] = $key;
		}
	}

	public function submitTask(AsyncTask $task){
		if(isset($this->tasks[$task->getTaskId()]) or $task->isGarbage()){
			return;
		}

		$selectedWorker = mt_rand(0, $this->size - 1);
		$selectedTasks = $this->workerUsage[$selectedWorker];
		for($i = 0; $i < $this->size; ++$i){
			if($this->workerUsage[$i] < $selectedTasks){
				$selectedWorker = $i;
				$selectedTasks = $this->workerUsage[$i];
			}
		}

		$this->submitTaskToWorker($task, $selectedWorker);
	}

	/** Wait only for this destination before a synchronous read/write, without plugin callbacks. */
	public function waitForFileWrites(string $path) : void{
		$key = \pocketmine\utils\Utils::getFileWriteKey($path);
		$this->waitForTasks(function() use ($key){
			return $this->fileWrites[$key] ?? [];
		});
		clearstatcache(true, $path);
	}

	public function recordFileWriteResult(string $path, ?string $error) : void{
		$key = \pocketmine\utils\Utils::getFileWriteKey($path);
		$this->setFileWriteError($key, $error);
	}

	private function setFileWriteError(string $key, ?string $error) : void{
		if($error === null){
			unset($this->fileWriteErrors[$key]);
		}else{
			$this->fileWriteErrors[$key] = $error;
		}
	}

	public function getFileWriteError(string $path) : ?string{
		return $this->fileWriteErrors[\pocketmine\utils\Utils::getFileWriteKey($path)] ?? null;
	}

	public function drainFileWrites() : array{
		$this->waitForTasks(function(){
			return $this->fileWriteKeys;
		});
		return $this->fileWriteErrors;
	}

	public function cancelNonFileTasks() : void{
		foreach($this->tasks as $task){
			if(!($task instanceof FileWriteTask)){
				$task->cancelRun();
			}
		}
	}

	public function removeTasks(){
		$this->cancelNonFileTasks();
		$this->waitForTasks(function(){
			return $this->tasks;
		});
	}

	private function waitForTasks(callable $getPending) : void{
		$warnAt = hrtime(true) + 5000000000;
		while(($pending = $getPending()) !== []){
			foreach($pending as $id => $unused){
				if(isset($this->tasks[$id])){
					$this->collectTask($id, $this->tasks[$id], false);
				}
			}
			if($getPending() === []){
				break;
			}
			if(hrtime(true) >= $warnAt){
				$this->server->getLogger()->warning("Still waiting for asynchronous tasks (including any pending file writes); workers will not be killed");
				$warnAt = hrtime(true) + 5000000000;
			}
			usleep(1000);
		}
	}

	private function collectTask(int $id, AsyncTask $task, bool $callbacks) : void{
		$key = $this->fileWriteKeys[$id] ?? null;
		if($key !== null and array_key_first($this->fileWrites[$key]) !== $id){
			// The worker can finish both tasks between two main-thread checks.
			// Publish their results in submission order, not observation order.
			return;
		}
		$worker = $this->taskWorkers[$id];
		$crashed = $task->isTerminated() || $task->isCrashed() || (!$task->isFinished() && $this->workers[$worker]->isTerminated());
		if((!$crashed and !$task->isFinished()) or $task->isRunning()){
			return;
		}
		// Detach before callbacks to allow a callback to synchronously schedule/write again.
		unset($this->tasks[$id], $this->taskWorkers[$id]);
		--$this->workerUsage[$worker];
		$logger = $this->server->getLogger();
		try{
			if($key !== null){
				unset($this->fileWriteKeys[$id], $this->fileWrites[$key][$id]);
				if($this->fileWrites[$key] === []){
					unset($this->fileWrites[$key]);
				}
				$result = $task->getWriteStatus();
				$error = $crashed ? "worker: task crashed" : ($result === "" ? null : ($result ?? "worker: write did not run"));
				$this->setFileWriteError($key, $error);
				if($error !== null){
					$logger->critical("Could not save " . $task->getPath() . ": " . $error);
				}
			}elseif($crashed){
				$logger->critical("Could not execute asynchronous task " . get_class($task) . ": Task crashed");
			}

			if($callbacks and !$crashed and !$task->hasCancelledRun()){
				try{
					$task->onCompletion($this->server);
				}catch(\Throwable $e){
					$logger->critical("Could not complete asynchronous task " . get_class($task) . ": " . $e->getMessage());
				}
			}
		}finally{
			$task->setGarbage();
			$this->workers[$worker]->collect();
			$task->cleanObject();
		}
	}

	public function collectTasks(){
		Timings::$schedulerAsyncTimer->startTiming();
		try{
			foreach($this->tasks as $id => $task){
				if(isset($this->tasks[$id]) and $this->tasks[$id] === $task){
					$this->collectTask($id, $task, true);
				}
			}
		}finally{
			Timings::$schedulerAsyncTimer->stopTiming();
		}
	}
}
