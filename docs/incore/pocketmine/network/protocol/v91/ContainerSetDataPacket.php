<?php

namespace pocketmine\network\protocol\v91;

class ContainerSetDataPacket extends DataPacket{
	const NETWORK_ID = Info::CONTAINER_SET_DATA_PACKET;

	public $windowid;
	public $property;
	public $value;

	public function decode(){

	}

	public function encode(){
		$this->reset();
		$this->buffer .= \chr($this->windowid);
		$this->buffer .= \pack("n", $this->property);
		$this->buffer .= \pack("n", $this->value);
	}
}
