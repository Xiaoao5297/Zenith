<?php

namespace pocketmine\network\protocol\v14;

use pocketmine\network\protocol\ProtocolCompatibility;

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
		$protocol = (int) ($this->protocol1 ?? Info::CURRENT_PROTOCOL);

		//0.8, 0.9 and 0.10 share this exact wire layout, so the very first
		//packet of a session is always decoded here. Hand it to the layer that
		//owns the protocol the client asked for - each layer derives its own
		//synthetic UUID so player data stays stable per version.
		if(ProtocolCompatibility::isProtocol090($protocol) or ProtocolCompatibility::isProtocol0100($protocol)){
			$targetClass = ProtocolCompatibility::isProtocol090($protocol)
				? \pocketmine\network\protocol\v18\LoginPacket::class
				: \pocketmine\network\protocol\v91\LoginPacket::class;
			$target = new $targetClass();
			$target->username = $this->username;
			$target->protocol1 = $this->protocol1;
			$target->protocol2 = $this->protocol2;
			$target->clientId = $this->clientId;
			$target->loginData = $this->loginData;

			return $target->toCurrentPacket();
		}

		$pk = new \pocketmine\network\protocol\LoginPacket();
		$pk->username = $this->username ?? "";
		$pk->protocol1 = $this->protocol1 ?? Info::CURRENT_PROTOCOL;
		$pk->protocol2 = $this->protocol2 ?? $pk->protocol1;
		$pk->clientId = $this->clientId ?? 0;
		$pk->clientUUID = \pocketmine\utils\UUID::fromData("v14", strtolower($pk->username), (string) $pk->clientId);
		$pk->serverAddress = "";
		$pk->clientSecret = "";
		$pk->skinName = "Standard_Steve";
		$pk->skin = str_repeat("\x00", 64 * 32 * 4);
		return $pk;
	}
}
