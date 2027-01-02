<?php

/*
 * Java Edition 协议二进制读写工具（VarInt / String / 数值 / Position / UUID）
 */

namespace pocketmine\network\java\protocol;

class JavaBinary{

	/**
	 * 写入无符号 VarInt
	 */
	public static function writeVarInt(int $value) : string{
		$out = "";
		$value &= 0xFFFFFFFF;
		do{
			$temp = $value & 0x7F;
			$value >>= 7;
			if($value !== 0){
				$temp |= 0x80;
			}
			$out .= \chr($temp);
		}while($value !== 0);

		return $out;
	}

	/**
	 * 读取无符号 VarInt
	 */
	public static function readVarInt(string $buffer, int &$offset) : int{
		$result = 0;
		$shift = 0;
		do{
			if($offset >= \strlen($buffer)){
				throw new \InvalidArgumentException("读取 VarInt 时缓冲区越界");
			}
			$byte = \ord($buffer[$offset++]);
			$result |= ($byte & 0x7F) << $shift;
			$shift += 7;
			if($shift > 35){
				throw new \InvalidArgumentException("VarInt 过长");
			}
		}while(($byte & 0x80) !== 0);

		return $result;
	}

	public static function writeString(string $value) : string{
		return self::writeVarInt(\strlen($value)) . $value;
	}

	public static function readString(string $buffer, int &$offset) : string{
		$len = self::readVarInt($buffer, $offset);
		if($len < 0 or $offset + $len > \strlen($buffer)){
			throw new \InvalidArgumentException("读取字符串越界: len=$len");
		}
		$str = \substr($buffer, $offset, $len);
		$offset += $len;

		return $str;
	}

	public static function writeBool(bool $value) : string{
		return $value ? "\x01" : "\x00";
	}

	public static function readBool(string $buffer, int &$offset) : bool{
		return \ord($buffer[$offset++]) !== 0;
	}

	public static function writeByte(int $value) : string{
		return \chr($value & 0xFF);
	}

	public static function readByte(string $buffer, int &$offset) : int{
		$v = \ord($buffer[$offset++]);
		return $v > 127 ? $v - 256 : $v;
	}

	public static function writeUnsignedByte(int $value) : string{
		return \chr($value & 0xFF);
	}

	public static function readUnsignedByte(string $buffer, int &$offset) : int{
		return \ord($buffer[$offset++]);
	}

	public static function writeShort(int $value) : string{
		return \pack("n", $value & 0xFFFF);
	}

	public static function readShort(string $buffer, int &$offset) : int{
		$v = \unpack("n", \substr($buffer, $offset, 2))[1];
		$offset += 2;
		return $v > 32767 ? $v - 65536 : $v;
	}

	public static function writeUnsignedShort(int $value) : string{
		return \pack("n", $value & 0xFFFF);
	}

	public static function readUnsignedShort(string $buffer, int &$offset) : int{
		$v = \unpack("n", \substr($buffer, $offset, 2))[1];
		$offset += 2;
		return $v;
	}

	public static function writeInt(int $value) : string{
		return \pack("N", $value & 0xFFFFFFFF);
	}

	public static function readInt(string $buffer, int &$offset) : int{
		$v = \unpack("N", \substr($buffer, $offset, 4))[1];
		$offset += 4;
		return $v > 0x7FFFFFFF ? $v - 0x100000000 : $v;
	}

	public static function writeLong(int $value) : string{
		return \pack("J", $value & 0x7FFFFFFFFFFFFFFF);
	}

	public static function readLong(string $buffer, int &$offset) : int{
		$v = \unpack("J", \substr($buffer, $offset, 8))[1];
		$offset += 8;
		return $v;
	}

	public static function writeFloat(float $value) : string{
		return \pack("G", $value);
	}

	public static function readFloat(string $buffer, int &$offset) : float{
		$v = \unpack("G", \substr($buffer, $offset, 4))[1];
		$offset += 4;
		return $v;
	}

	public static function writeDouble(float $value) : string{
		return \pack("E", $value);
	}

	public static function readDouble(string $buffer, int &$offset) : float{
		$v = \unpack("E", \substr($buffer, $offset, 8))[1];
		$offset += 8;
		return $v;
	}

	/**
	 * Java 1.8.9 的 Position 编码：单个 long，x(26) y(12) z(26) 带符号。
	 * PHP int64 无法安全承载无符号 64 位，故拆成两个 32 位段打包。
	 */
	/**
	 * Encode a 1.8.9 (protocol 47) "Position" field used by Player Digging,
	 * Player Block Placement, S05 Spawn Position and S23 Block Change: the
	 * 64-bit packed-long layout (8 bytes total), with X in the high 26 bits,
	 * Y in the middle 12 bits and Z in the low 26 bits. This is exactly
	 * BlockPos.asLong() / BlockPos.fromLong() from Mojang's 1.8.9 client
	 * (net.minecraft.util.BlockPos). Sending any other length here causes
	 * the client to close the connection with
	 * "Packet ... was larger than I expected, found N bytes extra whilst
	 * reading packet 5" -- the S05 Spawn Position crashes immediately at
	 * login with N = 4 if the writer accidentally emits three Ints
	 * (12 bytes) instead of one Long.
	 */
	public static function writePosition(int $x, int $y, int $z) : string{
		$hi = (($x & 0x3FFFFFF) << 6) | (($y >> 6) & 0x3F);
		$lo = (($y & 0x3F) << 26) | ($z & 0x3FFFFFF);

		return \pack("N2", $hi & 0xFFFFFFFF, $lo & 0xFFFFFFFF);
	}

	/**
	 * Encode the clientbound Spawn Position (0x05) field for 1.8.9.
	 *
	 * The Location on this packet IS a "Position" type -- exactly the same
	 * 8-byte packed-long layout as writePosition(). Earlier revisions of
	 * this file accidentally wrote three Ints (12 bytes) here; that
	 * mis-framed the packet and the client closed the connection on login
	 * with "Packet ... was larger than I expected, found 4 bytes extra
	 * whilst reading packet 5" (12 - 8 = 4). Kept as a separate function so
	 * the call sites around the spawn flow stay readable.
	 */
	public static function writeSpawnPosition(int $x, int $y, int $z) : string{
		return self::writePosition($x, $y, $z);
	}

	/**
	 * Decode a 1.8.9 (protocol 47) "Position" field: the 64-bit packed-long
	 * layout (8 bytes total). Used by Player Digging and Player Block
	 * Placement. See writePosition() for the bit layout.
	 */
	public static function readPosition(string $buffer, int &$offset) : array{
		$hi = \unpack("N", \substr($buffer, $offset, 4))[1];
		$lo = \unpack("N", \substr($buffer, $offset + 4, 4))[1];
		$offset += 8;

		$x = ($hi >> 6) & 0x3FFFFFF;
		if($x >= 0x2000000){
			$x -= 0x4000000;
		}
		$y = (($hi & 0x3F) << 6) | ($lo >> 26);
		// y is a 12-bit signed value, so sign-extend negative coordinates
		if($y >= 0x800){
			$y -= 0x1000;
		}
		$z = $lo & 0x3FFFFFF;
		if($z >= 0x2000000){
			$z -= 0x4000000;
		}

		return [$x, $y, $z];
	}

	/**
	 * UUID 二进制（16 字节，大端）原样发送
	 */
	public static function writeUUID(string $uuidBinary) : string{
		if(\strlen($uuidBinary) !== 16){
			$uuidBinary = \pocketmine\utils\UUID::fromString($uuidBinary)->toBinary();
		}

		return $uuidBinary;
	}

	/**
	 * 拼接多个包的负载（每个包以包 ID 字节开头）
	 */
	public static function writePacket(string $id, string $payload) : string{
		return \chr($id) . $payload;
	}
}
