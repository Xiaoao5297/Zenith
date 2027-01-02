<?php

$root = __DIR__;
$output = $root . '/Zenith.phar';
$entry = 'src/pocketmine/PocketMine.php';

if (!is_file($root . '/' . $entry)) {
    fwrite(STDERR, "找不到入口：$entry\n");
    exit(1);
}

if (file_exists($output)) {
    fwrite(STDERR, "Zenith.phar 已存在，请先移走旧包。\n");
    exit(1);
}

$phar = new Phar($output);
$phar->startBuffering();

$files = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator(
        $root . '/src',
        FilesystemIterator::SKIP_DOTS
    )
);

// 以项目根目录为基准计算包内路径，所以会保留 src/ 前缀。
$phar->buildFromIterator($files, $root);
$phar->addFile($root . '/LICENSE', 'LICENSE');

$phar->setStub($phar->createDefaultStub($entry));
$phar->stopBuffering();

echo "打包完成：$output\n";
