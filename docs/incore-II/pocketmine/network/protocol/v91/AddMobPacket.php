<?php

namespace pocketmine\network\protocol\v91;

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
		$this->buffer .= \pack("N", (int) $this->x);
		$this->buffer .= \pack("N", (int) $this->y);
		$this->buffer .= \pack("N", (int) $this->z);
		$this->buffer .= \chr((int) \floor($this->yaw * (256 / 360)));
		$this->buffer .= \chr((int) \floor($this->pitch * (256 / 360)));
		$this->putMetadata(is_array($this->metadata) ? $this->metadata : []);
	}
}
