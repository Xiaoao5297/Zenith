<?php

/**
 * Zero-dependency test for anti-xray neighbor correction.
 *
 * The helper is private, so this test uses a Level subclass that never calls the
 * real constructor, plus reflection to inject the anti-xray option cache.
 */

$zmRoot = dirname(__DIR__) . "/src";
if(!class_exists("pocketmine\\level\\Level", false)){
	spl_autoload_register(function($class) use ($zmRoot){
		if(strpos($class, "pocketmine\\") === 0){
			$path = $zmRoot . "/" . str_replace("\\", "/", $class) . ".php";
			if(is_file($path)){
				require_once $path;
			}
		}
	});
}

class AntiXrayNeighborTestLevel extends \pocketmine\level\Level{

	/** @var array */
	public $sent = [];

	public function __construct(){
	}

	public function getBlock(\pocketmine\math\Vector3 $pos, $cached = true){
		$block = \pocketmine\block\Block::get(\pocketmine\block\Block::STONE);
		$block->x = $pos->x;
		$block->y = $pos->y;
		$block->z = $pos->z;
		$block->level = $this;
		return $block;
	}

	public function getChunkPlayers($chunkX, $chunkZ){
		return [1 => new \stdClass()];
	}

	public function sendBlocks(array $target, array $blocks, $flags = \pocketmine\network\protocol\UpdateBlockPacket::FLAG_NONE, $optimizeRebuilds = false){
		$this->sent[] = [$flags, count($blocks), $target];
	}
}

class AntiXrayNeighborTest{

	private static function invoke($level, $x, $y, $z){
		$method = new \ReflectionMethod(\pocketmine\level\Level::class, "sendAntiXrayNeighborUpdates");
		$method->setAccessible(true);
		$method->invoke($level, new \pocketmine\math\Vector3($x, $y, $z));
	}

	public static function run() : array{
		$results = [];

		$level = new AntiXrayNeighborTestLevel();
		$prop = new \ReflectionProperty(\pocketmine\level\Level::class, "antiXrayOptions");
		$prop->setAccessible(true);
		$prop->setValue($level, ["mode" => "obfuscator"]);

		self::invoke($level, 0, 64, 0);
		$results[] = ["middle block sends six neighbor updates",
			count($level->sent) === 1 and $level->sent[0][1] === 6,
			"sent=" . json_encode($level->sent)];
		$results[] = ["neighbor updates use priority flags",
			isset($level->sent[0]) and $level->sent[0][0] === \pocketmine\network\protocol\UpdateBlockPacket::FLAG_ALL_PRIORITY,
			""];

		$level = new AntiXrayNeighborTestLevel();
		$prop = new \ReflectionProperty(\pocketmine\level\Level::class, "antiXrayOptions");
		$prop->setAccessible(true);
		$prop->setValue($level, ["mode" => "obfuscator"]);
		self::invoke($level, 0, 0, 0);
		$results[] = ["bottom layer skips the y=-1 neighbor",
			count($level->sent) === 1 and $level->sent[0][1] === 5,
			"sent=" . json_encode($level->sent)];

		$level = new AntiXrayNeighborTestLevel();
		$prop = new \ReflectionProperty(\pocketmine\level\Level::class, "antiXrayOptions");
		$prop->setAccessible(true);
		$prop->setValue($level, false);
		self::invoke($level, 0, 64, 0);
		$results[] = ["disabled anti-xray sends nothing", count($level->sent) === 0, ""];

		return $results;
	}
}
