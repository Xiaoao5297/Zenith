<?php

namespace pocketmine\network\protocol;

#include <rules/DataPacket.h>


class UseItemPacket extends DataPacket{
	const NETWORK_ID = Info::USE_ITEM_PACKET;

	public $x;
	public $y;
	public $z;
	public $face;
	public $item;
	public $fx;
	public $fy;
	public $fz;
	public $posX;
	public $posY;
	public $posZ;
	public $slot;

	public function decode(){
		$this->item = null;
		$this->slot = -1;
		$this->x = $this->getInt();
		$this->y = $this->getInt();
		$this->z = $this->getInt();
		$this->face = $this->getByte();
		$this->fx = $this->getFloat();
		$this->fy = $this->getFloat();
		$this->fz = $this->getFloat();
		$this->posX = $this->getFloat();
		$this->posY = $this->getFloat();
		$this->posZ = $this->getFloat();
		//decode more!
	}

	public function encode(){
	}
	
	public function decodeAdditional($protocol){
		$this->protocol = (int) $protocol;
		// 已由旧版或 v84 翻译器解码的物品不能再次从核心包缓冲区读取。
		if($this->item !== null){
			return;
		}
		$this->slot = -1;
		if($protocol >= Info::V014_CURRENT_PROTOCOL){
			$this->slot = $this->getInt();
		}
		$this->item = $this->getSlot();
	}
}
