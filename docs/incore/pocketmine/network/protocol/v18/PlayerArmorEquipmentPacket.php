<?php

namespace pocketmine\network\protocol\v18;

class PlayerArmorEquipmentPacket extends DataPacket{
	const NETWORK_ID = Info::PLAYER_ARMOR_EQUIPMENT_PACKET;

	public $eid;
	public $slots = [];

	public function clean(){
		$this->slots = [];
		return parent::clean();
	}

	public function decode(){
		$this->eid = (\PHP_INT_SIZE === 8 ? \unpack("N", $this->get(4))[1] << 32 >> 32 : \unpack("N", $this->get(4))[1]);
		for($i = 0; $i < 4 and !$this->feof(); ++$i){
			$this->slots[$i] = \ord($this->get(1));
		}
	}

	public function encode(){
		$this->reset();
		$this->buffer .= \pack("N", $this->eid);
		for($i = 0; $i < 4; ++$i){
			$this->buffer .= \chr((int) ($this->slots[$i] ?? 255));
		}
	}
}
