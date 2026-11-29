<?php

namespace pocketmine\network\protocol\v14;

class RotateHeadPacket extends DataPacket{
	const NETWORK_ID = Info::ROTATE_HEAD_PACKET;

	public $eid;
	public $yaw = 0;

	/** @see SetEntityMotionPacket::$entities */
	public $entities = [];

	public function clean(){
		$this->entities = [];
		return parent::clean();
	}

	public function decode(){

	}

	public function encode(){
		$this->reset();
		//0.8 carries exactly one entity per packet.
		$this->buffer .= \pack("N", $this->eid);
		$this->buffer .= \chr((int) ($this->yaw * (256 / 360)) & 0xff);
	}
}
