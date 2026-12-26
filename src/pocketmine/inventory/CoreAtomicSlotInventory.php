<?php

namespace pocketmine\inventory;

use pocketmine\item\Item;

/**
 * Explicit opt-in for BaseInventory subclasses whose overrides still use core slot storage.
 * Core dispatches slot events and commits the whole batch; it never calls setItem()/clear()
 * for an admitted multi-slot batch. Single-slot groups still use the ordinary setter.
 * getItem() must be inherited from BaseInventory; delegated/custom storage is not supported.
 * Do not opt in if a custom write cannot be represented by read-only validation, the core
 * slot event and write, and a post-commit notification (for example, extra storage writes).
 */
interface CoreAtomicSlotInventory extends Inventory{

	/**
	 * Read-only equivalent of custom setter/clear restrictions, including AIR for a clear.
	 * May be called repeatedly, on requested and event-selected items. Return false to
	 * reject the batch. Do not write, dispatch events, or mutate the supplied item.
	 * Overrides of setItem()/clear() must be covered by this method in the same class or
	 * a subclass; adding a new write override requires redeclaring this method.
	 */
	public function canPrepareAtomicSlot(int $index, Item $item) : bool;

	/**
	 * Extra notification after all slots have been written and this slot's onSlotChange()
	 * has run. It cannot veto or roll back the batch. Do not throw, repeat the slot event or write.
	 */
	public function onAtomicSlotCommitted(int $index, Item $before) : void;
}
