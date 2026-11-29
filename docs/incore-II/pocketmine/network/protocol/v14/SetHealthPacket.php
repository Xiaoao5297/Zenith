<?php

namespace pocketmine\network\protocol\v14;

class SetHealthPacket extends DataPacket{
	const NETWORK_ID = Info::SET_HEALTH_PACKET;

	public $health;

	public function decode(){
		$this->health = \ord($this->get(1));
	}

	public function encode(){
		$this->reset();
		$this->buffer .= \chr((int) $this->health);
	}
}
