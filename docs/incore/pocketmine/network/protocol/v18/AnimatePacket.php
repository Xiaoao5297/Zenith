<?php

namespace pocketmine\network\protocol\v18;

class AnimatePacket extends DataPacket{
	const NETWORK_ID = Info::ANIMATE_PACKET;

	public $action;
	public $eid;

	public function decode(){
		$this->action = \ord($this->get(1));
		$this->eid = (\PHP_INT_SIZE === 8 ? \unpack("N", $this->get(4))[1] << 32 >> 32 : \unpack("N", $this->get(4))[1]);
	}

	public function encode(){
		$this->reset();
		$this->buffer .= \chr($this->action);
		$this->buffer .= \pack("N", $this->eid);
	}

	public function toCurrentPacket(){
		$pk = new \pocketmine\network\protocol\AnimatePacket();
		$pk->action = $this->action ?? 0;
		$pk->eid = $this->eid ?? 0;
		return $pk;
	}
}
