<?php

namespace pocketmine\network\protocol;

#include <rules/DataPacket.h>


class AdventureSettingsPacket extends DataPacket{
	const NETWORK_ID = Info::ADVENTURE_SETTINGS_PACKET;

	public $flags;
	public $userPermission;
	public $globalPermission;

	public function decode(){

	}
/*
	public function encode(){
		$this->reset();
		$this->putInt($this->flags);
		$this->putInt($this->userPermission);
		$this->putInt($this->globalPermission);
	}
*/
    public function encode(){
        $this->reset();
        $protocol = (int) ($this->protocol ?? 0);
        // 0.12/0.13 与 0.14.0/0.14.1 (协议 < 60) 只有 flags; 0.14.2+ 才追加两个权限字段
        $this->putInt($this->flags);
        if($protocol === 0 or $protocol >= 60){
            $this->putInt($this->userPermission);
            $this->putInt($this->globalPermission);
        }
    }
}