<?php

namespace pocketmine\inventory;

use pocketmine\item\Item;

/**
 * Defaults for a CoreAtomicSlotInventory with equivalent parent delegation and no extra
 * restrictions or side effects. Add the interface explicitly; this trait alone is not consent.
 */
trait CoreAtomicSlotInventoryTrait{

	public function canPrepareAtomicSlot(int $index, Item $item) : bool{
		return true;
	}

	public function onAtomicSlotCommitted(int $index, Item $before) : void{
	}
}
