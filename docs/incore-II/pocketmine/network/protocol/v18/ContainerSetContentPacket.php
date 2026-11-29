<?php

namespace pocketmine\network\protocol\v18;

class ContainerSetContentPacket extends DataPacket{
	const NETWORK_ID = Info::CONTAINER_SET_CONTENT_PACKET;

	public $windowid;
	public $slots = [];
	public $hotbar = [];

	public function clean(){
		$this->slots = [];
		$this->hotbar = [];
		return parent::clean();
	}

	public function decode(){
		$this->windowid = \ord($this->get(1));
		$count = \unpack("n", $this->get(2))[1];
		for($s = 0; $s < $count and !$this->feof(); ++$s){
			$this->slots[$s] = $this->getSlot();
		}
		if($this->windowid === 0){
			$count = \unpack("n", $this->get(2))[1];
			for($s = 0; $s < $count and !$this->feof(); ++$s){
				$this->hotbar[$s] = (\PHP_INT_SIZE === 8 ? \unpack("N", $this->get(4))[1] << 32 >> 32 : \unpack("N", $this->get(4))[1]);
			}
		}
	}

	public function encode(){
		$this->reset();
		$this->buffer .= \chr($this->windowid);
		$this->buffer .= \pack("n", \count($this->slots));
		foreach($this->slots as $slot){
			$this->putSlot($slot);
		}
		if($this->windowid === 0 and \count($this->hotbar) > 0){
			$this->buffer .= \pack("n", \count($this->hotbar));
			foreach($this->hotbar as $slot){
				$this->buffer .= \pack("N", $slot);
			}
		}else{
			$this->buffer .= \pack("n", 0);
		}
	}

	public function toCurrentPacket(){
		$pk = new \pocketmine\network\protocol\ContainerSetContentPacket();
		$pk->windowid = $this->windowid;
		$pk->slots = $this->slots;
		$pk->hotbar = $this->hotbar;
		return $pk;
	}
}
