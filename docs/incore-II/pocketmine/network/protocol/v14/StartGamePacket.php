<?php

namespace pocketmine\network\protocol\v14;

class StartGamePacket extends DataPacket{
	const NETWORK_ID = Info::START_GAME_PACKET;

	public $seed;
	public $generator;
	public $gamemode;
	public $eid;
	public $x;
	public $y;
	public $z;

	public function decode(){

	}

	public function encode(){
		$this->reset();
		$this->buffer .= \pack("N", $this->seed);
		$this->buffer .= \pack("N", $this->generator);
		$this->buffer .= \pack("N", $this->gamemode);
		$this->buffer .= \pack("N", $this->eid);
		//0.8 has no dedicated spawn block: the client always spawns on the
		//x/y/z triple below and only SetSpawnPositionPacket moves the compass.
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->x) : \strrev(\pack("f", $this->x)));
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->y) : \strrev(\pack("f", $this->y)));
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $this->z) : \strrev(\pack("f", $this->z)));
	}
}
