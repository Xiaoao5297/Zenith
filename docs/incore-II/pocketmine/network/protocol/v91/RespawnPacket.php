<?php

namespace pocketmine\network\protocol\v91;

class RespawnPacket extends DataPacket{
	const NETWORK_ID = Info::RESPAWN_PACKET;

	public $eid;
	public $x;
	public $y;
	public $z;

	public function decode(){
		$this->eid = (\PHP_INT_SIZE === 8 ? \unpack("N", $this->get(4))[1] << 32 >> 32 : \unpack("N", $this->get(4))[1]);
		$this->x = (\ENDIANNESS === 0 ? \unpack("f", $this->get(4))[1] : \unpack("f", \strrev($this->get(4)))[1]);
		$this->y = (\ENDIANNESS === 0 ? \unpack("f", $this->get(4))[1] : \unpack("f", \strrev($this->get(4)))[1]);
		$this->z = (\ENDIANNESS === 0 ? \unpack("f", $this->get(4))[1] : \unpack("f", \strrev($this->get(4)))[1]);
	}

	public function encode(){
		$this->reset();
		$this->buffer .= \pack("N", $this->eid);
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->x) : \strrev(\pack("f", $this->x)));
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->y) : \strrev(\pack("f", $this->y)));
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->z) : \strrev(\pack("f", $this->z)));
	}

	/**
	 * 0.10 clients press "Respawn" on the death screen and send this
	 * packet. The core server expects PlayerActionPacket::ACTION_RESPAWN
	 * instead, so without this translation the respawn request is silently
	 * dropped and the player stays stuck on the death screen (dead, unable to
	 * move while the server keeps rejecting their movement packets).
	 */
	public function toCurrentPacket(){
		$pk = new \pocketmine\network\protocol\PlayerActionPacket();
		$pk->eid = $this->eid;
		$pk->action = \pocketmine\network\protocol\PlayerActionPacket::ACTION_RESPAWN;
		$pk->x = 0;
		$pk->y = 0;
		$pk->z = 0;
		$pk->face = 0;
		return $pk;
	}
}
