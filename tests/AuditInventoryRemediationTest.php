<?php

use pocketmine\anticheat\AntiCheat;
use pocketmine\anticheat\check\ItemCheck;
use pocketmine\anticheat\ViolationManager;
use pocketmine\entity\Horse;
use pocketmine\event\entity\EntityArmorChangeEvent;
use pocketmine\event\entity\EntityInventoryChangeEvent;
use pocketmine\event\Event;
use pocketmine\event\inventory\InventoryTransactionEvent;
use pocketmine\inventory\BaseInventory;
use pocketmine\inventory\BaseTransaction;
use pocketmine\inventory\ChestInventory;
use pocketmine\inventory\CoreAtomicSlotInventory;
use pocketmine\inventory\CoreAtomicSlotInventoryTrait;
use pocketmine\inventory\DoubleChestInventory;
use pocketmine\inventory\HorseInventory;
use pocketmine\inventory\Inventory;
use pocketmine\inventory\InventoryDelivery;
use pocketmine\inventory\InventoryType;
use pocketmine\inventory\AnvilInventory;
use pocketmine\inventory\FakeBlockMenu;
use pocketmine\inventory\PlayerInventory;
use pocketmine\inventory\SimpleTransactionGroup;
use pocketmine\item\Item;
use pocketmine\item\enchantment\Enchantment;
use pocketmine\level\Level;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\LongTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\network\compat\translators\V011Translator;
use pocketmine\network\compat\translators\V015Translator;
use pocketmine\network\protocol\ContainerSetSlotPacket;
use pocketmine\network\protocol\MovePlayerPacket;
use pocketmine\network\protocol\v11\MovePlayerPacket as MovePlayerPacketV11;
use pocketmine\network\protocol\v84\MovePlayerPacketV84;
use pocketmine\Player;
use pocketmine\Server;
use pocketmine\tile\Chest;
use pocketmine\utils\Binary;
use pocketmine\utils\Config;
use pocketmine\level\Position;

class AuditInventoryRemediationTest{

	public static function run() : array{
		// 同仓库协议测试：仅按需载入类，不启动核心或监听端口。
		$loader = static function($class){
			$path = dirname(__DIR__) . "/src/" . str_replace("\\", "/", $class) . ".php";
			if(is_file($path)){
				require_once $path;
			}
		};
		spl_autoload_register($loader);
		try{
			if(!defined("ENDIANNESS")){
				define("ENDIANNESS", pack("S", 1) === "\x01\x00" ? Binary::LITTLE_ENDIAN : Binary::BIG_ENDIAN);
			}
			return self::testOffline();
		}finally{
			spl_autoload_unregister($loader);
		}
	}

	private static function property(string $class, string $name) : ReflectionProperty{
		$property = new ReflectionProperty($class, $name);
		$property->setAccessible(true);
		return $property;
	}

	private static function testOffline() : array{
		$instance = self::property(Server::class, "instance");
		$oldServer = $instance->getValue();
		$oldItems = Item::$list;
		$types = self::property(InventoryType::class, "default");
		$oldTypes = $types->getValue();
		$enchantments = self::property(Enchantment::class, "enchantments");
		$oldEnchantments = $enchantments->getValue();
		Item::$list = $oldItems ?? array_fill(0, 512, null);
		InventoryType::init();
		Enchantment::init();
		$server = new class extends Server{
			public $events;
			public $checks;
			public function __construct(){
				$this->events = new class{
					public $listener;
					public function callEvent(Event $event){
						if($this->listener !== null){
							($this->listener)($event);
						}
					}
				};
			}
			public function getPluginManager(){ return $this->events; }
			public function getAntiCheat(){ return $this->checks; }
			public function getTick(){ return 0; }
			public function getAdvancedProperty($variable, $defaultValue = null, $cfg = null){ return $defaultValue; }
		};
		$instance->setValue(null, $server);
		try{
			$player = new class($server) extends Player{
				public $lastPacket;

				public function __construct(Server $server){
					$this->server = $server;
					$this->loggedIn = true;
				}
				public function __destruct(){ }
				public function getName(){ return "AuditInventory"; }
				public function dataPacket($packet, $needACK = false){
					$this->lastPacket = $packet;
					return true;
				}
				public function getWindowId(Inventory $inventory) : int{ return 0; }
				public function isAlive(){ return true; }
				public function setRotation($yaw, $pitch){
					$this->yaw = $yaw;
					$this->pitch = $pitch;
				}
			};
			return array_merge(self::testComparisons(), self::testMovement($player), self::testTimestamps(), self::testWrites($server, $player), self::testDelivery($player));
		}finally{
			$instance->setValue(null, $oldServer);
			Item::$list = $oldItems;
			$types->setValue(null, $oldTypes);
			$enchantments->setValue(null, $oldEnchantments);
		}
	}

	private static function testComparisons() : array{
		$a = new CompoundTag("", [new IntTag("x", 1), new StringTag("owner", "Alex")]);
		$b = new CompoundTag("", [new StringTag("owner", "Alex"), new IntTag("x", 1)]);
		$left = (new Item(Item::STICK, 0, 3))->setNamedTag($a);
		$right = (new Item(Item::STICK, 0, 3))->setNamedTag($b);
		$otherId = (new Item(Item::PAPER, 0, 3))->setNamedTag($b);
		$otherDamage = (new Item(Item::STICK, 1, 3))->setNamedTag($b);
		$otherCount = (new Item(Item::STICK, 0, 2))->setNamedTag($b);
		$otherTag = (new Item(Item::STICK, 0, 3))->setNamedTag(new CompoundTag("", [new IntTag("x", 2)]));
		$needsMove = new SimpleTransactionGroup();
		$holder = new class implements \pocketmine\inventory\InventoryHolder{
			public function getInventory(){ return null; }
		};
		$inventory = new class($holder, InventoryType::get(InventoryType::CHEST), [$left]) extends BaseInventory{};
		$air = $inventory->getItem(1);
		$needsMove->addTransaction(new BaseTransaction($inventory, 0, $left, $air));
		$needsMove->addTransaction(new BaseTransaction($inventory, 1, $air, $right));
		return [
			["deep_equals_reordered_tags", !$left->equals($right) && $left->deepEquals($right, true, true, true), "树相等而原始字节不同"],
			["deep_equals_id", !$left->deepEquals($otherId, false, false, false), "ID 始终匹配"],
			["deep_equals_damage", !$left->deepEquals($otherDamage) && $left->deepEquals($otherDamage, false), "尊重伤害选项"],
			["deep_equals_count", !$left->deepEquals($otherCount, true, true, true) && $left->deepEquals($otherCount), "尊重数量选项"],
			["deep_equals_tags", !$left->deepEquals($otherTag) && $left->deepEquals($otherTag, true, false), "尊重 NBT 选项"],
			["normal_tagged_transfer", $needsMove->execute() && !$needsMove->execute() && $inventory->getItem(0)->getId() === Item::AIR && $inventory->getItem(1)->deepEquals($right, true, true, true), "合法事务只提交一次"],
		];
	}

	private static function testMovement(Player $player) : array{
		$position = self::property(Player::class, "newPosition");
		$protocol = self::property(Player::class, "protocol");
		$player->spawned = true;
		$results = [];
		foreach(["v11" => MovePlayerPacketV11::class, "core" => MovePlayerPacket::class, "v84" => MovePlayerPacketV84::class] as $family => $class){
			$packet = new $class();
			$packet->eid = 1;
			$packet->x = 10.25;
			$packet->y = 63.5;
			$packet->z = -4.25;
			$packet->yaw = -90.0;
			$packet->pitch = 5.5;
			$packet->bodyYaw = 270.0;
			$packet->onGround = true;
			$packet->encode();
			$decoded = new $class();
			$decoded->setBuffer($packet->getBuffer(), 1);
			$decoded->decode();
			if($family === "v11"){
				$protocol->setValue($player, 21);
				$decoded = V011Translator::toCorePacketV11($decoded);
			}elseif($family === "v84"){
				$protocol->setValue($player, 84);
				$decoded = V015Translator::toCorePacketV84($decoded);
			}else{
				$protocol->setValue($player, 70);
			}
			$before = $player->motionPacketCount;
			$position->setValue($player, null);
			$player->handleDataPacket($decoded);
			$next = $position->getValue($player);
			$ok = $next !== null && $next->x === 10.25 && $next->y === 63.5 - $player->getEyeHeight() && $next->z === -4.25
				&& $player->yaw === 270 && $player->pitch === 5 && $player->motionPacketCount === $before + 1;
			$results[] = ["normal_movement_" . $family, $ok, "正常坐标及旋转经解码/转换后进入移动处理"];
		}
		$player->spawned = false;
		return $results;
	}

	private static function testTimestamps() : array{
		$method = new ReflectionMethod(Player::class, "hasPlayedBeforeFromTag");
		$method->setAccessible(true);
		$first = new LongTag("firstPlayed", 1600000000000);
		$last = new LongTag("lastPlayed", 1600000000080);
		return [
			["played_before", $method->invoke(null, new CompoundTag("", [$first, $last])), "正常长整型毫秒时间戳"],
			["played_before_first_join", !$method->invoke(null, new CompoundTag("", [$first, new LongTag("lastPlayed", 1600000000001)])), "保持首次加入的时间差阈值"],
			["played_before_missing", !$method->invoke(null, new CompoundTag("", [$last])), "缺少首次时间时保守返回 false"],
			["played_before_wrong_tag", !$method->invoke(null, new CompoundTag("", [new CompoundTag("firstPlayed"), $last])), "损坏字段不参与运算"],
			["played_before_zero", !$method->invoke(null, new CompoundTag("", [new LongTag("firstPlayed", 0), $last])), "零值不算有效首次时间"],
		];
	}

	private static function testWrites(Server $server, Player $player) : array{
		$ac = new class extends AntiCheat{
			public $alerts = 0;
			public $punishments = 0;
			public function __construct(){ }
			public function logCheat($playerName, string $check, string $detail = ""){ ++$this->alerts; }
			public function punish(Player $player, string $checkName, int $violationCount = 1){ ++$this->punishments; }
		};
		$server->checks = $ac;
		$daily = (new ReflectionClass(Config::class))->newInstanceWithoutConstructor();
		$manager = new ViolationManager($ac, ViolationManager::MODE_ALERT, 10, 10, $daily);
		self::property(AntiCheat::class, "server")->setValue($ac, $server);
		self::property(AntiCheat::class, "violationManager")->setValue($ac, $manager);
		self::property(AntiCheat::class, "checks")->setValue($ac, [new ItemCheck($ac, ["banned-items" => [Item::PAPER], "max-violations" => 1])]);
		$inventory = new PlayerInventory($player);
		$base = new class($player, InventoryType::get(InventoryType::CHEST)) extends BaseInventory{};
		$ordinary = new Item(Item::STICK, 0, 3);
		$restricted = (new Item(Item::PAPER, 0, 1))->setNamedTag(new CompoundTag("", [new StringTag("label", "Policy test")]));
		$results = [];
		$results[] = ["alert_allows_write", $inventory->setItem(0, $restricted) && $inventory->getItem(0)->deepEquals($restricted, true, true, true) && $ac->alerts === 1 && $ac->punishments === 0, "只告警，不删除或拒写"];
		$air = $inventory->getItem(2);
		$group = new SimpleTransactionGroup($player);
		$group->addTransaction(new BaseTransaction($inventory, 0, $restricted, $air));
		$group->addTransaction(new BaseTransaction($inventory, 2, $air, $restricted));
		$results[] = ["alert_transaction_once", $group->execute() && !$group->execute() && $ac->alerts === 2 && $inventory->getItem(0)->getId() === Item::AIR && $inventory->getItem(2)->deepEquals($restricted, true, true, true), "告警模式的事务仍提交，只报告一次"];
		$inventory->clear(2);
		$inventory->setItem(0, $restricted);
		$manager->setMode(ViolationManager::MODE_PUNISH);
		$inventory->setItem(1, $ordinary);
		$results[] = ["punish_rejects_before_write", !$inventory->setItem(1, $restricted) && $inventory->getItem(1)->deepEquals($ordinary, true, true, true) && $inventory->getItem(0)->deepEquals($restricted, true, true, true) && $ac->punishments === 1, "保留旧槽和其他槽"];
		$packet = $player->lastPacket;
		$results[] = ["punish_resends_authoritative_slot", $packet instanceof ContainerSetSlotPacket && $packet->slot === 1 && $packet->item->deepEquals($ordinary, true, true, true), "回发实际被拒绝的槽及其权威物品"];
		$results[] = ["base_inventory_policy", $base->setItem(0, $ordinary) && !$base->setItem(0, $restricted) && $base->getItem(0)->deepEquals($ordinary, true, true, true), "BaseInventory 同样拒写"];
		$base->setContents([$restricted]);
		$results[] = ["bulk_set_keeps_rejected_slot", $base->getItem(0)->deepEquals($ordinary, true, true, true), "批量写入不把拒写误当成清槽"];
		$remaining = $base->addItem($restricted);
		$results[] = ["bulk_add_returns_unwritten_item", count($remaining) === 1 && $remaining[0]->deepEquals($restricted, true, true, true) && $base->getItem(1)->getId() === Item::AIR, "未落槽物品继续作为余量返回"];
		$server->events->listener = static function(Event $event) use ($restricted){
			if($event instanceof EntityInventoryChangeEvent || $event instanceof EntityArmorChangeEvent){
				$event->setNewItem($restricted);
			}
		};
		$results[] = ["punish_checks_plugin_replacement", !$inventory->setItem(1, $ordinary) && !$inventory->clear(1) && !$inventory->setHelmet($ordinary) && !$base->clear(0) && $inventory->getItem(1)->deepEquals($ordinary, true, true, true), "最终普通槽/清槽/装备替换都通过同一判定"];
		$server->events->listener = static function(Event $event) use ($ordinary){
			if($event instanceof EntityInventoryChangeEvent){
				$event->setNewItem($ordinary);
			}
		};
		$results[] = ["plugin_legal_replacement", $inventory->setItem(1, $restricted) && $inventory->getItem(1)->deepEquals($ordinary, true, true, true), "插件合法替换仍可提交"];
		$server->events->listener = null;
		$air = $inventory->getItem(2);
		$group = new SimpleTransactionGroup($player);
		$group->addTransaction(new BaseTransaction($inventory, 0, $restricted, $air));
		$group->addTransaction(new BaseTransaction($inventory, 2, $air, $restricted));
		$results[] = ["punish_transaction_preflight", $group->canExecute() && !$group->execute() && $inventory->getItem(0)->deepEquals($restricted, true, true, true) && $inventory->getItem(2)->getId() === Item::AIR, "更改配置后移动既有物品时，任一预计拒写均在首槽写入前发现"];
		$group = new SimpleTransactionGroup($player);
		$group->addTransaction(new BaseTransaction($inventory, 1, $ordinary, $air));
		$group->addTransaction(new BaseTransaction($inventory, 2, $air, $ordinary));
		$server->events->listener = static function(Event $event){
			if($event instanceof InventoryTransactionEvent){
				$event->setCancelled();
			}
		};
		$results[] = ["group_cancel_writes_nothing", !$group->execute() && $group->canExecute() && $inventory->getItem(1)->deepEquals($ordinary, true, true, true) && $inventory->getItem(2)->getId() === Item::AIR, "首个写入前取消，不消耗组"];
		$nested = null;
		$events = [];
		$alerts = $ac->alerts;
		$server->events->listener = static function(Event $event) use (&$nested, &$events){
			if($event instanceof InventoryTransactionEvent){
				$nested = $event->getTransaction()->execute();
			}elseif($event instanceof EntityInventoryChangeEvent){
				$events[] = $event->getSlot();
				if($event->getSlot() === 2){
					$event->setCancelled();
				}
			}
		};
		$results[] = ["plugin_cancel_preserves_both_slots", !$group->execute() && $nested === false && !$group->canExecute() && !$group->execute() && $events === [1, 2] && $ac->alerts === $alerts && $inventory->getItem(1)->deepEquals($ordinary, true, true, true) && $inventory->getItem(2)->getId() === Item::AIR, "第二槽取消时两槽都不写入，事件不重发"];
		$server->events->listener = null;
		return array_merge($results, self::testAtomicTransfers($server, $player, $inventory, $ordinary, $restricted), self::testCoreInventoryAdapters($player), self::testPluginAtomicAdapter($server, $player));
	}

	private static function testDelivery(Player $basePlayer) : array{
		$level = new class extends Level{
			public $drops = [];
			public function __construct(){ }
			public function dropItem(\pocketmine\math\Vector3 $source, Item $item, \pocketmine\math\Vector3 $motion = null, $delay = 10){
				$this->drops[] = clone $item;
			}
		};
		$player = new class($basePlayer->getServer(), $level) extends Player{
			public $inventory;
			public $xpLevel = 8;
			public $packets = [];
			public $messages = [];
			public function __construct(Server $server, Level $level){
				$this->server = $server;
				$this->level = $level;
				$this->loggedIn = true;
				$this->spawned = true;
			}
			public function __destruct(){ }
			public function getName(){ return "AuditDelivery"; }
			public function getInventory(){ return $this->inventory; }
			public function getLevel(){ return $this->level; }
			public function getExpLevel(){ return $this->xpLevel; }
			public function setExpLevel(int $level){ $this->xpLevel = $level; return true; }
			public function sendMessage($message){ $this->messages[] = $message; return true; }
			public function dataPacket($packet, $needACK = false){ $this->packets[] = $packet; return true; }
			public function getWindowId(Inventory $inventory) : int{ return 0; }
		};
		$inventory = new PlayerInventory($player);
		$player->inventory = $inventory;
		$stone = new Item(Item::STONE, 0, 64);
		for($slot = 0; $slot < $inventory->getSize(); ++$slot){
			$inventory->setItem($slot, new Item(Item::STONE, $slot % 16, 64));
		}
		$results = [];
		$sourceConsumes = 0;
		$arrow = Item::get(Item::ARROW, 0, 1);
		$pickup = InventoryDelivery::pickup($inventory, $arrow, static function(Item $leftover) use ($level){
			$level->dropItem(new Position(), $leftover);
		}, static function() use (&$sourceConsumes){ ++$sourceConsumes; });
		$results[] = ["arrow_full_inventory_drops_leftover_once", $pickup && $sourceConsumes === 1 && count($level->drops) === 1
			&& $level->drops[0]->deepEquals($arrow, true, true, true), "满包箭矢在服务端掉落一次后才消费来源"];

		$dropped = new Item(Item::DIAMOND, 0, 70);
		$beforeConsumes = $sourceConsumes;
		$pickup = InventoryDelivery::pickup($inventory, $dropped, static function(Item $leftover) use ($level){
			$level->dropItem(new Position(), $leftover);
		}, static function() use (&$sourceConsumes){ ++$sourceConsumes; });
		$results[] = ["dropped_item_full_inventory_preserves_stack", $pickup && $sourceConsumes === $beforeConsumes + 1 && count($level->drops) === 2
			&& $level->drops[1]->deepEquals($dropped, true, true, true), "满包掉落实体的完整堆叠转为服务端掉落，不重复消费"];

		$coreFull = new PlayerInventory($player);
		$coreSize = $coreFull->getSize() - $coreFull->getHotbarSize();
		for($slot = 0; $slot < $coreSize; ++$slot){
			$coreFull->setItem($slot, new Item(Item::STONE, $slot % 16, 64));
		}
		$coreBeforeConsumes = $sourceConsumes;
		$corePickup = InventoryDelivery::pickup($coreFull, $arrow, static function(Item $leftover) use ($level){
			$level->dropItem(new Position(), $leftover);
		}, static function() use (&$sourceConsumes){ ++$sourceConsumes; });
		$referenceSlotsEmpty = true;
		for($slot = $coreSize; $slot < $coreFull->getSize(); ++$slot){
			if($coreFull->getItem($slot)->getId() !== Item::AIR){
				$referenceSlotsEmpty = false;
			}
		}
		$results[] = ["core_full_ignores_reference_hotbar_slots", $corePickup && $sourceConsumes === $coreBeforeConsumes + 1
			&& $referenceSlotsEmpty, "36 个核心槽满时只掉落剩余物，不写入 9 个热栏参考槽"];

		$custom = new class($player, InventoryType::get(InventoryType::CHEST)) extends BaseInventory{
			public $addCalls = 0;
			public function addItem(...$items){ ++$this->addCalls; return parent::addItem(...$items); }
		};
		$results[] = ["unknown_inventory_not_touched", !InventoryDelivery::pickup($custom, $arrow, static function(Item $leftover){}, static function(){} ) && $custom->addCalls === 0,
			"未知库存不执行可能已有部分副作用的 addItem"];
		$sourceAlive = true;
		$unsupportedPickup = InventoryDelivery::pickup($custom, $arrow, static function(Item $leftover){}, static function() use (&$sourceAlive){ $sourceAlive = false; });
		$results[] = ["unsupported_pickup_keeps_source_alive", !$unsupportedPickup && $sourceAlive && $custom->addCalls === 0,
			"非核心库存拒绝时，拾取源仍存活且没有调用 addItem"];
		$cancelInventory = new PlayerInventory($player);
		$cancelInventory->setItem(0, new Item(Item::ARROW, 0, 63));
		$player->inventory = $cancelInventory;
		$server = $player->getServer();
		$server->events->listener = static function(Event $event){
			if($event instanceof EntityInventoryChangeEvent && $event->getSlot() === 0){
				$event->setCancelled();
			}
		};
		$beforeDrops = count($level->drops);
		$beforeConsumes = $sourceConsumes;
		$cancelledPickup = InventoryDelivery::pickup($cancelInventory, $arrow, static function(Item $leftover) use ($level){
			$level->dropItem(new Position(), $leftover);
		}, static function() use (&$sourceConsumes){ ++$sourceConsumes; });
		$results[] = ["cancelled_pickup_keeps_source_and_does_not_drop", !$cancelledPickup && $sourceConsumes === $beforeConsumes
			&& count($level->drops) === $beforeDrops && $cancelInventory->getItem(0)->getCount() === 63,
			"核心槽事件取消时不掉 output、不消费来源、原堆叠不变"];
		$server->events->listener = null;

		$anvil = new AnvilInventory(new Position(0, 64, 0, $level));
		$target = new Item(Item::IRON_SWORD, 0, 1);
		$target->setCustomName("Delivery test");
		$anvil->setItem(AnvilInventory::TARGET, $target);
		$air = Item::get(Item::AIR, null, 0);
		self::property(AnvilInventory::class, "pendingMode")->setValue($anvil, AnvilInventory::MODE_RENAME);
		self::property(AnvilInventory::class, "pendingResultItem")->setValue($anvil, clone $target);
		self::property(AnvilInventory::class, "pendingCost")->setValue($anvil, 1);
		self::property(AnvilInventory::class, "pendingTargetSnapshot")->setValue($anvil, clone $target);
		self::property(AnvilInventory::class, "pendingSacrificeSnapshot")->setValue($anvil, $air);
		$oldXp = $player->xpLevel;
		$beforeDrops = count($level->drops);
		$player->inventory = $custom;
		$finished = $anvil->finishRename($player, 0);
		$results[] = ["anvil_unsupported_inventory_keeps_cost_and_inputs", !$finished && $player->xpLevel === $oldXp
			&& $anvil->getItem(AnvilInventory::TARGET)->deepEquals($target, true, true, true) && count($level->drops) === $beforeDrops && $custom->addCalls === 0,
			"不支持的玩家库存不调用 addItem，经验和铁砧输入均保留"];
		$player->inventory = new PlayerInventory($player);
		$player->inventory->setContents(array_fill(0, $player->inventory->getSize(), new Item(Item::STONE, 0, 64)));
		self::property(AnvilInventory::class, "pendingMode")->setValue($anvil, AnvilInventory::MODE_RENAME);
		self::property(AnvilInventory::class, "pendingResultItem")->setValue($anvil, clone $target);
		self::property(AnvilInventory::class, "pendingCost")->setValue($anvil, 1);
		self::property(AnvilInventory::class, "pendingTargetSnapshot")->setValue($anvil, clone $target);
		self::property(AnvilInventory::class, "pendingSacrificeSnapshot")->setValue($anvil, $air);
		$finished = $anvil->finishRename($player, 0);
		$results[] = ["anvil_full_inventory_consumes_once_and_drops_output", $finished && $player->xpLevel === $oldXp - 1
			&& $anvil->getItem(AnvilInventory::TARGET)->getId() === Item::AIR && count($level->drops) === $beforeDrops + 1
			&& $level->drops[$beforeDrops]->deepEquals($target, true, true, true), "满包时消耗经验/输入后将产物掉在铁砧旁"];

		$anvil = new AnvilInventory(new Position(0, 64, 0, $level));
		$anvil->setItem(AnvilInventory::TARGET, $target);
		self::property(AnvilInventory::class, "pendingMode")->setValue($anvil, AnvilInventory::MODE_RENAME);
		self::property(AnvilInventory::class, "pendingResultItem")->setValue($anvil, clone $target);
		self::property(AnvilInventory::class, "pendingCost")->setValue($anvil, 1);
		self::property(AnvilInventory::class, "pendingTargetSnapshot")->setValue($anvil, clone $target);
		self::property(AnvilInventory::class, "pendingSacrificeSnapshot")->setValue($anvil, $air);
		$rejectInventory = new PlayerInventory($player);
		$rejectSlot = $rejectInventory->getSize() - $rejectInventory->getHotbarSize() - 1;
		for($slot = 0; $slot < $rejectInventory->getSize(); ++$slot){
			if($slot !== $rejectSlot){
				$rejectInventory->setItem($slot, new Item(Item::STONE, 0, 64));
			}
		}
		$player->inventory = $rejectInventory;
		$server->events->listener = static function(Event $event) use ($rejectSlot){
			if($event instanceof EntityInventoryChangeEvent && $event->getSlot() === $rejectSlot){
				$event->setCancelled();
			}
		};
		$beforeDrops = count($level->drops);
		$oldXp = $player->xpLevel;
		$rejectedAnvil = $anvil->finishRename($player, 0);
		$results[] = ["anvil_cancelled_output_keeps_inputs_and_xp", !$rejectedAnvil && $player->xpLevel === $oldXp
			&& $anvil->getItem(AnvilInventory::TARGET)->deepEquals($target, true, true, true) && count($level->drops) === $beforeDrops
			&& $rejectInventory->getItem($rejectSlot)->getId() === Item::AIR,
			"finished=" . ($rejectedAnvil ? 1 : 0) . ",xp=" . $player->xpLevel . ",target=" . $anvil->getItem(AnvilInventory::TARGET)->getId() . ",drops=" . (count($level->drops) - $beforeDrops)];
		$server->events->listener = null;

		$manager = self::property(AntiCheat::class, "violationManager")->getValue($server->getAntiCheat());
		$manager->setMode(ViolationManager::MODE_PUNISH);
		$punishInventory = new PlayerInventory($player);
		$punishSlot = $punishInventory->getSize() - $punishInventory->getHotbarSize() - 1;
		for($slot = 0; $slot < $punishInventory->getSize(); ++$slot){
			if($slot !== $punishSlot){
				$punishInventory->setItem($slot, new Item(Item::STONE, 0, 64));
			}
		}
		$player->inventory = $punishInventory;
		$paper = Item::get(Item::PAPER, 0, 1);
		$beforeDrops = count($level->drops);
		$beforeConsumes = $sourceConsumes;
		$rejectedPickup = InventoryDelivery::pickup($punishInventory, $paper, static function(Item $leftover) use ($level){
			$level->dropItem(new Position(), $leftover);
		}, static function() use (&$sourceConsumes){ ++$sourceConsumes; });
		$results[] = ["rejected_pickup_keeps_source_and_does_not_drop", !$rejectedPickup && $sourceConsumes === $beforeConsumes
			&& count($level->drops) === $beforeDrops && $punishInventory->getItem($punishSlot)->getId() === Item::AIR,
			"拒写槽位不改变库存、不消费来源、不投放输出"];

		$anvil = new AnvilInventory(new Position(0, 64, 0, $level));
		$anvil->setItem(AnvilInventory::TARGET, $target);
		self::property(AnvilInventory::class, "pendingMode")->setValue($anvil, AnvilInventory::MODE_RENAME);
		self::property(AnvilInventory::class, "pendingResultItem")->setValue($anvil, clone $paper);
		self::property(AnvilInventory::class, "pendingCost")->setValue($anvil, 1);
		self::property(AnvilInventory::class, "pendingTargetSnapshot")->setValue($anvil, clone $target);
		self::property(AnvilInventory::class, "pendingSacrificeSnapshot")->setValue($anvil, $air);
		$oldXp = $player->xpLevel;
		$beforeDrops = count($level->drops);
		$rejectedAnvil = $anvil->finishRename($player, 0);
		$results[] = ["anvil_rejected_output_keeps_inputs_and_xp", !$rejectedAnvil && $player->xpLevel === $oldXp
			&& $anvil->getItem(AnvilInventory::TARGET)->deepEquals($target, true, true, true) && count($level->drops) === $beforeDrops
			&& $punishInventory->getItem($punishSlot)->getId() === Item::AIR,
			"反作弊拒写产出时不消耗铁砧输入或经验，也不掉落产物"];
		$manager->setMode(ViolationManager::MODE_ALERT);

		$legacyInventory = new PlayerInventory($player);
		$legacyInventory->setContents(array_fill(0, $legacyInventory->getSize(), new Item(Item::STONE, 0, 64)));
		$legacyBook = Item::get(Item::ENCHANTED_BOOK, 0, 1);
		$legacyDrops = [];
		$legacyConsumed = 0;
		$legacyCommitted = InventoryDelivery::deliverAndCommit($legacyInventory, $legacyBook, static function(Item $leftover) use (&$legacyDrops){
			$legacyDrops[] = clone $leftover;
		}, static function() use (&$legacyConsumed){ ++$legacyConsumed; });
		$results[] = ["legacy_enchanted_book_result_keeps_leftover", $legacyCommitted && $legacyConsumed === 1 && count($legacyDrops) === 1
			&& $legacyDrops[0]->deepEquals($legacyBook, true, true, true), "旧协议附魔书路径先处理产出及剩余物，再扣原料/经验"];

		$player->inventory = new PlayerInventory($player);
		$book = Item::get(Item::BOOK, 0, 1);
		$lapis = Item::get(Item::DYE, 4, 5);
		$player->inventory->setItem(0, $book);
		$player->inventory->setItem(1, $lapis);
		for($slot = 2; $slot < $player->inventory->getSize(); ++$slot){
			$player->inventory->setItem($slot, new Item(Item::STONE, 0, 64));
		}
		$player->xpLevel = 8;
		$enchantment = Enchantment::getEnchantment(Enchantment::TYPE_WEAPON_SHARPNESS);
		$enchantment->setLevel(1);
		$legacyResult = Item::get(Item::ENCHANTED_BOOK, 0, 1);
		$legacyResult->addEnchantment($enchantment);
		$level->drops = [];
		$legacyMethod = new ReflectionMethod(Player::class, "deliverProtocol011EnchantedBook");
		$legacyMethod->setAccessible(true);
		$legacyFinished = $legacyMethod->invoke($player, $legacyResult, $lapis, 1, $enchantment);
		$directLegacyDrops = $level->drops;
		$legacyPassed = $legacyFinished && $player->xpLevel === 7
			&& !$player->inventory->contains($book) && !$player->inventory->contains($lapis)
			&& count($directLegacyDrops) === 1 && $directLegacyDrops[0]->getId() === Item::ENCHANTED_BOOK
			&& $directLegacyDrops[0]->hasEnchantments();
		$results[] = ["legacy_protocol_method_full_inventory_commits_once", $legacyPassed,
			"输出带锋利附魔；掉落一次；原书/青金石各消费一次；XP=7"];

		$previewInventory = new PlayerInventory($player);
		$previewInventory->setItem(0, new Item(Item::STONE, 0, 64));
		$player->inventory = $previewInventory;
		$previewAnvil = new AnvilInventory(new Position(0, 64, 0, $level));
		$previewAnvil->onOpen($player);
		$previewTarget = new Item(Item::IRON_SWORD, 0, 1);
		$previewAnvil->setItem(AnvilInventory::TARGET, $previewTarget);
		self::property(AnvilInventory::class, "pendingMode")->setValue($previewAnvil, AnvilInventory::MODE_RENAME);
		self::property(AnvilInventory::class, "pendingResultItem")->setValue($previewAnvil, clone $previewTarget);
		self::property(AnvilInventory::class, "pendingCost")->setValue($previewAnvil, 1);
		self::property(AnvilInventory::class, "pendingTargetSnapshot")->setValue($previewAnvil, clone $previewTarget);
		self::property(AnvilInventory::class, "pendingSacrificeSnapshot")->setValue($previewAnvil, $air);
		$player->xpLevel = 8;
		$player->packets = [];
		$previewFinished = $previewAnvil->finishRename($player, 0);
		$previewCleared = false;
		foreach($player->packets as $packet){
			if($packet instanceof ContainerSetSlotPacket && $packet->slot === AnvilInventory::RESULT && $packet->item->getId() === Item::AIR){
				$previewCleared = true;
			}
		}
		$results[] = ["anvil_success_clears_client_preview_result", $previewFinished && $previewCleared,
			"finished=" . ($previewFinished ? 1 : 0) . ",packets=" . count($player->packets) . ",cleared=" . ($previewCleared ? 1 : 0)];

		$protocol = self::property(Player::class, "protocol");
		$oldProtocol = $protocol->getValue($player);
		$protocol->setValue($player, 21);
		$anvilBlock = new \pocketmine\block\Anvil();
		$setupHeld = static function(PlayerInventory $inventory, int $heldSlot) : void{
			$inventory->setHotbarSlotIndex(0, $heldSlot);
			$inventory->setHeldItemIndex(0);
		};

		$newSword = static function(){
			return new \pocketmine\item\DiamondSword(0, 1);
		};
		$enchantInventory = new PlayerInventory($player);
		$setupHeld($enchantInventory, 2);
		$enchantTarget = $newSword();
		$enchantInventory->setItem(2, $enchantTarget);
		$enchantInventory->setItem(3, $lapis);
		$player->inventory = $enchantInventory;
		$player->xpLevel = 8;
		$enchantResult = $newSword();
		$enchantResult->addEnchantment($enchantment);
		$enchantItemMethod = new ReflectionMethod(Player::class, "deliverProtocol011EnchantedItem");
		$enchantItemMethod->setAccessible(true);
		$enchantCommitted = $enchantItemMethod->invoke($player, $enchantTarget, $enchantResult, $lapis, 1, $enchantment);
		$results[] = ["legacy_protocol_item_enchant_atomic_success", $enchantCommitted
			&& $enchantInventory->getItem(2)->getEnchantmentLevel(Enchantment::TYPE_WEAPON_SHARPNESS) === 1
			&& $enchantInventory->getItem(3)->getId() === Item::AIR && $player->xpLevel === 7,
			"ok=" . ($enchantCommitted ? 1 : 0) . ",want=" . $enchantResult->getEnchantmentLevel(Enchantment::TYPE_WEAPON_SHARPNESS)
			. ",gotId=" . $enchantInventory->getItem(2)->getId() . ",ench=" . $enchantInventory->getItem(2)->getEnchantmentLevel(Enchantment::TYPE_WEAPON_SHARPNESS)
			. ",lapis=" . $enchantInventory->getItem(3)->getId() . ",xp=" . $player->xpLevel];

		$enchantCancelInventory = new PlayerInventory($player);
		$setupHeld($enchantCancelInventory, 2);
		$enchantCancelTarget = $newSword();
		$enchantCancelInventory->setItem(2, $enchantCancelTarget);
		$enchantCancelInventory->setItem(3, $lapis);
		$player->inventory = $enchantCancelInventory;
		$player->xpLevel = 8;
		$server->events->listener = static function(Event $event){
			if($event instanceof EntityInventoryChangeEvent && $event->getSlot() === 2){
				$event->setCancelled();
			}
		};
		$enchantRejected = $enchantItemMethod->invoke($player, $enchantCancelTarget, $enchantResult, $lapis, 1, $enchantment);
		$results[] = ["legacy_protocol_item_enchant_cancelled_keeps_state", !$enchantRejected
			&& $enchantCancelInventory->getItem(2)->getEnchantmentLevel(Enchantment::TYPE_WEAPON_SHARPNESS) === 0
			&& $enchantCancelInventory->getItem(3)->getCount() === 5 && $player->xpLevel === 8,
			"写入取消时旧协议附魔不扣青金石/经验且不改变手持"];
		$server->events->listener = null;

		$bookInventory = new PlayerInventory($player);
		$setupHeld($bookInventory, 2);
		$bookTarget = $newSword();
		$bookInventory->setItem(2, $bookTarget);
		$anvilBook = Item::get(Item::ENCHANTED_BOOK, 0, 1);
		$anvilBook->addEnchantment($enchantment);
		$bookInventory->setItem(3, $anvilBook);
		$player->inventory = $bookInventory;
		$player->xpLevel = 8;
		$applyBookMethod = new ReflectionMethod(Player::class, "applyProtocol011AnvilBook");
		$applyBookMethod->setAccessible(true);
		$player->messages = [];
		$bookCommitted = $applyBookMethod->invoke($player, $anvilBlock, $bookTarget, $anvilBook);
		$results[] = ["legacy_protocol_anvil_book_atomic_success", $bookCommitted
			&& $bookInventory->getItem(2)->getEnchantmentLevel(Enchantment::TYPE_WEAPON_SHARPNESS) === 1
			&& $bookInventory->getItem(3)->getId() === Item::AIR && $player->xpLevel === 7,
			"handled=" . ($bookCommitted ? 1 : 0) . ",ench=" . $bookInventory->getItem(2)->getEnchantmentLevel(Enchantment::TYPE_WEAPON_SHARPNESS)
			. ",book=" . $bookInventory->getItem(3)->getId() . ",xp=" . $player->xpLevel
			. ",msg=" . implode(" | ", $player->messages)];

		$bookCancelInventory = new PlayerInventory($player);
		$setupHeld($bookCancelInventory, 2);
		$bookCancelTarget = $newSword();
		$bookCancelInventory->setItem(2, $bookCancelTarget);
		$bookCancelInventory->setItem(3, $anvilBook);
		$player->inventory = $bookCancelInventory;
		$player->xpLevel = 8;
		$server->events->listener = static function(Event $event){
			if($event instanceof EntityInventoryChangeEvent && $event->getSlot() === 2){
				$event->setCancelled();
			}
		};
		$bookRejected = $applyBookMethod->invoke($player, $anvilBlock, $bookCancelTarget, $anvilBook);
		$results[] = ["legacy_protocol_anvil_book_cancelled_keeps_state", $bookRejected === true
			&& $bookCancelInventory->getItem(2)->getEnchantmentLevel(Enchantment::TYPE_WEAPON_SHARPNESS) === 0
			&& $bookCancelInventory->getItem(3)->getId() === Item::ENCHANTED_BOOK && $player->xpLevel === 8,
			"写入取消时旧协议铁砧不消耗附魔书/经验"];
		$server->events->listener = null;

		$bookTargetInventory = new PlayerInventory($player);
		$setupHeld($bookTargetInventory, 2);
		$bookTargetTarget = Item::get(Item::ENCHANTED_BOOK, 0, 1);
		$bookTargetTarget->addEnchantment($enchantment);
		$bookTargetSacrifice = Item::get(Item::ENCHANTED_BOOK, 0, 1);
		$bookTargetSacrifice->addEnchantment($enchantment);
		$bookTargetInventory->setItem(2, $bookTargetTarget);
		$bookTargetInventory->setItem(3, $bookTargetSacrifice);
		$player->inventory = $bookTargetInventory;
		$player->xpLevel = 8;
		$bookTargetCommitted = $applyBookMethod->invoke($player, $anvilBlock, $bookTargetTarget, $bookTargetSacrifice);
		$results[] = ["legacy_protocol_anvil_book_held_target_kept", $bookTargetCommitted
			&& $bookTargetInventory->getItem(2)->getEnchantmentLevel(Enchantment::TYPE_WEAPON_SHARPNESS) === 2
			&& $bookTargetInventory->getItem(3)->getId() === Item::AIR && $player->xpLevel === 6,
			"手持附魔书作目标时排除目标槽，消耗另一本附魔书并升级目标"];
		$server->events->listener = null;

		$repairInventory = new PlayerInventory($player);
		$setupHeld($repairInventory, 2);
		$repairTarget = new \pocketmine\item\DiamondSword(0, 1);
		$repairTarget->setDamage(100);
		$repairInventory->setItem(2, $repairTarget);
		$diamond = Item::get(Item::DIAMOND, 0, 2);
		$repairInventory->setItem(3, $diamond);
		$player->inventory = $repairInventory;
		$player->xpLevel = 8;
		$tryRepairMethod = new ReflectionMethod(Player::class, "tryProtocol011AnvilRepair");
		$tryRepairMethod->setAccessible(true);
		$finishRepairMethod = new ReflectionMethod(Player::class, "finishProtocol011AnvilRepair");
		$finishRepairMethod->setAccessible(true);
		$repairPlan = $tryRepairMethod->invoke($player, $diamond, $repairTarget);
		$repairCommitted = is_array($repairPlan) && $finishRepairMethod->invoke($player, $anvilBlock, $diamond, $repairTarget, $repairPlan, 3);
		$results[] = ["legacy_protocol_anvil_repair_atomic_success", $repairCommitted
			&& $repairInventory->getItem(2)->getDamage() === 0
			&& $repairInventory->getItem(3)->getCount() === $diamond->getCount() - (int) $repairPlan["need"]
			&& $player->xpLevel === 8 - (int) $repairPlan["xp_cost"],
			"ok=" . ($repairCommitted ? 1 : 0) . ",dmg=" . $repairInventory->getItem(2)->getDamage()
			. ",mats=" . $repairInventory->getItem(3)->getCount() . ",xp=" . $player->xpLevel
			. ",plan=" . (is_array($repairPlan) ? $repairPlan["need"] . "/" . $repairPlan["xp_cost"] : "null")];

		$repairCancelInventory = new PlayerInventory($player);
		$setupHeld($repairCancelInventory, 2);
		$repairCancelTarget = new \pocketmine\item\DiamondSword(0, 1);
		$repairCancelTarget->setDamage(100);
		$repairCancelInventory->setItem(2, $repairCancelTarget);
		$repairCancelInventory->setItem(3, $diamond);
		$player->inventory = $repairCancelInventory;
		$player->xpLevel = 8;
		$server->events->listener = static function(Event $event){
			if($event instanceof EntityInventoryChangeEvent && $event->getSlot() === 2){
				$event->setCancelled();
			}
		};
		$repairRejected = is_array($repairPlan) && $finishRepairMethod->invoke($player, $anvilBlock, $diamond, $repairCancelTarget, $repairPlan, 3);
		$results[] = ["legacy_protocol_anvil_repair_cancelled_keeps_state", $repairRejected === false
			&& $repairCancelInventory->getItem(2)->getDamage() === 100
			&& $repairCancelInventory->getItem(3)->getCount() === 2 && $player->xpLevel === 8,
			"修复写入取消时不消耗材料/经验且保持耐久"];
		$server->events->listener = null;
		$protocol->setValue($player, $oldProtocol);
		return $results;
	}


	private static function testAtomicTransfers(Server $server, Player $player, PlayerInventory $inventory, Item $ordinary, Item $restricted) : array{
		$container = new class($player, InventoryType::get(InventoryType::CHEST)) extends BaseInventory{
			public $observer;
			public function onSlotChange($index, $before){
				if($this->observer !== null){
					($this->observer)($index, $before);
				}
			}
		};
		$air = $container->getItem(0);
		$sourceSlot = 5;
		$inventory->setItem($sourceSlot, $ordinary);
		$group = new SimpleTransactionGroup($player);
		$group->addTransaction(new BaseTransaction($container, 0, $air, $ordinary));
		$group->addTransaction(new BaseTransaction($inventory, $sourceSlot, $ordinary, $air));
		$sequence = [];
		$state = static function() use ($container, $inventory, $sourceSlot){
			return [$container->getItem(0)->getCount(), $inventory->getItem($sourceSlot)->getCount()];
		};
		$server->events->listener = static function(Event $event) use (&$sequence, $state, $ordinary){
			if($event instanceof EntityInventoryChangeEvent){
				$sequence[] = ["slot", $event->getSlot(), $state()];
				if($event->getSlot() === 0){
					$event->setNewItem(clone $ordinary);
				}
			}
		};
		$container->observer = static function($index, Item $before) use (&$sequence, $state, $group){
			$sequence[] = ["notify", $index, $state(), $before->getId(), $group->hasExecuted()];
		};
		$results = [];
		$results[] = ["normal_transfer_conserves_items", $group->execute() && $container->getItem(0)->deepEquals($ordinary, true, true, true) && $inventory->getItem($sourceSlot)->getId() === Item::AIR, "跨库存普通移动保留类型、数量，且接受守恒替换"];
		$results[] = ["events_before_writes_and_notifications_after", $sequence === [["slot", 0, [0, 3]], ["slot", $sourceSlot, [0, 3]], ["notify", 0, [3, 0], Item::AIR, true]], "每槽事件只发一次并看到旧状态，首个通知已能看到两槽提交"];
		$group = new SimpleTransactionGroup($player);
		$group->addTransaction(new BaseTransaction($container, 0, $ordinary, $air));
		$group->addTransaction(new BaseTransaction($inventory, $sourceSlot, $air, $ordinary));
		$server->events->listener = static function(Event $event) use ($restricted, $sourceSlot){
			if($event instanceof EntityInventoryChangeEvent && $event->getSlot() === $sourceSlot){
				$event->setNewItem($restricted);
			}
		};
		$results[] = ["rejected_replacement_preserves_both_slots", !$group->execute() && $state() === [3, 0] && count($sequence) === 3, "后续替换被拒绝，之前的槽未写入也未通知"];
		$group = new SimpleTransactionGroup($player);
		$group->addTransaction(new BaseTransaction($container, 0, $ordinary, $air));
		$group->addTransaction(new BaseTransaction($inventory, $sourceSlot, $air, $ordinary));
		$server->events->listener = static function(Event $event) use ($ordinary, $sourceSlot){
			if($event instanceof EntityInventoryChangeEvent && $event->getSlot() === $sourceSlot){
				$smaller = clone $ordinary;
				$smaller->setCount(2);
				$event->setNewItem($smaller);
			}
		};
		$results[] = ["unbalanced_replacement_preserves_both_slots", !$group->execute() && $state() === [3, 0], "最终合法堆叠但总数不守恒，整组不写"];
		$group = new SimpleTransactionGroup($player);
		$group->addTransaction(new BaseTransaction($container, 0, $ordinary, $air));
		$group->addTransaction(new BaseTransaction($inventory, $sourceSlot, $air, $ordinary));
		$container->observer = null;
		$server->events->listener = static function(Event $event) use ($container, $ordinary, $sourceSlot){
			if($event instanceof EntityInventoryChangeEvent && $event->getSlot() === $sourceSlot){
				$pluginItem = clone $ordinary;
				$pluginItem->setCount(2);
				$container->setItem(0, $pluginItem);
			}
	};
		$results[] = ["stale_snapshot_keeps_independent_plugin_write", !$group->execute() && $state() === [2, 0], "后续事件单独改动来源槽后，组不覆盖也不回滚该写入"];
		$group = new SimpleTransactionGroup($player);
		$stack = $container->getItem(0);
		$group->addTransaction(new BaseTransaction($container, 0, $stack, $air));
		$group->addTransaction(new BaseTransaction($inventory, $sourceSlot, $air, $stack));
		$server->events->listener = static function(Event $event) use ($container, $stack, $sourceSlot){
			if($event instanceof EntityInventoryChangeEvent && $event->getSlot() === $sourceSlot){
				$container->setItem(0, $stack);
			}
		};
		$results[] = ["equivalent_plugin_write_is_not_overwritten", !$group->execute() && $state() === [2, 0], "插件另行写入等值堆叠也不被核心提交覆盖"];
		$server->events->listener = null;
		$helmet = new Item(Item::IRON_HELMET, 0, 1);
		$armorSlot = $inventory->getSize();
		$inventory->setItem($sourceSlot, $helmet);
		$group = new SimpleTransactionGroup($player);
		$group->addTransaction(new BaseTransaction($inventory, $sourceSlot, $helmet, $air));
		$group->addTransaction(new BaseTransaction($inventory, $armorSlot, $air, $helmet));
		$armorEvents = 0;
		$server->events->listener = static function(Event $event) use (&$armorEvents){
			if($event instanceof EntityArmorChangeEvent){
				++$armorEvents;
				$event->setCancelled();
			}
		};
		$results[] = ["armor_cancel_preserves_transfer_source", !$group->execute() && $armorEvents === 1 && $inventory->getItem($sourceSlot)->deepEquals($helmet, true, true, true) && $inventory->getHelmet()->getId() === Item::AIR, "保留装备事件类型及取消能力，同时保留来源物品"];
		$server->events->listener = null;
		$inventory->clear($sourceSlot);
		$external = new class($player, InventoryType::get(InventoryType::CHEST)) extends BaseInventory{
			use CoreAtomicSlotInventoryTrait; // Without the interface this is not consent.

			public $setterCalls = 0;
			public function setItem($index, Item $item){
				++$this->setterCalls;
				return parent::setItem($index, $item);
			}
		};
		$group = new SimpleTransactionGroup($player);
		$stack = $container->getItem(0);
		$group->addTransaction(new BaseTransaction($container, 0, $stack, $air));
		$group->addTransaction(new BaseTransaction($external, 0, $air, $stack));
		$results[] = ["custom_setter_multislot_fails_closed", !$group->execute() && $external->setterCalls === 0 && $external->getItem(0)->getId() === Item::AIR && $state() === [2, 0], "多槽外部 setter 不探写、不绕过，核心槽也不写"];
		$group = new SimpleTransactionGroup($player);
		$group->addTransaction(new BaseTransaction($external, 0, $air, $air));
		$results[] = ["custom_setter_single_slot_is_called", $group->execute() && $external->setterCalls === 1, "单槽组继续调用外部原 setter"];
		return $results;
	}

	private static function testCoreInventoryAdapters(Player $player) : array{
		$inventory = new PlayerInventory($player);
		$chest = static function() : Chest{
			return new class extends Chest{
				public function __construct(){
					$this->inventory = new ChestInventory($this);
				}
				public function __destruct(){ }
			};
		};
		$left = $chest();
		$right = $chest();
		$double = new DoubleChestInventory($left, $right);
		$rightSlot = $left->getRealInventory()->getSize();
		$stick = new Item(Item::STICK, 0, 3);
		$inventory->setItem(0, $stick);
		$air = $inventory->getItem(1);
		$group = new SimpleTransactionGroup($player);
		$group->addTransaction(new BaseTransaction($inventory, 0, $stick, $air));
		$group->addTransaction(new BaseTransaction($double, $rightSlot, $air, $stick));
		$results = [];
		$results[] = ["double_chest_writes_physical_half", $group->execute() && $right->getRealInventory()->getItem(0)->deepEquals($stick, true, true, true) && $left->getRealInventory()->getItem(0)->getId() === Item::AIR && $inventory->getItem(0)->getId() === Item::AIR, "双箱逻辑槽仍写入原来委托的半箱"];

		$horse = new class extends Horse{
			public $saddled = false;
			public function __construct(){ }
			public function __destruct(){ }
			public function canBeSaddled() : bool{ return true; }
			public function setSaddled(bool $saddled) : bool{
				$this->saddled = $saddled;
				return true;
			}
		};
		$horseInventory = new HorseInventory($horse);
		$saddle = new Item(Item::SADDLE, 0, 1);
		$inventory->setItem(1, $saddle);
		$group = new SimpleTransactionGroup($player);
		$group->addTransaction(new BaseTransaction($inventory, 1, $saddle, $air));
		$group->addTransaction(new BaseTransaction($horseInventory, 0, $air, $saddle));
		$results[] = ["horse_transfer_keeps_slot_rules", $group->execute() && $horse->saddled && $horseInventory->getSaddle()->deepEquals($saddle, true, true, true) && $inventory->getItem(1)->getId() === Item::AIR, "原生马槽保留规则和提交后通知"];
		$group = new SimpleTransactionGroup($player);
		$group->addTransaction(new BaseTransaction($double, $rightSlot, $stick, $air));
		$group->addTransaction(new BaseTransaction($horseInventory, 1, $air, $stick));
		$results[] = ["horse_rejection_keeps_source_slot", !$group->execute() && $double->getItem($rightSlot)->deepEquals($stick, true, true, true) && $horseInventory->getArmor()->getId() === Item::AIR, "马槽拒绝后，来源半箱不写"];
		return $results;
	}

	private static function testPluginAtomicAdapter(Server $server, Player $player) : array{
		$inventory = new PlayerInventory($player);
		$plugin = new class($player, InventoryType::get(InventoryType::CHEST)) extends BaseInventory implements CoreAtomicSlotInventory{
			public $setterCalls = 0;
			public $allowClear = true;
			public $observer;

			public function setItem($index, Item $item){
				++$this->setterCalls;
				return parent::setItem($index, $item);
			}

			public function clear($index){
				return $this->allowClear && parent::clear($index);
			}

			public function canPrepareAtomicSlot(int $index, Item $item) : bool{
				return $this->allowClear || $item->getId() !== Item::AIR;
			}

			public function onAtomicSlotCommitted(int $index, Item $before) : void{
				if($this->observer !== null){
					($this->observer)($index, $before);
				}
			}
		};
		$delegate = new class($player, InventoryType::get(InventoryType::CHEST)) extends BaseInventory implements CoreAtomicSlotInventory{
			use CoreAtomicSlotInventoryTrait;

			public function setItem($index, Item $item){
				return parent::setItem($index, $item);
			}
		};
		$stick = new Item(Item::STICK, 0, 3);
		$air = $inventory->getItem(0);
		$inventory->setItem(0, $stick);
		$group = new SimpleTransactionGroup($player);
		$group->addTransaction(new BaseTransaction($delegate, 0, $air, $stick));
		$group->addTransaction(new BaseTransaction($inventory, 0, $stick, $air));
		$results = [];
		$results[] = ["parent_only_setter_opt_in_uses_trait", $group->execute() && $delegate->getItem(0)->deepEquals($stick, true, true, true) && $inventory->getItem(0)->getId() === Item::AIR, "仅委托 parent 的 setter 可使用接口和默认 trait"];

		$move = static function(BaseInventory $from, int $fromSlot, BaseInventory $to, int $toSlot) use ($player, $stick, $air){
			$group = new SimpleTransactionGroup($player);
			$group->addTransaction(new BaseTransaction($to, $toSlot, $air, $stick));
			$group->addTransaction(new BaseTransaction($from, $fromSlot, $stick, $air));
			return $group;
		};
		$notices = [];
		$plugin->observer = static function(int $index, Item $before) use (&$notices, $plugin, $delegate){
			$notices[] = [$index, $before->getId(), $plugin->getItem(1)->getCount(), $delegate->getItem(0)->getCount()];
		};
		$events = [];
		$server->events->listener = static function(Event $event) use (&$events, $plugin, $delegate){
			if($event instanceof EntityInventoryChangeEvent){
				$events[] = [$event->getSlot(), $plugin->getItem(1)->getCount(), $delegate->getItem(0)->getCount()];
			}
		};
		$results[] = ["opted_in_adapter_commits_and_notifies_once", $move($delegate, 0, $plugin, 1)->execute() && $plugin->setterCalls === 0
			&& $plugin->getItem(1)->deepEquals($stick, true, true, true) && $delegate->getItem(0)->getId() === Item::AIR
			&& $events === [[1, 0, 3], [0, 0, 3]] && $notices === [[1, Item::AIR, 3, 0]], "事件见到旧状态；成功后通知见到全部新槽，未调用插件 setter"];

		$server->events->listener = static function(Event $event){
			if($event instanceof EntityInventoryChangeEvent && $event->getSlot() === 1){
				$event->setCancelled();
			}
		};
		$results[] = ["opted_in_adapter_cancel_preserves_both_slots", !$move($plugin, 1, $delegate, 0)->execute() && $plugin->setterCalls === 0
			&& $plugin->getItem(1)->deepEquals($stick, true, true, true) && $delegate->getItem(0)->getId() === Item::AIR && count($notices) === 1, "后槽事件取消不写、不通知"];

		$server->events->listener = static function(Event $event) use ($stick){
			if($event instanceof EntityInventoryChangeEvent && $event->getSlot() === 0){
				$smaller = clone $stick;
				$smaller->setCount(2);
				$event->setNewItem($smaller);
			}
		};
		$results[] = ["opted_in_adapter_still_enforces_conservation", !$move($plugin, 1, $delegate, 0)->execute() && count($notices) === 1
			&& $plugin->getItem(1)->deepEquals($stick, true, true, true) && $delegate->getItem(0)->getId() === Item::AIR, "插件选择不绕过最终物品守恒"];

		$server->events->listener = null;
		$plugin->allowClear = false;
		$results[] = ["opted_in_clear_rule_rejects_without_writes", !$move($plugin, 1, $delegate, 0)->execute() && $plugin->setterCalls === 0
			&& $plugin->getItem(1)->deepEquals($stick, true, true, true) && $delegate->getItem(0)->getId() === Item::AIR && count($notices) === 1, "只读准备也验证清槽，不调用 clear 或 setter"];

		$plugin->allowClear = true;
		$server->events->listener = static function(Event $event) use ($plugin){
			if($event instanceof EntityInventoryChangeEvent && $event->getSlot() === 1){
				$plugin->allowClear = false;
			}
		};
		$results[] = ["opted_in_rule_rechecked_after_events", !$move($plugin, 1, $delegate, 0)->execute() && !$plugin->allowClear && $plugin->setterCalls === 0
			&& $plugin->getItem(1)->deepEquals($stick, true, true, true) && $delegate->getItem(0)->getId() === Item::AIR && count($notices) === 1, "准备后规则发生变化时整组不写，不回滚插件状态"];
		$server->events->listener = null;

		$group = new SimpleTransactionGroup($player);
		$group->addTransaction(new BaseTransaction($plugin, 1, $stick, $stick));
		$results[] = ["opted_in_single_slot_uses_ordinary_setter", $group->execute() && $plugin->setterCalls === 1 && count($notices) === 1, "单槽使用旧 setter，不触发原子事务通知"];
		return $results;
	}
}
