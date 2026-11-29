<?php

namespace pocketmine\network\protocol\v14;

class AddMobPacket extends DataPacket{
	const NETWORK_ID = Info::ADD_MOB_PACKET;

	public $eid;
	public $type;
	public $x;
	public $y;
	public $z;
	public $pitch;
	public $yaw;
	public $metadata = [];

	public function decode(){

	}

	public function encode(){
		$this->reset();
		$this->buffer .= \pack("N", $this->eid);
		$this->buffer .= \pack("N", $this->type);
		//0.8 sends mob coordinates as floats (0.9/0.10 switched them to ints).
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->x) : \strrev(\pack("f", $this->x)));
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->y) : \strrev(\pack("f", $this->y)));
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->z) : \strrev(\pack("f", $this->z)));
		$this->buffer .= \chr((int) \floor($this->yaw * (256 / 360)));
		$this->buffer .= \chr((int) \floor($this->pitch * (256 / 360)));
		$this->putMetadata(is_array($this->metadata) ? $this->metadata : []);
	}
}
