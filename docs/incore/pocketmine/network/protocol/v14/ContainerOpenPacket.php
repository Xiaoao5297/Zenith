<?php

namespace pocketmine\network\protocol\v14;

class ContainerOpenPacket extends DataPacket{
	const NETWORK_ID = Info::CONTAINER_OPEN_PACKET;

	public $windowid;
	public $type;
	public $slots = 0;
	public $x;
	public $y;
	public $z;

	public function decode(){

	}

	public function encode(){
		$this->reset();
		$this->buffer .= \chr($this->windowid);
		$this->buffer .= \chr($this->type);
		//0.8 carries the slot count in a single byte.
		$this->buffer .= \chr((int) $this->slots & 0xff);
		$this->buffer .= \pack("N", $this->x);
		$this->buffer .= \pack("N", $this->y);
		$this->buffer .= \pack("N", $this->z);
	}
}
