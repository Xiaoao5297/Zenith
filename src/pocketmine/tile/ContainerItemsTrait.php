<?php

namespace pocketmine\tile;

use pocketmine\item\Item;
use pocketmine\nbt\NBT;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\StringTag;

trait ContainerItemsTrait{

	protected function initContainerItems(CompoundTag $nbt){
		$items = new ListTag("Items", []);
		$items->setTagType(NBT::TAG_Compound);
		$loadedSlots = [];
		if(isset($nbt->Items) and $nbt->Items instanceof ListTag){
			foreach($nbt->Items as $entry){
				if(!$entry instanceof CompoundTag){
					continue;
				}
				$slot = $entry["Slot"];
				if(!is_int($slot) or $slot < 0 or $slot >= $this->getSize() or isset($loadedSlots[$slot])){
					continue;
				}
				if(!is_int($entry["id"]) or !is_int($entry["Count"]) or (isset($entry->Damage) and !is_int($entry["Damage"]))){
					continue;
				}
				$items[count($loadedSlots)] = $entry;
				$loadedSlots[$slot] = true;
			}
		}
		$nbt->Items = $items;
		if(isset($nbt->CustomName) and !$nbt->CustomName instanceof StringTag){
			unset($nbt->CustomName);
		}
	}

	protected function getSlotIndex($index){
		foreach($this->namedtag->Items as $i => $slot){
			if($slot instanceof CompoundTag and $slot["Slot"] === $index){
				return (int) $i;
			}
		}
		return -1;
	}

	/** Internal tile storage; plugins should use the inventory instead. */
	public function getItem($index){
		if(!is_int($index) or $index < 0 or $index >= $this->getSize()){
			return Item::get(Item::AIR, 0, 0);
		}
		$i = $this->getSlotIndex($index);
		return $i < 0 ? Item::get(Item::AIR, 0, 0) : NBT::getItemHelper($this->namedtag->Items[$i]);
	}

	/** Internal tile storage; plugins should use the inventory instead. */
	public function setItem($index, Item $item){
		if(!is_int($index) or $index < 0 or $index >= $this->getSize()){
			return false;
		}
		$i = $this->getSlotIndex($index);
		if($item->getId() === Item::AIR or $item->getCount() <= 0){
			if($i >= 0){
				unset($this->namedtag->Items[$i]);
			}
			return true;
		}
		if($i < 0){
			for($i = 0; $i < $this->getSize(); ++$i){
				if(!isset($this->namedtag->Items[$i])){
					break;
				}
			}
			if($i === $this->getSize()){
				return false;
			}
		}
		$this->namedtag->Items[$i] = NBT::putItemHelper($item, $index);
		return true;
	}
}
