<?php

namespace pocketmine\network\protocol\v91;

class ContainerOpenPacket extends DataPacket{
	const NETWORK_ID = Info::CONTAINER_OPEN_PACKET;

	public $windowid;
	public $type;
	public $slots;
	public $x;
	public $y;
	public $z;

	public function decode(){

	}

	public function encode(){
		$this->reset();
		$this->buffer .= \chr($this->windowid);
		$this->buffer .= \chr($this->type);
		$this->buffer .= \pack("n", $this->slots);
		$this->buffer .= \pack("N", $this->x);
		$this->buffer .= \pack("N", $this->y);
		$this->buffer .= \pack("N", $this->z);
	}
}
