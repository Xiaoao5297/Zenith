<?php
namespace pocketmine\network\protocol;

#include <rules/DataPacket.h>

class StartGamePacket extends DataPacket{
    const NETWORK_ID = Info::START_GAME_PACKET;
    
    public $seed;
    public $dimension;
    public $generator;
    public $gamemode;
    public $eid;
    public $spawnX;
    public $spawnY;
    public $spawnZ;
    public $x;
    public $y;
    public $z;
    public $unknown = "";
    
    public function decode(){
        // 解码逻辑
    }
    
public function encode(){
    $this->reset();
    $this->putInt($this->seed);
    $this->putByte($this->dimension);
    $this->putInt($this->generator);
    $this->putInt($this->gamemode);
    $this->putLong($this->eid);
    $this->putInt($this->spawnX);
    $this->putInt($this->spawnY);
    $this->putInt($this->spawnZ);
    $this->putFloat($this->x);
    $this->putFloat($this->y);
    $this->putFloat($this->z);

    // 0.12/0.13 与 0.14.0/0.14.1 (协议 < 60) 用旧格式, 0.14.2+ 用新格式
    $protocol = (int) ($this->protocol ?? 0);
    if($protocol > 0 and $protocol < 60){
        $this->putByte(0);
    } else { // 0.14.2+ / 默认核心协议
        $this->putByte(1);
        $this->putByte(1);
        $this->putByte(0);
        $this->putString($this->unknown);
    }
}
}