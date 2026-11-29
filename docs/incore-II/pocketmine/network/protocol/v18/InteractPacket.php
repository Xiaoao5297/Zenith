<?php

namespace pocketmine\network\protocol\v18;

class InteractPacket extends DataPacket{
	const NETWORK_ID = Info::INTERACT_PACKET;

	public $action;
	public $eid;
	public $target;

	public function decode(){
		$this->action = \ord($this->get(1));
		$this->eid = (\PHP_INT_SIZE === 8 ? \unpack("N", $this->get(4))[1] << 32 >> 32 : \unpack("N", $this->get(4))[1]);
		$this->target = (\PHP_INT_SIZE === 8 ? \unpack("N", $this->get(4))[1] << 32 >> 32 : \unpack("N", $this->get(4))[1]);
	}

	public function encode(){
		$this->reset();
		$this->buffer .= \chr($this->action);
		$this->buffer .= \pack("N", $this->eid);
		$this->buffer .= \pack("N", $this->target);
	}

	public function toCurrentPacket(){
		$pk = new \pocketmine\network\protocol\InteractPacket();
		$pk->action = $this->action;
		$pk->eid = $this->eid ?? 0;
		$pk->target = $this->target;
		return $pk;
	}
}
