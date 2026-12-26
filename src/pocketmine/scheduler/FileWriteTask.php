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

use pocketmine\utils\Utils;

class FileWriteTask extends AsyncTask{

	private $path;
	private $contents;
	private $flags;
	/** @var string|null Scalar pthreads handoff: null not run, empty success, otherwise failure stage. */
	private $writeStatus = null;

	public function __construct($path, $contents, $flags = 0){
		$this->path = $path;
		$this->contents = $contents;
		$this->flags = (int) $flags;
	}

	public function onRun(){
		try{
			if(!is_string($this->contents)){
				$error = "encode: expected file contents";
			}elseif($this->flags !== 0){
				// 保留插件传入 FILE_APPEND 等标志的原有语义；核心存档均走原子替换。
				$error = @file_put_contents($this->path, $this->contents, $this->flags) === strlen($this->contents) ? null : "write: incomplete file";
			}else{
				Utils::atomicWriteFile($this->path, $this->contents, $error);
			}
			$status = $error ?? "";
		}catch(\Throwable $e){
			$status = "exception: " . $e->getMessage();
		}
		$this->writeStatus = $status;
	}

	public function getPath() : string{
		return $this->path;
	}

	public function getWriteStatus() : ?string{
		return $this->writeStatus;
	}
}
