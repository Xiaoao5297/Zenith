<?php

namespace pocketmine\network\protocol\v14;

use pocketmine\network\protocol\FullChunkDataPacket as CurrentFullChunkDataPacket;

/**
 * Converts modern (0.12+) chunk payloads into the 0.8 chunk format.
 *
 * Modern payload (ORDER_COLUMNS):
 *   blockIds(32768) . blockData(16384) . skyLight(16384) . blockLight(16384) .
 *   heightMap(256) . biomeColors(1024) . extraData(4 + 6n) . tileNBT
 *
 * 0.8 payload (raw, NOT compressed - RakLib splits it over several RakNet
 * frames by itself; a variable-length column stream):
 *   for every column j = 0..255 (j = x + (z << 4), i.e. Z outer / X inner):
 *     byte     flag            -> bitmask of the 16-block sections present
 *     for every SET bit of flag, in Y order:
 *       byte[16] blockIds      -> y = Y*16 .. Y*16+15
 *       byte[8]  metadata      -> 2 blocks per byte, low nibble = even y
 *
 * A full 0xff chunk is 256 * (1 + 8 * 24) = 49408 bytes; with the empty
 * sections above ground level omitted a typical chunk is only ~half that.
 * 0.8 carries no light, no biome and no tile data: the client relights the
 * column itself.
 *
 * The flag byte is per column, not per chunk: the client reads one flag per
 * column and then walks only that column's sections. A section that is empty
 * in a given column costs nothing there, so terrain whose surface height
 * varies across the chunk only pays for the sections each individual column
 * actually reaches.
 */
final class ChunkAdapter{

	private const BLOCK_IDS_LENGTH = 32768;
	private const HALF_ARRAY_LENGTH = 16384;
	private const HEIGHT_MAP_LENGTH = 256;
	private const BIOME_COLORS_LENGTH = 1024;
	private const LIGHT_END_OFFSET = self::BLOCK_IDS_LENGTH + (self::HALF_ARRAY_LENGTH * 3);
	private const BIOME_END_OFFSET = self::LIGHT_END_OFFSET + self::HEIGHT_MAP_LENGTH + self::BIOME_COLORS_LENGTH;

	private const COLUMNS = 256;
	private const SECTIONS = Info::WORLD_SECTION_COUNT; //8
	private const SECTION_HEIGHT = 16;

	/**
	 * Rebuilding a 0.8 column stream is not free, so memoise the last results.
	 * 512 entries (two full windows) of ~29 KB average stay just under 16 MB
	 * and survive window re-anchors, so terrain already converted for the
	 * previous window position is reused instead of rebuilt. Measured over a
	 * 600-chunk walk that is a 95-98% hit rate: only the slice of chunks that
	 * are genuinely new to the window ever gets rebuilt.
	 *
	 * Keys are content hashes, so a chunk whose lighting changed but whose
	 * blocks did not still hits its old entry - correct, because 0.8 never
	 * receives the light arrays in the first place.
	 */
	private const CACHE_LIMIT = 512;

	/** @var array<string, string> */
	private static $cache = [];

	private function __construct(){
	}

	public static function adaptPayload(string $payload, int $ordering = CurrentFullChunkDataPacket::ORDER_COLUMNS, int $chunkX = 0, int $chunkZ = 0) : string{
		if(strlen($payload) < self::BIOME_END_OFFSET){
			return $payload;
		}

		//xxh3 is ~15x faster than md5 on multi-KB payloads.
		//Only blockIds + blockData are hashed: 0.8 consumes neither the light
		//arrays, the height map, the biome colours nor the extra-data blob, so
		//folding those into the key inflated every hash by ~26% (66 KB -> 49 KB)
		//for bytes that can never change the result. The ordering is part of the
		//key because the two layouts share the first 49 KB region but index it
		//differently.
		$hashSource = \substr($payload, 0, self::BLOCK_IDS_LENGTH + self::HALF_ARRAY_LENGTH);
		$cacheKey = (\in_array("xxh3", \hash_algos(), true) ? \hash("xxh3", $hashSource) : \md5($hashSource)) . ":" . $ordering;
		if(isset(self::$cache[$cacheKey])){
			//LRU: refresh the entry so the hottest chunks are never evicted
			$hit = self::$cache[$cacheKey];
			unset(self::$cache[$cacheKey]);
			self::$cache[$cacheKey] = $hit;

			return $hit;
		}

		if($ordering === CurrentFullChunkDataPacket::ORDER_LAYERED){
			$payload = self::columnizeLayeredPayload($payload);
		}

		$blockIds = \substr($payload, 0, self::BLOCK_IDS_LENGTH);
		$blockData = \substr($payload, self::BLOCK_IDS_LENGTH, self::HALF_ARRAY_LENGTH);

		$result = self::buildColumnStream($blockIds, $blockData);

		if(\count(self::$cache) >= self::CACHE_LIMIT){
			\array_shift(self::$cache);
		}
		self::$cache[$cacheKey] = $result;

		return $result;
	}

	/**
	 * Source is always column-major by this point (ORDER_LAYERED payloads went
	 * through columnizeLayeredPayload first), so:
	 *   id   at (x << 11) | (z << 7) | y
	 *   meta at ((x << 11) | (z << 7) | y) >> 1, low nibble = even y
	 *
	 * The 0.8 wire format uses exactly the same nibble convention, so metadata
	 * is a straight byte copy and only the ids need gathering.
	 *
	 * Everything is read off the strings directly - unpack() plus a transpose
	 * measured ~60% slower.
	 *
	 * Builds the per-column flag mask and the column's section data in the same
	 * pass, so the section emptiness test never has to be repeated.
	 *
	 * A section is omitted whenever its 16 block ids are all air, which drops
	 * that section's 8 metadata bytes along with it. Metadata attached to air is
	 * meaningless (the client renders nothing there) and this is exactly what
	 * the vanilla 0.8 server does, so nothing is lost.
	 */
	private static function buildColumnStream(string $blockIds, string $blockData) : string{
		$emptySlice = \str_repeat("\x00", self::SECTION_HEIGHT);
		$columnLength = self::SECTIONS * self::SECTION_HEIGHT; //128
		$parts = [];

		for($j = 0; $j < self::COLUMNS; ++$j){
			$x = $j & 0x0f;
			$z = $j >> 4;
			$idColumn = ($x << 11) + ($z << 7);
			$metaColumn = ($x << 10) + ($z << 6);

			//One 128-byte read per column instead of eight 16-byte reads: the
			//column is contiguous in the column-major source, so this is a
			//single memcpy for everything the loop below needs.
			$column = \substr($blockIds, $idColumn, $columnLength);

			//rtrim runs in C and returns the column stripped of its trailing
			//air, so its length is the height of the topmost solid block. Every
			//section above that is pure air and needs no emptiness test at all
			//- on ordinary terrain that skips half the checks outright.
			$used = \strlen(\rtrim($column, "\x00"));
			if($used === 0){
				//All-air column: the flag byte alone tells the client to skip it.
				$parts[] = "\x00";
				continue;
			}
			$topSection = ($used - 1) >> 4;

			//Flag this column on its own. Earlier revisions computed one
			//chunk-wide mask and reused it for all 256 columns, so a section
			//touched by a handful of columns still cost 24 bytes in each of
			//the other ~250. Computing it per column is what the format
			//actually allows: the client reads one flag byte per column and
			//only then walks that column's sections.
			$flag = 0;
			for($section = 0; $section <= $topSection; ++$section){
				if(\substr($column, $section << 4, self::SECTION_HEIGHT) !== $emptySlice){
					$flag |= 1 << $section;
				}
			}

			$part = \chr($flag);
			for($section = 0; $section <= $topSection; ++$section){
				if(($flag & (1 << $section)) === 0){
					continue;
				}
				//批量拷贝 16 字节整段，避免逐字节追加（快约一个数量级）
				$part .= \substr($column, $section << 4, self::SECTION_HEIGHT);
				//8 bytes, each holding the metadata of y and y + 1 in that order
				$part .= \substr($blockData, $metaColumn + ($section << 3), 8);
			}
			$parts[] = $part;
		}

		return \implode("", $parts);
	}

	/**
	 * Anvil chunks store the payload per 128-block layer instead of per column.
	 * Reorder it so buildColumnStream() can index it the same way.
	 */
	private static function columnizeLayeredPayload(string $payload) : string{
		$blockIds = substr($payload, 0, self::BLOCK_IDS_LENGTH);
		$blockData = substr($payload, self::BLOCK_IDS_LENGTH, self::HALF_ARRAY_LENGTH);
		$skyLight = substr($payload, self::BLOCK_IDS_LENGTH + self::HALF_ARRAY_LENGTH, self::HALF_ARRAY_LENGTH);
		$blockLight = substr($payload, self::BLOCK_IDS_LENGTH + (self::HALF_ARRAY_LENGTH * 2), self::HALF_ARRAY_LENGTH);

		$orderedIds = "";
		$orderedData = "";
		$orderedSkyLight = "";
		$orderedLight = "";

		for($x = 0; $x < 16; ++$x){
			for($z = 0; $z < 16; ++$z){
				$orderedIds .= self::getLayeredColumn($blockIds, $x, $z);
				$orderedData .= self::getLayeredHalfColumn($blockData, $x, $z);
				$orderedSkyLight .= self::getLayeredHalfColumn($skyLight, $x, $z);
				$orderedLight .= self::getLayeredHalfColumn($blockLight, $x, $z);
			}
		}

		return $orderedIds . $orderedData . $orderedSkyLight . $orderedLight . substr($payload, self::LIGHT_END_OFFSET);
	}

	private static function getLayeredColumn(string $data, int $x, int $z) : string{
		$column = "";
		$i = ($z << 4) + $x;
		for($y = 0; $y < 128; ++$y){
			$column .= $data[($y << 8) + $i];
		}

		return $column;
	}

	/**
	 * Layered half arrays index (x, z, y) at (y << 7) + (z << 3) + (x >> 1) and
	 * pick the nibble by x parity, so one column occupies 64 bytes that hold two
	 * y values each. Column-major output pairs y and y + 1 into one byte instead,
	 * hence the nibble reshuffle.
	 */
	private static function getLayeredHalfColumn(string $data, int $x, int $z) : string{
		$column = "";
		$i = ($z << 3) + ($x >> 1);
		if(($x & 1) === 0){
			for($y = 0; $y < 128; $y += 2){
				$low = \ord($data[($y << 7) + $i]) & 0x0f;
				$high = (\ord($data[(($y + 1) << 7) + $i]) & 0x0f) << 4;
				$column .= \chr($low | $high);
			}
		}else{
			for($y = 0; $y < 128; $y += 2){
				$low = (\ord($data[($y << 7) + $i]) & 0xf0) >> 4;
				$high = \ord($data[(($y + 1) << 7) + $i]) & 0xf0;
				$column .= \chr($low | $high);
			}
		}

		return $column;
	}
}
