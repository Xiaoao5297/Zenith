<?php

namespace pocketmine\network\protocol\v14;

class AddEntityPacket extends DataPacket{
	const NETWORK_ID = Info::ADD_ENTITY_PACKET;

	public $eid;
	public $type;
	public $x;
	public $y;
	public $z;
	public $did = 0;
	public $speedX = 0;
	public $speedY = 0;
	public $speedZ = 0;

	public function decode(){

	}

	public function encode(){
		$this->reset();
		$this->buffer .= \pack("N", $this->eid);
		//0.8 uses a single byte for the entity type and raw (unscaled) speeds.
		$this->buffer .= \chr((int) $this->type & 0xff);
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->x) : \strrev(\pack("f", $this->x)));
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->y) : \strrev(\pack("f", $this->y)));
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->z) : \strrev(\pack("f", $this->z)));
		$this->buffer .= \pack("N", $this->did);
		if($this->did > 0){
			$this->buffer .= \pack("n", (int) $this->speedX & 0xffff);
			$this->buffer .= \pack("n", (int) $this->speedY & 0xffff);
			$this->buffer .= \pack("n", (int) $this->speedZ & 0xffff);
		}
	}
}
