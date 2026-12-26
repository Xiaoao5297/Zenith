<?php

namespace pocketmine\inventory;

use pocketmine\entity\Entity;
use pocketmine\event\entity\EntityInventoryChangeEvent;
use pocketmine\event\inventory\InventoryOpenEvent;
use pocketmine\item\Item;
use pocketmine\network\Network;
use pocketmine\network\protocol\ContainerSetContentPacket;
use pocketmine\network\protocol\ContainerSetSlotPacket;
use pocketmine\Player;
use pocketmine\Server;
use pocketmine\tile\Tile;

abstract class BaseInventory implements Inventory{

	/** @var InventoryType */
	protected $type;
	/** @var int */
	protected $maxStackSize = Inventory::MAX_STACK;
	/** @var int */
	protected $size;
	/** @var string */
	protected $name;
	/** @var string */
	protected $title;
	/** @var Item[] */
	protected $slots = [];
	/** @var Player[] */
	protected $viewers = [];
	/** @var InventoryHolder */
	protected $holder;

	/**
	 * @param InventoryHolder $holder
	 * @param InventoryType   $type
	 * @param Item[]          $items
	 * @param int             $overrideSize
	 * @param string          $overrideTitle
	 */
	public function __construct(InventoryHolder $holder, InventoryType $type, array $items = [], $overrideSize = null, $overrideTitle = null){
		$this->holder = $holder;

		$this->type = $type;
		if($overrideSize !== null){
			$this->size = (int) $overrideSize;
		}else{
			$this->size = $this->type->getDefaultSize();
		}

		if($overrideTitle !== null){
			$this->title = $overrideTitle;
		}else{
			$this->title = $this->type->getDefaultTitle();
		}

		$this->name = $this->type->getDefaultTitle();

		$this->setContents($items);
	}

	public function __destruct(){
		$this->holder = null;
		$this->slots = [];
	}

	public function getSize(){
		return $this->size;
	}

	public function getHotbarSize(){
		return 0;
	}

	public function setSize($size){
		$this->size = (int) $size;
	}

	public function getMaxStackSize(){
		return $this->maxStackSize;
	}

	public function getName() : string{
		return $this->name;
	}

	public function getTitle(){
		return $this->title;
	}

	public function getItem($index){
		return isset($this->slots[$index]) ? clone $this->slots[$index] : Item::get(Item::AIR, null, 0);
	}

	public function getContents(){
		return $this->slots;
	}

	/**
	 * @param Item[] $items
	 */
	public function setContents(array $items){
		if(count($items) > $this->size){
			$items = array_slice($items, 0, $this->size, true);
		}

		for($i = 0; $i < $this->size; ++$i){
			if(!isset($items[$i])){
				if(isset($this->slots[$i])){
					$this->clear($i);
				}
			}else{
				$this->setItem($i, $items[$i]);
			}
		}
	}

	public function setItem($index, Item $item){
		$item = clone $item;
		if($index < 0 or $index >= $this->size){
			return false;
		}elseif($item->getId() === 0 or $item->getCount() <= 0){
			return $this->clear($index);
		}elseif($item->getCount() > 64 and ($this->getHolder() instanceof Player or count($this->viewers) > 0)){
			// 超过硬上限（大多物品为 64，任何合法客户端都不可能产生）：
			// 走反作弊上报而不是静默拒绝，让 ItemCheck 检测层可见。
			// 注意：必须先于下方的 maxStackSize 检查，否则 maxStackSize<64 的物品
			// （工具/盔甲）会被静默拒绝而绕过上报。
			if(($ac = Server::getInstance()->getAntiCheat()) !== null){
				$ac->onItemSet($this, $index, $item);
			}
			return false;
		}elseif($item->getCount() > $item->getMaxStackSize()){
			return false;
		}

		if(($ev = $this->createSlotChangeEvent($index, $item)) !== null){
			Server::getInstance()->getPluginManager()->callEvent($ev);
			if($ev->isCancelled()){
				$this->sendSlot($index, $this->getViewers());
				return false;
			}
			$item = $ev->getNewItem();
		}

		// 在事件之后检查插件选定的最终物品，取消的写入不检查。
		if(!$this->canWriteItem($index, $item)){
			$this->sendSlot($index, $this->getViewers());
			return false;
		}

		$old = $this->getItem($index);
		$this->slots[$index] = clone $item;
		$this->onSlotChange($index, $old);

		return true;
	}

	protected function createSlotChangeEvent(int $index, Item $item, Item $old = null){
		$holder = $this->getHolder();
		return $holder instanceof Entity ? new EntityInventoryChangeEvent($holder, $old ?? $this->getItem($index), $item, $index) : null;
	}

	/** @internal Only inventories using the core slot storage and compatible write paths can be staged. */
	final public function supportsTransactionSlots() : bool{
		if((new \ReflectionMethod($this, "getItem"))->getDeclaringClass()->getName() !== self::class){
			return false;
		}
		$writer = $this instanceof PlayerInventory ? PlayerInventory::class : BaseInventory::class;
		$setter = $this instanceof HorseInventory ? HorseInventory::class : $writer;
		$adapter = $this instanceof CoreAtomicSlotInventory
			? (new \ReflectionMethod($this, "canPrepareAtomicSlot"))->getDeclaringClass()->getName() : null;
		foreach(["setItem" => $setter, "clear" => $writer] as $method => $core){
			$declaring = (new \ReflectionMethod($this, $method))->getDeclaringClass()->getName();
			// A parent's consent does not cover a new setter introduced by a subclass.
			if($declaring !== $core && ($adapter === null || !is_a($adapter, $declaring, true))){
				return false;
			}
		}
		return true;
	}

	/** @internal Capture the slot before dispatching any slot event in the batch. */
	final public function snapshotTransactionSlot(int $index, Item $source, Item $target) : ?array{
		if(!$this->supportsTransactionSlots() or $index < 0 or $index >= $this->size){
			return null;
		}
		$stored = $this->slots[$index] ?? null;
		$old = self::copyTransactionItem($this->getItem($index));
		if(!$old->deepEquals($source, true, true, true) or !$this->acceptsAtomicSlot($index, $target)){
			return null;
		}

		$holder = $this->getHolder();
		return ["inventory" => $this, "index" => $index, "size" => $this->size, "old" => $old, "stored" => $stored, "holder" => $holder,
			"online" => $holder instanceof Player && $holder->isOnline()];
	}

	/** @internal Dispatch a single slot event and stage its result without modifying storage. */
	final public function prepareTransactionSlot(array $change, Item $target) : ?array{
		["index" => $index, "old" => $old, "stored" => $stored] = $change;
		if(!self::matchesTransactionSlot($change)){
			return null;
		}
		$clearing = $target->getId() === Item::AIR || $target->getCount() <= 0;
		$notify = !$clearing || $stored !== null;
		$item = null;
		if($notify){
			$item = $clearing ? Item::get(Item::AIR, null, 0) : self::copyTransactionItem($target);
			if(($event = $this->createSlotChangeEvent($index, $item, self::copyTransactionItem($old))) !== null){
				Server::getInstance()->getPluginManager()->callEvent($event);
				if($event->isCancelled()){
					return null;
				}
				$item = self::copyTransactionItem($event->getNewItem());
			}
			if($item->getId() === Item::AIR || $item->getCount() <= 0){
				$item = null;
			}
		}
		$change["item"] = $item;
		$change["notify"] = $notify;
		return $change;
	}

	private static function copyTransactionItem(Item $item) : Item{
		$copy = clone $item;
		// Item 的普通 clone 共用 NBT 缓存，事件不能通过修改缓存污染快照或预备写入。
		$copy->setCompoundTag($item->getCompoundTag());
		return $copy;
	}

	protected function acceptsTransactionItem(int $index, Item $item) : bool{
		if($item->getId() === Item::AIR or $item->getCount() <= 0){
			return true;
		}
		if(!($this instanceof PlayerInventory) and $item->getCount() > 64 and ($this->getHolder() instanceof Player or count($this->viewers) > 0)){
			return false;
		}
		return $item->getCount() <= $item->getMaxStackSize();
	}

	/** @internal Apply the same write policy to the final, plugin-selected item. */
	final public function validateTransactionItem(int $index, ?Item $item) : bool{
		return $this->acceptsAtomicSlot($index, $item) && ($item === null || $this->canWriteItem($index, $item));
	}

	private function acceptsAtomicSlot(int $index, ?Item $item) : bool{
		if($item !== null && !$this->acceptsTransactionItem($index, $item)){
			return false;
		}
		if(!($this instanceof CoreAtomicSlotInventory)){
			return true;
		}
		$candidate = $item === null || $item->getId() === Item::AIR || $item->getCount() <= 0
			? Item::get(Item::AIR, null, 0) : self::copyTransactionItem($item);
		return $this->canPrepareAtomicSlot($index, $candidate);
	}

	/** @internal Notify an already committed slot; the adapter cannot veto. */
	final public function notifyAtomicSlot(int $index, Item $before) : void{
		$adapterBefore = $this instanceof CoreAtomicSlotInventory ? self::copyTransactionItem($before) : null;
		$this->onSlotChange($index, $before);
		if($adapterBefore !== null){
			$this->onAtomicSlotCommitted($index, $adapterBefore);
		}
	}

	private static function matchesTransactionSlot(array $change) : bool{
		["inventory" => $inventory, "index" => $index, "size" => $size, "old" => $old, "stored" => $stored, "holder" => $holder, "online" => $online] = $change;
		$closed = ($holder instanceof Entity || $holder instanceof Tile) && $holder->closed;
		return !$closed && $inventory->getHolder() === $holder && (!$online || $holder->isOnline()) && $size === $inventory->size
			&& ($inventory->slots[$index] ?? null) === $stored && ($stored === null || $stored->equals($old, true, true, true));
	}

	/** @internal Commit a validated batch returned by prepareTransactionSlot(); caller notifies after success. */
	final public static function commitTransactionSlots(array $changes) : bool{
		// 前面写入判定可能触发插件通知；提交前重查无写入的库存限制。
		foreach($changes as ["inventory" => $inventory, "index" => $index, "item" => $item]){
			if(!$inventory->acceptsAtomicSlot($index, $item)){
				return false;
			}
		}
		// 所有事件与写入判定已结束。不覆盖监听器另外写入过的槽（即便物品等值）。
		foreach($changes as $change){
			if(!self::matchesTransactionSlot($change)){
				return false;
			}
		}
		// 此循环只改核心属性。快照仍持有旧物品引用，不在这里调用析构或通知。
		foreach($changes as ["inventory" => $inventory, "index" => $index, "item" => $item, "notify" => $notify]){
			if($notify){
				if($item === null){
					unset($inventory->slots[$index]);
				}else{
					$inventory->slots[$index] = $item;
				}
			}
		}
		return true;
	}

	protected function canWriteItem(int $index, Item $item) : bool{
		if($item->getId() === Item::AIR or $item->getCount() <= 0){
			return true;
		}
		if($this->getHolder() instanceof Player and ($ac = Server::getInstance()->getAntiCheat()) !== null){
			$allow = $ac->onItemSet($this, $index, $item);
		}else{
			$allow = true;
		}
		return $allow && $item->getCount() <= $item->getMaxStackSize();
	}

	public function contains(Item $item){
		$count = max(1, $item->getCount());
		$checkDamage = $item->getDamage() === null ? false : true;
		$checkTags = $item->getCompoundTag() === null ? false : true;
		foreach($this->getContents() as $i){
			if($item->equals($i, $checkDamage, $checkTags)){
				$count -= $i->getCount();
				if($count <= 0){
					return true;
				}
			}
		}

		return false;
	}

	public function all(Item $item){
		$slots = [];
		$checkDamage = $item->getDamage() === null ? false : true;
		$checkTags = $item->getCompoundTag() === null ? false : true;
		foreach($this->getContents() as $index => $i){
			if($item->equals($i, $checkDamage, $checkTags)){
				$slots[$index] = $i;
			}
		}

		return $slots;
	}

	public function remove(Item $item){
		$checkDamage = $item->getDamage() === null ? false : true;
		$checkTags = $item->getCompoundTag() === null ? false : true;
		$checkCount = $item->getCount() === null ? false : true;

		foreach($this->getContents() as $index => $i){
			if($item->equals($i, $checkDamage, $checkTags, $checkCount)){
				$this->clear($index);
				break;
			}
		}
	}

	public function first(Item $item){
		$count = max(1, $item->getCount());
		$checkDamage = $item->getDamage() === null ? false : true;
		$checkTags = $item->getCompoundTag() === null ? false : true;

		foreach($this->getContents() as $index => $i){
			if($item->equals($i, $checkDamage, $checkTags) and $i->getCount() >= $count){
				return $index;
			}
		}

		return -1;
	}

	public function firstEmpty(){
		for($i = 0; $i < $this->size; ++$i){
			if($this->getItem($i)->getId() === Item::AIR){
				return $i;
			}
		}

		return -1;
	}
	
	public function firstOccupied(){
		for($i = 0; $i < $this->size; $i++){
			if(($item = $this->getItem($i))->getId() !== Item::AIR and $item->getCount() > 0){
				return $i;
			}
		}
		return -1;
	}

	public function canAddItem(Item $item){
		$item = clone $item;
		$checkDamage = $item->getDamage() === null ? false : true;
		$checkTags = $item->getCompoundTag() === null ? false : true;
		for($i = 0; $i < ($this->getSize() - $this->getHotbarSize()); ++$i){
			$slot = $this->getItem($i);
			if($item->equals($slot, $checkDamage, $checkTags)){
				if(($diff = $slot->getMaxStackSize() - $slot->getCount()) > 0){
					$item->setCount($item->getCount() - $diff);
				}
			}elseif($slot->getId() === Item::AIR){
				$item->setCount($item->getCount() - $this->getMaxStackSize());
			}

			if($item->getCount() <= 0){
				return true;
			}
		}

		return false;
	}

	public function addItem(...$slots){
		/** @var Item[] $itemSlots */
		/** @var Item[] $slots */
		$itemSlots = [];
		foreach($slots as $slot){
			if(!($slot instanceof Item)){
				throw new \InvalidArgumentException("Expected Item[], got ".gettype($slot));
			}
			if($slot->getId() !== 0 and $slot->getCount() > 0){
				$itemSlots[] = clone $slot;
			}
		}

		$emptySlots = [];

		for($i = 0; $i < ($this->getSize() - $this->getHotbarSize()); ++$i){
			$item = $this->getItem($i);
			if($item->getId() === Item::AIR or $item->getCount() <= 0){
				$emptySlots[] = $i;
			}

			foreach($itemSlots as $index => $slot){
				if($slot->equals($item) and $item->getCount() < $item->getMaxStackSize()){
					$amount = min($item->getMaxStackSize() - $item->getCount(), $slot->getCount(), $this->getMaxStackSize());
					if($amount > 0){
						$updated = clone $item;
						$updated->setCount($item->getCount() + $amount);
						if(!$this->setItem($i, $updated)){
							return $itemSlots;
						}
						$item = $updated;
						$slot->setCount($slot->getCount() - $amount);
						if($slot->getCount() <= 0){
							unset($itemSlots[$index]);
						}
					}
				}
			}

			if(count($itemSlots) === 0){
				break;
			}
		}

		if(count($itemSlots) > 0 and count($emptySlots) > 0){
			foreach($emptySlots as $slotIndex){
				//This loop only gets the first item, then goes to the next empty slot
				foreach($itemSlots as $index => $slot){
					$amount = min($slot->getMaxStackSize(), $slot->getCount(), $this->getMaxStackSize());
					$item = clone $slot;
					$item->setCount($amount);
					if(!$this->setItem($slotIndex, $item)){
						return $itemSlots;
					}
					$slot->setCount($slot->getCount() - $amount);
					if($slot->getCount() <= 0){
						unset($itemSlots[$index]);
					}
					break;
				}
			}
		}

		return $itemSlots;
	}

	public function removeItem(...$slots){
		/** @var Item[] $itemSlots */
		/** @var Item[] $slots */
		$itemSlots = [];
		foreach($slots as $slot){
			if(!($slot instanceof Item)){
				throw new \InvalidArgumentException("Expected Item[], got ".gettype($slot));
			}
			if($slot->getId() !== 0 and $slot->getCount() > 0){
				$itemSlots[] = clone $slot;
			}
		}

		for($i = 0; $i < ($this->getSize() - $this->getHotbarSize()); ++$i){
			$item = $this->getItem($i);
			if($item->getId() === Item::AIR or $item->getCount() <= 0){
				continue;
			}

			foreach($itemSlots as $index => $slot){
				if($slot->equals($item, $slot->getDamage() === null ? false : true, $slot->getCompoundTag() === null ? false : true)){
					$amount = min($item->getCount(), $slot->getCount());
					$updated = clone $item;
					$updated->setCount($item->getCount() - $amount);
					if(!$this->setItem($i, $updated)){
						return $itemSlots;
					}
					$item = $updated;
					$slot->setCount($slot->getCount() - $amount);
					if($slot->getCount() <= 0){
						unset($itemSlots[$index]);
					}
				}
			}

			if(count($itemSlots) === 0){
				break;
			}
		}

		return $itemSlots;
	}

	public function clear($index){
		if(isset($this->slots[$index])){
			$item = Item::get(Item::AIR, null, 0);
			$old = $this->getItem($index);
			if(($ev = $this->createSlotChangeEvent($index, $item, $old)) !== null){
				Server::getInstance()->getPluginManager()->callEvent($ev);
				if($ev->isCancelled()){
					$this->sendSlot($index, $this->getViewers());
					return false;
				}
				$item = $ev->getNewItem();
			}
			if(!$this->canWriteItem($index, $item)){
				$this->sendSlot($index, $this->getViewers());
				return false;
			}
			if($item->getId() !== Item::AIR and $item->getCount() > 0){
				$this->slots[$index] = clone $item;
			}else{
				unset($this->slots[$index]);
			}

			$this->onSlotChange($index, $old);
		}

		return true;
	}

	public function clearAll(){
		foreach($this->getContents() as $index => $i){
			$this->clear($index);
		}
	}

	/**
	 * @return Player[]
	 */
	public function getViewers(){
		return $this->viewers;
	}

	public function getHolder(){
		return $this->holder;
	}

	public function setMaxStackSize($size){
		$this->maxStackSize = (int) $size;
	}

	public function open(Player $who){
		$who->getServer()->getPluginManager()->callEvent($ev = new InventoryOpenEvent($this, $who));
		if($ev->isCancelled()){
			return false;
		}
		$this->onOpen($who);

		return true;
	}

	public function close(Player $who){
		$this->onClose($who);
	}

	public function onOpen(Player $who){
		$this->viewers[spl_object_hash($who)] = $who;
	}

	public function onClose(Player $who){
		unset($this->viewers[spl_object_hash($who)]);
	}

	public function onSlotChange($index, $before){
		$this->sendSlot($index, $this->getViewers());
	}


	/**
	 * @param Player|Player[] $target
	 */
	public function sendContents($target){
		if($target instanceof Player){
			$target = [$target];
		}

		$pk = new ContainerSetContentPacket();
		$pk->slots = [];
		for($i = 0; $i < $this->getSize(); ++$i){
			$pk->slots[$i] = $this->getItem($i);
		}

		foreach($target as $player){
			if(($id = $player->getWindowId($this)) === -1 or $player->spawned !== true){
				$this->close($player);
				continue;
			}
			$pk->windowid = $id;
			$player->dataPacket($pk);
		}
	}

	/**
	 * @param int             $index
	 * @param Player|Player[] $target
	 */
	public function sendSlot($index, $target){
		if($target instanceof Player){
			$target = [$target];
		}

		$pk = new ContainerSetSlotPacket();
		$pk->slot = $index;
		$pk->item = clone $this->getItem($index);

		foreach($target as $player){
			if(($id = $player->getWindowId($this)) === -1){
				$this->close($player);
				continue;
			}
			$pk->windowid = $id;
			$player->dataPacket($pk);
		}
	}

	public function getType(){
		return $this->type;
	}

}
