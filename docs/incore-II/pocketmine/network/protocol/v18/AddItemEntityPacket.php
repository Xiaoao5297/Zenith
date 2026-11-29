<?php

namespace pocketmine\network\protocol\v18;

use pocketmine\item\Item;

class AddItemEntityPacket extends DataPacket{
	const NETWORK_ID = Info::ADD_ITEM_ENTITY_PACKET;

	public $eid;
	/** @var Item */
	public $item;
	public $x;
	public $y;
	public $z;
	public $yaw = 0;
	public $pitch = 0;
	public $roll = 0;

	public function decode(){

	}

	public function encode(){
		$this->reset();
		$this->buffer .= \pack("N", $this->eid);
		$this->putSlot($this->item);
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->x) : \strrev(\pack("f", $this->x)));
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->y) : \strrev(\pack("f", $this->y)));
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->z) : \strrev(\pack("f", $this->z)));
		$this->buffer .= \chr((int) $this->yaw);
		$this->buffer .= \chr((int) $this->pitch);
		$this->buffer .= \chr((int) $this->roll);
	}
}
