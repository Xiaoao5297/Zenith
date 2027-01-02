<?php

namespace pocketmine\network\protocol\v14;

class SetEntityDataPacket extends DataPacket{
	const NETWORK_ID = Info::SET_ENTITY_DATA_PACKET;

	public $eid;
	public $metadata = [];

	public function decode(){

	}

	public function encode(){
		$this->reset();
		$this->buffer .= \pack("N", $this->eid);
		$this->putMetadata(is_array($this->metadata) ? $this->metadata : []);
	}
}
