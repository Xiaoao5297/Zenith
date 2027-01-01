<?php

namespace pocketmine\network\protocol;

#include <rules/DataPacket.h>


class LoginPacket extends DataPacket{
	const NETWORK_ID = Info::LOGIN_PACKET;

	public $username;
	public $protocol1;
	public $protocol2;
	public $clientId;

	public $clientUUID;
	public $serverAddress;
	public $clientSecret;

	public $skinName = null;
	public $skin = null;
	public $slim = false;

	public function decode(){
		$this->username = (string) $this->getString();
		// 限制用户名长度，防止内存/日志攻击
		if(strlen($this->username) > 32){
			$this->username = substr($this->username, 0, 32);
		}
		$this->protocol1 = $this->getInt();
		$this->protocol2 = $this->getInt();
		if($this->protocol1 < 21 or $this->protocol1 > 70){
			$this->setBuffer(null, 0);
			return;
		}
		$this->clientId = $this->getLong();
		$this->clientUUID = $this->getUUID();
		$this->serverAddress = (string) $this->getString();
		$this->clientSecret = (string) $this->getString();
		if(ProtocolCompatibility::isProtocol012((int) $this->protocol1)){
			// 0.12 皮肤格式: slim标志 + 皮肤数据
			$this->slim = $this->getByte() > 0;
			$this->skinName = $this->slim ? "Standard_Alex" : "Standard_Steve";
			$this->skin = (string) $this->getString();
		}else{
			// 0.13.1+ / 0.14+ 皮肤格式: skinName + 皮肤数据
			// 注意 0.13.0 旧格式与 0.13.1+ 协议号重叠(均为 38)，这里保持 0.13.1+ 格式；
			// 0.13.0 默认 Steve 的旧字节 [slim=0][extra=0] 恰好等价于空 skinName 字符串。
			$this->skinName = (string) $this->getString();
			$this->skin = (string) $this->getString();
		}
	}

	public function encode(){

	}

}