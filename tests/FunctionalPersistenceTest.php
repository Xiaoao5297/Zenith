<?php

use pocketmine\level\format\anvil\Anvil;
use pocketmine\level\format\anvil\RegionLoader as AnvilRegion;
use pocketmine\level\format\FullChunk;
use pocketmine\level\format\mcregion\McRegion;
use pocketmine\level\format\mcregion\RegionLoader as McRegionLoader;
use pocketmine\nbt\NBT;
use pocketmine\nbt\tag\ByteArrayTag;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\DoubleTag;
use pocketmine\nbt\tag\FloatTag;
use pocketmine\nbt\tag\IntArrayTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\LongTag;
use pocketmine\nbt\tag\ShortTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\utils\ChunkException;

class FunctionalPersistenceTest{

	public static function run() : array{
		if(!defined("ENDIANNESS")){
			define("ENDIANNESS", pack("d", 1) === "\77\360\0\0\0\0\0\0" ? 1 : 0);
		}
		self::loadSources();
		$dir = sys_get_temp_dir() . "/zenith-functional-persistence-" . uniqid("", true) . "/";
		if(!file_exists($dir) and !mkdir($dir, 0777, true) and !is_dir($dir)){
			return [["temp_dir_created", false, "could not create " . $dir]];
		}
		try{
			$results = self::nbtTests();
			$results[] = self::levelDataTest($dir);
			foreach(self::formatSpecs() as $spec){
				foreach(self::persistenceTests($dir, $spec) as $result){
					$results[] = $result;
				}
			}
			return $results;
		}finally{
			self::removeDirectory($dir);
		}
	}

	private static function loadSources(){
		$src = dirname(__DIR__) . "/src/";
		foreach(["Tag", "NamedTag", "EndTag", "ByteTag", "ShortTag", "IntTag", "LongTag", "FloatTag", "DoubleTag", "ByteArrayTag", "StringTag", "IntArrayTag", "ListTag", "CompoundTag"] as $tag){
			require_once $src . "pocketmine/nbt/tag/$tag.php";
		}
		foreach([
		"utils/Binary", "utils/BinaryStream", "utils/ChunkException", "utils/ServerException", "utils/LevelException", "utils/Utils", "nbt/NBT",
			"level/format/LevelProvider", "level/format/FullChunk", "level/format/Chunk", "level/format/ChunkSection",
			"level/format/generic/BaseLevelProvider", "level/format/generic/BaseFullChunk", "level/format/generic/BaseChunk", "level/format/generic/EmptyChunkSection",
			"level/format/mcregion/McRegion", "level/format/mcregion/Chunk", "level/format/mcregion/RegionLoader",
			"level/format/anvil/Anvil", "level/format/anvil/Chunk", "level/format/anvil/ChunkSection", "level/format/anvil/RegionLoader"
		] as $file){
			require_once $src . "pocketmine/$file.php";
		}
	}

	private static function nbtTests() : array{
		$results = [];
		foreach([["big", NBT::BIG_ENDIAN], ["little", NBT::LITTLE_ENDIAN]] as $endianSpec){
			[$endianLabel, $endianness] = $endianSpec;
			$fixture = self::buildNbtFixture();
			$longString = $fixture->LongString->getValue();
			$nbt = new NBT($endianness);
			$nbt->setData($fixture);
			$raw = $nbt->write();
			$ok = is_string($raw) and $raw !== "";
			$detail = "all NBT tag types survive raw " . $endianLabel . "-endian encode/decode";
			if($ok){
				try{
					$reader = new NBT($endianness);
					$reader->read($raw);
					$failures = self::validateNbtData($reader->getData(), $longString);
					$ok = count($failures) === 0;
					if(!$ok){
						$detail = "failed: " . implode(", ", $failures);
					}
				}catch(\Throwable $e){
					$ok = false;
					$detail = get_class($e) . ": " . $e->getMessage();
				}
			}else{
				$detail = "write returned empty output";
			}
			$results[] = ["nbt_raw_round_trip_" . $endianLabel, $ok, $detail];

			foreach([["gzip", ZLIB_ENCODING_GZIP], ["deflate", ZLIB_ENCODING_DEFLATE]] as $compressionSpec){
				[$compressionLabel, $compression] = $compressionSpec;
				$fixture = self::buildNbtFixture();
				$longString = $fixture->LongString->getValue();
				$nbt = new NBT($endianness);
				$nbt->setData($fixture);
				$encoded = $nbt->writeCompressed($compression, 7);
				$ok = is_string($encoded) and $encoded !== "";
				$detail = "all NBT tag types survive " . $compressionLabel . " " . $endianLabel . "-endian compressed encode/decode";
				if($ok){
					try{
						$reader = new NBT($endianness);
						$reader->readCompressed($encoded, $compression, NBT::MAX_CHUNK_NBT_BYTES);
						$failures = self::validateNbtData($reader->getData(), $longString);
						$ok = count($failures) === 0;
						if(!$ok){
							$detail = "failed: " . implode(", ", $failures);
						}
					}catch(\Throwable $e){
						$ok = false;
						$detail = get_class($e) . ": " . $e->getMessage();
					}
				}else{
					$detail = "writeCompressed returned empty output";
				}
				$results[] = ["nbt_compressed_round_trip_" . $endianLabel . "_" . $compressionLabel, $ok, $detail];
			}
		}
		return $results;
	}

	private static function buildNbtFixture() : CompoundTag{
		$longString = str_repeat("Zenith-persistence-", 300);
		return new CompoundTag("Root", [
			new ByteTag("Byte", -42),
			new ShortTag("Short", 30000),
			new IntTag("Int", -123456789),
			new LongTag("Long", 123456789012345),
			new FloatTag("Float", -3.5),
			new DoubleTag("Double", 12345.678901234),
			new StringTag("String", "Zenith 世界 ✓"),
			new StringTag("LongString", $longString),
			new ByteArrayTag("ByteArray", "\x00\x01\x7f\x80\xff"),
			new IntArrayTag("IntArray", [0, 1, 42, 2147483647]),
			new CompoundTag("Nested", [
				new StringTag("Name", "nested"),
				new IntTag("Count", 7),
				new CompoundTag("Inner", [
					new ByteTag("Flag", 1),
					new DoubleTag("Ratio", 0.125)
				])
			]),
			new ListTag("IntList", [new IntTag("", 1), new IntTag("", 2), new IntTag("", -3)]),
			new ListTag("StringList", [new StringTag("", "alpha"), new StringTag("", "βeta")]),
			new ListTag("CompoundList", [
				new CompoundTag("", [new IntTag("Id", 1), new StringTag("Tag", "one")]),
				new CompoundTag("", [new IntTag("Id", 2), new StringTag("Tag", "two")])
			]),
			new ListTag("DoubleList", [new DoubleTag("", 1.5), new DoubleTag("", 2.25)]),
			new ListTag("NestedList", [
				new ListTag("", [new IntTag("", 10), new IntTag("", 20)]),
				new ListTag("", [new IntTag("", 30)])
			]),
			new ListTag("EmptyList", [])
		]);
	}

	private static function validateNbtData($tag, string $longString) : array{
		$failures = [];
		if(!($tag instanceof CompoundTag) or $tag->getName() !== "Root"){
			return ["root_compound"];
		}
		if(!(isset($tag->Byte) and $tag->Byte instanceof ByteTag and $tag->Byte->getValue() === -42)){
			$failures[] = "byte";
		}
		if(!(isset($tag->Short) and $tag->Short instanceof ShortTag and $tag->Short->getValue() === 30000)){
			$failures[] = "short";
		}
		if(!(isset($tag->Int) and $tag->Int instanceof IntTag and $tag->Int->getValue() === -123456789)){
			$failures[] = "int";
		}
		if(!(isset($tag->Long) and $tag->Long instanceof LongTag and $tag->Long->getValue() === 123456789012345)){
			$failures[] = "long";
		}
		if(!(isset($tag->Float) and $tag->Float instanceof FloatTag and abs($tag->Float->getValue() - (-3.5)) < 0.000001)){
			$failures[] = "float";
		}
		if(!(isset($tag->Double) and $tag->Double instanceof DoubleTag and abs($tag->Double->getValue() - 12345.678901234) < 0.000000001)){
			$failures[] = "double";
		}
		if(!(isset($tag->String) and $tag->String instanceof StringTag and $tag->String->getValue() === "Zenith 世界 ✓")){
			$failures[] = "string";
		}
		if(!(isset($tag->LongString) and $tag->LongString instanceof StringTag and $tag->LongString->getValue() === $longString)){
			$failures[] = "long_string";
		}
		if(!(isset($tag->ByteArray) and $tag->ByteArray instanceof ByteArrayTag and $tag->ByteArray->getValue() === "\x00\x01\x7f\x80\xff")){
			$failures[] = "byte_array";
		}
		if(!(isset($tag->IntArray) and $tag->IntArray instanceof IntArrayTag and $tag->IntArray->getValue() === [0, 1, 42, 2147483647])){
			$failures[] = "int_array";
		}
		$nested = isset($tag->Nested) ? $tag->Nested : null;
		if(!($nested instanceof CompoundTag) or $nested->getName() !== "Nested"
			or !(isset($nested->Name) and $nested->Name instanceof StringTag and $nested->Name->getValue() === "nested")
			or !(isset($nested->Count) and $nested->Count instanceof IntTag and $nested->Count->getValue() === 7)
			or !(isset($nested->Inner) and $nested->Inner instanceof CompoundTag
				and isset($nested->Inner->Flag) and $nested->Inner->Flag instanceof ByteTag and $nested->Inner->Flag->getValue() === 1
				and isset($nested->Inner->Ratio) and $nested->Inner->Ratio instanceof DoubleTag and abs($nested->Inner->Ratio->getValue() - 0.125) < 0.000000001)
		){
			$failures[] = "nested_compound";
		}

		$intList = isset($tag->IntList) ? $tag->IntList : null;
		$ok = $intList instanceof ListTag;
		if($ok){
			$items = $intList->getValue();
			$expected = [1, 2, -3];
			$ok = count($items) === 3;
			if($ok){
				foreach($expected as $i => $value){
					if(!isset($items[$i]) or !($items[$i] instanceof IntTag) or $items[$i]->getValue() !== $value){
						$ok = false;
						break;
					}
				}
			}
		}
		if(!$ok){
			$failures[] = "int_list";
		}

		$stringList = isset($tag->StringList) ? $tag->StringList : null;
		$ok = $stringList instanceof ListTag;
		if($ok){
			$items = $stringList->getValue();
			$expected = ["alpha", "βeta"];
			$ok = count($items) === 2;
			if($ok){
				foreach($expected as $i => $value){
					if(!isset($items[$i]) or !($items[$i] instanceof StringTag) or $items[$i]->getValue() !== $value){
						$ok = false;
						break;
					}
				}
			}
		}
		if(!$ok){
			$failures[] = "string_list";
		}

		$compoundList = isset($tag->CompoundList) ? $tag->CompoundList : null;
		$ok = $compoundList instanceof ListTag;
		if($ok){
			$items = $compoundList->getValue();
			$expectedIds = [1, 2];
			$expectedTags = ["one", "two"];
			$ok = count($items) === 2;
			if($ok){
				foreach($expectedIds as $i => $id){
					$item = isset($items[$i]) ? $items[$i] : null;
					if(!($item instanceof CompoundTag)
						or !(isset($item->Id) and $item->Id instanceof IntTag and $item->Id->getValue() === $id)
						or !(isset($item->Tag) and $item->Tag instanceof StringTag and $item->Tag->getValue() === $expectedTags[$i])
					){
						$ok = false;
						break;
					}
				}
			}
		}
		if(!$ok){
			$failures[] = "compound_list";
		}

		$doubleList = isset($tag->DoubleList) ? $tag->DoubleList : null;
		$ok = $doubleList instanceof ListTag;
		if($ok){
			$items = $doubleList->getValue();
			$expected = [1.5, 2.25];
			$ok = count($items) === 2;
			if($ok){
				foreach($expected as $i => $value){
					if(!isset($items[$i]) or !($items[$i] instanceof DoubleTag) or abs($items[$i]->getValue() - $value) >= 0.000000001){
						$ok = false;
						break;
					}
				}
			}
		}
		if(!$ok){
			$failures[] = "double_list";
		}

		$nestedList = isset($tag->NestedList) ? $tag->NestedList : null;
		$ok = $nestedList instanceof ListTag;
		if($ok){
			$items = $nestedList->getValue();
			$ok = count($items) === 2 and $items[0] instanceof ListTag and $items[1] instanceof ListTag;
			if($ok){
				$first = $items[0]->getValue();
				$second = $items[1]->getValue();
				$ok = count($first) === 2
					and isset($first[0]) and $first[0] instanceof IntTag and $first[0]->getValue() === 10
					and isset($first[1]) and $first[1] instanceof IntTag and $first[1]->getValue() === 20
					and count($second) === 1
					and isset($second[0]) and $second[0] instanceof IntTag and $second[0]->getValue() === 30;
			}
		}
		if(!$ok){
			$failures[] = "nested_list";
		}

		$emptyList = isset($tag->EmptyList) ? $tag->EmptyList : null;
		if(!($emptyList instanceof ListTag) or count($emptyList->getValue()) !== 0 or $emptyList->getTagType() !== NBT::TAG_End){
			$failures[] = "empty_list";
		}
		return $failures;
	}

	private static function levelDataTest(string $dir) : array{
		$testName = "level_dat_metadata_round_trip";
		$path = self::preparePath($dir . "leveldata");
		$provider = self::newProvider(McRegion::class, $path);
		self::set($provider, "levelData", new CompoundTag("Data", [
			new StringTag("LevelName", "Functional 世界"),
			new LongTag("RandomSeed", 987654321),
			new LongTag("Time", 1234),
			new IntTag("SpawnX", 16),
			new IntTag("SpawnY", 64),
			new IntTag("SpawnZ", -32),
			new StringTag("generatorName", "flat"),
			new StringTag("generatorOptions", "")
		]));
		$preOk = $provider->getName() === "Functional 世界" and $provider->getSeed() === 987654321 and $provider->getTime() === 1234;
		try{
			$provider->saveLevelData();
			$nbt = new NBT(NBT::BIG_ENDIAN);
			$nbt->readCompressedFile($path . "level.dat", NBT::MAX_LEVEL_NBT_BYTES);
			$root = $nbt->getData();
			$data = ($root instanceof CompoundTag and isset($root->Data)) ? $root->Data : null;
			$ok = $preOk and $data instanceof CompoundTag
				and isset($data->LevelName) and $data->LevelName instanceof StringTag and $data->LevelName->getValue() === "Functional 世界"
				and isset($data->RandomSeed) and $data->RandomSeed instanceof LongTag and $data->RandomSeed->getValue() === 987654321
				and isset($data->Time) and $data->Time instanceof LongTag and $data->Time->getValue() === 1234
				and isset($data->SpawnX) and $data->SpawnX instanceof IntTag and $data->SpawnX->getValue() === 16
				and isset($data->SpawnY) and $data->SpawnY instanceof IntTag and $data->SpawnY->getValue() === 64
				and isset($data->SpawnZ) and $data->SpawnZ instanceof IntTag and $data->SpawnZ->getValue() === -32
				and isset($data->generatorName) and $data->generatorName instanceof StringTag and $data->generatorName->getValue() === "flat"
				and isset($data->generatorOptions) and $data->generatorOptions instanceof StringTag and $data->generatorOptions->getValue() === "";
			return [$testName, $ok, $ok ? "provider metadata survives gzipped level.dat write/read" : "level.dat metadata mismatch"];
		}catch(\Throwable $e){
			return [$testName, false, get_class($e) . ": " . $e->getMessage()];
		}
	}

	private static function formatSpecs() : array{
		return [
			["name" => "mcr", "provider" => McRegion::class, "loader" => McRegionLoader::class, "ext" => "mcr"],
			["name" => "mca", "provider" => Anvil::class, "loader" => AnvilRegion::class, "ext" => "mca"]
		];
	}

	private static function persistenceTests(string $baseDir, array $spec) : array{
		$results = [];
		foreach(["chunkStorageBeforeWrite", "multiRegionRoundTrip", "crossChunkIsolation", "rewriteChunk", "removeChunk", "corruptPayloadRejected"] as $method){
			try{
				$results[] = self::$method($baseDir, $spec);
			}catch(\Throwable $e){
				$results[] = [self::testCaseName($method) . "_" . $spec["name"], false, get_class($e) . ": " . $e->getMessage()];
			}
		}
		return $results;
	}

	private static function testCaseName(string $method) : string{
		$map = [
			"chunkStorageBeforeWrite" => "chunk_storage_before_write",
			"multiRegionRoundTrip" => "multi_region_round_trip",
			"crossChunkIsolation" => "cross_chunk_isolation",
			"rewriteChunk" => "rewrite_replaces_chunk",
			"removeChunk" => "remove_chunk",
			"corruptPayloadRejected" => "corrupt_chunk_payload_rejected"
		];
		return isset($map[$method]) ? $map[$method] : $method;
	}

	private static function chunkStorageBeforeWrite(string $baseDir, array $spec) : array{
		$testName = "chunk_storage_before_write_" . $spec["name"];
		$path = self::preparePath($baseDir . $spec["name"] . "_storage");
		$provider = self::newProvider($spec["provider"], $path);
		$coords = [[0, 0], [1, 0], [0, 1], [31, 31], [-1, 0], [-32, -32]];
		foreach($coords as $c => $coord){
			[$x, $z] = $coord;
			$chunk = $provider->getEmptyChunk($x, $z);
			if(!($chunk instanceof FullChunk)){
				return [$testName, false, "getEmptyChunk returned no chunk for ($x,$z)"];
			}
			$plan = self::buildChunkPlan($c, $x, $z);
			if($c === 0){
				$coverage = self::planCoverage($plan);
				if($coverage["ids"] !== 7 or $coverage["metas"] !== 16 or $coverage["skies"] !== 16 or $coverage["lights"] !== 16){
					return [$testName, false, "test plan coverage incomplete: " . json_encode($coverage)];
				}
			}
			self::populateChunk($chunk, $plan);
			$failures = self::verifyChunk($chunk, $plan);
			if(count($failures) > 0){
				return [$testName, false, "chunk($x,$z) before write: " . $failures[0]];
			}
		}
		return [$testName, true, "in-memory chunks store ids, meta 0-15, biome, sky/block light 0-15, heights, flags and coordinates"];
	}

	private static function multiRegionRoundTrip(string $baseDir, array $spec) : array{
		$testName = "multi_region_round_trip_" . $spec["name"];
		$path = self::preparePath($baseDir . $spec["name"] . "_roundtrip");
		$provider = self::newProvider($spec["provider"], $path);
		$coords = [[0, 0], [1, 0], [0, 1], [31, 31], [-1, 0], [-32, -32]];
		$plans = [];
		$loaders = [];
		$failures = [];
		try{
			foreach($coords as $c => $coord){
				[$x, $z] = $coord;
				$regionX = $x >> 5;
				$regionZ = $z >> 5;
				$key = $regionX . ":" . $regionZ;
				if(!isset($loaders[$key])){
					$loaderClass = $spec["loader"];
					$loaders[$key] = new $loaderClass($provider, $regionX, $regionZ);
				}
				$chunk = $provider->getEmptyChunk($x, $z);
				if(!($chunk instanceof FullChunk)){
					$failures[] = "getEmptyChunk($x,$z) returned no chunk";
					continue;
				}
				$plan = self::buildChunkPlan($c, $x, $z);
				$plans[$c] = $plan;
				self::populateChunk($chunk, $plan);
				$preFailures = self::verifyChunk($chunk, $plan);
				if(count($preFailures) > 0){
					$failures[] = "prewrite($x,$z): " . $preFailures[0];
					continue;
				}
				$loaders[$key]->writeChunk($chunk);
			}
		}finally{
			foreach($loaders as $loader){
				$loader->close();
			}
		}
		if(count($failures) === 0){
			foreach(["r.0.0." . $spec["ext"], "r.-1.0." . $spec["ext"], "r.-1.-1." . $spec["ext"]] as $file){
				$full = $path . "region/" . $file;
				if(!is_file($full) or filesize($full) < 8192){
					$failures[] = "missing or short region file " . $file;
				}
			}
		}
		if(count($failures) === 0){
			$readerProvider = self::newProvider($spec["provider"], $path);
			$readers = [];
			try{
				foreach($coords as $c => $coord){
					[$x, $z] = $coord;
					$regionX = $x >> 5;
					$regionZ = $z >> 5;
					$key = $regionX . ":" . $regionZ;
					if(!isset($readers[$key])){
						$loaderClass = $spec["loader"];
						$readers[$key] = new $loaderClass($readerProvider, $regionX, $regionZ);
					}
					$chunk = $readers[$key]->readChunk($x - $regionX * 32, $z - $regionZ * 32);
					if($chunk === null){
						$failures[] = "missing chunk($x,$z) after reopen";
						continue;
					}
					$chunkFailures = self::verifyChunk($chunk, $plans[$c]);
					if(count($chunkFailures) > 0){
						$failures[] = "chunk($x,$z): " . $chunkFailures[0];
					}
				}
				if(count($failures) === 0 and isset($readers["0:0"]) and $readers["0:0"]->readChunk(2, 0) !== null){
					$failures[] = "unwritten chunk (2,0) returned data";
				}
				if(count($failures) === 0){
					$freshFile = $path . "region/r.7.7." . $spec["ext"];
					if(file_exists($freshFile)){
						$failures[] = "unexpected fresh region file before open";
					}else{
						$loaderClass = $spec["loader"];
						$freshLoader = new $loaderClass($readerProvider, 7, 7);
						try{
							if($freshLoader->readChunk(0, 0) !== null){
								$failures[] = "missing region file entry returned a chunk";
							}
							if(!is_file($freshFile)){
								$failures[] = "fresh region file not created";
							}
						}finally{
							$freshLoader->close();
						}
					}
				}
			}finally{
				foreach($readers as $loader){
					$loader->close();
				}
			}
		}
		$ok = count($failures) === 0;
		return [
			$testName,
			$ok,
			$ok ? "6 chunks across 3 regions including negative coordinates round-trip through fresh provider and ." . $spec["ext"] . " files" : implode("; ", array_slice($failures, 0, 4))
		];
	}

	private static function crossChunkIsolation(string $baseDir, array $spec) : array{
		$testName = "cross_chunk_isolation_" . $spec["name"];
		$path = self::preparePath($baseDir . $spec["name"] . "_isolation");
		$provider = self::newProvider($spec["provider"], $path);
		$coords = [[0, 0], [1, 0]];
		$plans = [];
		$loaderClass = $spec["loader"];
		$loader = new $loaderClass($provider, 0, 0);
		try{
			foreach($coords as $c => $coord){
				[$x, $z] = $coord;
				$chunk = $provider->getEmptyChunk($x, $z);
				$plan = self::buildChunkPlan($c, $x, $z);
				$plans[$c] = $plan;
				self::populateChunk($chunk, $plan);
				$loader->writeChunk($chunk);
			}
		}finally{
			$loader->close();
		}
		$readerProvider = self::newProvider($spec["provider"], $path);
		$reader = new $loaderClass($readerProvider, 0, 0);
		try{
			$chunk0 = $reader->readChunk(0, 0);
			$chunk1 = $reader->readChunk(1, 0);
			if(!($chunk0 instanceof FullChunk) or !($chunk1 instanceof FullChunk)){
				return [$testName, false, "missing chunk (0,0) or (1,0) after reopen"];
			}
			$failures = array_merge(self::verifyChunk($chunk0, $plans[0]), self::verifyChunk($chunk1, $plans[1]));
			$id0 = $chunk0->getBlockId(15, 127, 15);
			$id1 = $chunk1->getBlockId(15, 127, 15);
			$meta0 = $chunk0->getBlockData(15, 127, 15);
			$meta1 = $chunk1->getBlockData(15, 127, 15);
			$sky0 = $chunk0->getBlockSkyLight(15, 127, 15);
			$sky1 = $chunk1->getBlockSkyLight(15, 127, 15);
			$light0 = $chunk0->getBlockLight(15, 127, 15);
			$light1 = $chunk1->getBlockLight(15, 127, 15);
			$biome0 = $chunk0->getBiomeId(15, 15);
			$biome1 = $chunk1->getBiomeId(15, 15);
			$distinct = $id0 !== $id1 and $meta0 !== $meta1 and $sky0 !== $sky1 and $light0 !== $light1 and $biome0 !== $biome1;
			$ok = count($failures) === 0 and $distinct;
			$detail = $ok ? "neighboring chunks keep distinct block/meta/light/biome data" : (count($failures) > 0 ? $failures[0] : "same local coordinate values were not distinct");
			return [$testName, $ok, $detail];
		}finally{
			$reader->close();
		}
	}

	private static function rewriteChunk(string $baseDir, array $spec) : array{
		$testName = "rewrite_replaces_chunk_" . $spec["name"];
		$path = self::preparePath($baseDir . $spec["name"] . "_rewrite");
		$providerClass = $spec["provider"];
		$loaderClass = $spec["loader"];
		$firstPlan = self::buildChunkPlan(0, 0, 0);
		$secondPlan = self::buildChunkPlan(5, 0, 0);

		$provider = self::newProvider($providerClass, $path);
		$loader = new $loaderClass($provider, 0, 0);
		try{
			$chunk = $provider->getEmptyChunk(0, 0);
			self::populateChunk($chunk, $firstPlan);
			$loader->writeChunk($chunk);
		}finally{
			$loader->close();
		}

		$provider2 = self::newProvider($providerClass, $path);
		$loader2 = new $loaderClass($provider2, 0, 0);
		try{
			$chunk = $provider2->getEmptyChunk(0, 0);
			self::populateChunk($chunk, $secondPlan);
			$loader2->writeChunk($chunk);
		}finally{
			$loader2->close();
		}

		$readerProvider = self::newProvider($providerClass, $path);
		$reader = new $loaderClass($readerProvider, 0, 0);
		try{
			$chunk = $reader->readChunk(0, 0);
			if($chunk === null){
				return [$testName, false, "rewritten chunk missing after reopen"];
			}
			$failures = self::verifyChunk($chunk, $secondPlan);
			$ok = count($failures) === 0;
			return [$testName, $ok, $ok ? "second write replaces the persisted chunk payload" : "rewritten chunk mismatch: " . $failures[0]];
		}finally{
			$reader->close();
		}
	}

	private static function removeChunk(string $baseDir, array $spec) : array{
		$testName = "remove_chunk_" . $spec["name"];
		$path = self::preparePath($baseDir . $spec["name"] . "_remove");
		$providerClass = $spec["provider"];
		$loaderClass = $spec["loader"];
		$provider = self::newProvider($providerClass, $path);
		$loader = new $loaderClass($provider, 0, 0);
		$savedPlan = null;
		try{
			$chunk = $provider->getEmptyChunk(0, 0);
			$savedPlan = self::buildChunkPlan(2, 0, 0);
			self::populateChunk($chunk, $savedPlan);
			$loader->writeChunk($chunk);

			$other = $provider->getEmptyChunk(0, 1);
			self::populateChunk($other, self::buildChunkPlan(3, 0, 1));
			$loader->writeChunk($other);

			$loader->removeChunk(0, 1);
		}finally{
			$loader->close();
		}
		$readerProvider = self::newProvider($providerClass, $path);
		$reader = new $loaderClass($readerProvider, 0, 0);
		try{
			$removed = $reader->readChunk(0, 1);
			$exists = $reader->chunkExists(0, 1);
			$kept = $reader->readChunk(0, 0);
			$unwritten = $reader->readChunk(1, 1);
			if($removed !== null or $exists){
				return [$testName, false, "removed chunk still present after reopen"];
			}
			if(!($kept instanceof FullChunk)){
				return [$testName, false, "sibling chunk missing after remove"];
			}
			if($unwritten !== null){
				return [$testName, false, "unwritten chunk returned data"];
			}
			$failures = self::verifyChunk($kept, $savedPlan);
			$ok = count($failures) === 0;
			return [$testName, $ok, $ok ? "removed chunk returns null while sibling chunk and unwritten entry stay safe" : $failures[0]];
		}finally{
			$reader->close();
		}
	}

	private static function corruptPayloadRejected(string $baseDir, array $spec) : array{
		$testName = "corrupt_chunk_payload_rejected_" . $spec["name"];
		$path = self::preparePath($baseDir . $spec["name"] . "_corrupt");
		$providerClass = $spec["provider"];
		$loaderClass = $spec["loader"];
		$provider = self::newProvider($providerClass, $path);
		$loader = new $loaderClass($provider, 0, 0);
		try{
			$chunk = $provider->getEmptyChunk(0, 0);
			self::populateChunk($chunk, self::buildChunkPlan(1, 0, 0));
			$loader->writeChunk($chunk);
		}finally{
			$loader->close();
		}
		$file = $path . "region/r.0.0." . $spec["ext"];
		$contents = file_get_contents($file);
		if(!is_string($contents) or strlen($contents) < 8192){
			return [$testName, false, "region file unreadable"];
		}
		$entry = unpack("N", substr($contents, 0, 4));
		$index = $entry[1];
		$sector = $index >> 8;
		$count = $index & 0xff;
		$offset = $sector << 12;
		if($sector < 2 or $count < 1 or $offset + 5 > strlen($contents)){
			return [$testName, false, "unexpected location table entry sector=$sector count=$count"];
		}
		$lengthData = unpack("N", substr($contents, $offset, 4));
		$length = $lengthData[1];
		$payloadLength = $length - 1;
		if($payloadLength < 16 or $offset + 5 + $payloadLength > strlen($contents)){
			return [$testName, false, "unexpected chunk record length=$length"];
		}
		$corrupted = substr($contents, 0, $offset + 5)
			. str_repeat("\x00", 16)
			. substr($contents, $offset + 5 + 16);
		file_put_contents($file, $corrupted);

		$readerProvider = self::newProvider($providerClass, $path);
		$reader = new $loaderClass($readerProvider, 0, 0);
		$ok = false;
		$detail = "";
		try{
			if(!$reader->chunkExists(0, 0)){
				$detail = "corrupted entry disappeared from location table";
			}else{
				$result = null;
				try{
					$result = $reader->readChunk(0, 0);
					$detail = $result === null ? "readChunk returned null instead of throwing" : "readChunk returned a chunk from corrupt payload";
				}catch(\Throwable $e){
					$ok = $e instanceof ChunkException and $result === null;
					$detail = get_class($e) . ": " . $e->getMessage();
				}
			}
		}finally{
			$reader->close();
		}
		return [$testName, $ok, $ok ? "corrupted compressed chunk payload is rejected with ChunkException" : $detail];
	}

	private static function buildChunkPlan(int $c, int $chunkX, int $chunkZ) : array{
		$ids = [1, 3, 2, 20, 7, 8, 200];
		$blocks = [];
		for($i = 0; $i < 16; ++$i){
			$x = ($i & 1) === 1 ? 15 : 0;
			$z = ($i & 2) === 2 ? 15 : 0;
			$y = $i === 15 ? 127 : $i * 8;
			$blocks[] = [
				"x" => $x,
				"y" => $y,
				"z" => $z,
				"id" => $ids[($i + $c) % count($ids)],
				"meta" => ($i + $c) % 16,
				"sky" => 15 - (($i + $c) % 16),
				"light" => ($i + $c * 3) % 16
			];
		}
		$biomeMap = [];
		for($i = 0; $i < 16; ++$i){
			$x = $i;
			$z = ($i * 3 + $c) % 16;
			$biomeMap[$x . ":" . $z] = ["x" => $x, "z" => $z, "biome" => (($i + $c * 5) * 17) % 256];
		}
		foreach([
			[0, 0, (10 + $c) % 256],
			[15, 0, (50 + $c * 7) % 256],
			[0, 15, (120 + $c * 11) % 256],
			[15, 15, (200 + $c) % 256]
		] as $boundary){
			$biomeMap[$boundary[0] . ":" . $boundary[1]] = ["x" => $boundary[0], "z" => $boundary[1], "biome" => $boundary[2]];
		}
		$heights = [];
		foreach([[0, 0], [15, 0], [0, 15], [15, 15], [8, 8]] as $index => $column){
			$heights[] = ["x" => $column[0], "z" => $column[1], "height" => (32 + $c * 7 + $index * 9) % 128];
		}
		return [
			"x" => $chunkX,
			"z" => $chunkZ,
			"blocks" => $blocks,
			"biomes" => array_values($biomeMap),
			"heights" => $heights
		];
	}

	private static function planCoverage(array $plan) : array{
		$ids = [];
		$metas = [];
		$skies = [];
		$lights = [];
		foreach($plan["blocks"] as $block){
			$ids[$block["id"]] = true;
			$metas[$block["meta"]] = true;
			$skies[$block["sky"]] = true;
			$lights[$block["light"]] = true;
		}
		return ["ids" => count($ids), "metas" => count($metas), "skies" => count($skies), "lights" => count($lights)];
	}

	private static function populateChunk($chunk, array $plan){
		foreach($plan["blocks"] as $block){
			$chunk->setBlock($block["x"], $block["y"], $block["z"], $block["id"], $block["meta"]);
			$chunk->setBlockSkyLight($block["x"], $block["y"], $block["z"], $block["sky"]);
			$chunk->setBlockLight($block["x"], $block["y"], $block["z"], $block["light"]);
		}
		foreach($plan["biomes"] as $biome){
			$chunk->setBiomeId($biome["x"], $biome["z"], $biome["biome"]);
		}
		foreach($plan["heights"] as $height){
			$chunk->setHeightMap($height["x"], $height["z"], $height["height"]);
		}
		$chunk->setGenerated(1);
		$chunk->setPopulated(1);
		$chunk->setLightPopulated(1);
	}

	private static function verifyChunk($chunk, array $plan) : array{
		$failures = [];
		if(!($chunk instanceof FullChunk)){
			return ["not a FullChunk"];
		}
		if($chunk->getX() !== $plan["x"] or $chunk->getZ() !== $plan["z"]){
			$failures[] = "coords " . $chunk->getX() . "," . $chunk->getZ() . " expected " . $plan["x"] . "," . $plan["z"];
		}
		foreach($plan["blocks"] as $block){
			$x = $block["x"];
			$y = $block["y"];
			$z = $block["z"];
			$gotId = $chunk->getBlockId($x, $y, $z);
			$gotMeta = $chunk->getBlockData($x, $y, $z);
			$gotSky = $chunk->getBlockSkyLight($x, $y, $z);
			$gotLight = $chunk->getBlockLight($x, $y, $z);
			if($gotId !== $block["id"] or $gotMeta !== $block["meta"] or $gotSky !== $block["sky"] or $gotLight !== $block["light"]){
				$failures[] = "block($x,$y,$z) got id=$gotId meta=$gotMeta sky=$gotSky light=$gotLight expected id=" . $block["id"] . " meta=" . $block["meta"] . " sky=" . $block["sky"] . " light=" . $block["light"];
				if(count($failures) >= 4){
					return $failures;
				}
			}
		}
		foreach($plan["biomes"] as $biome){
			$got = $chunk->getBiomeId($biome["x"], $biome["z"]);
			if($got !== $biome["biome"]){
				$failures[] = "biome(" . $biome["x"] . "," . $biome["z"] . ") got $got expected " . $biome["biome"];
				if(count($failures) >= 4){
					return $failures;
				}
			}
		}
		foreach($plan["heights"] as $height){
			$got = $chunk->getHeightMap($height["x"], $height["z"]);
			if($got !== $height["height"]){
				$failures[] = "height(" . $height["x"] . "," . $height["z"] . ") got $got expected " . $height["height"];
				if(count($failures) >= 4){
					return $failures;
				}
			}
		}
		if(!$chunk->isGenerated()){
			$failures[] = "isGenerated false";
		}
		if(!$chunk->isPopulated()){
			$failures[] = "isPopulated false";
		}
		if(!$chunk->isLightPopulated()){
			$failures[] = "isLightPopulated false";
		}
		return $failures;
	}

	private static function preparePath(string $path) : string{
		$path = rtrim($path, "/\\") . "/";
		if(!is_dir($path . "region")){
			mkdir($path . "region", 0777, true);
		}
		return $path;
	}

	private static function newProvider(string $providerClass, string $path){
		$provider = (new ReflectionClass($providerClass))->newInstanceWithoutConstructor();
		self::set($provider, "path", $path);
		return $provider;
	}

	private static function removeDirectory(string $dir){
		if(!file_exists($dir)){
			return;
		}
		if(is_file($dir) or is_link($dir)){
			@unlink($dir);
			return;
		}
		foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry){
			if($entry->isDir() and !$entry->isLink()){
				@rmdir($entry->getPathname());
			}else{
				@unlink($entry->getPathname());
			}
		}
		@rmdir($dir);
	}

	private static function set($object, string $property, $value, ?string $owner = null) : void{
		$ref = new ReflectionProperty($owner ?? get_class($object), $property);
		$ref->setAccessible(true);
		$ref->setValue($object, $value);
	}
}
