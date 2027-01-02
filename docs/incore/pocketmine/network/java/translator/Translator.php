<?php

/*
 * 双向翻译器：核心 DataPacket <-> Java 1.8.9 协议包
 *
 * 出站：核心服务器发给玩家的 DataPacket -> Java 包字节流（含包 ID）。
 * 入站：Java 客户端发来的包由 JavaSession 解析后直接构造核心 DataPacket。
 *
 * 重要：本类返回的是「包数组」，每个元素是一个完整的 Java 包
 * （packetId + payload，不含长度前缀）。Java 1.8 协议里每个包都必须单独用
 * [VarInt 长度] 框起来，不能把多个包拼成一个字符串再包一层长度——否则客户端
 * 读第一个包时会发现尾部多出 N 字节，直接抛
 * "Packet ... was larger than I expected, found ... bytes extra"。
 */

namespace pocketmine\network\java\translator;

use pocketmine\network\protocol\DataPacket;
use pocketmine\network\protocol\Info as PEInfo;
use pocketmine\network\java\protocol\Info;
use pocketmine\network\java\protocol\JavaBinary;
use pocketmine\network\java\DesktopPlayer;

class Translator{

	/**
	 * 核心 DataPacket -> Java 包数组（每个元素 = packetId + payload），
	 * 返回 null 表示忽略。
	 *
	 * @return string[]|null
	 */
	public static function serverToJava(DesktopPlayer $player, DataPacket $packet) : ?array{
		$session = $player->javaSession;
		$self = $player->getId();

		switch($packet::NETWORK_ID){
			case PEInfo::START_GAME_PACKET:
				$session->gameMode = (int) $packet->gamemode & 0x03;
				$session->spawnX = (int) $packet->spawnX;
				$session->spawnY = (int) $packet->spawnY;
				$session->spawnZ = (int) $packet->spawnZ;
				$session->worldSpawnX = (int) $packet->spawnX;
				$session->worldSpawnY = (int) $packet->spawnY;
				$session->worldSpawnZ = (int) $packet->spawnZ;
				$session->loggedIn = true;

				$out = [];

				// Join Game（S01PacketJoinGame，0x01）
				// 字段：i32 entityId, u8 gamemode, i8 dimension, u8 difficulty,
				//       u8 maxPlayers, string levelType, bool reducedDebugInfo
				// 注意 dimension 是 1 字节 i8，不是 i32！写错会让后续字段全部错位。
				$payload = JavaBinary::writeInt($self)
					. JavaBinary::writeUnsignedByte($session->gameMode & 0x03)
					. JavaBinary::writeByte(0) // dimension: overworld
					. JavaBinary::writeUnsignedByte(1) // difficulty: peaceful
					. JavaBinary::writeUnsignedByte(20) // max players
					. JavaBinary::writeString("default") // level type
					. JavaBinary::writeBool(false); // reduced debug info
				$out[] = JavaBinary::writePacket(Info::P_S_JOIN_GAME, $payload);

				// Spawn Position（S05PacketSpawnPosition，0x05）
				$out[] = JavaBinary::writePacket(Info::P_S_SPAWN_POSITION, JavaBinary::writeSpawnPosition($session->spawnX, $session->spawnY, $session->spawnZ));

				// 服务器难度（S41PacketServerDifficulty，0x41）
				$out[] = JavaBinary::writePacket(Info::P_S_SERVER_DIFFICULTY, JavaBinary::writeUnsignedByte(1));

				// 玩家能力（S39PacketPlayerAbilities，0x39）
				$out[] = self::writePlayerAbilities($session);

				return $out;

			case PEInfo::RESPAWN_PACKET:
				if(!$session->hasSpawned){
					// 首次出生：直接传送到出生点
					$session->hasSpawned = true;
					$session->posX = (float) $packet->x;
					$session->posY = (float) $packet->y;
					$session->posZ = (float) $packet->z;
					$out = [JavaBinary::writePacket(Info::P_S_PLAYER_POS_LOOK, self::playerPosLookPayload($packet->x, $packet->y, $packet->z, 0, 0))];
					// 生命恢复后同步
					$out[] = JavaBinary::writePacket(Info::P_S_ENTITY_PROPERTIES, self::entityPropertiesPayload($self, 20));
					return $out;
				}
				// The core emits a RespawnPacket at DEATH time carrying the death
				// position. Forwarding it here as S07 would wipe the client world
				// while it still sits on the death screen, and S08 would teleport
				// the player onto its own corpse. The real respawn is driven by
				// JavaSession::handleRespawnRequest() (C16 -> S07 + core respawn).
				if(!$player->isAlive()){
					return null;
				}
				// 死亡重生（S07PacketRespawn，0x07）
				// 字段：i32 dimension, u8 difficulty, u8 gamemode, string levelType
				$payload = JavaBinary::writeInt(0) // dimension: overworld
					. JavaBinary::writeUnsignedByte(1) // difficulty
					. JavaBinary::writeUnsignedByte($session->gameMode & 0x03) // gamemode
					. JavaBinary::writeString("default"); // level type
				$out = [JavaBinary::writePacket(Info::P_S_RESPAWN, $payload)];
				$out[] = JavaBinary::writePacket(Info::P_S_PLAYER_POS_LOOK, self::playerPosLookPayload($packet->x, $packet->y, $packet->z, 0, 0));
				$session->posX = (float) $packet->x;
				$session->posY = (float) $packet->y;
				$session->posZ = (float) $packet->z;
				return $out;

			case PEInfo::PLAY_STATUS_PACKET:
				return null; // 无 Java 对应

			case PEInfo::FULL_CHUNK_DATA_PACKET:
				if($packet->chunkX === null or $packet->chunkZ === null){
					return null;
				}
				[$chunkData, $bitMask] = ChunkConverter::convert($packet->data, $packet->order ?? \pocketmine\network\protocol\FullChunkDataPacket::ORDER_COLUMNS);
				if($chunkData === ""){
					return null;
				}
				$dataLen = \strlen($chunkData);
				$payload = JavaBinary::writeInt((int) $packet->chunkX)
					. JavaBinary::writeInt((int) $packet->chunkZ)
					. JavaBinary::writeBool(true) // groundUpContinuous
					// 1.8.9 (protocol 47) S21 wire format -- verified line by line
					// against the vanilla 1.8.9 client sources:
					//   S21PacketChunkData.readPacketData()
					//       chunkX   = buf.readInt()
					//       chunkZ   = buf.readInt()
					//       groundUp = buf.readBoolean()
					//       bitMask  = buf.readShort()       -> 2 bytes, unsigned
					//       data     = buf.readByteArray()   -> VarInt length + bytes
					//   PacketBuffer.readByteArray():
					//       byte[] abyte = new byte[this.readVarIntFromBuffer()];
					//   ...so the length prefix is a **VarInt**, exactly the same as
					//   writeByteArray() => writeVarIntToBuffer(array.length).
					//
					// Field sizes must therefore be: short bitmask + VarInt length.
					// Writing the length as a fixed 4-byte int here is what produced
					// "Packet 0/33 (go) was larger than I expected, found N bytes
					// extra whilst reading packet 33": the client reads the first of
					// those 4 bytes as a VarInt, gets 0 (the big-endian int of any
					// chunk < 16 MiB starts with 0x00), consumes 0 data bytes and
					// reports N = 3 + dataLen as leftover -- e.g. 51459 for a
					// 5-section chunk (5 * 12288 + 256 = 51456, + 3 = 51459).
					//
					// Note the bitmask short is NOT a VarInt either: readShort()
					// always takes 2 bytes, so a VarInt would desync every chunk
					// whose bitmask does not happen to be 2 bytes wide.
					. JavaBinary::writeShort($bitMask & 0xFFFF)
					. JavaBinary::writeVarInt($dataLen)
					. $chunkData;
				return [JavaBinary::writePacket(Info::P_S_CHUNK_DATA, $payload)];

			case PEInfo::SET_TIME_PACKET:
				$payload = JavaBinary::writeLong((int) $packet->time) . JavaBinary::writeLong((int) $packet->time);
				return [JavaBinary::writePacket(Info::P_S_TIME_UPDATE, $payload)];

			case PEInfo::MOVE_PLAYER_PACKET:
				$eid = (int) $packet->eid;
				if($eid === 0 or $eid === $self){
					// 自己的位置（S08PacketPlayerPosLook 用 double）
					$y = (float) $packet->y - $player->getEyeHeight();
					$session->posX = (float) $packet->x;
					$session->posY = $y;
					$session->posZ = (float) $packet->z;
					return [JavaBinary::writePacket(Info::P_S_PLAYER_POS_LOOK, self::playerPosLookPayload($packet->x, $y, $packet->z, $packet->yaw, $packet->pitch))];
				}
				// 其他实体/玩家移动 -> 实体传送（S18，绝对坐标，固定点 int）
				return [JavaBinary::writePacket(Info::P_S_ENTITY_TELEPORT, self::entityTeleportPayload($eid, $packet->x, (float) $packet->y, $packet->z, $packet->yaw, $packet->pitch))];

			case PEInfo::MOVE_ENTITY_PACKET:
				if(!isset($packet->entities) or !is_array($packet->entities)){
					return null;
				}
				$out = [];
				foreach($packet->entities as $d){
					$eid = (int) ($d[0] ?? 0);
					if($eid === 0 or $eid === $self){
						continue;
					}
					$out[] = JavaBinary::writePacket(Info::P_S_ENTITY_TELEPORT, self::entityTeleportPayload($eid, $d[1] ?? 0, $d[2] ?? 0, $d[3] ?? 0, $d[4] ?? 0, $d[6] ?? 0));
				}
				return $out !== [] ? $out : null;

			case PEInfo::TEXT_PACKET:
				$message = (string) $packet->message;
				if($message === ""){
					return null;
				}
				$type = (int) ($packet->type ?? 1);
				$position = ($type === 2) ? 1 : 0; // 2=弹出提示 -> 系统消息
				$json = self::chatToJson($message);
				return [JavaBinary::writePacket(Info::P_S_CHAT_MESSAGE, JavaBinary::writeString($json) . JavaBinary::writeByte($position))];

			case PEInfo::SET_SPAWN_POSITION_PACKET:
				$session->spawnX = (int) $packet->x;
				$session->spawnY = (int) $packet->y;
				$session->spawnZ = (int) $packet->z;
				return [JavaBinary::writePacket(Info::P_S_SPAWN_POSITION, JavaBinary::writeSpawnPosition((int) $packet->x, (int) $packet->y, (int) $packet->z))];

			case PEInfo::ADD_PLAYER_PACKET:
				// S0CPacketSpawnPlayer（0x0C）
				// 字段：varint entityId, UUID, i32 x/y/z（固定点）, i8 yaw, i8 pitch,
				//       i16 currentItem, entityMetadata
				$uuidBin = $packet->uuid instanceof \pocketmine\utils\UUID ? $packet->uuid->toBinary() : \pocketmine\utils\UUID::fromData("player", (string) $packet->username)->toBinary();
				$payload = JavaBinary::writeVarInt((int) $packet->eid)
					. JavaBinary::writeUUID($uuidBin)
					. JavaBinary::writeInt(self::toFixedPoint($packet->x))
					. JavaBinary::writeInt(self::toFixedPoint($packet->y))
					. JavaBinary::writeInt(self::toFixedPoint($packet->z))
					. JavaBinary::writeByte(self::toJavaAngle($packet->yaw))
					. JavaBinary::writeByte(self::toJavaAngle($packet->pitch))
					. JavaBinary::writeShort(0) // current item
					. "\x7f"; // empty metadata
				return [JavaBinary::writePacket(Info::P_S_SPAWN_PLAYER, $payload)];

			case PEInfo::ADD_ENTITY_PACKET:
				// S0FPacketSpawnMob（0x0F）
				// 字段：varint entityId, u8 type, i32 x/y/z（固定点）, i8 yaw, i8 pitch,
				//       i8 headPitch, i16 velocityX/Y/Z, entityMetadata
				$type = EntityConverter::toJava((int) $packet->type);
				$payload = JavaBinary::writeVarInt((int) $packet->eid)
					. JavaBinary::writeUnsignedByte($type)
					. JavaBinary::writeInt(self::toFixedPoint($packet->x))
					. JavaBinary::writeInt(self::toFixedPoint($packet->y))
					. JavaBinary::writeInt(self::toFixedPoint($packet->z))
					. JavaBinary::writeByte(self::toJavaAngle($packet->yaw))
					. JavaBinary::writeByte(self::toJavaAngle($packet->pitch))
					. JavaBinary::writeByte(self::toJavaAngle($packet->pitch)) // head pitch
					. JavaBinary::writeShort(0) // velocityX
					. JavaBinary::writeShort(0) // velocityY
					. JavaBinary::writeShort(0) // velocityZ
					. "\x7f"; // empty metadata
				return [JavaBinary::writePacket(Info::P_S_SPAWN_MOB, $payload)];

			case PEInfo::ADD_ITEM_ENTITY_PACKET:
				// S0EPacketSpawnObject（0x0E）
				// 字段：varint entityId, i8 type, i32 x/y/z（固定点）, i8 pitch, i8 yaw,
				//       objectData(i32 intField + 可选 velocity)
				$spawn = JavaBinary::writeVarInt((int) $packet->eid)
					. JavaBinary::writeByte(2) // type: Item
					. JavaBinary::writeInt(self::toFixedPoint($packet->x))
					. JavaBinary::writeInt(self::toFixedPoint($packet->y))
					. JavaBinary::writeInt(self::toFixedPoint($packet->z))
					. JavaBinary::writeByte(0) // pitch
					. JavaBinary::writeByte(0) // yaw
					. JavaBinary::writeInt(0); // objectData = 0（无 velocity）

				// Java 1.8.9 的掉落物"是什么物品"不在 Spawn Object 里，而在
				// Entity Metadata（S1C）的 index 10 / type 5（Slot）上。
				// 核心的 SET_ENTITY_DATA_PACKET 在本层被整体丢弃（PE 的 metadata
				// 布局与 Java 完全不兼容），所以这里必须显式补一个 S1C，
				// 否则客户端只会生成一个"空掉落物"——看不见也捡不到。
				// 这也是"挖了方块但看不到掉落物"的直接原因之一。
				$item = ($packet->item instanceof \pocketmine\item\Item)
					? $packet->item
					: \pocketmine\item\Item::get(\pocketmine\item\Item::AIR, 0, 0);
				$metadata = JavaBinary::writeVarInt((int) $packet->eid)
					. self::itemEntityMetadata($item);

				return [
					JavaBinary::writePacket(Info::P_S_SPAWN_OBJECT, $spawn),
					JavaBinary::writePacket(Info::P_S_ENTITY_METADATA, $metadata),
				];

			case PEInfo::REMOVE_PLAYER_PACKET:
			case PEInfo::REMOVE_ENTITY_PACKET:
				return [JavaBinary::writePacket(Info::P_S_DESTROY_ENTITIES, JavaBinary::writeVarInt(1) . JavaBinary::writeVarInt((int) $packet->eid))];

			case PEInfo::CONTAINER_SET_CONTENT_PACKET:
				if((int) $packet->windowid !== 0){
					return null;
				}
				$slots = is_array($packet->slots) ? $packet->slots : [];
				$out = JavaBinary::writeUnsignedByte(0) // window id
					. JavaBinary::writeShort(\count($slots));
				foreach($slots as $slot){
					$out .= $slot instanceof \pocketmine\item\Item ? ItemConverter::toJava($slot) : \pack("n", -1);
				}
				return [JavaBinary::writePacket(Info::P_S_WINDOW_ITEMS, $out)];

			case PEInfo::CONTAINER_SET_SLOT_PACKET:
				$out = JavaBinary::writeByte((int) $packet->windowid)
					. JavaBinary::writeShort((int) $packet->slot)
					. ($packet->item instanceof \pocketmine\item\Item ? ItemConverter::toJava($packet->item) : \pack("n", -1));
				return [JavaBinary::writePacket(Info::P_S_SET_SLOT, $out)];

			case PEInfo::CONTAINER_CLOSE_PACKET:
				return [JavaBinary::writePacket(Info::P_S_CLOSE_WINDOW, JavaBinary::writeUnsignedByte((int) $packet->windowid))];

			case PEInfo::DISCONNECT_PACKET:
				$json = self::chatToJson((string) $packet->message);
				return [JavaBinary::writePacket(Info::P_S_DISCONNECT, JavaBinary::writeString($json))];

			case PEInfo::ENTITY_EVENT_PACKET:
				$event = (int) $packet->event;
				// S19PacketEntityStatus（0x1A）：i32 entityId + i8 status
				return [JavaBinary::writePacket(Info::P_S_ENTITY_STATUS, JavaBinary::writeInt((int) $packet->eid) . JavaBinary::writeByte($event & 0xFF))];

			case PEInfo::SET_ENTITY_MOTION_PACKET:
				if(!isset($packet->entities) or !is_array($packet->entities)){
					return null;
				}
				$out = [];
				foreach($packet->entities as $d){
					$out[] = JavaBinary::writePacket(Info::P_S_ENTITY_VELOCITY, JavaBinary::writeVarInt((int) ($d[0] ?? 0))
						. JavaBinary::writeShort((int) round(($d[1] ?? 0) * 8000))
						. JavaBinary::writeShort((int) round(($d[2] ?? 0) * 8000))
						. JavaBinary::writeShort((int) round(($d[3] ?? 0) * 8000)));
				}
				return $out !== [] ? $out : null;

			case PEInfo::ANIMATE_PACKET:
				$anim = (int) ($packet->action ?? 1) === 1 ? 0 : 1; // 挥臂
				return [JavaBinary::writePacket(Info::P_S_ANIMATION, JavaBinary::writeVarInt((int) $packet->eid) . JavaBinary::writeUnsignedByte($anim))];

			case PEInfo::MOB_EFFECT_PACKET:
				$payload = JavaBinary::writeVarInt((int) $packet->eid)
					. JavaBinary::writeByte((int) $packet->effectId)
					. JavaBinary::writeByte((int) $packet->amplifier)
					. JavaBinary::writeVarInt((int) $packet->duration * 20)
					. JavaBinary::writeBool((bool) $packet->particles);
				return [JavaBinary::writePacket(Info::P_S_ENTITY_EFFECT, $payload)];

			case PEInfo::MOB_EQUIPMENT_PACKET:
				if((int) $packet->eid === 0 or (int) $packet->eid === $self){
					return [JavaBinary::writePacket(Info::P_S_HELD_ITEM_CHANGE, JavaBinary::writeByte((int) ($packet->selectedSlot ?? $packet->slot ?? 0)))];
				}
				// 其他玩家的手持物品 -> 实体装备（S04PacketEntityEquipment，0x04）
				return [JavaBinary::writePacket(Info::P_S_ENTITY_EQUIPMENT, JavaBinary::writeVarInt((int) $packet->eid) . JavaBinary::writeShort(0) . ($packet->item instanceof \pocketmine\item\Item ? ItemConverter::toJava($packet->item) : \pack("n", -1)))];

			case PEInfo::SET_PLAYER_GAMETYPE_PACKET:
				$session->gameMode = (int) $packet->gamemode & 0x03;
				// S2BPacketChangeGameState（0x2B）：u8 reason + f32 value
				return [JavaBinary::writePacket(Info::P_S_CHANGE_GAME_STATE, JavaBinary::writeUnsignedByte(3) . JavaBinary::writeFloat((float) $session->gameMode))];

			case PEInfo::SET_DIFFICULTY_PACKET:
				return [JavaBinary::writePacket(Info::P_S_SERVER_DIFFICULTY, JavaBinary::writeUnsignedByte((int) $packet->difficulty))];

			case PEInfo::UPDATE_BLOCK_PACKET:
				if(!isset($packet->records) or !is_array($packet->records)){
					return null;
				}
				$out = [];
				foreach($packet->records as $record){
					if(!isset($record[0], $record[1], $record[2], $record[3])){
						continue;
					}
					$blockId = (int) $record[3];
					$meta = (int) ($record[4] ?? 0);
					$out[] = JavaBinary::writePacket(Info::P_S_BLOCK_CHANGE, JavaBinary::writePosition((int) $record[0], (int) $record[2], (int) $record[1]) . JavaBinary::writeVarInt(BlockConverter::toJava($blockId, $meta)));
				}
				return $out !== [] ? $out : null;

			case PEInfo::ADVENTURE_SETTINGS_PACKET:
				return [self::writePlayerAbilities($session)];

			case PEInfo::PLAYER_LIST_PACKET:
				// Tab list, and the only channel that carries PE skins.
				return self::playerListToJava($player, $packet);

			case PEInfo::LEVEL_EVENT_PACKET:
				return null; // 音效/粒子简化

			case PEInfo::EXPLODE_PACKET:
				return null;

			case PEInfo::SET_ENTITY_DATA_PACKET:
				return null; // 实体元数据简化

			case PEInfo::UPDATE_ATTRIBUTES_PACKET:
				// PE 0.14 has no UpdateHealthPacket: health travels as the
				// "generic.health" attribute. Translating it to S06 Update Health
				// is what makes the Java client show the health bar and, at 0,
				// the death screen (without it the player can never respawn).
				return self::attributesToUpdateHealth($player, $packet, $self);

			case PEInfo::BATCH_PACKET:
				return null; // 由接口层解包

			default:
				return null;
		}
	}

	/**
	 * UpdateAttributesPacket -> S06 Update Health (0x06).
	 * Payload: f32 health + varint food + f32 food saturation.
	 */
	private static function attributesToUpdateHealth(DesktopPlayer $player, DataPacket $packet, int $self) : ?array{
		$eid = (int) ($packet->entityId ?? 0);
		if($eid !== 0 and $eid !== $self){
			return null;
		}

		$health = null;
		foreach((array) ($packet->entries ?? []) as $entry){
			if(!\is_array($entry)){
				continue;
			}
			if((string) ($entry["name"] ?? "") === "generic.health"){
				$health = (float) ($entry["value"] ?? 0);
				break;
			}
		}
		if($health === null){
			return null;
		}

		$food = 20;
		try{
			$food = (int) $player->getFood();
		}catch(\Throwable $e){
		}

		$payload = JavaBinary::writeFloat($health)
			. JavaBinary::writeVarInt($food)
			. JavaBinary::writeFloat(5.0); // food saturation (0.14 does not track it)
		return [JavaBinary::writePacket(Info::P_S_UPDATE_HEALTH, $payload)];
	}

	/**
	 * PlayerListPacket -> S38 Player List Item (0x38).
	 *
	 * 1.8.9 layout (action 0 = add player):
	 *   varint action + varint count + per player:
	 *     UUID(16) + string name + varint propertyCount
	 *       + per property: string name + string value + bool signed + string signature
	 *     + varint gamemode + varint ping + bool hasDisplayName
	 *
	 * Skins are passed through the "textures" property. The URL points back
	 * at the Java port the client already connected to (SkinServer answers
	 * HTTP on that same socket), so no extra port is ever opened. When the
	 * listener is down we simply send no property and the client falls back
	 * to the default Steve skin.
	 */
	private static function playerListToJava(DesktopPlayer $player, DataPacket $packet) : ?array{
		$session = $player->javaSession;
		$entries = \is_array($packet->entries ?? null) ? $packet->entries : [];
		if($entries === []){
			return null;
		}

		$skinServer = ($session !== null and $session->interface !== null) ? $session->interface->getSkinServer() : null;
		$host = ($session !== null) ? (string) $session->serverAddress : "";
		$port = ($session !== null) ? (int) $session->serverPort : 0;
		$gamemode = ($session !== null) ? ((int) $session->gameMode & 0x03) : 0;

		if((int) ($packet->type ?? 0) === \pocketmine\network\protocol\PlayerListPacket::TYPE_ADD){
			$players = "";
			$count = 0;
			foreach($entries as $entry){
				$uuid = $entry[0] ?? null;
				if(!($uuid instanceof \pocketmine\utils\UUID)){
					continue;
				}
				$name = (string) ($entry[2] ?? "");
				$skin = (string) ($entry[4] ?? "");

				$uuidBin = $uuid->toBinary();
				$property = "";
				if($skinServer !== null and $skinServer->isRunning() and $host !== ""
					and (\strlen($skin) === 8192 or \strlen($skin) === 16384)){
					$key = \bin2hex($uuidBin);
					if(!$skinServer->has($key)){
						$skinServer->publish($key, $skin);
					}
					$url = $skinServer->urlFor($host, $key, $port);
					if($url !== ""){
						$property = JavaBinary::writeString("textures")
							. JavaBinary::writeString(self::buildTexturesValue($uuidBin, $name, $url))
							. JavaBinary::writeBool(false); // unsigned: offline clients accept it
					}
				}

				$players .= $uuidBin
					. JavaBinary::writeString($name)
					. JavaBinary::writeVarInt($property !== "" ? 1 : 0)
					. $property
					. JavaBinary::writeVarInt($gamemode)
					. JavaBinary::writeVarInt(0) // ping
					. JavaBinary::writeBool(false); // no display name
				++$count;
			}
			if($count === 0){
				return null;
			}
			$payload = JavaBinary::writeVarInt(0) . JavaBinary::writeVarInt($count) . $players;
			return [JavaBinary::writePacket(Info::P_S_PLAYER_LIST, $payload)];
		}

		// TYPE_REMOVE: action 4 + count + UUID(16) per player
		$players = "";
		$count = 0;
		foreach($entries as $entry){
			$uuid = $entry[0] ?? null;
			if(!($uuid instanceof \pocketmine\utils\UUID)){
				continue;
			}
			$players .= $uuid->toBinary();
			++$count;
		}
		if($count === 0){
			return null;
		}
		$payload = JavaBinary::writeVarInt(4) . JavaBinary::writeVarInt($count) . $players;
		return [JavaBinary::writePacket(Info::P_S_PLAYER_LIST, $payload)];
	}

	/**
	 * Base64 textures blob for the S38 property.
	 */
	private static function buildTexturesValue(string $uuidBinary, string $name, string $url) : string{
		$json = \json_encode([
			"timestamp" => (int) \round(\microtime(true) * 1000),
			"profileId" => \bin2hex($uuidBinary),
			"profileName" => $name,
			"isPublic" => true,
			"textures" => ["SKIN" => ["url" => $url]],
		], \JSON_UNESCAPED_SLASHES);
		if($json === false){
			return "";
		}
		return \base64_encode($json);
	}

	/**
	 * 聊天文本 -> Java JSON 组件
	 */
	public static function chatToJson(string $message) : string{
		$message = str_replace(["\\", "\"", "\n", "\r", "\t"], ["\\\\", "\\\"", "\\n", "", "\\t"], $message);
		return '{"text":"' . $message . '"}';
	}

	/**
	 * PE 角度（0-360 float）-> Java 角度（byte，0-255 对应 0-360）
	 */
	public static function toJavaAngle($angle) : int{
		$angle = (float) $angle;
		$angle = fmod($angle, 360.0);
		if($angle < 0){
			$angle += 360.0;
		}
		return (int) round($angle / 360.0 * 256.0) & 0xFF;
	}

	/**
	 * Java 1.8.9 实体坐标使用固定点整数（坐标 * 32 后取整）。
	 * 实体传送/生成包（S18/S0C/S0F/S0E）都用 i32 而不是 double。
	 */
	private static function toFixedPoint($coord) : int{
		return (int) \floor((float) $coord * 32.0);
	}

	private static function playerPosLookPayload(float $x, float $y, float $z, $yaw, $pitch) : string{
		// S08PacketPlayerPosLook：f64 x/y/z, f32 yaw/pitch, i8 flags
		return JavaBinary::writeDouble($x)
			. JavaBinary::writeDouble($y)
			. JavaBinary::writeDouble($z)
			. JavaBinary::writeFloat((float) $yaw)
			. JavaBinary::writeFloat((float) $pitch)
			. JavaBinary::writeByte(0); // flags
	}

	private static function entityTeleportPayload(int $eid, float $x, float $y, float $z, $yaw, $pitch) : string{
		// S18PacketEntityTeleport：varint entityId, i32 x/y/z（固定点）, i8 yaw/pitch, bool onGround
		return JavaBinary::writeVarInt($eid)
			. JavaBinary::writeInt(self::toFixedPoint($x))
			. JavaBinary::writeInt(self::toFixedPoint($y))
			. JavaBinary::writeInt(self::toFixedPoint($z))
			. JavaBinary::writeByte(self::toJavaAngle($yaw))
			. JavaBinary::writeByte(self::toJavaAngle($pitch))
			. JavaBinary::writeBool(true); // onGround
	}

	private static function entityPropertiesPayload(int $eid, float $health) : string{
		$out = JavaBinary::writeVarInt($eid) . JavaBinary::writeInt(1);
		$out .= JavaBinary::writeString("generic.maxHealth") . JavaBinary::writeDouble($health);
		$out .= JavaBinary::writeVarInt(0); // modifiers 数量
		return $out;
	}

	private static function itemEntityMetadata(\pocketmine\item\Item $item) : string{
		// 1.8.x EntityMetadata 的 entry 头是一个「打包单字节」：
		//   高 3 位 = type，低 5 位 = index（不是 VarInt index + byte type 两字段）。
		// index 10（Item 实体的物品栏字段）+ type 5（Slot / ItemStack）
		//   -> (5 << 5) | 10 = 0xAA。
		// slot 数据复用 ItemConverter::toJava()（1.8.9 格式：short id + byte count
		//   + short damage + short -1 无 NBT）。
		// 整个 metadata 列表以单字节 0x7F 结束（readWatchedObject 读到 127 即终止）。
		$header = \chr((5 << 5) | 10);
		$slot = ItemConverter::toJava($item);
		return $header . $slot . "\x7f";
	}

	private static function writePlayerAbilities($session) : string{
		// S39PacketPlayerAbilities（0x39）：i8 flags + f32 flySpeed + f32 walkSpeed
		// 位：0x01 invulnerable, 0x02 flying, 0x04 allowFlying, 0x08 creativeMode
		$flags = 0x01; // invulnerable（避免跨服掉落伤害）
		if(($session->gameMode ?? 1) === 1){
			$flags |= 0x04; // allowFlying
			$flags |= 0x08; // creativeMode
		}
		return JavaBinary::writePacket(Info::P_S_PLAYER_ABILITIES, JavaBinary::writeByte($flags)
			. JavaBinary::writeFloat(0.05) . JavaBinary::writeFloat(0.1));
	}
}
