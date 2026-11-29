<?php

namespace pocketmine\network\protocol\v91;

class MessagePacket extends DataPacket{
	const NETWORK_ID = Info::MESSAGE_PACKET;

	public $source;
	public $message;

	public function decode(){
		$this->source = $this->getString();
		$this->message = $this->getString();
	}

	public function encode(){
		$this->reset();
		$this->putString($this->source ?? "");
		$this->putString($this->message ?? "");
	}

	/**
	 * 0.10 clients send chat input through MESSAGE_PACKET. Convert it to
	 * the core TextPacket TYPE_CHAT so Player::handleDataPacket processes the
	 * chat event like any other protocol version. Without this the packet is
	 * not a core DataPacket and gets silently dropped (0.10 players cannot chat).
	 */
	public function toCurrentPacket(){
		$pk = new \pocketmine\network\protocol\TextPacket();
		$pk->type = \pocketmine\network\protocol\TextPacket::TYPE_CHAT;
		$pk->source = (string) ($this->source ?? "");
		$pk->message = (string) ($this->message ?? "");
		return $pk;
	}
}
