<?php

namespace pocketmine\network\protocol\v91;

/**
 * 0.10 chunk payload:
 *
 * zlib_deflate(
 *     LInt chunkX . LInt chunkZ .
 *     blockIds(32768) . blockData(16384) . skyLight(16384) . blockLight(16384) .
 *     biomeIds(256) . biomeColors(1024) . tileNBT
 * )
 *
 * The chunk coordinates and the whole payload are compressed INSIDE the packet,
 * unlike newer protocols which compress on the RakLib batch level.
 */
class FullChunkDataPacket extends DataPacket{
	const NETWORK_ID = Info::FULL_CHUNK_DATA_PACKET;

	public $chunkX;
	public $chunkZ;
	public $data;

	public function decode(){

	}

	public function encode(){
		$this->reset();
		$this->buffer .= $this->data;
	}
}
