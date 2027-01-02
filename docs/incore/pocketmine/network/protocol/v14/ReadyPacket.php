<?php

namespace pocketmine\network\protocol\v14;

/**
 * Client -> server: the 0.8 client asks to be spawned.
 *
 * status === 1 means "spawn me now". 0.9 removed this packet and spawns
 * implicitly, but InCore's own spawn flow (chunk threshold -> doFirstSpawn)
 * already covers it, so the packet is only consumed to keep it out of the
 * "unknown packet" path and to nudge terrain delivery.
 */
class ReadyPacket extends DataPacket{
	const NETWORK_ID = Info::READY_PACKET;

	const STATUS_SPAWN = 1;
	const STATUS_CHUNKS_LOADED = 2;

	public $status = 0;

	public function decode(){
		$this->status = \ord($this->get(1));
	}

	public function encode(){

	}

	public function toCurrentPacket(){
		return null;
	}
}
