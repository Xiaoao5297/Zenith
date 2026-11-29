<?php

namespace pocketmine\network\protocol\v14;

/**
 * 0.8 entity movement.
 *
 * MOVE_ENTITY_PACKET (0x90) is an empty stub in 0.8: the client only understands
 * the 0x93 "position + rotation" variant, which carries a single entity per
 * packet instead of the batched 0.9/0.10 list.
 */
class MoveEntityPosRotPacket extends DataPacket{
	const NETWORK_ID = Info::MOVE_ENTITY_PACKET_POSROT;

	public $eid;
	public $x;
	public $y;
	public $z;
	public $yaw;
	public $pitch;

	/** @see SetEntityMotionPacket::$entities */
	public $entities = [];

	public function clean(){
		$this->entities = [];
		return parent::clean();
	}

	public function decode(){

	}

	public function encode(){
		$this->reset();
		$this->buffer .= \pack("N", $this->eid);
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->x) : \strrev(\pack("f", $this->x)));
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->y) : \strrev(\pack("f", $this->y)));
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->z) : \strrev(\pack("f", $this->z)));
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->yaw) : \strrev(\pack("f", $this->yaw)));
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->pitch) : \strrev(\pack("f", $this->pitch)));
	}
}
