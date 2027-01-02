<?php

namespace pocketmine\network\protocol\v91;

class ContainerClosePacket extends DataPacket{
	const NETWORK_ID = Info::CONTAINER_CLOSE_PACKET;

	public $windowid;

	public function decode(){
		$this->windowid = \ord($this->get(1));
	}

	public function encode(){
		$this->reset();
		$this->buffer .= \chr($this->windowid);
	}

	public function toCurrentPacket(){
		$pk = new \pocketmine\network\protocol\ContainerClosePacket();
		$pk->windowid = $this->windowid;
		return $pk;
	}
}
