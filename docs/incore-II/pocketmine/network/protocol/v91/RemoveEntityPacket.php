<?php

namespace pocketmine\network\protocol\v91;

class RemoveEntityPacket extends DataPacket{
	const NETWORK_ID = Info::REMOVE_ENTITY_PACKET;

	public $eid;

	public function decode(){

	}

	public function encode(){
		$this->reset();
		$this->buffer .= \pack("N", $this->eid);
	}
}
