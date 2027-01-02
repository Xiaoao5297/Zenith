<?php

/*
 * 区块转换：核心列式 chunk payload -> Java 1.8.9 Chunk Data (0x21) 负载
 *
 * 核心 payload (ORDER_COLUMNS，见 Level::buildChunkSendPayload)：
 *   blockIds(32768, 列主序 (x<<11)|(z<<7)|y) . blockData(16384, nibble) .
 *   skyLight(16384) . blockLight(16384) . heightMap(256) . biomeColors(1024)
 *   注意：skyLight 在第三段、blockLight 在第四段（0.14 核心事实顺序）。
 *
 * Java 1.8.9 Chunk Data（S21PacketChunkData，0x21，protocol 47）的 data[] 布局，
 * 逐行对照 vanilla 1.8.9 客户端源码 S21PacketChunkData.getExtractedData() 与
 * Chunk.fillChunk()，两者必须完全一致：
 *
 *   1) 先写「全部」section 的方块数据：每个 section 4096 个方块，
 *      每个方块 2 字节小端（char = (blockId << 4) | meta），共 8192 字节；
 *   2) 再写「全部」section 的 blockLight：每个 section 2048 字节 nibble；
 *   3) 再写「全部」section 的 skyLight：每个 section 2048 字节 nibble
 *      （仅当维度有天空，主世界恒有）；
 *   4) 最后写 biomes：整个区块 256 字节（仅当 groundUpContinuous）。
 *
 *   即 data 是「按类型分组」，不是「一个 section 的块+光+光」这样交错排列：
 *       [block(s0)][block(s1)]... [blocklight(s0)][blocklight(s1)]...
 *       [skylight(s0)][skylight(s1)]... [biomes 256]
 *
 *   总长度由 vanilla 的 S21PacketChunkData.func_180737_a() 给出：
 *       bitCount * (4096 * 2) + bitCount * 2048 + bitCount * 2048 + 256
 *     = bitCount * 12288 + 256
 *
 * 历史坑（别再踩回来）：
 *   - 方块数据不是「4096 字节 ID + 2048 字节 meta nibble」，那是 1.7.10 的
 *     LSB/MSB 写法；1.8 起 ExtendedBlockStorage 用 char[]，每方块固定 2 字节。
 *     发 1 字节会让客户端把 meta、光照当成方块 ID 读，区块彻底错乱。
 *   - 分组顺序也不能交错，fillChunk() 是三轮独立 for 循环。
 */

namespace pocketmine\network\java\translator;

use pocketmine\network\protocol\FullChunkDataPacket;

class ChunkConverter{

	private const BLOCK_IDS_LENGTH = 32768;
	private const HALF_ARRAY_LENGTH = 16384;
	private const SKY_LIGHT_OFFSET = self::BLOCK_IDS_LENGTH + self::HALF_ARRAY_LENGTH; // 第三段 = skyLight
	private const BLOCK_LIGHT_OFFSET = self::BLOCK_IDS_LENGTH + (self::HALF_ARRAY_LENGTH * 2); // 第四段 = blockLight
	private const LIGHT_END_OFFSET = self::BLOCK_IDS_LENGTH + (self::HALF_ARRAY_LENGTH * 3);

	private const JAVA_SECTIONS = 16; // 1.8 世界高 256 格 = 16 个 section

	/** 每个 section 在 data[] 中占用的字节数：4096 方块 * 2 + 2048 方块光 + 2048 天空光 */
	private const JAVA_SECTION_BYTES = 12288;

	/** @var int[]|null 核心方块 ID -> Java 方块编码基准值 (id << 4)，懒加载 */
	private static $idBaseTable = null;

	/** @var string[]|null Java 方块编码值 -> 2 字节小端字符串，懒加载 */
	private static $charTable = null;

	/**
	 * vanilla S21PacketChunkData.func_180737_a()：给定 section 数，data[] 应有的字节数
	 * （主世界有天空 + groundUpContinuous 携带 biomes）。
	 */
	public static function expectedDataLength(int $sectionCount) : int{
		return ($sectionCount * self::JAVA_SECTION_BYTES) + 256;
	}

	/**
	 * @return array{0: string, 1: int} [chunkData, primaryBitMask]
	 */
	public static function convert(string $payload, int $ordering = FullChunkDataPacket::ORDER_COLUMNS) : array{
		if(\strlen($payload) < self::LIGHT_END_OFFSET){
			return ["", 0];
		}

		if($ordering === FullChunkDataPacket::ORDER_LAYERED){
			$payload = self::columnizeLayeredPayload($payload);
		}

		$blockIds = \substr($payload, 0, self::BLOCK_IDS_LENGTH);
		$blockData = \substr($payload, self::BLOCK_IDS_LENGTH, self::HALF_ARRAY_LENGTH);
		$skyLight = \substr($payload, self::SKY_LIGHT_OFFSET, self::HALF_ARRAY_LENGTH);
		$blockLight = \substr($payload, self::BLOCK_LIGHT_OFFSET, self::HALF_ARRAY_LENGTH);

		// The 1.8 client treats light as server-authoritative (it does NOT
		// recompute skylight). When the core provides no skylight at all
		// (all zeros), 1.8.9 renders every block pitch black -- which looks
		// exactly like "blocks are not rendering". Fill skylight with 15 so
		// the terrain is always visible.
		if($skyLight === \str_repeat("\x00", self::HALF_ARRAY_LENGTH)){
			$skyLight = \str_repeat("\xff", self::HALF_ARRAY_LENGTH);
		}

		// 核心区块高 128 = 8 个 section；128-255 由客户端视为空气
		$sectionCount = (int) (\strlen($blockIds) / 4096);
		if($sectionCount > self::JAVA_SECTIONS){
			$sectionCount = self::JAVA_SECTIONS;
		}

		$bitMask = 0;
		$sections = [];
		for($section = 0; $section < $sectionCount; ++$section){
			if(!self::sectionHasContent($blockIds, $section)){
				continue;
			}
			$bitMask |= 1 << $section;
			$sections[] = $section;
		}

		if($bitMask === 0){
			return ["", 0];
		}

		// 在把 sectionHasContent 之外再做一次"经 BlockConverter 兜底后是否仍全 0"
		// 的过滤：PE 特有方块（247/246 等）会被改成 air，如果整个 section 兜底后
		// 没有非空方块，就不要把它写进 bitMask，避免把"实际空区块"伪装成有效区块。
		$surviving = [];
		foreach($sections as $section){
			if(!self::sectionSurvivesConvert($blockIds, $section)){
				continue;
			}
			$surviving[] = $section;
		}
		if($surviving === []){
			return ["", 0];
		}
		$sections = $surviving;
		$bitMask = 0;
		foreach($sections as $section){
			$bitMask |= 1 << $section;
		}

		// 分组顺序 = vanilla：先全部方块，再全部方块光，再全部天空光
		$blocks = "";
		$lights = "";
		$skies = "";
		foreach($sections as $section){
			$blocks .= self::buildSectionBlocks($blockIds, $blockData, $section);
		}
		foreach($sections as $section){
			$lights .= self::buildSectionNibbles($blockLight, $section);
		}
		foreach($sections as $section){
			$skies .= self::buildSectionNibbles($skyLight, $section);
		}

		// 生物群系：核心 payload 只带颜色，按平原(1)近似；客户端仅用于着色/音效
		$biomes = \str_repeat("\x01", 256);

		return [$blocks . $lights . $skies . $biomes, $bitMask];
	}

	private static function sectionHasContent(string $blockIds, int $section) : bool{
		$baseY = $section << 4;
		for($z = 0; $z < 16; ++$z){
			$colBase = $z << 7;
			for($y = 0; $y < 16; ++$y){
				$offset = $colBase | ($baseY + $y);
				for($x = 0; $x < 16; ++$x){
					if($blockIds[($x << 11) | $offset] !== "\x00"){
						return true;
					}
				}
			}
		}

		return false;
	}

	/**
	 * 经 BlockConverter 兜底转换后，本 section 是否仍至少有一个非 air 方块。
	 * 用于把 PE 特有方块（247、246 等被兜底成 air）的 section 从位掩码中剔除。
	 */
	private static function sectionSurvivesConvert(string $blockIds, int $section) : bool{
		$base = self::idBaseTable();
		$baseY = $section << 4;
		for($z = 0; $z < 16; ++$z){
			$colBase = $z << 7;
			for($y = 0; $y < 16; ++$y){
				$offset = $colBase | ($baseY + $y);
				for($x = 0; $x < 16; ++$x){
					if($base[\ord($blockIds[($x << 11) | $offset])] !== 0){
						return true;
					}
				}
			}
		}

		return false;
	}

	/**
	 * 一个 section 的方块数据：4096 个 2 字节小端 char（(blockId << 4) | meta），
	 * 索引顺序 (y<<8)|(z<<4)|x，共 8192 字节。
	 */
	private static function buildSectionBlocks(string $blockIds, string $blockData, int $section) : string{
		$baseY = $section << 4;
		$base = self::idBaseTable();
		$chars = self::charTable();

		$out = "";
		for($y = 0; $y < 16; ++$y){
			$wy = $baseY + $y;
			// 核心 nibble 中 y 的半字节位置在一整列里固定，先算好
			$nibbleShift = ($wy & 1) === 0 ? 0 : 4;
			$nibbleMask = 0x0F << $nibbleShift;
			for($z = 0; $z < 16; ++$z){
				$colBase = ($z << 7) | $wy;      // blockIds 索引 = (x<<11) | colBase
				$dataBase = ($z << 6) + ($wy >> 1); // blockData 索引 = (x<<10) + dataBase
				for($x = 0; $x < 16; ++$x){
					$id = \ord($blockIds[($x << 11) | $colBase]);
					$meta = (\ord($blockData[($x << 10) + $dataBase]) & $nibbleMask) >> $nibbleShift;
					$out .= $chars[$base[$id] | $meta];
				}
			}
		}

		return $out;
	}

	/**
	 * 一个 section 的光照数据（blockLight 或 skyLight）：2048 字节 nibble 数组。
	 */
	private static function buildSectionNibbles(string $source, int $section) : string{
		$baseY = $section << 4;
		$out = "";
		for($y = 0; $y < 16; ++$y){
			$wy = $baseY + $y;
			for($z = 0; $z < 16; ++$z){
				$out .= self::buildNibbleRow($source, $z, $wy);
			}
		}

		return $out;
	}

	/**
	 * 一个 Java nibble 行（16 个 x → 8 字节，x 偶低 4 位 / 奇高 4 位）。
	 */
	private static function buildNibbleRow(string $source, int $z, int $y) : string{
		$row = "";
		for($i = 0; $i < 16; $i += 2){
			$lo = self::getCoreNibble($source, $i, $z, $y);
			$hi = self::getCoreNibble($source, $i + 1, $z, $y);
			$row .= \chr($lo | ($hi << 4));
		}

		return $row;
	}

	/**
	 * 读取核心 nibble 数组（meta / light）里 (x, z, y) 位置的值。
	 * 核心 nibble 为列主序，字节索引 = (x<<10)|(z<<6)|(y>>1)，
	 * y 偶数在低 4 位，y 奇数在高 4 位。
	 */
	private static function getCoreNibble(string $source, int $x, int $z, int $y) : int{
		$byteIndex = ($x << 10) + ($z << 6) + ($y >> 1);
		$byte = \ord($source[$byteIndex]);

		return ($y & 1) === 0 ? ($byte & 0x0F) : ($byte >> 4);
	}

	/**
	 * 核心方块 ID -> Java 方块编码基准值 (id << 4)，已处理 PE 特有方块与越界兜底。
	 *
	 * @return int[]
	 */
	private static function idBaseTable() : array{
		if(self::$idBaseTable === null){
			$table = [];
			for($id = 0; $id < 256; ++$id){
				$table[$id] = BlockConverter::toJava($id, 0);
			}
			self::$idBaseTable = $table;
		}

		return self::$idBaseTable;
	}

	/**
	 * Java 方块编码值 -> 2 字节小端字符串（vanilla 的 char 低字节在前）。
	 *
	 * @return string[]
	 */
	private static function charTable() : array{
		if(self::$charTable === null){
			$table = [];
			for($value = 0; $value < 4096; ++$value){
				$table[$value] = \chr($value & 0xFF) . \chr(($value >> 8) & 0xFF);
			}
			self::$charTable = $table;
		}

		return self::$charTable;
	}

	/**
	 * Anvil 层主序 payload -> 列主序（与 0.8 适配器相反方向）。
	 * anvil 布局：blocks=(y<<8)|(z<<4)|x、nibble 字节=(y<<7)|(z<<3)|(x>>1)
	 * 且 x 偶数在低 4 位。
	 */
	private static function columnizeLayeredPayload(string $payload) : string{
		$blockIds = \substr($payload, 0, self::BLOCK_IDS_LENGTH);
		$blockData = \substr($payload, self::BLOCK_IDS_LENGTH, self::HALF_ARRAY_LENGTH);
		$skyLight = \substr($payload, self::SKY_LIGHT_OFFSET, self::HALF_ARRAY_LENGTH);
		$blockLight = \substr($payload, self::BLOCK_LIGHT_OFFSET, self::HALF_ARRAY_LENGTH);

		$orderedIds = "";
		$orderedData = "";
		$orderedLight = "";
		$orderedSky = "";

		for($x = 0; $x < 16; ++$x){
			for($z = 0; $z < 16; ++$z){
				$i = ($z << 4) + $x;
				$col = "";
				for($y = 0; $y < 128; ++$y){
					$col .= $blockIds[($y << 8) + $i];
				}
				$orderedIds .= $col;
				$orderedData .= self::layeredHalfColumn($blockData, $x, $z);
				$orderedLight .= self::layeredHalfColumn($blockLight, $x, $z);
				$orderedSky .= self::layeredHalfColumn($skyLight, $x, $z);
			}
		}

		// 输出与核心 COLUMNS payload 约定一致：ids.data.skyLight.blockLight
		return $orderedIds . $orderedData . $orderedSky . $orderedLight . \substr($payload, self::LIGHT_END_OFFSET);
	}

	private static function layeredHalfColumn(string $data, int $x, int $z) : string{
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
