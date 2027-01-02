<?php

/*
 *
 *  ____            _        _   __  __ _                  __  __ ____
 * |  _ \ ___   ___| | _____| |_|  \/  (_)_ __   ___      |  \/  |  _ \
 * | |_) / _ \ / __| |/ / _ \ __| |\/| | | '_ \ / _ \_____| |\/| | |_) |
 * |  __/ (_) | (__|   <  __/ |_| |  | | | | | |  __/_____| |  | |  __/
 * |_|   \___/ \___|_|\_\___|\__|_|  |_|_|_| |_|\___|     |_|  |_|_|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author PocketMine Team
 * @link http://www.pocketmine.net/
 *
 *
*/

namespace pocketmine;

use pocketmine\block\Block;
use pocketmine\block\Air;
use pocketmine\block\Fire;
use pocketmine\block\PressurePlate;
use pocketmine\command\CommandSender;
use pocketmine\entity\Animal;
use pocketmine\entity\Arrow;
use pocketmine\entity\Attribute;
use pocketmine\entity\AttributeMap;
use pocketmine\entity\Boat;
use pocketmine\entity\Effect;
use pocketmine\entity\Entity;
use pocketmine\entity\FishingHook;
use pocketmine\entity\Horse;
use pocketmine\entity\Human;
use pocketmine\entity\Item as DroppedItem;
use pocketmine\entity\Living;
use pocketmine\entity\Minecart;
use pocketmine\entity\MinecartChest;
use pocketmine\entity\MinecartHopper;
use pocketmine\entity\MinecartTNT;
use pocketmine\entity\Mob;
use pocketmine\entity\Projectile;
use pocketmine\entity\ThrownExpBottle;
use pocketmine\entity\Villager;
use pocketmine\entity\ThrownPotion;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\ItemFrameDropItemEvent;
use pocketmine\level\sound\ItemFrameRemoveItemSound;
use pocketmine\lang\BaseLang;
use pocketmine\event\block\SignChangeEvent;
use pocketmine\event\entity\EntityDamageByBlockEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\EntityEatItemEvent;
use pocketmine\event\entity\EntityRegainHealthEvent;
use pocketmine\event\entity\EntityShootBowEvent;
use pocketmine\event\entity\MinecartInteractEvent;
use pocketmine\event\entity\ProjectileLaunchEvent;
use pocketmine\event\inventory\CraftItemEvent;
use pocketmine\event\inventory\InventoryCloseEvent;
use pocketmine\event\inventory\InventoryPickupArrowEvent;
use pocketmine\event\inventory\InventoryPickupItemEvent;
use pocketmine\event\player\PlayerTextPreSendEvent;
use pocketmine\event\player\PlayerAchievementAwardedEvent;
use pocketmine\event\player\PlayerAnimationEvent;
use pocketmine\event\player\PlayerBedEnterEvent;
use pocketmine\event\player\PlayerBedLeaveEvent;
use pocketmine\event\player\PlayerChatEvent;
use pocketmine\event\player\PlayerJumpEvent;
use pocketmine\event\player\PlayerCommandPreprocessEvent;
use pocketmine\event\player\PlayerDeathEvent;
use pocketmine\event\player\PlayerDropItemEvent;
use pocketmine\event\player\PlayerExperienceChangeEvent;
use pocketmine\event\player\PlayerGameModeChangeEvent;
use pocketmine\event\player\PlayerHungerChangeEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerItemConsumeEvent;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerKickEvent;
use pocketmine\event\player\PlayerLoginEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\player\PlayerPreLoginEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\event\player\PlayerRespawnEvent;
use pocketmine\event\player\PlayerToggleSneakEvent;
use pocketmine\event\player\PlayerToggleSprintEvent;
use pocketmine\event\player\PlayerUseFishingRodEvent;
use pocketmine\event\server\DataPacketReceiveEvent;
use pocketmine\event\server\DataPacketSendEvent;
use pocketmine\event\TextContainer;
use pocketmine\event\Timings;
use pocketmine\event\TranslationContainer;
use pocketmine\inventory\AnvilInventory;
use pocketmine\inventory\BaseTransaction;
use pocketmine\inventory\BigShapedRecipe;
use pocketmine\inventory\BigShapelessRecipe;
use pocketmine\inventory\EnchantInventory;
use pocketmine\inventory\FurnaceInventory;
use pocketmine\inventory\FurnaceRecipe;
use pocketmine\inventory\Inventory;
use pocketmine\inventory\InventoryHolder;
use pocketmine\inventory\PlayerInventory;
use pocketmine\inventory\InventoryDelivery;
use pocketmine\inventory\ShapedRecipe;
use pocketmine\inventory\ShapedRecipeFromJson;
use pocketmine\inventory\VillagerTradeInventory;
use pocketmine\inventory\ShapelessRecipe;
use pocketmine\inventory\SimpleTransactionGroup;
use pocketmine\item\Armor;
use pocketmine\item\Dye;
use pocketmine\item\enchantment\Enchantment;
use pocketmine\item\FoodSource;
use pocketmine\item\Item;
use pocketmine\item\Lead;
use pocketmine\item\Potion;
use pocketmine\item\Tool;
use pocketmine\item\Map;
use pocketmine\level\ChunkLoader;
use pocketmine\level\format\FullChunk;
use pocketmine\level\Level;
use pocketmine\level\Location;
use pocketmine\level\Position;
use pocketmine\level\sound\AnvilUseSound;
use pocketmine\level\sound\LaunchSound;
use pocketmine\math\AxisAlignedBB;
use pocketmine\math\Vector2;
use pocketmine\math\Vector3;
use pocketmine\metadata\MetadataValue;
use pocketmine\nbt\NBT;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\DoubleTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\FloatTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\LongTag;
use pocketmine\nbt\tag\ShortTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\network\DataPacketManager;
use pocketmine\network\Network;
use pocketmine\network\compat\BatchCodec;
use pocketmine\network\protocol\ProtocolCompatibility;
use pocketmine\network\protocol\SetEntityDataPacket;
use pocketmine\network\protocol\v84\DataPacketV84;
use pocketmine\network\protocol\v84\InfoV84;
use pocketmine\network\protocol\v84\UpdateBlockPacketV84;
use pocketmine\network\protocol\v84\MoveEntityPacketV84;
use pocketmine\network\protocol\AdventureSettingsPacket;
use pocketmine\network\protocol\AddEntityPacket;
use pocketmine\network\protocol\AnimatePacket;
use pocketmine\network\protocol\BatchPacket;
use pocketmine\network\protocol\ChunkRadiusUpdatePacket;
use pocketmine\network\protocol\ContainerClosePacket;
use pocketmine\network\protocol\ContainerSetContentPacket;
use pocketmine\network\protocol\ContainerSetSlotPacket;
use pocketmine\network\protocol\ChangeDimensionPacket;
use pocketmine\network\protocol\DataPacket;
use pocketmine\network\protocol\DisconnectPacket;
use pocketmine\network\protocol\EntityEventPacket;
use pocketmine\network\protocol\FullChunkDataPacket;
use pocketmine\network\protocol\Info as ProtocolInfo;
use pocketmine\network\protocol\InteractPacket;
use pocketmine\network\protocol\LevelEventPacket;
use pocketmine\network\protocol\MovePlayerPacket;
use pocketmine\network\protocol\MobEffectPacket;
use pocketmine\network\protocol\PlayerActionPacket;
use pocketmine\network\protocol\PlayStatusPacket;
use pocketmine\network\protocol\RespawnPacket;
use pocketmine\network\protocol\SetDifficultyPacket;
use pocketmine\network\protocol\SetEntityMotionPacket;
use pocketmine\network\protocol\SetHealthPacket;
use pocketmine\network\protocol\SetSpawnPositionPacket;
use pocketmine\network\protocol\SetTimePacket;
use pocketmine\network\protocol\StartGamePacket;
use pocketmine\network\protocol\SetPlayerGameTypePacket;
use pocketmine\network\protocol\TakeItemEntityPacket;
use pocketmine\network\protocol\TextPacket;
use pocketmine\network\protocol\UpdateAttributesPacket;
use pocketmine\network\protocol\UpdateBlockPacket;
use pocketmine\network\protocol\UseItemPacket;
use pocketmine\network\protocol\ClientboundMapItemDataPacket;
use pocketmine\network\SourceInterface;
use pocketmine\permission\PermissibleBase;
use pocketmine\permission\PermissionAttachment;
use pocketmine\plugin\Plugin;
use pocketmine\scheduler\CallbackTask;
use pocketmine\tile\ItemFrame;
use pocketmine\tile\Sign;
use pocketmine\tile\Spawnable;
use pocketmine\tile\Tile;
use pocketmine\utils\ChunkException;
use pocketmine\utils\TextFormat;
use pocketmine\utils\MapColor;
use pocketmine\utils\NetherPortalHelper;
use raklib\Binary;

/**
 * Main class that handles networking, recovery, and packet sending to the server part
 */
class Player extends Human implements CommandSender, InventoryHolder, ChunkLoader, IPlayer{

	const SURVIVAL = 0;
	const CREATIVE = 1;
	const ADVENTURE = 2;
	const SPECTATOR = 3;
	const VIEW = Player::SPECTATOR;

	const SURVIVAL_SLOTS = 36;
	const CREATIVE_SLOTS = 112;

	/** @var SourceInterface */
	protected $interface;

	/** @var bool */
	public $playedBefore = false;
	public $spawned = false;
	public $loggedIn = false;
	public $gamemode;
	public $lastBreak;
	public $lastAttackTime = 0.0;

	protected $windowCnt = 2;
	/** @var \SplObjectStorage<Inventory> */
	protected $windows;
	/** @var Inventory[] */
	protected $windowIndex = [];

	protected $messageCounter = 2;

	protected $sendIndex = 0;

	private $clientSecret;

	/** @var Vector3 */
	public $speed = null;

	public $blocked = false;
	public $achievements = [];
	public $lastCorrect;
	/** SEC-014: 进食最小间隔（秒），服务端按包频率强制限速，防快吃。
	 * 取 1.5s：低于原版进食时长 1.61s 会误伤正常长按进食（网络抖动下间隔可贴近 1.6s），
	 * 同时仍远高于快吃作弊速率（0.2-0.5s/次）。 */
	public const EAT_MIN_INTERVAL = 1.5;
	public $lastEat = null;
	/** @var SimpleTransactionGroup */
	protected $currentTransaction = null;
	public $craftingType = 0; //0 = 2x2 crafting, 1 = 3x3 crafting, 2 = stonecutter
	/** @var int 0.11 客户端当前打开的合成界面类型（0.11 不发送 CRAFTING_EVENT 的打开状态） */
	private $legacy011CraftingType = 0;

	/** @var int|null 旧版客户端登录时暂存的创造模式，进入世界后再切换 */
	protected $delayedCreativeGamemode = null;

	/** @var array 0.11 铁砧会话（材料/附魔书点击序列） */
	private $legacy011AnvilSession = [];
	/** @var array 0.11 附魔台会话（先报价、再确认） */
	private $legacy011EnchantingTableSession = [];
	/** @var bool 0.11 自动疾跑（客户端不发送疾跑动作） */
	private $protocol011AutoSprint = true;

	/** 0.11 自动疾跑向客户端同步的属性值/效果，仅供 isProtocol011 路径使用 */
	private const PROTOCOL_011_AUTO_SPRINT_SPEED = 5.0;
	private const PROTOCOL_011_AUTO_SPRINT_EFFECT_AMPLIFIER = 1;
	private const PROTOCOL_011_AUTO_SPRINT_EFFECT_DURATION = 0x7fffffff;

	protected $isCrafting = false;

	/**
	 * @deprecated
	 * @var array
	 */
	public $loginData = [];

	public $creationTime = 0;
	
	public $motionPacketCount = 0;

	protected $randomClientId;

	protected $protocol;

	/** @var bool 0.15 客户端是否已完成世界加载 */
	private $v84WorldReady = false;
	/** @var DataPacketV84[] 世界加载前延迟发送的 0.15 包 */
	private $v84DeferredPackets = [];

	protected $lastMovement = 0;
	/** @var Vector3 */
	protected $forceMovement = null;
	/** @var Vector3 */
	protected $teleportPosition = null;
	protected $connected = true;
	protected $ip;
	protected $removeFormat = false;
	protected $port;
	protected $username;
	protected $iusername;
	protected $displayName;
	protected $startAction = -1;
	/** @var Vector3 */
	protected $sleeping = null;
	protected $clientID = null;

	private $loaderId = null;

	protected $stepHeight = 0.6;

	public $usedChunks = [];
	protected $chunkLoadCount = 0;
	protected $loadQueue = [];
	protected $nextChunkOrderRun = 5;
	//WEAK-005: last tick orderChunks() actually ran, for throttling its per-run O(n) recalculation
	protected $lastOrderChunks = -1;

	/** @var Player[] */
	protected $hiddenPlayers = [];

	/** @var Vector3 */
	protected $newPosition;

	protected $viewDistance;
	protected $chunksPerTick;
	protected $spawnThreshold;
	/** @var null|Position */
	protected $spawnPosition = null;

	protected $inAirTicks = 0;
	protected $startAirTicks = 5;

	protected $autoJump = true;

	protected $allowFlight = false;

	private $needACK = [];
	
	public $usingAnvil;

	/** @var Item 最近一次合成结果, 用于拦截 Win10 客户端乐观合成的重复放置 */
	public $lastCraftResult = null;
	/** @var int */
	public $lastCraftTime = 0;

	private $batchedPackets = [];

	/** @var PermissibleBase */
	private $perm = null;

	public $weatherData = [0, 0, 0];

	/** @var Vector3 */
	public $fromPos = null;
	private $portalTime = 0;
	private $hasTransferred = false;
	protected $shouldSendStatus = false;
	/** @var  Position */
	private $shouldResPos;

	/** @var FishingHook */
	public $fishingHook = null;

	/** @var Position[] */
	public $selectedPos = [];
	/** @var Level[] */
	public $selectedLev = [];
	
	/** @var string|int */
	protected $ping = 0;  

	/** @var Item[] */
	protected $personalCreativeItems = [];

	public function linkHookToPlayer(FishingHook $entity){
		if($entity->isAlive()){
			$this->setFishingHook($entity);
			$pk = new EntityEventPacket();
			$pk->eid = $this->getFishingHook()->getId();
			$pk->event = EntityEventPacket::FISH_HOOK_POSITION;
			$this->server->broadcastPacket($this->level->getPlayers(), $pk);
			return true;
		}
		return false;
	}

	public function unlinkHookFromPlayer(){
		if($this->fishingHook instanceof FishingHook){
			$pk = new EntityEventPacket();
			$pk->eid = $this->fishingHook->getId();
			$pk->event = EntityEventPacket::FISH_HOOK_TEASE;
			$this->server->broadcastPacket($this->level->getPlayers(), $pk);
			$this->setFishingHook();
			return true;
		}
		return false;
	}

	public function isFishing(){
		return ($this->fishingHook instanceof FishingHook);
	}

	public function getFishingHook(){
		return $this->fishingHook;
	}

	public function setFishingHook(FishingHook $entity = null){
		if($entity == null and $this->fishingHook instanceof FishingHook){
			$this->fishingHook->close();
		}
		$this->fishingHook = $entity;
	}

	public function getItemInHand(){
		return $this->inventory->getItemInHand();
	}

	public function getLeaveMessage(){
		return new TranslationContainer(TextFormat::YELLOW . "%multiplayer.player.left", [
			$this->getDisplayName()
		]);
	}

	protected $expLevel = 0;
	protected $exp = 0;

	public function setExperienceAndLevel(int $exp, int $level){
		$this->server->getPluginManager()->callEvent($ev = new PlayerExperienceChangeEvent($this, $exp, $level));
		if(!$ev->isCancelled()){
			$this->expLevel = $level;
			$this->exp = $exp;
			$this->calcExpLevel();
			$this->updateExperience();
			return true;
		}
		return false;
	}

	public function setExp(int $exp){
		$this->server->getPluginManager()->callEvent($ev = new PlayerExperienceChangeEvent($this, $exp, 0));
		if($ev->isCancelled()){
			$this->exp = $ev->getExp();
			$this->calcExpLevel();
			$this->updateExperience();
			return true;
		}
		return false;
	}

	public function setExpLevel(int $level){
		$this->server->getPluginManager()->callEvent($ev = new PlayerExperienceChangeEvent($this, 0, $level));
		if(!$ev->isCancelled()){
			$this->expLevel = $level;
			$this->exp = $this->server->getExpectedExperience($level);
			$this->updateExperience();
			return true;
		}
		return false;
	}

	public function getExpectedExperience(){
		return $this->server->getExpectedExperience($this->expLevel + 1);
	}

	public function getLevelUpExpectedExperience(){
		/*if($this->explevel < 16) return 2 * $this->explevel + 7;
		elseif($this->explevel < 31) return 5 * $this->explevel - 38;
		else return 9 * $this->explevel - 158;*/
		return $this->getExpectedExperience() - $this->server->getExpectedExperience($this->expLevel);
	}

	public function calcExpLevel(){
		while($this->exp >= $this->getExpectedExperience()){
			$this->expLevel++;
		}
		while($this->exp < $this->server->getExpectedExperience($this->expLevel - 1)){
			$this->expLevel--;
		}
	}

	public function addExperience(int $exp){
		$this->server->getPluginManager()->callEvent($ev = new PlayerExperienceChangeEvent($this, $exp, 0, PlayerExperienceChangeEvent::ADD_EXPERIENCE));
		if(!$ev->isCancelled()){
			$this->exp = $this->exp + $ev->getExp();
			$this->calcExpLevel();
			$this->updateExperience();
			return true;
		}
		return false;
	}

	public function addExpLevel(int $level){
		$this->server->getPluginManager()->callEvent($ev = new PlayerExperienceChangeEvent($this, 0, $level, PlayerExperienceChangeEvent::ADD_EXPERIENCE));
		if(!$ev->isCancelled()){
			$this->expLevel = $this->expLevel + $ev->getExpLevel();
			$this->calcExpLevel();
			$this->updateExperience();
			return true;
		}
		return false;
	}

	public function getExp(){
		return $this->exp;
	}

	public function getExpLevel(){
		return $this->expLevel;
	}

	public function updateExperience(){
		if($this->getAttributeMap() instanceof AttributeMap){
			$this->getAttributeMap()->getAttribute(Attribute::EXPERIENCE)->setValue(($this->exp - $this->server->getExpectedExperience($this->expLevel)) / ($this->getLevelUpExpectedExperience()));
			$this->getAttributeMap()->getAttribute(Attribute::EXPERIENCE_LEVEL)->setValue($this->expLevel);
		}
	}

	/**
	 * This might disappear in the future.
	 * Please use getUniqueId() instead (IP + clientId + name combo, in the future it'll change to real UUID for online
	 * auth)
	 */
	public function getClientId(){
		return $this->randomClientId;
	}

	public function getClientSecret(){
		return $this->clientSecret;
	}

	public function isBanned(){
		return $this->server->getNameBans()->isBanned(strtolower($this->getName()));
	}

	public function setBanned($value){
		if($value === true){
			$this->server->getNameBans()->addBan($this->getName(), null, null, null);
			$this->kick(TextFormat::RED . "You have been banned");
		}else{
			$this->server->getNameBans()->remove($this->getName());
		}
	}

	public function isWhitelisted() : bool{
		return $this->server->isWhitelisted(strtolower($this->getName()));
	}

	public function setWhitelisted($value){
		if($value === true){
			$this->server->addWhitelist(strtolower($this->getName()));
		}else{
			$this->server->removeWhitelist(strtolower($this->getName()));
		}
	}

	public function getPlayer(){
		return $this;
	}

	public function getFirstPlayed(){
		return $this->namedtag instanceof CompoundTag ? $this->namedtag["firstPlayed"] : null;
	}

	public function getLastPlayed(){
		return $this->namedtag instanceof CompoundTag ? $this->namedtag["lastPlayed"] : null;
	}

	public function hasPlayedBefore(){
		return $this->playedBefore;
	}

	public function setAllowFlight($value){
		$this->allowFlight = (bool) $value;
		$this->sendSettings();
	}

	public function getAllowFlight() : bool{
		return $this->allowFlight;
	}

	public function setAutoJump($value){
		$this->autoJump = $value;
		$this->sendSettings();
	}

	public function hasAutoJump() : bool{
		return $this->autoJump;
	}

	/**
	 * @param Player $player
	 */
	public function spawnTo(Player $player){
		if($this->spawned and $player->spawned and $this->isAlive() and $player->isAlive() and $player->getLevel() === $this->level and $player->canSee($this) and !$this->isSpectator()){
			parent::spawnTo($player);
		}
	}

	/**
	 * @return Server
	 */
	public function getServer(){
		return $this->server;
	}

	/**
	 * @return bool
	 */
	public function getRemoveFormat(){
		return $this->removeFormat;
	}

	/**
	 * @param bool $remove
	 */
	public function setRemoveFormat($remove = true){
		$this->removeFormat = (bool) $remove;
	}

	/**
	 * @param Player $player
	 *
	 * @return bool
	 */
	public function canSee(Player $player) : bool{
		return !isset($this->hiddenPlayers[$player->getRawUniqueId()]);
	}

	/**
	 * @param Player $player
	 */
	public function hidePlayer(Player $player){
		if($player === $this){
			return;
		}
		$this->hiddenPlayers[$player->getRawUniqueId()] = $player;
		$player->despawnFrom($this);
	}

	/**
	 * @param Player $player
	 */
	public function showPlayer(Player $player){
		if($player === $this){
			return;
		}
		unset($this->hiddenPlayers[$player->getRawUniqueId()]);
		if($player->isOnline()){
			$player->spawnTo($this);
		}
	}

	public function canCollideWith(Entity $entity) : bool{
		return false;
	}

	public function resetFallDistance(){
		parent::resetFallDistance();
		if($this->inAirTicks !== 0){
			$this->startAirTicks = 5;
		}
		$this->inAirTicks = 0;
	}

	/**
	 * @return bool
	 */
	public function isOnline() : bool{
		return $this->connected === true and $this->loggedIn === true;
	}

	/**
	 * @return bool
	 */
	public function isOp() : bool{
		return $this->server->isOp($this->getName());
	}

	/**
	 * @param bool $value
	 */
	public function setOp($value){
		if($value === $this->isOp()){
			return;
		}

		if($value === true){
			$this->server->addOp($this->getName());
		}else{
			$this->server->removeOp($this->getName());
		}

		$this->recalculatePermissions();
	}

	/**
	 * @param permission\Permission|string $name
	 *
	 * @return bool
	 */
	public function isPermissionSet($name){
		return $this->perm->isPermissionSet($name);
	}

	/**
	 * @param permission\Permission|string $name
	 *
	 * @return bool
	 */
	public function hasPermission($name) : bool{
		if($this->perm == null) return false;else return $this->perm->hasPermission($name);
	}

	/**
	 * @param Plugin $plugin
	 * @param string $name
	 * @param bool   $value
	 *
	 * @return permission\PermissionAttachment
	 */
	public function addAttachment(Plugin $plugin, $name = null, $value = null){
		if($this->perm == null) return false;
		return $this->perm->addAttachment($plugin, $name, $value);
	}


	/**
	 * @param PermissionAttachment $attachment
	 * @return bool
	 */
	public function removeAttachment(PermissionAttachment $attachment){
		if($this->perm == null){
			return false;
		}
		$this->perm->removeAttachment($attachment);
		return true;
	}

	public function recalculatePermissions(){
		$this->server->getPluginManager()->unsubscribeFromPermission(Server::BROADCAST_CHANNEL_USERS, $this);
		$this->server->getPluginManager()->unsubscribeFromPermission(Server::BROADCAST_CHANNEL_ADMINISTRATIVE, $this);

		if($this->perm === null){
			return;
		}

		$this->perm->recalculatePermissions();

		if($this->hasPermission(Server::BROADCAST_CHANNEL_USERS)){
			$this->server->getPluginManager()->subscribeToPermission(Server::BROADCAST_CHANNEL_USERS, $this);
		}
		if($this->hasPermission(Server::BROADCAST_CHANNEL_ADMINISTRATIVE)){
			$this->server->getPluginManager()->subscribeToPermission(Server::BROADCAST_CHANNEL_ADMINISTRATIVE, $this);
		}
	}

	/**
	 * @return permission\PermissionAttachmentInfo[]
	 */
	public function getEffectivePermissions(){
		return $this->perm->getEffectivePermissions();
	}


	/**
	 * @param SourceInterface $interface
	 * @param null            $clientID
	 * @param string          $ip
	 * @param integer         $port
	 */
	public function __construct(SourceInterface $interface, $clientID, $ip, $port){
		$this->interface = $interface;
		$this->windows = new \SplObjectStorage();
		$this->perm = new PermissibleBase($this);
		$this->namedtag = new CompoundTag();
		$this->server = Server::getInstance();
		$this->lastBreak = PHP_INT_MAX;
		$this->ip = $ip;
		$this->port = $port;
		$this->clientID = $clientID;
		$this->loaderId = Level::generateChunkLoaderId($this);
		$this->chunksPerTick = (int) $this->server->getProperty("chunk-sending.per-tick", 4);
		$this->spawnThreshold = (int) $this->server->getProperty("chunk-sending.spawn-threshold", 56);
		$this->spawnPosition = null;
		$this->gamemode = $this->server->getGamemode();
		$this->setLevel($this->server->getDefaultLevel());
		$this->viewDistance = $this->server->getViewDistance();
		$this->newPosition = new Vector3(0, 0, 0);
		$this->boundingBox = new AxisAlignedBB(0, 0, 0, 0, 0, 0);

		$this->uuid = null;
		$this->rawUUID = null;

		$this->creationTime = microtime(true);

		$this->exp = 0;
		$this->expLevel = 0;
		$this->food = 20;
		Entity::setHealth(20);
	}

	/**
	 * @param string $achievementId
	 */
	public function removeAchievement($achievementId){
		if($this->hasAchievement($achievementId)){
			$this->achievements[$achievementId] = false;
		}
	}

	/**
	 * @param string $achievementId
	 *
	 * @return bool
	 */
	public function hasAchievement($achievementId) : bool{
		if(!isset(Achievement::$list[$achievementId]) or !isset($this->achievements)){
			$this->achievements = [];

			return false;
		}

		return isset($this->achievements[$achievementId]) and $this->achievements[$achievementId] != false;
	}

	/**
	 * @return bool
	 */
	public function isConnected() : bool{
		return $this->connected === true;
	}

	/**
	 * Gets the "friendly" name to display of this player to use in the chat.
	 *
	 * @return string
	 */
	public function getDisplayName(){
		return $this->displayName;
	}

	/**
	 * @param string $name
	 */
	public function setDisplayName($name){
		$this->displayName = $name;
		if($this->spawned){
			$this->server->updatePlayerListData($this->getUniqueId(), $this->getId(), $this->getDisplayName(), $this->getSkinName(), $this->getSkinData());
		}
	}

	public function setSkin($str, $skinName){
		parent::setSkin($str, $skinName);
		if($this->spawned){
			$this->server->updatePlayerListData($this->getUniqueId(), $this->getId(), $this->getDisplayName(), $skinName, $str);
		}
	}

	/**
	 * Gets the player IP address
	 *
	 * @return string
	 */
	public function getAddress() : string{
		return $this->ip;
	}

	/**
	 * @return int
	 */
	public function getPort() : int{
		return $this->port;
	}

	public function getNextPosition(){
		return $this->newPosition !== null ? new Position($this->newPosition->x, $this->newPosition->y, $this->newPosition->z, $this->level) : $this->getPosition();
	}

	/**
	 * @return bool
	 */
	public function isSleeping() : bool{
		return $this->sleeping !== null;
	}

	/**
	 * @deprecated 旧内联反飞已移除, inAirTicks 不再递增, 本方法恒返回 0.
	 *             为保持公共 API 兼容而保留, 插件不应依赖其返回值.
	 *
	 * @return int
	 */
	public function getInAirTicks(){
		return $this->inAirTicks;
	}

	protected function switchLevel(Level $targetLevel){
		$oldLevel = $this->level;
		if(parent::switchLevel($targetLevel)){
			// 反作弊：切换世界进入豁免窗口
			if(($ac = $this->server->getAntiCheat()) !== null){
				$ac->onWorldChange($this);
			}

			foreach($this->usedChunks as $index => $d){
				Level::getXZ($index, $X, $Z);
				$this->unloadChunk($X, $Z, $oldLevel);
			}

			$this->usedChunks = [];
			$this->resetProtocol015WorldReadyState();
			$pk = new SetTimePacket();
			$pk->time = $this->level->getTime();
			$pk->started = $this->level->stopTime == false && !$this->server->isWorldDaylightCycleDisabled($this->level);
			$this->dataPacket($pk);

			$targetLevel->getWeather()->sendWeather($this);
			if($targetLevel->getDimension() != $oldLevel->getDimension()){
				$pk = new ChangeDimensionPacket();
				$pk->dimension = $targetLevel->getDimension();
				$this->dataPacket($pk);
				$this->shouldSendStatus = true;
			}

			if($this->spawned){
				$this->spawnToAll();
			}
		}
	}

	private function unloadChunk($x, $z, Level $level = null){
		$level = $level === null ? $this->level : $level;
		$index = Level::chunkHash($x, $z);
		if(isset($this->usedChunks[$index])){
			$chunk = $level->getLoadedChunk($x, $z);
			if($chunk !== null){
				foreach($chunk->getEntities() as $entity){
					if($entity !== $this){
						$entity->despawnFrom($this);
					}
				}
			}

			unset($this->usedChunks[$index]);
		}
		$level->unregisterChunkLoader($this, $x, $z);
		unset($this->loadQueue[$index]);
	}

	/** @internal Requeue a subscribed chunk whose send snapshot is no longer available. */
	public function retryChunkSend(Level $level, int $x, int $z){
		if($this->level === $level and isset($this->usedChunks[$index = Level::chunkHash($x, $z)])){
			$this->unloadChunk($x, $z, $level);
			$this->loadQueue[$index] = true;
		}
	}

	/**
	 * @return Position
	 */
	public function getSpawn() : Position{
		if($this->spawnPosition instanceof Position and $this->spawnPosition->getLevel() instanceof Level){
			return $this->spawnPosition;
		}else{
			$level = $this->server->getDefaultLevel();

			return $level->getSafeSpawn();
		}
	}

	public function sendChunk($x, $z, $payload, $ordering = FullChunkDataPacket::ORDER_COLUMNS){
		if($this->connected === false){
			return;
		}

		$this->usedChunks[Level::chunkHash($x, $z)] = true;
		$this->chunkLoadCount++;

		if($payload instanceof DataPacket){
			$this->dataPacket($payload);
		}else{
			$pk = new FullChunkDataPacket();
			$pk->chunkX = $x;
			$pk->chunkZ = $z;
			$pk->order = $ordering;
			$pk->data = $payload;
			$this->batchDataPacket($pk);
		}

		if($this->spawned){
			foreach($this->level->getChunkEntities($x, $z) as $entity){
				if($entity !== $this and !$entity->closed and $entity->isAlive()){
					$entity->trySpawnTo($this);
				}
			}
		}
	}

	protected function sendNextChunk(){
		if($this->connected === false or $this->closed){
			return;
		}

		Timings::$playerChunkSendTimer->startTiming();

		$count = 0;
		$failed = 0;
		foreach($this->loadQueue as $index => $distance){
			if($count >= $this->chunksPerTick or $failed >= max(8, $this->chunksPerTick)){
				break;
			}

			$X = null;
			$Z = null;
			Level::getXZ($index, $X, $Z);

			$level = $this->level;
			if($level->isChunkReadDeferred($X, $Z)){
				continue;
			}
			try{
				if($level->registerChunkLoader($this, $X, $Z, true) === false){
					++$failed;
					continue;
				}
				$this->usedChunks[$index] = false;
				$populated = $level->populateChunk($X, $Z);
			}catch(ChunkException $e){
				// The Level already logged the failed read. Leave this entry queued for retry.
				$level->unregisterChunkLoader($this, $X, $Z);
				unset($this->usedChunks[$index]);
				++$failed;
				continue;
			}
			++$count;
			if(!$populated){
				if($this->spawned and $this->teleportPosition === null){
					continue;
				}else{
					break;
				}
			}

			unset($this->loadQueue[$index]);
			$level->requestChunk($X, $Z, $this);
			if((count($this->loadQueue) == 0) and $this->shouldSendStatus){
				$this->shouldSendStatus = false;

				/*$pos = $this->shouldResPos;
				$pk = new RespawnPacket();
				$pk->x = $pos->x;
				$pk->y = $pos->y;
				$pk->z = $pos->z;
				$this->dataPacket($pk);*/

				$pk = new PlayStatusPacket();
				$pk->status = PlayStatusPacket::PLAYER_SPAWN;
				$this->dataPacket($pk);
			}
		}

		if($this->chunkLoadCount >= $this->spawnThreshold and $this->spawned === false and $this->teleportPosition === null){
			$this->doFirstSpawn();
		}

		Timings::$playerChunkSendTimer->stopTiming();
	}

	protected function doFirstSpawn(){
		if($this->closed or !$this->isOnline()){
			return;
		}
		$this->spawned = true;

		$this->sendSettings();
		$this->sendPotionEffects($this);
		$this->sendData($this);
		$this->sendProtocol015LeashStateReset();

		$pk = new SetTimePacket();
		$pk->time = $this->level->getTime();
		$pk->started = $this->level->stopTime == false && !$this->server->isWorldDaylightCycleDisabled($this->level);
		$this->dataPacket($pk);

		$pos = $this->level->getSafeSpawn($this);

		$this->server->getPluginManager()->callEvent($ev = new PlayerRespawnEvent($this, $pos));

		$pos = $ev->getRespawnPosition();
		if($pos->getY() < 127) $pos = $pos->add(0, 0.2, 0);

		$pk = new RespawnPacket();
		$pk->x = $pos->x;
		$pk->y = $pos->y;
		$pk->z = $pos->z;
		$this->dataPacket($pk);

		$pk = new PlayStatusPacket();
		$pk->status = PlayStatusPacket::PLAYER_SPAWN;
		$this->dataPacket($pk);

		$this->noDamageTicks = $this->server->spawnInvulnerabilityTicks;

		foreach($this->usedChunks as $index => $c){
			Level::getXZ($index, $chunkX, $chunkZ);
			foreach($this->level->getChunkEntities($chunkX, $chunkZ) as $entity){
				if($entity !== $this and !$entity->closed and $entity->isAlive()){
					$entity->trySpawnTo($this);
				}
			}
		}

		$this->teleport($pos);

		$this->server->getPluginManager()->callEvent($ev = new PlayerJoinEvent($this, new TranslationContainer(TextFormat::YELLOW . "%multiplayer.player.joined", [
			$this->getDisplayName()
		])));

		if(strlen(trim((string) ($msg = $ev->getJoinMessage()))) > 0){
			if($this->server->playerMsgType === Server:: PLAYER_MSG_TYPE_MESSAGE) $this->server->broadcastMessage($msg);
			elseif($this->server->playerMsgType === Server::PLAYER_MSG_TYPE_TIP) $this->server->broadcastTip(str_replace("@player", $this->getName(), $this->server->playerLoginMsg));
			elseif($this->server->playerMsgType === Server::PLAYER_MSG_TYPE_POPUP) $this->server->broadcastPopup(str_replace("@player", $this->getName(), $this->server->playerLoginMsg));
		}

		$this->setAllowFlight($this->gamemode == 3 || $this->gamemode == 1);

		$this->server->onPlayerLogin($this);
		$this->spawnToAll();
		if($this->delayedCreativeGamemode !== null){
			$this->server->getScheduler()->scheduleDelayedTask(new CallbackTask([$this, "applyDelayedCreativeGamemode"]), 20);
		}

		$this->level->getWeather()->sendWeather($this);
		if($this->server->expEnabled){
			//$this->checkExpLevel();
			$this->updateExperience();
		}
		$this->setHealth($this->getHealth());
		if($this->server->foodEnabled) $this->setFood($this->getFood());
		else $this->setFood(20);

		/*if($this->server->getUpdater()->hasUpdate() and $this->hasPermission(Server::BROADCAST_CHANNEL_ADMINISTRATIVE)){
			$this->server->getUpdater()->showPlayerUpdate($this);
		}*/

		if($this->getHealth() <= 0){
			$pk = new RespawnPacket();
			$pos = $this->getSpawn();
			$pk->x = $pos->x;
			$pk->y = $pos->y;
			$pk->z = $pos->z;
			$this->dataPacket($pk);
		}

		$this->inventory->sendContents($this);
		$this->inventory->sendArmorContents($this);
	}

	protected function orderChunks(){
		if($this->connected === false){
			return false;
		}

		Timings::$playerChunkOrderTimer->startTiming();

		$this->nextChunkOrderRun = 200;

		$viewDistance = $this->server->getMemoryManager()->getViewDistance($this->viewDistance);

		$newOrder = [];
		$lastChunk = $this->usedChunks;

		$centerX = (int) $this->x >> 4;
		$centerZ = (int) $this->z >> 4;

		$layer = 1;
		$leg = 0;
		$x = 0;
		$z = 0;

		for($i = 0; $i < $viewDistance; ++$i){

			$chunkX = $x + $centerX;
			$chunkZ = $z + $centerZ;

			if(!isset($this->usedChunks[$index = Level::chunkHash($chunkX, $chunkZ)]) or $this->usedChunks[$index] === false){
				$newOrder[$index] = true;
			}
			unset($lastChunk[$index]);

			switch($leg){
				case 0:
					++$x;
					if($x === $layer){
						++$leg;
					}
					break;
				case 1:
					++$z;
					if($z === $layer){
						++$leg;
					}
					break;
				case 2:
					--$x;
					if(-$x === $layer){
						++$leg;
					}
					break;
				case 3:
					--$z;
					if(-$z === $layer){
						$leg = 0;
						++$layer;
					}
					break;
			}
		}

		foreach($lastChunk as $index => $bool){
			Level::getXZ($index, $X, $Z);
			$this->unloadChunk($X, $Z);
		}

		$this->loadQueue = $newOrder;


		Timings::$playerChunkOrderTimer->stopTiming();

		return true;
	}

	/**
	 * Batch a Data packet into the channel list to send at the end of the tick
	 *
	 * @param DataPacket $packet
	 *
	 * @return bool
	 */
	public function batchDataPacket($packet){
		if($this->connected === false or $this->hasTransferred){
			return false;
		}

		if($this->remapComplexPacketForProtocol($packet, function($mappedPacket){
			$this->batchDataPacket($mappedPacket);
		})){
			return true;
		}

		$packet = DataPacketManager::parsePacket($this, $packet);
		if($packet === null){
			return false;
		}
		if($packet instanceof DataPacket){
			$packet = $this->prepareProtocol013OutgoingPacket($packet);
		}

		if($this->shouldDeferV84Packet($packet)){
			return $this->deferV84Packet($packet);
		}

		$timings = Timings::getSendDataPacketTimings($packet);
		$timings->startTiming();
		$this->server->getPluginManager()->callEvent($ev = new DataPacketSendEvent($this, $packet));
		if($ev->isCancelled()){
			$timings->stopTiming();
			return false;
		}

		if(!isset($this->batchedPackets)){
			$this->batchedPackets = [];
		}

		$this->batchedPackets[] = clone $packet;
		$timings->stopTiming();
		return true;
	}

	/**
	 * Sends an ordered DataPacket to the send buffer
	 *
	 * @param DataPacket $packet
	 * @param bool       $needACK
	 *
	 * @return int|bool
	 */
	public function dataPacket($packet, $needACK = false){
		if(!$this->connected or $this->hasTransferred){
			return false;
		}

		if($this->remapComplexPacketForProtocol($packet, function($mappedPacket) use ($needACK){
			$this->dataPacket($mappedPacket, $needACK);
		})){
			return true;
		}

		// 按玩家协议版本转换出站包(0.11→v11, 0.12/0.13→核心包带钩子, 0.14+不变)
		$packet = DataPacketManager::parsePacket($this, $packet);
		if($packet === null){
			return false;
		}
		if($packet instanceof DataPacket){
			$packet = $this->prepareProtocol013OutgoingPacket($packet);
		}

		if($this->shouldDeferV84Packet($packet)){
			return $this->deferV84Packet($packet);
		}

		$timings = Timings::getSendDataPacketTimings($packet);
		$timings->startTiming();

		$this->server->getPluginManager()->callEvent($ev = new DataPacketSendEvent($this, $packet));
		if($ev->isCancelled()){
			$timings->stopTiming();
			return false;
		}

		$identifier = $this->interface->putPacket($this, $packet, $needACK, false);

		if($needACK and $identifier !== null){
			$this->needACK[$identifier] = false;

			$timings->stopTiming();
			return $identifier;
		}

		$timings->stopTiming();
		return true;
	}

	/**
	 * @param DataPacket $packet
	 * @param bool       $needACK
	 *
	 * @return bool|int
	 */
	public function directDataPacket($packet, $needACK = false){
		if($this->connected === false or $this->hasTransferred){
			return false;
		}

		if($this->remapComplexPacketForProtocol($packet, function($mappedPacket) use ($needACK){
			$this->directDataPacket($mappedPacket, $needACK);
		})){
			return true;
		}

		$packet = DataPacketManager::parsePacket($this, $packet);
		if($packet === null){
			return false;
		}
		if($packet instanceof DataPacket){
			$packet = $this->prepareProtocol013OutgoingPacket($packet);
		}

		if($this->shouldDeferV84Packet($packet)){
			return $this->deferV84Packet($packet);
		}

		$timings = Timings::getSendDataPacketTimings($packet);
		$timings->startTiming();
		$this->server->getPluginManager()->callEvent($ev = new DataPacketSendEvent($this, $packet));
		if($ev->isCancelled()){
			$timings->stopTiming();
			return false;
		}

		$identifier = $this->interface->putPacket($this, $packet, $needACK, true);

		if($needACK and $identifier !== null){
			$this->needACK[$identifier] = false;

			$timings->stopTiming();
			return $identifier;
		}

		$timings->stopTiming();
		return true;
	}

	/**
	 * @param Vector3 $pos
	 *
	 * @return boolean
	 */
	public function sleepOn(Vector3 $pos){
		if(!$this->isOnline()){
			return false;
		}

		foreach($this->level->getNearbyEntities($this->boundingBox->grow(2, 1, 2), $this) as $p){
			if($p instanceof Player){
				if($p->sleeping !== null and $pos->distance($p->sleeping) <= 0.1){
					return false;
				}
			}
		}

		$this->server->getPluginManager()->callEvent($ev = new PlayerBedEnterEvent($this, $this->level->getBlock($pos)));
		if($ev->isCancelled()){
			return false;
		}

		$this->sleeping = clone $pos;
		$this->teleport(new Position($pos->x + 0.5, $pos->y - 1, $pos->z + 0.5, $this->level));

		$this->setDataProperty(self::DATA_PLAYER_BED_POSITION, self::DATA_TYPE_POS, [$pos->x, $pos->y, $pos->z]);
		$this->setDataFlag(self::DATA_PLAYER_FLAGS, self::DATA_PLAYER_FLAG_SLEEP, true);

		$this->setSpawn($pos);

		$this->level->sleepTicks = 60;


		return true;
	}

	/**
	 * Sets the spawnpoint of the player (and the compass direction) to a Vector3, or set it on another world with a
	 * Position object
	 *
	 * @param Vector3|Position $pos
	 */
	public function setSpawn(Vector3 $pos){
		if(!($pos instanceof Position)){
			$level = $this->level;
		}else{
			$level = $pos->getLevel();
		}
		$this->spawnPosition = new Position($pos->x, $pos->y, $pos->z, $level);
		$pk = new SetSpawnPositionPacket();
		$pk->x = (int) $this->spawnPosition->x;
		$pk->y = (int) $this->spawnPosition->y;
		$pk->z = (int) $this->spawnPosition->z;
		$this->dataPacket($pk);
	}

	public function stopSleep(){
		if($this->sleeping instanceof Vector3){
			$this->server->getPluginManager()->callEvent($ev = new PlayerBedLeaveEvent($this, $this->level->getBlock($this->sleeping)));

			$this->sleeping = null;
			$this->setDataProperty(self::DATA_PLAYER_BED_POSITION, self::DATA_TYPE_POS, [0, 0, 0]);
			$this->setDataFlag(self::DATA_PLAYER_FLAGS, self::DATA_PLAYER_FLAG_SLEEP, false);


			$this->level->sleepTicks = 0;

			$pk = new AnimatePacket();
			$pk->eid = 0;
			$pk->action = 3; //Wake up
			$this->dataPacket($pk);
		}

	}

	/**
	 * @param string $achievementId
	 *
	 * @return bool
	 */
	public function awardAchievement($achievementId){
		if(isset(Achievement::$list[$achievementId]) and !$this->hasAchievement($achievementId)){
			foreach(Achievement::$list[$achievementId]["requires"] as $requerimentId){
				if(!$this->hasAchievement($requerimentId)){
					return false;
				}
			}
			$this->server->getPluginManager()->callEvent($ev = new PlayerAchievementAwardedEvent($this, $achievementId));
			if(!$ev->isCancelled()){
				$this->achievements[$achievementId] = true;
				Achievement::broadcast($this, $achievementId);

				return true;
			}else{
				return false;
			}
		}

		return false;
	}

	/**
	 * @return int
	 */
	public function getGamemode() : int{
		return $this->gamemode;
	}

	/**
	 * Sets the gamemode, and if needed, kicks the Player.
	 *
	 * @param int $gm
	 *
	 * @return bool
	 */
	public function setGamemode(int $gm){
		if($gm < 0 or $gm > 3 or $this->gamemode === $gm){
			return false;
		}

		$this->server->getPluginManager()->callEvent($ev = new PlayerGameModeChangeEvent($this, $gm));
		if($ev->isCancelled()){
			return false;
		}

		if($this->server->autoClearInv) $this->inventory->clearAll();

		$this->gamemode = $gm;

		$this->allowFlight = $this->isCreative();

		if($this->isSpectator()){
			$this->despawnFromAll();
		}else{
			$this->spawnToAll();
		}

		$this->namedtag->playerGameType = new IntTag("playerGameType", $this->gamemode);

		/*$spawnPosition = $this->getSpawn();

		$pk = new StartGamePacket();
		$pk->seed = -1;
		$pk->x = $this->x;
		$pk->y = $this->y;
		$pk->z = $this->z;
		$pk->spawnX = (int)$spawnPosition->x;
		$pk->spawnY = (int)$spawnPosition->y;
		$pk->spawnZ = (int)$spawnPosition->z;
		$pk->generator = 1; //0 old, 1 infinite, 2 flat
		$pk->gamemode = $this->gamemode & 0x01;
		$pk->eid = 0;*/
		if($this->isLegacyPre014Player()){
			// 0.11~0.13 没有 SetPlayerGameTypePacket，按旧 PMMP 方式重发 StartGamePacket 切换模式
			$spawnPosition = $this->getSpawn();
			$pk = new StartGamePacket();
			$pk->seed = -1;
			$pk->dimension = $this->level->getDimension();
			$pk->x = $this->x;
			$pk->y = $this->y;
			$pk->z = $this->z;
			$pk->spawnX = (int) $spawnPosition->x;
			$pk->spawnY = (int) $spawnPosition->y;
			$pk->spawnZ = (int) $spawnPosition->z;
			$pk->generator = 1;
			$pk->gamemode = $this->gamemode & 0x01;
			$pk->eid = 0;
			$this->dataPacket($pk);
		}else{
			$pk = new SetPlayerGameTypePacket();
			$pk->gamemode = $this->gamemode & 0x01;
			$this->dataPacket($pk);
		}
		$this->sendSettings();

		if($this->gamemode === Player::SPECTATOR){
			$pk = new ContainerSetContentPacket();
			$pk->windowid = ContainerSetContentPacket::SPECIAL_CREATIVE;
			$this->dataPacket($pk);
		}else{
			$pk = new ContainerSetContentPacket();
			$pk->windowid = ContainerSetContentPacket::SPECIAL_CREATIVE;
			$pk->slots = $this->getCreativeInventoryItemsForProtocol((int) $this->protocol);
			$this->dataPacket($pk);
		}

		$this->inventory->sendContents($this);
		$this->inventory->sendContents($this->getViewers());
		$this->inventory->sendHeldItem($this->hasSpawned);
		return true;
	}

	/**
	 * Sends all the option flags
	 */
	public function sendSettings(){
		/*
		 bit mask | flag name
		0x00000001 world_inmutable
		0x00000002 no_pvp
		0x00000004 no_pvm
		0x00000008 no_mvp
		0x00000010 static_time
		0x00000020 nametags_visible
		0x00000040 auto_jump
		0x00000080 allow_fly
		0x00000100 noclip
		0x00000200 ?
		0x00000400 ?
		0x00000800 ?
		0x00001000 ?
		0x00002000 ?
		0x00004000 ?
		0x00008000 ?
		0x00010000 ?
		0x00020000 ?
		0x00040000 ?
		0x00080000 ?
		0x00100000 ?
		0x00200000 ?
		0x00400000 ?
		0x00800000 ?
		0x01000000 ?
		0x02000000 ?
		0x04000000 ?
		0x08000000 ?
		0x10000000 ?
		0x20000000 ?
		0x40000000 ?
		0x80000000 ?
		*/
		$flags = 0;
		if($this->isAdventure()){
			$flags |= 0x01; //Do not allow placing/breaking blocks, adventure mode
		}

		/*if($nametags !== false){
			$flags |= 0x20; //Show Nametags
		}*/

		if($this->autoJump){
			$flags |= 0x40;
		}

		if($this->allowFlight){
			$flags |= 0x80;
		}

		if($this->isSpectator()){
			$flags |= 0x100;
		}

		$pk = new AdventureSettingsPacket();
		$pk->flags = $flags;
		$pk->userPermission = 2;
		$pk->globalPermission = 2;
		$this->dataPacket($pk);
	}

	public function isSurvival() : bool{
		return ($this->gamemode & 0x01) === 0;
	}

	public function isCreative() : bool{
		return ($this->gamemode & 0x01) > 0;
	}

	public function isSpectator() : bool{
		return $this->gamemode === 3;
	}

	public function isAdventure() : bool{
		return ($this->gamemode & 0x02) > 0;
	}

	public function getDrops() : array{
		if(!$this->isCreative()){
			return parent::getDrops();
		}

		return [];
	}

	/**
	 * @deprecated
	 * @param $entityId
	 * @param $x
	 * @param $y
	 * @param $z
	 */
	public function addEntityMotion($entityId, $x, $y, $z){

	}

	/**
	 * @deprecated
	 * @param      $entityId
	 * @param      $x
	 * @param      $y
	 * @param      $z
	 * @param      $yaw
	 * @param      $pitch
	 * @param null $headYaw
	 */
	public function addEntityMovement($entityId, $x, $y, $z, $yaw, $pitch, $headYaw = null){

	}

	public function setDataProperty($id, $type, $value){
		if(parent::setDataProperty($id, $type, $value)){
			$this->sendData($this, [$id => $this->dataProperties[$id]]);
			return true;
		}

		return false;
	}

	protected function checkGroundState($movX, $movY, $movZ, $dx, $dy, $dz){
		if(!$this->onGround or $movY != 0){
			$bb = clone $this->boundingBox;
			$bb->maxY = $bb->minY + 0.5;
			$bb->minY -= 1;
			if(count($this->level->getCollisionBlocks($bb, true)) > 0){
				$this->onGround = true;
			}else{
				$this->onGround = false;
			}
		}
		$this->isCollided = $this->onGround;
	}

	protected function checkBlockCollision(){
		foreach($blocksaround = $this->getBlocksAround() as $block){
			$block->onEntityCollide($this);
			if($this->getServer()->redstoneEnabled){
				if($block instanceof PressurePlate){
					$this->activatedPressurePlates[Level::blockHash($block->x, $block->y, $block->z)] = $block;
				}
			}
		}

		if($this->getServer()->redstoneEnabled){
			/** @var \pocketmine\block\PressurePlate $block * */
			foreach($this->activatedPressurePlates as $key => $block){
				if(!isset($blocksaround[$key])) $block->checkActivation();
			}
		}
	}

	protected function checkNearEntities($tickDiff){
		foreach($this->level->getNearbyEntities($this->boundingBox->grow(0.5, 0.5, 0.5), $this) as $entity){
			$entity->scheduleUpdate();

			if(!$entity->isAlive()){
				continue;
			}

			if($entity instanceof Arrow and $entity->hadCollision){
				$item = Item::get(Item::ARROW, 0, 1);
				if(!$this->isCreative() && !InventoryDelivery::supports($this->inventory)){
					continue;
				}

				$this->server->getPluginManager()->callEvent($ev = new InventoryPickupArrowEvent($this->inventory, $entity));
				if($ev->isCancelled()){
					continue;
				}
				
				if(!$this->isCreative()){
					InventoryDelivery::pickup($this->inventory, $item, function(Item $leftover){
						$this->level->dropItem($this->add(0, 1, 0), $leftover);
					}, function() use ($entity){
						$this->sendTakeItemEntity($entity);
						$entity->kill();
					});
				}else{
					$this->sendTakeItemEntity($entity);
					$entity->kill();
				}
			}elseif($entity instanceof DroppedItem){
				if($entity->getPickupDelay() <= 0){
					$item = $entity->getItem();

					if($item instanceof Item){
						if(!InventoryDelivery::supports($this->inventory)){
							continue;
						}

						$this->server->getPluginManager()->callEvent($ev = new InventoryPickupItemEvent($this->inventory, $entity));
						if($ev->isCancelled()){
							continue;
						}

						switch($item->getId()){
							case Item::WOOD:
								$this->awardAchievement("mineWood");
								break;
							case Item::DIAMOND:
								$this->awardAchievement("diamond");
								break;
						}

						InventoryDelivery::pickup($this->inventory, $item, function(Item $leftover){
							$this->level->dropItem($this->add(0, 1, 0), $leftover);
						}, function() use ($entity){
							$this->sendTakeItemEntity($entity);
							$entity->kill();
						});
					}
				}
			}
		}
	}

	private function sendTakeItemEntity(Entity $entity){
		$pk = new TakeItemEntityPacket();
		$pk->eid = $this->getId();
		$pk->target = $entity->getId();
		Server::broadcastPacket($entity->getViewers(), $pk);

		$pk = new TakeItemEntityPacket();
		$pk->eid = 0;
		$pk->target = $entity->getId();
		$this->dataPacket($pk);
	}

	protected function processMovement($tickDiff){
		if(!$this->isAlive() or !$this->spawned or $this->newPosition === null or $this->teleportPosition !== null){
			$this->setMoving(false);
			return;
		}

		$newPos = $this->newPosition;
		$distanceSquared = $newPos->distanceSquared($this);

		$revert = false;

		if($this->server->checkMovement){
			if(($distanceSquared / ($tickDiff ** 2)) > 200){
				$revert = true;
			}else{
				if($this->chunk === null or !$this->chunk->isGenerated()){
					$chunk = $this->level->getChunk((int) $newPos->x >> 4, (int) $newPos->z >> 4, false);
					if($chunk === null or !$chunk->isGenerated()){
						$revert = true;
						$this->nextChunkOrderRun = 0;
					}else{
						if($this->chunk !== null){
							$this->chunk->removeEntity($this);
						}
						$this->chunk = $chunk;
					}
				}
			}
		}else{
			if($this->chunk === null or !$this->chunk->isGenerated()){
				$chunk = $this->level->getChunk((int) $newPos->x >> 4, (int) $newPos->z >> 4, false);
				if($chunk === null or !$chunk->isGenerated()){
					$revert = true;
					$this->nextChunkOrderRun = 0;
				}else{
					if($this->chunk !== null){
						$this->chunk->removeEntity($this);
					}
					$this->chunk = $chunk;
				}
			}
		}

		if(!$revert and $distanceSquared != 0){
			$dx = $newPos->x - $this->x;
			$dy = $newPos->y - $this->y;
			$dz = $newPos->z - $this->z;

			$this->applyProtocol011AutoSprint();

			$this->move($dx, $dy, $dz);

			$diffX = $this->x - $newPos->x;
			$diffY = $this->y - $newPos->y;
			$diffZ = $this->z - $newPos->z;

			$yS = 0.5 + $this->ySize;
			if($diffY >= -$yS or $diffY <= $yS){
				$diffY = 0;
			}

			$diff = ($diffX ** 2 + $diffY ** 2 + $diffZ ** 2) / ($tickDiff ** 2);

			/*if($this->isSurvival()){
				if(!$revert and !$this->isSleeping()){
					if($diff > 0.0625){
						$revert = true;
						$this->server->getLogger()->warning($this->getServer()->getLanguage()->translateString("pocketmine.player.invalidMove", [$this->getName()]));
					}
				}
			}

			if($diff > 0){
				$this->x = $newPos->x;
				$this->y = $newPos->y;
				$this->z = $newPos->z;
				$radius = $this->width / 2;
				$this->boundingBox->setBounds($this->x - $radius, $this->y, $this->z - $radius, $this->x + $radius, $this->y + $this->height, $this->z + $radius);
			}*/
		}

		$from = new Location($this->lastX, $this->lastY, $this->lastZ, $this->lastYaw, $this->lastPitch, $this->level);
		$to = $this->getLocation();

		$delta = pow($this->lastX - $to->x, 2) + pow($this->lastY - $to->y, 2) + pow($this->lastZ - $to->z, 2);
		$deltaAngle = abs($this->lastYaw - $to->yaw) + abs($this->lastPitch - $to->pitch);

		if(!$revert and ($delta > (1 / 16) or $deltaAngle > 10)){

			$isFirst = ($this->lastX === null or $this->lastY === null or $this->lastZ === null);

			$this->lastX = $to->x;
			$this->lastY = $to->y;
			$this->lastZ = $to->z;

			$this->lastYaw = $to->yaw;
			$this->lastPitch = $to->pitch;

			if(!$isFirst){
				$ev = new PlayerMoveEvent($this, $from, $to);
				$this->setMoving(true);

				$this->server->getPluginManager()->callEvent($ev);

				// 反作弊移动检测
				if(!$ev->isCancelled() and $this->server->getAntiCheat()->isEnabled()){
					$this->server->getAntiCheat()->onPlayerMove($this, $from, $to);
				}

				if($this->closed){
					return;
				}

				if(!($revert = $ev->isCancelled())){ //Yes, this is intended
					//$teleported = false;
					if(NetherPortalHelper::isEnabled($this->getLevel())){
						if($this->isInsideOfPortal()){
							if($this->portalTime == 0){
								$this->portalTime = $this->server->getTick();
							}
						}else{
							$this->portalTime = 0;
						}
					}

					if($this->server->redstoneEnabled) $this->getLevel()->updateAround($ev->getTo()->round());//原注释

					//	if(!$teleported){
					if($to->distanceSquared($ev->getTo()) > 0.01){ //If plugins modify the destination
						$this->teleport($ev->getTo());
					}else{
						$this->level->addEntityMovement((int) $this->x >> 4, (int) $this->z >> 4, $this->getId(), $this->x, $this->y + $this->getEyeHeight(), $this->z, $this->yaw, $this->pitch, $this->yaw);
					}

					if($this->fishingHook instanceof FishingHook){
						if($this->distance($this->fishingHook) > 33 or $this->inventory->getItemInHand()->getId() !== Item::FISHING_ROD){
							$this->setFishingHook();
						}
					}
					//	}
					//原注释
					if($this->server->expEnabled){
						//* @var \pocketmine\entity\ExperienceOrb $e *
						foreach($this->level->getNearbyExperienceOrb(new AxisAlignedBB($this->x - 1, $this->y - 1, $this->z - 1, $this->x + 1, $this->y + 2, $this->z + 1)) as $e){
							if($e->getExperience() > 0){
								$e->close();
								$this->addExperience($e->getExperience());
							}
						}
					}//原注释
				}
			}

			$this->speed = $from->subtract($to);
		}elseif($distanceSquared == 0){
			$this->speed = new Vector3(0, 0, 0);
			$this->setMoving(false);
		}

		//BUG-015: 拾取检测(掉落物/箭)不要求玩家有位移, 即使 distanceSquared == 0
		//也会执行. 但仍依赖客户端上报 MOVE_PLAYER 包触发 processMovement:
		//processMovement 开头在 newPosition === null 时早退, 完全不发移动包的
		//客户端不会进入此处; 静止但持续上报位置的客户端(正常客户端如此)可以拾取.
		if(!$this->isSpectator()){
			$this->checkNearEntities($tickDiff);
		}

		if($revert && !$this->isSpectator()){

			$this->lastX = $from->x;
			$this->lastY = $from->y;
			$this->lastZ = $from->z;

			$this->lastYaw = $from->yaw;
			$this->lastPitch = $from->pitch;

			$this->sendPosition($from, $from->yaw, $from->pitch, 1);
			$this->forceMovement = new Vector3($from->x, $from->y, $from->z);
		}else{
			$this->forceMovement = null;
			if($distanceSquared != 0 and $this->nextChunkOrderRun > 20){
				$this->nextChunkOrderRun = 20;
			}
		}

		$this->newPosition = null;
	}

	public function setMotion(Vector3 $mot){
		if(parent::setMotion($mot)){
			if($this->chunk !== null){
				$this->level->addEntityMotion($this->chunk->getX(), $this->chunk->getZ(), $this->getId(), $this->motionX, $this->motionY, $this->motionZ);
				$pk = new SetEntityMotionPacket();
				$pk->entities[] = [0, $mot->x, $mot->y, $mot->z];
				$this->dataPacket($pk);
			}

			if($this->motionY > 0){
				$this->startAirTicks = (-(log($this->gravity / ($this->gravity + $this->drag * $this->motionY))) / $this->drag) * 2 + 5;
			}

			return true;
		}
		return false;
	}


	protected function updateMovement(){

	}

	public $foodTick = 0;

	public $starvationTick = 0;

	public $foodUsageTime = 0;

	protected $moving = false;

	public function setMoving($moving){
		$this->moving = $moving;
	}

	public function isMoving() : bool{
		return $this->moving;
	}

	public function sendAttributes(){
		$entries = $this->attributeMap->needSend();
		if(count($entries) > 0){
			$pk = new UpdateAttributesPacket();
			$pk->entityId = 0;
			$pk->entries = $entries;
			$this->dataPacket($pk);
			foreach($entries as $entry){
				$entry->markSynchronized();
			}
		}
	}

	public function onUpdate($currentTick){
		if(!$this->loggedIn){
			return false;
		}

		$tickDiff = $currentTick - $this->lastUpdate;

		if($tickDiff <= 0){
			return true;
		}

		$this->messageCounter = 2;

		$this->lastUpdate = $currentTick;

		$this->sendAttributes();

		if(!$this->isAlive() and $this->spawned){
			++$this->deadTicks;
			if($this->deadTicks >= 10){
				$this->despawnFromAll();
			}
			return true;
		}

		$this->timings->startTiming();

		if($this->spawned){
			//A5: 下界传送走 NetherPortalHelper, 由它完成维度解析、坐标缩放与目标传送门搜索.
			//目标世界缺失时 helper 只记录一次告警并返回 null, 这里直接 no-op.
			if(NetherPortalHelper::isEnabled($this->getLevel())){
				if(($this->isCreative() or $this->isSurvival() and $this->server->getTick() - $this->portalTime >= $this->server->portalCooldownTicks) and $this->portalTime > 0){
					$targetLevel = NetherPortalHelper::getDestinationLevel($this->getLevel());
					$target = $targetLevel instanceof Level ? NetherPortalHelper::convertPosBetweenNetherAndOverworld($this->getPosition(), $targetLevel) : null;
					if($target instanceof Position){
						$this->fromPos = null;
						$this->portalTime = 0;
						$this->teleport($this->shouldResPos = $target);
					}
					//目标世界不存在时不重置 portalTime, 否则玩家要重新站满冷却才会再次尝试
				}
			}
			$this->processMovement($tickDiff);

			if(!$this->isSpectator()) $this->entityBaseTick($tickDiff);

			if($this->isOnFire() or $this->lastUpdate % 10 == 0){
				if($this->isCreative() and !$this->isInsideOfFire()){
					$this->extinguish();
				}elseif($this->getLevel()->getWeather()->isRainy()){
					if($this->getLevel()->canBlockSeeSky($this)){
						$this->extinguish();
					}
				}
			}

			if($this->server->foodEnabled){
				if($this->starvationTick >= $this->server->starvationInterval){
					$ev = new EntityDamageEvent($this, EntityDamageEvent::CAUSE_STARVATION, 1);
					if($this->getHealth() > $this->server->hungerHealth) $this->attack(1, $ev);
					$this->starvationTick = 0;
				}
				if($this->getFood() <= 0){
					$this->starvationTick++;
				}

				if($this->isMoving() && $this->isSurvival()){
					if($this->isSprinting()){
						$this->foodUsageTime += $this->server->foodUsageSprint;
					}else{
						$this->foodUsageTime += $this->server->foodUsageWalk;
					}
				}

				if($this->foodUsageTime >= 200000 && $this->foodEnabled){
					$this->foodUsageTime -= 200000;
					$this->subtractFood(1);
				}

				if((($currentTick % $this->server->regenerationInterval) == 0) and $this->getHealth() < $this->getMaxHealth() && $this->getFood() >= $this->server->regenerationFoodThreshold && $this->foodEnabled && !$this->server->isWorldHungerHealthRegenerationDisabled($this->getLevel())){
					$ev = new EntityRegainHealthEvent($this, 1, EntityRegainHealthEvent::CAUSE_EATING);
					$this->heal(1, $ev);
				}

				if($this->foodTick >= $this->server->hungerTimer){
					if($this->foodEnabled){
						if($this->foodDepletion >= 2){
							$this->subtractFood(1);
							$this->foodDepletion = 0;
						}else{
							$this->foodDepletion++;
						}
					}
					$this->foodTick = 0;
				}
				if($this->getHealth() < $this->getMaxHealth()){
					$this->foodTick++;
				}
			}
		}

		$this->checkTeleportPosition();

		$this->timings->stopTiming();

		return true;
	}

	public function eatFoodInHand(){
		if(!$this->spawned){
			return;
		}

		$items = [ //TODO: move this to item classes
			Item::APPLE => 4,
			Item::MUSHROOM_STEW => 6,
			Item::RABBIT_STEW => 10,
			Item::BEETROOT_SOUP => 5,
			Item::BREAD => 5,
			Item::RAW_PORKCHOP => 2,
			Item::COOKED_PORKCHOP => 8,
			Item::RAW_BEEF => 3,
			Item::STEAK => 8,
			Item::COOKED_CHICKEN => 6,
			Item::RAW_CHICKEN => 2,
			Item::MELON_SLICE => 2,
			Item::GOLDEN_APPLE => 4,
			Item::ENCHANTED_GOLDEN_APPLE => 4,
			Item::PUMPKIN_PIE => 8,
			Item::CARROT => 3,
			Item::POTATO => 1,
			Item::POISONOUS_POTATO => 1,
			Item::BAKED_POTATO => 5,
			Item::COOKIE => 2,
			Item::COOKED_FISH => [
				0 => 5,
				1 => 6
			],
			Item::RAW_FISH => [
				0 => 2,
				1 => 2,
				2 => 1,
				3 => 1
			],
			Item::POTION => 0,
			Item::ROTTEN_FLESH => 4,
			Item::PUFFER_FISH => 2,
			Item::SPIDER_EYE => 2
			
		];

		$slot = $this->inventory->getItemInHand();
		if(isset($items[$slot->getId()]) and $this->isAlive()){
			if($this->getFood() <= 20 and isset($items[$slot->getId()])){
				//SEC-014: 服务端按包频率强制进食限速，防快吃（不依赖客户端动画包）
				$now = microtime(true);
				if($this->lastEat !== null and ($now - $this->lastEat) < self::EAT_MIN_INTERVAL and $this->server->antiFastEat){
					$this->inventory->sendContents($this);
					return;
				}
				$this->lastEat = $now;

				$this->server->getPluginManager()->callEvent($ev = new PlayerItemConsumeEvent($this, $slot));
				if($ev->isCancelled()){
					$this->inventory->sendContents($this);
					return;
				}

				if($slot instanceof FoodSource){
					$this->server->getPluginManager()->callEvent($ev = new EntityEatItemEvent($this, $slot));
					if($ev->isCancelled()){
						$this->inventory->sendContents($this);
						return;
					}
				}

				$pk = new EntityEventPacket();
				$pk->eid = $this->getId();
				$pk->event = EntityEventPacket::USE_ITEM;
				$this->dataPacket($pk);
				Server::broadcastPacket($this->getViewers(), $pk);

				$amount = $items[$slot->getId()];
				if(is_array($amount)){
					$amount = isset($amount[$slot->getDamage()]) ? $amount[$slot->getDamage()] : 0;
				}
				if($this->getFood() + $amount >= 20){
					$this->setFood(20);
				}else{
					$this->setFood($this->getFood() + $amount);
				}

				if($this->isSurvival()){
					--$slot->count;
					$this->inventory->setItemInHand($slot);
					// 碗返还随消耗一起走生存分支：创造模式不扣食物也不返还碗（防白得碗）
					if($slot->getId() === Item::MUSHROOM_STEW or $slot->getId() === Item::BEETROOT_SOUP){
						$this->inventory->addItem(Item::get(Item::BOWL, 0, 1));
					}
				}
				if($slot->getId() === Item::PUFFER_FISH){
					$this->addEffect(Effect::getEffect(Effect::POISON)->setDuration(80 * 2));
					$this->addEffect(Effect::getEffect(Effect::NAUSEA)->setAmplifier(1)->setDuration(15 * 20));
				}elseif($slot->getId() === Item::SPIDER_EYE){
					$this->addEffect(Effect::getEffect(Effect::POISON)->setDuration(80 * 2));
				}elseif($slot->getId() === Item::POISONOUS_POTATO){
					$this->addEffect(Effect::getEffect(Effect::POISON)->setDuration(80 * 2));
				}elseif($slot->getId() === Item::ROTTEN_FLESH){
					if(mt_rand(0, 100) < 80){
						$this->addEffect(Effect::getEffect(Effect::HUNGER)->setAmplifier(0)->setDuration(30 * 20));
					}
				}elseif($slot->getId() === Item::RAW_FISH and $slot->getDamage() === 3){ //Pufferfish
					$this->addEffect(Effect::getEffect(Effect::HUNGER)->setAmplifier(2)->setDuration(15 * 20));
					$this->addEffect(Effect::getEffect(Effect::NAUSEA)->setAmplifier(1)->setDuration(15 * 20));
					$this->addEffect(Effect::getEffect(Effect::POISON)->setAmplifier(3)->setDuration(60 * 20));
				}elseif($slot->getId() === Item::ENCHANTED_GOLDEN_APPLE){
					$this->setFood($this->getFood() + 4);
					$this->addEffect(Effect::getEffect(Effect::HEALTH_BOOST)->setAmplifier(0)->setDuration(2 * 60 * 20));
					$this->addEffect(Effect::getEffect(Effect::REGENERATION)->setAmplifier(4)->setDuration(30 * 20));
					$this->addEffect(Effect::getEffect(Effect::FIRE_RESISTANCE)->setAmplifier(0)->setDuration(5 * 60 * 20));
					$this->addEffect(Effect::getEffect(Effect::DAMAGE_RESISTANCE)->setAmplifier(0)->setDuration(5 * 60 * 20));
					$this->addEffect(Effect::getEffect(Effect::ABSORPTION)->setDuration(2 * 60 * 20));
				}elseif($slot->getId() === Item::GOLDEN_APPLE){
					$this->setFood($this->getFood() + 4);
					$this->addEffect(Effect::getEffect(Effect::HEALTH_BOOST)->setAmplifier(0)->setDuration(2 * 60 * 20));
					$this->addEffect(Effect::getEffect(Effect::REGENERATION)->setAmplifier(1)->setDuration(5 * 20));
				}elseif($slot->getId() == Item::POTION){
					$this->inventory->addItem(Item::get(Item::GLASS_BOTTLE, 0, 1));
					switch($slot->getDamage()){
						case Potion::NIGHT_VISION:
							$this->addEffect(Effect::getEffect(Effect::NIGHT_VISION)->setAmplifier(0)->setDuration(3 * 60 * 20));
							break;
						case Potion::NIGHT_VISION_T:
							$this->addEffect(Effect::getEffect(Effect::NIGHT_VISION)->setAmplifier(0)->setDuration(8 * 60 * 20));
							break;
						case Potion::INVISIBILITY:
							$this->addEffect(Effect::getEffect(Effect::INVISIBILITY)->setAmplifier(0)->setDuration(3 * 60 * 20));
							break;
						case Potion::INVISIBILITY_T:
							$this->addEffect(Effect::getEffect(Effect::INVISIBILITY)->setAmplifier(0)->setDuration(8 * 60 * 20));
							break;
						case Potion::LEAPING:
							$this->addEffect(Effect::getEffect(Effect::JUMP)->setAmplifier(0)->setDuration(3 * 60 * 20));
							break;
						case Potion::LEAPING_T:
							$this->addEffect(Effect::getEffect(Effect::JUMP)->setAmplifier(0)->setDuration(8 * 60 * 20));
							break;
						case Potion::LEAPING_TWO:
							$this->addEffect(Effect::getEffect(Effect::JUMP)->setAmplifier(1)->setDuration(1.5 * 60 * 20));
							break;
						case Potion::FIRE_RESISTANCE:
							$this->addEffect(Effect::getEffect(Effect::FIRE_RESISTANCE)->setAmplifier(0)->setDuration(3 * 60 * 20));
							break;
						case Potion::FIRE_RESISTANCE_T:
							$this->addEffect(Effect::getEffect(Effect::FIRE_RESISTANCE)->setAmplifier(0)->setDuration(8 * 60 * 20));
							break;
						case Potion::SPEED:
							$this->addEffect(Effect::getEffect(Effect::SPEED)->setAmplifier(0)->setDuration(3 * 60 * 20));
							break;
						case Potion::SPEED_T:
							$this->addEffect(Effect::getEffect(Effect::SPEED)->setAmplifier(0)->setDuration(8 * 60 * 20));
							break;
						case Potion::SPEED_TWO:
							$this->addEffect(Effect::getEffect(Effect::SPEED)->setAmplifier(1)->setDuration(1.5 * 60 * 20));
							break;
						case Potion::SLOWNESS:
							$this->addEffect(Effect::getEffect(Effect::SLOWNESS)->setAmplifier(0)->setDuration(1 * 60 * 20));
							break;
						case Potion::SLOWNESS_T:
							$this->addEffect(Effect::getEffect(Effect::SLOWNESS)->setAmplifier(0)->setDuration(4 * 60 * 20));
							break;
						case Potion::WATER_BREATHING:
							$this->addEffect(Effect::getEffect(Effect::WATER_BREATHING)->setAmplifier(0)->setDuration(3 * 60 * 20));
							break;
						case Potion::WATER_BREATHING_T:
							$this->addEffect(Effect::getEffect(Effect::WATER_BREATHING)->setAmplifier(0)->setDuration(8 * 60 * 20));
							break;
						case Potion::POISON:
							$this->addEffect(Effect::getEffect(Effect::POISON)->setAmplifier(0)->setDuration(45 * 20));
							break;
						case Potion::POISON_T:
							$this->addEffect(Effect::getEffect(Effect::POISON)->setAmplifier(0)->setDuration(2 * 60 * 20));
							break;
						case Potion::POISON_TWO:
							$this->addEffect(Effect::getEffect(Effect::POISON)->setAmplifier(0)->setDuration(22 * 20));
							break;
						case Potion::REGENERATION:
							$this->addEffect(Effect::getEffect(Effect::REGENERATION)->setAmplifier(0)->setDuration(45 * 20));
							break;
						case Potion::REGENERATION_T:
							$this->addEffect(Effect::getEffect(Effect::REGENERATION)->setAmplifier(0)->setDuration(2 * 60 * 20));
							break;
						case Potion::REGENERATION_TWO:
							$this->addEffect(Effect::getEffect(Effect::REGENERATION)->setAmplifier(1)->setDuration(22 * 20));
							break;
						case Potion::STRENGTH:
							$this->addEffect(Effect::getEffect(Effect::STRENGTH)->setAmplifier(0)->setDuration(3 * 60 * 20));
							break;
						case Potion::STRENGTH_T:
							$this->addEffect(Effect::getEffect(Effect::STRENGTH)->setAmplifier(0)->setDuration(8 * 60 * 20));
							break;
						case Potion::STRENGTH_TWO:
							$this->addEffect(Effect::getEffect(Effect::STRENGTH)->setAmplifier(1)->setDuration(1.5 * 60 * 20));
							break;
						case Potion::WEAKNESS:
							$this->addEffect(Effect::getEffect(Effect::WEAKNESS)->setAmplifier(0)->setDuration(1.5 * 60 * 20));
							break;
						case Potion::WEAKNESS_T:
							$this->addEffect(Effect::getEffect(Effect::WEAKNESS)->setAmplifier(0)->setDuration(4 * 60 * 20));
							break;
						case Potion::HEALING:
							$this->addEffect(Effect::getEffect(Effect::HEALING)->setAmplifier(0)->setDuration(1));
							break;
						case Potion::HEALING_TWO:
							$this->addEffect(Effect::getEffect(Effect::HEALING)->setAmplifier(1)->setDuration(1));
							break;
						case Potion::HARMING:
							$this->addEffect(Effect::getEffect(Effect::HARMING)->setAmplifier(0)->setDuration(1));
							break;
						case Potion::HARMING_TWO:
							$this->addEffect(Effect::getEffect(Effect::HARMING)->setAmplifier(1)->setDuration(1));
							break;
					}
				}
			}
		}
	}

	public function checkNetwork(){
		if(!$this->isOnline()){
			return;
		}

		if($this->nextChunkOrderRun-- <= 0 or $this->chunk === null){
			//WEAK-005: throttle orderChunks() to every 4 ticks; first call and force-runs ($this->chunk === null,
			//or nextChunkOrderRun reset to 0 by spawn/teleport/movement checks) still execute immediately.
			if($this->chunk === null or $this->lastOrderChunks < 0 or ($this->server->getTick() - $this->lastOrderChunks) >= 4){
				$this->orderChunks();
				$this->lastOrderChunks = $this->server->getTick();
			}
		}

		if(count($this->loadQueue) > 0 or !$this->spawned){
			$this->sendNextChunk();
		}

		if(count($this->batchedPackets) > 0){
			$this->server->batchPackets([$this], $this->batchedPackets, false);
			$this->batchedPackets = [];
		}

	}

	public function canInteract(Vector3 $pos, $maxDistance, $maxDiff = 0.5){
		if($this->distanceSquared($pos) > $maxDistance ** 2){
			return false;
		}

		$dV = $this->getDirectionPlane();
		$dot = $dV->dot(new Vector2($this->x, $this->z));
		$dot1 = $dV->dot(new Vector2($pos->x, $pos->z));
		return ($dot1 - $dot) >= -$maxDiff;
	}

	public function onPlayerPreLogin(){
		//SEC-003 方案A: 本服务器为离线模式, 不尝试也不宣称验证 JWT 签名.
		$this->tryAuthenticate();
	}

	public function tryAuthenticate(){
		//SEC-003 方案A: 离线模式认证路径. 仅做基本健全性检查 (username 非空且长度合法),
		//不验证 JWT 签名, 检查通过即视为离线认证成功. 用户名的字符合法性已由
		//handleDataPacket 中 LOGIN_PACKET 分支的 isValidPlayerName 保证.
		$username = (string) $this->getName();
		$length = strlen($username);
		if($username === "" or $length < 3 or $length > 16){
			$this->authenticateCallback(false);
			return;
		}

		$this->server->getLogger()->debug("Offline-mode authentication for " . $username . " (no JWT signature verification, SEC-003 option A)");
		$this->authenticateCallback(true);
	}

	public function authenticateCallback($valid){

		//TODO add more stuff after authentication is available
		if(!$valid){
			$this->close("", $this->server->getLanguage()->translateString("disconnectionScreen.invalidSession"));
			return;
		}

		$this->processLogin();
	}

	public function clearCreativeItems(){
		$this->personalCreativeItems = [];
	}

	public function getCreativeItems() : array{
		return $this->personalCreativeItems;
	}

	public function addCreativeItem(Item $item){
		$this->personalCreativeItems[] = Item::get($item->getId(), $item->getDamage());
	}

	public function removeCreativeItem(Item $item){
		$index = $this->getCreativeItemIndex($item);
		if($index !== -1){
			unset($this->personalCreativeItems[$index]);
		}
	}

	public function getCreativeItemIndex(Item $item) : int{
		foreach($this->personalCreativeItems as $i => $d){
			if($item->equals($d, !$item->isTool())){
				return $i;
			}
		}

		return -1;
	}

	private static function hasPlayedBeforeFromTag(CompoundTag $nbt) : bool{
		$first = $nbt["firstPlayed"];
		$last = $nbt["lastPlayed"];
		// 兼容 32 位平台读回的长整型字符串；损坏字段只影响这项派生状态。
		return is_numeric($first) && is_numeric($last) && is_finite((float) $first) && is_finite((float) $last)
			&& $first > 0 && ($last - $first) > 1;
	}

	protected function processLogin(){
		if(!$this->server->isWhitelisted(strtolower($this->getName()))){
			$this->close($this->getLeaveMessage(), $this->server->getLanguage()->translateString("player.join.noPermission"));

			return;
		}elseif($this->server->getNameBans()->isBanned(strtolower($this->getName())) or $this->server->getIPBans()->isBanned($this->getAddress()) or $this->server->getCIDBans()->isBanned($this->randomClientId)){
			$this->close($this->getLeaveMessage(), TextFormat::RED . $this->server->getLanguage()->translateString("player.join.banned"));

			return;
		}

		if($this->hasPermission(Server::BROADCAST_CHANNEL_USERS)){
			$this->server->getPluginManager()->subscribeToPermission(Server::BROADCAST_CHANNEL_USERS, $this);
		}
		if($this->hasPermission(Server::BROADCAST_CHANNEL_ADMINISTRATIVE)){
			$this->server->getPluginManager()->subscribeToPermission(Server::BROADCAST_CHANNEL_ADMINISTRATIVE, $this);
		}

		foreach($this->server->getOnlinePlayers() as $p){
			if($p !== $this and strtolower($p->getName()) === strtolower($this->getName())){
				if($p->kick($this->server->getLanguage()->translateString("player.join.duplicate")) === false){
					$this->close($this->getLeaveMessage(), $this->server->getLanguage()->translateString("player.join.duplicate"));
					return;
				}
			}elseif($p->loggedIn and $this->getUniqueId()->equals($p->getUniqueId())){
				if($p->kick($this->server->getLanguage()->translateString("player.join.duplicate")) === false){
					$this->close($this->getLeaveMessage(), $this->server->getLanguage()->translateString("player.join.duplicate"));
					return;
				}
			}
		}

		$nbt = $this->server->getOfflinePlayerData($this->username);
		if(!($nbt instanceof CompoundTag)){
			$this->close($this->getLeaveMessage(), $this->server->getLanguage()->translateString("disconnectionScreen.invalidData"));

			return;
		}
		$this->playedBefore = self::hasPlayedBeforeFromTag($nbt);
		if(!isset($nbt->NameTag)){
			$nbt->NameTag = new StringTag("NameTag", $this->username);
		}else{
			$nbt["NameTag"] = $this->username;
		}
		if(!isset($nbt->Hunger) or !isset($nbt->Experience) or !isset($nbt->ExpLevel) or !isset($nbt->Health) or !isset($nbt->MaxHealth)){
			$nbt->Hunger = new ShortTag("Hunger", 20);
			$nbt->Experience = new LongTag("Experience", 0);
			$nbt->ExpLevel = new LongTag("ExpLevel", 0);
			$nbt->Health = new ShortTag("Health", 20);
			$nbt->MaxHealth = new ShortTag("MaxHealth", 20);
		}
		$this->food = $nbt["Hunger"];
		$this->setMaxHealth($nbt["MaxHealth"]);
		Entity::setHealth(($nbt["Health"] <= 0) ? 20 : $nbt["Health"]);
		$this->exp = ($nbt["Experience"] > 0) ? $nbt["Experience"] : 0;
		$this->expLevel = ($nbt["ExpLevel"] >= 0) ? $nbt["ExpLevel"] : 0;
		$this->calcExpLevel();
		$this->gamemode = $nbt["playerGameType"] & 0x03;
		if($this->server->getForceGamemode()){
			$this->gamemode = $this->server->getGamemode();
			$nbt->playerGameType = new IntTag("playerGameType", $this->gamemode);
		}
		if($this->isLegacyPre014Player() and ($this->gamemode & 0x01) > 0 and $this->gamemode !== Player::SPECTATOR){
			$this->delayedCreativeGamemode = $this->gamemode;
			$this->gamemode = Player::SURVIVAL;
		}

		$this->allowFlight = $this->isCreative();


		if(($level = $this->server->getLevelByName($nbt["Level"])) === null){
			$this->setLevel($this->server->getDefaultLevel());
			$nbt["Level"] = $this->level->getName();
			$nbt["Pos"][0] = $this->level->getSpawnLocation()->x;
			$nbt["Pos"][1] = $this->level->getSpawnLocation()->y;
			$nbt["Pos"][2] = $this->level->getSpawnLocation()->z;
		}else{
			$this->setLevel($level);
		}

		$this->achievements = [];

		/** @var ByteTag $achievement */
		foreach($nbt->Achievements as $achievement){
			$this->achievements[$achievement->getName()] = $achievement->getValue() > 0 ? true : false;
		}

		$nbt->lastPlayed = new LongTag("lastPlayed", floor(microtime(true) * 1000));
		if($this->server->getAutoSave()){
			$this->server->saveOfflinePlayerData($this->username, $nbt, false);
		}

		parent::__construct($this->level->getChunk((int) $nbt["Pos"][0] >> 4, (int) $nbt["Pos"][2] >> 4, true), $nbt);
		if($this->isProtocol011Player() and $this->protocol011AutoSprint){
			$this->setSprinting(true);
			$this->syncDepthStriderMovementSpeed();
		}
		$this->loggedIn = true;
		$this->server->addOnlinePlayer($this);

		$this->server->getPluginManager()->callEvent($ev = new PlayerLoginEvent($this, "Plugin reason"));
		if($ev->isCancelled()){
			$this->close($this->getLeaveMessage(), $ev->getKickMessage());

			return;
		}

		if($this->isCreative()){
			$this->inventory->setHeldItemSlot(0);
		}else{
			$this->inventory->setHeldItemSlot($this->inventory->getHotbarSlotIndex(0));
		}

		$pk = new PlayStatusPacket();
		$pk->status = PlayStatusPacket::LOGIN_SUCCESS;
		$this->dataPacket($pk);
		if($this->spawnPosition === null and isset($this->namedtag->SpawnLevel) and ($level = $this->server->getLevelByName($this->namedtag["SpawnLevel"])) instanceof Level){
			$this->spawnPosition = new Position($this->namedtag["SpawnX"], $this->namedtag["SpawnY"], $this->namedtag["SpawnZ"], $level);
		}
		$spawnPosition = $this->getSpawn();

		$pk = new StartGamePacket();
		$pk->seed = -1;
		$pk->dimension = $this->level->getDimension();
		$pk->x = $this->x;
		$pk->y = $this->y;
		$pk->z = $this->z;
		$pk->spawnX = (int) $spawnPosition->x;
		$pk->spawnY = (int) $spawnPosition->y;
		$pk->spawnZ = (int) $spawnPosition->z;
		$pk->generator = 1; //0 old, 1 infinite, 2 flat
		$pk->gamemode = $this->gamemode & 0x01;
		$pk->eid = 0; //Always use EntityID as zero for the actual player
		/*$pk = new SetPlayerGameTypePacket();
		$pk->gamemode = $this->gamemode & 0x01;*/
		$pk->protocol = $this->protocol;  // 这里
		$this->dataPacket($pk);

		$pk = new SetTimePacket();
		$pk->time = $this->level->getTime();
		$pk->started = $this->level->stopTime == false && !$this->server->isWorldDaylightCycleDisabled($this->level);
		$this->dataPacket($pk);

		$pk = new SetSpawnPositionPacket();
		$pk->x = (int) $spawnPosition->x;
		$pk->y = (int) $spawnPosition->y;
		$pk->z = (int) $spawnPosition->z;
		$this->dataPacket($pk);

		$pk = new SetHealthPacket();
		$pk->health = $this->getHealth();
		$this->dataPacket($pk);

		$pk = new SetDifficultyPacket();
		$pk->difficulty = $this->server->getDifficulty();
		$this->dataPacket($pk);
		$this->server->getLogger()->info($this->getServer()->getLanguage()->translateString("pocketmine.player.logIn", [
			TextFormat::AQUA . $this->username . TextFormat::WHITE,
			$this->ip,
			$this->port,
			TextFormat::GREEN . $this->randomClientId . TextFormat::WHITE,
			$this->id,
			$this->level->getName(),
			round($this->x, 4),
			round($this->y, 4),
			round($this->z, 4)
		]));
		/*if($this->isOp()){
			$this->setRemoveFormat(false);
		}*/
		if($this->gamemode === Player::SPECTATOR){
			$pk = new ContainerSetContentPacket();
			$pk->windowid = ContainerSetContentPacket::SPECIAL_CREATIVE;
			$this->dataPacket($pk);
		}else{
			$pk = new ContainerSetContentPacket();
			$pk->windowid = ContainerSetContentPacket::SPECIAL_CREATIVE;
			$pk->slots = $this->getCreativeInventoryItemsForProtocol((int) $this->protocol);
			$this->dataPacket($pk);
		}
		$this->forceMovement = $this->teleportPosition = $this->getPosition();
	}

	public function getProtocol(){
		return $this->protocol;
	}

	private function isProtocol011Player() : bool{
		return ProtocolCompatibility::isProtocol011((int) ($this->protocol ?? 0));
	}

	/**
	 * 0.11 ~ 0.13：旧版玩法补丁的协议门控。
	 * 0.14 / 0.15 一律返回 false，保证原有路径完全不受影响。
	 */
	private function isLegacyPre014Player() : bool{
		return ProtocolCompatibility::isLegacyPre014Protocol((int) ($this->protocol ?? 0));
	}

	/**
	 * 0.11 ~ 0.13 客户端在创造模式无法打开功能方块界面（0.14 才支持）。
	 * 服务端不再发送客户端不会显示的容器包，避免窗口状态不同步。
	 */
	public function isLegacyPre014Creative() : bool{
		return $this->isCreative() and $this->isLegacyPre014Player();
	}

	/**
	 * 0.11 客户端没有可靠的服务端附魔/铁砧窗口，改为「手持物品点击方块」的会话式交互。
	 * 非 0.11 返回 false，由调用方回落到原版窗口逻辑。
	 */
	public function handleProtocol011AnvilInteraction(Block $anvilBlock, Item $hand) : bool{
		if(!$this->isProtocol011Player()){
			return false;
		}

		$this->expireProtocol011AnvilSession();
		$now = time();
		$this->legacy011AnvilSession["time"] = $now;
		$this->legacy011AnvilSession["block"] = $anvilBlock;

		if($hand->getId() === Item::AIR or $hand->getCount() <= 0){
			$this->sendProtocol011AnvilHelp();
			$this->resetProtocol011AnvilSession();
			return true;
		}

		if(($this->legacy011AnvilSession["stage"] ?? "") === "book" and ($this->legacy011AnvilSession["book"] ?? null) instanceof Item){
			return $this->applyProtocol011AnvilBook($anvilBlock, $hand, $this->legacy011AnvilSession["book"]);
		}

		if(($this->legacy011AnvilSession["stage"] ?? "") === "repair" and ($this->legacy011AnvilSession["material"] ?? null) instanceof Item){
			$materialSlot = (int) ($this->legacy011AnvilSession["materialSlot"] ?? -1);
			$targetSlot = $this->inventory->getHeldItemSlot();
			if($targetSlot === $materialSlot){
				$this->sendMessage("§7[§4✖§7] §c请切换到另一格要修复的物品，不能用同一件物品当材料。");
				$this->resetProtocol011AnvilSession();
				return true;
			}

			$repair = $this->tryProtocol011AnvilRepair($this->legacy011AnvilSession["material"], $hand);
			if($repair === null){
				$this->sendMessage("§7[§4✖§7] §c材料不匹配，或物品耐久已满。");
				$this->resetProtocol011AnvilSession();
				return true;
			}
			$applied = $this->finishProtocol011AnvilRepair($anvilBlock, $this->legacy011AnvilSession["material"], $hand, $repair, $materialSlot);
			if($applied){
				$this->tryProtocol011DamageAnvil($anvilBlock);
			}
			return true;
		}

		if($hand->getId() === Item::ENCHANTED_BOOK){
			if(!$hand->hasEnchantments()){
				$this->sendMessage("§7[§4✖§7] §c无效的附魔书。");
				$this->resetProtocol011AnvilSession();
				return true;
			}

			$this->legacy011AnvilSession = [
				"stage" => "book",
				"book" => clone $hand,
				"block" => $anvilBlock,
				"time" => $now
			];
			$this->sendMessage("§7[§a✔§7]§a 请手持要附魔的物品点击以确认操作");
			return true;
		}

		$targetName = $this->getProtocol011RepairTargetName($hand);
		if($targetName === null){
			$this->sendProtocol011AnvilHelp();
			return true;
		}

		$this->legacy011AnvilSession = [
			"stage" => "repair",
			"material" => clone $hand,
			"materialSlot" => $this->inventory->getHeldItemSlot(),
			"block" => $anvilBlock,
			"time" => $now
		];
		$this->sendMessage("§7[§a✔§7]§a 请手持要修复的§e " . $targetName . " §a并再次点击。");
		return true;
	}

	/**
	 * 0.11 附魔台：第一次点击报价，第二次点击确认扣青金石/等级。
	 * 非 0.11 返回 false，走原版 EnchantInventory。
	 */
	public function handleProtocol011EnchantingTableInteraction(Block $tableBlock, Item $hand) : bool{
		if(!$this->isProtocol011Player()){
			return false;
		}

		$this->expireProtocol011EnchantingTableSession();
		$category = $this->getProtocol011EnchantingTableCategory($hand);
		if($category === null){
			$this->sendMessage("§7[§4✖§7] §c您手持的物品无法被附魔！（必须手持工具、盔甲、武器、书）");
			$this->resetProtocol011EnchantingTableSession();
			return true;
		}

		if(($this->legacy011EnchantingTableSession["stage"] ?? "") === "offer"){
			$offer = $this->legacy011EnchantingTableSession;
			if(($offer["category"] ?? "") !== $category or (int) ($offer["itemId"] ?? -1) !== $hand->getId()){
				$this->sendMessage("§7[§4✖§7] §c附魔过程中不能更换物品类型！");
				$this->resetProtocol011EnchantingTableSession();
				return true;
			}
			if($hand->getId() !== Item::BOOK and $hand->hasEnchantments()){
				$this->sendMessage("§7[§4✖§7] §c附魔过的物品无法再被附魔！");
				$this->resetProtocol011EnchantingTableSession();
				return true;
			}

			$enchantment = Enchantment::getEnchantment((int) $offer["enchantment"]);
			$enchantment->setLevel((int) $offer["level"]);
			if(!$this->canProtocol011ApplyEnchantment($hand, $enchantment) and $hand->getId() !== Item::BOOK){
				$this->sendMessage("§7[§4✖§7] §c此物品无法被附魔。");
				$this->resetProtocol011EnchantingTableSession();
				return true;
			}

			$lapis = Item::get(Item::DYE, Dye::BLUE, (int) $offer["lapis"]);
			if(!$this->inventory->contains($lapis)){
				$this->sendMessage("§7[§4✖§7] §c你的背包中没有足够的 青金石*" . $lapis->getCount() . " 或 exp等级*" . (int) $offer["cost"]);
				$this->resetProtocol011EnchantingTableSession();
				return true;
			}
			if($this->getExpLevel() < (int) $offer["cost"]){
				$this->sendMessage("§7[§4✖§7] §c你的背包中没有足够的 青金石*" . $lapis->getCount() . " 或 exp等级*" . (int) $offer["cost"]);
				$this->resetProtocol011EnchantingTableSession();
				return true;
			}

			if($hand->getId() === Item::BOOK){
				$result = Item::get(Item::ENCHANTED_BOOK, 0, 1);
				$result->addEnchantment($enchantment);
				if(!$this->deliverProtocol011EnchantedBook($result, $lapis, (int) $offer["cost"], $enchantment)){
					$this->resetProtocol011EnchantingTableSession();
					return true;
				}
			}else{
				$result = clone $hand;
				$result->addEnchantment($enchantment);
				if(!$this->deliverProtocol011EnchantedItem($hand, $result, $lapis, (int) $offer["cost"], $enchantment)){
					$this->sendMessage("§7[§4✖§7] §c附魔失败，物品写入被拒绝或库存已变化。");
					$this->resetProtocol011EnchantingTableSession();
					return true;
				}
			}
			$this->inventory->sendContents($this);
			$this->resetProtocol011EnchantingTableSession();
			return true;
		}

		if($hand->getId() !== Item::BOOK and $hand->hasEnchantments()){
			$this->sendMessage("§7[§4✖§7] §c附魔过的物品无法再被附魔！");
			$this->resetProtocol011EnchantingTableSession();
			return true;
		}

		$available = $this->getProtocol011AvailableEnchantments($category);
		$available = array_values(array_filter($available, function($id) use ($hand){
			$enchantment = Enchantment::getEnchantment((int) $id);
			return $hand->getId() === Item::BOOK or $this->canProtocol011ApplyEnchantment($hand, $enchantment);
		}));
		if(count($available) === 0){
			$this->sendMessage("§7[§4✖§7] §c您手持的物品无法被附魔！（必须手持工具、盔甲、武器、书）");
			$this->resetProtocol011EnchantingTableSession();
			return true;
		}

		$enchantmentId = (int) $available[mt_rand(0, count($available) - 1)];
		$level = mt_rand(1, min(3, Enchantment::getEnchantMaxLevel($enchantmentId)));
		$cost = $level;
		$lapis = $level * 5;
		$this->legacy011EnchantingTableSession = [
			"stage" => "offer",
			"category" => $category,
			"itemId" => $hand->getId(),
			"enchantment" => $enchantmentId,
			"level" => $level,
			"cost" => $cost,
			"lapis" => $lapis,
			"block" => $tableBlock,
			"time" => time()
		];
		$this->sendMessage("§a您的附魔类型：§e" . $this->getProtocol011EnchantmentDisplayName($enchantmentId) . " " . $this->getProtocol011EnchantmentLevelName($level));
		$this->sendMessage("§a所需条件：§e青金石*" . $lapis . ", 等级*" . $cost);
		$this->sendMessage("§a再次点击即可附魔");
		return true;
	}

	private function expireProtocol011AnvilSession() : void{
		if(!$this->isProtocol011Player()){
			return;
		}
		if(isset($this->legacy011AnvilSession["time"]) and time() - (int) $this->legacy011AnvilSession["time"] > 30){
			$this->resetProtocol011AnvilSession();
		}
	}

	private function resetProtocol011AnvilSession() : void{
		$this->legacy011AnvilSession = [];
	}

	private function sendProtocol011AnvilHelp() : void{
		$this->sendMessage("§e======= §f铁砧使用说明 §e=======");
		$this->sendMessage("§7[§a1§7] §d手持 §b材料 §d点击 §f§l»§r §a修复手持物品");
		$this->sendMessage("§7[§a2§7] §d手持 §b附魔书 §d点击 §f§l»§r §a给手持的物品附魔");
	}

	private function applyProtocol011AnvilBook(Block $anvilBlock, Item $target, Item $book) : bool{
		if(!$this->isProtocol011Player()){
			return false;
		}
		if(!$this->canProtocol011UseAsEnchantTarget($target)){
			$this->sendMessage("§7[§4✖§7] §c此物品无法被附魔。");
			$this->resetProtocol011AnvilSession();
			return true;
		}

		$result = clone $target;
		$applied = [];
		foreach($this->getProtocol011BookEnchantments($book) as $bookEnchantment){
			$enchantment = $this->resolveProtocol011AnvilEnchantment($result, $bookEnchantment);
			if($enchantment instanceof Enchantment){
				$result->addEnchantment($enchantment);
				$applied[] = $enchantment;
			}
		}

		if(count($applied) === 0){
			$this->sendMessage("§7[§4✖§7] §c这本书的附魔无法应用到此物品。");
			$this->resetProtocol011AnvilSession();
			return true;
		}

		$cost = 0;
		foreach($applied as $enchantment){
			$cost += max(1, $this->getProtocol011BookCostMultiplier($enchantment->getId())) * $enchantment->getLevel();
		}
		if($this->getExpLevel() < $cost){
			$this->sendMessage("§7[§4✖§7] §c你需要§e " . $cost . "§c 经验等级，你只有 §e" . $this->getExpLevel() . "§c。");
			$this->resetProtocol011AnvilSession();
			return true;
		}

		$bookToRemove = Item::get(Item::ENCHANTED_BOOK, 0, 1);
		if($book->hasCompoundTag()){
			$bookToRemove->setCompoundTag($book->getCompoundTag());
		}
		if(!$this->inventory->contains($bookToRemove)){
			$this->sendMessage("§7[§4✖§7] §c未找到附魔书，操作失败。");
			$this->resetProtocol011AnvilSession();
			return true;
		}

		$slot = $this->inventory->getHeldItemSlot();
		$outputChange = InventoryDelivery::prepareSlotReplacement($this->inventory, $slot, $target, $result);
		$bookChanges = InventoryDelivery::prepareRemoval($this->inventory, $bookToRemove, [$slot]);
		if($outputChange === null || $bookChanges === null){
			$this->sendMessage("§7[§4✖§7] §c附魔书不存在，或物品写入被拒绝。");
			$this->resetProtocol011AnvilSession();
			return true;
		}
		$committed = InventoryDelivery::commitChanges($this->inventory, array_merge([$outputChange], $bookChanges), function() use ($cost){
			$this->setExpLevel($this->getExpLevel() - $cost);
		});
		if(!$committed){
			$this->sendMessage("§7[§4✖§7] §c附魔失败，物品写入被拒绝或库存已变化。");
			$this->resetProtocol011AnvilSession();
			return true;
		}
		$this->inventory->sendContents($this);
		$this->playProtocol011AnvilUseSound($anvilBlock);
		$this->tryProtocol011DamageAnvil($anvilBlock);
		$this->sendMessage("§7[§a✔§7]§a 附魔成功！消耗了§e " . $cost . " §a经验等级。");
		$this->resetProtocol011AnvilSession();
		return true;
	}

	private function getProtocol011BookEnchantments(Item $book) : array{
		$result = [];
		foreach($book->getEnchantments() as $enchantment){
			$maxLevel = Enchantment::getEnchantMaxLevel($enchantment->getId());
			if($enchantment->getId() !== Enchantment::TYPE_INVALID and $enchantment->getLevel() <= $maxLevel){
				$result[] = clone $enchantment;
			}
		}

		return $result;
	}

	private function resolveProtocol011AnvilEnchantment(Item $target, Enchantment $bookEnchantment){
		if(!$this->canProtocol011ApplyEnchantment($target, $bookEnchantment)){
			return null;
		}
		foreach($target->getEnchantments() as $existing){
			if($existing->getId() !== $bookEnchantment->getId() and $this->isProtocol011ConflictingEnchantment($existing->getId(), $bookEnchantment->getId())){
				return null;
			}
		}

		$maxLevel = Enchantment::getEnchantMaxLevel($bookEnchantment->getId());
		$bookLevel = min($bookEnchantment->getLevel(), $maxLevel);
		$oldLevel = $target->getEnchantmentLevel($bookEnchantment->getId());
		$newLevel = $oldLevel > 0 ? ($oldLevel === $bookLevel ? min($maxLevel, $oldLevel + 1) : max($oldLevel, $bookLevel)) : $bookLevel;
		if($newLevel <= $oldLevel){
			return null;
		}

		return Enchantment::getEnchantment($bookEnchantment->getId())->setLevel($newLevel);
	}

	private function finishProtocol011AnvilRepair(Block $anvilBlock, Item $material, Item $target, array $repair, int $materialSlot) : bool{
		$cost = (int) $repair["xp_cost"];
		if($this->getExpLevel() < $cost){
			$this->sendMessage("§7[§4✖§7] §c你需要§e " . $cost . "§c 经验等级，你只有 §e" . $this->getExpLevel() . "§c。");
			$this->resetProtocol011AnvilSession();
			return false;
		}

		$materialToRemove = $repair["is_combine_repair"] ? clone $material : Item::get($material->getId(), $material->getDamage(), (int) $repair["need"]);
		$materialChange = $this->prepareProtocol011AnvilMaterialRemoval($materialSlot, $materialToRemove);
		$targetSlot = $this->inventory->getHeldItemSlot();
		if($materialChange === null || $targetSlot < 0 || $targetSlot === $materialSlot){
			$this->sendMessage("§7[§4✖§7] §c材料不足：需要§e " . (int) $repair["need"] . " §c个。");
			$this->resetProtocol011AnvilSession();
			return false;
		}
		$targetChange = InventoryDelivery::prepareSlotReplacement($this->inventory, $targetSlot, $target, $repair["item"]);
		if($targetChange === null){
			$this->sendMessage("§7[§4✖§7] §c修复失败，物品写入被拒绝或库存已变化。");
			$this->resetProtocol011AnvilSession();
			return false;
		}
		$committed = InventoryDelivery::commitChanges($this->inventory, [$materialChange, $targetChange], function() use ($cost){
			$this->setExpLevel($this->getExpLevel() - $cost);
		});
		if(!$committed){
			$this->sendMessage("§7[§4✖§7] §c修复失败，物品写入被拒绝或库存已变化。");
			$this->resetProtocol011AnvilSession();
			return false;
		}
		$this->inventory->sendContents($this);
		$this->playProtocol011AnvilUseSound($anvilBlock);
		if($repair["is_combine_repair"]){
			$this->sendMessage("§7[§a✔§7]§a 合并修复成功！");
			$this->sendMessage("§7[§e?§7] §f消耗经验: §e" . $cost . "§f级。");
		}else{
			$this->sendMessage("§7[§a✔§7]§a 修复成功！消耗了§e " . $cost . " §a经验等级和§e " . (int) $repair["need"] . " §a个材料。");
		}
		$this->resetProtocol011AnvilSession();
		return true;
	}

	private function prepareProtocol011AnvilMaterialRemoval(int $slot, Item $materialToRemove) : ?array{
		if(!$this->isProtocol011Player()){
			return null;
		}
		if($slot < 0 or $slot >= $this->inventory->getSize()){
			return null;
		}

		$slotItem = $this->inventory->getItem($slot);
		$checkDamage = $materialToRemove->getDamage() === null ? false : true;
		$checkTags = $materialToRemove->getCompoundTag() === null ? false : true;
		if(!$materialToRemove->equals($slotItem, $checkDamage, $checkTags) or $slotItem->getCount() < $materialToRemove->getCount()){
			return null;
		}

		$remaining = clone $slotItem;
		$remaining->setCount($slotItem->getCount() - $materialToRemove->getCount());
		if($remaining->getCount() <= 0){
			$remaining = Item::get(Item::AIR, null, 0);
		}
		return InventoryDelivery::prepareSlotReplacement($this->inventory, $slot, $slotItem, $remaining);
	}

	private function deliverProtocol011EnchantedItem(Item $target, Item $result, Item $lapis, int $cost, Enchantment $enchantment) : bool{
		if(!InventoryDelivery::supports($this->inventory)){
			return false;
		}
		$slot = $this->inventory->getHeldItemSlot();
		$outputChange = InventoryDelivery::prepareSlotReplacement($this->inventory, $slot, $target, $result);
		$lapisChanges = InventoryDelivery::prepareRemoval($this->inventory, $lapis, [$slot]);
		if($outputChange === null || $lapisChanges === null){
			return false;
		}
		return InventoryDelivery::commitChanges($this->inventory, array_merge([$outputChange], $lapisChanges), function() use ($cost, $enchantment){
			$this->setExpLevel($this->getExpLevel() - $cost);
			$this->sendMessage("§7[§a✔§7]§a 成功附魔 " . $this->getProtocol011EnchantmentDisplayName($enchantment->getId()) . " " . $this->getProtocol011EnchantmentLevelName($enchantment->getLevel()) . "！");
		});
	}

	private function tryProtocol011AnvilRepair(Item $material, Item $target){
		if(!$this->canProtocol011UseAsEnchantTarget($target) or $target->getCount() !== 1){
			return null;
		}

		if($material->getId() === $target->getId() and $material->getCount() >= 1){
			$result = clone $target;
			$changed = false;
			$cost = 0;
			$maxDurability = $target->getMaxDurability();
			if($maxDurability !== false and $maxDurability > 0){
				$targetRemaining = max(0, $maxDurability - $target->getDamage());
				$materialRemaining = max(0, $maxDurability - $material->getDamage());
				$combinedRemaining = min($maxDurability, $targetRemaining + $materialRemaining + (int) floor($maxDurability * 0.12));
				$newDamage = $maxDurability - $combinedRemaining;
				if($newDamage < $result->getDamage()){
					$result->setDamage($newDamage);
					$changed = true;
					$cost += 2;
				}
			}

			foreach($material->getEnchantments() as $materialEnchantment){
				$enchantment = $this->resolveProtocol011AnvilEnchantment($result, $materialEnchantment);
				if($enchantment instanceof Enchantment){
					$result->addEnchantment($enchantment);
					$changed = true;
					$cost += max(1, $this->getProtocol011BookCostMultiplier($enchantment->getId())) * $enchantment->getLevel();
				}
			}

			if(!$changed or $cost <= 0){
				return null;
			}

			return [
				"item" => $result,
				"need" => 1,
				"xp_cost" => $cost,
				"is_combine_repair" => true
			];
		}

		$repairMaterial = $this->getProtocol011RepairMaterialId($target);
		if($repairMaterial === false or $material->getId() !== $repairMaterial){
			return null;
		}
		$maxDurability = $target->getMaxDurability();
		if($maxDurability === false or $maxDurability <= 0 or $target->getDamage() <= 0){
			return null;
		}

		$damage = min($maxDurability, max(0, $target->getDamage()));
		$repairPerUnit = max(1, (int) floor($maxDurability / 4));
		$used = 0;
		while($damage > 0 and $used < $material->getCount()){
			$damage -= min($repairPerUnit, $damage);
			++$used;
		}
		if($used <= 0 or $damage >= $target->getDamage()){
			return null;
		}

		$result = clone $target;
		$result->setDamage($damage);
		return [
			"item" => $result,
			"need" => $used,
			"xp_cost" => $used,
			"is_combine_repair" => false
		];
	}

	private function getProtocol011RepairTargetName(Item $material){
		if($material->getMaxDurability() !== false and $material->getMaxDurability() > 0){
			return "相同物品";
		}

		switch($material->getId()){
			case Item::DIAMOND:
				return "钻石装备或工具";
			case Item::IRON_INGOT:
				return "铁质装备、锁链护甲、剪刀或打火石";
			case Item::GOLD_INGOT:
				return "金质装备或工具";
			case Item::COBBLESTONE:
				return "石质工具";
			case Item::PLANK:
				return "木质工具";
			case Item::LEATHER:
				return "皮革护甲";
			case Item::STRING:
				return "弓或钓鱼竿";
		}

		return null;
	}

	private function getProtocol011RepairMaterialId(Item $target){
		if($target->isArmor()){
			switch($target->getArmorTier()){
				case Armor::TIER_LEATHER:
					return Item::LEATHER;
				case Armor::TIER_CHAIN:
				case Armor::TIER_IRON:
					return Item::IRON_INGOT;
				case Armor::TIER_DIAMOND:
					return Item::DIAMOND;
				case Armor::TIER_GOLD:
					return Item::GOLD_INGOT;
			}
		}

		$tier = $this->getProtocol011ToolTier($target);
		if($tier !== false){
			switch($tier){
				case Tool::TIER_WOODEN:
					return Item::PLANK;
				case Tool::TIER_STONE:
					return Item::COBBLESTONE;
				case Tool::TIER_IRON:
					return Item::IRON_INGOT;
				case Tool::TIER_DIAMOND:
					return Item::DIAMOND;
				case Tool::TIER_GOLD:
					return Item::GOLD_INGOT;
			}
		}

		switch($target->getId()){
			case Item::BOW:
			case Item::FISHING_ROD:
				return Item::STRING;
			case Item::SHEARS:
			case Item::FLINT_STEEL:
				return Item::IRON_INGOT;
		}

		return false;
	}

	private function deliverProtocol011EnchantedBook(Item $result, Item $lapis, int $cost, Enchantment $enchantment) : bool{
		if(!InventoryDelivery::supports($this->inventory)){
			return false;
		}
		$outputPlan = InventoryDelivery::prepare($this->inventory, $result);
		$lapisChanges = InventoryDelivery::prepareRemoval($this->inventory, $lapis);
		$bookChanges = InventoryDelivery::prepareRemoval($this->inventory, Item::get(Item::BOOK, 0, 1));
		if($outputPlan === null || $lapisChanges === null || $bookChanges === null){
			return false;
		}
		return InventoryDelivery::commit($outputPlan, array_merge($lapisChanges, $bookChanges), function(Item $leftover){
			$this->level->dropItem($this->add(0, 1, 0), $leftover);
		}, function() use ($lapis, $cost, $enchantment){
			$this->setExpLevel($this->getExpLevel() - $cost);
			$this->sendMessage("§7[§a✔§7]§a 成功从附魔台获取了" . $this->getProtocol011EnchantmentDisplayName($enchantment->getId()) . " 附魔书！");
		});
	}

	private function getProtocol011ToolTier(Item $target){
		if(($tier = $target->isPickaxe()) !== false){
			return $tier;
		}
		if(($tier = $target->isAxe()) !== false){
			return $tier;
		}
		if(($tier = $target->isSword()) !== false){
			return $tier;
		}
		if(($tier = $target->isShovel()) !== false){
			return $tier;
		}
		if(($tier = $target->isHoe()) !== false){
			return $tier;
		}

		return false;
	}

	private function canProtocol011UseAsEnchantTarget(Item $target) : bool{
		if($target->getId() === Item::AIR or $target->getId() === Item::BOOK){
			return false;
		}
		if($target->getId() === Item::ENCHANTED_BOOK){
			return true;
		}
		if($target->isArmor()){
			return true;
		}
		if($target->isSword() !== false or $target->isAxe() !== false or $target->isPickaxe() !== false or $target->isShovel() !== false or $target->isHoe() !== false or $target->isShears() !== false){
			return true;
		}

		return $target->getId() === Item::BOW or $target->getId() === Item::FISHING_ROD or $target->getId() === Item::FLINT_STEEL;
	}

	private function canProtocol011ApplyEnchantment(Item $item, Enchantment $enchantment) : bool{
		if($item->getId() === Item::BOOK or $item->getId() === Item::ENCHANTED_BOOK){
			return true;
		}

		switch($enchantment->getId()){
			case Enchantment::TYPE_ARMOR_PROTECTION:
			case Enchantment::TYPE_ARMOR_FIRE_PROTECTION:
			case Enchantment::TYPE_ARMOR_EXPLOSION_PROTECTION:
			case Enchantment::TYPE_ARMOR_PROJECTILE_PROTECTION:
			case Enchantment::TYPE_ARMOR_THORNS:
				return $item->isArmor();
			case Enchantment::TYPE_ARMOR_FALL_PROTECTION:
			case Enchantment::TYPE_WATER_SPEED:
				return $item->isBoots();
			case Enchantment::TYPE_WATER_BREATHING:
			case Enchantment::TYPE_WATER_AFFINITY:
				return $item->isHelmet();
			case Enchantment::TYPE_WEAPON_SHARPNESS:
			case Enchantment::TYPE_WEAPON_SMITE:
			case Enchantment::TYPE_WEAPON_ARTHROPODS:
				return $item->isSword() !== false or $item->isAxe() !== false;
			case Enchantment::TYPE_WEAPON_KNOCKBACK:
			case Enchantment::TYPE_WEAPON_FIRE_ASPECT:
			case Enchantment::TYPE_WEAPON_LOOTING:
				return $item->isSword() !== false;
			case Enchantment::TYPE_MINING_EFFICIENCY:
			case Enchantment::TYPE_MINING_SILK_TOUCH:
			case Enchantment::TYPE_MINING_FORTUNE:
				return $this->isProtocol011MiningEnchantTarget($item);
			case Enchantment::TYPE_MINING_DURABILITY:
				return $this->canProtocol011UseAsEnchantTarget($item);
			case Enchantment::TYPE_BOW_POWER:
			case Enchantment::TYPE_BOW_KNOCKBACK:
			case Enchantment::TYPE_BOW_FLAME:
			case Enchantment::TYPE_BOW_INFINITY:
				return $item->getId() === Item::BOW;
			case Enchantment::TYPE_FISHING_FORTUNE:
			case Enchantment::TYPE_FISHING_LURE:
				return $item->getId() === Item::FISHING_ROD;
		}

		return false;
	}

	private function isProtocol011MiningEnchantTarget(Item $item) : bool{
		return $item->isPickaxe() !== false or $item->isAxe() !== false or $item->isShovel() !== false or $item->isHoe() !== false or $item->isShears() !== false;
	}

	private function isProtocol011ConflictingEnchantment(int $firstId, int $secondId) : bool{
		if($firstId === $secondId){
			return false;
		}
		$protections = [
			Enchantment::TYPE_ARMOR_PROTECTION => true,
			Enchantment::TYPE_ARMOR_FIRE_PROTECTION => true,
			Enchantment::TYPE_ARMOR_EXPLOSION_PROTECTION => true,
			Enchantment::TYPE_ARMOR_PROJECTILE_PROTECTION => true
		];
		if(isset($protections[$firstId]) and isset($protections[$secondId])){
			return true;
		}

		$damage = [
			Enchantment::TYPE_WEAPON_SHARPNESS => true,
			Enchantment::TYPE_WEAPON_SMITE => true,
			Enchantment::TYPE_WEAPON_ARTHROPODS => true
		];
		if(isset($damage[$firstId]) and isset($damage[$secondId])){
			return true;
		}

		return ($firstId === Enchantment::TYPE_MINING_SILK_TOUCH and $secondId === Enchantment::TYPE_MINING_FORTUNE) or
			($firstId === Enchantment::TYPE_MINING_FORTUNE and $secondId === Enchantment::TYPE_MINING_SILK_TOUCH);
	}

	private function getProtocol011BookCostMultiplier(int $enchantmentId) : int{
		switch($enchantmentId){
			case Enchantment::TYPE_ARMOR_EXPLOSION_PROTECTION:
			case Enchantment::TYPE_WATER_BREATHING:
			case Enchantment::TYPE_WATER_SPEED:
			case Enchantment::TYPE_WATER_AFFINITY:
			case Enchantment::TYPE_WEAPON_FIRE_ASPECT:
			case Enchantment::TYPE_WEAPON_LOOTING:
			case Enchantment::TYPE_MINING_FORTUNE:
			case Enchantment::TYPE_BOW_KNOCKBACK:
			case Enchantment::TYPE_BOW_FLAME:
			case Enchantment::TYPE_FISHING_FORTUNE:
			case Enchantment::TYPE_FISHING_LURE:
				return 2;
			case Enchantment::TYPE_ARMOR_THORNS:
			case Enchantment::TYPE_MINING_SILK_TOUCH:
			case Enchantment::TYPE_BOW_INFINITY:
				return 4;
		}

		return 1;
	}

	private function tryProtocol011DamageAnvil(Block $anvilBlock) : void{
		if(!$this->isProtocol011Player() or $anvilBlock->getId() !== Block::ANVIL or $anvilBlock->getLevel() === null or mt_rand(1, 100) > 15){
			return;
		}

		$oldMeta = (int) $anvilBlock->getDamage();
		$damage = $oldMeta >> 2;
		if($damage >= 2){
			$anvilBlock->getLevel()->setBlock($anvilBlock, Block::get(Block::AIR), true, true);
			$anvilBlock->getLevel()->dropItem($anvilBlock->add(0.5, 0.5, 0.5), Item::get(Item::IRON_INGOT, 0, 3));
			$anvilBlock->getLevel()->addSound(new AnvilBreakSound($anvilBlock));
			return;
		}

		$newMeta = (($damage + 1) << 2) | ($oldMeta & 0x03);
		$anvilBlock->getLevel()->setBlock($anvilBlock, Block::get(Block::ANVIL, $newMeta), true, true);
	}

	private function playProtocol011AnvilUseSound(Block $anvilBlock) : void{
		if($anvilBlock->getLevel() !== null){
			$anvilBlock->getLevel()->addSound(new AnvilUseSound($anvilBlock));
		}
	}

	private function expireProtocol011EnchantingTableSession() : void{
		if(!$this->isProtocol011Player()){
			return;
		}
		if(isset($this->legacy011EnchantingTableSession["time"]) and time() - (int) $this->legacy011EnchantingTableSession["time"] > 30){
			$this->resetProtocol011EnchantingTableSession();
		}
	}

	private function resetProtocol011EnchantingTableSession() : void{
		$this->legacy011EnchantingTableSession = [];
	}

	private function getProtocol011EnchantingTableCategory(Item $item){
		if($item->getId() === Item::BOOK){
			return "book";
		}
		if($item->isHelmet()){
			return "helmet";
		}
		if($item->isBoots()){
			return "boots";
		}
		if($item->isArmor()){
			return "armor";
		}
		if($item->isSword() !== false){
			return "sword";
		}
		if($this->isProtocol011MiningEnchantTarget($item) or $item->getId() === Item::FLINT_STEEL){
			return "tool";
		}
		if($item->getId() === Item::BOW){
			return "bow";
		}
		if($item->getId() === Item::FISHING_ROD){
			return "fishing";
		}

		return null;
	}

	private function getProtocol011AvailableEnchantments(string $category) : array{
		$armor = [
			Enchantment::TYPE_ARMOR_PROTECTION,
			Enchantment::TYPE_ARMOR_FIRE_PROTECTION,
			Enchantment::TYPE_ARMOR_EXPLOSION_PROTECTION,
			Enchantment::TYPE_ARMOR_PROJECTILE_PROTECTION,
			Enchantment::TYPE_ARMOR_THORNS
		];
		$helmet = [Enchantment::TYPE_WATER_BREATHING, Enchantment::TYPE_WATER_AFFINITY];
		$boots = [Enchantment::TYPE_ARMOR_FALL_PROTECTION, Enchantment::TYPE_WATER_SPEED];
		$sword = [
			Enchantment::TYPE_WEAPON_SHARPNESS,
			Enchantment::TYPE_WEAPON_SMITE,
			Enchantment::TYPE_WEAPON_ARTHROPODS,
			Enchantment::TYPE_WEAPON_KNOCKBACK,
			Enchantment::TYPE_WEAPON_FIRE_ASPECT,
			Enchantment::TYPE_WEAPON_LOOTING,
			Enchantment::TYPE_MINING_DURABILITY
		];
		$tool = [
			Enchantment::TYPE_MINING_EFFICIENCY,
			Enchantment::TYPE_MINING_SILK_TOUCH,
			Enchantment::TYPE_MINING_DURABILITY,
			Enchantment::TYPE_MINING_FORTUNE
		];
		$bow = [
			Enchantment::TYPE_BOW_POWER,
			Enchantment::TYPE_BOW_KNOCKBACK,
			Enchantment::TYPE_BOW_FLAME,
			Enchantment::TYPE_BOW_INFINITY,
			Enchantment::TYPE_MINING_DURABILITY
		];
		$fishing = [
			Enchantment::TYPE_FISHING_FORTUNE,
			Enchantment::TYPE_FISHING_LURE,
			Enchantment::TYPE_MINING_DURABILITY
		];

		switch($category){
			case "helmet":
				return array_merge($armor, $helmet);
			case "boots":
				return array_merge($armor, $boots);
			case "armor":
				return $armor;
			case "sword":
				return $sword;
			case "tool":
				return $tool;
			case "bow":
				return $bow;
			case "fishing":
				return $fishing;
			case "book":
				return array_values(array_unique(array_merge($armor, $helmet, $boots, $sword, $tool, $bow, $fishing)));
		}

		return [];
	}

	private function getProtocol011EnchantmentDisplayName(int $id) : string{
		$names = [
			Enchantment::TYPE_ARMOR_PROTECTION => "保护",
			Enchantment::TYPE_ARMOR_FIRE_PROTECTION => "火焰保护",
			Enchantment::TYPE_ARMOR_FALL_PROTECTION => "摔落保护",
			Enchantment::TYPE_ARMOR_EXPLOSION_PROTECTION => "爆炸保护",
			Enchantment::TYPE_ARMOR_PROJECTILE_PROTECTION => "弹射物保护",
			Enchantment::TYPE_ARMOR_THORNS => "荆棘",
			Enchantment::TYPE_WATER_BREATHING => "水下呼吸",
			Enchantment::TYPE_WATER_SPEED => "深海探索者",
			Enchantment::TYPE_WATER_AFFINITY => "水下速掘",
			Enchantment::TYPE_WEAPON_SHARPNESS => "锋利",
			Enchantment::TYPE_WEAPON_SMITE => "亡灵杀手",
			Enchantment::TYPE_WEAPON_ARTHROPODS => "节肢杀手",
			Enchantment::TYPE_WEAPON_KNOCKBACK => "击退",
			Enchantment::TYPE_WEAPON_FIRE_ASPECT => "火焰附加",
			Enchantment::TYPE_WEAPON_LOOTING => "抢夺",
			Enchantment::TYPE_MINING_EFFICIENCY => "效率",
			Enchantment::TYPE_MINING_SILK_TOUCH => "精准采集",
			Enchantment::TYPE_MINING_DURABILITY => "耐久",
			Enchantment::TYPE_MINING_FORTUNE => "时运",
			Enchantment::TYPE_BOW_POWER => "力量",
			Enchantment::TYPE_BOW_KNOCKBACK => "冲击",
			Enchantment::TYPE_BOW_FLAME => "火矢",
			Enchantment::TYPE_BOW_INFINITY => "无限",
			Enchantment::TYPE_FISHING_FORTUNE => "海之眷顾",
			Enchantment::TYPE_FISHING_LURE => "饵钓"
		];

		return $names[$id] ?? ("未知附魔");
	}

	private function getProtocol011EnchantmentLevelName(int $level) : string{
		$names = [
			1 => "I",
			2 => "II",
			3 => "III",
			4 => "IV",
			5 => "V"
		];

		return $names[$level] ?? (string) $level;
	}

	/**
	 * 0.11 客户端不发送疾跑动作包，进入移动流程时按服务端策略自动疾跑。
	 */
	private function applyProtocol011AutoSprint() : void{
		if(!$this->isProtocol011Player() or !$this->protocol011AutoSprint){
			return;
		}

		if(!$this->isSprinting()){
			$this->setSprinting(true);
		}
		$this->syncDepthStriderMovementSpeed();
		$this->syncProtocol011AutoSprintClientSpeed();
	}

	private function shouldUseProtocol011AutoSprintSpeed() : bool{
		return $this->isProtocol011Player() and $this->protocol011AutoSprint and $this->isSprinting();
	}

	private function syncProtocol011AutoSprintClientSpeed() : void{
		if(!$this->isProtocol011Player() or !$this->spawned){
			return;
		}

		$pk = new MobEffectPacket();
		$pk->eid = 0;
		$pk->effectId = Effect::SPEED;
		if($this->shouldUseProtocol011AutoSprintSpeed()){
			$pk->eventId = MobEffectPacket::EVENT_ADD;
			$pk->amplifier = self::PROTOCOL_011_AUTO_SPRINT_EFFECT_AMPLIFIER;
			$pk->particles = false;
			$pk->duration = self::PROTOCOL_011_AUTO_SPRINT_EFFECT_DURATION;
		}else{
			$effect = $this->getEffect(Effect::SPEED);
			if($effect instanceof Effect){
				$pk->eventId = MobEffectPacket::EVENT_ADD;
				$pk->amplifier = (int) $effect->getAmplifier();
				$pk->particles = (bool) $effect->isVisible();
				$pk->duration = max(1, (int) $effect->getDuration());
			}else{
				$pk->eventId = MobEffectPacket::EVENT_REMOVE;
				$pk->amplifier = 0;
				$pk->particles = false;
				$pk->duration = 0;
			}
		}

		$this->dataPacket($pk);
	}

	/**
	 * 0.11 路径才叠加深海探索者/自动疾跑速度；0.14 保持原有 movementSpeed 直写。
	 */
	private function syncDepthStriderMovementSpeed(){
		$speed = $this->movementSpeed;
		if($this->isProtocol011Player() and $this->isInsideOfWater()){
			$depthStrider = min(3, $this->inventory->getBoots()->getEnchantmentLevel(Enchantment::TYPE_WATER_SPEED));
			if($depthStrider > 0){
				$speed *= 1 + (0.35 * $depthStrider);
			}
		}
		if($this->shouldUseProtocol011AutoSprintSpeed()){
			$speed = self::PROTOCOL_011_AUTO_SPRINT_SPEED;
		}
		$this->getAttributeMap()->getAttribute(Attribute::MOVEMENT_SPEED)->setValue($speed);
	}

	/**
	 * 0.11 打开工作台/切石机时记录界面类型（0.11 后续包会清空 craftingType）。
	 */
	public function markProtocol011CraftingTableOpen(int $craftingType) : void{
		$this->craftingType = $craftingType;
		if($this->isProtocol011Player()){
			$this->legacy011CraftingType = $craftingType;
		}
	}

	private function resetProtocol011CraftingTableState() : void{
		if(!$this->isProtocol011Player()){
			return;
		}
		$this->legacy011CraftingType = 0;
	}

	private function getProtocol011CraftingType() : int{
		return $this->isProtocol011Player() ? max($this->craftingType, $this->legacy011CraftingType) : $this->craftingType;
	}

	private function sanitizeProtocol013RecipeItem(Item $item, bool &$modified){
		$mappedItem = ProtocolCompatibility::mapRecipeItemForProtocol((int) $this->protocol, $item);
		if($mappedItem === null){
			return null;
		}

		if(!$mappedItem->deepEquals($item, true, true, true)){
			$modified = true;
		}

		return $mappedItem;
	}

	/**
	 * 0.13 客户端配方列表需要用映射后的物品重建，同时保留原配方 UUID。
	 * 非 0.13 一律原样返回（$modified = false），保证 0.14/0.15 行为不变。
	 */
	private function cloneProtocol013RecipeWithId($recipe, bool &$modified){
		$modified = false;
		if(!ProtocolCompatibility::isProtocol013((int) ($this->protocol ?? 0))){
			return $recipe;
		}

		if($recipe instanceof ShapedRecipe){
			$result = $this->sanitizeProtocol013RecipeItem($recipe->getResult(), $modified);
			if($result === null){
				return null;
			}

			$mappedRecipe = new ShapedRecipeFromJson($result, $recipe->getHeight(), $recipe->getWidth());
			for($y = 0; $y < $recipe->getHeight(); ++$y){
				for($x = 0; $x < $recipe->getWidth(); ++$x){
					$ingredient = $recipe->getIngredient($x, $y);
					if($ingredient instanceof Item){
						$mappedIngredient = $this->sanitizeProtocol013RecipeItem($ingredient, $modified);
						if($mappedIngredient === null){
							return null;
						}
						$mappedRecipe->addIngredient($x, $y, $mappedIngredient);
					}
				}
			}
		}elseif($recipe instanceof ShapelessRecipe){
			$result = $this->sanitizeProtocol013RecipeItem($recipe->getResult(), $modified);
			if($result === null){
				return null;
			}

			$mappedRecipe = $recipe instanceof BigShapelessRecipe ? new BigShapelessRecipe($result) : new ShapelessRecipe($result);
			foreach($recipe->getIngredientList() as $ingredient){
				$mappedIngredient = $this->sanitizeProtocol013RecipeItem($ingredient, $modified);
				if($mappedIngredient === null){
					return null;
				}
				$mappedRecipe->addIngredient($mappedIngredient);
			}
		}elseif($recipe instanceof FurnaceRecipe){
			$result = $this->sanitizeProtocol013RecipeItem($recipe->getResult(), $modified);
			$input = $this->sanitizeProtocol013RecipeItem($recipe->getInput(), $modified);
			if($result === null or $input === null){
				return null;
			}

			$mappedRecipe = new FurnaceRecipe($result, $input);
		}else{
			return $recipe;
		}

		if($recipe->getId() !== null){
			$mappedRecipe->setId($recipe->getId());
		}

		return $modified ? $mappedRecipe : $recipe;
	}

	private function protocol013ClientItemMatches(Item $serverItem, Item $clientItem){
		if($clientItem->getId() === Item::AIR){
			return false;
		}

		if(ProtocolCompatibility::requiresLegacyRedstoneMapping((int) $this->protocol)){
			$normalized = ProtocolCompatibility::normalizeClientItemForProtocol((int) $this->protocol, $clientItem);
			if($normalized !== $clientItem){
				$normalized->setCount($clientItem->getCount());
				return $serverItem->deepEquals($normalized, true, true, true);
			}
		}

		$serverMeta = $serverItem->getDamage();
		$clientMeta = $clientItem->getDamage();
		return ProtocolCompatibility::itemsMatchAfterProtocolMapping(
			(int) $this->protocol,
			$serverItem->getId(),
			$serverMeta === null ? 0 : (int) $serverMeta,
			$serverItem->getCount(),
			$clientItem->getId(),
			$clientMeta === null ? 0 : (int) $clientMeta,
			$clientItem->getCount()
		);
	}

	public function prepareProtocol013OutgoingPacket(DataPacket $packet){
		if(!$this->usesLegacyContainerItemMapping()){
			return $packet;
		}

		$mappedPacket = $packet;
		$modified = false;
		if($mappedPacket instanceof AddEntityPacket){
			$originalEntityType = (int) $mappedPacket->type;
			if(isset($mappedPacket->metadata) and is_array($mappedPacket->metadata)){
				$metadata = ProtocolCompatibility::applyLegacyMappedEntityNameForProtocol((int) $this->protocol, $originalEntityType, $mappedPacket->metadata);
				if($metadata !== $mappedPacket->metadata){
					$mappedPacket = clone $mappedPacket;
					$mappedPacket->metadata = $metadata;
					$modified = true;
				}
			}
			$entityType = ProtocolCompatibility::mapEntityTypeForProtocol((int) $this->protocol, $originalEntityType);
			if($entityType !== (int) $mappedPacket->type){
				if(!$modified){
					$mappedPacket = clone $mappedPacket;
				}
				$mappedPacket->type = $entityType;
				$modified = true;
			}
		}

		if($mappedPacket instanceof LevelEventPacket){
			$data = ProtocolCompatibility::mapLevelEventDataForProtocol((int) $this->protocol, (int) $mappedPacket->evid, (int) $mappedPacket->data);
			if($data !== (int) $mappedPacket->data){
				if(!$modified){
					$mappedPacket = clone $mappedPacket;
				}
				$mappedPacket->data = $data;
				$modified = true;
			}
		}

		if($mappedPacket instanceof UpdateBlockPacket){
			$records = [];
			$recordsModified = false;
			foreach($mappedPacket->records as $record){
				$mappedRecord = $record;
				if(isset($record[3], $record[4])){
					[$mappedId, $mappedMeta] = ProtocolCompatibility::mapBlockForProtocol((int) $this->protocol, (int) $record[3], (int) $record[4]);
					if($mappedId !== (int) $record[3] or $mappedMeta !== (int) $record[4]){
						$mappedRecord[3] = $mappedId;
						$mappedRecord[4] = $mappedMeta;
						$recordsModified = true;
					}
				}
				$records[] = $mappedRecord;
			}
			if($recordsModified){
				if(!$modified){
					$mappedPacket = clone $mappedPacket;
				}
				$mappedPacket->records = $records;
				$modified = true;
			}
		}

		if($mappedPacket instanceof FullChunkDataPacket and is_string($mappedPacket->data)){
			$mappedData = ProtocolCompatibility::remapChunkPayloadForProtocol((int) $this->protocol, $mappedPacket->data);
			if($mappedData !== $mappedPacket->data){
				if(!$modified){
					$mappedPacket = clone $mappedPacket;
				}
				$mappedPacket->data = $mappedData;
				$modified = true;
			}
		}

		if($mappedPacket instanceof BatchPacket and is_string($mappedPacket->payload) and empty($mappedPacket->protocolMapped)){
			$mappedPayload = ProtocolCompatibility::remapBatchPayloadForProtocol((int) $this->protocol, $mappedPacket->payload, (int) $this->server->networkCompressionLevel);
			if($mappedPayload !== $mappedPacket->payload){
				if(!$modified){
					$mappedPacket = clone $mappedPacket;
				}
				$mappedPacket->payload = $mappedPayload;
				$modified = true;
			}
		}

		if(isset($mappedPacket->metadata) and is_array($mappedPacket->metadata)){
			if($mappedPacket instanceof AddEntityPacket){
				$metadata = ProtocolCompatibility::filterEntityMetadataForProtocol((int) $this->protocol, (int) $mappedPacket->type, $mappedPacket->metadata);
			}else{
				$metadata = ProtocolCompatibility::filterMetadataForProtocol((int) $this->protocol, $mappedPacket->metadata);
			}
			if($metadata !== $mappedPacket->metadata){
				if(!$modified){
					$mappedPacket = clone $mappedPacket;
				}
				$mappedPacket->metadata = $metadata;
				$modified = true;
			}
		}

		if($packet instanceof ContainerSetContentPacket and is_array($packet->slots)){
			if($packet->windowid === ContainerSetContentPacket::SPECIAL_CREATIVE){
				$slots = [];
				foreach($packet->slots as $item){
					$mappedItem = $item instanceof Item ? ProtocolCompatibility::mapItemForProtocol((int) $this->protocol, $item, false) : $item;
					if($mappedItem instanceof Item and ($mappedItem->getId() === Item::AIR or $mappedItem->getCount() <= 0)){
						$modified = true;
						continue;
					}
					if($mappedItem instanceof Item){
						$meta = $mappedItem->getDamage();
						if(ProtocolCompatibility::isHiddenItemForProtocol((int) $this->protocol, $mappedItem->getId(), $meta === null ? 0 : (int) $meta)){
							$modified = true;
							continue;
						}
					}
					if($mappedItem !== $item){
						$modified = true;
					}
					$slots[] = $mappedItem;
				}
				if($modified){
					$mappedPacket = clone $packet;
					$mappedPacket->slots = $slots;
				}
			}else{
				$normalContainer = $packet->windowid !== ContainerSetContentPacket::SPECIAL_INVENTORY and
					$packet->windowid !== ContainerSetContentPacket::SPECIAL_ARMOR and
					$packet->windowid !== ContainerSetContentPacket::SPECIAL_CREATIVE;
				$slots = $packet->slots;
				foreach($slots as $slot => $item){
					if($item instanceof Item){
						$mappedItem = ProtocolCompatibility::mapItemForProtocol((int) $this->protocol, $item, $normalContainer);
						if($mappedItem !== $item){
							$slots[$slot] = $mappedItem;
							$modified = true;
						}
					}
				}
				if($modified){
					$mappedPacket = clone $packet;
					$mappedPacket->slots = $slots;
				}
			}
		}elseif($packet instanceof ContainerSetSlotPacket and $packet->item instanceof Item){
			$normalContainer = $packet->windowid !== ContainerSetContentPacket::SPECIAL_INVENTORY and
				$packet->windowid !== ContainerSetContentPacket::SPECIAL_ARMOR and
				$packet->windowid !== ContainerSetContentPacket::SPECIAL_CREATIVE;
			$item = ProtocolCompatibility::mapItemForProtocol((int) $this->protocol, $packet->item, $normalContainer);
			if($item !== $packet->item){
				$mappedPacket = clone $packet;
				$mappedPacket->item = $item;
				$modified = true;
			}
		}

		if($modified){
			$mappedPacket->buffer = null;
			$mappedPacket->isEncoded = false;
			$mappedPacket->offset = 0;
			$mappedPacket->encodedProtocol = 0;
			$mappedPacket->clearEncapsulatedPacketCache();
			return $mappedPacket;
		}

		return $packet;
	}

	private function usesLegacyContainerItemMapping() : bool{
		return ProtocolCompatibility::isProtocol012((int) $this->protocol) or
			ProtocolCompatibility::isProtocol013((int) $this->protocol);
	}

	private function itemsMatchAfterLegacyClientNormalization(Item $serverItem, Item $clientItem) : bool{
		if(!$this->usesLegacyContainerItemMapping()){
			return $serverItem->deepEquals($clientItem);
		}

		return ProtocolCompatibility::itemsMatchAfterClientNormalization((int) $this->protocol, $serverItem, $clientItem, false);
	}

	private function normalizeLegacyContainerClientItem(Item $sourceItem, Item $clientItem) : Item{
		if(!$this->usesLegacyContainerItemMapping()){
			return $clientItem;
		}

		if(!ProtocolCompatibility::itemsMatchAfterClientNormalization((int) $this->protocol, $sourceItem, $clientItem, false)){
			return $clientItem;
		}

		return $this->normalizeProtocol013ClientItem($sourceItem, $clientItem);
	}

	private function normalizeProtocol013ClientItem(Item $sourceItem, Item $clientItem){
		if(ProtocolCompatibility::requiresLegacyRedstoneMapping((int) $this->protocol)){
			$normalized = ProtocolCompatibility::normalizeRecipeClientItemForProtocol((int) $this->protocol, $sourceItem, $clientItem);
			if($normalized !== $clientItem){
				$normalized->setCount($clientItem->getCount());
				return $normalized;
			}
		}

		if(ProtocolCompatibility::requiresLegacyRedstoneMapping((int) $this->protocol) and $this->protocol013ClientItemMatches($sourceItem, $clientItem)){
			$item = clone $sourceItem;
			$item->setCount($clientItem->getCount());
			return $item;
		}

		return $clientItem;
	}

	private function isProtocol013RecipeItemSafe(Item $item){
		if(ProtocolCompatibility::hasLegacyItemSurrogateForProtocol((int) $this->protocol, $item)){
			return true;
		}

		$mappedItem = ProtocolCompatibility::mapItemForProtocol((int) $this->protocol, $item, false);
		$meta = $mappedItem->getDamage();
		return !ProtocolCompatibility::isHiddenItemForProtocol((int) $this->protocol, $mappedItem->getId(), $meta === null ? 0 : (int) $meta);
	}

	private function isProtocol013RecipeSafe($recipe){
		if($recipe instanceof ShapedRecipe){
			if(!$this->isProtocol013RecipeItemSafe($recipe->getResult())){
				return false;
			}
			foreach($recipe->getIngredientMap() as $row){
				foreach($row as $item){
					if($item instanceof Item and !$this->isProtocol013RecipeItemSafe($item)){
						return false;
					}
				}
			}
		}elseif($recipe instanceof ShapelessRecipe){
			if(!$this->isProtocol013RecipeItemSafe($recipe->getResult())){
				return false;
			}
			foreach($recipe->getIngredientList() as $item){
				if($item instanceof Item and !$this->isProtocol013RecipeItemSafe($item)){
					return false;
				}
			}
		}elseif($recipe instanceof FurnaceRecipe){
			return $this->isProtocol013RecipeItemSafe($recipe->getInput()) and $this->isProtocol013RecipeItemSafe($recipe->getResult());
		}

		return true;
	}

	private function normalizeProtocol011CraftingItem(Item $item, bool $ingredient) : Item{
		$item = clone $item;
		if($item->getDamage() === -1 or $item->getDamage() === 0xffff){
			$item->setDamage(null);
		}

		if($ingredient and $item->getId() !== Item::AIR and $item->getCount() > 0){
			$item->setCount(1);
		}

		return $item;
	}

	private function isEmptyProtocol011CraftingItem(Item $item) : bool{
		return $item->getId() === Item::AIR or $item->getCount() <= 0;
	}

	private function isProtocol011CraftingItemVisible(Item $item) : bool{
		if($this->isEmptyProtocol011CraftingItem($item)){
			return true;
		}

		$meta = $item->getDamage();
		return !ProtocolCompatibility::isHiddenItemForProtocol((int) $this->protocol, $item->getId(), $meta === null ? 0 : (int) $meta);
	}

	private function protocol011CraftingItemMatches(Item $serverItem, Item $clientItem) : bool{
		if($this->isEmptyProtocol011CraftingItem($serverItem) or $this->isEmptyProtocol011CraftingItem($clientItem)){
			return $this->isEmptyProtocol011CraftingItem($serverItem) and $this->isEmptyProtocol011CraftingItem($clientItem);
		}

		if($serverItem->deepEquals($clientItem, $serverItem->getDamage() !== null, $serverItem->getCompoundTag() !== null)){
			return true;
		}

		return ProtocolCompatibility::requiresLegacyRedstoneMapping((int) $this->protocol) and $this->protocol013ClientItemMatches($serverItem, $clientItem);
	}

	private function getProtocol011CraftingGridItem(array $grid, int $x, int $y, bool $columnMajor) : Item{
		return $grid[$columnMajor ? ($x * 3 + $y) : ($y * 3 + $x)];
	}

	private function matchProtocol011ShapedCraftingRecipe(ShapedRecipe $recipe, array $grid, array &$ingredients, bool $columnMajor = false) : bool{
		$minX = 3;
		$minY = 3;
		$maxX = -1;
		$maxY = -1;
		for($y = 0; $y < 3; ++$y){
			for($x = 0; $x < 3; ++$x){
				$item = $this->getProtocol011CraftingGridItem($grid, $x, $y, $columnMajor);
				if(!$this->isEmptyProtocol011CraftingItem($item)){
					$minX = min($minX, $x);
					$minY = min($minY, $y);
					$maxX = max($maxX, $x);
					$maxY = max($maxY, $y);
				}
			}
		}

		if($maxX < $minX or $maxY < $minY){
			return false;
		}

		$width = $maxX - $minX + 1;
		$height = $maxY - $minY + 1;
		if($width !== $recipe->getWidth() or $height !== $recipe->getHeight()){
			return false;
		}

		$ingredients = [];
		for($y = 0; $y < $height; ++$y){
			for($x = 0; $x < $width; ++$x){
				$clientItem = $this->getProtocol011CraftingGridItem($grid, $minX + $x, $minY + $y, $columnMajor);
				$ingredient = $recipe->getIngredient($x, $y);
				if($ingredient instanceof Item and !$this->isEmptyProtocol011CraftingItem($ingredient)){
					if(!$this->protocol011CraftingItemMatches($ingredient, $clientItem)){
						return false;
					}

					$normalized = $this->normalizeProtocol013ClientItem($ingredient, $clientItem);
					$normalized->setCount(1);
					$ingredients[] = $normalized;
				}elseif(!$this->isEmptyProtocol011CraftingItem($clientItem)){
					return false;
				}
			}
		}

		return true;
	}

	private function matchProtocol011ShapelessCraftingRecipe(ShapelessRecipe $recipe, array $grid, array &$ingredients) : bool{
		$needed = $recipe->getIngredientList();
		$ingredients = [];

		foreach($grid as $clientItem){
			if($this->isEmptyProtocol011CraftingItem($clientItem)){
				continue;
			}

			$matched = false;
			foreach($needed as $index => $neededItem){
				if($this->protocol011CraftingItemMatches($neededItem, $clientItem)){
					$normalized = $this->normalizeProtocol013ClientItem($neededItem, $clientItem);
					$normalized->setCount(1);
					$ingredients[] = $normalized;
					$neededItem->setCount($neededItem->getCount() - 1);
					if($neededItem->getCount() <= 0){
						unset($needed[$index]);
					}
					$matched = true;
					break;
				}
			}

			if(!$matched){
				return false;
			}
		}

		return count($needed) === 0;
	}

	private function getProtocol011PackedShapedIngredientKey(Item $item) : string{
		$meta = $item->getDamage();
		return $item->getId() . ":" . ($meta === null ? "?" : (string) $meta) . ":" . (string) $item->getCompoundTag();
	}

	private function getProtocol011PackedShapedIngredients(ShapedRecipe $recipe) : array{
		$groups = [];

		for($y = 0; $y < $recipe->getHeight(); ++$y){
			for($x = 0; $x < $recipe->getWidth(); ++$x){
				$ingredient = $recipe->getIngredient($x, $y);
				if(!($ingredient instanceof Item) or $this->isEmptyProtocol011CraftingItem($ingredient)){
					continue;
				}

				$key = $this->getProtocol011PackedShapedIngredientKey($ingredient);
				if(!isset($groups[$key])){
					$groups[$key] = [
						"item" => clone $ingredient,
						"cells" => 0,
						"declared" => 0,
					];
				}

				++$groups[$key]["cells"];
				$groups[$key]["declared"] = max($groups[$key]["declared"], (int) $ingredient->getCount());
			}
		}

		$ingredients = [];
		foreach($groups as $group){
			$count = max($group["cells"], $group["declared"], 1);
			for($i = 0; $i < $count; ++$i){
				$item = clone $group["item"];
				$item->setCount(1);
				$ingredients[] = $item;
			}
		}

		return $ingredients;
	}

	private function matchProtocol011PackedShapedCraftingRecipe(ShapedRecipe $recipe, array $grid, array &$ingredients) : bool{
		$needed = $this->getProtocol011PackedShapedIngredients($recipe);
		$ingredients = [];

		foreach($grid as $clientItem){
			if($this->isEmptyProtocol011CraftingItem($clientItem)){
				continue;
			}

			$matched = false;
			foreach($needed as $index => $neededItem){
				if($this->protocol011CraftingItemMatches($neededItem, $clientItem)){
					$normalized = $this->normalizeProtocol013ClientItem($neededItem, $clientItem);
					$normalized->setCount(1);
					$ingredients[] = $normalized;
					unset($needed[$index]);
					$matched = true;
					break;
				}
			}

			if(!$matched){
				return false;
			}
		}

		return count($needed) === 0;
	}

	/**
	 * 0.11 客户端只上报合成格 + 结果，服务端反查配方。
	 * 非 0.11 返回 null（不触碰 CraftingManager）。
	 */
	private function findProtocol011CraftingRecipe(array $grid, Item $result){
		if(!$this->isProtocol011Player()){
			return null;
		}

		foreach($this->server->getCraftingManager()->getRecipes() as $recipe){
			if(!($recipe instanceof ShapedRecipe) and !($recipe instanceof ShapelessRecipe)){
				continue;
			}

			if(($recipe instanceof BigShapedRecipe or $recipe instanceof BigShapelessRecipe) and $this->getProtocol011CraftingType() === 0){
				continue;
			}

			if(!$this->isProtocol013RecipeSafe($recipe) or !$this->protocol011CraftingItemMatches($recipe->getResult(), $result)){
				continue;
			}

			$ingredients = [];
			if($recipe instanceof ShapedRecipe){
				if($this->matchProtocol011ShapedCraftingRecipe($recipe, $grid, $ingredients)){
					return [$recipe, $ingredients];
				}

				if($this->matchProtocol011ShapedCraftingRecipe($recipe, $grid, $ingredients, true)){
					return [$recipe, $ingredients];
				}

				if($this->matchProtocol011PackedShapedCraftingRecipe($recipe, $grid, $ingredients)){
					return [$recipe, $ingredients];
				}
			}

			if($recipe instanceof ShapelessRecipe and $this->matchProtocol011ShapelessCraftingRecipe($recipe, $grid, $ingredients)){
				return [$recipe, $ingredients];
			}
		}

		return null;
	}

	private function normalizeProtocol011CraftingSlots(array $slots){
		if(count($slots) >= 10){
			return array_slice(array_values($slots), 0, 10);
		}

		if(count($slots) === 5){
			$slots = array_pad($slots, 10, Item::get(Item::AIR, 0, 0));
			$slots[9] = $slots[4];
			$slots[4] = $slots[3];
			$slots[3] = $slots[2];
			$slots[2] = Item::get(Item::AIR, 0, 0);
			$slots[5] = Item::get(Item::AIR, 0, 0);
			$slots[6] = Item::get(Item::AIR, 0, 0);
			$slots[7] = Item::get(Item::AIR, 0, 0);
			$slots[8] = Item::get(Item::AIR, 0, 0);
			return $slots;
		}

		return null;
	}

	private function awardCraftingResultAchievements(Item $result) : void{
		if(!$this->isProtocol011Player()){
			return;
		}

		switch($result->getId()){
			case Item::WORKBENCH:
				$this->awardAchievement("buildWorkBench");
				break;
			case Item::WOODEN_PICKAXE:
				$this->awardAchievement("buildPickaxe");
				break;
			case Item::FURNACE:
				$this->awardAchievement("buildFurnace");
				break;
			case Item::WOODEN_HOE:
				$this->awardAchievement("buildHoe");
				break;
			case Item::BREAD:
				$this->awardAchievement("makeBread");
				break;
			case Item::CAKE:
				$this->awardAchievement("bakeCake");
				$this->inventory->addItem(Item::get(Item::BUCKET, 0, 3));
				break;
			case Item::STONE_PICKAXE:
			case Item::GOLD_PICKAXE:
			case Item::IRON_PICKAXE:
			case Item::DIAMOND_PICKAXE:
				$this->awardAchievement("buildBetterPickaxe");
				break;
			case Item::WOODEN_SWORD:
				$this->awardAchievement("buildSword");
				break;
			case Item::DIAMOND:
				$this->awardAchievement("diamond");
				break;
		}
	}

	/**
	 * 0.11 合成：客户端发送 ContainerSetContentPacket(SPECIAL_CRAFTING)，
	 * 服务端反查配方、校验库存、扣材料并发结果。
	 * 非 0.11 或非合成窗口返回 false，调用方继续原有分支。
	 */
	private function handleProtocol011CraftingContentPacket(ContainerSetContentPacket $packet) : bool{
		if(!$this->isProtocol011Player() or $packet->windowid !== \pocketmine\network\protocol\v11\ContainerSetContentPacket::SPECIAL_CRAFTING){
			return false;
		}

		if($this->spawned === false or !$this->isAlive()){
			return true;
		}

		$slots = $this->normalizeProtocol011CraftingSlots(is_array($packet->slots) ? $packet->slots : []);
		if($slots === null or !isset($slots[9]) or !($slots[9] instanceof Item)){
			$this->inventory->sendContents($this);
			return true;
		}

		$grid = [];
		for($i = 0; $i < 9; ++$i){
			if(!isset($slots[$i]) or !($slots[$i] instanceof Item)){
				$this->inventory->sendContents($this);
				return true;
			}

			$grid[$i] = $this->normalizeProtocol011CraftingItem($slots[$i], true);
			if(!$this->isProtocol011CraftingItemVisible($grid[$i])){
				$this->inventory->sendContents($this);
				return true;
			}
		}

		$result = $this->normalizeProtocol011CraftingItem($slots[9], false);
		if($this->isEmptyProtocol011CraftingItem($result) or !$this->isProtocol011CraftingItemVisible($result)){
			$this->inventory->sendContents($this);
			return true;
		}

		$match = $this->findProtocol011CraftingRecipe($grid, $result);
		if($match === null){
			$this->server->getLogger()->debug("Unmatched 0.11 crafting recipe from player " . $this->getName() . ": " . $result . ", using: " . implode(", ", $grid));
			$this->inventory->sendContents($this);
			return true;
		}

		[$recipe, $ingredients] = $match;
		$used = array_fill(0, $this->inventory->getSize(), 0);
		$canCraft = true;

		foreach($ingredients as $ingredient){
			$slot = -1;
			foreach($this->inventory->getContents() as $index => $item){
				if($ingredient->getId() !== Item::AIR and $ingredient->deepEquals($item, $ingredient->getDamage() !== null, $ingredient->getCompoundTag() !== null) and ($item->getCount() - $used[$index]) >= 1){
					$slot = $index;
					++$used[$index];
					break;
				}
			}

			if($ingredient->getId() !== Item::AIR and $slot === -1){
				$canCraft = false;
				break;
			}
		}

		if(!$canCraft){
			$this->server->getLogger()->debug("0.11 crafting recipe from player " . $this->getName() . " failed inventory validation, using: " . implode(", ", $ingredients));
			$this->inventory->sendContents($this);
			return true;
		}

		$this->server->getPluginManager()->callEvent($ev = new CraftItemEvent($this, $ingredients, $recipe));
		if($ev->isCancelled()){
			$this->inventory->sendContents($this);
			return true;
		}

		foreach($used as $slot => $count){
			if($count === 0){
				continue;
			}

			$item = $this->inventory->getItem($slot);
			if($item->getCount() > $count){
				$newItem = clone $item;
				$newItem->setCount($item->getCount() - $count);
			}else{
				$newItem = Item::get(Item::AIR, 0, 0);
			}

			$this->inventory->setItem($slot, $newItem);
		}

		$recipeResult = $recipe->getResult();
		$extraItem = $this->inventory->addItem($recipeResult);
		if(count($extraItem) > 0){
			foreach($extraItem as $item){
				$this->level->dropItem($this, $item);
			}
		}

		$this->awardCraftingResultAchievements($recipeResult);
		$this->inventory->sendContents($this);
		$this->inventory->sendHeldItem($this);
		return true;
	}

	private function isTrackableConsumeItem(Item $item){
		if($item->getId() === Item::BUCKET){
			return $item->getDamage() === 1;
		}

		static $consumeItems = [
			Item::APPLE => true,
			Item::MUSHROOM_STEW => true,
			Item::RABBIT_STEW => true,
			Item::BEETROOT_SOUP => true,
			Item::BREAD => true,
			Item::RAW_PORKCHOP => true,
			Item::COOKED_PORKCHOP => true,
			Item::RAW_MUTTON => true,
			Item::COOKED_MUTTON => true,
			Item::RAW_BEEF => true,
			Item::BEETROOT => true,
			Item::STEAK => true,
			Item::COOKED_CHICKEN => true,
			Item::RAW_CHICKEN => true,
			Item::MELON_SLICE => true,
			Item::GOLDEN_APPLE => true,
			Item::ENCHANTED_GOLDEN_APPLE => true,
			Item::PUMPKIN_PIE => true,
			Item::CARROT => true,
			Item::POTATO => true,
			Item::POISONOUS_POTATO => true,
			Item::BAKED_POTATO => true,
			Item::COOKIE => true,
			Item::RAW_SALMON => true,
			Item::CLOWN_FISH => true,
			Item::GOLDEN_CARROT => true,
			Item::PUFFER_FISH => true,
			Item::RAW_RABBIT => true,
			Item::COOKED_RABBIT => true,
			Item::COOKED_SALMON => true,
			Item::COOKED_FISH => true,
			Item::RAW_FISH => true,
			Item::POTION => true,
			Item::ROTTEN_FLESH => true,
			Item::SPIDER_EYE => true
		];

		return isset($consumeItems[$item->getId()]);
	}

	private function shouldLegacy011UseDirectFoodConsume(Item $item) : bool{
		if(!$this->isProtocol011Player() or !$this->server->foodEnabled or !$this->foodEnabled or !$this->spawned or !$this->isAlive()){
			return false;
		}

		return $this->getFood() < 20 and $this->isTrackableConsumeItem($item);
	}

	/**
	 * 0.11 客户端在长按食物时不一定发送 ENTITY_EVENT，直接按手持物品进食。
	 * 非 0.11 返回 false，调用方保持原有 eatFoodInHand 流程。
	 */
	private function consumeProtocol011FoodInHand(Item $item) : bool{
		if(!$this->shouldLegacy011UseDirectFoodConsume($item)){
			return false;
		}

		$slot = $this->inventory->getItemInHand();
		if(!$this->shouldLegacy011UseDirectFoodConsume($slot)){
			$this->inventory->sendHeldItem($this);
			return false;
		}

		$this->eatFoodInHand();
		$this->inventory->sendContents($this);
		$this->inventory->sendHeldItem($this);
		$this->lastEat = PHP_INT_MAX;
		return true;
	}

	/**
	 * 旧版客户端先以生存模式进入世界，登录完成后再切回创造模式。
	 * 仅 0.11~0.13 生效；0.14/0.15 不会进入该延迟队列。
	 */
	public function applyDelayedCreativeGamemode(CallbackTask $task = null){
		if(!$this->isLegacyPre014Player() or !$this->connected or $this->closed or $this->delayedCreativeGamemode === null){
			return;
		}

		$gamemode = $this->delayedCreativeGamemode;
		$this->delayedCreativeGamemode = null;

		if($this->gamemode === Player::SURVIVAL){
			$this->setGamemode($gamemode);
		}
	}

	private function isProtocol015Player() : bool{
		return ProtocolCompatibility::isProtocol015((int) ($this->protocol ?? 0));
	}

	private function getProtocol015Property(string $name, $default){
		return isset($this->server) && method_exists($this->server, "getProperty") ? $this->server->getProperty($name, $default) : $default;
	}

	private function sendProtocol015LeashStateReset() : void{
		if(!ProtocolCompatibility::isProtocol015((int) $this->getProtocol())){
			return;
		}

		$pk = new SetEntityDataPacket();
		$pk->eid = 0;
		$pk->metadata = [
			self::DATA_LEAD_HOLDER => [self::DATA_TYPE_LONG, -1],
		];
		$this->dataPacket($pk);
	}

	private function isMinimalProtocol015BootstrapPacket($packet) : bool{
		if(!$packet instanceof DataPacketV84){
			return false;
		}

		if($packet::NETWORK_ID === InfoV84::BATCH_PACKET){
			return $this->isMinimalProtocol015BootstrapBatch($packet);
		}

		return $this->isMinimalProtocol015BootstrapPacketId($packet::NETWORK_ID);
	}

	private function isMinimalProtocol015BootstrapPacketId(int $packetId) : bool{
		return in_array($packetId, [
			InfoV84::PLAY_STATUS_PACKET,
			InfoV84::DISCONNECT_PACKET,
			InfoV84::SET_TIME_PACKET,
			InfoV84::START_GAME_PACKET,
			InfoV84::SET_HEALTH_PACKET,
			InfoV84::SET_SPAWN_POSITION_PACKET,
			InfoV84::FULL_CHUNK_DATA_PACKET,
			InfoV84::SET_DIFFICULTY_PACKET,
		], true);
	}

	private function isMinimalProtocol015BootstrapBatch(DataPacketV84 $packet) : bool{
		if(!property_exists($packet, "payload") or !is_string($packet->payload) or $packet->payload === ""){
			return false;
		}

		$str = BatchCodec::streamingDecompress($packet->payload, BatchCodec::MAX_PAYLOAD);
		if(!is_string($str)){
			//SEC-001: decompression failed or exceeded BatchCodec::MAX_PAYLOAD (zip bomb) —
			//same semantics as a failed zlib_decode in the original probe.
			return false;
		}

		$len = strlen($str);
		$offset = 0;
		$seenPacket = false;
		while($offset < $len){
			if($offset + 4 > $len){
				return false;
			}

			$packetLength = Binary::readInt(substr($str, $offset, 4));
			$offset += 4;
			if($packetLength <= 0 or $offset + $packetLength > $len){
				return false;
			}

			$buffer = substr($str, $offset, $packetLength);
			$offset += $packetLength;
			$header = ProtocolCompatibility::readPacketHeader($buffer);
			if($header === null){
				return false;
			}

			[$packetId] = $header;
			if($packetId === InfoV84::BATCH_PACKET or !$this->isMinimalProtocol015BootstrapPacketId((int) $packetId)){
				return false;
			}

			$seenPacket = true;
		}

		return $seenPacket;
	}

	private function shouldDeferV84Packet($packet) : bool{
		return $packet instanceof DataPacketV84
			&& !$this->v84WorldReady
			&& $this->isProtocol015Player()
			&& (bool) $this->getProtocol015Property("protocol-v84.defer-nonessential", true)
			&& !$this->isMinimalProtocol015BootstrapPacket($packet);
	}

	private function deferV84Packet(DataPacketV84 $packet) : bool{
		if(count($this->v84DeferredPackets) >= max(32, (int) $this->getProtocol015Property("protocol-v84.defer-limit", 256))){
			return true;
		}

		$this->v84DeferredPackets[] = clone $packet;

		return true;
	}

	public function shouldHoldV84BlockEntities() : bool{
		return $this->isProtocol015Player()
			&& !$this->v84WorldReady
			&& (bool) $this->getProtocol015Property("protocol-v84.defer-block-entities", true);
	}

	public function markV84WorldReady(string $source) : void{
		if(!$this->isProtocol015Player() || $this->v84WorldReady){
			return;
		}

		$this->v84WorldReady = true;
		$deferred = $this->v84DeferredPackets;
		$this->v84DeferredPackets = [];

		if($this->level instanceof Level && is_array($this->usedChunks)){
			foreach($this->usedChunks as $index => $_){
				Level::getXZ($index, $chunkX, $chunkZ);
				foreach($this->level->getChunkTiles($chunkX, $chunkZ) as $tile){
					if($tile instanceof Spawnable){
						$tile->spawnTo($this);
					}
				}
			}
		}

		foreach($deferred as $packet){
			$this->dataPacket($packet);
		}

		$this->sendProtocol015LeashStateReset();
	}

	private function resetProtocol015WorldReadyState() : void{
		$this->v84WorldReady = false;
		$this->v84DeferredPackets = [];
	}

	private function moveCreativeItemAfter(array $items, int $itemId, int $afterItemId) : array{
		$movingItem = null;
		$remaining = [];

		foreach($items as $item){
			if($item instanceof Item and $item->getId() === $itemId){
				if($movingItem === null){
					$movingItem = $item;
				}
				continue;
			}

			$remaining[] = $item;
		}

		if($movingItem === null){
			return array_values($remaining);
		}

		$ordered = [];
		$inserted = false;
		foreach($remaining as $item){
			$ordered[] = $item;
			if(!$inserted and $item instanceof Item and $item->getId() === $afterItemId){
				$ordered[] = $movingItem;
				$inserted = true;
			}
		}

		if(!$inserted){
			$ordered[] = $movingItem;
		}

		return $ordered;
	}

	protected function getCreativeInventoryItemsForProtocol(int $protocol) : array{
		$items = array_merge(Item::getCreativeItems(), $this->personalCreativeItems);
		if(ProtocolCompatibility::isProtocol015($protocol)){
			$items = $this->moveCreativeItemAfter($items, Item::CARROT_ON_A_STICK, Item::FISHING_ROD);
			$items = $this->moveCreativeItemAfter($items, Item::PISTON, Item::DISPENSER);
			$items = $this->moveCreativeItemAfter($items, Item::STICKY_PISTON, Item::PISTON);
			$items = $this->moveCreativeItemAfter($items, Item::OBSERVER, Item::STICKY_PISTON);
		}

		foreach($items as $index => $item){
			if($item instanceof Item){
				$items[$index] = ProtocolCompatibility::mapCreativeInventoryItemForProtocol($protocol, $item);
			}
		}

		return array_values($items);
	}

	protected function remapComplexPacketForProtocol($packet, callable $sender){
		if(!ProtocolCompatibility::isProtocol015((int) $this->protocol)){
			return false;
		}

		if($packet instanceof UpdateBlockPacket){
			foreach($packet->records as $record){
				$pk = new UpdateBlockPacketV84();
				$pk->x = $record[0];
				$pk->z = $record[1];
				$pk->y = $record[2];
				$pk->blockId = $record[3];
				$pk->blockData = $record[4];
				$pk->flags = $record[5];
				$sender($pk);
			}
			return true;
		}

		if($packet instanceof MoveEntityPacket){
			foreach($packet->entities as $entity){
				$pk = new MoveEntityPacketV84();
				$pk->eid = $entity[0];
				$pk->x = $entity[1];
				$pk->y = $entity[2];
				$pk->z = $entity[3];
				$pk->yaw = $entity[4];
				$pk->headYaw = $entity[5];
				$pk->pitch = $entity[6];
				$sender($pk);
			}
			return true;
		}

		return false;
	}

	public function dataPacketProtocol011(\pocketmine\network\protocol\v11\DataPacket $packet, $needACK = false, $immediate = false){
		if(!$this->connected or $this->hasTransferred or !$this->isProtocol011Player()){
			return false;
		}

		$timings = Timings::getSendDataPacketTimings($packet);
		$timings->startTiming();

		$this->server->getPluginManager()->callEvent($ev = new DataPacketSendEvent($this, $packet));
		if($ev->isCancelled()){
			$timings->stopTiming();
			return false;
		}

		$identifier = $this->interface->putPacket($this, $packet, $needACK, $immediate);
		if($needACK and $identifier !== null){
			$this->needACK[$identifier] = false;

			$timings->stopTiming();
			return $identifier;
		}

		$timings->stopTiming();
		return true;
	}

	private static function hasFiniteMovement(DataPacket $packet) : bool{
		foreach([$packet->x, $packet->y, $packet->z, $packet->yaw, $packet->pitch, $packet->bodyYaw] as $value){
			if(!is_numeric($value) || !is_finite((float) $value)){
				return false;
			}
		}
		return true;
	}

	/**
	 * Handles a Minecraft packet
	 * TODO: Separate all of this in handlers
	 *
	 * WARNING: Do not use this, it's only for internal use.
	 * Changes to this function won't be recorded on the version.
	 *
	 * @param DataPacket $packet
	 */
		public function handleDataPacket(DataPacket $packet){
		if($this->connected === false){
			return;
		}

		if($packet::NETWORK_ID === ProtocolInfo::BATCH_PACKET){
			/** @var BatchPacket $packet */
			$this->server->getNetwork()->processBatch($packet, $this);
			return;
		}
		if($packet::NETWORK_ID === ProtocolInfo::MOVE_PLAYER_PACKET && !self::hasFiniteMovement($packet)){
			return;
		}

		$timings = Timings::getReceiveDataPacketTimings($packet);

		$timings->startTiming();

		$this->server->getPluginManager()->callEvent($ev = new DataPacketReceiveEvent($this, $packet));
		if($ev->isCancelled()){
			$timings->stopTiming();
			return;
		}
		//echo($packet::NETWORK_ID." 收包\n");
		switch($packet::NETWORK_ID){
			case ProtocolInfo::MAP_INFO_REQUEST_PACKET:
				if($this->spawned === false or !is_numeric($packet->mapId)){
					break;
				}
				if($this->server->MapData->haveMap($packet->mapId)){
					$pk = new ClientboundMapItemDataPacket();
					$pk->mapId = $packet->mapId;
					$pk->colors = $this->server->MapData->getMapData($packet->mapId);
					$this->dataPacket($pk);
				}
				break;
			case ProtocolInfo::ITEM_FRAME_DROP_ITEM_PACKET:
				if($this->spawned === false or $this->blocked === true or !$this->isAlive()){
					break;
				}
				$tile = $this->level->getTile($this->temporalVector->setComponents($packet->x, $packet->y, $packet->z));
				if($tile instanceof ItemFrame){
					if($this->distanceSquared($tile->add(0.5, 0.5, 0.5)) > ($this->server->interactDistance ** 2)){
						$tile->spawnTo($this);
						break;
					}
					$block = $this->level->getBlock($tile);
					$this->server->getPluginManager()->callEvent($ev = new BlockBreakEvent($this, $block, $this->getInventory()->getItemInHand(), true));
					if(!$ev->isCancelled()){
						$item = $tile->getItem();
						$this->server->getPluginManager()->callEvent($ev = new ItemFrameDropItemEvent($this, $block, $tile, $item));
						if(!$ev->isCancelled()){
							if($item->getId() !== Item::AIR){
								if((mt_rand(0, 10) / 10) < $tile->getItemDropChance()){
									$this->level->dropItem($tile, $item);
								}
								$tile->setItem(Item::get(Item::AIR));
								$tile->setItemRotation(0);
								$this->level->addSound(new ItemFrameRemoveItemSound($block), $this->level->getPlayers());
							}
						}else $tile->spawnTo($this);
					}else $tile->spawnTo($this);
				}
				break;
			case ProtocolInfo::REQUEST_CHUNK_RADIUS_PACKET:
				$this->markV84WorldReady("request_chunk_radius");
				if($this->spawned){
					$this->viewDistance = min($this->server->getViewDistance(), $packet->radius);
				}
				$pk = new ChunkRadiusUpdatePacket();
				$pk->radius = ($this->server->chunkRadius != -1) ? $this->server->chunkRadius : $packet->radius;
				$this->dataPacket($pk);
				break;
			case ProtocolInfo::PLAYER_INPUT_PACKET:
				if($this->linkedEntity instanceof Horse){
					$this->linkedEntity->handleRiderInput($this, (float) $packet->motX, (float) $packet->motY, (bool) $packet->jumping, (bool) $packet->sneaking);
				}
				break;
			case ProtocolInfo::LOGIN_PACKET:
				if($this->loggedIn){
					break;
				}

				$this->username = TextFormat::clean($packet->username);
				if(!\pocketmine\utils\Utils::isValidPlayerName($this->username)){
					$this->kick($this->server->getLanguage()->translateString("player.kick.invalidName"), false);
					break;
				}
				$this->displayName = $this->username;
				$this->setNameTag($this->username);
				$this->iusername = strtolower($this->username);
				$this->protocol = $packet->protocol1;
				
				if(count($this->server->getOnlinePlayers()) >= $this->server->getMaxPlayers() and $this->kick("disconnectionScreen.serverFull", false)){
					break;
				}

                $acceptedProtocols = array_merge(
                    ProtocolInfo::ACCEPTED_PROTOCOLS,
                    ProtocolInfo::ACCEPTED_013_PROTOCOLS
                );

				// if(!in_array($packet->protocol1, ProtocolInfo::ACCEPTED_PROTOCOLS)){
				if(!in_array($packet->protocol1, $acceptedProtocols)){
					if($packet->protocol1 < ProtocolInfo::CURRENT_PROTOCOL){
						$message = "disconnectionScreen.outdatedClient";   
						$pk = new PlayStatusPacket();
						$pk->status = PlayStatusPacket::LOGIN_FAILED_CLIENT;
						$this->directDataPacket($pk);
					}else{
						$message = "disconnectionScreen.outdatedServer";

						$pk = new PlayStatusPacket();
						$pk->status = PlayStatusPacket::LOGIN_FAILED_SERVER;
						$this->directDataPacket($pk);
					}
					$this->close("", $message, false);

					break;
				}

				$this->randomClientId = $packet->clientId;
				$this->loginData = ["clientId" => $packet->clientId, "loginData" => null];

				$this->uuid = $packet->clientUUID;
				$this->rawUUID = $this->uuid->toBinary();
				$this->clientSecret = $packet->clientSecret;

				$valid = true;
				$username = (string) $packet->username;
				$len = strlen($username);
				if($len > 16 or $len < 3){
					$valid = false;
				}
				for($i = 0; $i < $len and $valid; ++$i){
					$c = ord($username[$i]);
					if(($c >= ord("a") and $c <= ord("z")) or ($c >= ord("A") and $c <= ord("Z")) or ($c >= ord("0") and $c <= ord("9")) or $c === ord("_")){
						continue;
					}

					$valid = false;
					break;
				}

				if(!$valid or $this->iusername === "rcon" or $this->iusername === "console"){
					$this->close("", "disconnectionScreen.invalidName");

					break;
				}

				$skin = (string) $packet->skin;
				if((strlen($skin) != 64 * 64 * 4) and (strlen($skin) != 64 * 32 * 4)){
					$this->close("", "disconnectionScreen.invalidSkin");

					break;
				}

				$this->setSkin($skin, $packet->skinName);

				$this->server->getPluginManager()->callEvent($ev = new PlayerPreLoginEvent($this, "Plugin reason"));
				if($ev->isCancelled()){
					$this->close("", $ev->getKickMessage());

					break;
				}

				$this->onPlayerPreLogin();

				break;
			case ProtocolInfo::MOVE_PLAYER_PACKET:
				// 插件可以修改包；仍须在移动、世界就绪和载具副作用前校验。
				if(!self::hasFiniteMovement($packet)){
					break;
				}
				$this->markV84WorldReady("move_player");
				++$this->motionPacketCount;
				if($this->linkedEntity instanceof Entity){
					$entity = $this->linkedEntity;
					if($entity instanceof Boat){
						//SEC-018: 不信任乘客上报的坐标, 限制船与乘客的位移距离,
						//防止恶意包瞬移船跨区块强加载. 超限则忽略该坐标(不回弹:
						//船坐标由船自身 onUpdate 广播, 下一 tick 自然纠正).
						$maxBoatMoveDistSq = 100.0; //10 格钳制阈值(平方)
						$target = $this->temporalVector->setComponents($packet->x, $packet->y - 0.3, $packet->z);
						if($entity->distanceSquared($target) <= $maxBoatMoveDistSq){
							$entity->setPosition($target);
						}
					}
					//原注释
					if($entity instanceof Minecart){
						$entity->isFreeMoving = true;
						$entity->motionX = -sin($packet->yaw / 180 * M_PI);
						$entity->motionZ = cos($packet->yaw / 180 * M_PI);
					}
					//原注释
				}

				$newPos = new Vector3($packet->x, $packet->y - $this->getEyeHeight(), $packet->z);

				$revert = false;
				if(!$this->isAlive() or $this->spawned !== true){
					$revert = true;
					$this->forceMovement = new Vector3($this->x, $this->y, $this->z);
				}

				//BUG-002: 阈值 0.25 为 distanceSquared, 即 0.5 格真实距离,
				//容忍网络抖动与客户端插值; 原值 0.1(0.316 格)导致正常位移被误回弹.
				if($this->teleportPosition !== null){
					//传送尚未完成(等待目标点周围区块确认, 由 onUpdate->checkTeleportPosition
					//收尾并清空 teleportPosition), 无条件弹回 forceMovement(传送前旧位置).
					//此处不得清 teleportPosition: processMovement 依赖它门控,
					//区块确认后由 checkTeleportPosition 正常消费.
					if($this->forceMovement instanceof Vector3){
						$this->sendPosition($this->forceMovement, $packet->yaw, $packet->pitch);
					}
				}elseif($this->forceMovement instanceof Vector3 and ($newPos->distanceSquared($this->forceMovement) > 0.25 or $revert)){
					$this->sendPosition($this->forceMovement, $packet->yaw, $packet->pitch);
					if(!$revert){
						//偏差回弹: 权威位置已发给客户端. 保留 forceMovement 会让一次
						//抖动后的每一包都再次回弹(连续卡弹), 清空后走正常处理流程;
						//$revert 时(刚在上方写入的服务端当前位置)保留以持续纠正.
						$this->forceMovement = null;
					}
				}else{
					$packet->yaw = ((int) $packet->yaw) % 360;
					$packet->pitch = ((int) $packet->pitch) % 360;

					if($packet->yaw < 0){
						$packet->yaw += 360;
					}

					$this->setRotation($packet->yaw, $packet->pitch);
					$this->newPosition = $newPos;
					$this->forceMovement = null;
				}

				break;
			case ProtocolInfo::MOB_EQUIPMENT_PACKET:
				if($this->spawned === false or !$this->isAlive()){
					break;
				}

				if($packet->slot === 0x28 or ($packet->slot === 0 and !ProtocolCompatibility::isProtocol015((int) $this->protocol)) or $packet->slot === 255){ //0 for 0.8.0 compatibility
					$packet->slot = -1; //Air
				}elseif(ProtocolCompatibility::isProtocol015((int) $this->protocol) and $packet->slot >= 0 and $packet->slot < $this->inventory->getHotbarSize()){
					// 0.15 直接发送热栏真实槽位
				}else{
					$packet->slot -= 9; //Get real block slot
				}

				/** @var Item $item */
				$item = null;

				if($this->isCreative()){ //Creative mode match
					// SEC-008: 不信任客户端上报的 Item（可携带任意 NBT/count）。
					// 仅用 id/damage 在创意物品表中匹配，命中后采用服务端权威副本。
					$slot = Item::getCreativeItemIndex($packet->item);
					if($slot >= 0){
						$serverItem = Item::getCreativeItem($slot);
						if($serverItem !== null){
							$item = clone $serverItem;
							// 保留客户端请求的数量，但钳制到合法堆叠上限
							$item->setCount(max(1, min($packet->item->getCount(), $item->getMaxStackSize())));
						}
					}
					// $slot < 0（不在创意列表）保持 $item === null，由下方错误分支拒绝
				}else{
					$item = $this->inventory->getItem($packet->slot);
					$slot = $packet->slot;
				}

				if($packet->slot === -1){ //Air
					if($this->isCreative()){
						$found = false;
						for($i = 0; $i < $this->inventory->getHotbarSize(); ++$i){
							if($this->inventory->getHotbarSlotIndex($i) === -1){
								$this->inventory->setHeldItemIndex($i);
								$this->inventory->sendHeldItem($this->getViewers());
								$this->inventory->sendContents($this);
								$found = true;
								break;
							}
						}

						if(!$found){ //couldn't find a empty slot (error)
							$this->inventory->sendContents($this);
							break;
						}
					}else{
						if($packet->selectedSlot >= 0 and $packet->selectedSlot < 9){
							$this->inventory->setHeldItemIndex($packet->selectedSlot);
							$this->inventory->setHeldItemSlot($packet->slot);
						}else{
							$this->inventory->sendContents($this);
							break;
						}
					}
				}elseif($item === null or $slot === -1 or !$item->deepEquals($packet->item)){ // packet error or not implemented
					$this->inventory->sendContents($this);
					break;
				}elseif($this->isCreative()){
					$this->inventory->setHeldItemIndex($packet->selectedSlot);
					if(!$this->inventory->setItem($packet->selectedSlot, $item)){
						$this->inventory->sendContents($this);
						break;
					}
					$this->inventory->setHeldItemSlot($packet->selectedSlot);
				}else{
					if($packet->selectedSlot >= 0 and $packet->selectedSlot < $this->inventory->getHotbarSize()){
						$this->inventory->setHeldItemIndex($packet->selectedSlot);
						$this->inventory->setHeldItemSlot($slot);
					}else{
						$this->inventory->sendContents($this);
						break;
					}
				}

				$this->setDataFlag(self::DATA_FLAGS, self::DATA_FLAG_ACTION, false);
				break;
			case ProtocolInfo::USE_ITEM_PACKET:
				/** @var UseItemPacket $pk */
				$this->markV84WorldReady("use_item");
				$packet->decodeAdditional($this->protocol);
				if($this->spawned === false or !$this->isAlive() or $this->blocked){
					break;
				}

				$blockVector = new Vector3($packet->x, $packet->y, $packet->z);

				$this->craftingType = 0;
				$this->resetProtocol011CraftingTableState();

				if($packet->face >= 0 and $packet->face <= 5){ //Use Block, place
					$this->setDataFlag(self::DATA_FLAGS, self::DATA_FLAG_ACTION, false);

					if(!$this->canInteract($blockVector->add(0.5, 0.5, 0.5), $this->server->interactDistance) or $this->isSpectator()){

					}elseif($this->isCreative()){
						$item = $this->inventory->getItemInHand();
						if($this->level->useItemOn($blockVector, $item, $packet->face, $packet->fx, $packet->fy, $packet->fz, $this) === true){
							break;
						}
					}elseif(!$this->itemsMatchAfterLegacyClientNormalization($this->inventory->getItemInHand(), $packet->item)){
						$this->inventory->sendHeldItem($this);
					}else{
						$item = $this->inventory->getItemInHand();
						if($this->consumeProtocol011FoodInHand($item)){
							break;
						}
						$oldItem = clone $item;
						if($this->level->useItemOn($blockVector, $item, $packet->face, $packet->fx, $packet->fy, $packet->fz, $this)){
							if(!$item->deepEquals($oldItem) or $item->getCount() !== $oldItem->getCount()){
								$this->inventory->setItemInHand($item);
								$this->inventory->sendHeldItem($this->hasSpawned);
							}
							break;
						}
					}

					$this->inventory->sendHeldItem($this);

					if($blockVector->distanceSquared($this) > 10000){
						break;
					}
					$target = $this->level->getBlock($blockVector);
					$block = $target->getSide($packet->face);

					$this->level->sendBlocks([$this], [$target, $block], UpdateBlockPacket::FLAG_ALL_PRIORITY);
					break;
				}elseif($packet->face === 0xff){
					if($this->isSpectator()) break;

					$aimPos = (new Vector3($packet->x / 32768, $packet->y / 32768, $packet->z / 32768))->normalize();

					if($this->isCreative()){
						$item = $this->inventory->getItemInHand();
					}elseif(!$this->itemsMatchAfterLegacyClientNormalization($this->inventory->getItemInHand(), $packet->item)){
						$this->inventory->sendHeldItem($this);
						break;
					}else{
						$item = $this->inventory->getItemInHand();
					}

					$ev = new PlayerInteractEvent($this, $item, $aimPos, $packet->face, PlayerInteractEvent::RIGHT_CLICK_AIR);

					$this->server->getPluginManager()->callEvent($ev);

					if($ev->isCancelled()){
						$this->inventory->sendHeldItem($this);
						break;
					}

					if($this->consumeProtocol011FoodInHand($item)){
						break;
					}

					if($item->getId() === Item::FISHING_ROD){
						if($this->isFishing()){
							$this->server->getPluginManager()->callEvent($ev = new PlayerUseFishingRodEvent($this, PlayerUseFishingRodEvent::ACTION_STOP_FISHING));
						}else{
							$this->server->getPluginManager()->callEvent($ev = new PlayerUseFishingRodEvent($this, PlayerUseFishingRodEvent::ACTION_START_FISHING));
						}
						if(!$ev->isCancelled()){
							if($this->isFishing()){
								$this->setFishingHook();
							}else{
								$nbt = new CompoundTag("", [
									"Pos" => new ListTag("Pos", [
										new DoubleTag("", $this->x),
										new DoubleTag("", $this->y + $this->getEyeHeight()),
										new DoubleTag("", $this->z)
									]),
									"Motion" => new ListTag("Motion", [
										new DoubleTag("", -sin($this->yaw / 180 * M_PI) * cos($this->pitch / 180 * M_PI)),
										new DoubleTag("", -sin($this->pitch / 180 * M_PI)),
										new DoubleTag("", cos($this->yaw / 180 * M_PI) * cos($this->pitch / 180 * M_PI))
									]),
									"Rotation" => new ListTag("Rotation", [
										new FloatTag("", $this->yaw),
										new FloatTag("", $this->pitch)
									])
								]);

								$f = 0.6;
								$this->fishingHook = new FishingHook($this->chunk, $nbt, $this);
								$this->fishingHook->setMotion($this->fishingHook->getMotion()->multiply($f));
								$this->fishingHook->spawnToAll();
							}
						}
					}elseif($item->getId() === Item::SNOWBALL){
						$nbt = new CompoundTag("", [
							"Pos" => new ListTag("Pos", [
								new DoubleTag("", $this->x),
								new DoubleTag("", $this->y + $this->getEyeHeight()),
								new DoubleTag("", $this->z)
							]),
							"Motion" => new ListTag("Motion", [
								/*new DoubleTag("", $aimPos->x),
								new DoubleTag("", $aimPos->y),
								new DoubleTag("", $aimPos->z)*/
								//TODO: remove this because of a broken client
								new DoubleTag("", -sin($this->yaw / 180 * M_PI) * cos($this->pitch / 180 * M_PI)),
								new DoubleTag("", -sin($this->pitch / 180 * M_PI)),
								new DoubleTag("", cos($this->yaw / 180 * M_PI) * cos($this->pitch / 180 * M_PI))
							]),
							"Rotation" => new ListTag("Rotation", [
								new FloatTag("", $this->yaw),
								new FloatTag("", $this->pitch)
							]),
						]);

						$f = 1.5;
						$snowball = Entity::createEntity("Snowball", $this->chunk, $nbt, $this);
						$snowball->setMotion($snowball->getMotion()->multiply($f));
						if($this->isSurvival()){
							$item->setCount($item->getCount() - 1);
							$this->inventory->setItemInHand($item->getCount() > 0 ? $item : Item::get(Item::AIR));
						}
						if($snowball instanceof Projectile){
							$this->server->getPluginManager()->callEvent($projectileEv = new ProjectileLaunchEvent($snowball));
							if($projectileEv->isCancelled()){
								$snowball->kill();
							}else{
								$snowball->spawnToAll();
								$this->level->addSound(new LaunchSound($this), $this->getViewers());
							}
						}else{
							$snowball->spawnToAll();
						}
					}elseif($item->getId() === Item::EGG){
						$nbt = new CompoundTag("", [
							"Pos" => new ListTag("Pos", [
								new DoubleTag("", $this->x),
								new DoubleTag("", $this->y + $this->getEyeHeight()),
								new DoubleTag("", $this->z)
							]),
							"Motion" => new ListTag("Motion", [
								new DoubleTag("", -sin($this->yaw / 180 * M_PI) * cos($this->pitch / 180 * M_PI)),
								new DoubleTag("", -sin($this->pitch / 180 * M_PI)),
								new DoubleTag("", cos($this->yaw / 180 * M_PI) * cos($this->pitch / 180 * M_PI))
							]),
							"Rotation" => new ListTag("Rotation", [
								new FloatTag("", $this->yaw),
								new FloatTag("", $this->pitch)
							]),
						]);

						$f = 1.5;
						$egg = Entity::createEntity("Egg", $this->chunk, $nbt, $this);
						$egg->setMotion($egg->getMotion()->multiply($f));
						if($this->isSurvival()){
							$item->setCount($item->getCount() - 1);
							$this->inventory->setItemInHand($item->getCount() > 0 ? $item : Item::get(Item::AIR));
						}
						if($egg instanceof Projectile){
							$this->server->getPluginManager()->callEvent($projectileEv = new ProjectileLaunchEvent($egg));
							if($projectileEv->isCancelled()){
								$egg->kill();
							}else{
								$egg->spawnToAll();
								$this->level->addSound(new LaunchSound($this), $this->getViewers());
							}
						}else{
							$egg->spawnToAll();
						}
					}elseif($item->getId() == Item::ENCHANTING_BOTTLE){
						$nbt = new CompoundTag("", [
							"Pos" => new ListTag("Pos", [
								new DoubleTag("", $this->x),
								new DoubleTag("", $this->y + $this->getEyeHeight()),
								new DoubleTag("", $this->z)
							]),
							"Motion" => new ListTag("Motion", [
								new DoubleTag("", -sin($this->yaw / 180 * M_PI) * cos($this->pitch / 180 * M_PI)),
								new DoubleTag("", -sin($this->pitch / 180 * M_PI)),
								new DoubleTag("", cos($this->yaw / 180 * M_PI) * cos($this->pitch / 180 * M_PI))
							]),
							"Rotation" => new ListTag("Rotation", [
								new FloatTag("", $this->yaw),
								new FloatTag("", $this->pitch)
							]),
						]);

						$f = 1.1;
						$thrownExpBottle = new ThrownExpBottle($this->chunk, $nbt, $this);
						$thrownExpBottle->setMotion($thrownExpBottle->getMotion()->multiply($f));
						if($this->isSurvival()){
							$item->setCount($item->getCount() - 1);
							$this->inventory->setItemInHand($item->getCount() > 0 ? $item : Item::get(Item::AIR));
						}
						if($thrownExpBottle instanceof Projectile){
							$this->server->getPluginManager()->callEvent($projectileEv = new ProjectileLaunchEvent($thrownExpBottle));
							if($projectileEv->isCancelled()){
								$thrownExpBottle->kill();
							}else{
								$thrownExpBottle->spawnToAll();
								$this->level->addSound(new LaunchSound($this), $this->getViewers());
							}
						}else{
							$thrownExpBottle->spawnToAll();
						}
					}elseif($item->getId() == Item::SPLASH_POTION and $this->server->allowSplashPotion){
						$nbt = new CompoundTag("", [
							"Pos" => new ListTag("Pos", [
								new DoubleTag("", $this->x),
								new DoubleTag("", $this->y + $this->getEyeHeight()),
								new DoubleTag("", $this->z)
							]),
							"Motion" => new ListTag("Motion", [
								new DoubleTag("", -sin($this->yaw / 180 * M_PI) * cos($this->pitch / 180 * M_PI)),
								new DoubleTag("", -sin($this->pitch / 180 * M_PI)),
								new DoubleTag("", cos($this->yaw / 180 * M_PI) * cos($this->pitch / 180 * M_PI))
							]),
							"Rotation" => new ListTag("Rotation", [
								new FloatTag("", $this->yaw),
								new FloatTag("", $this->pitch)
							]),
							"PotionId" => new ShortTag("PotionId", $item->getDamage()),
						]);

						$f = 1.1;
						$thrownPotion = new ThrownPotion($this->chunk, $nbt, $this);
						$thrownPotion->setMotion($thrownPotion->getMotion()->multiply($f));
						if($this->isSurvival()){
							$item->setCount($item->getCount() - 1);
							$this->inventory->setItemInHand($item->getCount() > 0 ? $item : Item::get(Item::AIR));
						}
						if($thrownPotion instanceof Projectile){
							$this->server->getPluginManager()->callEvent($projectileEv = new ProjectileLaunchEvent($thrownPotion));
							if($projectileEv->isCancelled()){
								$thrownPotion->kill();
							}else{
								$thrownPotion->spawnToAll();
								$this->level->addSound(new LaunchSound($this), $this->getViewers());
							}
						}else{
							$thrownPotion->spawnToAll();
						}
					}elseif($item instanceof FoodSource){
						//SEC-014: lastEat 由 eatFoodInHand() 按 USE_ITEM 包频率记录，
						//此处不再作为防快吃计时起点（新机制不依赖动画包）
					}elseif($item instanceof Map){
						$item2 = new Item(Item::FILLED_MAP);
						$mapId = round(microtime(true), 1) * 10;
						$item2->setNamedTag(new CompoundTag('', [
							new StringTag('map_uuid', (string) $mapId),
						]));
						
						$colors = [];
						for($y = 0; $y < 128; ++$y){
							for($x = 128; $x >= 0; --$x) {
								$realX = $this->getFloorX() - 64 + $x;
								$realY = $this->getFloorZ() - 64 + $y;
								$maxY = $this->getLevel()->getHighestBlockAt($realX, $realY);
								$lastY = $maxY - $this->getLevel()->getHighestBlockAt($realX + 1, $realY);;
								$block = $this->getLevel()->getBlock(new Vector3($realX, $maxY, $realY));
								$color = MapColor::getMapColorByBlock($block, $lastY);
								$colors[$y][$x] = $color;
								
							}
						}
						$this->server->MapData->saveMapData($mapId, $colors);
						$this->getInventory()->addItem($item2);
						$getitem = new Item(Item::MAP);
						$getcount = $getitem->getCount();
						for($index = 0; $index < $this->getInventory()->getSize(); $index ++){
							$setitem = $this->getInventory()->getItem($index);
							if($getitem->getID() == $setitem->getID() and $getitem->getDamage() == $setitem->getDamage()){
								if($getcount >= $setitem->getCount()){
									$getcount -= $setitem->getCount();
									$this->getInventory()->setItem($index, Item::get(Item::AIR, 0, 1));
								}else if($getcount < $setitem->getCount()){
									$this->getInventory()->setItem($index, Item::get($getitem->getID(), 0, $setitem->getCount() - $getcount));
									break;
								}
							}
						}
						
					}
					

					$this->setDataFlag(self::DATA_FLAGS, self::DATA_FLAG_ACTION, true);
					$this->startAction = $this->server->getTick();
				}
				break;
			case ProtocolInfo::PLAYER_ACTION_PACKET:
				$this->markV84WorldReady("player_action");
				//$this->eatFoodInHand();
				if($this->spawned === false or $this->blocked === true or (!$this->isAlive() and $packet->action !== PlayerActionPacket::ACTION_RESPAWN and $packet->action !== PlayerActionPacket::ACTION_DIMENSION_CHANGE)){
					break;
				}

				$packet->eid = $this->id;
				$pos = new Vector3($packet->x, $packet->y, $packet->z);

				switch($packet->action){
					case PlayerActionPacket::ACTION_START_BREAK:
						if($this->lastBreak !== PHP_INT_MAX or $pos->distanceSquared($this) > 10000){
							break;
						}
						$target = $this->level->getBlock($pos);
						$ev = new PlayerInteractEvent($this, $this->inventory->getItemInHand(), $target, $packet->face, $target->getId() === 0 ? PlayerInteractEvent::LEFT_CLICK_AIR : PlayerInteractEvent::LEFT_CLICK_BLOCK);
						$this->getServer()->getPluginManager()->callEvent($ev);
						if(!$ev->isCancelled()){
							$side = $target->getSide($packet->face);
							if($side instanceof Fire){
								$side->getLevel()->setBlock($side, new Air());
							}
							$this->lastBreak = microtime(true);
						}else{
							$this->inventory->sendHeldItem($this);
						}
						
						/*if (!$this->isCreative()) {
							$breakTime = ceil($target->getBreakTime($this->inventory->getItemInHand()) * 20);
							if ($breakTime > 0) {
								$this->level->broadcastLevelEvent($pos, LevelEventPacket::EVENT_BLOCK_START_BREAK, (int)(65535 / $breakTime));
							}
						}*/
						
						break;
					case PlayerActionPacket::ACTION_STOP_BREAK:
						//$this->lastBreak = PHP_INT_MAX;
						break;
					case PlayerActionPacket::ACTION_ABORT_BREAK:
						$this->lastBreak = PHP_INT_MAX;
						break;
					case PlayerActionPacket::ACTION_RELEASE_ITEM:
						$item = $this->inventory->getItemInHand();
						if($item instanceof FoodSource){
							//SEC-014: 防快吃改由 eatFoodInHand() 内部限速，此处不再重置
						}
						if($this->startAction > -1 and $this->getDataFlag(self::DATA_FLAGS, self::DATA_FLAG_ACTION)){
							if($this->inventory->getItemInHand()->getId() === Item::BOW){
								$bow = $this->inventory->getItemInHand();
								if($this->isSurvival() and !$this->inventory->contains(Item::get(Item::ARROW, 0, 1))){
									$this->inventory->sendContents($this);
									break;
								}

								$nbt = new CompoundTag("", [
									"Pos" => new ListTag("Pos", [
										new DoubleTag("", $this->x),
										new DoubleTag("", $this->y + $this->getEyeHeight()),
										new DoubleTag("", $this->z)
									]),
									"Motion" => new ListTag("Motion", [
										new DoubleTag("", -sin($this->yaw / 180 * M_PI) * cos($this->pitch / 180 * M_PI)),
										new DoubleTag("", -sin($this->pitch / 180 * M_PI)),
										new DoubleTag("", cos($this->yaw / 180 * M_PI) * cos($this->pitch / 180 * M_PI))
									]),
									"Rotation" => new ListTag("Rotation", [
										new FloatTag("", $this->yaw),
										new FloatTag("", $this->pitch)
									]),
									"Fire" => new ShortTag("Fire", ($this->isOnFire() or ($bow->getEnchantment(21) !== null)) ? 45 * 60 : 0)//Enchantment::TYPE_BOW_FLAME
								]);

								$diff = ($this->server->getTick() - $this->startAction);
								$p = $diff / 20;
								$f = min((($p ** 2) + $p * 2) / 3, 1) * 2;
								$ev = new EntityShootBowEvent($this, $bow, Entity::createEntity("Arrow", $this->chunk, $nbt, $this, $f == 2 ? true : false), $f);

								if($f < 0.1 or $diff < 5){
									$ev->setCancelled();
								}

								$this->server->getPluginManager()->callEvent($ev);

								if($ev->isCancelled()){
									$ev->getProjectile()->kill();
									$this->inventory->sendContents($this);
								}else{
									$ev->getProjectile()->setMotion($ev->getProjectile()->getMotion()->multiply($ev->getForce()));
									if($this->isSurvival()){ 
										if($bow->getEnchantment(22) === null){//TYPE_BOW_INFINITY
											$this->inventory->removeItem(Item::get(Item::ARROW, 0, 1));
										}
										$bow->setDamage($bow->getDamage() + 1);
										if($bow->getDamage() >= 385){
											$this->inventory->setItemInHand(Item::get(Item::AIR, 0, 0));
										}else{
											$this->inventory->setItemInHand($bow);
										}
									}
									if($ev->getProjectile() instanceof Projectile){
										$this->server->getPluginManager()->callEvent($projectileEv = new ProjectileLaunchEvent($ev->getProjectile()));
										if($projectileEv->isCancelled()){
											$ev->getProjectile()->kill();
										}else{
											$ev->getProjectile()->spawnToAll();
											$this->level->addSound(new LaunchSound($this), $this->getViewers());
										}
									}else{
										$ev->getProjectile()->spawnToAll();
									}
								}
							}
						}elseif($this->inventory->getItemInHand()->getId() === Item::BUCKET and $this->inventory->getItemInHand()->getDamage() === 1){ //Milk!
							$this->server->getPluginManager()->callEvent($ev = new PlayerItemConsumeEvent($this, $this->inventory->getItemInHand()));
							if($ev->isCancelled()){
								$this->inventory->sendContents($this);
								break;
							}

							$pk = new EntityEventPacket();
							$pk->eid = $this->getId();
							$pk->event = EntityEventPacket::USE_ITEM;
							//$pk;
							$this->dataPacket($pk);
							Server::broadcastPacket($this->getViewers(), $pk);

							if($this->isSurvival()){
								$slot = $this->inventory->getItemInHand();
								--$slot->count;
								$this->inventory->setItemInHand($slot);
								$this->inventory->addItem(Item::get(Item::BUCKET, 0, 1));
							}

							$this->removeAllEffects();
						}else{
							$this->inventory->sendContents($this);
						}
						break;
					case PlayerActionPacket::ACTION_STOP_SLEEPING:
						$this->stopSleep();
						break;
					case PlayerActionPacket::ACTION_RESPAWN:
						if($this->spawned === false or $this->isAlive() or !$this->isOnline()){
							break;
						}

						if($this->server->isHardcore()){
							$this->setBanned(true);
							break;
						}

						$this->craftingType = 0;

						$this->server->getPluginManager()->callEvent($ev = new PlayerRespawnEvent($this, $this->getSpawn()));

						$this->teleport($ev->getRespawnPosition());

						$this->setSprinting(false);
						$this->setSneaking(false);

						$this->extinguish();
						$this->setDataProperty(self::DATA_AIR, self::DATA_TYPE_SHORT, 300);
						$this->deadTicks = 0;
						$this->noDamageTicks = $this->server->spawnInvulnerabilityTicks;

						$this->removeAllEffects();
						$this->setHealth($this->getMaxHealth());
						$this->setFood(20);
						if($this->server->expEnabled){
							$this->updateExperience();
						}

						$this->starvationTick = 0;
						$this->foodTick = 0;
						$this->foodUsageTime = 0;

						$this->sendData($this);

						$this->sendSettings();
						$this->inventory->sendContents($this);
						$this->inventory->sendArmorContents($this);

						$this->blocked = false;

						$this->spawnToAll();
						$this->scheduleUpdate();
						break;
					case PlayerActionPacket::ACTION_START_SPRINT:
						$ev = new PlayerToggleSprintEvent($this, true);
						$this->server->getPluginManager()->callEvent($ev);
						if($ev->isCancelled()){
							$this->sendData($this);
						}else{
							$this->setSprinting(true);
						}
						break;
					case PlayerActionPacket::ACTION_STOP_SPRINT:
						$ev = new PlayerToggleSprintEvent($this, false);
						$this->server->getPluginManager()->callEvent($ev);
						if($ev->isCancelled()){
							$this->sendData($this);
						}else{
							$this->setSprinting(false);
						}
						break;
					case PlayerActionPacket::ACTION_START_SNEAK:
						$ev = new PlayerToggleSneakEvent($this, true);
						$this->server->getPluginManager()->callEvent($ev);
						if($ev->isCancelled()){
							$this->sendData($this);
						}else{
							$this->setSneaking(true);
						}
						break;
					case PlayerActionPacket::ACTION_STOP_SNEAK:
						$ev = new PlayerToggleSneakEvent($this, false);
						$this->server->getPluginManager()->callEvent($ev);
						if($ev->isCancelled()){
							$this->sendData($this);
						}else{
							$this->setSneaking(false);
						}
						break;
					case PlayerActionPacket::ACTION_JUMP:
						$this->server->getPluginManager()->callEvent(new PlayerJumpEvent($this));
						break;
				}

				$this->startAction = -1;
				$this->setDataFlag(self::DATA_FLAGS, self::DATA_FLAG_ACTION, false);
				break;

			case ProtocolInfo::REMOVE_BLOCK_PACKET:
				if($this->spawned === false or $this->blocked === true or !$this->isAlive()){
					break;
				}
				$this->craftingType = 0;

				$vector = new Vector3($packet->x, $packet->y, $packet->z);


				if($this->isCreative()){
					$item = $this->inventory->getItemInHand();
				}else{
					$item = $this->inventory->getItemInHand();
				}

				$oldItem = clone $item;

				if($this->canInteract($vector->add(0.5, 0.5, 0.5), $this->isCreative() ? 13 : 6) and $this->level->useBreakOn($vector, $item, $this, $this->server->destroyBlockParticle)){
					if($this->isSurvival()){
						if(!$item->equals($oldItem) or $item->getCount() !== $oldItem->getCount()){
							$this->inventory->setItemInHand($item);
							$this->inventory->sendHeldItem($this);
						}
					}
					break;
				}

				$this->inventory->sendContents($this);
				$target = $this->level->getBlock($vector);
				$tile = $this->level->getTile($vector);

				$this->level->sendBlocks([$this], [$target], UpdateBlockPacket::FLAG_ALL_PRIORITY);

				$this->inventory->sendHeldItem($this);

				if($tile instanceof Spawnable){
					$tile->spawnTo($this);
				}
				break;

			case ProtocolInfo::MOB_ARMOR_EQUIPMENT_PACKET:
				break;

			case ProtocolInfo::INTERACT_PACKET:
				if($this->spawned === false or !$this->isAlive() or $this->blocked){
					break;
				}

				$this->craftingType = 0;

				$target = $this->level->getEntity($packet->target);

				$cancelled = false;

				if($target instanceof Player and $this->server->getConfigBoolean("pvp", true) === false

				){
					$cancelled = true;
				}

				//B2: 手持拴绳右键实体 -> 牵引 (0.15+ 客户端, 由 Lead 内部校验协议与状态)
				if($packet->action === InteractPacket::ACTION_RIGHT_CLICK and $target instanceof Mob and $this->getInventory()->getItemInHand() instanceof Lead){
					$handItem = $this->getInventory()->getItemInHand();
					if($target->distanceSquared($this) <= 49 and $handItem->leashEntity($this, $target)){
						$this->getInventory()->sendHeldItem($this);
					}
					break;
				}

				if($target instanceof Horse){
					if($packet->action === InteractPacket::ACTION_RIGHT_CLICK){
						$target->onInteract($this, $this->getInventory()->getItemInHand());
					}elseif($packet->action === InteractPacket::ACTION_LEAVE_VEHICLE){
						$target->dismountPlayer($this);
					}
					return;
				}

				if($target instanceof Boat or ($target instanceof Minecart and $target->getType() == Minecart::TYPE_NORMAL) or ($target instanceof MinecartChest) or ($target instanceof MinecartHopper) or ($target instanceof MinecartTNT)){
					if($packet->action === InteractPacket::ACTION_RIGHT_CLICK){
						$this->server->getPluginManager()->callEvent(new MinecartInteractEvent($target, $this));
						if(($target instanceof MinecartChest) or ($target instanceof MinecartHopper)){
							$target->linkplayer = $this;
							$target->MinecartChestOpen();
							return;
						}
						$this->linkEntity($target);
					}elseif($packet->action === InteractPacket::ACTION_LEFT_CLICK){
						if($this->linkedEntity == $target){
							$target->setLinked(0, $this);
						}
						$target->close();
					}elseif($packet->action === InteractPacket::ACTION_LEAVE_VEHICLE){
						$this->setLinked(0, $target);
					}
					return;
				}

				if($packet->action === InteractPacket::ACTION_RIGHT_CLICK){
					if($target instanceof Villager){
						if(!$target->isBaby()){
							$target->openTradeWindow($this);
						}
						break;
					}
					if($target instanceof Animal){
						$item = $this->getInventory()->getItemInHand();
						if($target instanceof Sheep and $item instanceof Shears){
							if(!$target->hasWool()){
								break;
							}
							if($this->isSurvival()){
								$item->useOn($target);
							}
							$target->sethasWool(false);
							foreach($target->getDrops() as $item){
								$target->getLevel()->dropItem($target, $item);
							}
							break;
						}

						if($target->isBaby()){
							// feeding babies only speeds up growth, not implemented (no instant grow-up)
							break;
						}

						// breeding requires holding the matching food (SEC-013)
						if($target instanceof Sheep or $target instanceof Cow or $target instanceof Mooshroom){
							$breedFood = Item::WHEAT;
						}elseif($target instanceof Pig){
							$breedFood = Item::CARROT;
						}elseif($target instanceof Chicken){
							$breedFood = Item::WHEAT_SEEDS;
						}else{
							// no breeding mapping for this Animal subclass: fall through to attack handling (original behavior)
							break;
						}

						if($item->getId() !== $breedFood or $item->getCount() < 1){
							break;
						}

						if($target->isInLove()){
							// 已处于求爱状态：不再重复喂食刷新 love 计时（对齐原版繁殖冷却语义）
							break;
						}

						$target->setInLove(true);
						if($this->isSurvival()){
							if($item->getCount() > 1){
								$this->inventory->setItemInHand(Item::get($item->getId(), $item->getDamage(), $item->getCount() - 1));
							}else{
								$this->inventory->setItemInHand(Item::get(Item::AIR, 0, 1));
							}
						}
					}
					break;
				}

				if($target instanceof Entity and $this->getGamemode() !== Player::VIEW and $this->isAlive() and $target->isAlive()){
					if($target instanceof DroppedItem or $target instanceof Arrow){
						$this->kick("Attempting to attack an invalid entity");
						$this->server->getLogger()->warning($this->getServer()->getLanguage()->translateString("pocketmine.player.invalidEntity", [$this->getName()]));
						break;
					}

					$item = $this->inventory->getItemInHand();
					$damageTable = [
						Item::WOODEN_SWORD => 4,
						Item::GOLD_SWORD => 4,
						Item::STONE_SWORD => 5,
						Item::IRON_SWORD => 6,
						Item::DIAMOND_SWORD => 7,

						Item::WOODEN_AXE => 3,
						Item::GOLD_AXE => 3,
						Item::STONE_AXE => 3,
						Item::IRON_AXE => 5,
						Item::DIAMOND_AXE => 6,

						Item::WOODEN_PICKAXE => 2,
						Item::GOLD_PICKAXE => 2,
						Item::STONE_PICKAXE => 3,
						Item::IRON_PICKAXE => 4,
						Item::DIAMOND_PICKAXE => 5,

						Item::WOODEN_SHOVEL => 1,
						Item::GOLD_SHOVEL => 1,
						Item::STONE_SHOVEL => 2,
						Item::IRON_SHOVEL => 3,
						Item::DIAMOND_SHOVEL => 4,
					];
					$damageBase = isset($damageTable[$item->getId()]) ? $damageTable[$item->getId()] : 1;
					
					foreach($item->getEnchantments() as $Enchantment){
						if($Enchantment->getId() == 9){ //TYPE_WEAPON_SHARPNESS
							$damageBase += ($Enchantment->getLevel() * 1.25);
						}
					}
					$damage = [
						EntityDamageEvent::MODIFIER_BASE => $damageBase,
					];

					// 攻击冷却限制，防止同 tick 多次攻击
					$now = microtime(true);
					if(($now - ($this->lastAttackTime ?? 0)) < $this->server->attackCooldown){
						break;
					}
					$this->lastAttackTime = $now;

					if(!$this->canInteract($target, 6)){
						$cancelled = true;
					}elseif($target instanceof Player){
						if(($target->getGamemode() & 0x01) > 0){
							break;
						}elseif($this->server->getConfigBoolean("pvp") !== true or $this->server->getDifficulty() === 0){
							$cancelled = true;
						}
					}

					$ev = new EntityDamageByEntityEvent($this, $target, EntityDamageEvent::CAUSE_ENTITY_ATTACK, $damage);
					if($cancelled){
						$ev->setCancelled();
					}

					// 反作弊攻击检测
					if(!$ev->isCancelled() and $this->server->getAntiCheat()->isEnabled()){
						$this->server->getAntiCheat()->onPlayerAttack($this, $target, $ev);
						if($ev->isCancelled()){
							if($item->isTool() and $this->isSurvival()){
								$this->inventory->sendContents($this);
							}
							break;
						}
					}

					if($target->attack($ev->getFinalDamage(), $ev) === true){
						$ev->useArmors();
					}

					if($ev->isCancelled()){
						if($item->isTool() and $this->isSurvival()){
							$this->inventory->sendContents($this);
						}
						break;
					}

					// Fire Aspect: only applied after the attack actually lands
					// (cooldown drop, distance cancellation and event cancellation all break before this point)
					foreach($item->getEnchantments() as $Enchantment){
						if($Enchantment->getId() == 13){ //TYPE_WEAPON_FIRE_ASPECT
							if(!$this->hasEffect(Effect::FIRE_RESISTANCE)){
								$target->setOnFire(5 * $Enchantment->getLevel());
							}
						}
					}

					if($item->isTool() and $this->isSurvival()){
						if($item->useOn($target) and $item->getDamage() >= $item->getMaxDurability()){
							$this->inventory->setItemInHand(Item::get(Item::AIR, 0, 1));
						}else{
							$this->inventory->setItemInHand($item);
						}
					}
				}


				break;
			case ProtocolInfo::ANIMATE_PACKET:
				if($this->spawned === false or !$this->isAlive()){
					break;
				}

				$this->server->getPluginManager()->callEvent($ev = new PlayerAnimationEvent($this, $packet->action));
				if($ev->isCancelled()){
					break;
				}

				$pk = new AnimatePacket();
				$pk->eid = $this->getId();
				$pk->action = $ev->getAnimationType();
				Server::broadcastPacket($this->getViewers(), $pk);
				break;
			case ProtocolInfo::SET_HEALTH_PACKET: //Not used
				break;
			case ProtocolInfo::ENTITY_EVENT_PACKET:
				if($this->spawned === false or $this->blocked === true or !$this->isAlive()){
					break;
				}
				$this->craftingType = 0;

				$this->setDataFlag(self::DATA_FLAGS, self::DATA_FLAG_ACTION, false); //TODO: check if this should be true

				switch($packet->event){
					case EntityEventPacket::USE_ITEM: //Eating
						if($this->isProtocol011Player()){
							if($this->lastEat !== PHP_INT_MAX and $this->shouldLegacy011UseDirectFoodConsume($this->inventory->getItemInHand())){
								$this->consumeProtocol011FoodInHand($this->inventory->getItemInHand());
							}else{
								$this->inventory->sendHeldItem($this);
							}
							$this->lastEat = PHP_INT_MAX;
							break;
						}
						//SEC-014: 限速检查移入 eatFoodInHand()（按包频率记录 lastEat），
						//此处不再依赖 lastEat 判定，动画包（START_EATING/RELEASE）缺失也能限速
						$this->eatFoodInHand();
						break;
				}
				break;
			case ProtocolInfo::DROP_ITEM_PACKET:
				if($this->spawned === false or $this->blocked === true or !$this->isAlive()){
					break;
				}

				$slot = $this->inventory->first($packet->item);
				if($slot == -1){
					$this->inventory->sendContents($this);
					break;
				}
				$dropItem = $this->inventory->getItem($slot);
				if($dropItem->getId() === 0 or $dropItem->getCount() <= 0){
					$this->inventory->sendContents($this);
					break;
				}
				$ev = new PlayerDropItemEvent($this, $dropItem);
				$this->server->getPluginManager()->callEvent($ev);
				if($ev->isCancelled()){
					$this->inventory->sendSlot($slot, $this);
					break;
				}

				$this->inventory->remove($dropItem);
				//$this->inventory->setItemInHand(Item::get(Item::AIR, 0, 1));
				$motion = $this->getDirectionVector()->multiply(0.4);

				$this->level->dropItem($this->add(0, 1.3, 0), $dropItem, $motion, 40);

				$this->setDataFlag(self::DATA_FLAGS, self::DATA_FLAG_ACTION, false);
				break;
			case ProtocolInfo::TEXT_PACKET:
				if($this->spawned === false or !$this->isAlive()){
					break;
				}
				$this->craftingType = 0;
				if($packet->type === TextPacket::TYPE_CHAT){
					$packet->message = (string) $packet->message;
					$result = strpos($packet->message, $this->getNameTag());
					$packet->message = TextFormat::clean($packet->message, $this->removeFormat);
					foreach(explode("\n", $packet->message) as $message){
						if(trim($message) != "" and strlen($message) <= 255 and $this->messageCounter-- > 0){
							$ev = new PlayerCommandPreprocessEvent($this, $message);

							if(mb_strlen($ev->getMessage(), "UTF-8") > 320){
								$ev->setCancelled();
							}
							$this->server->getPluginManager()->callEvent($ev);

							if($ev->isCancelled()){
								break;
							}
							if(substr($ev->getMessage(), 0, 1) === "/"){ //Command
								Timings::$playerCommandTimer->startTiming();
								$this->server->dispatchCommand($ev->getPlayer(), substr($ev->getMessage(), 1));
								Timings::$playerCommandTimer->stopTiming();
								if(!$this->connected){
									break;
								}
							}else{
								$this->server->getPluginManager()->callEvent($ev = new PlayerChatEvent($this, $ev->getMessage()));
								if(!$ev->isCancelled()){
									$this->server->broadcastMessage($this->getServer()->getLanguage()->translateString($ev->getFormat(), [
										$ev->getPlayer()->getDisplayName(),
										$ev->getMessage()
									]), $ev->getRecipients());
								}
							}
						}
					}
				}
				break;
			case ProtocolInfo::CONTAINER_SET_CONTENT_PACKET:
				if($this->spawned === false or !$this->isAlive()){
					break;
				}
				$this->handleProtocol011CraftingContentPacket($packet);
				break;
			case ProtocolInfo::CONTAINER_CLOSE_PACKET:
				if($this->spawned === false or $packet->windowid === 0){
					break;
				}
				$this->craftingType = 0;
				$this->resetProtocol011CraftingTableState();
				$this->currentTransaction = null;
				if(isset($this->windowIndex[$packet->windowid])){
					if($this->windowIndex[$packet->windowid] instanceof EnchantInventory){
						$this->updateExperience();
					}
					$this->server->getPluginManager()->callEvent(new InventoryCloseEvent($this->windowIndex[$packet->windowid], $this));
					$this->removeWindow($this->windowIndex[$packet->windowid]);
				}else{
					unset($this->windowIndex[$packet->windowid]);
				}
				break;

			case ProtocolInfo::CRAFTING_EVENT_PACKET:
				if($this->spawned === false or !$this->isAlive()){
					break;
				}
				/*}elseif(!isset($this->windowIndex[$packet->windowId])){
					$this->inventory->sendContents($this);
					$pk = new ContainerClosePacket();
					$pk->windowid = $packet->windowId;
					$this->dataPacket($pk);
					break;
				*/
				$recipe = $this->server->getCraftingManager()->getRecipe($packet->id);
				if($this->usingAnvil and ($this->windowIndex[$packet->windowId] ?? null) instanceof AnvilInventory){
					$anvilInventory = $this->windowIndex[$packet->windowId] ?? null;
					if($anvilInventory === null){
						foreach($this->windowIndex as $window){
							if($window instanceof AnvilInventory){
								$anvilInventory = $window;
								break;
							}
						}
						if($anvilInventory === null){ //If it's _still_ null, then the player doesn't have a valid anvil window, cannot proceed.
							$this->getServer()->getLogger()->debug("Couldn't find an anvil window for ".$this->getName().", exiting");
							$this->inventory->sendContents($this);
							break;
						}
					}
					if($anvilInventory->hasPendingOperation() and !$anvilInventory->finishRename($this, $packet->type)){
						$this->getServer()->getLogger()->debug($this->getName()." failed to finish an anvil operation");
						$this->inventory->sendContents($this);
						$this->inventory->sendArmorContents($this);
						$anvilInventory->sendContents($this);
					}
					break;
				}elseif(($recipe instanceof BigShapelessRecipe or $recipe instanceof BigShapedRecipe) and $this->craftingType === 0){
					$this->server->getLogger()->debug("Received big crafting recipe from ".$this->getName()." with no crafting table open");
					$this->inventory->sendContents($this);
					break;
				}elseif($recipe === null){
					$this->server->getLogger()->debug("Null (unknown) crafting recipe received from ".$this->getName()." for ".($packet->output[0] ?? "unknown"));
					$this->inventory->sendContents($this);
					break;
				}
				
				if($recipe === null or (($recipe instanceof BigShapelessRecipe or $recipe instanceof BigShapedRecipe) and $this->craftingType === 0)){
					$this->inventory->sendContents($this);
					break;
				}

				/** @var Item $item */
				foreach($packet->input as $i => $item){
					if($item->getDamage() === -1 or $item->getDamage() === 0xffff){
						$item->setDamage(null);
					}

					if($i < 9 and $item->getId() > 0){
						$item->setCount(1);
					}
				}

				$canCraft = true;

				$gridInput = $packet->input;

				if($recipe instanceof ShapedRecipe){
					for($x = 0; $x < 3 and $canCraft; ++$x){
						for($y = 0; $y < 3; ++$y){
							$item = $gridInput[$y * 3 + $x] ?? Item::get(Item::AIR);
							$ingredient = $recipe->getIngredient($x, $y);
							if($item->getCount() > 0 and $item->getId() > 0){
								if($ingredient == null){
									$canCraft = false;
									break;
								}
								if($ingredient->getId() != 0 and !$ingredient->deepEquals($item, $ingredient->getDamage() !== null, $ingredient->getCompoundTag() !== null)){
									$canCraft = false;
									break;
								}

							}elseif($ingredient !== null and $ingredient->getId() !== Item::AIR){
								//SEC-006: required ingredient cell present in recipe but client reported AIR/missing
								//-> cannot craft, prevents the "empty-slot bypass" item dupe
								$canCraft = false;
								break;
							}
						}
					}
				}elseif($recipe instanceof ShapelessRecipe){
					$needed = $recipe->getIngredientList();

					if(count($gridInput) > 0){
						for($x = 0; $x < 3 and $canCraft; ++$x){
							for($y = 0; $y < 3; ++$y){
								$item = clone ($gridInput[$y * 3 + $x] ?? Item::get(Item::AIR));

								foreach($needed as $k => $n){
									if($n->deepEquals($item, $n->getDamage() !== null, $n->getCompoundTag() !== null)){
										$remove = min($n->getCount(), $item->getCount());
										$n->setCount($n->getCount() - $remove);
										$item->setCount($item->getCount() - $remove);

										if($n->getCount() === 0){
											unset($needed[$k]);
										}
									}
								}

								if($item->getCount() > 0){
									$canCraft = false;
									break;
								}
							}
						}

						if(count($needed) > 0){
							$canCraft = false;
						}
					}
				}else{
					$canCraft = false;
				}

				/** @var Item[] $ingredients */
				if($recipe instanceof ShapedRecipe and count($gridInput) > 0){
					//SEC-006 defense in depth: deduct ingredients according to the recipe's
					//own ingredient map instead of trusting the client-reported grid,
					//so a crafted item always consumes every material the recipe needs.
					//注意：配方里的 count 是整份配方的总数（熔炉 = 8 个圆石），
					//不能直接当成每个格子的需求量，否则 8 格 x8 会要求 64 个圆石。
					$ingredients = $recipe->getIngredientList();
				}else{
					$ingredients = $gridInput;
				}
				if(count($ingredients) === 0){
					//Win10/PC 客户端不在合成事件里携带合成格物品, 用配方定义兜底
					$ingredients = [];
					if($recipe instanceof ShapedRecipe){
						$ingredients = $recipe->getIngredientList();
					}elseif($recipe instanceof ShapelessRecipe){
						foreach($recipe->getIngredientList() as $ingredient){
							for($c = 0; $c < $ingredient->getCount(); ++$c){
								$copy = clone $ingredient;
								$copy->setCount(1);
								$ingredients[] = $copy;
							}
						}
					}
				}
				$result = $packet->output[0] ?? null;
				if($result === null){
					$result = $recipe->getResult();
				}

				if(!$canCraft or !$recipe->getResult()->deepEquals($result)){
					$this->server->getLogger()->debug("Unmatched recipe " . $recipe->getId() . " from player " . $this->getName() . ": expected " . $recipe->getResult() . ", got " . $result . ", using: " . implode(", ", $ingredients));
					$this->inventory->sendContents($this);
					break;
				}

				$used = array_fill(0, $this->inventory->getSize(), 0);

				foreach($ingredients as $ingredient){
					$slot = -1;
					//SEC-006: respect the ingredient's own count. Single-cell multi-count
					//recipes (e.g. SNOW_LAYER = one cell of 3x SNOW_BLOCK) must consume
					//the full count, otherwise 1 placed item yields N crafted results.
					//Server recipe is authoritative; the client grid only needs to match
					//type (deepEquals does not compare counts), so deduct $need per cell.
					$need = max(1, (int) $ingredient->getCount());
					foreach($this->inventory->getContents() as $index => $i){
						if($ingredient->getId() !== 0 and $ingredient->deepEquals($i, $ingredient->getDamage() !== null) and ($i->getCount() - $used[$index]) >= $need){
							$slot = $index;
							$used[$index] += $need;
							break;
						}
					}

					if($ingredient->getId() !== 0 and $slot === -1){
						$canCraft = false;
						break;
					}
				}

				if(!$canCraft){
					$this->server->getLogger()->debug("Unmatched recipe " . $recipe->getId() . " from player " . $this->getName() . ": client does not have enough items, using: " . implode(", ", $ingredients));
					$this->inventory->sendContents($this);
					break;
				}

				$this->server->getPluginManager()->callEvent($ev = new CraftItemEvent($this, $ingredients, $recipe));

				if($ev->isCancelled()){
					$this->inventory->sendContents($this);
					break;
				}

				foreach($used as $slot => $count){
					if($count === 0){
						continue;
					}

					$item = $this->inventory->getItem($slot);

					if($item->getCount() > $count){
						$newItem = clone $item;
						$newItem->setCount($item->getCount() - $count);
					}else{
						$newItem = Item::get(Item::AIR, 0, 0);
					}

					$this->inventory->setItem($slot, $newItem);
				}

				//Win10 Java式客户端本地乐观合成: 结果已在鼠标上, 服务端若 addItem 会与
				//客户端放置形成双份. 因此空 input 合成改为: 只扣原料, 记录结果, 放行客户端
				//的"一次"结果放置(见 CONTAINER_SET_SLOT), 原料+结果数量守恒且不双份.
				if(count($gridInput) === 0){
					$this->lastCraftResult = $recipe->getResult();
					$this->lastCraftTime = microtime(true);
				}else{
					$extraItem = $this->inventory->addItem($recipe->getResult());
					if(count($extraItem) > 0){
						foreach($extraItem as $item){
							$this->level->dropItem($this, $item);
						}
					}
				}

				switch($recipe->getResult()->getId()){
					case Item::WORKBENCH:
						$this->awardAchievement("buildWorkBench");
						break;
					case Item::WOODEN_PICKAXE:
						$this->awardAchievement("buildPickaxe");
						break;
					case Item::FURNACE:
						$this->awardAchievement("buildFurnace");
						break;
					case Item::WOODEN_HOE:
						$this->awardAchievement("buildHoe");
						break;
					case Item::BREAD:
						$this->awardAchievement("makeBread");
						break;
					case Item::CAKE:
						//TODO: detect complex recipes like cake that leave remains
						$this->awardAchievement("bakeCake");
						$this->inventory->addItem(Item::get(Item::BUCKET, 0, 3));
						break;
					case Item::STONE_PICKAXE:
					case Item::GOLD_PICKAXE:
					case Item::IRON_PICKAXE:
					case Item::DIAMOND_PICKAXE:
						$this->awardAchievement("buildBetterPickaxe");
						break;
					case Item::WOODEN_SWORD:
						$this->awardAchievement("buildSword");
						break;
					case Item::DIAMOND:
						$this->awardAchievement("diamond");
						break;
				}

				break;

			case ProtocolInfo::CONTAINER_SET_SLOT_PACKET:
				if($this->spawned === false or $this->blocked === true or !$this->isAlive()){
					break;
				}

				if($packet->slot < 0){
					break;
				}
				if($packet->windowid === 0){ //Our inventory
					if($packet->slot >= $this->inventory->getSize()){
						break;
					}
					//Win10 Java式客户端本地乐观合成: 结果已在鼠标上, 服务端只扣原料未
					//addItem. 客户端放置合成结果(与记录的 id/damage 相同, 且该槽数量
					//增加量等于结果数量)时放行一次, 使其作为结果的唯一来源, 不双份.
					if($this->lastCraftResult !== null and (microtime(true) - $this->lastCraftTime) < 2
						and $packet->item->getId() > 0
						and $packet->item->getDamage() === $this->lastCraftResult->getDamage()
						and $packet->item->deepEquals($this->lastCraftResult)){
						$cur = $this->inventory->getItem($packet->slot);
						$delta = $packet->item->getCount() - ($cur->getId() === $packet->item->getId() ? $cur->getCount() : 0);
						if($delta === $this->lastCraftResult->getCount()){
							$this->lastCraftResult = null;
							if(!$this->inventory->setItem($packet->slot, $packet->item)){
								$this->inventory->sendContents($this);
							}
							break;
						}
					}
					$sourceItem = $this->inventory->getItem($packet->slot);
					$targetItem = $packet->item instanceof Item ? $this->normalizeLegacyContainerClientItem($sourceItem, $packet->item) : $packet->item;
					$transaction = new BaseTransaction($this->inventory, $packet->slot, $sourceItem, $targetItem);
				}elseif($packet->windowid === ContainerSetContentPacket::SPECIAL_ARMOR){ //Our armor
					if($packet->slot >= 4){
						break;
					}

					$sourceItem = $this->inventory->getArmorItem($packet->slot);
					$targetItem = $packet->item instanceof Item ? $this->normalizeLegacyContainerClientItem($sourceItem, $packet->item) : $packet->item;
					$transaction = new BaseTransaction($this->inventory, $packet->slot + $this->inventory->getSize(), $sourceItem, $targetItem);
				}elseif(isset($this->windowIndex[$packet->windowid])){
					$this->craftingType = 0;
					$inv = $this->windowIndex[$packet->windowid];

					/** @var $packet \pocketmine\network\protocol\ContainerSetSlotPacket */
					if($inv instanceof EnchantInventory and $packet->item->hasEnchantments()){
						$inv->onEnchant($this, $inv->getItem($packet->slot), $packet->item);
					}

					if($inv instanceof VillagerTradeInventory){
						$this->currentTransaction = null;
						$result = $inv->handlePlayerClick($this, $packet->slot);
						if($this->getWindowId($inv) !== -1){
							$inv->sendContents($this);
						}
						$this->inventory->sendContents($this);
						$this->inventory->sendHeldItem($this);
						break;
					}

					if($this->usingAnvil and ($this->windowIndex[$packet->windowid] ?? null) instanceof AnvilInventory){
						$anvilInventory = $this->windowIndex[$packet->windowid] ?? null;
						if($anvilInventory === null){
							foreach($this->windowIndex as $window){
								if($window instanceof AnvilInventory){
									$anvilInventory = $window;
									break;
								}
							}
							if($anvilInventory === null){ //If it's _still_ null, then the player doesn't have a valid anvil window, cannot proceed.
								$this->getServer()->getLogger()->debug("Couldn't find an anvil window for ".$this->getName().", exiting");
								$this->inventory->sendContents($this);
								break;
							}
						}
						if($packet->slot === $anvilInventory->getResultSlotIndex() and $packet->item->getId() === Item::AIR and $anvilInventory->isResultTakePending()){
							if(!$anvilInventory->finishRename($this, 0)){
								$this->inventory->sendContents($this);
								$this->inventory->sendArmorContents($this);
								$anvilInventory->sendContents($this);
							}
							break;
						}
						if($packet->slot === $anvilInventory->getResultSlotIndex() and $packet->item->getId() === Item::AIR and $anvilInventory->hasPendingOperation()){
							break;
						}
						$result = $anvilInventory->onRename($this, $packet->slot, $anvilInventory->getItem($packet->slot), $packet->item);
						if($packet->slot === $anvilInventory->getResultSlotIndex() and $anvilInventory->isResultTakePending() and $result === true){
							if(!$anvilInventory->finishRename($this, 0)){
								$this->inventory->sendContents($this);
								$this->inventory->sendArmorContents($this);
								$anvilInventory->sendContents($this);
							}
							break;
						}
						if($packet->slot === $anvilInventory->getResultSlotIndex() and $result === true){
							break;
						}
						if($result === 2){
							break;
						}
					}
					$sourceItem = $inv->getItem($packet->slot);
					$targetItem = $packet->item instanceof Item ? $this->normalizeLegacyContainerClientItem($sourceItem, $packet->item) : $packet->item;
					$transaction = new BaseTransaction($inv, $packet->slot, $sourceItem, $targetItem);
				}else{
					break;
				}

				if($transaction->getSourceItem()->deepEquals($transaction->getTargetItem(), true, true, true)){ //No changes!
					//No changes, just a local inventory update sent by the server
					break;
				}


				if($this->currentTransaction === null or $this->currentTransaction->getCreationTime() < (microtime(true) - $this->server->transactionTimeout)){
					if($this->currentTransaction !== null){
						foreach($this->currentTransaction->getInventories() as $inventory){
							if($inventory instanceof PlayerInventory){
								$inventory->sendArmorContents($this);
							}
							$inventory->sendContents($this);
						}
					}
					$this->currentTransaction = new SimpleTransactionGroup($this);
				}

				$this->currentTransaction->addTransaction($transaction);

				if($this->currentTransaction->canExecute()){
					$group = $this->currentTransaction;
					$this->currentTransaction = null;
					$achievements = [];
					foreach($group->getTransactions() as $ts){
						$inv = $ts->getInventory();
						if($inv instanceof FurnaceInventory){
							if($ts->getSlot() === 2){
								switch($inv->getResult()->getId()){
									case Item::IRON_INGOT:
										$achievements[] = "acquireIron";
										break;
								}
							}
						}
					}

					if($group->execute()){
						foreach($achievements as $a){
							$this->awardAchievement($a);
						}
					}
				}
				break;
			case ProtocolInfo::BLOCK_ENTITY_DATA_PACKET:
				if($this->spawned === false or $this->blocked === true or !$this->isAlive()){
					break;
				}
				$this->craftingType = 0;

				$pos = new Vector3($packet->x, $packet->y, $packet->z);
				if($pos->distanceSquared($this) > $this->server->interactDistance ** 2){
					break;
				}

				$t = $this->level->getTile($pos);
				if($t instanceof Sign){
					$namedtag = (string) $packet->namedtag;
					if(strlen($namedtag) > 1024){ //sign NBT is at most 4 lines x 16 chars; reject oversized payloads
						break;
					}
					try{
						$nbt = new NBT(NBT::LITTLE_ENDIAN);
						$nbt->read($namedtag);
						$nbt = $nbt->getData();
						if($nbt["id"] !== Tile::SIGN){
							$t->spawnTo($this);
						}else{
							$ev = new SignChangeEvent($t->getBlock(), $this, [
								TextFormat::clean((string) $nbt["Text1"], $this->removeFormat),
								TextFormat::clean((string) $nbt["Text2"], $this->removeFormat),
								TextFormat::clean((string) $nbt["Text3"], $this->removeFormat),
								TextFormat::clean((string) $nbt["Text4"], $this->removeFormat)
							]);

							if(!isset($t->namedtag->Creator) or $t->namedtag["Creator"] !== $this->getRawUniqueId()){
								$ev->setCancelled();
							}else{
								foreach($ev->getLines() as $line){
									if(mb_strlen((string) $line, "UTF-8") > 16){
										$ev->setCancelled();
									}
								}
							}

							$this->server->getPluginManager()->callEvent($ev);

							if(!$ev->isCancelled()){
								$t->setText($ev->getLine(0), $ev->getLine(1), $ev->getLine(2), $ev->getLine(3));
							}else{
								$t->spawnTo($this);
							}
						}
					}catch(\Throwable $e){ //malformed NBT: don't spam logs; outer malformed-packet handling provides the backstop
						$this->server->getLogger()->logException($e);
						break;
					}
				}
				break;
			default:
				break;
		}

		$timings->stopTiming();
	}


	/**
	 * Kicks a player from the server
	 *
	 * @param string $reason
	 * @param bool   $isAdmin
	 *
	 * @return bool
	 */
	public function kick($reason = "", $isAdmin = true){
		$this->server->getPluginManager()->callEvent($ev = new PlayerKickEvent($this, $reason, $this->getLeaveMessage()));
		if(!$ev->isCancelled()){
			if($isAdmin){
				$message = "被踢出服务器" . ($reason !== "" ? " 原因: " . $reason : "");
			}else{
				if($reason === ""){
					$message = "disconnectionScreen.noReason";
				}else{
					$message = $reason;
				}
			}
			$this->close($ev->getQuitMessage(), $message);

			return true;
		}

		return false;
	}

	/**
	 * Sends a direct chat message to a player
	 *
	 * @param string|TextContainer $message
	 * @return bool
	 */
	public function sendMessage($message){

		if($message instanceof TextContainer){

			if($message instanceof TranslationContainer){
				$this->sendTranslation($message->getText(), $message->getParameters());
				return false;
			}

			$message = $message->getText();

		}
		
		$mes = explode("\n", $this->server->getLanguage()->translateString($message));
		$replaceCount = 1;
		$mes = str_ireplace(
			'###@@@DEFlevelnameDEF',
			$this->getLevel()->getName(),
			$mes,
			$replaceCount
		);
		//微笑
		$mes = str_ireplace(
			'/wx',
			'§a~/(^v^)\~§f',
			$mes,
			$replaceCount
		);
		//生气
		$mes = str_ireplace(
			'/sq',
			'§4┗|｀O′|┛§f',
			$mes,
			$replaceCount
		);
		//惊讶
		$mes = str_ireplace(
			'/jy',
			'§e（⊙ｏ⊙）§f',
			$mes,
			$replaceCount
		);
		//瞪眼
		$mes = str_ireplace(
			'/dy',
			'§c(⓿_⓿)§f',
			$mes,
			$replaceCount
		);
		//伤心
		$mes = str_ireplace(
			'/sx',
			'§c(┬┬__┬┬)§f',
			$mes,
			$replaceCount
		);

		foreach($mes as $m){
			if($m !== ""){
				$this->server->getPluginManager()->callEvent($ev = new PlayerTextPreSendEvent($this, $m, PlayerTextPreSendEvent::MESSAGE));
				if(!$ev->isCancelled()){
					$pk = new TextPacket();
					$pk->type = TextPacket::TYPE_RAW;
					$pk->message = $ev->getMessage();
					$this->dataPacket($pk);
				}
			}
		}

		return true;
	}

	public function sendTranslation($message, array $parameters = []){
		$pk = new TextPacket();
		if(!$this->server->isLanguageForced()){
			$pk->type = TextPacket::TYPE_TRANSLATION;
			$pk->message = $this->server->getLanguage()->translateString($message, $parameters, "pocketmine.");
			foreach($parameters as $i => $p){
				$parameters[$i] = $this->server->getLanguage()->translateString($p, $parameters, "pocketmine.");
			}
			$pk->parameters = $parameters;
		}else{
			$pk->type = TextPacket::TYPE_RAW;
			$pk->message = $this->server->getLanguage()->translateString($message, $parameters);
		}

		$ev = new PlayerTextPreSendEvent($this, $pk->message, PlayerTextPreSendEvent::TRANSLATED_MESSAGE);
		$this->server->getPluginManager()->callEvent($ev);
		if(!$ev->isCancelled()){
			$this->dataPacket($pk);
			return true;
		}
		return false;
	}

	public function sendPopup($message, $subtitle = ""){
		$ev = new PlayerTextPreSendEvent($this, $message, PlayerTextPreSendEvent::POPUP);
		$this->server->getPluginManager()->callEvent($ev);
		if(!$ev->isCancelled()){
			$pk = new TextPacket();
			$pk->type = TextPacket::TYPE_POPUP;
			$pk->source = $message;
			$pk->message = $subtitle;
			$this->dataPacket($pk);
			return true;
		}
		return false;
	}

	/**
	 * Note for plugin developers: Do NOT use this function anymore, it's deprecated
	 * and only for legacy reasons there is a redirect to sendPopup()
	 *
	 * @deprecated
	 *
	 * @param $message
	 * @return bool
	 */
	public function sendTip($message){
		if($this->protocol >= ProtocolInfo::CURRENT_PROTOCOL){
			return $this->sendPopup($message);//fix for 0.14.2 +
		}
		$ev = new PlayerTextPreSendEvent($this, $message, PlayerTextPreSendEvent::TIP);
		$this->server->getPluginManager()->callEvent($ev);
		if(!$ev->isCancelled()){
			$pk = new TextPacket();
			$pk->type = TextPacket::TYPE_TIP;
			$pk->message = $message;
			$this->dataPacket($pk);
			return true;
		}
		return false;
	}

	/**
	 * @param string $tranferedTo
	 */
	public final function setTransferred($transferredTo = "") {
		if ($this->connected and !$this->closed) {
			foreach ($this->usedChunks as $index => $d) {
				Level::getXZ($index, $chunkX, $chunkZ);
				$this->level->unregisterChunkLoader($this, $chunkX, $chunkZ);
				unset($this->usedChunks[$index]);
			}

			$this->despawnFromAll();

			if ($this->loggedIn) {
				$this->server->removeOnlinePlayer($this);
			}

			$this->loggedIn = false;

			$this->server->getPluginManager()->unsubscribeFromPermission(Server::BROADCAST_CHANNEL_USERS, $this);
			$this->spawned = false;
			$this->server->getLogger()->info($this->getServer()->getLanguage()->translateString("pocketmine.player.transferred", [
				TextFormat::AQUA . $this->getName() . TextFormat::WHITE,
				$this->ip,
				$this->port,
				$transferredTo
			]));
			$this->hasTransferred = true;
		}
	}
	
	public function getPing(){
		return $this->ping;
	}

	public function setPing($ping){
		$this->ping = $ping;
	}

	/**
	 * Note for plugin developers: use kick() with the isAdmin
	 * flag set to kick without the "Kicked by admin" part instead of this method.
	 *
	 * @param string $message Message to be broadcasted
	 * @param string $reason Reason showed in console
	 * @param bool   $notify
	 */
	public final function close($message = "", $reason = "generic reason", $notify = true){
		

		if($this->connected and !$this->closed){
			if($notify and strlen((string) $reason) > 0){
				$pk = new DisconnectPacket;
				$pk->message = $reason;
				$pk->encode();
				$this->interface->putPacket($this, $pk, false, true);
			}

			//$this->setLinked();

			if($this->fishingHook instanceof FishingHook){
				$this->fishingHook->close();
				$this->fishingHook = null;
			}

			$this->removeEffect(Effect::HEALTH_BOOST);

			$this->connected = false;
			if(strlen($this->getName()) > 0){
				$this->server->getPluginManager()->callEvent($ev = new PlayerQuitEvent($this, $message, true));

				// 反作弊：清理玩家数据
				$ac = \pocketmine\anticheat\AntiCheat::getInstance();
				if($ac !== null){
					$ac->clearPlayerData($this->getName());
				}

				if($this->loggedIn === true and $ev->getAutoSave()){
					$this->save();
				}
			}

			foreach($this->server->getOnlinePlayers() as $player){
				if(!$player->canSee($this)){
					$player->showPlayer($this);
				}
			}
			$this->hiddenPlayers = [];

			foreach($this->windowIndex as $window){
				$this->removeWindow($window);
			}

			foreach($this->usedChunks as $index => $d){
				Level::getXZ($index, $chunkX, $chunkZ);
				$this->level->unregisterChunkLoader($this, $chunkX, $chunkZ);
				unset($this->usedChunks[$index]);
			}

			parent::close();

			$this->interface->close($this, $notify ? $reason : "");

			if($this->loggedIn){
				$this->server->removeOnlinePlayer($this);
			}

			$this->loggedIn = false;

			if(isset($ev) and $this->username != "" and $this->spawned !== false and $ev->getQuitMessage() != ""){
				if($this->server->playerMsgType === Server::PLAYER_MSG_TYPE_MESSAGE) $this->server->broadcastMessage($ev->getQuitMessage());
				elseif($this->server->playerMsgType === Server::PLAYER_MSG_TYPE_TIP) $this->server->broadcastTip(str_replace("@player", $this->getName(), $this->server->playerLogoutMsg));
				elseif($this->server->playerMsgType === Server::PLAYER_MSG_TYPE_POPUP) $this->server->broadcastPopup(str_replace("@player", $this->getName(), $this->server->playerLogoutMsg));
			}

			$this->server->getPluginManager()->unsubscribeFromPermission(Server::BROADCAST_CHANNEL_USERS, $this);
			$this->spawned = false;
			$this->server->getLogger()->info($this->getServer()->getLanguage()->translateString("pocketmine.player.logOut", [
				TextFormat::AQUA . $this->getName() . TextFormat::WHITE,
				$this->ip,
				$this->port,
				$this->getServer()->getLanguage()->translateString($reason)
			]));
			$this->windows = new \SplObjectStorage();
			$this->windowIndex = [];
			$this->usedChunks = [];
			$this->loadQueue = [];
			$this->hasSpawned = [];
			$this->spawnPosition = null;
			unset($this->buffer);
		}

		if($this->perm !== null){
			$this->perm->clearPermissions();
			$this->perm = null;
		}

		if($this->inventory !== null){
			$this->inventory = null;
			$this->currentTransaction = null;
		}

		$this->chunk = null;

		$this->server->removePlayer($this);
	}

	public function __debugInfo(){
		return [];
	}

	/**
	 * Handles player data saving
	 */
	public function save($async = false){
		if($this->closed){
			throw new \InvalidStateException("尝试保存已关闭的玩家");
		}

		parent::saveNBT();
		if($this->level instanceof Level){
			$this->namedtag->Level = new StringTag("Level", $this->level->getName());
			if($this->spawnPosition instanceof Position and $this->spawnPosition->getLevel() instanceof Level and $this->spawnPosition->getLevel()->getProvider() !== NULL){
				$this->namedtag["SpawnLevel"] = $this->spawnPosition->getLevel()->getName();
				$this->namedtag["SpawnX"] = (int) $this->spawnPosition->x;
				$this->namedtag["SpawnY"] = (int) $this->spawnPosition->y;
				$this->namedtag["SpawnZ"] = (int) $this->spawnPosition->z;
			}

			foreach($this->achievements as $achievement => $status){
				$this->namedtag->Achievements[$achievement] = new ByteTag($achievement, $status === true ? 1 : 0);
			}

			$this->namedtag["playerGameType"] = $this->gamemode;
			$this->namedtag["lastPlayed"] = new LongTag("lastPlayed", floor(microtime(true) * 1000));
			$this->namedtag["Hunger"] = new ShortTag("Hunger", $this->food);
			$this->namedtag["Health"] = new ShortTag("Health", $this->getHealth());
			$this->namedtag["MaxHealth"] = new ShortTag("MaxHealth", $this->getMaxHealth());
			$this->namedtag["Experience"] = new LongTag("Experience", $this->exp);
			$this->namedtag["ExpLevel"] = new LongTag("ExpLevel", $this->expLevel);

			if($this->username != "" and $this->namedtag instanceof CompoundTag){
				$this->server->saveOfflinePlayerData($this->username, $this->namedtag, $async);
			}
		}
	}

	/**
	 * Gets the username
	 *
	 * @return string
	 */
	public function getName(){
		return $this->username;
	}

	public function kill(){
		if(!$this->spawned){
			return;
		}

		$message = "death.attack.generic";

		$params = [
			$this->getDisplayName()
		];

		$cause = $this->getLastDamageCause();

		switch($cause === null ? EntityDamageEvent::CAUSE_CUSTOM : $cause->getCause()){
			case EntityDamageEvent::CAUSE_ENTITY_ATTACK:
				if($cause instanceof EntityDamageByEntityEvent){
					$e = $cause->getDamager();
					if($e instanceof Player){
						$message = "death.attack.player";
						$params[] = $e->getDisplayName();
						break;
					}elseif($e instanceof Living){
						$message = "death.attack.mob";
						$params[] = $e->getNameTag() !== "" ? $e->getNameTag() : $e->getName();
						break;
					}else{
						$params[] = "Unknown";
					}
				}
				break;
			case EntityDamageEvent::CAUSE_PROJECTILE:
				if($cause instanceof EntityDamageByEntityEvent){
					$e = $cause->getDamager();
					if($e instanceof Player){
						$message = "death.attack.arrow";
						$params[] = $e->getDisplayName();
					}elseif($e instanceof Living){
						$message = "death.attack.arrow";
						$params[] = $e->getNameTag() !== "" ? $e->getNameTag() : $e->getName();
						break;
					}else{
						$params[] = "Unknown";
					}
				}
				break;
			case EntityDamageEvent::CAUSE_SUICIDE:
				$message = "death.attack.generic";
				break;
			case EntityDamageEvent::CAUSE_VOID:
				$message = "death.attack.outOfWorld";
				break;
			case EntityDamageEvent::CAUSE_FALL:
				if($cause instanceof EntityDamageEvent){
					if($cause->getFinalDamage() > 2){
						$message = "death.fell.accident.generic";
						break;
					}
				}
				$message = "death.attack.fall";
				break;

			case EntityDamageEvent::CAUSE_SUFFOCATION:
				$message = "death.attack.inWall";
				break;

			case EntityDamageEvent::CAUSE_LAVA:
				$message = "death.attack.lava";
				break;

			case EntityDamageEvent::CAUSE_FIRE:
				$message = "death.attack.onFire";
				break;

			case EntityDamageEvent::CAUSE_FIRE_TICK:
				$message = "death.attack.inFire";
				break;

			case EntityDamageEvent::CAUSE_DROWNING:
				$message = "death.attack.drown";
				break;

			case EntityDamageEvent::CAUSE_CONTACT:
				if($cause instanceof EntityDamageByBlockEvent){
					if($cause->getDamager()->getId() === Block::CACTUS){
						$message = "death.attack.cactus";
					}
				}
				break;

			case EntityDamageEvent::CAUSE_BLOCK_EXPLOSION:
			case EntityDamageEvent::CAUSE_ENTITY_EXPLOSION:
				if($cause instanceof EntityDamageByEntityEvent){
					$e = $cause->getDamager();
					if($e instanceof Player){
						$message = "death.attack.explosion.player";
						$params[] = $e->getDisplayName();
					}elseif($e instanceof Living){
						$message = "death.attack.explosion.player";
						$params[] = $e->getNameTag() !== "" ? $e->getNameTag() : $e->getName();
						break;
					}
				}else{
					$message = "death.attack.explosion";
				}
				break;

			case EntityDamageEvent::CAUSE_MAGIC:
				$message = "death.attack.magic";
				break;

			case EntityDamageEvent::CAUSE_CUSTOM:
				break;

			default:

		}

		Entity::kill();

		$this->server->getPluginManager()->callEvent($ev = new PlayerDeathEvent($this, $this->getDrops(), new TranslationContainer($message, $params)));

		if(!$ev->getKeepInventory() and !$this->server->keepInventory and !$this->server->isWorldKeepInventoryEnabled($this->getLevel())){
			foreach($ev->getDrops() as $item){
				$this->level->dropItem($this, $item);
			}

			if($this->inventory !== null){
				$this->inventory->clearAll();
			}
		}

		if($this->server->expEnabled and (!$ev->getKeepExperience() and !$this->server->keepInventory) and !$this->server->isWorldKeepExperienceEnabled($this->getLevel())){
			$exp = $this->getExp();
			if($exp > 100) $exp = 100;
			$this->getLevel()->spawnXPOrb($this->add(0, 0.2, 0), $exp);
			$this->setExperienceAndLevel(0, 0);
		}

		if($ev->getDeathMessage() != ""){
			$this->server->broadcast($ev->getDeathMessage(), Server::BROADCAST_CHANNEL_USERS);
		}

		$pos = $this->getSpawn();

		if($this->server->netherEnabled){
			if($this->level == $this->server->netherLevel){
				$this->teleport($pos = $this->server->getDefaultLevel()->getSafeSpawn());
			}
		}

		$this->setHealth(0);

		// M4（BUG-002 审查）：死亡时重置 NoFall 累积状态，
		// 防止空中死亡后 stale fallDistance 在重生落地时被误判。
		if(($ac = $this->server->getAntiCheat()) !== null){
			if(($nofall = $ac->getCheck(\pocketmine\anticheat\check\NoFallCheck::class)) !== null){
				$nofall->resetFallState($this);
			}
		}

		$pk = new RespawnPacket();
		$pk->x = $pos->x;
		$pk->y = $pos->y;
		$pk->z = $pos->z;
		$this->dataPacket($pk);
	}

	public function setHealth($amount){
		parent::setHealth($amount);
		if($this->spawned === true){
			$this->foodTick = 0;
			$this->getAttributeMap()->getAttribute(Attribute::HEALTH)->setMaxValue($this->getMaxHealth())->setValue($amount, true);
		}
	}

	protected $movementSpeed = 0.1;

	/**
	 * Set movement speed to the player
	 *
	 * @param $amount
	 */
	public function setMovementSpeed($amount){
		$this->movementSpeed = $amount;
		$this->syncDepthStriderMovementSpeed();
	}

	/**
	 * Get movement speed of the player
	 *
	 * @return float
	 */
	public function getMovementSpeed(){
		return $this->movementSpeed;
	}

	protected $food = 20;

	protected $foodDepletion = 0;

	protected $foodEnabled = true;

	public function setFoodEnabled($enabled){
		$this->foodEnabled = $enabled;
	}

	public function getFoodEnabled(){
		return $this->foodEnabled;
	}

	public function setFood(float $amount){
		if(!$this->server->foodEnabled) $amount = 20;
		if($amount > 20) $amount = 20;
		if($amount < 0) $amount = 0;
		$this->server->getPluginManager()->callEvent($ev = new PlayerHungerChangeEvent($this, $amount));

		if($ev->isCancelled()) return false;

		$amount = $ev->getData();

		if($amount <= 6 && !($this->getFood() <= 6)){
			$this->setDataProperty(self::DATA_FLAG_SPRINTING, self::DATA_TYPE_BYTE, false);
		}elseif($amount > 6 && !($this->getFood() > 6)){
			$this->setDataProperty(self::DATA_FLAG_SPRINTING, self::DATA_TYPE_BYTE, true);
		}

		$this->food = $amount;
		if($this->getAttributeMap() !== null){
			$hunger = $this->getAttributeMap()->getAttribute(Attribute::HUNGER);
			if($hunger !== null){
				$hunger->setValue($amount);
			}
		}

		return true;
	}

	public function getFood() : float{
		return $this->food;
	}

	public function subtractFood($amount){
		if($this->getFood() - $amount <= 6 && !($this->getFood() <= 6)){
			$this->setDataProperty(self::DATA_FLAG_SPRINTING, self::DATA_TYPE_BYTE, false);
			//$this->removeEffect(Effect::SLOWNESS);
		}elseif($this->getFood() - $amount < 6 && !($this->getFood() > 6)){
			$this->setDataProperty(self::DATA_FLAG_SPRINTING, self::DATA_TYPE_BYTE, true);
			/*
			$effect = Effect::getEffect(Effect::SLOWNESS);
			$effect->setDuration(0x7fffffff);
			$effect->setAmplifier(2);
			$effect->setVisible(false);
			$this->addEffect($effect);
			*/
		}
		if($this->food - $amount < 0) return;
		$this->setFood($this->getFood() - $amount);
	}

	public function attack($damage, EntityDamageEvent $source){
		if(!$this->isAlive()){
			return false;
		}

		if($this->isCreative() and $source->getCause() !== EntityDamageEvent::CAUSE_SUICIDE and $source->getCause() !== EntityDamageEvent::CAUSE_VOID){
			$source->setCancelled();
		}elseif($this->allowFlight and $source->getCause() === EntityDamageEvent::CAUSE_FALL){
			$source->setCancelled();
		}

		parent::attack($damage, $source);

		if($source->isCancelled()){
			return false;
		}elseif($this->getLastDamageCause() === $source and $this->spawned){
			$pk = new EntityEventPacket();
			$pk->eid = 0;
			$pk->event = EntityEventPacket::HURT_ANIMATION;
			$this->dataPacket($pk);
		}
		return true;
	}

	public function sendPosition(Vector3 $pos, $yaw = null, $pitch = null, $mode = 0, array $targets = null){
		$yaw = $yaw === null ? $this->yaw : $yaw;
		$pitch = $pitch === null ? $this->pitch : $pitch;

		$pk = new MovePlayerPacket();
		$pk->eid = $this->getId();
		$pk->x = $pos->x;
		$pk->y = $pos->y + $this->getEyeHeight();
		$pk->z = $pos->z;
		$pk->bodyYaw = $yaw;
		$pk->pitch = $pitch;
		$pk->yaw = $yaw;
		$pk->mode = $mode;

		if($targets !== null){
			Server::broadcastPacket($targets, $pk);
		}else{
			$pk->eid = 0;
			$this->dataPacket($pk);
		}
	}

	protected function checkChunks(){
		if($this->chunk === null or ($this->chunk->getX() !== ((int) $this->x >> 4) or $this->chunk->getZ() !== ((int) $this->z >> 4))){
			if($this->chunk !== null){
				$this->chunk->removeEntity($this);
			}
			$this->chunk = $this->level->getChunk((int) $this->x >> 4, (int) $this->z >> 4, true);

			if(!$this->justCreated){
				$newChunk = $this->level->getChunkPlayers((int) $this->x >> 4, (int) $this->z >> 4);
				unset($newChunk[$this->getLoaderId()]);

				/** @var Player[] $reload */
				$reload = [];
				foreach($this->hasSpawned as $player){
					if(!isset($newChunk[$player->getLoaderId()])){
						$this->despawnFrom($player);
					}else{
						unset($newChunk[$player->getLoaderId()]);
						$reload[] = $player;
					}
				}

				foreach($newChunk as $player){
					$this->spawnTo($player);
				}
			}

			if($this->chunk === null){
				return;
			}

			$this->chunk->addEntity($this);
		}
	}

	protected function checkTeleportPosition(){
		if($this->teleportPosition !== null){
			$chunkX = (int) $this->teleportPosition->x >> 4;
			$chunkZ = (int) $this->teleportPosition->z >> 4;

			for($X = -1; $X <= 1; ++$X){
				for($Z = -1; $Z <= 1; ++$Z){
					if(!isset($this->usedChunks[$index = Level::chunkHash($chunkX + $X, $chunkZ + $Z)]) or $this->usedChunks[$index] === false){
						return false;
					}
				}
			}

			$this->sendPosition($this, null, null, 1);
			$this->spawnToAll();
			$this->forceMovement = $this->teleportPosition;
			$this->teleportPosition = null;

			return true;
		}

		return true;
	}

	/**
	 * @param Vector3|Position|Location $pos
	 * @param float                     $yaw
	 * @param float                     $pitch
	 *
	 * @return bool
	 */
	public function teleport(Vector3 $pos, $yaw = null, $pitch = null){
		if(!$this->isOnline()){
			return false;
		}

		$oldPos = $this->getPosition();
		if(parent::teleport($pos, $yaw, $pitch)){

			foreach($this->windowIndex as $window){
				if($window === $this->inventory){
					continue;
				}
				$this->removeWindow($window);
			}

			$this->teleportPosition = new Vector3($this->x, $this->y, $this->z);

			if(!$this->checkTeleportPosition()){
				$this->forceMovement = $oldPos;
			}else{
				$this->spawnToAll();
			}


			$this->resetFallDistance();
			$this->nextChunkOrderRun = 0;
			$this->newPosition = null;

			// 反作弊：传送进入豁免窗口
			if(($ac = $this->server->getAntiCheat()) !== null){
				$ac->onTeleport($this);
			}

			return true;
		}
		return false;
	}

	/**
	 * This method may not be reliable. Clients don't like to be moved into unloaded chunks.
	 * Use teleport() for a delayed teleport after chunks have been sent.
	 *
	 * @param Vector3 $pos
	 * @param float   $yaw
	 * @param float   $pitch
	 */
	public function teleportImmediate(Vector3 $pos, $yaw = null, $pitch = null){
		if(parent::teleport($pos, $yaw, $pitch)){

			foreach($this->windowIndex as $window){
				if($window === $this->inventory){
					continue;
				}
				$this->removeWindow($window);
			}

			$this->forceMovement = new Vector3($this->x, $this->y, $this->z);
			$this->sendPosition($this, $this->yaw, $this->pitch, 1);


			$this->resetFallDistance();
			$this->orderChunks();
			$this->nextChunkOrderRun = 0;
			$this->newPosition = null;

			// 反作弊：传送进入豁免窗口
			if(($ac = $this->server->getAntiCheat()) !== null){
				$ac->onTeleport($this);
			}
		}
	}


	/**
	 * @param Inventory $inventory
	 *
	 * @return int
	 */
	public function getWindowId(Inventory $inventory) : int{
		if($this->windows->contains($inventory)){
			return $this->windows[$inventory];
		}

		return -1;
	}

	/**
	 * Returns the created/existing window id
	 *
	 * @param Inventory $inventory
	 * @param int       $forceId
	 *
	 * @return int
	 */
	public function addWindow(Inventory $inventory, int $forceId = null) : int{
		if($this->windows->contains($inventory)){
			return $this->windows[$inventory];
		}

		if($forceId === null){
			$cnt = max(2, ++$this->windowCnt % 99);
			for($i = 0; $i < 98 and isset($this->windowIndex[$cnt]); ++$i){
				$this->windowCnt = $cnt = max(2, ++$this->windowCnt % 99);
			}
			if(isset($this->windowIndex[$cnt])){ //all 98 window ids in use: reuse the smallest free id instead of clobbering a live window
				for($cnt = 2; $cnt < 100 and isset($this->windowIndex[$cnt]); ++$cnt);
			}
			$this->windowCnt = $cnt;
		}else{
			$cnt = (int) $forceId;
		}
		$this->windowIndex[$cnt] = $inventory;
		$this->windows->attach($inventory, $cnt);
		if($inventory->open($this)){
			return $cnt;
		}else{
			$this->removeWindow($inventory);

			return -1;
		}
	}

	/**
	 * 0.12/0.13 交易完成后不能立即重开窗口，先完整关闭旧窗口（发包、
	 * 还原玩家背包临时槽位、移除假方块），再由调用方结束流程。
	 * 0.14 返回 false，继续使用原有 removeWindow + 延迟重开逻辑。
	 */
	public function closeLegacyVillagerTradeWindowLikeSimpleMenu(VillagerTradeInventory $inventory) : bool{
		if(!ProtocolCompatibility::isProtocol012((int) ($this->protocol ?? 0)) and !ProtocolCompatibility::isProtocol013((int) ($this->protocol ?? 0))){
			return false;
		}

		if($this->getWindowId($inventory) === -1){
			return false;
		}

		$this->removeWindow($inventory);

		return true;
	}

	public function removeWindow(Inventory $inventory){
		$inventory->close($this);
		if($this->windows->contains($inventory)){
			$id = $this->windows[$inventory];
			$this->windows->detach($this->windowIndex[$id]);
			unset($this->windowIndex[$id]);
		}
	}

	public function setMetadata($metadataKey, MetadataValue $metadataValue){
		$this->server->getPlayerMetadata()->setMetadata($this, $metadataKey, $metadataValue);
	}

	public function getMetadata($metadataKey){
		return $this->server->getPlayerMetadata()->getMetadata($this, $metadataKey);
	}

	public function hasMetadata($metadataKey){
		return $this->server->getPlayerMetadata()->hasMetadata($this, $metadataKey);
	}

	public function removeMetadata($metadataKey, Plugin $plugin){
		$this->server->getPlayerMetadata()->removeMetadata($this, $metadataKey, $plugin);
	}


	public function onChunkChanged(FullChunk $chunk){
		$this->loadQueue[Level::chunkHash($chunk->getX(), $chunk->getZ())] = abs(((int) $this->x >> 4) - $chunk->getX()) + abs(((int) $this->z >> 4) - $chunk->getZ());
	}

	public function onChunkLoaded(FullChunk $chunk){

	}

	public function onChunkPopulated(FullChunk $chunk){

	}

	public function onChunkUnloaded(FullChunk $chunk){

	}

	public function onBlockChanged(Vector3 $block){

	}

	public function getLoaderId(){
		return $this->loaderId;
	}

	public function isLoaderActive(){
		return $this->isConnected();
	}

	/**
	 * @param     $chunkX
	 * @param     $chunkZ
	 * @param     $payload
	 * @param int $ordering
	 * @return BatchPacket|FullChunkDataPacket
	 */
	public static function getChunkCacheFromData($chunkX, $chunkZ, $payload, $ordering = FullChunkDataPacket::ORDER_COLUMNS){
		$pk = new FullChunkDataPacket();
		$pk->chunkX = $chunkX;
		$pk->chunkZ = $chunkZ;
		$pk->order = $ordering;
		$pk->data = $payload;
		if(Network::$BATCH_THRESHOLD >= 0){
			$pk->encode();
			$batch = new BatchPacket();
			$batch->payload = zlib_encode(Binary::writeInt(strlen($pk->getBuffer())) . $pk->getBuffer(), ZLIB_ENCODING_DEFLATE, Server::getInstance()->networkCompressionLevel);
			$batch->encode();
			$batch->isEncoded = true;
			return $batch;
		}
		return $pk;
	}


}
