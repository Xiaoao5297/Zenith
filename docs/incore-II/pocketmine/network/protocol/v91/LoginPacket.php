<?php

namespace pocketmine\network\protocol\v91;

class LoginPacket extends DataPacket{
	const NETWORK_ID = Info::LOGIN_PACKET;

	public $username;
	public $protocol1;
	public $protocol2;
	public $clientId;
	public $loginData;

	public function decode(){
		$this->username = $this->getString();
		$this->protocol1 = (\PHP_INT_SIZE === 8 ? \unpack("N", $this->get(4))[1] << 32 >> 32 : \unpack("N", $this->get(4))[1]);
		$this->protocol2 = (\PHP_INT_SIZE === 8 ? \unpack("N", $this->get(4))[1] << 32 >> 32 : \unpack("N", $this->get(4))[1]);
		$this->clientId = (\PHP_INT_SIZE === 8 ? \unpack("N", $this->get(4))[1] << 32 >> 32 : \unpack("N", $this->get(4))[1]);
		try{
			$this->loginData = $this->getString();
		}catch(\Throwable $e){
			$this->loginData = "";
		}
	}

	public function encode(){

	}

	public function toCurrentPacket(){
		$pk = new \pocketmine\network\protocol\LoginPacket();
		$pk->username = $this->username ?? "";
		$pk->protocol1 = $this->protocol1 ?? Info::CURRENT_PROTOCOL;
		$pk->protocol2 = $this->protocol2 ?? $pk->protocol1;
		$pk->clientId = $this->clientId ?? 0;
		$pk->clientUUID = \pocketmine\utils\UUID::fromData("v91", strtolower($pk->username), (string) $pk->clientId);
		$pk->serverAddress = "";
		$pk->clientSecret = "";
		$pk->skinName = "Standard_Steve";
		$pk->skin = str_repeat("\x00", 64 * 32 * 4);
		return $pk;
	}
}
