<?php

namespace pocketmine\network\protocol\v14;

class PlayerEquipmentPacket extends DataPacket{
	const NETWORK_ID = Info::PLAYER_EQUIPMENT_PACKET;

	public $eid;
	public $item;
	public $meta;
	public $slot;

	public function decode(){
		$this->eid = (\PHP_INT_SIZE === 8 ? \unpack("N", $this->get(4))[1] << 32 >> 32 : \unpack("N", $this->get(4))[1]);
		$this->item = \unpack("n", $this->get(2))[1];
		$this->meta = \unpack("n", $this->get(2))[1];
		$this->slot = \ord($this->get(1));
	}

	public function encode(){
		$this->reset();
		$this->buffer .= \pack("N", $this->eid);
		$this->buffer .= \pack("n", $this->item);
		$this->buffer .= \pack("n", $this->meta);
		$this->buffer .= \chr($this->slot);
	}

	public function toCurrentPacket(){
		$pk = new \pocketmine\network\protocol\MobEquipmentPacket();
		$pk->eid = $this->eid;
		$pk->item = \pocketmine\item\Item::get((int) $this->item, (int) $this->meta, 1);
		$pk->slot = (int) $this->slot;
		$pk->selectedSlot = (int) $this->slot;
		return $pk;
	}
}
