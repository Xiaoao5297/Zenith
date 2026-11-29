<?php

namespace pocketmine\network\protocol\v14;

class MovePlayerPacket extends DataPacket{
	const NETWORK_ID = Info::MOVE_PLAYER_PACKET;

	public $eid;
	public $x;
	public $y;
	public $z;
	public $yaw;
	public $bodyYaw;
	public $pitch;

	/**
	 * 0.8 has NO trailing flags byte (teleport/onGround only showed up in 0.9),
	 * so a MODE_RESET correction is sent as a plain MovePlayerPacket. The flags
	 * are kept as properties so the shared converter can keep using the same code.
	 */
	public $teleport = false;
	public $onGround = true;

	public function clean(){
		$this->teleport = false;
		return parent::clean();
	}

	public function decode(){
		$this->eid = (\PHP_INT_SIZE === 8 ? \unpack("N", $this->get(4))[1] << 32 >> 32 : \unpack("N", $this->get(4))[1]);
		$this->x = (\ENDIANNESS === 0 ? \unpack("f", $this->get(4))[1] : \unpack("f", \strrev($this->get(4)))[1]);
		$this->y = (\ENDIANNESS === 0 ? \unpack("f", $this->get(4))[1] : \unpack("f", \strrev($this->get(4)))[1]);
		$this->z = (\ENDIANNESS === 0 ? \unpack("f", $this->get(4))[1] : \unpack("f", \strrev($this->get(4)))[1]);
		$this->yaw = (\ENDIANNESS === 0 ? \unpack("f", $this->get(4))[1] : \unpack("f", \strrev($this->get(4)))[1]);
		$this->pitch = (\ENDIANNESS === 0 ? \unpack("f", $this->get(4))[1] : \unpack("f", \strrev($this->get(4)))[1]);
		$this->bodyYaw = (\ENDIANNESS === 0 ? \unpack("f", $this->get(4))[1] : \unpack("f", \strrev($this->get(4)))[1]);
		$this->teleport = false;
		$this->onGround = true;
	}

	public function encode(){
		$this->reset();
		$this->buffer .= \pack("N", $this->eid);
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->x) : \strrev(\pack("f", $this->x)));
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->y) : \strrev(\pack("f", $this->y)));
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->z) : \strrev(\pack("f", $this->z)));
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->yaw) : \strrev(\pack("f", $this->yaw)));
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->pitch) : \strrev(\pack("f", $this->pitch)));
		$this->bodyYaw = $this->bodyYaw ?? $this->yaw;
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->bodyYaw) : \strrev(\pack("f", $this->bodyYaw)));
	}

	public function toCurrentPacket(){
		$pk = new \pocketmine\network\protocol\MovePlayerPacket();
		$pk->eid = $this->eid ?? 0;
		$pk->x = $this->x ?? 0;
		$pk->y = $this->y ?? 0;
		$pk->z = $this->z ?? 0;
		$pk->yaw = $this->yaw ?? 0;
		$pk->bodyYaw = $this->bodyYaw ?? $this->yaw ?? 0;
		$pk->pitch = $this->pitch ?? 0;
		$pk->mode = \pocketmine\network\protocol\MovePlayerPacket::MODE_NORMAL;
		$pk->onGround = true;
		return $pk;
	}
}
