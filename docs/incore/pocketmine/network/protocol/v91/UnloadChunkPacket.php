<?php

namespace pocketmine\network\protocol\v91;

class UnloadChunkPacket extends DataPacket{
	const NETWORK_ID = Info::UNLOAD_CHUNK_PACKET;

	public $chunkX;
	public $chunkZ;

	public function decode(){

	}

	public function encode(){
		$this->reset();
		$this->buffer .= \pack("N", $this->chunkX);
		$this->buffer .= \pack("N", $this->chunkZ);
	}
}
