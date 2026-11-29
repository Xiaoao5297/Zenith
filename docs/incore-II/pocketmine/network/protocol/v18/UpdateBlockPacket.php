<?php

namespace pocketmine\network\protocol\v18;

class UpdateBlockPacket extends DataPacket{
	const NETWORK_ID = Info::UPDATE_BLOCK_PACKET;

	public $x;
	public $z;
	public $y;
	public $block;
	public $meta;

	public function decode(){

	}

	public function encode(){
		$this->reset();
		$this->buffer .= \pack("N", $this->x);
		$this->buffer .= \pack("N", $this->z);
		$this->buffer .= \chr($this->y);
		$this->buffer .= \chr($this->block);
		$this->buffer .= \chr($this->meta);
	}
}
