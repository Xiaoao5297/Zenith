<?php

namespace pocketmine\network\protocol\v18;

use pocketmine\utils\Binary;

class RemovePlayerPacket extends DataPacket{
	const NETWORK_ID = Info::REMOVE_PLAYER_PACKET;

	public $eid;
	public $clientID;

	public function decode(){

	}

	public function encode(){
		$this->reset();
		$this->buffer .= \pack("N", $this->eid);
		$this->buffer .= Binary::writeLong($this->clientID);
	}
}
