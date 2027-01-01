<?php

namespace pocketmine\network\protocol;

#include <rules/DataPacket.h>


class PlayerListPacket extends DataPacket{
	const NETWORK_ID = Info::PLAYER_LIST_PACKET;

	const TYPE_ADD = 0;
	const TYPE_REMOVE = 1;

	//REMOVE: UUID, ADD: UUID, entity id, name, isSlim, skin
	/** @var array[] */
	public $entries = [];
	public $type;

	public function clean(){
		$this->entries = [];
		return parent::clean();
	}

	public function decode(){

	}

	public function encode(){
		$this->reset();
		$this->putByte($this->type);
		$this->putInt(count($this->entries));
		foreach($this->entries as $d){
			if($this->type === self::TYPE_ADD){
				$this->putUUID($d[0]);
				$this->putLong($d[1]);
				$this->putString($d[2]);
				$protocol = (int) ($this->protocol ?? 0);
				if(ProtocolCompatibility::isProtocol012($protocol)){
					// 0.12 旧客户端: isSlim 字节 + skin; 0.13.1+/0.14+ 使用 skinName 字符串格式
					$isSlim = is_bool($d[3]) ? $d[3] : (stripos((string) $d[3], "alex") !== false);
					$this->putByte($isSlim ? 1 : 0);
					$this->putString($d[4]);
				}else{
					$this->putString($d[3]);
					$this->putString($d[4]);
				}
			}else{
				$this->putUUID($d[0]);
			}
		}
	}

}
