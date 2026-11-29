<?php

namespace pocketmine\network\protocol\v91;

class ChatPacket extends DataPacket{
	const NETWORK_ID = Info::CHAT_PACKET;

	public $message;

	public function decode(){
		$this->message = $this->getString();
	}

	public function encode(){
		$this->reset();
		$this->putString($this->message);
	}

	/**
	 * Some 0.10.x builds send chat input through CHAT_PACKET instead of
	 * MESSAGE_PACKET. Convert it to core TextPacket TYPE_CHAT as well so the
	 * chat event fires for those clients too.
	 */
	public function toCurrentPacket(){
		$pk = new \pocketmine\network\protocol\TextPacket();
		$pk->type = \pocketmine\network\protocol\TextPacket::TYPE_CHAT;
		$pk->source = "";
		$pk->message = (string) ($this->message ?? "");
		return $pk;
	}
}
