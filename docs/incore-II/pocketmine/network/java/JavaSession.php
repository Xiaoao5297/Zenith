<?php

/*
 * Java 版连接会话：处理单个 TCP 连接的握手/状态/登录/游戏状态机，
 * 并把 Java 客户端操作翻译成核心 DataPacket 交给 DesktopPlayer 处理。
 */

namespace pocketmine\network\java;

use pocketmine\network\protocol\DataPacket;
use pocketmine\network\protocol\Info as PEInfo;
use pocketmine\network\protocol\LoginPacket;
use pocketmine\network\protocol\MovePlayerPacket;
use pocketmine\network\protocol\TextPacket;
use pocketmine\network\protocol\PlayerActionPacket;
use pocketmine\network\protocol\InteractPacket;
use pocketmine\network\protocol\UseItemPacket;
use pocketmine\network\protocol\RemoveBlockPacket;
use pocketmine\network\protocol\ContainerClosePacket;
use pocketmine\network\protocol\AnimatePacket;
use pocketmine\network\java\protocol\Info;
use pocketmine\network\java\protocol\JavaBinary;
use pocketmine\network\java\translator\Translator;
use pocketmine\network\java\translator\ItemConverter;

class JavaSession{

	const STATUS_HANDSHAKE = 0;
	const STATUS_STATUS = 1;
	const STATUS_LOGIN = 2;
	const STATUS_PLAY = 3;

	/** @var JavaInterface */
	public $interface;

	/** @var resource */
	public $socket;

	public $address;
	public $port;

	/** @var string host/domain the client typed in the server list (used for skin URLs) */
	public $serverAddress = "";

	/** @var int port the client connected to (used for skin URLs) */
	public $serverPort = 0;

	public $status = self::STATUS_HANDSHAKE;

	/** @var DesktopPlayer */
	public $player = null;

	public $inBuffer = "";
	public $outBuffer = "";
	public $closed = false;

	// 玩家状态缓存（供翻译器使用）
	public $loggedIn = false;
	public $hasSpawned = false;
	public $gameMode = 0; // 默认生存，真正值由核心 START_GAME_PACKET 覆盖
	public $spawnX = 0;
	public $spawnY = 0;
	public $spawnZ = 0;
	public $worldSpawnX = 0;
	public $worldSpawnY = 0;
	public $worldSpawnZ = 0;
	public $posX = 0;
	public $posY = 0;
	public $posZ = 0;
	public $yaw = 0;
	public $pitch = 0;

	/** @var int 客户端最后活动时间（用于超时/保活） */
	public $lastActivity = 0;

	/** @var int 服务器保活 id */
	public $keepAliveId = 0;

	public function __construct(JavaInterface $interface, $socket, string $address, int $port){
		$this->interface = $interface;
		$this->socket = $socket;
		$this->address = $address;
		$this->port = $port;
		$this->lastActivity = time();

		$identifier = "java:$address:$port";
		$player = new DesktopPlayer($interface, $identifier, $address, $port);
		$player->javaSession = $this;
		$this->player = $player;
		$interface->getServer()->addPlayer($identifier, $player);
	}

	public function isClosed() : bool{
		return $this->closed;
	}

	public function close(string $reason = ""){
		if($this->closed){
			return;
		}
		$this->closed = true;
		// 尽量先通知 Java 客户端（play 状态下发断开原因）
		if($this->status === self::STATUS_PLAY and $reason !== "" and \strlen($this->outBuffer) < 65536){
			try{
				$json = Translator::chatToJson($reason);
				$this->outBuffer .= JavaBinary::writeVarInt(\strlen($json) + 1) . \chr(Info::P_S_DISCONNECT) . $json;
				$this->flush();
			}catch(\Throwable $e){
			}
		}
		try{
			if(is_resource($this->socket)){
				@fclose($this->socket);
			}
		}catch(\Throwable $e){
		}
		$this->interface->removeSession($this);
		if($this->player !== null and !$this->player->closed){
			$this->player->close($this->player->getLeaveMessage(), $reason !== "" ? $reason : "Connection closed", false);
		}
	}

	/**
	 * 追加 Java 原始包（packetId + payload）到发送缓冲
	 */
	public function queuePacket(string $packet){
		if($this->closed){
			return;
		}
		$this->outBuffer .= JavaBinary::writeVarInt(\strlen($packet)) . $packet;
	}

	/**
	 * 由 JavaInterface 每 tick 调用：读取 TCP 数据并解析
	 */
	public function tick(){
		if($this->closed){
			return;
		}

		// 读取
		$data = @fread($this->socket, 8192);
		if($data === false or ($data === "" and feof($this->socket))){
			if(feof($this->socket)){
				$this->close("Connection closed");
				return;
			}
		}
		if($data !== "" and $data !== false){
			$this->inBuffer .= $data;
			$this->lastActivity = time();
			$this->parseBuffer();
		}

		// 发送
		$this->flush();
	}

	public function flush(){
		if($this->closed or $this->outBuffer === ""){
			return;
		}
		$written = @fwrite($this->socket, $this->outBuffer);
		if($written === false or $written === 0){
			return;
		}
		if($written < \strlen($this->outBuffer)){
			$this->outBuffer = \substr($this->outBuffer, $written);
		}else{
			$this->outBuffer = "";
		}
	}

	/**
	 * 解析输入缓冲中的完整帧
	 */
	private function parseBuffer(){
		while(!$this->closed){
			$offset = 0;
			try{
				$len = JavaBinary::readVarInt($this->inBuffer, $offset);
			}catch(\Throwable $e){
				return; // 数据不足
			}
			if($len <= 0 or $len > 2097152){ // 2MB 上限
				$this->close("Invalid packet length");
				return;
			}
			if($offset + $len > \strlen($this->inBuffer)){
				return; // 等待更多数据
			}
			$frame = \substr($this->inBuffer, $offset, $len);
			$this->inBuffer = (string) \substr($this->inBuffer, $offset + $len);

			try{
				$this->handleFrame($frame);
			}catch(\Throwable $e){
				$this->close("Protocol error");
				return;
			}
		}
	}

	/**
	 * 处理一帧 Java 数据（含包 ID）
	 */
	private function handleFrame(string $frame){
		$offset = 0;
		$id = JavaBinary::readVarInt($frame, $offset);

		if($this->status === self::STATUS_HANDSHAKE){
			if($id === Info::HANDSHAKE_PACKET){
				$protocolVersion = JavaBinary::readVarInt($frame, $offset);
				// Remember the address the client typed: it is the only host
				// the client can actually reach, so it is used to build the
				// skin download URL served by our built-in HTTP server.
				$this->serverAddress = JavaBinary::readString($frame, $offset);
				$serverPort = JavaBinary::readUnsignedShort($frame, $offset);
				// The port the client actually reached us on: reusing it in the
				// skin URL means the download goes back to the same endpoint,
				// so no extra port has to be opened anywhere.
				$this->serverPort = $serverPort;
				$nextState = JavaBinary::readVarInt($frame, $offset);
				if($nextState === 1){
					$this->status = self::STATUS_STATUS;
				}elseif($nextState === 2){
					$this->status = self::STATUS_LOGIN;
				}else{
					$this->close("Invalid next state");
				}
			}
			return;
		}

		if($this->status === self::STATUS_STATUS){
			if($id === Info::STATUS_REQUEST_PACKET){
				// 服务器列表信息
				$server = $this->interface->getServer();
				$max = $server->getMaxPlayers();
				$online = \count($server->getOnlinePlayers());
				$motd = $server->getMotd();
				$json = json_encode([
					"version" => ["name" => "1.8.9", "protocol" => Info::PROTOCOL_VERSION],
					"players" => ["max" => $max, "online" => $online, "sample" => []],
					"description" => ["text" => $motd]
				]);
				$this->queuePacket(JavaBinary::writePacket(Info::STATUS_RESPONSE_PACKET, JavaBinary::writeString($json)));
			}elseif($id === Info::STATUS_PING_PACKET){
				$payload = \substr($frame, $offset); // 8 字节 ping
				$this->queuePacket(JavaBinary::writePacket(Info::STATUS_PONG_PACKET, $payload));
			}
			return;
		}

		if($this->status === self::STATUS_LOGIN){
			if($id === Info::LOGIN_START_PACKET){
				$name = JavaBinary::readString($frame, $offset);
				if($this->interface->isOnlineMode()){
					$this->close("在线模式（正版验证）暂不支持，请使用离线模式启动游戏");
					return;
				}
				$this->handleLoginStart($name);
			}
			return;
		}

		if($this->status === self::STATUS_PLAY){
			$this->handlePlayPacket($id, $frame, $offset);
		}
	}

	private function handleLoginStart(string $name){
		$name = \pocketmine\utils\TextFormat::clean($name);
		if(\strlen($name) < 1 or \strlen($name) > 16){
			// 非法名字：直接发标准 Login Success（合法 UUID + 合法名）后再断开，
			// 让客户端能正常解析而不会报字符串长度错误
			$fallbackUuid = DesktopPlayer::formatJavaUUIDString(DesktopPlayer::javaOfflineUUID("Steve")->toBinary());
			$this->queuePacket(JavaBinary::writePacket(Info::LOGIN_SUCCESS_PACKET,
				JavaBinary::writeString($fallbackUuid)
				. JavaBinary::writeString(\substr($name, 0, 16))));
			$this->close("Invalid name");
			return;
		}

		$player = $this->player;
		// 先发 Login Success，客户端进入 play 状态
		$uuid = DesktopPlayer::javaOfflineUUID($name);
		//1.8.9 LoginSuccess UUID 是 36 字符标准 String（PMMP UUID::toString() 在
		//有 version 时会输出 37 字符长触发报错，用 formatJavaUUIDString 绕开）
		$this->queuePacket(JavaBinary::writePacket(Info::LOGIN_SUCCESS_PACKET,
			JavaBinary::writeString(DesktopPlayer::formatJavaUUIDString($uuid->toBinary()))
			. JavaBinary::writeString($name)));
		$this->status = self::STATUS_PLAY;

		// 构造核心 LoginPacket，走核心完整登录流程
		$pk = new LoginPacket();
		$pk->username = $name;
		$pk->protocol1 = 70; // 伪装 0.14
		$pk->protocol2 = 70;
		$pk->clientId = mt_rand(0, 0x7FFFFFFF);
		$pk->clientUUID = $uuid;
		$pk->serverAddress = "";
		$pk->clientSecret = "";
		$pk->skinName = "Standard_Custom";
		$pk->skin = \str_repeat("\x00", 64 * 32 * 4);
		$player->handleDataPacket($pk);
	}

	/**
	 * Java client clicked "Respawn" (C16 action 0).
	 *
	 * The 1.8.9 client only leaves the death screen after it receives
	 * S07 Respawn, and it clears its whole chunk cache when it gets it.
	 * The core's death handling (Player::ACTION_RESPAWN) teleports and
	 * restores health but never sends a RespawnPacket for a real respawn,
	 * so we drive the whole sequence here:
	 *   1) S07 Respawn -> client clears world / exits death screen
	 *   2) feed PlayerActionPacket(ACTION_RESPAWN) into the core so it runs
	 *      PlayerRespawnEvent + teleport + setHealth(max) + setFood(20)
	 *   3) drop usedChunks so orderChunks() re-sends every chunk the client
	 *      just threw away (otherwise it stays on a black void screen)
	 */
	private function handleRespawnRequest(){
		$player = $this->player;

		// 1) dimension(0) + difficulty(1) + gamemode + level type
		$this->queuePacket(JavaBinary::writePacket(Info::P_S_RESPAWN, JavaBinary::writeInt(0)
			. JavaBinary::writeUnsignedByte(1)
			. JavaBinary::writeUnsignedByte($this->gameMode & 0x03)
			. JavaBinary::writeString("default")));

		// 2) let the core perform the respawn
		$pk = new PlayerActionPacket();
		$pk->eid = 0;
		$pk->action = PlayerActionPacket::ACTION_RESPAWN;
		$pk->x = 0;
		$pk->y = 0;
		$pk->z = 0;
		$pk->face = 0;
		$player->handleDataPacket($pk);

		// 3) force a full chunk re-send
		$player->usedChunks = [];
	}

	/**
	 * play 状态：Java 客户端包 -> 核心 DataPacket
	 */
	private function handlePlayPacket(int $id, string $frame, int &$offset){
		$player = $this->player;
		switch($id){
			case Info::P_C_KEEP_ALIVE:
				// 客户端回应保活，忽略
				break;

			case Info::P_C_CHAT_MESSAGE:
				$message = JavaBinary::readString($frame, $offset);
				if($message === "" or \strlen($message) > 256){
					break;
				}
				$pk = new TextPacket();
				$pk->type = TextPacket::TYPE_CHAT;
				$pk->message = $message;
				$player->handleDataPacket($pk);
				break;

			case Info::P_C_USE_ENTITY:
				// 1.8.9 (protocol 47) layout: Int target + Byte mode
				// (mode 2 also carries 3 floats for "interact at").
				// Reading VarInt + VarInt here shifts everything and turns
				// every attack into an interact.
				$target = JavaBinary::readInt($frame, $offset);
				$mode = JavaBinary::readUnsignedByte($frame, $offset);
				if($mode === 2){
					JavaBinary::readFloat($frame, $offset); // target X offset
					JavaBinary::readFloat($frame, $offset); // target Y offset
					JavaBinary::readFloat($frame, $offset); // target Z offset
				}
				$action = ($mode === 1) ? InteractPacket::ACTION_LEFT_CLICK : InteractPacket::ACTION_RIGHT_CLICK;
				$pk = new InteractPacket();
				$pk->action = $action;
				$pk->target = $target;
				$pk->eid = 0;
				$player->handleDataPacket($pk);
				break;

			case Info::P_C_PLAYER:
				break; // 仅地面标志

			case Info::P_C_PLAYER_POSITION:
			case Info::P_C_PLAYER_LOOK:
			case Info::P_C_PLAYER_POS_LOOK:
				$x = $this->posX;
				$y = $this->posY;
				$z = $this->posZ;
				$yaw = $this->yaw;
				$pitch = $this->pitch;
				if($id === Info::P_C_PLAYER_POSITION or $id === Info::P_C_PLAYER_POS_LOOK){
					$x = JavaBinary::readDouble($frame, $offset);
					$y = JavaBinary::readDouble($frame, $offset);
					$z = JavaBinary::readDouble($frame, $offset);
				}
				if($id === Info::P_C_PLAYER_LOOK or $id === Info::P_C_PLAYER_POS_LOOK){
					$yaw = JavaBinary::readFloat($frame, $offset);
					$pitch = JavaBinary::readFloat($frame, $offset);
				}
				// 1.8.9 的 POSITION / LOOK / POS_LOOK 三种包末尾都带 onGround 布尔，
				// 不能漏读，否则后续客户端包会错位。
				JavaBinary::readBool($frame, $offset); // onGround
				$this->posX = $x;
				$this->posY = $y;
				$this->posZ = $z;
				$this->yaw = $yaw;
				$this->pitch = $pitch;

				$pk = new MovePlayerPacket();
				$pk->eid = 0;
				$pk->x = $x;
				$pk->y = $y + $player->getEyeHeight(); // 核心按 0.14 眼睛坐标处理
				$pk->z = $z;
				$pk->yaw = $yaw;
				$pk->pitch = $pitch;
				$pk->bodyYaw = $yaw;
				$pk->mode = MovePlayerPacket::MODE_NORMAL;
				$pk->onGround = true;
				$player->handleDataPacket($pk);
				break;

			case Info::P_C_PLAYER_DIGGING:
				// C07PacketPlayerDigging（protocol 47）：
				//   u8 status, Position location, u8 facing
				// status/face 都是 **无符号** byte（face 255 表示"使用物品"而非挖掘）。
				$status = JavaBinary::readUnsignedByte($frame, $offset);
				[$bx, $by, $bz] = JavaBinary::readPosition($frame, $offset);
				$face = JavaBinary::readUnsignedByte($frame, $offset);
				if($status === 0){ // START_DESTROY_BLOCK：开始挖掘
					$pk = new PlayerActionPacket();
					$pk->eid = 0;
					$pk->x = $bx;
					$pk->y = $by;
					$pk->z = $bz;
					$pk->face = $face;
					$pk->action = PlayerActionPacket::ACTION_START_BREAK;
					$player->handleDataPacket($pk);
				}elseif($status === 1){ // ABORT_DESTROY_BLOCK：取消挖掘
					$pk = new PlayerActionPacket();
					$pk->eid = 0;
					$pk->x = $bx;
					$pk->y = $by;
					$pk->z = $bz;
					$pk->face = $face;
					$pk->action = PlayerActionPacket::ACTION_ABORT_BREAK;
					$player->handleDataPacket($pk);
				}elseif($status === 2){ // STOP_DESTROY_BLOCK：挖掘完成 -> 真正破坏方块
					// 秒挖(Nuker)检测挂在核心的 ACTION_STOP_BREAK 上：Java 客户端
					// 挖掘完成后只发 C07 status=2，不再单独发 STOP_BREAK，
					// 因此这里补发一次，否则 Java 玩家完全绕过 Nuker 检测。
					$stop = new PlayerActionPacket();
					$stop->eid = 0;
					$stop->x = $bx;
					$stop->y = $by;
					$stop->z = $bz;
					$stop->face = $face;
					$stop->action = PlayerActionPacket::ACTION_STOP_BREAK;
					$player->handleDataPacket($stop);
					if($player->closed){
						break; // 已被 Nuker 检测踢出，不要再破坏方块
					}

					// 核心真正破坏方块走 RemoveBlockPacket，而不是 PlayerActionPacket。
					//
					// antiFastBreak 的时间窗基准是 $player->lastBreak，它由
					// ACTION_START_BREAK 写入；而核心的 START_BREAK 分支有个守卫
					// "lastBreak !== PHP_INT_MAX 就直接 return"，所以连挖第二个方块
					// 时 lastBreak 不会被刷新，一旦它停留在 PHP_INT_MAX，
					// useBreakOn() 里的 (lastBreak + breakTime) > now 就恒为真，
					// 破坏被静默拒绝 —— 服务器没破坏、客户端却已乐观显示成空气，
					// 表现就是"挖得动但永远不掉东西"。这里兜底清掉这个基准：
					// 挖掘进度在 1.8 协议里由客户端计算，服务器没有可信计时基准，
					// 秒挖改由上面的 Nuker 检测负责。
					if($player->lastBreak === PHP_INT_MAX){
						$player->lastBreak = 0;
					}

					$pk = new RemoveBlockPacket();
					$pk->eid = $player->getId();
					$pk->x = $bx;
					$pk->z = $bz;
					$pk->y = $by;
					$player->handleDataPacket($pk);
				}
				break;

			case Info::P_C_PLAYER_BLOCK_PLACEMENT:
				// C08PacketPlayerBlockPlacement 字段顺序：
				// Position location, u8 direction, slot heldItem, u8 cursorX/Y/Z
				// direction 是 **无符号** byte：0..5 = 放置到对应面，255 = 使用物品。
				[$cx, $cy, $cz] = JavaBinary::readPosition($frame, $offset);
				$face = JavaBinary::readUnsignedByte($frame, $offset);
				$item = ItemConverter::fromJava($frame, $offset);
				$cursorX = JavaBinary::readUnsignedByte($frame, $offset);
				$cursorY = JavaBinary::readUnsignedByte($frame, $offset);
				$cursorZ = JavaBinary::readUnsignedByte($frame, $offset);

				// Java 客户端无法凭空改动物品栏内容（物品只可能来自服务器或创造模式
				// 物品栏），所以当服务器侧手持槽还是空的时候，以客户端上报为准补齐。
				// 不补的话核心会走到 "服务器手持物 != 客户端手持物" 的分支，
				// 只回发一次手持物品、完全不执行放置 —— 表现就是"放不了方块"。
				// 这里只在槽位为空时写入，不会覆盖服务器已有的权威物品。
				if($item !== null and $item->getId() !== \pocketmine\item\Item::AIR){
					$inventory = $player->getInventory();
					if($inventory !== null){
						$heldSlot = $inventory->getHeldItemSlot();
						if($heldSlot >= 0 and $inventory->getItem($heldSlot)->getId() === \pocketmine\item\Item::AIR){
							$inventory->setItem($heldSlot, $item);
						}
					}
				}

				$pk = new UseItemPacket();
				// 核心期望的是被点击的方块坐标（Java 的 position 正好就是这个）
				$pk->x = $cx;
				$pk->y = $cy;
				$pk->z = $cz;
				$pk->face = $face;
				// Java cursor 是 0..15 的 byte，核心需要 0..1 的 float
				$pk->fx = $cursorX / 16.0;
				$pk->fy = $cursorY / 16.0;
				$pk->fz = $cursorZ / 16.0;
				$pk->item = $item ?? \pocketmine\item\Item::get(\pocketmine\item\Item::AIR);
				$pk->slot = $player->inventory !== null ? $player->getInventory()->getHeldItemIndex() : 0;
				$pk->posX = $this->posX;
				$pk->posY = $this->posY;
				$pk->posZ = $this->posZ;
				$player->handleDataPacket($pk);
				break;

			case Info::P_C_HELD_ITEM_CHANGE:
				$slot = JavaBinary::readShort($frame, $offset);
				if($slot >= 0 and $slot < 9 and $player->getInventory() !== null){
					$player->getInventory()->setHeldItemIndex($slot);
					$player->getInventory()->sendHeldItem($player->spawned);
				}
				break;

			case Info::P_C_ANIMATION:
				// 1.8.9 C0A Animation carries an EMPTY payload (arm swing only).
				// The client spams it while mining a block. The old code read a
				// VarInt here, which overruns the buffer and throws -> the frame
				// handler closes the session with "Protocol error".
				// That is the root cause of "kicked by protocol error when mining".
				$pk = new AnimatePacket();
				$pk->action = 1; // 挥臂
				$pk->eid = 0;
				$player->handleDataPacket($pk);
				break;

			case Info::P_C_ENTITY_ACTION:
				$eid = JavaBinary::readVarInt($frame, $offset);
				// 1.8: second field is a plain Byte (0..5), not a VarInt
				$action = JavaBinary::readUnsignedByte($frame, $offset);
				$pk = new PlayerActionPacket();
				$pk->eid = 0;
				$pk->x = 0;
				$pk->y = 0;
				$pk->z = 0;
				$pk->face = 0;
				switch($action){
					case 0: // 开始蹲下
						$pk->action = PlayerActionPacket::ACTION_START_SNEAK;
						$player->handleDataPacket($pk);
						break;
					case 1: // 停止蹲下
						$pk->action = PlayerActionPacket::ACTION_STOP_SNEAK;
						$player->handleDataPacket($pk);
						break;
					case 3: // 开始疾跑
						$pk->action = PlayerActionPacket::ACTION_START_SPRINT;
						$player->handleDataPacket($pk);
						break;
					case 4: // 停止疾跑
						$pk->action = PlayerActionPacket::ACTION_STOP_SPRINT;
						$player->handleDataPacket($pk);
						break;
				}
				break;

			case Info::P_C_CLOSE_WINDOW:
				$windowId = JavaBinary::readUnsignedByte($frame, $offset);
				$pk = new ContainerClosePacket();
				$pk->windowid = $windowId;
				$player->handleDataPacket($pk);
				break;

			case Info::P_C_CLICK_WINDOW:
				// 简化：忽略槽位点击（物品栏同步由服务器推送）
				break;

			case Info::P_C_CONFIRM_TRANSACTION:
				break;

			case Info::P_C_CREATIVE_INVENTORY_ACTION:
				$slot = JavaBinary::readShort($frame, $offset);
				$item = ItemConverter::fromJava($frame, $offset);
				if($slot >= 0 and $slot < 45 and $player->getInventory() !== null){
					if($item === null or $item->getId() === \pocketmine\item\Item::AIR){
						$player->getInventory()->setItem($slot, \pocketmine\item\Item::get(\pocketmine\item\Item::AIR));
					}else{
						$player->getInventory()->setItem($slot, $item);
					}
				}
				break;

			case Info::P_C_CLIENT_SETTINGS:
				JavaBinary::readString($frame, $offset); // locale
				$viewDistance = JavaBinary::readByte($frame, $offset);
				// 0.14 伪装下视距由核心配置决定，此处仅记录
				break;

			case Info::P_C_CLIENT_STATUS:
				$action = JavaBinary::readVarInt($frame, $offset);
				if($action === 0){ // 0 = perform respawn (1.8 action codes)
					$this->handleRespawnRequest();
				}
				break;

			case Info::P_C_PLUGIN_MESSAGE:
				break;

			case Info::P_C_PLAYER_ABILITIES:
			case Info::P_C_STEER_VEHICLE:
			case Info::P_C_TAB_COMPLETE:
			case Info::P_C_ENCHANT_ITEM:
			case Info::P_C_UPDATE_SIGN:
			case Info::P_C_SPECTATE:
			case Info::P_C_RESOURCE_PACK_STATUS:
				break;

			default:
				break;
		}
	}
}
