<?php

namespace pocketmine\network\protocol\v14;

class SetEntityMotionPacket extends DataPacket{
	const NETWORK_ID = Info::SET_ENTITY_MOTION_PACKET;

	public $eid;
	public $speedX = 0;
	public $speedY = 0;
	public $speedZ = 0;

	/**
	 * Core motion entries, kept so the shared converter can hand the same
	 * structure over for every legacy protocol. Only the first entry is
	 * encoded: 0.8 has no batched motion packet.
	 */
	public $entities = [];

	public function clean(){
		$this->entities = [];
		return parent::clean();
	}

	public function decode(){

	}

	public function encode(){
		$this->reset();
		//0.8 carries exactly one entity, quantised to 1/400 of a block per tick.
		$this->buffer .= \pack("N", $this->eid);
		$this->buffer .= \pack("n", (int) ($this->speedX * 400));
		$this->buffer .= \pack("n", (int) ($this->speedY * 400));
		$this->buffer .= \pack("n", (int) ($this->speedZ * 400));
	}
}
