<?php

namespace pocketmine\network\protocol\v14;

/**
 * 0.8 terrain packet.
 *
 * Unlike 0.9+ there is no zlib wrapper and no length field: the payload is a
 * raw column stream that the client walks by reading one flag byte per column.
 * RakLib splits the ~49 KB buffer over several RakNet frames on its own.
 */
class ChunkDataPacket extends DataPacket{
	const NETWORK_ID = Info::CHUNK_DATA_PACKET;

	public $chunkX;
	public $chunkZ;
	public $data;

	public function decode(){

	}

	public function encode(){
		$this->reset();
		$this->buffer .= \pack("N", $this->chunkX);
		$this->buffer .= \pack("N", $this->chunkZ);
		$this->buffer .= (string) $this->data;
	}
}
