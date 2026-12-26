<?php

/***
 *  _____                _  __   __
 * /__  /  ___   ____   (_)/ /_ / /_
 *   / /  / _ \ / __ \ / // __// __ \
 *  / /__/  __// / / // // /_ / / / /
 * /____/\___//_/ /_//_/ \__//_/ /_/
 *
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author Xiaoao
 * @link https://github.com/Xiaoao5297/Zenith
 *
 *
*/

use pocketmine\scheduler\AsyncTask;
use pocketmine\ThreadManager;
use pocketmine\Worker;

require_once \dirname(__DIR__) . "/src/spl/ThreadCompat.php";
require_once \dirname(__DIR__) . "/src/spl/ClassLoader.php";
require_once \dirname(__DIR__) . "/src/spl/BaseClassLoader.php";
require_once \dirname(__DIR__) . "/src/pocketmine/Thread.php";
require_once \dirname(__DIR__) . "/src/pocketmine/ThreadManager.php";
require_once \dirname(__DIR__) . "/src/pocketmine/Worker.php";
require_once \dirname(__DIR__) . "/src/pocketmine/scheduler/AsyncTask.php";

/**
 * 线程兼容层离线测试：验证 pthreads 与 pmmpthread 下共享队列、Worker 与 AsyncTask 行为一致。
 */
class ThreadCompatTest{

	public static function run() : array{
		return \array_merge(self::testQueue(), self::testWorkerTask());
	}

	private static function testQueue() : array{
		$queue = new ThreadQueue();
		$queue[] = "first";
		$queue[] = "second";
		$queue["named"] = "value";
		$seen = [];
		foreach($queue->toArray() as $key => $value){
			$seen[$key] = $value;
		}
		$shifted = $queue->shift();
		unset($queue["named"]);
		$queue[] = "third";

		return [
			["queue_constants", defined("PTHREADS_INHERIT_ALL") && defined("PTHREADS_INHERIT_NONE"), "版本兼容常量已定义"],
			["queue_append_and_count", $seen === [0 => "first", 1 => "second", "named" => "value"] && count($queue) === 2, "追加、键值访问与 foreach 保持一致"],
			["queue_shift_and_unset", $shifted === "first" && $queue->count() === 2 && $queue->shift() === "second" && $queue->shift() === "third", "shift 与 unset 后剩余元素顺序不变"],
			["queue_is_threaded", $queue instanceof \Threaded, "ThreadQueue 仍兼容旧的 Threaded 类型提示"],
		];
	}

	private static function testWorkerTask() : array{
		if(!extension_loaded("pthreads") and !extension_loaded("pmmpthread")){
			return [["worker_task", true, "not exercised: PHP runtime lacks a threading extension"]];
		}

		$previousManager = ThreadManager::getInstance();
		ThreadManager::init();
		$worker = null;
		try{
			$worker = new ThreadCompatTestWorker();
			$worker->setClassLoader(new BaseClassLoader());
			$started = $worker->start(PTHREADS_INHERIT_ALL);
			$task = new ThreadCompatTestTask();
			$stacked = $started ? $worker->stack($task) : false;

			$deadline = microtime(true) + 5;
			while($started and !$task->isFinished() and microtime(true) < $deadline){
				usleep(10000);
			}
			$ran = $task->isFinished() && $task->ran === true;
			$result = $ran ? $task->getResult() : null;

			if($ran){
				$task->setGarbage();
				$worker->collect();
				$task->cleanObject();
			}

			$cleaned = $task->getResult() === null && !$task->hasResult() && $task->isGarbage();
			$worker->quit();
			$retired = !$worker->isRunning() and !$worker->isStarted() || $worker->isJoined();

			return [
				["worker_start_stack", $started and $stacked !== false, "Worker 启动并接收 AsyncTask"],
				["worker_task_result", $ran and $result === "done", "AsyncTask 在 worker 中执行并回传结果"],
				["worker_task_cleanup", $cleaned, "回收后结果清空且标记为垃圾"],
				["worker_quit", $retired && ThreadManager::getInstance()->getAll() === [], "quit 后线程退出并从 ThreadManager 移除"],
			];
		}finally{
			if($worker !== null){
				if($worker->isStarted() and !$worker->isShutdown()){
					$worker->shutdown();
				}
				ThreadManager::getInstance()->remove($worker);
			}
			$property = new ReflectionProperty(ThreadManager::class, "instance");
			$property->setAccessible(true);
			$property->setValue(null, $previousManager);
		}
	}
}

class ThreadCompatTestWorker extends Worker{
	public function run() : void{
	}
}

class ThreadCompatTestTask extends AsyncTask{
	public $ran = false;

	public function onRun(){
		$this->ran = true;
		$this->setResult("done");
	}
}
