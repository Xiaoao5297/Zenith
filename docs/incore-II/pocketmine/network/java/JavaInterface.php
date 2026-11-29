<?php

/*
 * Java 版互通接口：在服务器同一个端口上监听 TCP（RakNet 用 UDP，互不冲突），
 * 让 Minecraft Java 版客户端直接连接本服务器。
 *
 * 实现 SourceInterface，核心把它当作一个普通网络接口：
 *   - putPacket()：把核心 DataPacket（含 BatchPacket）翻译成 Java 包写回客户端
 *   - process()：每 tick 由 Network 调用，处理 accept/读写/保活
 */

namespace pocketmine\network\java;

use pocketmine\Server;
use pocketmine\Player;
use pocketmine\network\AdvancedSourceInterface;
use pocketmine\network\Network;
use pocketmine\network\protocol\DataPacket;
use pocketmine\network\protocol\BatchPacket;
use pocketmine\network\protocol\Info as PEInfo;
use pocketmine\network\java\protocol\Info;
use pocketmine\network\java\protocol\JavaBinary;
use pocketmine\network\java\translator\CorePacketDecoder;
use pocketmine\network\java\translator\Translator;
use pocketmine\utils\Binary;

class JavaInterface implements AdvancedSourceInterface{

	/** @var Server */
	protected $server;

	/** @var Network */
	protected $network;

	/** @var resource|null */
	protected $listenSocket = null;

	/** @var string */
	protected $bindAddress;

	/** @var int */
	protected $bindPort;

	/** @var JavaSession[] */
	protected $sessions = [];

	/** @var bool */
	protected $shutdown = false;

	/** @var int 保活计时 */
	protected $keepAliveTick = 0;

	/** @var bool */
	protected $onlineMode = false;

	/** @var array<string, int> 封禁 IP */
	protected $blocked = [];

	/** @var SkinServer 皮肤 HTTP 服务（把 PE 皮肤转成 PNG 供 Java 客户端下载） */
	protected $skinServer = null;

	public function __construct(Server $server){
		$this->server = $server;
		$this->bindAddress = $server->getIp() !== "" ? $server->getIp() : "0.0.0.0";
		//默认与服务器端口（RakNet UDP）相同；可在 server.properties 用 java-port 指定备用端口
		$javaPort = $server->getConfigInt("java-port", 0);
		$this->bindPort = ($javaPort > 0 and $javaPort <= 65535) ? $javaPort : $server->getPort();
		$this->onlineMode = $server->getConfigBoolean("java-online-mode", false);
		// No port of its own: skins are served over the Java port itself.
		$this->skinServer = new SkinServer($server);
	}

	/**
	 * @return SkinServer|null
	 */
	public function getSkinServer(){
		return $this->skinServer;
	}

	public function getServer() : Server{
		return $this->server;
	}

	public function isOnlineMode() : bool{
		return $this->onlineMode;
	}

	/**
	 * 启动 TCP 监听（默认与 RakNet UDP 同端口；UDP/TCP 互不冲突）
	 */
	public function startListening(){
		$errno = 0;
		$errstr = "";
		$ctx = stream_context_create(["socket" => ["so_reuseaddr" => true]]);
		$this->listenSocket = @stream_socket_server(
			"tcp://" . $this->bindAddress . ":" . $this->bindPort,
			$errno,
			$errstr,
			STREAM_SERVER_BIND | STREAM_SERVER_LISTEN,
			$ctx
		);
		if($this->listenSocket === false){
			$this->diagnoseBindFailure($errno, $errstr);
			return;
		}
		stream_set_blocking($this->listenSocket, false);
		$this->server->getLogger()->info("[Java互通] 已在端口 {$this->bindPort} 开启 Java 版1.8.9互通成功!如果进不去请检查端口是否开启tcp协议");
		if($this->skinServer !== null){
			// hand the bound port to the skin server; it answers HTTP on the
			// very same socket, so no second port / firewall rule is needed
			$this->skinServer->setEndpoint((int) $this->bindPort);
		}
	}

	/**
	 * TCP 绑定失败时的原因诊断
	 */
	private function diagnoseBindFailure(int $errno, string $errstr){
		$server = $this->server;
		$rconEnabled = $server->getConfigBoolean("enable-rcon", false);
			$server->getLogger()->warning("[Java互通] TCP {$this->bindPort} 监听失败 ($errno) $errstr —— 端口可能被其它程序占用，Java 版客户端将无法连接");
		}

	// ------------------------------------------------------------------
	// SourceInterface
	// ------------------------------------------------------------------

	public function putPacket(Player $player, $packet, $needACK = false, $immediate = true){
		if(!($player instanceof DesktopPlayer) or $player->javaSession === null){
			return null;
		}
		$session = $player->javaSession;
		if($session->isClosed()){
			return null;
		}

		// BatchPacket：解包后逐个翻译（0.14 伪装走 batch）
		if($packet instanceof BatchPacket and \is_string($packet->payload)){
			try{
				$payload = \zlib_decode($packet->payload);
			}catch(\Throwable $e){
				return null;
			}
			if($payload === false or $payload === ""){
				return null;
			}
			$offset = 0;
			$len = \strlen($payload);
			while($offset + 4 <= $len){
				$pktLen = Binary::readInt(\substr($payload, $offset, 4));
				$offset += 4;
				if($pktLen <= 0 or $offset + $pktLen > $len){
					break;
				}
				$buffer = \substr($payload, $offset, $pktLen);
				$offset += $pktLen;
				$core = $this->decodeCorePacket($player, $buffer);
				if($core !== null){
					$this->queueTranslated($session, Translator::serverToJava($player, $core));
				}
			}
			return null;
		}

		if($packet instanceof DataPacket){
			$this->queueTranslated($session, Translator::serverToJava($player, $packet));
		}

		return null;
	}

	/**
	 * 翻译器现在返回「包数组」：每个元素是一个完整 Java 包（packetId + payload）。
	 * 必须逐个调用 queuePacket，让每个包都带上各自的 [VarInt 长度] 前缀，
	 * 而不是把多个包拼起来再包一层长度。
	 *
	 * @param string[]|null $packets
	 */
	private function queueTranslated(JavaSession $session, ?array $packets) : void{
		if($packets === null){
			return;
		}
		foreach($packets as $pkt){
			$session->queuePacket($pkt);
		}
	}

	/**
	 * 把 batch 内的编码包解码成核心 DataPacket。
	 *
	 * 核心 decode() 为空的出站包（FullChunkData/UpdateBlock/MoveEntity/
	 * SetEntityMotion/RemoveEntity/RemovePlayer/AddItemEntity/MobEffect/
	 * PlayerList/LevelEvent/Explode/UpdateAttributes）由 CorePacketDecoder
	 * 手工还原字段——否则解出来的全是 null，区块与方块变更包会 100% 丢失。
	 */
	private function decodeCorePacket(Player $player, string $buffer) : ?DataPacket{
		$pid = \ord($buffer[0]);
		$class = self::$corePacketMap[$pid] ?? null;
		if($class === null){
			return null;
		}
		/** @var DataPacket $pk */
		$pk = new $class;
		$pk->setBuffer($buffer, 1);
		$pk->decode();
		CorePacketDecoder::decode($pk); // 补齐核心空 decode() 的出站包字段
		return $pk;
	}

	/** @var array<int, string> 核心包 ID -> 类名 */
	private static $corePacketMap = [
		PEInfo::START_GAME_PACKET => \pocketmine\network\protocol\StartGamePacket::class,
		PEInfo::FULL_CHUNK_DATA_PACKET => \pocketmine\network\protocol\FullChunkDataPacket::class,
		PEInfo::SET_TIME_PACKET => \pocketmine\network\protocol\SetTimePacket::class,
		PEInfo::MOVE_PLAYER_PACKET => \pocketmine\network\protocol\MovePlayerPacket::class,
		PEInfo::MOVE_ENTITY_PACKET => \pocketmine\network\protocol\MoveEntityPacket::class,
		PEInfo::TEXT_PACKET => \pocketmine\network\protocol\TextPacket::class,
		PEInfo::RESPAWN_PACKET => \pocketmine\network\protocol\RespawnPacket::class,
		PEInfo::SET_SPAWN_POSITION_PACKET => \pocketmine\network\protocol\SetSpawnPositionPacket::class,
		PEInfo::ADD_PLAYER_PACKET => \pocketmine\network\protocol\AddPlayerPacket::class,
		PEInfo::ADD_ENTITY_PACKET => \pocketmine\network\protocol\AddEntityPacket::class,
		PEInfo::ADD_ITEM_ENTITY_PACKET => \pocketmine\network\protocol\AddItemEntityPacket::class,
		PEInfo::REMOVE_PLAYER_PACKET => \pocketmine\network\protocol\RemovePlayerPacket::class,
		PEInfo::REMOVE_ENTITY_PACKET => \pocketmine\network\protocol\RemoveEntityPacket::class,
		PEInfo::CONTAINER_SET_CONTENT_PACKET => \pocketmine\network\protocol\ContainerSetContentPacket::class,
		PEInfo::CONTAINER_SET_SLOT_PACKET => \pocketmine\network\protocol\ContainerSetSlotPacket::class,
		PEInfo::CONTAINER_CLOSE_PACKET => \pocketmine\network\protocol\ContainerClosePacket::class,
		PEInfo::DISCONNECT_PACKET => \pocketmine\network\protocol\DisconnectPacket::class,
		PEInfo::ENTITY_EVENT_PACKET => \pocketmine\network\protocol\EntityEventPacket::class,
		PEInfo::SET_ENTITY_MOTION_PACKET => \pocketmine\network\protocol\SetEntityMotionPacket::class,
		PEInfo::ANIMATE_PACKET => \pocketmine\network\protocol\AnimatePacket::class,
		PEInfo::MOB_EFFECT_PACKET => \pocketmine\network\protocol\MobEffectPacket::class,
		PEInfo::MOB_EQUIPMENT_PACKET => \pocketmine\network\protocol\MobEquipmentPacket::class,
		PEInfo::SET_PLAYER_GAMETYPE_PACKET => \pocketmine\network\protocol\SetPlayerGameTypePacket::class,
		PEInfo::SET_DIFFICULTY_PACKET => \pocketmine\network\protocol\SetDifficultyPacket::class,
		PEInfo::UPDATE_BLOCK_PACKET => \pocketmine\network\protocol\UpdateBlockPacket::class,
		PEInfo::ADVENTURE_SETTINGS_PACKET => \pocketmine\network\protocol\AdventureSettingsPacket::class,
		PEInfo::PLAYER_LIST_PACKET => \pocketmine\network\protocol\PlayerListPacket::class,
		PEInfo::LEVEL_EVENT_PACKET => \pocketmine\network\protocol\LevelEventPacket::class,
		PEInfo::EXPLODE_PACKET => \pocketmine\network\protocol\ExplodePacket::class,
		PEInfo::SET_ENTITY_DATA_PACKET => \pocketmine\network\protocol\SetEntityDataPacket::class,
		PEInfo::UPDATE_ATTRIBUTES_PACKET => \pocketmine\network\protocol\UpdateAttributesPacket::class,
		PEInfo::PLAY_STATUS_PACKET => \pocketmine\network\protocol\PlayStatusPacket::class,
	];

	public function close(Player $player, $reason = "unknown reason"){
		if($player instanceof DesktopPlayer and $player->javaSession !== null){
			$player->javaSession->close((string) $reason);
		}
	}

	public function setName($name){
	}

	public function process(){
		if($this->shutdown or $this->listenSocket === null){
			return true;
		}

		// 接受新连接
		$read = [$this->listenSocket];
		$write = null;
		$except = null;
		$changed = @stream_select($read, $write, $except, 0, 0);
		if($changed !== false and $changed > 0){
		while(($conn = @stream_socket_accept($this->listenSocket, 0)) !== false){
			stream_set_blocking($conn, false);
			$addr = stream_socket_get_name($conn, true);
			$port = 0;
			$ip = $addr;
			if(strpos($addr, ":") !== false){
				[$ip, $port] = explode(":", $addr, 2);
				$port = (int) $port;
			}
			if(isset($this->blocked[$ip]) and $this->blocked[$ip] > time()){
				@fclose($conn);
				continue;
			}
			// The 1.8.9 client fetches player skins over plain HTTP, but we
			// do NOT open a second port for it: peek the first bytes and, if
			// this is an HTTP request, serve the PNG right here on the Java
			// port the client is already connected to.
			if($this->skinServer !== null and $this->skinServer->isRunning() and self::looksLikeHttp($conn)){
				if($this->skinServer->handleConnection($conn)){
					continue;
				}
				@fclose($conn);
				continue;
			}
			$session = new JavaSession($this, $conn, $ip, $port);
				$this->sessions[] = $session;
				if(\count($this->sessions) > 64){
					// 防止连接数过多
					$this->sessions[0]->close("Server full");
					\array_shift($this->sessions);
				}
			}
		}

		// 处理每个会话
		foreach($this->sessions as $session){
			$session->tick();
		}

		// 清理已关闭会话
		foreach($this->sessions as $i => $session){
			if($session->isClosed()){
				unset($this->sessions[$i]);
			}
		}
		if(\count($this->sessions) !== \count(array_filter($this->sessions))){
			$this->sessions = \array_values($this->sessions);
		}

		// 皮肤 HTTP 服务
		if($this->skinServer !== null){
			$this->skinServer->tick();
		}

		// 保活：Java 1.8 客户端 30 秒内没收到 KeepAlive 会掉线。
		// 1.8.9 (protocol 47) S00 Keep Alive carries a VARINT id, NOT a
		// 4-byte Int. Writing an Int here makes the client read 1 VarInt byte
		// then report "3 bytes extra" and drop the whole connection, which in
		// turn means chunks never finish arriving and blocks never render.
		if(++$this->keepAliveTick >= 200){ // 每 10 秒
			$this->keepAliveTick = 0;
			foreach($this->sessions as $session){
				if($session->status === JavaSession::STATUS_PLAY and !$session->isClosed()){
					$session->queuePacket(JavaBinary::writePacket(Info::P_S_KEEP_ALIVE, JavaBinary::writeVarInt(++$session->keepAliveId)));
				}
			}
		}

		return true;
	}

	/**
	 * Peek the first 4 bytes of a freshly accepted connection and tell
	 * whether it is an HTTP request instead of a Minecraft handshake.
	 *
	 * A false positive is impossible in practice: the first byte of a
	 * Minecraft frame is the packet length and the second one is the packet
	 * id, so "GET " would have to mean "length 71, id 0x45" -- 0x45 is not
	 * a valid id in either the handshake, status or login state.
	 */
	private static function looksLikeHttp($conn) : bool{
		$peek = @\stream_socket_recvfrom($conn, 4, \STREAM_PEEK);
		if(!\is_string($peek) or \strlen($peek) < 4){
			return false;
		}
		return $peek === "GET " or $peek === "HEAD" or $peek === "POST";
	}

	public function removeSession(JavaSession $session){
		foreach($this->sessions as $i => $s){
			if($s === $session){
				unset($this->sessions[$i]);
				break;
			}
		}
	}

	public function shutdown(){
		$this->shutdown = true;
		foreach($this->sessions as $session){
			$session->close("Server closed");
		}
		$this->sessions = [];
		if($this->skinServer !== null){
			$this->skinServer->shutdown();
		}
		if($this->listenSocket !== null and \is_resource($this->listenSocket)){
			@fclose($this->listenSocket);
			$this->listenSocket = null;
		}
	}

	public function emergencyShutdown(){
		$this->shutdown();
	}

	// ------------------------------------------------------------------
	// AdvancedSourceInterface
	// ------------------------------------------------------------------

	public function blockAddress($address, $timeout = 300){
		$this->blocked[$address] = time() + $timeout;
	}

	public function setNetwork(Network $network){
		$this->network = $network;
	}

	public function sendRawPacket($address, $port, $payload){
	}
}
