<?php

namespace pocketmine\network\protocol\v91;

class LevelEventPacket extends DataPacket{
	const NETWORK_ID = Info::LEVEL_EVENT_PACKET;

	public $evid;
	public $x;
	public $y;
	public $z;
	public $data;

	public function decode(){

	}

	public function encode(){
		$this->reset();
		$this->buffer .= \pack("n", $this->evid);
		$this->buffer .= \pack("N", $this->x);
		$this->buffer .= \pack("n", $this->y);
		$this->buffer .= \pack("N", $this->z);
		$this->buffer .= \pack("N", $this->data);
	}
}
