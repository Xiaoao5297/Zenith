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
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author Xiaoao
 * @link https://github.com/Xiaoao5297/Zenith
 *
 */

/*
 * 旧 pthreads 与 pmmpthread 的兼容层。
 * 保留全局 Thread/Worker/Threaded/Volatile/Collectable 名称，使 PHP 7.3-8.0 的
 * pthreads 路径保持不变，同时让 PHP 8.1+ 的 pmmpthread 6.x 能加载原有类。
 */

if(!extension_loaded("pthreads") and class_exists("pmmp\\thread\\Thread", false)){
	if(!defined("PTHREADS_INHERIT_NONE")){
		define("PTHREADS_INHERIT_NONE", \pmmp\thread\Thread::INHERIT_NONE);
	}
	if(!defined("PTHREADS_INHERIT_INI")){
		define("PTHREADS_INHERIT_INI", \pmmp\thread\Thread::INHERIT_INI);
	}
	if(!defined("PTHREADS_INHERIT_CONSTANTS")){
		define("PTHREADS_INHERIT_CONSTANTS", \pmmp\thread\Thread::INHERIT_CONSTANTS);
	}
	if(!defined("PTHREADS_INHERIT_FUNCTIONS")){
		define("PTHREADS_INHERIT_FUNCTIONS", \pmmp\thread\Thread::INHERIT_FUNCTIONS);
	}
	if(!defined("PTHREADS_INHERIT_CLASSES")){
		define("PTHREADS_INHERIT_CLASSES", \pmmp\thread\Thread::INHERIT_CLASSES);
	}
	if(!defined("PTHREADS_INHERIT_INCLUDES")){
		define("PTHREADS_INHERIT_INCLUDES", \pmmp\thread\Thread::INHERIT_INCLUDES);
	}
	if(!defined("PTHREADS_INHERIT_COMMENTS")){
		define("PTHREADS_INHERIT_COMMENTS", \pmmp\thread\Thread::INHERIT_COMMENTS);
	}
	if(!defined("PTHREADS_INHERIT_ALL")){
		define("PTHREADS_INHERIT_ALL", \pmmp\thread\Thread::INHERIT_ALL);
	}
	if(!defined("PTHREADS_ALLOW_HEADERS")){
		define("PTHREADS_ALLOW_HEADERS", \pmmp\thread\Thread::ALLOW_HEADERS);
	}

	if(!interface_exists("Collectable", false)){
		interface Collectable{
			public function isGarbage();
		}
	}

	if(!class_exists("Threaded", false)){
		/*
		 * pmmpthread 的 Worker::stack() 只接受 Runnable，而旧 pthreads 的 AsyncTask
		 * 继承 Threaded 后可直接入队；因此把兼容 Threaded 实现为具体 Runnable。
		 */
		class Threaded extends \pmmp\thread\Runnable{
			public function run() : void{
			}
		}
	}

	if(!class_exists("Volatile", false)){
		class Volatile extends Threaded{
		}
	}

	if(!class_exists("Thread", false)){
		class Thread extends \pmmp\thread\Thread{
			public function run() : void{
			}

			public function start(int $options = PTHREADS_INHERIT_ALL) : bool{
				return parent::start($options);
			}
		}
	}

	if(!class_exists("Worker", false)){
		class Worker extends \pmmp\thread\Worker{
			public function start(int $options = PTHREADS_INHERIT_ALL) : bool{
				return parent::start($options);
			}
		}
	}
}

if(extension_loaded("pthreads")){
	if(!class_exists("ThreadQueue", false)){
		/** 旧 pthreads 环境直接使用原生 Threaded 队列语义。 */
		class ThreadQueue extends \Threaded{
			/** 返回快照数组，供跨线程遍历时避免直接依赖内部迭代器。 */
			public function toArray(){
				$items = [];
				foreach($this as $key => $value){
					$items[$key] = $value;
				}
				return $items;
			}
		}
	}
}elseif(class_exists("pmmp\\thread\\ThreadSafe", false) and !class_exists("ThreadQueue", false)){
	/**
	 * 跨线程队列：pmmpthread 环境委托给 ThreadSafeArray（它不能被继承）。
	 * 调用方使用 count/shift/[]/unset，需要遍历时调用 toArray() 取快照。
	 * 不在 ThreadSafe 子类上覆写 getIterator()：pmmpthread 子线程中自定义迭代器会触发
	 * "Invalid callback" 警告并崩溃。
	 */
	class ThreadQueue extends \Threaded implements \Countable, \ArrayAccess{

		/** @var \pmmp\thread\ThreadSafeArray */
		private $items;

		public function __construct(){
			$this->items = new \pmmp\thread\ThreadSafeArray();
		}

		public function count() : int{
			return $this->items->count();
		}

		public function offsetExists($offset) : bool{
			return isset($this->items[$offset]);
		}

		#[\ReturnTypeWillChange]
		public function offsetGet($offset){
			return $this->items[$offset];
		}

		public function offsetSet($offset, $value) : void{
			if($offset === null){
				$this->items[] = $value;
			}else{
				$this->items[$offset] = $value;
			}
		}

		public function offsetUnset($offset) : void{
			unset($this->items[$offset]);
		}

		public function toArray(){
			$items = [];
			foreach($this->items as $key => $value){
				$items[$key] = $value;
			}
			return $items;
		}

		public function shift(){
			return $this->items->shift();
		}

		public function pop(){
			return $this->items->pop();
		}
	}
}
