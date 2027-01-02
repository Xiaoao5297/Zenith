<?php

namespace pocketmine\network\protocol\v18;

class AdventureSettingsPacket extends DataPacket{
	const NETWORK_ID = Info::ADVENTURE_SETTINGS_PACKET;

	public $flags;

	public function decode(){

	}

	public function encode(){
		$this->reset();
		$this->buffer .= \pack("N", $this->flags);
	}
}
