<?php

namespace pocketmine\network\protocol\v91;

class SetTimePacket extends DataPacket{
	const NETWORK_ID = Info::SET_TIME_PACKET;

	public $time;
	public $started = true;

	public function decode(){

	}

	public function encode(){
		$this->reset();
		// 0.10 uses a 19200-tick day while the core uses 24000.
		$this->buffer .= \pack("N", (int) ((($this->time % 24000 + 24000) % 24000) / 24000 * 19200));
		$this->buffer .= \chr($this->started == true ? 0x80 : 0x00);
	}
}
