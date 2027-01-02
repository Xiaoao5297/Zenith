<?php

namespace pocketmine\network\protocol;

#include <rules/DataPacket.h>


class FullChunkDataPacket extends DataPacket{
	const NETWORK_ID = Info::FULL_CHUNK_DATA_PACKET;
	
	const ORDER_COLUMNS = 0;
	const ORDER_LAYERED = 1;

	public $chunkX;
	public $chunkZ;
	public $order = self::ORDER_COLUMNS;
	public $data;

	public function decode(){
		$remaining = strlen((string) $this->buffer) - $this->offset;
		if($this->offset < 0 or $remaining < 13){
			throw new \UnexpectedValueException("Truncated chunk packet header");
		}
		$chunkX = $this->getInt();
		$chunkZ = $this->getInt();
		$order = $this->getByte();
		$length = $this->getInt();
		if($length < 0 or $length !== strlen((string) $this->buffer) - $this->offset){
			throw new \UnexpectedValueException("Invalid chunk payload length");
		}
		$this->chunkX = $chunkX;
		$this->chunkZ = $chunkZ;
		$this->order = $order;
		$this->data = $this->get($length);
	}

	public function encode(){
		$this->reset();
        $this->putInt($this->chunkX);
        $this->putInt($this->chunkZ);
        $this->putByte($this->order);
		$this->putInt(strlen((string) $this->data));
		$this->put($this->data);
	}

}
