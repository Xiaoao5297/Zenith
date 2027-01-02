<?php

namespace pocketmine\network\protocol\v18;

class TakeItemEntityPacket extends DataPacket{
	const NETWORK_ID = Info::TAKE_ITEM_ENTITY_PACKET;

	public $target;
	public $eid;

	public function decode(){

	}

	public function encode(){
		$this->reset();
		$this->buffer .= \pack("N", $this->target);
		$this->buffer .= \pack("N", $this->eid);
	}
}
