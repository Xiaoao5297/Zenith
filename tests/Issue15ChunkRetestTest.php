<?php

use pocketmine\network\compat\translators\V011Translator;
use pocketmine\network\protocol\FullChunkDataPacket;
use pocketmine\network\protocol\Info;
use pocketmine\network\protocol\v11\Info as InfoV11;

class Issue15ChunkRetestTest{

	public static function run() : array{
		$loader = function($class){
			$prefix = "pocketmine\\";
			if(strpos($class, $prefix) === 0){
				$path = dirname(__DIR__) . "/src/pocketmine/" . str_replace("\\", "/", substr($class, strlen($prefix))) . ".php";
				if(is_file($path)){
					require_once $path;
				}
			}
		};
		spl_autoload_register($loader);
		try{
			$base = str_repeat("\x12", 32768) . str_repeat("\x34", 16384 * 3) . str_repeat("\x56", 256 + 1024);
			$data = $base . pack("V", 0);
			$wire = chr(Info::FULL_CHUNK_DATA_PACKET) . pack("N", -7) . pack("N", 19) . "\x00" . pack("N", strlen($data)) . $data;
			$batch = zlib_encode(pack("N", strlen($wire)) . $wire, ZLIB_ENCODING_DEFLATE);
			$actual = zlib_decode(V011Translator::remapBatchPayloadToProtocol011($batch));
			$expected = chr(InfoV11::FULL_CHUNK_DATA_PACKET) . pack("N", -7) . pack("N", 19) . pack("N", strlen($base)) . $base;
			$results = [["issue15_chunk_cached_batch_v11", $actual === $expected, "cached chunk coordinates and adapted payload"]];

			$packet = new FullChunkDataPacket();
			$packet->setBuffer($wire, 1);
			$packet->decode();
			$results[] = ["issue15_chunk_core_decode", $packet->chunkX === -7 && $packet->chunkZ === 19 && $packet->order === 0 && $packet->data === $data && $packet->offset === strlen($wire), "core fields and packet boundary"];

			$empty = chr(Info::FULL_CHUNK_DATA_PACKET) . pack("N", 1) . pack("N", 2) . "\x01" . pack("N", 0);
			$packet->setBuffer($empty, 1);
			$packet->decode();
			$results[] = ["issue15_chunk_empty", $packet->data === "" && $packet->order === 1, "empty payload and layered order"];

			$invalid = [substr($wire, 0, 13), substr($wire, 0, -1), substr($empty, 0, -4) . pack("N", -1), $empty . "x", substr($empty, 0, -4) . pack("N", 0x7fffffff)];
			$rejected = true;
			foreach($invalid as $bad){
				$rejected = $rejected && V011Translator::remapPacketBufferToProtocol011($bad) === "";
			}
			$results[] = ["issue15_chunk_malformed", $rejected, "truncated header or payload, negative, oversized and trailing lengths rejected"];
			return $results;
		}finally{
			spl_autoload_unregister($loader);
		}
	}
}
