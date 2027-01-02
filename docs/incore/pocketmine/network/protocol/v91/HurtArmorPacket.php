<?php

namespace pocketmine\network\protocol\v91;

class HurtArmorPacket extends DataPacket{
	const NETWORK_ID = Info::HURT_ARMOR_PACKET;

	public $health;

	public function decode(){

	}

	public function encode(){
		$this->reset();
		$this->buffer .= \chr((int) $this->health);
	}
}
