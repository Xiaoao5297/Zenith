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

/**
 * Generator Timing 插件报告写入器的离线测试。
 *
 * 只加载 ReportWriter，不需要 PocketMine 运行时；每个用例都在系统临时目录
 * 下自建输出目录，并验证批缓冲、显式 flush、文件轮转上限与 I/O 错误隔离。
 */

use zenith\generatortiming\ReportWriter;

require_once dirname(__DIR__) . "/tools/generator-timing-plugin/src/zenith/generatortiming/ReportWriter.php";

class GeneratorTimingPluginReportTest{

	const TMP_PREFIX = "zenith_generator_timing_test_";

	/**
	 * @return array
	 */
	public static function run() : array{
		$results = [];
		$results[] = self::testBatchFlush();
		$results[] = self::testExplicitFlush();
		$results[] = self::testRotationIsBounded();
		$results[] = self::testFilesystemErrorIsIsolated();

		return $results;
	}

	/**
	 * @return array
	 */
	private static function testBatchFlush(){
		$dir = self::makeTempDir();
		$writer = new ReportWriter($dir, 3, ReportWriter::DEFAULT_MAX_BYTES, ReportWriter::DEFAULT_MAX_BACKUPS);

		$record = [
			"session" => "2026-12-06T00:00:00+00:00",
			"taskType" => "generation",
			"levelName" => "world",
			"chunkX" => 12,
			"chunkZ" => -34,
			"stages" => [
				["chunkX" => 12, "chunkZ" => -34, "stage" => "generate", "wallMs" => 1.25, "memoryDeltaBytes" => 4096]
			]
		];

		$writer->addRecord($record);
		$writer->addRecord($record);
		$before = is_file($writer->getFilePath());
		$writer->addRecord($record);

		$lines = self::readLines($writer->getFilePath());
		$decoded = count($lines) > 0 ? json_decode($lines[0], true) : null;
		self::removeDir($dir);

		$pass = $before === false
			&& count($lines) === 3
			&& $writer->getPendingCount() === 0
			&& is_array($decoded)
			&& $decoded["taskType"] === "generation"
			&& $decoded["stages"][0]["wallMs"] === 1.25
			&& $decoded["stages"][0]["memoryDeltaBytes"] === 4096;

		return ["batchFlush", $pass, "写入 " . count($lines) . " 行，等待前文件存在=" . ($before ? "是" : "否")];
	}

	/**
	 * @return array
	 */
	private static function testExplicitFlush(){
		$dir = self::makeTempDir();
		$writer = new ReportWriter($dir, ReportWriter::DEFAULT_BATCH_SIZE);
		$writer->addRecord(["n" => 1]);
		$before = is_file($writer->getFilePath());
		$first = $writer->flush();
		$writer->flush();
		$lines = self::readLines($writer->getFilePath());
		self::removeDir($dir);

		return ["explicitFlush", $before === false && $first === true && count($lines) === 1, "flush 后 " . count($lines) . " 行"];
	}

	/**
	 * @return array
	 */
	private static function testRotationIsBounded(){
		$dir = self::makeTempDir();
		$writer = new ReportWriter($dir, 1, 20, 2);
		for($i = 1; $i <= 9; ++$i){
			$writer->addRecord(["n" => $i]);
		}

		$files = [
			$writer->getFilePath(),
			$writer->getFilePath() . ".1",
			$writer->getFilePath() . ".2"
		];
		$total = 0;
		$validJson = true;
		foreach($files as $file){
			foreach(self::readLines($file) as $line){
				++$total;
				if(json_decode($line, true) === null){
					$validJson = false;
				}
			}
		}
		$backupsExist = is_file($files[1]) && is_file($files[2]);
		$overflowExists = is_file($writer->getFilePath() . ".3");
		self::removeDir($dir);

		$pass = $backupsExist && !$overflowExists && $total < 9 && $validJson;
		return ["rotationBounded", $pass, "保留 " . $total . " 行，.1/.2=" . ($backupsExist ? "有" : "无") . "，.3=" . ($overflowExists ? "有" : "无")];
	}

	/**
	 * @return array
	 */
	private static function testFilesystemErrorIsIsolated(){
		$dir = self::makeTempDir();
		// 用一个普通文件占住路径，使 mkdir 必然失败。
		$blocker = $dir . DIRECTORY_SEPARATOR . "blocker";
		@file_put_contents($blocker, "x");

		$errors = [];
		$writer = new ReportWriter($blocker . DIRECTORY_SEPARATOR . "reports", 1, 1024, 3, function($message) use (&$errors){
			$errors[] = $message;
		});

		$threw = false;
		try{
			$writer->addRecord(["n" => 1]);
			$writer->addRecord(["n" => 2]);
			$writer->flush();
		}catch(\Throwable $e){
			$threw = true;
		}

		$throwingHandler = new ReportWriter($blocker . DIRECTORY_SEPARATOR . "reports2", 1, 1024, 3, function($message){
			throw new \RuntimeException("error handler should not escape");
		});
		try{
			$throwingHandler->addRecord(["n" => 3]);
		}catch(\Throwable $e){
			$threw = true;
		}

		$pending = $writer->getPendingCount();
		$lastError = $writer->getLastError();
		self::removeDir($dir);

		$pass = !$threw
			&& count($errors) === 1
			&& $pending === 0
			&& $lastError !== null
			&& $throwingHandler->getLastError() !== null;

		return ["filesystemErrorIsolated", $pass, "错误回调 " . count($errors) . " 次，pending={$pending}"];
	}

	/**
	 * @return string
	 */
	private static function makeTempDir(){
		$dir = rtrim(sys_get_temp_dir(), "/\\") . DIRECTORY_SEPARATOR . self::TMP_PREFIX . getmypid() . "_" . uniqid("", true);
		if(!@mkdir($dir, 0777, true) and !is_dir($dir)){
			throw new \RuntimeException("无法创建临时目录：" . $dir);
		}
		return $dir;
	}

	/**
	 * @param string $file
	 * @return string[]
	 */
	private static function readLines($file){
		if(!is_file($file)){
			return [];
		}
		$data = @file_get_contents($file);
		if($data === false or $data === ""){
			return [];
		}
		$data = rtrim($data, "\n");
		if($data === ""){
			return [];
		}
		return explode("\n", $data);
	}

	/**
	 * @param string $dir
	 */
	private static function removeDir($dir){
		if(!is_dir($dir)){
			return;
		}
		foreach(scandir($dir) as $name){
			if($name === "." or $name === ".."){
				continue;
			}
			$path = $dir . DIRECTORY_SEPARATOR . $name;
			if(is_dir($path)){
				self::removeDir($path);
			}else{
				@unlink($path);
			}
		}
		@rmdir($dir);
	}

}

if(PHP_SAPI === "cli" and isset($argv[0]) and realpath($argv[0]) === realpath(__FILE__)){
	$failed = 0;
	foreach(GeneratorTimingPluginReportTest::run() as [$name, $pass, $detail]){
		echo ($pass ? "PASS " : "FAIL ") . $name . ($detail !== "" ? " - " . $detail : "") . "\n";
		if(!$pass){
			++$failed;
		}
	}
	exit($failed > 0 ? 1 : 0);
}
