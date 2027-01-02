<?php

namespace pocketmine\network\protocol\v18;

class TileEventPacket extends DataPacket{
	const NETWORK_ID = Info::TILE_EVENT_PACKET;

	public $x;
	public $y;
	public $z;
	public $case1;
	public $case2;

	public function decode(){

	}

	public function encode(){
		$this->reset();
		$this->buffer .= \pack("N", $this->x);
		$this->buffer .= \pack("N", $this->y);
		$this->buffer .= \pack("N", $this->z);
		$this->buffer .= \pack("N", $this->case1);
		$this->buffer .= \pack("N", $this->case2);
	}
}
