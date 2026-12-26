<?php

use pocketmine\network\compat\translators\V015Translator;
use pocketmine\network\Network;
use pocketmine\network\protocol\v84\InfoV84;
use pocketmine\network\protocol\v84\LoginPacketV84;
use pocketmine\Player;

$src = __DIR__ . "/../src/pocketmine/";
foreach([
	"utils/Binary", "utils/BinaryStream", "utils/UUID", "math/Vector3", "level/Position", "level/Location",
	"level/ChunkLoader", "metadata/Metadatable", "entity/Entity", "entity/Damageable", "entity/Living",
	"entity/Creature", "entity/ProjectileSource", "inventory/InventoryHolder", "entity/Human",
	"permission/ServerOperator", "permission/Permissible", "command/CommandSender", "IPlayer", "Player",
	"network/compat/BatchCodec", "network/Network", "network/protocol/DataPacket", "network/protocol/Info",
	"network/protocol/LoginPacket", "network/protocol/v84/InfoV84", "network/protocol/v84/DataPacketV84",
	"network/protocol/v84/LoginPacketV84", "network/compat/translators/V015Translator",
] as $class){
	require_once $src . $class . ".php";
}
unset($class, $src);

class AuditNetworkOfflinePlayer extends Player{
	public function __destruct(){
	}
}

class AuditNetworkLoginTest{

	private const UUID = "9287d66c-6245-4e51-8aee-ef4fb8735196";

	private static function token(array $data) : string{
		// Offline codec fixture only: extract client fields, do not exercise authentication.
		return "e30." . rtrim(strtr(base64_encode(json_encode($data)), "+/", "-_"), "=") . ".fixture";
	}

	private static function packet(int $protocol, string $skin) : LoginPacketV84{
		$chain = json_encode(["chain" => [self::token(["extraData" => ["displayName" => "LocalPlayer", "identity" => self::UUID]])]]);
		$client = self::token(["ClientRandomId" => 12345, "ServerAddress" => "localhost:19132", "SkinId" => "Standard_Custom", "SkinData" => base64_encode($skin)]);
		$compressed = zlib_encode(pack("V", strlen($chain)) . $chain . pack("V", strlen($client)) . $client, ZLIB_ENCODING_DEFLATE);
		return new LoginPacketV84(chr(InfoV84::LOGIN_PACKET) . pack("NN", $protocol, strlen($compressed)) . $compressed, 1);
	}

	public static function run() : array{
		// Use nonuniform pixels so a realistic large skin fixture is not trivially compressed.
		$skin = random_bytes(64 * 64 * 4);
		$results = [];
		foreach(InfoV84::ACCEPTED_PROTOCOLS as $protocol){
			$packet = self::packet($protocol, $skin);
			$packet->decode();
			$core = V015Translator::toCorePacketV84($packet);
			$results[] = ["legal_login_" . $protocol, $core->protocol1 === $protocol and $core->username === "LocalPlayer"
				and $core->clientUUID->toString() === self::UUID and $core->clientId === 12345
				and $core->skinName === "Standard_Custom" and $core->skin === $skin and $core->serverAddress === "localhost:19132",
				"0.15 login fields and 64x64 skin survive decode and translation"];
		}

		$network = (new ReflectionClass(Network::class))->newInstanceWithoutConstructor();
		$playerType = new ReflectionClass(AuditNetworkOfflinePlayer::class);
		$first = $playerType->newInstanceWithoutConstructor();
		$second = $playerType->newInstanceWithoutConstructor();
		$smallSkin = substr($skin, 0, 64 * 32 * 4);
		$accepted = true;
		for($i = 0; $i < Network::V84_LOGIN_ATTEMPTS_PER_CONNECTION; ++$i){
			$packet = self::packet(84, $smallSkin);
			$accepted = $network->decodeInboundPacket($packet, $first) && $packet->skin === $smallSkin && $accepted;
		}
		$blocked = self::packet(84, $smallSkin);
		$results[] = ["connection_allowance", $accepted and !$network->decodeInboundPacket($blocked, $first) and $blocked->skin === null
			and $network->decodeInboundPacket(self::packet(84, $smallSkin), $second), "separate per-player decode allowances; skip later attempts before decode"];
		$network->clearLoginBudget($first);
		$results[] = ["connection_cleanup", $network->decodeInboundPacket(self::packet(84, $smallSkin), $first), "cleanup releases the budget entry"];
		$second->loggedIn = true;
		$results[] = ["login_phase_only", !$network->decodeInboundPacket(self::packet(84, $smallSkin), $second), "logged-in clients do not decode another login"];
		return $results;
	}
}
