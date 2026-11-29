<?php

namespace pocketmine\network\protocol\v14;

class SetSpawnPositionPacket extends DataPacket{
	const NETWORK_ID = Info::SET_SPAWN_POSITION_PACKET;

	public $x;
	public $z;
	public $y;

	public function decode(){

	}

	public function encode(){
		$this->reset();
		$this->buffer .= \pack("N", $this->x);
		$this->buffer .= \pack("N", $this->z);
		$this->buffer .= \chr((int) $this->y);
	}
}
