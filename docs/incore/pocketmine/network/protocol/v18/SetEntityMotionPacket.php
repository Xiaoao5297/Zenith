<?php

namespace pocketmine\network\protocol\v18;

class SetEntityMotionPacket extends DataPacket{
	const NETWORK_ID = Info::SET_ENTITY_MOTION_PACKET;

	/** @var array[] [eid, motX, motY, motZ] */
	public $entities = [];

	public function clean(){
		$this->entities = [];
		return parent::clean();
	}

	public function decode(){

	}

	public function encode(){
		$this->reset();
		$this->buffer .= \pack("N", \count($this->entities));
		foreach($this->entities as $d){
			$this->buffer .= \pack("N", $d[0]); //eid
			$this->buffer .= \pack("n", (int) ($d[1] * 8000)); //motX
			$this->buffer .= \pack("n", (int) ($d[2] * 8000)); //motY
			$this->buffer .= \pack("n", (int) ($d[3] * 8000)); //motZ
		}
	}
}
