<?php

namespace pocketmine\network\protocol\v91;

class LoginStatusPacket extends DataPacket{
	const NETWORK_ID = Info::LOGIN_STATUS_PACKET;

	const LOGIN_SUCCESS = 0;
	const LOGIN_FAILED_CLIENT = 1;
	const LOGIN_FAILED_SERVER = 2;

	public $status;

	public function decode(){

	}

	public function encode(){
		$this->reset();
		$this->buffer .= \pack("N", $this->status);
	}
}
