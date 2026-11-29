<?php

namespace pocketmine\network\protocol\v14;

/**
 * Client -> server hint that the client wants a chunk.
 *
 * The 0.8 reference implementation ignores it: terrain is always pushed by the
 * server. It is decoded so the packet is recognised and can drive 0.8 terrain
 * delivery when the client runs ahead of the server-side view.
 */
class RequestChunkPacket extends DataPacket{
	const NETWORK_ID = Info::REQUEST_CHUNK_PACKET;

	public $chunkX;
	public $chunkZ;

	public function decode(){
		$this->chunkX = (\PHP_INT_SIZE === 8 ? \unpack("N", $this->get(4))[1] << 32 >> 32 : \unpack("N", $this->get(4))[1]);
		$this->chunkZ = (\PHP_INT_SIZE === 8 ? \unpack("N", $this->get(4))[1] << 32 >> 32 : \unpack("N", $this->get(4))[1]);
	}

	public function encode(){

	}

	public function toCurrentPacket(){
		return null;
	}
}
