<?php

namespace pocketmine\entity;

use pocketmine\item\Arrow as ItemArrow;
use pocketmine\item\Item as ItemItem;
use pocketmine\item\Potion;

class Stray extends Skeleton{
	const NETWORK_ID = 46;

	public function getName() : string{
		return "Stray";
	}

	public function getProjectileArrowItem(){
		return ItemItem::get(ItemItem::ARROW, ItemArrow::getArrowMetaFromPotionMeta(Potion::SLOWNESS), 1);
	}
}
