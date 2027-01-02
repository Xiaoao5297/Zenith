<?php

/*
 * 核心出站包手工解码器（Java 互通专用）
 *
 * 背景：核心的下列出站包只实现了 encode()，decode() 是空方法（服务器从来
 * 不需要解自己的出站包）。但 Java 互通的 batch 解包链路
 * （BatchPacket -> 逐包 decode -> Translator 翻译）必须把这些包的字段还原
 * 出来——之前 decode() 拿到的是全 null 字段：
 *   - FullChunkDataPacket：区块数据 100% 被丢弃（无法显示区块的直接原因）
 *   - UpdateBlockPacket：方块变更丢失（无法渲染方块破坏/放置）
 *   - RemoveEntity/RemovePlayer/AddItemEntity/MobEffect/MoveEntity/
 *     SetEntityMotion：实体数据丢失或变成错误值（eid=0、坐标 0,0,0）
 *   - PlayerList/LevelEvent/Explode/UpdateAttributes：Tab 列表、音效粒子、
 *     爆炸、属性同步全部丢失
 *
 * 本类按核心 encode() 的字节格式逐字段手工还原，不改动核心 protocol 类。
 * 调用前置条件：包已 setBuffer($raw, 1)（buffer[0] 是 pid，字段从 offset=1
 * 开始）——与 JavaInterface::decodeCorePacket 的准备流程一致，所以这里
 * 直接使用 BinaryStream 的 offset 感知读取方法。
 *
 * 格式来源（核心 encode() 事实）：
 *   FullChunkDataPacket:  [pid] int32 chunkX, int32 chunkZ, u8 order,
 *                         int32 dataLen, data(dataLen 字节)
 *   UpdateBlockPacket:    [pid] int32 count,
 *                         每条: int32 x, int32 z, u8 y, u8 blockId,
 *                               u8 (flags<<4 | meta)
 *                         records = [x, z, y, id, meta, flags]
 *   RemoveEntityPacket:   [pid] int64 eid
 *   RemovePlayerPacket:   [pid] int64 eid, UUID(16 字节)
 *   AddItemEntityPacket:  [pid] int64 eid, slot, float x/y/z, float speedX/Y/Z
 *   MobEffectPacket:      [pid] int64 eid, u8 eventId, u8 effectId,
 *                         u8 amplifier, u8 particles, int32 duration
 *   MoveEntityPacket:     [pid] int32 count,
 *                         每条: int64 eid + float x/y/z/yaw/headYaw/pitch
 *                         entities = [eid, x, y, z, yaw, headYaw, pitch]
 *   SetEntityMotionPacket:[pid] int32 count,
 *                         每条: int64 eid, float motX/Y/Z
 *                         entities = [eid, motX, motY, motZ]
 *   PlayerListPacket:     [pid] u8 type + int32 count + 每条(ADD: UUID+long eid+
 *                         3 个 short-len 字符串；REMOVE: UUID)
 *   LevelEventPacket:     [pid] int16 evid + float x/y/z + int32 data
 *   ExplodePacket:        [pid] float x/y/z + float radius + int32 count +
 *                         每条 i8 x/y/z（records = [[dx,dy,dz],...]）
 *   UpdateAttributesPacket:[pid] int64 eid + int16 count + 每条 float min/max/
 *                         value + short-len name（entries 数组形态）
 */

namespace pocketmine\network\java\translator;

use pocketmine\network\protocol\AddItemEntityPacket;
use pocketmine\network\protocol\ExplodePacket;
use pocketmine\network\protocol\FullChunkDataPacket;
use pocketmine\network\protocol\LevelEventPacket;
use pocketmine\network\protocol\MobEffectPacket;
use pocketmine\network\protocol\MoveEntityPacket;
use pocketmine\network\protocol\PlayerListPacket;
use pocketmine\network\protocol\RemoveEntityPacket;
use pocketmine\network\protocol\RemovePlayerPacket;
use pocketmine\network\protocol\SetEntityMotionPacket;
use pocketmine\network\protocol\UpdateAttributesPacket;
use pocketmine\network\protocol\UpdateBlockPacket;
use pocketmine\utils\UUID;

class CorePacketDecoder{

	/**
	 * 解码核心出站包。仅处理核心 decode() 为空的包类型（其余包核心自带
	 * decode 可用）。
	 *
	 * @return bool 是否执行了手工解码
	 */
	public static function decode($packet) : bool{
		if($packet instanceof FullChunkDataPacket){
			self::decodeFullChunkData($packet);
			return true;
		}

		if($packet instanceof UpdateBlockPacket){
			self::decodeUpdateBlock($packet);
			return true;
		}

		if($packet instanceof RemoveEntityPacket){
			self::decodeRemoveEntity($packet);
			return true;
		}

		if($packet instanceof RemovePlayerPacket){
			self::decodeRemovePlayer($packet);
			return true;
		}

		if($packet instanceof AddItemEntityPacket){
			self::decodeAddItemEntity($packet);
			return true;
		}

		if($packet instanceof MobEffectPacket){
			self::decodeMobEffect($packet);
			return true;
		}

		if($packet instanceof MoveEntityPacket){
			self::decodeMoveEntity($packet);
			return true;
		}

		if($packet instanceof SetEntityMotionPacket){
			self::decodeSetEntityMotion($packet);
			return true;
		}

		if($packet instanceof PlayerListPacket){
			self::decodePlayerList($packet);
			return true;
		}

		if($packet instanceof LevelEventPacket){
			self::decodeLevelEvent($packet);
			return true;
		}

		if($packet instanceof ExplodePacket){
			self::decodeExplode($packet);
			return true;
		}

		if($packet instanceof UpdateAttributesPacket){
			self::decodeUpdateAttributes($packet);
			return true;
		}

		return false;
	}

	/**
	 * FullChunkDataPacket 手工解码（offset 从 pid 之后开始）。
	 */
	public static function decodeFullChunkData(FullChunkDataPacket $packet){
		if(\strlen($packet->buffer) < $packet->offset + 13){ // 4+4+1+4 最小头部
			return;
		}

		$packet->chunkX = $packet->getInt();
		$packet->chunkZ = $packet->getInt();
		$packet->order = $packet->getByte() === FullChunkDataPacket::ORDER_LAYERED
			? FullChunkDataPacket::ORDER_LAYERED
			: FullChunkDataPacket::ORDER_COLUMNS;
		$dataLen = $packet->getInt();
		$remaining = \strlen($packet->buffer) - $packet->offset;
		if($dataLen < 0 or $dataLen > $remaining){
			// 长度不合法：截取剩余全部，避免直接丢弃整块数据
			$dataLen = \max(0, $remaining);
		}
		$packet->data = (string) $packet->get($dataLen);
	}

	/**
	 * UpdateBlockPacket 手工解码。
	 * 还原 records 结构 [x, z, y, blockId, meta, flags]（与核心 sendBlocks
	 * 组装、Translator 读取的顺序保持一致）。
	 */
	public static function decodeUpdateBlock(UpdateBlockPacket $packet){
		$len = \strlen($packet->buffer);
		if($len < $packet->offset + 4){
			$packet->records = [];
			return;
		}

		$count = $packet->getInt();
		if($count < 0 or $count > 4096){
			$count = 0;
		}

		$records = [];
		for($i = 0; $i < $count; ++$i){
			if($packet->offset + 11 > $len){ // 4+4+1+1+1 每条记录长度
				break;
			}
			$x = $packet->getInt();
			$z = $packet->getInt();
			$y = $packet->getByte();
			$blockId = $packet->getByte();
			$fm = $packet->getByte();

			$records[] = [$x, $z, $y, $blockId, $fm & 0x0F, $fm >> 4];
		}

		$packet->records = $records;
	}

	/**
	 * RemoveEntityPacket：int64 eid
	 */
	public static function decodeRemoveEntity(RemoveEntityPacket $packet){
		if(\strlen($packet->buffer) < $packet->offset + 8){
			return;
		}
		$packet->eid = $packet->getLong();
	}

	/**
	 * RemovePlayerPacket：int64 eid + UUID(16 字节)
	 */
	public static function decodeRemovePlayer(RemovePlayerPacket $packet){
		if(\strlen($packet->buffer) < $packet->offset + 8 + 16){
			return;
		}
		$packet->eid = $packet->getLong();
		$packet->clientId = $packet->get(16); // UUID 原始字节（翻译不使用）
	}

	/**
	 * AddItemEntityPacket：int64 eid + slot + 6 个 float。
	 * slot 用核心 0.14（非 legacy）格式：short id, byte count, short damage,
	 * lshort nbtLen, nbt。
	 */
	public static function decodeAddItemEntity(AddItemEntityPacket $packet){
		if(\strlen($packet->buffer) < $packet->offset + 8 + 2){
			return;
		}

		$packet->eid = $packet->getLong();
		try{
			$packet->item = $packet->getSlot(false); // 0.14 slot 格式
		}catch(\Throwable $e){
			return; // slot 异常时放弃后续字段，避免坐标读到垃圾值
		}
		if(\strlen($packet->buffer) < $packet->offset + 24){
			return;
		}
		$packet->x = $packet->getFloat();
		$packet->y = $packet->getFloat();
		$packet->z = $packet->getFloat();
		$packet->speedX = $packet->getFloat();
		$packet->speedY = $packet->getFloat();
		$packet->speedZ = $packet->getFloat();
	}

	/**
	 * MobEffectPacket：int64 eid, u8 eventId, u8 effectId, u8 amplifier,
	 * u8 particles, int32 duration。
	 * eventId：1=添加 2=修改 3=移除（与核心 MobEffectPacket::EVENT_* 一致，
	 * Translator 据此区分效果/移除效果包）。
	 */
	public static function decodeMobEffect(MobEffectPacket $packet){
		if(\strlen($packet->buffer) < $packet->offset + 8 + 4 + 4){
			return;
		}

		$packet->eid = $packet->getLong();
		$packet->eventId = $packet->getByte();
		$packet->effectId = $packet->getByte();
		$packet->amplifier = $packet->getByte();
		$packet->particles = $packet->getByte() !== 0;
		$packet->duration = $packet->getInt();
	}

	/**
	 * MoveEntityPacket：int32 count + 每条 int64 eid + 6 个 float
	 * （x, y, z, yaw, headYaw, pitch —— 每条 32 字节）。
	 * entities = [eid, x, y, z, yaw, headYaw, pitch]
	 */
	public static function decodeMoveEntity(MoveEntityPacket $packet){
		$len = \strlen($packet->buffer);
		if($len < $packet->offset + 4){
			return;
		}

		$count = $packet->getInt();
		if($count < 0 or $count > 512){
			$count = 0;
		}

		$entities = [];
		for($i = 0; $i < $count; ++$i){
			if($packet->offset + 8 + 24 > $len){ // int64 + 6*float
				break;
			}
			$entities[] = [
				$packet->getLong(),
				$packet->getFloat(),
				$packet->getFloat(),
				$packet->getFloat(),
				$packet->getFloat(),
				$packet->getFloat(),
				$packet->getFloat(),
			];
		}

		$packet->entities = $entities;
	}

	/**
	 * SetEntityMotionPacket：int32 count + 每条 int64 eid + 3 个 float。
	 * entities = [eid, motX, motY, motZ]
	 */
	public static function decodeSetEntityMotion(SetEntityMotionPacket $packet){
		$len = \strlen($packet->buffer);
		if($len < $packet->offset + 4){
			return;
		}

		$count = $packet->getInt();
		if($count < 0 or $count > 512){
			$count = 0;
		}

		$entities = [];
		for($i = 0; $i < $count; ++$i){
			if($packet->offset + 8 + 12 > $len){ // int64 + 3*float
				break;
			}
			$entities[] = [
				$packet->getLong(),
				$packet->getFloat(),
				$packet->getFloat(),
				$packet->getFloat(),
			];
		}

		$packet->entities = $entities;
	}

	/**
	 * PlayerListPacket：u8 type + int32 count + 每条：
	 *   ADD:    UUID(16 字节) + int64 eid + short-len name + short-len isSlim + short-len skin
	 *   REMOVE: UUID(16 字节)
	 * entries 还原为与核心 encode 消费结构一致：
	 *   [UUID对象, eid, name, isSlim, skin]
	 * skin is the raw 64x32 / 64x64 RGBA byte blob (the Java skin translator
	 * needs it to build a PNG).
	 */
	public static function decodePlayerList(PlayerListPacket $packet){
		$len = \strlen($packet->buffer);
		if($len < $packet->offset + 5){
			return;
		}

		$packet->type = $packet->getByte();
		$count = $packet->getInt();
		if($count < 0 or $count > 256){
			$count = 0;
		}

		$entries = [];
		try{
			for($i = 0; $i < $count; ++$i){
				$uuid = UUID::fromBinary($packet->get(16));
				if((int) $packet->type === PlayerListPacket::TYPE_ADD){
					$eid = $packet->getLong();
					$name = $packet->getString();
					$isSlim = $packet->getString(); // slim model flag ("Standard"/"SlimAlice" ...)
					$skinLen = $packet->getShort();
					$skin = "";
					if($skinLen > 0 and $skinLen <= 131072){
						$skin = $packet->get($skinLen); // 64x32x4 = 8192 / 64x64x4 = 16384
					}
					$entries[] = [$uuid, $eid, $name, $isSlim, $skin];
				}else{
					$entries[] = [$uuid, 0, "", "", ""];
				}
			}
		}catch(\Throwable $e){
			// 半途数据不完整：保留已成功解析的条目
		}

		$packet->entries = $entries;
	}

	/**
	 * LevelEventPacket：int16 evid + float x/y/z + int32 data
	 */
	public static function decodeLevelEvent(LevelEventPacket $packet){
		if(\strlen($packet->buffer) < $packet->offset + 2 + 12 + 4){
			return;
		}

		$packet->evid = $packet->getShort();
		$packet->x = $packet->getFloat();
		$packet->y = $packet->getFloat();
		$packet->z = $packet->getFloat();
		$packet->data = $packet->getInt();
	}

	/**
	 * ExplodePacket：float x/y/z + float radius + int32 count + 每条 i8 x/y/z。
	 * records = [[dx, dy, dz], ...]（相对坐标，signed byte）。
	 */
	public static function decodeExplode(ExplodePacket $packet){
		$len = \strlen($packet->buffer);
		if($len < $packet->offset + 16){
			return;
		}

		$packet->x = $packet->getFloat();
		$packet->y = $packet->getFloat();
		$packet->z = $packet->getFloat();
		$packet->radius = $packet->getFloat();

		$count = $packet->getInt();
		if($count < 0 or $count > 4096){
			$count = 0;
		}

		$records = [];
		for($i = 0; $i < $count; ++$i){
			if($packet->offset + 3 > $len){
				break;
			}
			$records[] = [self::toSignedByte($packet->getByte()), self::toSignedByte($packet->getByte()), self::toSignedByte($packet->getByte())];
		}

		$packet->records = $records;
	}

	/**
	 * UpdateAttributesPacket：int64 eid + int16 count + 每条：
	 * float minValue + float maxValue + float value + short-len name。
	 * entries = [["name"=>, "minValue"=>, "maxValue"=>, "value"=>], ...]
	 * （核心 Attribute 构造是 private，无法还原成实例，用数组等价表示。）
	 */
	public static function decodeUpdateAttributes(UpdateAttributesPacket $packet){
		$len = \strlen($packet->buffer);
		if($len < $packet->offset + 10){
			return;
		}

		$packet->entityId = $packet->getLong();
		$count = $packet->getShort();
		if($count < 0 or $count > 256){
			$count = 0;
		}

		$entries = [];
		try{
			for($i = 0; $i < $count; ++$i){
				if($packet->offset + 12 + 2 > $len){
					break;
				}
				$minValue = $packet->getFloat();
				$maxValue = $packet->getFloat();
				$value = $packet->getFloat();
				$name = $packet->getString();
				$entries[] = [
					"name" => $name,
					"minValue" => $minValue,
					"maxValue" => $maxValue,
					"value" => $value,
				];
			}
		}catch(\Throwable $e){
		}

		$packet->entries = $entries;
	}

	private static function toSignedByte(int $v) : int{
		return $v > 127 ? $v - 256 : $v;
	}
}
