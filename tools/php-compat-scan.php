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

/*
 * Zenith PHP 8 compatibility static scan.
 *
 * 扫描 src/ 与 tests/ 中已知的 PHP 8.x 移除/弃用写法与函数。
 * 仅做静态提示，不能替代各版本 php -l 与真实运行测试。
 *
 * 用法：
 *   php73 tools/php-compat-scan.php [path ...]
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$targets = array_slice($argv, 1);
if(count($targets) === 0){
	$targets = ["src", "tests"];
}

$removedOrDeprecatedFunctions = [
	"each" => "PHP 8.0 已移除",
	"create_function" => "PHP 8.0 已移除",
	"money_format" => "PHP 8.0 已移除",
	"hebrevc" => "PHP 8.0 已移除",
	"convert_cyr_string" => "PHP 8.0 已移除",
	"ezmlm_hash" => "PHP 8.0 已移除",
	"restore_include_path" => "PHP 7.4/8.0 已移除",
	"get_magic_quotes_gpc" => "PHP 8.0 已移除",
	"get_magic_quotes_runtime" => "PHP 8.0 已移除",
	"fgetss" => "PHP 8.0 已移除",
	"gzgetss" => "PHP 8.0 已移除",
	"image2wbmp" => "PHP 8.0 已移除",
	"jpeg2wbmp" => "PHP 8.0 已移除",
	"png2wbmp" => "PHP 8.0 已移除",
	"read_exif_data" => "PHP 8.0 已移除",
	"is_real" => "PHP 8.0 已移除",
	"mbregex_encoding" => "PHP 8.0 已移除",
	"libxml_disable_entity_loader" => "PHP 8.0 已弃用",
	"strftime" => "PHP 8.1 已弃用",
	"gmstrftime" => "PHP 8.1 已弃用",
	"date_sunrise" => "PHP 8.1 已弃用",
	"date_sunset" => "PHP 8.1 已弃用",
	"strptime" => "PHP 8.1 已弃用",
	"utf8_encode" => "PHP 8.2 已弃用",
	"utf8_decode" => "PHP 8.2 已弃用",
];

$removedOrDeprecatedConstants = [
	"FILTER_SANITIZE_STRING" => "PHP 8.1 已弃用",
	"FILTER_SANITIZE_STRIPPED" => "PHP 8.1 已弃用",
];

$noArgDeprecatedFunctions = [
	"get_class" => "PHP 8.3 无参调用已弃用",
	"get_parent_class" => "PHP 8.3 无参调用已弃用",
];

$files = [];
foreach($targets as $target){
	$path = $target;
	if(preg_match('~^([A-Za-z]:)?[\\\\/]~', $path) !== 1 and strpos($path, "./") !== 0 and strpos($path, "../") !== 0){
		$path = $root . DIRECTORY_SEPARATOR . $path;
	}
	if(is_file($path)){
		$files[] = $path;
	}elseif(is_dir($path)){
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)
		);
		foreach($iterator as $fileInfo){
			if($fileInfo->isFile() and substr($fileInfo->getFilename(), -4) === ".php"){
				$files[] = $fileInfo->getPathname();
			}
		}
	}else{
		fwrite(STDERR, "Path not found: " . $target . "\n");
		exit(2);
	}
}
sort($files);

$findings = [];
$findingFiles = [];

function compatScanAdd(array &$findings, array &$findingFiles, string $file, int $line, string $message) : void{
	if(!isset($findingFiles[$file])){
		$findingFiles[$file] = true;
	}
	$findings[] = [$file, $line, $message];
}

foreach($files as $file){
	$source = file_get_contents($file);
	if($source === false){
		fwrite(STDERR, "Could not read: " . $file . "\n");
		exit(2);
	}

	$tokens = token_get_all($source);
	$significant = [];
	$currentLine = 1;
	foreach($tokens as $token){
		if(is_array($token)){
			$id = $token[0];
			$text = $token[1];
			$line = $token[2];
			$currentLine = $line;
			if($id === T_WHITESPACE or $id === T_COMMENT or $id === T_DOC_COMMENT){
				$currentLine += substr_count($text, "\n");
				continue;
			}
			$significant[] = [$id, $text, $line];
			$currentLine += substr_count($text, "\n");
		}else{
			$significant[] = [null, $token, $currentLine];
			$currentLine += substr_count($token, "\n");
		}
	}

	$count = count($significant);
	for($i = 0; $i < $count; ++$i){
		$id = $significant[$i][0];
		$text = $significant[$i][1];
		$line = $significant[$i][2];

		if(defined("T_DOLLAR_OPEN_CURLY_BRACES") and $id === T_DOLLAR_OPEN_CURLY_BRACES){
			compatScanAdd($findings, $findingFiles, $file, $line, "\${var} 字符串插值在 PHP 8.2 已弃用");
			continue;
		}

		if($id === null and $text === "{" and $i > 0){
			$prev = $significant[$i - 1];
			$isObjectProperty = ($prev[0] === T_STRING && $i >= 2 && $significant[$i - 2][0] === T_OBJECT_OPERATOR);
			if($prev[0] === T_VARIABLE or $prev[1] === "]" or $isObjectProperty){
				compatScanAdd($findings, $findingFiles, $file, $line, "花括号偏移语法在 PHP 8.0 已移除，应改用方括号");
			}
			continue;
		}

		$name = null;
		if($id === T_STRING){
			$name = $text;
		}elseif(defined("T_NAME_FULLY_QUALIFIED") and $id === T_NAME_FULLY_QUALIFIED){
			$name = ltrim($text, "\\");
		}
		if($name === null or strpos($name, "\\") !== false){
			continue;
		}

		$prev = $i > 0 ? $significant[$i - 1] : null;
		$isMemberAccess = ($prev !== null && ($prev[0] === T_OBJECT_OPERATOR || $prev[0] === T_DOUBLE_COLON));
		if($isMemberAccess){
			continue;
		}

		if(isset($removedOrDeprecatedConstants[$name])){
			compatScanAdd($findings, $findingFiles, $file, $line, $name . " 常量：" . $removedOrDeprecatedConstants[$name]);
			continue;
		}

		$next = $i + 1 < $count ? $significant[$i + 1] : null;
		if($next === null or $next[1] !== "("){
			continue;
		}
		if($prev !== null and ($prev[0] === T_FUNCTION or $prev[0] === T_NEW or $prev[0] === T_CONST)){
			continue;
		}

		$lower = strtolower($name);
		if(isset($removedOrDeprecatedFunctions[$lower])){
			compatScanAdd($findings, $findingFiles, $file, $line, $name . "() " . $removedOrDeprecatedFunctions[$lower]);
			continue;
		}
		if(isset($noArgDeprecatedFunctions[$lower]) and $i + 2 < $count and $significant[$i + 2][1] === ")"){
			compatScanAdd($findings, $findingFiles, $file, $line, $name . "() " . $noArgDeprecatedFunctions[$lower]);
		}
	}
}

foreach($findings as $finding){
	$file = $finding[0];
	if(strpos($file, $root . DIRECTORY_SEPARATOR) === 0){
		$file = substr($file, strlen($root . DIRECTORY_SEPARATOR));
	}
	$file = str_replace("\\", "/", $file);
	printf("%s:%d: %s\n", $file, $finding[1], $finding[2]);
}

printf(
	"%d finding(s) in %d file(s)\n",
	count($findings),
	count($findingFiles)
);

exit(count($findings) > 0 ? 1 : 0);
