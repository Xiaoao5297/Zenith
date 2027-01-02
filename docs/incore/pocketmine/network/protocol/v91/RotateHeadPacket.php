<?php

namespace pocketmine\network\protocol\v91;

class RotateHeadPacket extends DataPacket{
	const NETWORK_ID = Info::ROTATE_HEAD_PACKET;

	/** @var array[] [eid, yaw] */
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
			$this->buffer .= \chr((int) ($d[1] * (256 / 360)));
		}
	}
}
