<?php

namespace pocketmine\network\protocol\v91;

use pocketmine\item\Item;

class SendInventoryPacket extends DataPacket{
	const NETWORK_ID = Info::SEND_INVENTORY_PACKET;

	public $eid;
	public $windowid;
	public $slots = [];
	public $armor = [];

	public function clean(){
		$this->slots = [];
		$this->armor = [];
		return parent::clean();
	}

	public function decode(){
		$this->eid = (\PHP_INT_SIZE === 8 ? \unpack("N", $this->get(4))[1] << 32 >> 32 : \unpack("N", $this->get(4))[1]);
		$this->windowid = \ord($this->get(1));
		$count = \unpack("n", $this->get(2))[1];
		for($s = 0; $s < $count and !$this->feof(); ++$s){
			$this->slots[$s] = $this->getSlot();
		}
		if($this->windowid === 1){ //Armor is sent
			for($s = 0; $s < 4 and !$this->feof(); ++$s){
				$this->armor[$s] = $this->getSlot();
			}
		}
	}

	public function encode(){
		$this->reset();
		$this->buffer .= \pack("N", $this->eid);
		$this->buffer .= \chr($this->windowid);
		$this->buffer .= \pack("n", \count($this->slots));
		foreach($this->slots as $slot){
			$this->putSlot($slot);
		}
		if($this->windowid === 1 and \count($this->armor) === 4){
			for($s = 0; $s < 4; ++$s){
				$this->putSlot($this->armor[$s]);
			}
		}
	}
}
