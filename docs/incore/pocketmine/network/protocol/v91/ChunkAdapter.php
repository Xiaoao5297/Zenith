<?php

namespace pocketmine\network\protocol\v91;

use pocketmine\nbt\NBT;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\nbt\tag\Tag;
use pocketmine\network\protocol\FullChunkDataPacket as CurrentFullChunkDataPacket;

/**
 * Converts modern (0.12+) chunk payloads into the 0.10 chunk format.
 *
 * Modern payload (ORDER_COLUMNS):
 *   blockIds(32768) . blockData(16384) . skyLight(16384) . blockLight(16384) .
 *   heightMap(256) . biomeColors(1024) . extraData(4 + 6n) . tileNBT
 *
 * 0.10 payload:
 *   zlib_deflate(
 *     LInt chunkX . LInt chunkZ .
 *     blockIds(32768) . blockData(16384) . skyLight(16384) . blockLight(16384) .
 *     biomeIds(256) . biomeColors(1024) . tileNBT
 *   )
 */
final class ChunkAdapter{

	private const BLOCK_IDS_LENGTH = 32768;
	private const HALF_ARRAY_LENGTH = 16384;
	private const HEIGHT_MAP_LENGTH = 256;
	private const BIOME_COLORS_LENGTH = 1024;
	private const LIGHT_END_OFFSET = self::BLOCK_IDS_LENGTH + (self::HALF_ARRAY_LENGTH * 3);
	private const BIOME_END_OFFSET = self::LIGHT_END_OFFSET + self::HEIGHT_MAP_LENGTH + self::BIOME_COLORS_LENGTH;
	private const LEGACY_TILE_CHEST = "Chest";
	private const LEGACY_TILE_SIGN = "Sign";
	private const DEFAULT_BIOME = 1; //Plains
	private const COMPRESSION_LEVEL = 8;

	private function __construct(){
	}

	public static function adaptPayload(string $payload, int $ordering = CurrentFullChunkDataPacket::ORDER_COLUMNS, int $chunkX = 0, int $chunkZ = 0) : string{
		if(strlen($payload) < self::BIOME_END_OFFSET){
			return $payload;
		}

		if($ordering === CurrentFullChunkDataPacket::ORDER_LAYERED){
			$payload = self::columnizeLayeredPayload($payload);
		}

		$blockIds = substr($payload, 0, self::BLOCK_IDS_LENGTH);
		$blockData = substr($payload, self::BLOCK_IDS_LENGTH, self::HALF_ARRAY_LENGTH);
		$skyLight = substr($payload, self::BLOCK_IDS_LENGTH + self::HALF_ARRAY_LENGTH, self::HALF_ARRAY_LENGTH);
		$blockLight = substr($payload, self::BLOCK_IDS_LENGTH + (self::HALF_ARRAY_LENGTH * 2), self::HALF_ARRAY_LENGTH);
		$biomeColors = substr($payload, self::LIGHT_END_OFFSET + self::HEIGHT_MAP_LENGTH, self::BIOME_COLORS_LENGTH);
		$tail = substr($payload, self::BIOME_END_OFFSET);

		$biomeIds = self::buildBiomeIds($biomeColors);
		$tiles = self::sanitizeTileEntityData($tail, $chunkX, $chunkZ);

		$ordered = \pack("V", $chunkX) . \pack("V", $chunkZ) .
			$blockIds . $blockData . $skyLight . $blockLight .
			$biomeIds . $biomeColors . $tiles;

		$compressed = \zlib_encode($ordered, ZLIB_ENCODING_DEFLATE, self::COMPRESSION_LEVEL);
		return $compressed === false ? $ordered : $compressed;
	}

	private static function buildBiomeIds(string $biomeColors) : string{
		$colors = \unpack("N*", $biomeColors);
		if($colors === false){
			return \str_repeat(\chr(self::DEFAULT_BIOME), 256);
		}

		$ids = "";
		for($i = 1; $i <= 256; ++$i){
			$ids .= \chr(((int) ($colors[$i] ?? 0) >> 24) & 0xff);
		}

		return $ids;
	}

	private static function sanitizeTileEntityData(string $tileData, int $chunkX, int $chunkZ) : string{
		if($tileData === ""){
			return "";
		}

		// Skip the block-extra-data section (count + entries) if present.
		if(strlen($tileData) >= 4 and \ord($tileData[0]) !== NBT::TAG_Compound){
			$countData = \unpack("Vcount", substr($tileData, 0, 4));
			if($countData !== false){
				$count = (int) $countData["count"];
				if($count >= 0 and $count <= 0x7fffffff and (4 + ($count * 6)) <= strlen($tileData)){
					$tileData = substr($tileData, 4 + ($count * 6));
				}
			}
		}

		if($tileData === "" or \ord($tileData[0]) !== NBT::TAG_Compound){
			return "";
		}

		$tags = self::readTileEntityTags($tileData);
		if($tags === null){
			return "";
		}

		$filtered = [];
		foreach($tags as $tag){
			if($tag instanceof CompoundTag){
				$legacyTag = self::toLegacyTileEntityTag($tag, $chunkX, $chunkZ);
				if($legacyTag !== null){
					$filtered[] = $legacyTag;
				}
			}
		}

		if(count($filtered) === 0){
			return "";
		}

		$nbt = new NBT(NBT::LITTLE_ENDIAN);
		$nbt->setData($filtered);
		$data = $nbt->write();

		return $data === false ? "" : $data;
	}

	private static function readTileEntityTags(string $tileData) : ?array{
		try{
			set_error_handler(static function($severity, $message, $file, $line){
				throw new \ErrorException($message, 0, $severity, $file, $line);
			});
			$nbt = new NBT(NBT::LITTLE_ENDIAN);
			$nbt->read($tileData, true);
			$data = $nbt->getData();
			if($data instanceof CompoundTag){
				return [$data];
			}
			if(!is_array($data)){
				return null;
			}
			$tags = [];
			foreach($data as $tag){
				if(!($tag instanceof CompoundTag)){
					return null;
				}
				$tags[] = $tag;
			}

			return $tags;
		}catch(\Throwable $e){
			return null;
		}finally{
			restore_error_handler();
		}
	}

	private static function toLegacyTileEntityTag(CompoundTag $tag, int $chunkX, int $chunkZ) : ?CompoundTag{
		$id = self::stringValue($tag, "id");
		if($id !== self::LEGACY_TILE_CHEST and $id !== self::LEGACY_TILE_SIGN){
			return null;
		}

		$x = self::intValue($tag, "x");
		$y = self::intValue($tag, "y");
		$z = self::intValue($tag, "z");
		if($x === null or $y === null or $z === null){
			return null;
		}
		if($y < 0 or $y >= 128){
			return null;
		}
		if(($x >> 4) !== $chunkX or ($z >> 4) !== $chunkZ){
			return null;
		}

		if($id === self::LEGACY_TILE_CHEST){
			$tags = [
				new StringTag("id", self::LEGACY_TILE_CHEST),
				new IntTag("x", $x),
				new IntTag("y", $y),
				new IntTag("z", $z)
			];
			$pairX = self::intValue($tag, "pairx");
			$pairZ = self::intValue($tag, "pairz");
			if($pairX !== null and $pairZ !== null){
				$tags[] = new IntTag("pairx", $pairX);
				$tags[] = new IntTag("pairz", $pairZ);
			}

			return new CompoundTag("", $tags);
		}

		return new CompoundTag("", [
			new StringTag("id", self::LEGACY_TILE_SIGN),
			new StringTag("Text1", self::stringValue($tag, "Text1")),
			new StringTag("Text2", self::stringValue($tag, "Text2")),
			new StringTag("Text3", self::stringValue($tag, "Text3")),
			new StringTag("Text4", self::stringValue($tag, "Text4")),
			new IntTag("x", $x),
			new IntTag("y", $y),
			new IntTag("z", $z)
		]);
	}

	private static function intValue(CompoundTag $tag, string $name) : ?int{
		if(!isset($tag->{$name}) or !($tag->{$name} instanceof Tag)){
			return null;
		}

		$value = $tag->{$name}->getValue();
		if(is_array($value) or is_object($value)){
			return null;
		}

		return (int) $value;
	}

	private static function stringValue(CompoundTag $tag, string $name) : string{
		if(!isset($tag->{$name}) or !($tag->{$name} instanceof Tag)){
			return "";
		}

		$value = $tag->{$name}->getValue();
		return is_array($value) or is_object($value) ? "" : (string) $value;
	}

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
				$low = ord($data[($y << 7) + $i]) & 0x0f;
				$high = (ord($data[(($y + 1) << 7) + $i]) & 0x0f) << 4;
				$column .= chr($low | $high);
			}
		}else{
			for($y = 0; $y < 128; $y += 2){
				$low = (ord($data[($y << 7) + $i]) & 0xf0) >> 4;
				$high = ord($data[(($y + 1) << 7) + $i]) & 0xf0;
				$column .= chr($low | $high);
			}
		}

		return $column;
	}
}
