<?php

namespace pocketmine\network\protocol\v14;

use pocketmine\item\Item;

class DropItemPacket extends DataPacket{
	const NETWORK_ID = Info::DROP_ITEM_PACKET;

	public $eid;
	public $unknown;
	public $item;

	public function decode(){
		$this->eid = (\PHP_INT_SIZE === 8 ? \unpack("N", $this->get(4))[1] << 32 >> 32 : \unpack("N", $this->get(4))[1]);
		$this->unknown = \ord($this->get(1));
		$this->item = $this->getSlot();
	}

	public function encode(){

	}

	public function toCurrentPacket(){
		$pk = new \pocketmine\network\protocol\DropItemPacket();
		$pk->type = $this->unknown ?? 0;
		$pk->item = $this->item;
		return $pk;
	}
}
