<?php

/**
 * 玩家协议完整闭环离线功能测试（core / v11 / v84）。
 *
 * 覆盖范围：
 *  - core 玩法包编解码往返与线格式（聊天、移动、动作、交互、用物品、方块、
 *    容器、手持/装备、生命/时间/状态）；
 *  - v84 登录解码/翻译 + 批包分发，以及 v84 玩法包入站翻译与出站回包；
 *  - v11 登录解码/翻译 + 批包分发，以及 v11 玩法包入站翻译与出站回包；
 *  - Network::processBatch 对 core/v84/v11 多帧批包的顺序分发；
 *  - 真实 Player/PlayerInventory 状态链路（槽位、手持、容器事务、移动、
 *    潜行动作、聊天与命令分发）以及畸形/未知包错误路径。
 *
 * 零依赖：不启动服务器、线程或 UDP；只在本文件内注册作用域自动加载器，
 * 使用唯一前缀的替身类，最后恢复 Server/Item/InventoryType 全局状态。
 */

use pocketmine\inventory\Inventory;
use pocketmine\inventory\InventoryType;
use pocketmine\inventory\PlayerInventory;
use pocketmine\item\Item;
use pocketmine\math\Vector3;
use pocketmine\network\compat\BatchCodec;
use pocketmine\network\DataPacketManager;
use pocketmine\network\Network;
use pocketmine\network\protocol\AnimatePacket;
use pocketmine\network\protocol\BatchPacket;
use pocketmine\network\protocol\ContainerSetContentPacket;
use pocketmine\network\protocol\ContainerSetSlotPacket;
use pocketmine\network\protocol\DataPacket;
use pocketmine\network\protocol\Info;
use pocketmine\network\protocol\InteractPacket;
use pocketmine\network\protocol\LoginPacket;
use pocketmine\network\protocol\MobArmorEquipmentPacket;
use pocketmine\network\protocol\MobEquipmentPacket;
use pocketmine\network\protocol\MoveEntityPacket;
use pocketmine\network\protocol\MovePlayerPacket;
use pocketmine\network\protocol\PlayStatusPacket;
use pocketmine\network\protocol\PlayerActionPacket;
use pocketmine\network\protocol\SetHealthPacket;
use pocketmine\network\protocol\SetTimePacket;
use pocketmine\network\protocol\StartGamePacket;
use pocketmine\network\protocol\TextPacket;
use pocketmine\network\protocol\UpdateBlockPacket;
use pocketmine\network\protocol\UseItemPacket;
use pocketmine\network\protocol\v11\AnimatePacket as AnimatePacketV11;
use pocketmine\network\protocol\v11\BatchPacket as BatchPacketV11;
use pocketmine\network\protocol\v11\ContainerSetContentPacket as ContainerSetContentPacketV11;
use pocketmine\network\protocol\v11\ContainerSetSlotPacket as ContainerSetSlotPacketV11;
use pocketmine\network\protocol\v11\Info as InfoV11;
use pocketmine\network\protocol\v11\InteractPacket as InteractPacketV11;
use pocketmine\network\protocol\v11\LoginPacket as LoginPacketV11;
use pocketmine\network\protocol\v11\MovePlayerPacket as MovePlayerPacketV11;
use pocketmine\network\protocol\v11\PlayerActionPacket as PlayerActionPacketV11;
use pocketmine\network\protocol\v11\PlayerEquipmentPacket as PlayerEquipmentPacketV11;
use pocketmine\network\protocol\v11\SetHealthPacket as SetHealthPacketV11;
use pocketmine\network\protocol\v11\StartGamePacket as StartGamePacketV11;
use pocketmine\network\protocol\v11\TextPacket as TextPacketV11;
use pocketmine\network\protocol\v11\UpdateBlockPacket as UpdateBlockPacketV11;
use pocketmine\network\protocol\v11\UseItemPacket as UseItemPacketV11;
use pocketmine\network\protocol\v84\AnimatePacketV84;
use pocketmine\network\protocol\v84\ContainerSetContentPacketV84;
use pocketmine\network\protocol\v84\ContainerSetSlotPacketV84;
use pocketmine\network\protocol\v84\InfoV84;
use pocketmine\network\protocol\v84\InteractPacketV84;
use pocketmine\network\protocol\v84\LoginPacketV84;
use pocketmine\network\protocol\v84\MobArmorEquipmentPacketV84;
use pocketmine\network\protocol\v84\MobEquipmentPacketV84;
use pocketmine\network\protocol\v84\MoveEntityPacketV84;
use pocketmine\network\protocol\v84\MovePlayerPacketV84;
use pocketmine\network\protocol\v84\PlayStatusPacketV84;
use pocketmine\network\protocol\v84\PlayerActionPacketV84;
use pocketmine\network\protocol\v84\SetHealthPacketV84;
use pocketmine\network\protocol\v84\SetTimePacketV84;
use pocketmine\network\protocol\v84\StartGamePacketV84;
use pocketmine\network\protocol\v84\TextPacketV84;
use pocketmine\network\protocol\v84\UpdateBlockPacketV84;
use pocketmine\network\protocol\v84\UseItemPacketV84;
use pocketmine\Player;
use pocketmine\Server;
use pocketmine\utils\Binary;
use pocketmine\utils\UUID;

spl_autoload_register(function($functionalGameplayClass){
	$prefixes = [
		"pocketmine\\" => dirname(__DIR__) . "/src/pocketmine/",
		"raklib\\" => dirname(__DIR__) . "/src/raklib/",
	];
	foreach($prefixes as $prefix => $directory){
		if(strpos($functionalGameplayClass, $prefix) === 0){
			$path = $directory . str_replace("\\", "/", substr($functionalGameplayClass, strlen($prefix))) . ".php";
			if(is_file($path)){
				require_once $path;
			}
			return;
		}
	}
});

if(!defined("ENDIANNESS")){
	define("ENDIANNESS", pack("d", 1) === "\77\360\0\0\0\0\0\0" ? Binary::BIG_ENDIAN : Binary::LITTLE_ENDIAN);
}

if(!defined("pocketmine\\DEBUG")){
	define("pocketmine\\DEBUG", 1);
}

class FunctionalGameplayProtocolFakePluginManager{

	public $events = [];

	public function callEvent($event){
		$this->events[] = $event;
		return $event;
	}

	public function getPermissionSubscriptions($permission){
		return [];
	}

	public function getPlugins(){
		return [];
	}

	public function useTimings(){
		return false;
	}
}

class FunctionalGameplayProtocolFakeLanguage{

	public function translateString($str, array $params = [], $onlyPrefix = null){
		if(count($params) >= 2){
			return (string) $params[0] . ": " . (string) $params[1];
		}
		if(count($params) === 1){
			return (string) $params[0];
		}
		return (string) $str;
	}
}

class FunctionalGameplayProtocolFakeServer extends Server{

	public $pluginManagerFixture;
	public $languageFixture;
	public $antiCheatFixture = null;
	public $dispatchedCommands = [];
	public $broadcastMessages = [];

	public function __construct(){
		$this->pluginManagerFixture = new FunctionalGameplayProtocolFakePluginManager();
		$this->languageFixture = new FunctionalGameplayProtocolFakeLanguage();
		$this->limitedCreative = false;
		$this->transactionTimeout = 2;
	}

	public function getPluginManager(){
		return $this->pluginManagerFixture;
	}

	public function getAntiCheat(){
		return $this->antiCheatFixture;
	}

	public function getTick(){
		return 0;
	}

	public function getLanguage(){
		return $this->languageFixture;
	}

	public function getAdvancedProperty($variable, $defaultValue = null, $cfg = null){
		return $defaultValue;
	}

	public function dispatchCommand(\pocketmine\command\CommandSender $sender, $commandLine){
		$this->dispatchedCommands[] = [$sender instanceof Player ? $sender->getName() : "", (string) $commandLine];
		return true;
	}

	public function broadcastMessage($message, $recipients = null) : int{
		$this->broadcastMessages[] = [(string) $message, is_array($recipients) ? count($recipients) : -1];
		if(is_array($recipients)){
			foreach($recipients as $recipient){
				$recipient->sendMessage($message);
			}
			return count($recipients);
		}
		return 1;
	}
}

class FunctionalGameplayProtocolCapturePlayer extends Player{

	public $captured = [];
	public $kicked = [];

	public function __construct($protocol){
		$this->protocol = (int) $protocol;
		$this->connected = true;
	}

	public function __destruct(){
	}

	public function handleDataPacket(DataPacket $packet){
		$this->captured[] = $packet;
	}

	public function dataPacket($packet, $needACK = false){
		return true;
	}

	public function directDataPacket($packet, $needACK = false){
		return true;
	}

	public function kick($reason = "", $isAdmin = true){
		$this->kicked[] = (string) $reason;
		return true;
	}
}

class FunctionalGameplayProtocolStatePlayer extends Player{

	public $capturedPackets = [];
	public $messages = [];
	private $gameplayName;

	public function __construct(Server $server, $name, $protocol = 70){
		$this->server = $server;
		$this->gameplayName = (string) $name;
		$this->username = (string) $name;
		$this->displayName = (string) $name;
		$this->protocol = (int) $protocol;
		$this->loggedIn = true;
		$this->connected = true;
		$this->spawned = true;
		$this->gamemode = 0;
		$this->id = 123;
		$this->level = (object) ["updateEntities" => []];
		$this->inventory = new PlayerInventory($this);
		$this->newPosition = new Vector3(0, 0, 0);
		$this->forceMovement = null;
		$this->teleportPosition = null;
	}

	public function __destruct(){
	}

	public function getName(){
		return $this->gameplayName;
	}

	public function getNameTag(){
		return $this->gameplayName;
	}

	public function dataPacket($packet, $needACK = false){
		$this->capturedPackets[] = $packet;
		return true;
	}

	public function directDataPacket($packet, $needACK = false){
		$this->capturedPackets[] = $packet;
		return true;
	}

	public function getWindowId(Inventory $inventory) : int{
		if($inventory === $this->inventory){
			return 0;
		}
		return -1;
	}

	public function getViewers(){
		return [$this];
	}

	public function sendMessage($message){
		$this->messages[] = (string) $message;
	}
}

class FunctionalGameplayProtocolTest{

	private const V84_UUID = "9287d66c-6245-4e51-8aee-ef4fb8735196";

	public static function run() : array{
		$itemList = new \ReflectionProperty(Item::class, "list");
		$itemList->setAccessible(true);
		$oldItems = $itemList->getValue();
		if(!is_array($oldItems) and !($oldItems instanceof \SplFixedArray)){
			$itemList->setValue(null, array_fill(0, 512, null));
		}

		$inventoryTypeDefault = new \ReflectionProperty(InventoryType::class, "default");
		$inventoryTypeDefault->setAccessible(true);
		$oldInventoryTypes = $inventoryTypeDefault->getValue();
		if(InventoryType::get(InventoryType::PLAYER) === null){
			InventoryType::init();
		}

		try{
			return array_merge(
				self::testCoreGameplayRoundtrips(),
				self::testV84LoginAndStartGame(),
				self::testV84GameplayTranslation(),
				self::testV11GameplayTranslation(),
				self::testNetworkBatchDispatch(),
				self::testPlayerStateFlow(),
				self::testProtocolErrorPaths()
			);
		}finally{
			$itemList->setValue(null, $oldItems);
			$inventoryTypeDefault->setValue(null, $oldInventoryTypes);
		}
	}

	private static function decodePacket($packet, string $buffer, int $offset = 1, $protocol = 70){
		$packet->setBuffer($buffer, $offset);
		if($protocol !== null and property_exists($packet, "protocol")){
			$packet->protocol = $protocol;
		}
		$packet->decode();
		return $packet;
	}

	private static function encodePacket($packet, $protocol = 70) : string{
		if($protocol !== null and property_exists($packet, "protocol") and method_exists($packet, "setProtocol")){
			$packet->setProtocol($protocol);
		}
		$packet->encode();
		return $packet->getBuffer();
	}

	private static function closeTo(float $left, float $right, float $epsilon = 0.0001) : bool{
		return abs($left - $right) <= $epsilon;
	}

	private static function framedPayload(array $frames) : string{
		$raw = "";
		foreach($frames as $frame){
			$raw .= pack("N", strlen($frame)) . $frame;
		}
		return BatchCodec::compress($raw);
	}

	private static function batchPacket(string $payload) : BatchPacket{
		$batch = new BatchPacket();
		$batch->payload = $payload;
		return $batch;
	}

	private static function batchPacketV11(string $payload) : BatchPacketV11{
		$batch = new BatchPacketV11();
		$batch->payload = $payload;
		return $batch;
	}

	private static function newNetwork() : Network{
		return new Network(new FunctionalGameplayProtocolFakeServer());
	}

	private static function getPrivate($object, string $class, string $property){
		$ref = new \ReflectionProperty($class, $property);
		$ref->setAccessible(true);
		return $ref->getValue($object);
	}

	private static function malformedCount(Network $network, Player $player) : int{
		$counters = self::getPrivate($network, Network::class, "malformedPacketCounters");
		$hash = spl_object_hash($player);
		if(!isset($counters[$hash])){
			return -1;
		}
		return (int) $counters[$hash]["count"];
	}

	private static function buildCoreUseItemBuffer(int $x, int $y, int $z, int $face, float $fx, float $fy, float $fz, float $posX, float $posY, float $posZ, int $slot, Item $item) : string{
		return chr(Info::USE_ITEM_PACKET)
			. Binary::writeInt($x) . Binary::writeInt($y) . Binary::writeInt($z)
			. chr($face)
			. Binary::writeFloat($fx) . Binary::writeFloat($fy) . Binary::writeFloat($fz)
			. Binary::writeFloat($posX) . Binary::writeFloat($posY) . Binary::writeFloat($posZ)
			. Binary::writeInt($slot)
			. Binary::writeShort($item->getId()) . chr($item->getCount()) . Binary::writeShort($item->getDamage())
			. pack("v", 0);
	}

	private static function buildV11UseItemBuffer(int $x, int $y, int $z, int $face, int $itemId, int $meta, int $eid, float $fx, float $fy, float $fz, float $posX, float $posY, float $posZ) : string{
		return chr(InfoV11::USE_ITEM_PACKET)
			. Binary::writeInt($x) . Binary::writeInt($y) . Binary::writeInt($z)
			. chr($face)
			. Binary::writeShort($itemId) . Binary::writeShort($meta)
			. Binary::writeLong($eid)
			. Binary::writeFloat($fx) . Binary::writeFloat($fy) . Binary::writeFloat($fz)
			. Binary::writeFloat($posX) . Binary::writeFloat($posY) . Binary::writeFloat($posZ);
	}

	private static function v84Token(array $data) : string{
		return "e30." . rtrim(strtr(base64_encode(json_encode($data)), "+/", "-_"), "=") . ".fixture";
	}

	private static function v84Skin() : string{
		return str_repeat("0123456789abcdef", 1024);
	}

	private static function makeV84LoginPacket(int $protocol, string $skin) : LoginPacketV84{
		$chain = json_encode(["chain" => [self::v84Token([
			"extraData" => ["displayName" => "V84Alex", "identity" => self::V84_UUID]
		])]]);
		$client = self::v84Token([
			"ClientRandomId" => 987654321,
			"ServerAddress" => "play.example:19132",
			"SkinId" => "Standard_Custom",
			"SkinData" => base64_encode($skin),
		]);
		$compressed = zlib_encode(pack("V", strlen($chain)) . $chain . pack("V", strlen($client)) . $client, ZLIB_ENCODING_DEFLATE);
		return new LoginPacketV84(chr(InfoV84::LOGIN_PACKET) . pack("NN", $protocol, strlen($compressed)) . $compressed, 1);
	}

	private static function buildV11LoginBuffer(string $username, int $protocol, int $clientId, bool $slim, string $skin) : string{
		return chr(InfoV11::LOGIN_PACKET)
			. pack("n", strlen($username)) . $username
			. Binary::writeInt($protocol) . Binary::writeInt($protocol) . Binary::writeInt($clientId)
			. chr($slim ? 1 : 0)
			. pack("n", strlen($skin)) . $skin;
	}

	private static function testCoreGameplayRoundtrips() : array{
		$out = [];

		$text = new TextPacket();
		$text->type = TextPacket::TYPE_CHAT;
		$text->source = "CoreAlex";
		$text->message = "hello core world";
		$encoded = self::encodePacket($text);
		$decoded = self::decodePacket(new TextPacket(), $encoded);
		$out[] = ["core_text_chat_roundtrip",
			$decoded->type === TextPacket::TYPE_CHAT and $decoded->source === "CoreAlex" and $decoded->message === "hello core world",
			"chat type/source/message 保留"];

		$translation = new TextPacket();
		$translation->type = TextPacket::TYPE_TRANSLATION;
		$translation->message = "multiplayer.player.joined";
		$translation->parameters = ["CoreAlex", "欢迎"];
		$decoded = self::decodePacket(new TextPacket(), self::encodePacket($translation));
		$out[] = ["core_text_translation_roundtrip",
			$decoded->type === TextPacket::TYPE_TRANSLATION and $decoded->message === "multiplayer.player.joined"
				and $decoded->parameters === ["CoreAlex", "欢迎"],
			"翻译 key + 参数顺序保留"];

		$move = new MovePlayerPacket();
		$move->eid = 1001;
		$move->x = 10.25;
		$move->y = 63.5;
		$move->z = -4.75;
		$move->yaw = 90.5;
		$move->bodyYaw = 180.25;
		$move->pitch = -12.5;
		$move->mode = MovePlayerPacket::MODE_ROTATION;
		$move->onGround = true;
		$decoded = self::decodePacket(new MovePlayerPacket(), self::encodePacket($move));
		$out[] = ["core_move_player_roundtrip",
			$decoded->eid === 1001 and self::closeTo($decoded->x, 10.25) and self::closeTo($decoded->y, 63.5)
				and self::closeTo($decoded->z, -4.75) and self::closeTo($decoded->yaw, 90.5)
				and self::closeTo($decoded->bodyYaw, 180.25) and self::closeTo($decoded->pitch, -12.5)
				and $decoded->mode === MovePlayerPacket::MODE_ROTATION and $decoded->onGround === true,
			"坐标/旋转/模式/落地标记保留"];

		$action = new PlayerActionPacket();
		$action->eid = 1001;
		$action->action = PlayerActionPacket::ACTION_START_BREAK;
		$action->x = 3;
		$action->y = 64;
		$action->z = -7;
		$action->face = 2;
		$decoded = self::decodePacket(new PlayerActionPacket(), self::encodePacket($action));
		$out[] = ["core_player_action_roundtrip",
			$decoded->eid === 1001 and $decoded->action === PlayerActionPacket::ACTION_START_BREAK
				and $decoded->x === 3 and $decoded->y === 64 and $decoded->z === -7 and $decoded->face === 2,
			"动作/坐标/面保留"];

		$interact = new InteractPacket();
		$interact->action = InteractPacket::ACTION_RIGHT_CLICK;
		$interact->target = 4321;
		$decoded = self::decodePacket(new InteractPacket(), self::encodePacket($interact));
		$out[] = ["core_interact_roundtrip",
			$decoded->action === InteractPacket::ACTION_RIGHT_CLICK and $decoded->target === 4321 and $decoded->eid === 4321,
			"目标实体同时写入 target/eid"];

		$item = Item::get(Item::STONE, 1, 7);
		$useBuffer = self::buildCoreUseItemBuffer(10, 64, -5, 3, 0.25, 0.5, 0.75, 10.5, 65.0, -4.5, 4, $item);
		$use = new UseItemPacket();
		self::decodePacket($use, $useBuffer);
		$use->decodeAdditional(70);
		$out[] = ["core_use_item_decode_additional",
			$use->x === 10 and $use->y === 64 and $use->z === -5 and $use->face === 3
				and self::closeTo($use->fx, 0.25) and self::closeTo($use->fy, 0.5) and self::closeTo($use->fz, 0.75)
				and self::closeTo($use->posX, 10.5) and self::closeTo($use->posY, 65.0) and self::closeTo($use->posZ, -4.5)
				and $use->slot === 4 and $use->item instanceof Item
				and $use->item->getId() === Item::STONE and $use->item->getDamage() === 1 and $use->item->getCount() === 7,
			"0.14 额外槽位与手持物品从线格式解出"];

		$slot = new ContainerSetSlotPacket();
		$slot->windowid = 0;
		$slot->slot = 12;
		$slot->hotbarSlot = 4;
		$slot->item = Item::get(Item::PLANKS, 2, 9);
		$decoded = self::decodePacket(new ContainerSetSlotPacket(), self::encodePacket($slot, 70), 1, 70);
		$out[] = ["core_container_set_slot_roundtrip",
			$decoded->windowid === 0 and $decoded->slot === 12 and $decoded->hotbarSlot === 4
				and $decoded->item->getId() === Item::PLANKS and $decoded->item->getDamage() === 2 and $decoded->item->getCount() === 9,
			"窗口/槽位/热栏/物品保留"];

		$content = new ContainerSetContentPacket();
		$content->windowid = ContainerSetContentPacket::SPECIAL_INVENTORY;
		$content->slots = [Item::get(Item::STONE, 0, 5), Item::get(Item::PLANKS, 3, 12)];
		$content->hotbar = [0, 1];
		$decoded = self::decodePacket(new ContainerSetContentPacket(), self::encodePacket($content, 70), 1, 70);
		$out[] = ["core_container_set_content_roundtrip",
			$decoded->windowid === 0 and count($decoded->slots) === 2
				and $decoded->slots[0]->getId() === Item::STONE and $decoded->slots[0]->getCount() === 5
				and $decoded->slots[1]->getId() === Item::PLANKS and $decoded->slots[1]->getDamage() === 3
				and $decoded->hotbar === [0, 1],
			"背包内容槽与 hotbar 映射保留"];

		$equipment = new MobEquipmentPacket();
		$equipment->eid = 55;
		$equipment->item = Item::get(Item::PLANKS, 1, 3);
		$equipment->slot = 2;
		$equipment->selectedSlot = 4;
		$decoded = self::decodePacket(new MobEquipmentPacket(), self::encodePacket($equipment));
		$out[] = ["core_mob_equipment_roundtrip",
			$decoded->eid === 55 and $decoded->item->getId() === Item::PLANKS and $decoded->item->getDamage() === 1
				and $decoded->item->getCount() === 3 and $decoded->slot === 2 and $decoded->selectedSlot === 4,
			"手持装备物品与槽位保留"];

		$armor = new MobArmorEquipmentPacket();
		$armor->eid = 55;
		$armor->slots = [Item::get(Item::STONE, 0, 1), Item::get(Item::PLANKS, 1, 1), Item::get(Item::AIR, 0, 0), Item::get(Item::STONE, 2, 1)];
		$decoded = self::decodePacket(new MobArmorEquipmentPacket(), self::encodePacket($armor));
		$out[] = ["core_mob_armor_equipment_roundtrip",
			$decoded->eid === 55 and $decoded->slots[0]->getId() === Item::STONE and $decoded->slots[1]->getId() === Item::PLANKS
				and $decoded->slots[1]->getDamage() === 1 and $decoded->slots[2]->getId() === Item::AIR
				and $decoded->slots[3]->getDamage() === 2,
			"四格盔甲槽（含空气）保留"];

		$animate = new AnimatePacket();
		$animate->action = 3;
		$animate->eid = 99;
		$decoded = self::decodePacket(new AnimatePacket(), self::encodePacket($animate));
		$out[] = ["core_animate_roundtrip", $decoded->action === 3 and $decoded->eid === 99, "动作/实体保留"];

		$health = new SetHealthPacket();
		$health->health = 17;
		$decoded = self::decodePacket(new SetHealthPacket(), self::encodePacket($health));
		$out[] = ["core_set_health_roundtrip", $decoded->health === 17, "生命值保留"];

		$time = new SetTimePacket();
		$time->time = 6000;
		$time->started = true;
		$timeBuffer = self::encodePacket($time);
		$out[] = ["core_set_time_wire",
			ord($timeBuffer[0]) === Info::SET_TIME_PACKET and Binary::readInt(substr($timeBuffer, 1, 4)) === 6000
				and ord($timeBuffer[5]) === 1 and strlen($timeBuffer) === 6,
			"时间 int + started byte 线格式"];

		$playStatus = new PlayStatusPacket();
		$playStatus->status = PlayStatusPacket::PLAYER_SPAWN;
		$statusBuffer = self::encodePacket($playStatus);
		$out[] = ["core_play_status_wire",
			ord($statusBuffer[0]) === Info::PLAY_STATUS_PACKET and Binary::readInt(substr($statusBuffer, 1, 4)) === PlayStatusPacket::PLAYER_SPAWN,
			"状态码线格式"];

		$block = new UpdateBlockPacket();
		$block->records = [[10, 20, 64, 1, 2, 3], [-5, 7, 63, 3, 0, 1]];
		$blockBuffer = self::encodePacket($block);
		$recordOne = substr($blockBuffer, 5, 11);
		$recordTwo = substr($blockBuffer, 16, 11);
		$out[] = ["core_update_block_wire",
			ord($blockBuffer[0]) === Info::UPDATE_BLOCK_PACKET and Binary::readInt(substr($blockBuffer, 1, 4)) === 2
				and strlen($blockBuffer) === 27
				and Binary::readInt(substr($recordOne, 0, 4)) === 10 and Binary::readInt(substr($recordOne, 4, 4)) === 20
				and ord($recordOne[8]) === 64 and ord($recordOne[9]) === 1 and ord($recordOne[10]) === ((3 << 4) | 2)
				and Binary::readInt(substr($recordTwo, 0, 4)) === -5 and Binary::readInt(substr($recordTwo, 4, 4)) === 7
				and ord($recordTwo[8]) === 63 and ord($recordTwo[9]) === 3 and ord($recordTwo[10]) === ((1 << 4) | 0),
			"方块记录 x/z/y/id/flags+meta 线格式"];

		$moveEntity = new MoveEntityPacket();
		$moveEntity->entities = [[7, 1.5, 64.25, 2.5, 10.0, 20.0, 30.0]];
		$entityBuffer = self::encodePacket($moveEntity);
		$out[] = ["core_move_entity_wire",
			ord($entityBuffer[0]) === Info::MOVE_ENTITY_PACKET and Binary::readInt(substr($entityBuffer, 1, 4)) === 1
				and Binary::readLong(substr($entityBuffer, 5, 8)) === 7
				and self::closeTo(Binary::readFloat(substr($entityBuffer, 13, 4)), 1.5)
				and self::closeTo(Binary::readFloat(substr($entityBuffer, 17, 4)), 64.25)
				and self::closeTo(Binary::readFloat(substr($entityBuffer, 21, 4)), 2.5)
				and self::closeTo(Binary::readFloat(substr($entityBuffer, 25, 4)), 10.0)
				and self::closeTo(Binary::readFloat(substr($entityBuffer, 29, 4)), 20.0)
				and self::closeTo(Binary::readFloat(substr($entityBuffer, 33, 4)), 30.0),
			"实体移动记录顺序 eid/x/y/z/yaw/headYaw/pitch"];

		return $out;
	}

	private static function testV84LoginAndStartGame() : array{
		$out = [];
		$skin = self::v84Skin();

		$login = self::makeV84LoginPacket(84, $skin);
		$login->decode();
		$out[] = ["v84_login_decode_fields",
			$login->protocol === 84 and $login->username === "V84Alex"
				and $login->clientUUID === self::V84_UUID and $login->clientId === 987654321
				and $login->skinId === "Standard_Custom" and $login->skin === $skin
				and $login->serverAddress === "play.example:19132",
			"0.15 登录字段与皮肤数据解码"];

		$coreLogin = DataPacketManager::toCorePacket($login);
		$out[] = ["v84_login_translate_core",
			$coreLogin instanceof LoginPacket
				and $coreLogin->protocol1 === 84 and $coreLogin->protocol2 === 84
				and $coreLogin->username === "V84Alex" and $coreLogin->clientId === 987654321
				and $coreLogin->clientUUID instanceof UUID and $coreLogin->clientUUID->toString() === self::V84_UUID
				and $coreLogin->skinName === "Standard_Custom" and $coreLogin->skin === $skin
				and $coreLogin->serverAddress === "play.example:19132",
			"v84 LoginPacketV84 -> core LoginPacket"];

		$network = self::newNetwork();
		$player = new FunctionalGameplayProtocolCapturePlayer(84);
		$batchLogin = self::makeV84LoginPacket(84, $skin);
		$frame = chr(0xfe) . $batchLogin->getBuffer();
		$network->processBatch(self::batchPacket(self::framedPayload([$frame])), $player);
		$captured = $player->captured[0] ?? null;
		$out[] = ["v84_login_batch_dispatch",
			count($player->captured) === 1 and $captured instanceof LoginPacket
				and !($captured instanceof LoginPacketV84) and $captured->protocol1 === 84
				and $captured->username === "V84Alex" and $captured->skin === $skin
				and count($player->kicked) === 0,
			"0xfe 帧批包解码并翻译 core LoginPacket 后分发"];

		$startGame = new StartGamePacket();
		$startGame->seed = 123456789;
		$startGame->dimension = 0;
		$startGame->generator = 1;
		$startGame->gamemode = 1;
		$startGame->eid = 1001;
		$startGame->spawnX = 10;
		$startGame->spawnY = 64;
		$startGame->spawnZ = 20;
		$startGame->x = 10.5;
		$startGame->y = 65.0;
		$startGame->z = 20.5;
		$startGame->unknown = "world";
		$coreBuffer = self::encodePacket($startGame, 70);
		$v84StartGame = DataPacketManager::toProtocol015Packet($startGame);
		$v84StartBuffer = "";
		if($v84StartGame instanceof StartGamePacketV84){
			$v84StartBuffer = self::encodePacket($v84StartGame, null);
		}
		$out[] = ["v84_startgame_translate_wire",
			$v84StartGame instanceof StartGamePacketV84
				and ord($coreBuffer[0]) === Info::START_GAME_PACKET and ord($v84StartBuffer[0]) === InfoV84::START_GAME_PACKET
				and substr($coreBuffer, 1) === substr($v84StartBuffer, 1)
				and $v84StartGame->seed === 123456789 and $v84StartGame->dimension === 0
				and $v84StartGame->generator === 1 and $v84StartGame->gamemode === 1 and $v84StartGame->eid === 1001
				and $v84StartGame->spawnX === 10 and $v84StartGame->spawnY === 64 and $v84StartGame->spawnZ === 20
				and self::closeTo($v84StartGame->x, 10.5) and self::closeTo($v84StartGame->y, 65.0) and self::closeTo($v84StartGame->z, 20.5)
				and strlen($v84StartBuffer) > 30,
			"core StartGame -> v84 StartGame 字段与包体一致"];

		$playStatus = new PlayStatusPacket();
		$playStatus->status = PlayStatusPacket::LOGIN_SUCCESS;
		$coreStatusBuffer = self::encodePacket($playStatus, 70);
		$v84Status = DataPacketManager::toProtocol015Packet($playStatus);
		$v84StatusBuffer = $v84Status instanceof PlayStatusPacketV84 ? self::encodePacket($v84Status, null) : "";
		$out[] = ["v84_play_status_translate_wire",
			$v84Status instanceof PlayStatusPacketV84 and $v84Status->status === PlayStatusPacket::LOGIN_SUCCESS
				and ord($v84StatusBuffer[0]) === InfoV84::PLAY_STATUS_PACKET
				and Binary::readInt(substr($v84StatusBuffer, 1, 4)) === PlayStatusPacket::LOGIN_SUCCESS
				and substr($coreStatusBuffer, 1) === substr($v84StatusBuffer, 1),
			"core PlayStatus -> v84 PlayStatus 登录成功状态"];

		$player84 = new FunctionalGameplayProtocolCapturePlayer(84);
		$player11 = new FunctionalGameplayProtocolCapturePlayer(21);
		$routedText = new TextPacket();
		$routedText->type = TextPacket::TYPE_CHAT;
		$routedText->source = "Router";
		$routedText->message = "route";
		$out[] = ["data_packet_manager_protocol_routing",
			DataPacketManager::parsePacket($player84, clone $routedText) instanceof TextPacketV84
				and DataPacketManager::parsePacket($player11, clone $routedText) instanceof TextPacketV11
				and DataPacketManager::parsePacket(new FunctionalGameplayProtocolCapturePlayer(70), clone $routedText) instanceof TextPacket,
			"parsePacket 按玩家协议路由到 v84/v11/core"];

		return $out;
	}

	private static function testV84GameplayTranslation() : array{
		$out = [];

		$text = new TextPacketV84();
		$text->type = TextPacketV84::TYPE_CHAT;
		$text->source = "V84Alex";
		$text->message = "hello v84";
		$buffer = self::encodePacket($text, null);
		$decoded = self::decodePacket(new TextPacketV84(), $buffer, 1, null);
		$core = DataPacketManager::toCorePacket($decoded);
		$out[] = ["v84_text_chat_to_core",
			ord($buffer[0]) === InfoV84::TEXT_PACKET and $core instanceof TextPacket and !($core instanceof TextPacketV84)
				and $core->type === TextPacket::TYPE_CHAT and $core->source === "V84Alex" and $core->message === "hello v84",
			"v84 聊天入站解码并翻译 core"];

		$text = new TextPacketV84();
		$text->type = TextPacketV84::TYPE_TRANSLATION;
		$text->message = "multiplayer.player.joined";
		$text->parameters = ["V84Alex", "欢迎"];
		$decoded = self::decodePacket(new TextPacketV84(), self::encodePacket($text, null), 1, null);
		$core = DataPacketManager::toCorePacket($decoded);
		$out[] = ["v84_text_translation_to_core",
			$core instanceof TextPacket and $core->type === TextPacket::TYPE_TRANSLATION
				and $core->message === "multiplayer.player.joined" and $core->parameters === ["V84Alex", "欢迎"],
			"v84 翻译参数入站保留"];

		$move = new MovePlayerPacketV84();
		$move->eid = 1001;
		$move->x = 3.25;
		$move->y = 64.5;
		$move->z = -8.75;
		$move->yaw = 90.0;
		$move->bodyYaw = 180.0;
		$move->pitch = -15.0;
		$move->mode = MovePlayerPacketV84::MODE_NORMAL;
		$move->onGround = true;
		$decoded = self::decodePacket(new MovePlayerPacketV84(), self::encodePacket($move, null), 1, null);
		$core = DataPacketManager::toCorePacket($decoded);
		$out[] = ["v84_move_player_to_core",
			$core instanceof MovePlayerPacket and $core->eid === 1001
				and self::closeTo($core->x, 3.25) and self::closeTo($core->y, 64.5) and self::closeTo($core->z, -8.75)
				and self::closeTo($core->yaw, 90.0) and self::closeTo($core->bodyYaw, 180.0)
				and self::closeTo($core->pitch, -15.0) and $core->onGround === true,
			"v84 移动入站翻译 core 字段一致"];

		$action = new PlayerActionPacketV84();
		$action->eid = 1001;
		$action->action = PlayerActionPacketV84::ACTION_START_BREAK;
		$action->x = 3;
		$action->y = 64;
		$action->z = -8;
		$action->face = 1;
		$decoded = self::decodePacket(new PlayerActionPacketV84(), self::encodePacket($action, null), 1, null);
		$core = DataPacketManager::toCorePacket($decoded);
		$out[] = ["v84_player_action_to_core",
			$core instanceof PlayerActionPacket and $core->eid === 1001
				and $core->action === PlayerActionPacket::ACTION_START_BREAK
				and $core->x === 3 and $core->y === 64 and $core->z === -8 and $core->face === 1,
			"v84 方块动作入站翻译 core"];

		$interact = new InteractPacketV84();
		$interact->action = InteractPacketV84::ACTION_RIGHT_CLICK;
		$interact->target = 4321;
		$decoded = self::decodePacket(new InteractPacketV84(), self::encodePacket($interact, null), 1, null);
		$core = DataPacketManager::toCorePacket($decoded);
		$out[] = ["v84_interact_to_core",
			$core instanceof InteractPacket and $core->action === InteractPacket::ACTION_RIGHT_CLICK and $core->target === 4321,
			"v84 交互目标入站翻译 core"];

		$item = Item::get(Item::STONE, 1, 5);
		$useBuffer = chr(InfoV84::USE_ITEM_PACKET)
			. Binary::writeInt(3) . Binary::writeInt(64) . Binary::writeInt(-2)
			. chr(4)
			. Binary::writeFloat(0.25) . Binary::writeFloat(0.5) . Binary::writeFloat(0.75)
			. Binary::writeFloat(3.5) . Binary::writeFloat(64.0) . Binary::writeFloat(-1.5)
			. Binary::writeInt(6)
			. Binary::writeShort($item->getId()) . chr($item->getCount()) . Binary::writeShort($item->getDamage())
			. Binary::writeLShort(0);
		$use = self::decodePacket(new UseItemPacketV84(), $useBuffer, 1, null);
		$core = DataPacketManager::toCorePacket($use);
		$out[] = ["v84_use_item_to_core",
			$core instanceof UseItemPacket and $core->x === 3 and $core->y === 64 and $core->z === -2 and $core->face === 4
				and self::closeTo($core->fx, 0.25) and self::closeTo($core->fy, 0.5) and self::closeTo($core->fz, 0.75)
				and self::closeTo($core->posX, 3.5) and self::closeTo($core->posY, 64.0) and self::closeTo($core->posZ, -1.5)
				and $core->slot === 6 and $core->item instanceof Item
				and $core->item->getId() === Item::STONE and $core->item->getDamage() === 1 and $core->item->getCount() === 5,
			"v84 用物品包解码并翻译 core"];

		$slot = new ContainerSetSlotPacketV84();
		$slot->windowid = 0;
		$slot->slot = 12;
		$slot->hotbarSlot = 4;
		$slot->item = Item::get(Item::PLANKS, 2, 9);
		$decoded = self::decodePacket(new ContainerSetSlotPacketV84(), self::encodePacket($slot, null), 1, null);
		$core = DataPacketManager::toCorePacket($decoded);
		$out[] = ["v84_container_set_slot_to_core",
			$core instanceof ContainerSetSlotPacket and $core->windowid === 0 and $core->slot === 12 and $core->hotbarSlot === 4
				and $core->item->getId() === Item::PLANKS and $core->item->getDamage() === 2 and $core->item->getCount() === 9,
			"v84 容器单槽入站翻译 core"];

		$content = new ContainerSetContentPacketV84();
		$content->windowid = ContainerSetContentPacketV84::SPECIAL_INVENTORY;
		$content->slots = [Item::get(Item::STONE, 0, 5), Item::get(Item::PLANKS, 3, 12)];
		$content->hotbar = [0, 1];
		$decoded = self::decodePacket(new ContainerSetContentPacketV84(), self::encodePacket($content, null), 1, null);
		$core = DataPacketManager::toCorePacket($decoded);
		$out[] = ["v84_container_set_content_to_core",
			$core instanceof ContainerSetContentPacket and $core->windowid === 0 and count($core->slots) === 2
				and $core->slots[0]->getId() === Item::STONE and $core->slots[0]->getCount() === 5
				and $core->slots[1]->getId() === Item::PLANKS and $core->slots[1]->getDamage() === 3
				and $core->hotbar === [0, 1],
			"v84 容器内容与 hotbar 入站翻译 core"];

		$equipment = new MobEquipmentPacketV84();
		$equipment->eid = 55;
		$equipment->item = Item::get(Item::PLANKS, 1, 3);
		$equipment->slot = 2;
		$equipment->selectedSlot = 4;
		$decoded = self::decodePacket(new MobEquipmentPacketV84(), self::encodePacket($equipment, null), 1, null);
		$core = DataPacketManager::toCorePacket($decoded);
		$out[] = ["v84_mob_equipment_to_core",
			$core instanceof MobEquipmentPacket and $core->eid === 55
				and $core->item->getId() === Item::PLANKS and $core->item->getDamage() === 1 and $core->item->getCount() === 3
				and $core->slot === 2 and $core->selectedSlot === 4,
			"v84 手持装备入站翻译 core"];

		$animate = new AnimatePacketV84();
		$animate->action = 3;
		$animate->eid = 99;
		$decoded = self::decodePacket(new AnimatePacketV84(), self::encodePacket($animate, null), 1, null);
		$core = DataPacketManager::toCorePacket($decoded);
		$out[] = ["v84_animate_to_core",
			$core instanceof AnimatePacket and $core->action === 3 and $core->eid === 99,
			"v84 动画入站翻译 core"];

		$coreText = new TextPacket();
		$coreText->type = TextPacket::TYPE_TRANSLATION;
		$coreText->message = "multiplayer.player.joined";
		$coreText->parameters = ["V84Alex", "Steve"];
		$v84Text = DataPacketManager::toProtocol015Packet($coreText);
		$decoded = $v84Text instanceof TextPacketV84
			? self::decodePacket(new TextPacketV84(), self::encodePacket($v84Text, null), 1, null)
			: null;
		$out[] = ["v84_text_outbound_roundtrip",
			$decoded instanceof TextPacketV84 and $decoded->type === TextPacket::TYPE_TRANSLATION
				and $decoded->message === "multiplayer.player.joined" and $decoded->parameters === ["V84Alex", "Steve"],
			"core 翻译文本 -> v84 编解码往返"];

		$coreMove = new MovePlayerPacket();
		$coreMove->eid = 1001;
		$coreMove->x = 7.25;
		$coreMove->y = 64.5;
		$coreMove->z = -3.75;
		$coreMove->yaw = 45.0;
		$coreMove->bodyYaw = 90.0;
		$coreMove->pitch = 10.0;
		$coreMove->mode = MovePlayerPacket::MODE_NORMAL;
		$coreMove->onGround = true;
		$v84Move = DataPacketManager::toProtocol015Packet($coreMove);
		$decoded = $v84Move instanceof MovePlayerPacketV84
			? self::decodePacket(new MovePlayerPacketV84(), self::encodePacket($v84Move, null), 1, null)
			: null;
		$out[] = ["v84_move_player_outbound_roundtrip",
			$decoded instanceof MovePlayerPacketV84 and $decoded->eid === 1001
				and self::closeTo($decoded->x, 7.25) and self::closeTo($decoded->y, 64.5) and self::closeTo($decoded->z, -3.75)
				and self::closeTo($decoded->yaw, 45.0) and self::closeTo($decoded->bodyYaw, 90.0)
				and self::closeTo($decoded->pitch, 10.0) and $decoded->onGround === true,
			"core 移动 -> v84 编解码往返"];

		$coreBlock = new UpdateBlockPacket();
		$coreBlock->records = [[10, 20, 64, 1, 2, 3], [-5, 7, 63, 3, 5, 1]];
		$v84Blocks = DataPacketManager::toProtocol015Packets($coreBlock);
		$blockOk = count($v84Blocks) === 2;
		if($blockOk){
			$first = $v84Blocks[0];
			$second = $v84Blocks[1];
			$blockOk = $first instanceof UpdateBlockPacketV84 and $second instanceof UpdateBlockPacketV84;
			if($blockOk){
				$firstBuffer = self::encodePacket($first, null);
				$secondBuffer = self::encodePacket($second, null);
				$blockOk = ord($firstBuffer[0]) === InfoV84::UPDATE_BLOCK_PACKET
					and Binary::readInt(substr($firstBuffer, 1, 4)) === 10
					and Binary::readInt(substr($firstBuffer, 5, 4)) === 20
					and ord($firstBuffer[9]) === 64 and ord($firstBuffer[10]) === 1 and ord($firstBuffer[11]) === ((3 << 4) | 2)
					and Binary::readInt(substr($secondBuffer, 1, 4)) === -5
					and Binary::readInt(substr($secondBuffer, 5, 4)) === 7
					and ord($secondBuffer[9]) === 63 and ord($secondBuffer[10]) === 3 and ord($secondBuffer[11]) === ((1 << 4) | 5)
					and strlen($firstBuffer) === 12 and strlen($secondBuffer) === 12;
			}
		}
		$out[] = ["v84_update_block_split_wire", $blockOk, "core 多方块更新拆成独立 v84 包并保持线字段"];

		$coreSlot = new ContainerSetSlotPacket();
		$coreSlot->windowid = 0;
		$coreSlot->slot = 12;
		$coreSlot->hotbarSlot = 4;
		$coreSlot->item = Item::get(Item::PLANKS, 2, 9);
		$v84Slot = DataPacketManager::toProtocol015Packet($coreSlot);
		$decoded = $v84Slot instanceof ContainerSetSlotPacketV84
			? self::decodePacket(new ContainerSetSlotPacketV84(), self::encodePacket($v84Slot, null), 1, null)
			: null;
		$out[] = ["v84_container_set_slot_outbound_roundtrip",
			$decoded instanceof ContainerSetSlotPacketV84 and $decoded->windowid === 0 and $decoded->slot === 12
				and $decoded->hotbarSlot === 4 and $decoded->item->getId() === Item::PLANKS
				and $decoded->item->getDamage() === 2 and $decoded->item->getCount() === 9,
			"core 容器单槽 -> v84 编解码往返"];

		$coreContent = new ContainerSetContentPacket();
		$coreContent->windowid = ContainerSetContentPacket::SPECIAL_INVENTORY;
		$coreContent->slots = [Item::get(Item::STONE, 0, 5), Item::get(Item::PLANKS, 3, 12)];
		$coreContent->hotbar = [0, 1];
		$v84Content = DataPacketManager::toProtocol015Packet($coreContent);
		$decoded = $v84Content instanceof ContainerSetContentPacketV84
			? self::decodePacket(new ContainerSetContentPacketV84(), self::encodePacket($v84Content, null), 1, null)
			: null;
		$out[] = ["v84_container_set_content_outbound_roundtrip",
			$decoded instanceof ContainerSetContentPacketV84 and $decoded->windowid === 0
				and count($decoded->slots) === 2 and $decoded->slots[0]->getId() === Item::STONE
				and $decoded->slots[1]->getId() === Item::PLANKS and $decoded->slots[1]->getDamage() === 3
				and $decoded->hotbar === [0, 1],
			"core 背包内容 -> v84 编解码往返"];

		$coreEquipment = new MobEquipmentPacket();
		$coreEquipment->eid = 55;
		$coreEquipment->item = Item::get(Item::PLANKS, 1, 3);
		$coreEquipment->slot = 2;
		$coreEquipment->selectedSlot = 4;
		$v84Equipment = DataPacketManager::toProtocol015Packet($coreEquipment);
		$decoded = $v84Equipment instanceof MobEquipmentPacketV84
			? self::decodePacket(new MobEquipmentPacketV84(), self::encodePacket($v84Equipment, null), 1, null)
			: null;
		$out[] = ["v84_mob_equipment_outbound_roundtrip",
			$decoded instanceof MobEquipmentPacketV84 and $decoded->eid === 55
				and $decoded->item->getId() === Item::PLANKS and $decoded->item->getDamage() === 1
				and $decoded->item->getCount() === 3 and $decoded->slot === 2 and $decoded->selectedSlot === 4,
			"core 手持装备 -> v84 编解码往返"];

		$coreArmor = new MobArmorEquipmentPacket();
		$coreArmor->eid = 55;
		$coreArmor->slots = [Item::get(Item::STONE, 0, 1), Item::get(Item::PLANKS, 1, 1), Item::get(Item::AIR, 0, 0), Item::get(Item::STONE, 2, 1)];
		$v84Armor = DataPacketManager::toProtocol015Packet($coreArmor);
		$decoded = $v84Armor instanceof MobArmorEquipmentPacketV84
			? self::decodePacket(new MobArmorEquipmentPacketV84(), self::encodePacket($v84Armor, null), 1, null)
			: null;
		$out[] = ["v84_mob_armor_equipment_outbound_roundtrip",
			$decoded instanceof MobArmorEquipmentPacketV84 and $decoded->eid === 55
				and $decoded->slots[0]->getId() === Item::STONE and $decoded->slots[1]->getId() === Item::PLANKS
				and $decoded->slots[1]->getDamage() === 1 and $decoded->slots[2]->getId() === Item::AIR
				and $decoded->slots[3]->getDamage() === 2,
			"core 盔甲装备 -> v84 编解码往返"];

		$coreHealth = new SetHealthPacket();
		$coreHealth->health = 13;
		$v84Health = DataPacketManager::toProtocol015Packet($coreHealth);
		$decoded = $v84Health instanceof SetHealthPacketV84
			? self::decodePacket(new SetHealthPacketV84(), self::encodePacket($v84Health, null), 1, null)
			: null;
		$out[] = ["v84_set_health_outbound",
			$decoded instanceof SetHealthPacketV84 and $decoded->health === 13,
			"core SetHealth -> v84 往返"];

		$coreTime = new SetTimePacket();
		$coreTime->time = 12000;
		$coreTime->started = false;
		$v84Time = DataPacketManager::toProtocol015Packet($coreTime);
		$timeBuffer = $v84Time instanceof SetTimePacketV84 ? self::encodePacket($v84Time, null) : "";
		$out[] = ["v84_set_time_outbound",
			$v84Time instanceof SetTimePacketV84 and ord($timeBuffer[0]) === InfoV84::SET_TIME_PACKET
				and Binary::readInt(substr($timeBuffer, 1, 4)) === 12000 and ord($timeBuffer[5]) === 0,
			"core SetTime -> v84 时间/启动标记线格式"];

		$coreAnimate = new AnimatePacket();
		$coreAnimate->action = 3;
		$coreAnimate->eid = 99;
		$v84Animate = DataPacketManager::toProtocol015Packet($coreAnimate);
		$decoded = $v84Animate instanceof AnimatePacketV84
			? self::decodePacket(new AnimatePacketV84(), self::encodePacket($v84Animate, null), 1, null)
			: null;
		$out[] = ["v84_animate_outbound",
			$decoded instanceof AnimatePacketV84 and $decoded->action === 3 and $decoded->eid === 99,
			"core Animate -> v84 往返"];

		$coreMoveEntity = new MoveEntityPacket();
		$coreMoveEntity->entities = [[7, 1.5, 64.25, 2.5, 90.0, 180.0, 45.0]];
		$v84Entities = DataPacketManager::toProtocol015Packets($coreMoveEntity);
		$decoded = null;
		if(count($v84Entities) === 1 and $v84Entities[0] instanceof MoveEntityPacketV84){
			$decoded = self::decodePacket(new MoveEntityPacketV84(), self::encodePacket($v84Entities[0], null), 1, null);
		}
		$out[] = ["v84_move_entity_outbound",
			$decoded instanceof MoveEntityPacketV84 and $decoded->eid === 7
				and self::closeTo($decoded->x, 1.5) and self::closeTo($decoded->y, 64.25) and self::closeTo($decoded->z, 2.5)
				and self::closeTo($decoded->yaw, 90.0) and self::closeTo($decoded->headYaw, 180.0)
				and self::closeTo($decoded->pitch, 45.0),
			"core MoveEntity -> v84 单实体拆分与角度量化往返"];

		return $out;
	}

	private static function testV11GameplayTranslation() : array{
		$out = [];
		$skin = str_repeat("S", 64 * 32 * 4);

		$loginBuffer = self::buildV11LoginBuffer("V11Alex", 27, 123456, false, $skin);
		$login = self::decodePacket(new LoginPacketV11(), $loginBuffer, 1, 27);
		$coreLogin = DataPacketManager::toCorePacket($login);
		$expectedUuid = UUID::fromData("v11", "v11alex", "123456");
		$out[] = ["v11_login_decode_to_core",
			$login->username === "V11Alex" and $login->protocol1 === 27 and $login->protocol2 === 27
				and $login->clientId === 123456 and $login->slim === false and $login->skin === $skin
				and $coreLogin instanceof LoginPacket and $coreLogin->username === "V11Alex"
				and $coreLogin->protocol1 === 27 and $coreLogin->protocol2 === 27
				and $coreLogin->clientId === 123456 and $coreLogin->skinName === "Standard_Steve"
				and $coreLogin->skin === $skin
				and $coreLogin->clientUUID instanceof UUID and $coreLogin->clientUUID->toString() === $expectedUuid->toString(),
			"v11 登录线格式解码并翻译 core LoginPacket"];

		$text = new TextPacketV11();
		$text->type = TextPacketV11::TYPE_CHAT;
		$text->source = "V11Alex";
		$text->message = "hello v11";
		$buffer = self::encodePacket($text, 27);
		$decoded = self::decodePacket(new TextPacketV11(), $buffer, 1, 27);
		$core = DataPacketManager::toCorePacket($decoded);
		$out[] = ["v11_text_chat_to_core",
			ord($buffer[0]) === InfoV11::TEXT_PACKET and $core instanceof TextPacket and !($core instanceof TextPacketV11)
				and $core->type === TextPacket::TYPE_CHAT and $core->source === "V11Alex" and $core->message === "hello v11",
			"v11 聊天入站翻译 core"];

		$move = new MovePlayerPacketV11();
		$move->eid = 1001;
		$move->x = 5.25;
		$move->y = 64.5;
		$move->z = -2.75;
		$move->yaw = 90.0;
		$move->bodyYaw = 180.0;
		$move->pitch = -10.0;
		$move->mode = MovePlayerPacketV11::MODE_NORMAL;
		$move->onGround = true;
		$decoded = self::decodePacket(new MovePlayerPacketV11(), self::encodePacket($move, 27), 1, 27);
		$core = DataPacketManager::toCorePacket($decoded);
		$out[] = ["v11_move_player_to_core",
			$core instanceof MovePlayerPacket and $core->eid === 1001
				and self::closeTo($core->x, 5.25) and self::closeTo($core->y, 64.5) and self::closeTo($core->z, -2.75)
				and self::closeTo($core->yaw, 90.0) and self::closeTo($core->bodyYaw, 180.0)
				and self::closeTo($core->pitch, -10.0) and $core->onGround === true,
			"v11 移动入站翻译 core"];

		$action = new PlayerActionPacketV11();
		$action->eid = 1001;
		$action->action = PlayerActionPacket::ACTION_STOP_BREAK;
		$action->x = 3;
		$action->y = 64;
		$action->z = -2;
		$action->face = 2;
		$decoded = self::decodePacket(new PlayerActionPacketV11(), self::encodePacket($action, 27), 1, 27);
		$core = DataPacketManager::toCorePacket($decoded);
		$out[] = ["v11_player_action_to_core",
			$core instanceof PlayerActionPacket and $core->eid === 1001
				and $core->action === PlayerActionPacket::ACTION_STOP_BREAK
				and $core->x === 3 and $core->y === 64 and $core->z === -2 and $core->face === 2,
			"v11 方块动作入站翻译 core"];

		$interact = new InteractPacketV11();
		$interact->action = InteractPacket::ACTION_LEFT_CLICK;
		$interact->target = 4321;
		$decoded = self::decodePacket(new InteractPacketV11(), self::encodePacket($interact, 27), 1, 27);
		$core = DataPacketManager::toCorePacket($decoded);
		$out[] = ["v11_interact_to_core",
			$core instanceof InteractPacket and $core->action === InteractPacket::ACTION_LEFT_CLICK and $core->target === 4321,
			"v11 交互目标入站翻译 core"];

		$useBuffer = self::buildV11UseItemBuffer(1, 64, -2, 3, Item::STONE, 1, 1001, 0.25, 0.5, 0.75, 1.5, 64.0, -1.5);
		$use = self::decodePacket(new UseItemPacketV11(), $useBuffer, 1, 27);
		$core = DataPacketManager::toCorePacket($use);
		$out[] = ["v11_use_item_to_core",
			$core instanceof UseItemPacket and $core->x === 1 and $core->y === 64 and $core->z === -2 and $core->face === 3
				and self::closeTo($core->fx, 0.25) and self::closeTo($core->fy, 0.5) and self::closeTo($core->fz, 0.75)
				and self::closeTo($core->posX, 1.5) and self::closeTo($core->posY, 64.0) and self::closeTo($core->posZ, -1.5)
				and $core->item instanceof Item and $core->item->getId() === Item::STONE
				and $core->item->getDamage() === 1 and $core->item->getCount() === 1,
			"v11 用物品包解码并翻译 core"];

		$equipment = new PlayerEquipmentPacketV11();
		$equipment->eid = 55;
		$equipment->item = Item::PLANKS;
		$equipment->meta = 1;
		$equipment->slot = 2;
		$equipment->selectedSlot = 4;
		$buffer = self::encodePacket($equipment, 27);
		$decoded = self::decodePacket(new PlayerEquipmentPacketV11(), $buffer, 1, 27);
		$core = DataPacketManager::toCorePacket($decoded);
		$out[] = ["v11_player_equipment_to_core",
			ord($buffer[0]) === InfoV11::PLAYER_EQUIPMENT_PACKET and $decoded->eid === 55
				and $decoded->item === Item::PLANKS and $decoded->meta === 1
				and $decoded->slot === 2 and $decoded->selectedSlot === 4
				and $core instanceof MobEquipmentPacket and $core->eid === 55
				and $core->item->getId() === Item::PLANKS and $core->item->getDamage() === 1
				and $core->slot === 2 and $core->selectedSlot === 4,
			"v11 手持装备入站翻译 core MobEquipmentPacket"];

		$slot = new ContainerSetSlotPacketV11();
		$slot->windowid = 0;
		$slot->slot = 12;
		$slot->item = Item::get(Item::PLANKS, 2, 9);
		$decoded = self::decodePacket(new ContainerSetSlotPacketV11(), self::encodePacket($slot, 27), 1, 27);
		$core = DataPacketManager::toCorePacket($decoded);
		$out[] = ["v11_container_set_slot_to_core",
			$core instanceof ContainerSetSlotPacket and $core->windowid === 0 and $core->slot === 12
				and $core->item->getId() === Item::PLANKS and $core->item->getDamage() === 2 and $core->item->getCount() === 9,
			"v11 容器单槽入站翻译 core"];

		$content = new ContainerSetContentPacketV11();
		$content->windowid = ContainerSetContentPacketV11::SPECIAL_INVENTORY;
		$content->slots = [Item::get(Item::STONE, 0, 5), Item::get(Item::PLANKS, 3, 12)];
		$content->hotbar = [0, 1];
		$decoded = self::decodePacket(new ContainerSetContentPacketV11(), self::encodePacket($content, 27), 1, 27);
		$core = DataPacketManager::toCorePacket($decoded);
		$out[] = ["v11_container_set_content_to_core",
			$core instanceof ContainerSetContentPacket and $core->windowid === 0 and count($core->slots) === 2
				and $core->slots[0]->getId() === Item::STONE and $core->slots[0]->getCount() === 5
				and $core->slots[1]->getId() === Item::PLANKS and $core->slots[1]->getDamage() === 3
				and $core->hotbar === [0, 1],
			"v11 容器内容与 hotbar 入站翻译 core"];

		$coreStart = new StartGamePacket();
		$coreStart->seed = 123456789;
		$coreStart->dimension = 0;
		$coreStart->generator = 1;
		$coreStart->gamemode = 1;
		$coreStart->eid = 1001;
		$coreStart->spawnX = 10;
		$coreStart->spawnY = 64;
		$coreStart->spawnZ = 20;
		$coreStart->x = 10.5;
		$coreStart->y = 65.0;
		$coreStart->z = 20.5;
		$v11Start = DataPacketManager::toProtocol011Packet($coreStart);
		$startBuffer = $v11Start instanceof StartGamePacketV11 ? self::encodePacket($v11Start, 27) : "";
		$out[] = ["v11_startgame_outbound_wire",
			$v11Start instanceof StartGamePacketV11 and ord($startBuffer[0]) === InfoV11::START_GAME_PACKET
				and Binary::readInt(substr($startBuffer, 1, 4)) === 123456789
				and Binary::readInt(substr($startBuffer, 5, 4)) === 1
				and Binary::readInt(substr($startBuffer, 9, 4)) === 1
				and Binary::readLong(substr($startBuffer, 13, 8)) === 1001
				and Binary::readInt(substr($startBuffer, 21, 4)) === 10
				and Binary::readInt(substr($startBuffer, 25, 4)) === 64
				and Binary::readInt(substr($startBuffer, 29, 4)) === 20
				and self::closeTo(Binary::readFloat(substr($startBuffer, 33, 4)), 10.5)
				and self::closeTo(Binary::readFloat(substr($startBuffer, 37, 4)), 65.0)
				and self::closeTo(Binary::readFloat(substr($startBuffer, 41, 4)), 20.5),
			"core StartGame -> v11 字段顺序与线格式"];

		$coreText = new TextPacket();
		$coreText->type = TextPacket::TYPE_CHAT;
		$coreText->source = "V11Alex";
		$coreText->message = "outbound v11";
		$v11Text = DataPacketManager::toProtocol011Packet($coreText);
		$decoded = $v11Text instanceof TextPacketV11
			? self::decodePacket(new TextPacketV11(), self::encodePacket($v11Text, 27), 1, 27)
			: null;
		$roundtrip = $decoded instanceof TextPacketV11 ? DataPacketManager::toCorePacket($decoded) : null;
		$out[] = ["v11_text_outbound_roundtrip",
			$roundtrip instanceof TextPacket and $roundtrip->type === TextPacket::TYPE_CHAT
				and $roundtrip->source === "V11Alex" and $roundtrip->message === "outbound v11",
			"core 聊天 -> v11 编码 -> 解码 -> core 往返"];

		$coreMove = new MovePlayerPacket();
		$coreMove->eid = 1001;
		$coreMove->x = 5.25;
		$coreMove->y = 64.5;
		$coreMove->z = -2.75;
		$coreMove->yaw = 90.0;
		$coreMove->bodyYaw = 180.0;
		$coreMove->pitch = -10.0;
		$coreMove->mode = MovePlayerPacket::MODE_NORMAL;
		$coreMove->onGround = true;
		$v11Move = DataPacketManager::toProtocol011Packet($coreMove);
		$decoded = $v11Move instanceof MovePlayerPacketV11
			? self::decodePacket(new MovePlayerPacketV11(), self::encodePacket($v11Move, 27), 1, 27)
			: null;
		$roundtrip = $decoded instanceof MovePlayerPacketV11 ? DataPacketManager::toCorePacket($decoded) : null;
		$out[] = ["v11_move_player_outbound_roundtrip",
			$roundtrip instanceof MovePlayerPacket and $roundtrip->eid === 1001
				and self::closeTo($roundtrip->x, 5.25) and self::closeTo($roundtrip->y, 64.5)
				and self::closeTo($roundtrip->z, -2.75) and self::closeTo($roundtrip->yaw, 90.0)
				and self::closeTo($roundtrip->bodyYaw, 180.0) and self::closeTo($roundtrip->pitch, -10.0)
				and $roundtrip->onGround === true,
			"core 移动 -> v11 编解码 -> core 往返"];

		$coreEquipment = new MobEquipmentPacket();
		$coreEquipment->eid = 55;
		$coreEquipment->item = Item::get(Item::PLANKS, 1, 3);
		$coreEquipment->slot = 2;
		$coreEquipment->selectedSlot = 4;
		$v11Equipment = DataPacketManager::toProtocol011Packet($coreEquipment);
		$decoded = $v11Equipment instanceof PlayerEquipmentPacketV11
			? self::decodePacket(new PlayerEquipmentPacketV11(), self::encodePacket($v11Equipment, 27), 1, 27)
			: null;
		$roundtrip = $decoded instanceof PlayerEquipmentPacketV11 ? DataPacketManager::toCorePacket($decoded) : null;
		$out[] = ["v11_mob_equipment_outbound_roundtrip",
			$roundtrip instanceof MobEquipmentPacket and $roundtrip->eid === 55
				and $roundtrip->item->getId() === Item::PLANKS and $roundtrip->item->getDamage() === 1
				and $roundtrip->slot === 2 and $roundtrip->selectedSlot === 4,
			"core 手持装备 -> v11 PlayerEquipment -> core 往返"];

		$coreSlot = new ContainerSetSlotPacket();
		$coreSlot->windowid = 0;
		$coreSlot->slot = 12;
		$coreSlot->hotbarSlot = 4;
		$coreSlot->item = Item::get(Item::PLANKS, 2, 9);
		$v11Slot = DataPacketManager::toProtocol011Packet($coreSlot);
		$decoded = $v11Slot instanceof ContainerSetSlotPacketV11
			? self::decodePacket(new ContainerSetSlotPacketV11(), self::encodePacket($v11Slot, 27), 1, 27)
			: null;
		$roundtrip = $decoded instanceof ContainerSetSlotPacketV11 ? DataPacketManager::toCorePacket($decoded) : null;
		$out[] = ["v11_container_set_slot_outbound_roundtrip",
			$roundtrip instanceof ContainerSetSlotPacket and $roundtrip->windowid === 0 and $roundtrip->slot === 12
				and $roundtrip->item->getId() === Item::PLANKS and $roundtrip->item->getDamage() === 2
				and $roundtrip->item->getCount() === 9,
			"core 容器单槽 -> v11 编解码 -> core 往返"];

		$coreContent = new ContainerSetContentPacket();
		$coreContent->windowid = ContainerSetContentPacket::SPECIAL_INVENTORY;
		$coreContent->slots = [Item::get(Item::STONE, 0, 5), Item::get(Item::PLANKS, 3, 12)];
		$coreContent->hotbar = [0, 1];
		$v11Content = DataPacketManager::toProtocol011Packet($coreContent);
		$decoded = $v11Content instanceof ContainerSetContentPacketV11
			? self::decodePacket(new ContainerSetContentPacketV11(), self::encodePacket($v11Content, 27), 1, 27)
			: null;
		$roundtrip = $decoded instanceof ContainerSetContentPacketV11 ? DataPacketManager::toCorePacket($decoded) : null;
		$out[] = ["v11_container_set_content_outbound_roundtrip",
			$roundtrip instanceof ContainerSetContentPacket and $roundtrip->windowid === 0
				and count($roundtrip->slots) === 2 and $roundtrip->slots[0]->getId() === Item::STONE
				and $roundtrip->slots[0]->getCount() === 5 and $roundtrip->slots[1]->getId() === Item::PLANKS
				and $roundtrip->slots[1]->getDamage() === 3 and $roundtrip->hotbar === [0, 1],
			"core 背包内容 -> v11 编解码 -> core 往返"];

		$coreBlock = new UpdateBlockPacket();
		$coreBlock->records = [[10, 20, 64, Item::STONE, 0, 3], [-5, 7, 63, Item::DIRT, 1, 1]];
		$v11Block = DataPacketManager::toProtocol011Packet($coreBlock);
		$blockBuffer = $v11Block instanceof UpdateBlockPacketV11 ? self::encodePacket($v11Block, 27) : "";
		$out[] = ["v11_update_block_outbound_wire",
			$v11Block instanceof UpdateBlockPacketV11 and ord($blockBuffer[0]) === InfoV11::UPDATE_BLOCK_PACKET
				and Binary::readInt(substr($blockBuffer, 1, 4)) === 2
				and Binary::readInt(substr($blockBuffer, 5, 4)) === 10
				and Binary::readInt(substr($blockBuffer, 9, 4)) === 20
				and ord($blockBuffer[13]) === 64 and ord($blockBuffer[14]) === Item::STONE
				and ord($blockBuffer[15]) === ((3 << 4) | 0)
				and Binary::readInt(substr($blockBuffer, 16, 4)) === -5
				and Binary::readInt(substr($blockBuffer, 20, 4)) === 7
				and ord($blockBuffer[24]) === 63 and ord($blockBuffer[25]) === Item::DIRT
				and ord($blockBuffer[26]) === ((1 << 4) | 1),
			"core 多方块更新 -> v11 聚合记录与 legacy 映射"];

		$coreEntity = new MoveEntityPacket();
		$coreEntity->entities = [[7, 1.5, 64.25, 2.5, 10.0, 20.0, 30.0]];
		$v11Entity = DataPacketManager::toProtocol011Packet($coreEntity);
		$entityBuffer = $v11Entity instanceof \pocketmine\network\protocol\v11\MoveEntityPacket
			? self::encodePacket($v11Entity, 27)
			: "";
		$out[] = ["v11_move_entity_outbound_wire",
			ord($entityBuffer[0]) === InfoV11::MOVE_ENTITY_PACKET and Binary::readInt(substr($entityBuffer, 1, 4)) === 1
				and Binary::readLong(substr($entityBuffer, 5, 8)) === 7
				and self::closeTo(Binary::readFloat(substr($entityBuffer, 13, 4)), 1.5)
				and self::closeTo(Binary::readFloat(substr($entityBuffer, 17, 4)), 64.25)
				and self::closeTo(Binary::readFloat(substr($entityBuffer, 21, 4)), 2.5)
				and self::closeTo(Binary::readFloat(substr($entityBuffer, 25, 4)), 10.0)
				and self::closeTo(Binary::readFloat(substr($entityBuffer, 29, 4)), 20.0)
				and self::closeTo(Binary::readFloat(substr($entityBuffer, 33, 4)), 30.0),
			"core MoveEntity -> v11 实体记录保持 yaw/headYaw/pitch 顺序"];

		$coreHealth = new SetHealthPacket();
		$coreHealth->health = 13;
		$v11Health = DataPacketManager::toProtocol011Packet($coreHealth);
		$decoded = $v11Health instanceof SetHealthPacketV11
			? self::decodePacket(new SetHealthPacketV11(), self::encodePacket($v11Health, 27), 1, 27)
			: null;
		$out[] = ["v11_set_health_outbound",
			$decoded instanceof SetHealthPacketV11 and $decoded->health === 13,
			"core SetHealth -> v11 往返"];

		$coreAnimate = new AnimatePacket();
		$coreAnimate->action = 3;
		$coreAnimate->eid = 99;
		$v11Animate = DataPacketManager::toProtocol011Packet($coreAnimate);
		$decoded = $v11Animate instanceof AnimatePacketV11
			? self::decodePacket(new AnimatePacketV11(), self::encodePacket($v11Animate, 27), 1, 27)
			: null;
		$out[] = ["v11_animate_outbound",
			$decoded instanceof AnimatePacketV11 and $decoded->action === 3 and $decoded->eid === 99,
			"core Animate -> v11 往返"];

		return $out;
	}

	private static function testNetworkBatchDispatch() : array{
		$out = [];

		$network = self::newNetwork();

		$text = new TextPacket();
		$text->type = TextPacket::TYPE_CHAT;
		$text->source = "CoreAlex";
		$text->message = "batch core";
		$move = new MovePlayerPacket();
		$move->eid = 1001;
		$move->x = 1.25;
		$move->y = 64.5;
		$move->z = -2.25;
		$move->yaw = 90.0;
		$move->bodyYaw = 90.0;
		$move->pitch = 5.0;
		$move->onGround = true;
		$action = new PlayerActionPacket();
		$action->eid = 1001;
		$action->action = PlayerActionPacket::ACTION_START_BREAK;
		$action->x = 1;
		$action->y = 64;
		$action->z = -2;
		$action->face = 1;
		$slot = new ContainerSetSlotPacket();
		$slot->windowid = 0;
		$slot->slot = 3;
		$slot->hotbarSlot = 0;
		$slot->item = Item::get(Item::DIRT, 0, 8);
		$equipment = new MobEquipmentPacket();
		$equipment->eid = 1001;
		$equipment->item = Item::get(Item::STONE, 0, 1);
		$equipment->slot = 0;
		$equipment->selectedSlot = 3;
		$frames = [
			self::encodePacket($text, 70),
			self::encodePacket($move, 70),
			self::encodePacket($action, 70),
			self::encodePacket($slot, 70),
			self::encodePacket($equipment, 70),
		];
		$player = new FunctionalGameplayProtocolCapturePlayer(70);
		$network->processBatch(self::batchPacket(self::framedPayload($frames)), $player);
		$captured = $player->captured;
		$ok = count($captured) === 5
			and $captured[0] instanceof TextPacket and $captured[0]->message === "batch core"
			and $captured[1] instanceof MovePlayerPacket and $captured[1]->eid === 1001
				and self::closeTo($captured[1]->x, 1.25) and self::closeTo($captured[1]->z, -2.25)
			and $captured[2] instanceof PlayerActionPacket and $captured[2]->action === PlayerActionPacket::ACTION_START_BREAK
				and $captured[2]->x === 1 and $captured[2]->z === -2
			and $captured[3] instanceof ContainerSetSlotPacket and $captured[3]->slot === 3
				and $captured[3]->item->getId() === Item::DIRT and $captured[3]->item->getCount() === 8
			and $captured[4] instanceof MobEquipmentPacket and $captured[4]->item->getId() === Item::STONE
				and $captured[4]->selectedSlot === 3;
		$out[] = ["network_core_gameplay_batch_order", $ok,
			"core 多玩法帧批包按顺序解码分发且字段保留"];

		$network = self::newNetwork();
		$v84Text = new TextPacketV84();
		$v84Text->type = TextPacketV84::TYPE_CHAT;
		$v84Text->source = "V84Alex";
		$v84Text->message = "batch v84";
		$v84Move = new MovePlayerPacketV84();
		$v84Move->eid = 2002;
		$v84Move->x = 2.25;
		$v84Move->y = 65.5;
		$v84Move->z = -3.25;
		$v84Move->yaw = 45.0;
		$v84Move->bodyYaw = 90.0;
		$v84Move->pitch = 15.0;
		$v84Move->onGround = true;
		$v84Action = new PlayerActionPacketV84();
		$v84Action->eid = 2002;
		$v84Action->action = PlayerActionPacketV84::ACTION_START_BREAK;
		$v84Action->x = 2;
		$v84Action->y = 65;
		$v84Action->z = -3;
		$v84Action->face = 2;
		$v84Slot = new ContainerSetSlotPacketV84();
		$v84Slot->windowid = 0;
		$v84Slot->slot = 4;
		$v84Slot->hotbarSlot = 1;
		$v84Slot->item = Item::get(Item::DIRT, 0, 6);
		$v84Equipment = new MobEquipmentPacketV84();
		$v84Equipment->eid = 2002;
		$v84Equipment->item = Item::get(Item::STONE, 0, 1);
		$v84Equipment->slot = 1;
		$v84Equipment->selectedSlot = 4;
		$frames = [
			chr(0xfe) . self::encodePacket($v84Text, null),
			chr(0xfe) . self::encodePacket($v84Move, null),
			chr(0xfe) . self::encodePacket($v84Action, null),
			chr(0xfe) . self::encodePacket($v84Slot, null),
			chr(0xfe) . self::encodePacket($v84Equipment, null),
		];
		$player = new FunctionalGameplayProtocolCapturePlayer(84);
		$network->processBatch(self::batchPacket(self::framedPayload($frames)), $player);
		$captured = $player->captured;
		$ok = count($captured) === 5
			and $captured[0] instanceof TextPacket and !($captured[0] instanceof TextPacketV84)
				and $captured[0]->source === "V84Alex" and $captured[0]->message === "batch v84"
			and $captured[1] instanceof MovePlayerPacket and $captured[1]->eid === 2002
				and self::closeTo($captured[1]->x, 2.25) and self::closeTo($captured[1]->z, -3.25)
			and $captured[2] instanceof PlayerActionPacket and $captured[2]->action === PlayerActionPacket::ACTION_START_BREAK
				and $captured[2]->x === 2 and $captured[2]->face === 2
			and $captured[3] instanceof ContainerSetSlotPacket and $captured[3]->slot === 4
				and $captured[3]->hotbarSlot === 1 and $captured[3]->item->getId() === Item::DIRT
			and $captured[4] instanceof MobEquipmentPacket and $captured[4]->eid === 2002
				and $captured[4]->slot === 1 and $captured[4]->selectedSlot === 4;
		$out[] = ["network_v84_gameplay_batch_order", $ok,
			"v84 0xfe 多帧批包翻译 core 并按顺序分发"];

		$network = self::newNetwork();
		$v11LoginBuffer = self::buildV11LoginBuffer("V11Alex", 27, 123456, false, str_repeat("S", 64 * 32 * 4));
		$v11Text = new TextPacketV11();
		$v11Text->type = TextPacketV11::TYPE_CHAT;
		$v11Text->source = "V11Alex";
		$v11Text->message = "batch v11";
		$v11Move = new MovePlayerPacketV11();
		$v11Move->eid = 3003;
		$v11Move->x = 3.25;
		$v11Move->y = 66.5;
		$v11Move->z = -4.25;
		$v11Move->yaw = 90.0;
		$v11Move->bodyYaw = 180.0;
		$v11Move->pitch = 20.0;
		$v11Move->onGround = true;
		$v11Action = new PlayerActionPacketV11();
		$v11Action->eid = 3003;
		$v11Action->action = PlayerActionPacket::ACTION_JUMP;
		$v11Action->x = 3;
		$v11Action->y = 66;
		$v11Action->z = -4;
		$v11Action->face = 0;
		$v11Slot = new ContainerSetSlotPacketV11();
		$v11Slot->windowid = 0;
		$v11Slot->slot = 5;
		$v11Slot->item = Item::get(Item::DIRT, 0, 4);
		$v11Equipment = new PlayerEquipmentPacketV11();
		$v11Equipment->eid = 3003;
		$v11Equipment->item = Item::STONE;
		$v11Equipment->meta = 0;
		$v11Equipment->slot = 2;
		$v11Equipment->selectedSlot = 5;
		$raw = $v11LoginBuffer
			. self::encodePacket($v11Text, 27)
			. self::encodePacket($v11Move, 27)
			. self::encodePacket($v11Action, 27)
			. self::encodePacket($v11Slot, 27)
			. self::encodePacket($v11Equipment, 27);
		$player = new FunctionalGameplayProtocolCapturePlayer(21);
		$network->processBatch(self::batchPacketV11(BatchCodec::compress($raw)), $player);
		$captured = $player->captured;
		$ok = count($captured) === 6
			and $captured[0] instanceof LoginPacket and $captured[0]->username === "V11Alex" and $captured[0]->protocol1 === 27
			and $captured[1] instanceof TextPacket and $captured[1]->source === "V11Alex" and $captured[1]->message === "batch v11"
			and $captured[2] instanceof MovePlayerPacket and $captured[2]->eid === 3003
				and self::closeTo($captured[2]->x, 3.25) and self::closeTo($captured[2]->z, -4.25)
			and $captured[3] instanceof PlayerActionPacket and $captured[3]->action === PlayerActionPacket::ACTION_JUMP
			and $captured[4] instanceof ContainerSetSlotPacket and $captured[4]->slot === 5
				and $captured[4]->item->getId() === Item::DIRT and $captured[4]->item->getCount() === 4
			and $captured[5] instanceof MobEquipmentPacket and $captured[5]->eid === 3003
				and $captured[5]->item->getId() === Item::STONE and $captured[5]->slot === 2
				and $captured[5]->selectedSlot === 5;
		$out[] = ["network_v11_gameplay_batch_order", $ok,
			"v11 裸包批包按顺序解码/翻译并分发登录、聊天、移动、动作、容器、装备"];

		$network = self::newNetwork();
		$coreText = new TextPacket();
		$coreText->type = TextPacket::TYPE_CHAT;
		$coreText->source = "Outbound";
		$coreText->message = "batch outbound";
		$frame = self::encodePacket($coreText, 70);
		$payload = self::framedPayload([$frame]);
		$player11 = new FunctionalGameplayProtocolCapturePlayer(21);
		$remapped = DataPacketManager::remapBatchPayloadToProtocol011($payload, $player11);
		$rawRemapped = zlib_decode($remapped);
		$v11Decoded = new TextPacketV11();
		$out[] = ["v11_batch_payload_remap_outbound",
			is_string($rawRemapped) and strlen($rawRemapped) > 0 and ord($rawRemapped[0]) === InfoV11::TEXT_PACKET
				and self::decodePacket($v11Decoded, $rawRemapped, 1, 27)->message === "batch outbound",
			"core 帧批负载 -> v11 裸批负载重映射"];

		return $out;
	}

	private static function testPlayerStateFlow() : array{
		$out = [];
		$serverInstance = new \ReflectionProperty(Server::class, "instance");
		$serverInstance->setAccessible(true);
		$oldServer = $serverInstance->getValue();
		$server = new FunctionalGameplayProtocolFakeServer();
		$serverInstance->setValue(null, $server);
		\pocketmine\event\Timings::init();

		try{
			$player = new FunctionalGameplayProtocolStatePlayer($server, "ChatAlex", 70);
			$inventory = $player->getInventory();
			$inventory->setItem(0, Item::get(Item::STONE, 0, 16));
			$player->capturedPackets = [];
			$inventory->setItem(1, Item::get(Item::PLANKS, 1, 8));
			$last = end($player->capturedPackets);
			$out[] = ["player_inventory_slot_update_packet",
				$inventory->getItem(0)->getId() === Item::STONE and $inventory->getItem(0)->getCount() === 16
					and $inventory->getItem(1)->getId() === Item::PLANKS and $inventory->getItem(1)->getDamage() === 1
					and $inventory->getItem(1)->getCount() === 8
					and $last instanceof ContainerSetContentPacket and $last->windowid === 0
					and $last->slots[1]->getId() === Item::PLANKS and $last->slots[1]->getCount() === 8,
				"真实 PlayerInventory 写入槽位并发送 ContainerSetContentPacket"];

			$player->capturedPackets = [];
			$inventory->setHelmet(Item::get(Item::STONE, 0, 1));
			$last = end($player->capturedPackets);
			$out[] = ["player_inventory_armor_slot_update",
				$inventory->getHelmet()->getId() === Item::STONE
					and $inventory->getArmorContents()[0]->getId() === Item::STONE
					and $last instanceof ContainerSetSlotPacket
					and $last->windowid === ContainerSetContentPacket::SPECIAL_ARMOR
					and $last->slot === 0 and $last->item->getId() === Item::STONE,
				"真实盔甲槽写入并发送 SPECIAL_ARMOR 单槽回包"];

			$player->capturedPackets = [];
			$equipment = new MobEquipmentPacket();
			$equipment->eid = 123;
			$equipment->item = Item::get(Item::STONE, 0, 16);
			$equipment->slot = 9;
			$equipment->selectedSlot = 0;
			$equipment->encode();
			$decoded = self::decodePacket(new MobEquipmentPacket(), $equipment->getBuffer());
			$player->handleDataPacket($decoded);
			$mobEquipmentPacket = null;
			$slotPacket = null;
			foreach($player->capturedPackets as $captured){
				if($captured instanceof MobEquipmentPacket and $mobEquipmentPacket === null){
					$mobEquipmentPacket = $captured;
				}elseif($captured instanceof ContainerSetSlotPacket and $slotPacket === null){
					$slotPacket = $captured;
				}
			}
			$out[] = ["player_mob_equipment_select_held_item",
				$inventory->getHeldItemIndex() === 0 and $inventory->getHeldItemSlot() === 0
					and $inventory->getItemInHand()->getId() === Item::STONE
					and $mobEquipmentPacket instanceof MobEquipmentPacket
					and $mobEquipmentPacket->slot === 0 and $mobEquipmentPacket->selectedSlot === 0
					and $mobEquipmentPacket->item->getId() === Item::STONE
					and $slotPacket instanceof ContainerSetSlotPacket and $slotPacket->slot === 0
					and $slotPacket->item->getId() === Item::STONE,
				"客户端手持切换包驱动真实 Player 处理并回发装备/槽位包"];

			$position = new \ReflectionProperty(Player::class, "newPosition");
			$position->setAccessible(true);
			$player->capturedPackets = [];
			$move = new MovePlayerPacket();
			$move->eid = 123;
			$move->x = 10.25;
			$move->y = 63.5;
			$move->z = -4.25;
			$move->yaw = -90.0;
			$move->pitch = 5.5;
			$move->bodyYaw = 270.0;
			$move->onGround = true;
			$move->encode();
			$decoded = self::decodePacket(new MovePlayerPacket(), $move->getBuffer());
			$player->handleDataPacket($decoded);
			$next = $position->getValue($player);
			$out[] = ["player_move_packet_updates_position",
				$next instanceof Vector3 and $next->x === 10.25
					and self::closeTo($next->y, 63.5 - $player->getEyeHeight()) and $next->z === -4.25
					and $player->yaw === 270 and $player->pitch === 5 and $player->motionPacketCount === 1,
				"真实 Player 处理移动包更新位置/旋转"];

			$player->capturedPackets = [];
			$invalidMove = new MovePlayerPacket();
			$invalidMove->eid = 123;
			$invalidMove->x = NAN;
			$invalidMove->y = 64.0;
			$invalidMove->z = 0.0;
			$invalidMove->yaw = 0.0;
			$invalidMove->bodyYaw = 0.0;
			$invalidMove->pitch = 0.0;
			$player->handleDataPacket($invalidMove);
			$out[] = ["player_move_packet_rejects_nonfinite",
				$player->motionPacketCount === 1 and $position->getValue($player) === $next,
				"非有限坐标移动包被忽略且状态不变"];

			$player->capturedPackets = [];
			$sneak = new PlayerActionPacket();
			$sneak->eid = 123;
			$sneak->action = PlayerActionPacket::ACTION_START_SNEAK;
			$sneak->x = 10;
			$sneak->y = 63;
			$sneak->z = -4;
			$sneak->face = 1;
			$sneak->encode();
			$decoded = self::decodePacket(new PlayerActionPacket(), $sneak->getBuffer());
			$player->handleDataPacket($decoded);
			$sneaking = $player->isSneaking();
			$stop = new PlayerActionPacket();
			$stop->eid = 123;
			$stop->action = PlayerActionPacket::ACTION_STOP_SNEAK;
			$stop->x = 10;
			$stop->y = 63;
			$stop->z = -4;
			$stop->face = 1;
			$stop->encode();
			$decoded = self::decodePacket(new PlayerActionPacket(), $stop->getBuffer());
			$player->handleDataPacket($decoded);
			$out[] = ["player_action_sneak_toggle_state",
				$sneaking === true and $player->isSneaking() === false,
				"真实 Player 处理潜行开始/停止动作并更新实体标记"];

			$player->capturedPackets = [];
			$inventory->clear(1);
			$slotOne = new ContainerSetSlotPacket();
			$slotOne->windowid = 0;
			$slotOne->slot = 0;
			$slotOne->hotbarSlot = 0;
			$slotOne->item = Item::get(Item::AIR, 0, 0);
			$slotTwo = new ContainerSetSlotPacket();
			$slotTwo->windowid = 0;
			$slotTwo->slot = 1;
			$slotTwo->hotbarSlot = 0;
			$slotTwo->item = Item::get(Item::STONE, 0, 16);
			$player->handleDataPacket(clone $slotOne);
			$pending = new \ReflectionProperty(Player::class, "currentTransaction");
			$pending->setAccessible(true);
			$pendingBefore = $pending->getValue($player) !== null;
			$player->handleDataPacket(clone $slotTwo);
			$out[] = ["player_container_slot_transaction_state",
				$pendingBefore and $pending->getValue($player) === null
					and $inventory->getItem(0)->getId() === Item::AIR
					and $inventory->getItem(1)->getId() === Item::STONE and $inventory->getItem(1)->getCount() === 16,
				"两笔守恒容器单槽包经真实 Player 事务组提交并交换槽位"];

			$player->capturedPackets = [];
			$chatPacket = new TextPacket();
			$chatPacket->type = TextPacket::TYPE_CHAT;
			$chatPacket->source = "ChatAlex";
			$chatPacket->message = "hello players";
			$chatPacket->encode();
			$decoded = self::decodePacket(new TextPacket(), $chatPacket->getBuffer());
			$player->handleDataPacket($decoded);
			$out[] = ["player_chat_packet_broadcast",
				count($server->broadcastMessages) === 1
					and $server->broadcastMessages[0][0] === "ChatAlex: hello players",
				"真实 Player 处理聊天包并广播格式化消息"];

			$commandPacket = new TextPacket();
			$commandPacket->type = TextPacket::TYPE_CHAT;
			$commandPacket->source = "ChatAlex";
			$commandPacket->message = "/say hi from protocol";
			$commandPacket->encode();
			$decoded = self::decodePacket(new TextPacket(), $commandPacket->getBuffer());
			$player->handleDataPacket($decoded);
			$out[] = ["player_command_packet_dispatch",
				count($server->dispatchedCommands) === 1
					and $server->dispatchedCommands[0][0] === "ChatAlex"
					and $server->dispatchedCommands[0][1] === "say hi from protocol",
				"真实 Player 处理 / 命令聊天包并从斜杠后分发命令"];

		}finally{
			$serverInstance->setValue(null, $oldServer);
		}

		return $out;
	}

	private static function testProtocolErrorPaths() : array{
		$out = [];

		$network = self::newNetwork();
		$player = new FunctionalGameplayProtocolCapturePlayer(70);
		$batch = self::batchPacket(BatchCodec::compress(pack("N", 100) . "abc"));
		$network->processBatch($batch, $player);
		$out[] = ["error_core_malformed_frame_length",
			count($player->captured) === 0 and count($player->kicked) === 0,
			"截断/越界帧长度中止遍历且不分发"];

		$network = self::newNetwork();
		$player = new FunctionalGameplayProtocolCapturePlayer(70);
		$batch = self::batchPacket(self::framedPayload([chr(0x7f) . "unknown-core-packet"]));
		$network->processBatch($batch, $player);
		$out[] = ["error_core_unknown_packet_id",
			count($player->captured) === 0 and count($player->kicked) === 0
				and self::malformedCount($network, $player) === -1,
			"未注册包 ID 跳过且不产生畸形计数/kick"];

		$network = self::newNetwork();
		$player = new FunctionalGameplayProtocolCapturePlayer(70);
		$batch = self::batchPacket(self::framedPayload([chr(Info::BATCH_PACKET) . "nested"]));
		$network->processBatch($batch, $player);
		$out[] = ["error_core_nested_batch_rejected",
			count($player->captured) === 0 and self::malformedCount($network, $player) === 1,
			"批包内嵌套 BatchPacket 被拒绝并计一次畸形包"];

		$network = self::newNetwork();
		$player = new FunctionalGameplayProtocolCapturePlayer(84);
		$truncatedFrame = chr(0xfe) . chr(InfoV84::LOGIN_PACKET) . "\x00";
		$batch = self::batchPacket(self::framedPayload([$truncatedFrame]));
		$network->processBatch($batch, $player);
		$out[] = ["error_v84_truncated_login_rejected",
			count($player->captured) === 0 and count($player->kicked) === 0
				and self::malformedCount($network, $player) === 1,
			"截断的 v84 登录包异常被捕获并安全丢弃"];

		$network = self::newNetwork();
		$player = new FunctionalGameplayProtocolCapturePlayer(84);
		$validText = new TextPacketV84();
		$validText->type = TextPacketV84::TYPE_CHAT;
		$validText->source = "V84Alex";
		$validText->message = "still delivered";
		$frames = [
			chr(0xfe) . chr(0x7f) . "unknown",
			chr(0xfe) . self::encodePacket($validText, null),
		];
		$network->processBatch(self::batchPacket(self::framedPayload($frames)), $player);
		$out[] = ["error_v84_unknown_id_keeps_next_frame",
			count($player->captured) === 1 and $player->captured[0] instanceof TextPacket
				and $player->captured[0]->message === "still delivered",
			"v84 未知 ID 帧跳过后续合法帧仍正常分发"];

		$network = self::newNetwork();
		$player = new FunctionalGameplayProtocolCapturePlayer(21);
		$batch = self::batchPacketV11(BatchCodec::compress(chr(InfoV11::BATCH_PACKET) . "nested"));
		$network->processBatch($batch, $player);
		$out[] = ["error_v11_nested_batch_rejected",
			count($player->captured) === 0 and self::malformedCount($network, $player) === 1,
			"v11 批包内嵌套 BatchPacket 被拒绝并计数"];

		$network = self::newNetwork();
		$player = new FunctionalGameplayProtocolCapturePlayer(21);
		$batch = self::batchPacketV11(BatchCodec::compress(chr(0x7e)));
		$network->processBatch($batch, $player);
		$out[] = ["error_v11_unknown_packet_id",
			count($player->captured) === 0 and count($player->kicked) === 0,
			"v11 未注册包 ID 安全忽略"];

		$raw = chr(Info::CONTAINER_SET_CONTENT_PACKET) . chr(ContainerSetContentPacket::SPECIAL_INVENTORY) . pack("n", 300);
		for($i = 0; $i < 300; ++$i){
			$raw .= Binary::writeShort(Item::STONE) . chr(1) . Binary::writeShort(0) . pack("v", 0);
		}
		$decoded = self::decodePacket(new ContainerSetContentPacket(), $raw, 1, 70);
		$out[] = ["error_core_container_content_slot_cap",
			count($decoded->slots) === 256 and $decoded->slots[255]->getId() === Item::STONE,
			"恶意 300 槽内容包被限制在 256 槽上限"];

		return $out;
	}
}
