<?php


namespace pocketmine\inventory;

use pocketmine\event\inventory\InventoryTransactionEvent;
use pocketmine\item\Item;
use pocketmine\Player;
use pocketmine\Server;

/**
 * This TransactionGroup only allows doing Transaction between one / two inventories
 */
class SimpleTransactionGroup implements TransactionGroup{
	private $creationTime;
	protected $hasExecuted = false;
	/** @var bool */
	private $executing = false;
	/** @var bool */
	private $commitStarted = false;
	/** @var Player */
	protected $source = null;

	/** @var Inventory[] */
	protected $inventories = [];

	/** @var Transaction[] */
	protected $transactions = [];

	/**
	 * @param Player $source
	 */
	public function __construct(Player $source = null){
		$this->creationTime = microtime(true);
		$this->source = $source;
	}

	/**
	 * @return Player
	 */
	public function getSource(){
		return $this->source;
	}

	public function getCreationTime(){
		return $this->creationTime;
	}

	public function getInventories(){
		return $this->inventories;
	}

	public function getTransactions(){
		return $this->transactions;
	}

	public function addTransaction(Transaction $transaction){
		if($this->commitStarted or isset($this->transactions[spl_object_hash($transaction)])){
			return;
		}
		foreach($this->transactions as $hash => $tx){
			if($tx->getInventory() === $transaction->getInventory() and $tx->getSlot() === $transaction->getSlot()){
				if($transaction->getCreationTime() >= $tx->getCreationTime()){
					unset($this->transactions[$hash]);
				}else{
					return;
				}
			}
		}
		$this->transactions[spl_object_hash($transaction)] = $transaction;
		$this->inventories[spl_object_hash($transaction->getInventory())] = $transaction->getInventory();
	}

	/**
	 * @param Item[] $needItems
	 * @param Item[] $haveItems
	 *
	 * @return bool
	 */
	protected function matchItems(array &$needItems, array &$haveItems){
		foreach($this->transactions as $key => $ts){
			$targetItem = $ts->getTargetItem();
			if($targetItem->getId() !== Item::AIR && $targetItem->getCount() > 0){
				$needItems[] = $targetItem;
			}
			$checkSourceItem = $ts->getInventory()->getItem($ts->getSlot());
			$sourceItem = $ts->getSourceItem();
			if(!$checkSourceItem->deepEquals($sourceItem, true, true, true)){
				return false;
			}
			if($sourceItem->getId() !== Item::AIR && $sourceItem->getCount() > 0){
				$haveItems[] = $sourceItem;
			}
		}

		self::balanceItems($needItems, $haveItems);
		return true;
	}

	private static function balanceItems(array &$needItems, array &$haveItems) : void{
		foreach($needItems as $i => $needItem){
			foreach($haveItems as $j => $haveItem){
				if($needItem->deepEquals($haveItem)){
					$amount = min($needItem->getCount(), $haveItem->getCount());
					$needItem->setCount($needItem->getCount() - $amount);
					$haveItem->setCount($haveItem->getCount() - $amount);
					if($haveItem->getCount() === 0){
						unset($haveItems[$j]);
					}
					if($needItem->getCount() === 0){
						unset($needItems[$i]);
						break;
					}
				}
			}
		}
	}

	public function canExecute(){
		if($this->commitStarted or $this->hasExecuted()){
			return false;
		}
		foreach($this->transactions as $transaction){
			$item = $transaction->getTargetItem();
			$inventory = $transaction->getInventory();
			$size = $inventory->getSize() + ($inventory instanceof PlayerInventory ? 4 : 0);
			if($transaction->getSlot() < 0 or $transaction->getSlot() >= $size or $item->getCount() > $item->getMaxStackSize()){
				return false;
			}
		}
		$haveItems = [];
		$needItems = [];

		return $this->matchItems($needItems, $haveItems) and count($haveItems) === 0 and count($needItems) === 0 and count($this->transactions) > 0;
	}

	public function execute(){
		if($this->executing or !$this->canExecute()){
			return false;
		}

		$this->executing = true;
		try{
			$server = Server::getInstance();
			$server->getPluginManager()->callEvent($ev = new InventoryTransactionEvent($this));
			if($ev->isCancelled() or !$this->canExecute()){
				$this->resyncInventories();
				return false;
			}

			// 组事件可调整事务；进入逐槽事件后冻结该批，不允许监听器重新提交或修改组。
			$this->commitStarted = true;
			if(!$this->commitSlots()){
				$this->resyncInventories();
				return false;
			}
			return true;
		}finally{
			$this->executing = false;
		}
	}

	private function commitSlots() : bool{
		$resolved = [];
		$multiSlot = count($this->transactions) > 1;
		foreach($this->transactions as $transaction){
			$inventory = $transaction->getInventory();
			$slot = $transaction->getSlot();
			if(get_class($inventory) === DoubleChestInventory::class){
				[$inventory, $slot] = $inventory->resolveTransactionSlot($slot);
			}
			if((!$multiSlot && $inventory instanceof CoreAtomicSlotInventory)
				or !($inventory instanceof BaseInventory) or !$inventory->supportsTransactionSlots()){
				// 外部 setter 可能自行写入、派发事件或返回拒绝，既不能探写也不能绕过。
				// 单槽仍调用原 setter；多槽不能保证原子性，因此在写任一槽前拒绝。
				if($multiSlot){
					return false;
				}
				$this->hasExecuted = (bool) $transaction->getInventory()->setItem($transaction->getSlot(), $transaction->getTargetItem());
				return $this->hasExecuted;
			}
			$key = spl_object_hash($inventory) . ":" . $slot;
			if(isset($resolved[$key])){
				return false; // 两个逻辑槽不能写同一个物理槽。
			}
			$target = $transaction->getTargetItem();
			$snapshot = $inventory->snapshotTransactionSlot($slot, $transaction->getSourceItem(), $target);
			if($snapshot === null){
				return false;
			}
			$resolved[$key] = [$inventory, $slot, $snapshot, $target, $transaction->getInventory(), $transaction->getSlot()];
		}

		$changes = [];
		$needItems = [];
		$haveItems = [];
		foreach($resolved as [$inventory, $slot, $snapshot, $target]){
			$change = $inventory->prepareTransactionSlot($snapshot, $target);
			if($change === null){
				return false;
			}
			$changes[] = $change;
			$old = $change["old"];
			if($old->getId() !== Item::AIR && $old->getCount() > 0){
				$haveItems[] = clone $old;
			}
			if($change["item"] !== null){
				$needItems[] = clone $change["item"];
			}
		}
		foreach($changes as ["inventory" => $inventory, "index" => $slot, "item" => $item]){
			if(!$inventory->validateTransactionItem($slot, $item)){
				return false;
			}
		}
		foreach($resolved as [$inventory, $slot, $snapshot, $target, $logicalInventory, $logicalSlot]){
			if(get_class($logicalInventory) === DoubleChestInventory::class && $logicalInventory->resolveTransactionSlot($logicalSlot) !== [$inventory, $slot]){
				return false;
			}
		}
		// 允许守恒的插件替换；插件若要改变物品总量，可取消组并自行写槽。
		self::balanceItems($needItems, $haveItems);
		if(count($needItems) > 0 or count($haveItems) > 0 or !BaseInventory::commitTransactionSlots($changes)){
			return false;
		}
		$this->hasExecuted = true;
		foreach($changes as ["inventory" => $inventory, "index" => $slot, "old" => $old, "notify" => $notify]){
			if($notify){
				$inventory->notifyAtomicSlot($slot, $old);
			}
		}
		return true;
	}

	private function resyncInventories() : void{
		$source = $this->getSource();
		if($source === null or !$source->isOnline()){
			return;
		}
		foreach($this->inventories as $inventory){
			if($inventory instanceof PlayerInventory){
				$inventory->sendArmorContents($source);
			}
			$inventory->sendContents($source);
		}
	}

	public function hasExecuted(){
		return $this->hasExecuted;
	}
}
