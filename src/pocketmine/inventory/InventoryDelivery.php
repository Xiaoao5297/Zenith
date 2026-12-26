<?php

namespace pocketmine\inventory;

use pocketmine\item\Item;
use pocketmine\Player;

/** Server-owned output delivery with explicit core-slot acceptance. */
final class InventoryDelivery{

	public static function supports(Inventory $inventory) : bool{
		return get_class($inventory) === PlayerInventory::class && $inventory->getHolder() instanceof Player;
	}

	/**
	 * Prepares an output against a snapshot of core PlayerInventory slots.
	 * No slots or leftovers are changed/dropped until the caller commits this plan.
	 */
	public static function prepare(Inventory $inventory, Item $item) : ?array{
		if(!self::supports($inventory)){
			return null;
		}

		$remaining = clone $item;
		$slots = [];
		$start = 0;
		$end = $inventory->getSize() - $inventory->getHotbarSize();

		for($slot = $start; $slot < $end && $remaining->getCount() > 0; ++$slot){
			$current = $inventory->getItem($slot);
			if($current->getId() === Item::AIR || !$remaining->equals($current, true, true, false)){
				continue;
			}
			$amount = min($remaining->getCount(), $current->getMaxStackSize() - $current->getCount());
			if($amount <= 0){
				continue;
			}
			$next = clone $current;
			$next->setCount($current->getCount() + $amount);
			$slots[$slot] = [$current, $next];
			$remaining->setCount($remaining->getCount() - $amount);
		}

		for($slot = $start; $slot < $end && $remaining->getCount() > 0; ++$slot){
			$current = $inventory->getItem($slot);
			if($current->getId() !== Item::AIR){
				continue;
			}
			$amount = min($remaining->getCount(), $remaining->getMaxStackSize(), $inventory->getMaxStackSize());
			$next = clone $remaining;
			$next->setCount($amount);
			$slots[$slot] = [$current, $next];
			$remaining->setCount($remaining->getCount() - $amount);
		}

		return ["inventory" => $inventory, "slots" => $slots, "leftover" => $remaining];
	}

	/** Prepare an exact item removal using core slot events and snapshots. */
	public static function prepareRemoval(Inventory $inventory, Item $item, array $excludeSlots = []) : ?array{
		if(!self::supports($inventory) || $item->getId() === Item::AIR || $item->getCount() <= 0){
			return null;
		}

		$remaining = $item->getCount();
		$changes = [];
		$end = $inventory->getSize() - $inventory->getHotbarSize();
		for($slot = 0; $slot < $end && $remaining > 0; ++$slot){
			if(in_array($slot, $excludeSlots, true)){
				continue;
			}
			$current = $inventory->getItem($slot);
			if(!$item->equals($current, $item->getDamage() !== null, $item->getCompoundTag() !== null, false)){
				continue;
			}
			$amount = min($remaining, $current->getCount());
			$next = clone $current;
			$next->setCount($current->getCount() - $amount);
			$snapshot = $inventory->snapshotTransactionSlot($slot, $current, $next);
			if($snapshot === null || ($change = $inventory->prepareTransactionSlot($snapshot, $next)) === null){
				return null;
			}
			$changes[] = $change;
			$remaining -= $amount;
		}
		return $remaining === 0 ? $changes : null;
	}

	/** Prepare one exact slot replacement without mutating the inventory. */
	public static function prepareSlotReplacement(Inventory $inventory, int $slot, Item $expected, Item $replacement) : ?array{
		if(!self::supports($inventory) || $slot < 0 || $slot >= $inventory->getSize()){
			return null;
		}
		$clearing = $replacement->getId() === Item::AIR || $replacement->getCount() <= 0;
		$target = $clearing ? Item::get(Item::AIR, null, 0) : clone $replacement;
		if(!$inventory->getItem($slot)->deepEquals($expected, true, true, true)){
			return null;
		}
		$snapshot = $inventory->snapshotTransactionSlot($slot, $expected, $target);
		if($snapshot === null || ($change = $inventory->prepareTransactionSlot($snapshot, $target)) === null){
			return null;
		}
		$accepted = $change["item"];
		if($clearing){
			if($accepted !== null){
				return null;
			}
		}elseif(!($accepted instanceof Item) || !$accepted->deepEquals($target, true, true, true)){
			return null;
		}
		return $change;
	}

	/**
	 * Adds caller-owned core slot changes (for example anvil input consumption) to the same
	 * atomic commit. On any event cancellation, punish rejection or stale snapshot, no
	 * leftover is dropped and the commit callback is not called.
	 *
	 * @param array|null $extraChanges Prepared by BaseInventory::snapshot/prepareTransactionSlot
	 */
	public static function commit(?array $plan, array $extraChanges, callable $dropLeftover, callable $commitInputs) : bool{
		if($plan === null){
			return false;
		}

		$inventory = $plan["inventory"];
		$changes = $extraChanges;
		foreach($plan["slots"] as $slot => [$old, $next]){
			$snapshot = $inventory->snapshotTransactionSlot($slot, $old, $next);
			if($snapshot === null || ($change = $inventory->prepareTransactionSlot($snapshot, $next)) === null){
				return false;
			}
			$accepted = $change["item"];
			if($accepted === null || !$accepted->deepEquals($next, true, true, true)){
				return false;
			}
			$changes[] = $change;
		}

		$seen = [];
		foreach($changes as $change){
			$key = spl_object_hash($change["inventory"]) . ":" . $change["index"];
			if(isset($seen[$key])){
				return false;
			}
			$seen[$key] = true;
		}
		foreach($changes as $change){
			if(!$change["inventory"]->validateTransactionItem($change["index"], $change["item"])){
				return false;
			}
		}
		if(!BaseInventory::commitTransactionSlots($changes)){
			return false;
		}

		$leftover = $plan["leftover"];
		if($leftover->getId() !== Item::AIR && $leftover->getCount() > 0){
			$dropLeftover($leftover);
		}
		$commitInputs();
		foreach($changes as $change){
			if($change["notify"]){
				$change["inventory"]->notifyAtomicSlot($change["index"], $change["old"]);
			}
		}
		return true;
	}

	/** Commit a pre-planned set of slot changes atomically (no added output slots). */
	public static function commitChanges(Inventory $inventory, array $changes, callable $commitInputs, ?callable $dropLeftover = null) : bool{
		if(!self::supports($inventory)){
			return false;
		}
		foreach($changes as $change){
			if(!isset($change["inventory"]) || $change["inventory"] !== $inventory){
				return false;
			}
		}
		$plan = ["inventory" => $inventory, "slots" => [], "leftover" => Item::get(Item::AIR, null, 0)];
		return self::commit($plan, $changes, $dropLeftover ?? static function(Item $leftover){ }, $commitInputs);
	}

	public static function pickup(Inventory $inventory, Item $item, callable $dropLeftover, callable $consumeSource) : bool{
		$plan = self::prepare($inventory, $item);
		return self::commit($plan, [], $dropLeftover, $consumeSource);
	}

	public static function deliverAndCommit(Inventory $inventory, Item $item, callable $dropLeftover, callable $commitInputs) : bool{
		$plan = self::prepare($inventory, $item);
		return self::commit($plan, [], $dropLeftover, $commitInputs);
	}
}
