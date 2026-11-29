<?php

namespace pocketmine\network\protocol\v14;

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
		$this->buffer .= \pack("n", (int) $this->evid & 0xffff);
		//0.8 uses shorts for all three coordinates (0.9 widened x/z to ints).
		$this->buffer .= \pack("n", (int) $this->x & 0xffff);
		$this->buffer .= \pack("n", (int) $this->y & 0xffff);
		$this->buffer .= \pack("n", (int) $this->z & 0xffff);
		$this->buffer .= \pack("N", $this->data);
	}
}
