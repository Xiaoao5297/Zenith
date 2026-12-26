<?php

/*
 *  _  __   __
 * | |/ /__| |_ _  _ _ _  _ ___
 * | ' </ -_)  _| || | ' \/ -_)
 * |_|\_\___|\__|\_,_|_||_\___|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 *
 * @author Xiaoao
 * @link https://github.com/Xiaoao5297/Zenith
 */

namespace zenith\generatortiming;

/**
 * 主线程 JSONL 报告写入器。
 *
 * 只做三件事：把记录攒到 batch-size、以紧凑 JSONL 追加、达到字节上限时轮转。
 * 所有文件错误都通过一次性的 error handler 上报，不向调用方抛异常，避免诊断
 * 代码影响区块生成。该类不依赖 PocketMine，可在离线测试里注入输出目录使用。
 */
class ReportWriter{

	const FILE_NAME = "generator_timing.jsonl";
	const DEFAULT_BATCH_SIZE = 32;
	const DEFAULT_MAX_BYTES = 10485760;
	const DEFAULT_MAX_BACKUPS = 3;

	/** @var string */
	private $dir;
	/** @var string */
	private $file;
	/** @var int */
	private $batchSize;
	/** @var int */
	private $maxBytes;
	/** @var int */
	private $maxBackups;

	/** @var callable|null */
	private $errorHandler;
	/** @var array */
	private $pending = [];
	/** @var string|null */
	private $lastError = null;
	/** @var bool */
	private $errorReported = false;

	/**
	 * @param string        $outputDir
	 * @param int           $batchSize
	 * @param int           $maxBytes
	 * @param int           $maxBackups
	 * @param callable|null $errorHandler 只在第一次 I/O 失败时调用一次
	 */
	public function __construct($outputDir, $batchSize = self::DEFAULT_BATCH_SIZE, $maxBytes = self::DEFAULT_MAX_BYTES, $maxBackups = self::DEFAULT_MAX_BACKUPS, callable $errorHandler = null){
		$this->dir = rtrim((string) $outputDir, "/\\");
		$this->file = $this->dir . DIRECTORY_SEPARATOR . self::FILE_NAME;
		$this->batchSize = max(1, (int) $batchSize);
		$this->maxBytes = max(1, (int) $maxBytes);
		$this->maxBackups = max(0, (int) $maxBackups);
		$this->errorHandler = $errorHandler;
	}

	/**
	 * 追加一条记录；达到 batch-size 时立即刷新。
	 *
	 * @param array $record
	 */
	public function addRecord(array $record){
		$this->pending[] = $record;
		if(count($this->pending) >= $this->batchSize){
			$this->flush();
		}
	}

	/**
	 * 写出当前缓冲。失败时丢弃缓冲并返回 false，不会抛异常。
	 *
	 * @return bool
	 */
	public function flush(){
		$records = $this->pending;
		// 先清空缓冲：无论下面成功还是失败，内存占用都不会超过 batch-size。
		$this->pending = [];
		if(count($records) === 0){
			return $this->lastError === null;
		}

		$lines = [];
		foreach($records as $record){
			$line = @json_encode($record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
			if($line === false){
				$this->fail("无法编码 generator timing 记录：" . json_last_error_msg());
				continue;
			}
			$lines[] = $line . "\n";
		}
		if(count($lines) === 0){
			return false;
		}
		$payload = implode("", $lines);

		if(!$this->ensureDirectory()){
			$this->fail("无法创建报告目录：" . $this->dir);
			return false;
		}

		$this->rotateIfNeeded(strlen($payload));

		$handle = @fopen($this->file, "ab");
		if($handle === false){
			$this->fail("无法打开报告文件：" . $this->file);
			return false;
		}

		$written = @fwrite($handle, $payload);
		@fflush($handle);
		@fclose($handle);

		if($written === false or $written < strlen($payload)){
			$this->fail("报告文件写入不完整：" . $this->file);
			return false;
		}

		return true;
	}

	/**
	 * @return string
	 */
	public function getFilePath(){
		return $this->file;
	}

	/**
	 * @return int
	 */
	public function getPendingCount(){
		return count($this->pending);
	}

	/**
	 * @return string|null
	 */
	public function getLastError(){
		return $this->lastError;
	}

	/**
	 * @return bool
	 */
	private function ensureDirectory(){
		if(is_dir($this->dir)){
			return true;
		}

		@mkdir($this->dir, 0777, true);
		return is_dir($this->dir);
	}

	/**
	 * 写入前检查大小；超限时把当前文件依次移到 .1/.2/...，并只保留 maxBackups 个。
	 *
	 * @param int $incomingBytes
	 */
	private function rotateIfNeeded($incomingBytes){
		clearstatcache(true, $this->file);
		if(!is_file($this->file)){
			return;
		}
		$size = @filesize($this->file);
		if($size === false or $size <= 0 or $size + $incomingBytes <= $this->maxBytes){
			return;
		}

		for($i = $this->maxBackups; $i >= 1; --$i){
			$path = $this->file . "." . $i;
			if($i === $this->maxBackups){
				if(file_exists($path)){
					@unlink($path);
				}
			}elseif(file_exists($path)){
				@rename($path, $this->file . "." . ($i + 1));
			}
		}

		if($this->maxBackups >= 1){
			if(!@rename($this->file, $this->file . ".1")){
				$this->fail("无法轮转报告文件：" . $this->file);
				// 退而求其次清空当前文件，避免无上限增长。
				@unlink($this->file);
			}
		}else{
			@unlink($this->file);
		}
	}

	/**
	 * 记录并（至多一次）上报错误。
	 *
	 * @param string $message
	 */
	private function fail($message){
		$this->lastError = $message;
		if($this->errorReported){
			return;
		}
		$this->errorReported = true;
		if($this->errorHandler === null){
			return;
		}

		try{
			call_user_func($this->errorHandler, $message);
		}catch(\Throwable $e){
			// 错误处理本身也不能影响区块任务。
		}
	}

}
