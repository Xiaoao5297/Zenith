<?php

namespace pocketmine\network\protocol\v18;

use pocketmine\utils\Binary;

class AddPlayerPacket extends DataPacket{
	const NETWORK_ID = Info::ADD_PLAYER_PACKET;

	public $clientID;
	public $username;
	public $eid;
	public $x;
	public $y;
	public $z;
	public $speedX = 0;
	public $speedY = 0;
	public $speedZ = 0;
	public $pitch;
	public $yaw;
	public $item = 0;
	public $meta = 0;
	public $metadata = [];
	public $links = [];

	public function decode(){

	}

	public function encode(){
		$this->reset();
		$this->buffer .= Binary::writeLong($this->clientID);
		$this->putString($this->username);
		$this->buffer .= \pack("N", $this->eid);
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->x) : \strrev(\pack("f", $this->x)));
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->y) : \strrev(\pack("f", $this->y)));
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->z) : \strrev(\pack("f", $this->z)));
		$this->buffer .= \chr((int) ($this->yaw * (256 / 360)));
		$this->buffer .= \chr((int) ($this->pitch * (256 / 360)));
		$this->buffer .= \pack("n", $this->item);
		$this->buffer .= \pack("n", $this->meta);
		$this->putMetadata(is_array($this->metadata) ? $this->metadata : []);
	}
}
