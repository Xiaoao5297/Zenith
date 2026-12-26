<?php

use pocketmine\block\Block;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\command\ConsoleCommandSender;
use pocketmine\command\defaults\EffectCommand;
use pocketmine\command\defaults\ExtractPharCommand;
use pocketmine\command\defaults\FillCommand;
use pocketmine\command\defaults\LoadPluginCommand;
use pocketmine\command\defaults\ParticleCommand;
use pocketmine\command\defaults\PingCommand;
use pocketmine\command\SimpleCommandMap;
use pocketmine\event\entity\EntityDamageByBlockEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\Listener;
use pocketmine\event\Timings;
use pocketmine\level\Level;
use pocketmine\level\particle\Particle;
use pocketmine\level\Position;
use pocketmine\math\Vector3;
use pocketmine\metadata\BlockMetadataStore;
use pocketmine\metadata\MetadataValue;
use pocketmine\permission\DefaultPermissions;
use pocketmine\Player;
use pocketmine\plugin\FolderPluginLoader;
use pocketmine\plugin\Plugin;
use pocketmine\plugin\PluginBase;
use pocketmine\plugin\PluginDescription;
use pocketmine\plugin\PluginManager;
use pocketmine\Server;

// Load the fixtures' dependencies without bootstrapping the server or its autoloader.
foreach([
	"metadata/Metadatable", "metadata/MetadataValue", "metadata/MetadataStore", "metadata/BlockMetadataStore",
	"metadata/PlayerMetadataStore", "metadata/LevelMetadataStore", "metadata/EntityMetadataStore",
	"level/ChunkManager", "level/ChunkLoader", "level/Level", "Server",
	"math/Vector3", "level/Position", "level/Location", "entity/Damageable", "entity/ProjectileSource", "inventory/InventoryHolder",
	"entity/Entity", "entity/Living", "entity/Creature", "entity/Human", "entity/Effect",
	"permission/ServerOperator", "permission/Permissible", "command/CommandSender", "IPlayer", "Player",
	"event/Timings", "event/TimingsHandler", "event/Listener", "event/EventPriority", "event/Event", "event/Cancellable",
	"event/HandlerList", "event/entity/EntityEvent", "event/entity/EntityDamageEvent",
	"event/entity/EntityDamageByEntityEvent", "event/entity/EntityDamageByBlockEvent", "event/TextContainer", "event/TranslationContainer",
	"command/CommandExecutor", "plugin/Plugin", "plugin/PluginBase", "plugin/PluginDescription", "plugin/PluginLoadOrder",
	"plugin/PluginLoader", "plugin/FolderPluginLoader", "plugin/EventExecutor", "plugin/MethodEventExecutor",
	"plugin/RegisteredListener", "plugin/PluginManager", "utils/TextFormat", "utils/Random",
	"permission/Permission", "permission/PermissibleBase", "permission/PermissionAttachment", "permission/PermissionAttachmentInfo",
	"permission/DefaultPermissions", "command/ConsoleCommandSender", "command/Command", "command/TargetSelector",
	"command/CommandMap", "command/SimpleCommandMap",
	"command/defaults/VanillaCommand", "command/defaults/PluginCommandPath", "command/defaults/LoadPluginCommand",
	"command/defaults/ExtractPharCommand", "command/defaults/FillCommand", "command/defaults/ParticleCommand",
	"command/defaults/EffectCommand", "command/defaults/PingCommand", "block/Block", "item/Item", "block/Solid", "block/Transparent",
	"block/Wool", "block/Air", "block/Stone", "level/particle/Particle", "level/particle/GenericParticle", "level/particle/FlameParticle"
] as $auditPluginSource){
	require_once dirname(__DIR__) . "/src/pocketmine/" . $auditPluginSource . ".php";
}
unset($auditPluginSource);

class AuditPluginApiLevel extends Level{
	public $writes = [];
	public $particles = [];
	public $writeResults = [];
	public $metadata;
	public $current;
	public $testPlayers = [];

	public function __construct(){
		$this->metadata = new BlockMetadataStore($this);
	}

	public function getBlockMetadata(){
		return $this->metadata;
	}

	public function getPlayers(){
		return $this->testPlayers;
	}

	public function setBlock(Vector3 $pos, Block $block, $direct = false, $update = true){
		$this->writes[] = [(int) $pos->x, (int) $pos->y, (int) $pos->z, $block->getId(), $block->getDamage()];
		return $this->writeResults === [] ? true : array_shift($this->writeResults);
	}

	public function isChunkLoaded($x, $z){
		return true;
	}

	public function getBlockAt(int $x, int $y, int $z, $cached = true){
		return $this->current;
	}

	public function addParticle(Particle $particle, array $players = null){
		$this->particles[] = [$particle->x, $particle->y, $particle->z];
	}
}

class AuditPluginApiServer extends Server{
	public $world;
	public $players = [];
	public $onlinePlayerReads = 0;
	public $pluginDirectory;
	public $manager;
	public $stores;

	public function __construct(){
		$this->world = new AuditPluginApiLevel();
		$this->manager = new AuditPluginApiManager($this);
		$this->stores = [new \pocketmine\metadata\PlayerMetadataStore(), new \pocketmine\metadata\LevelMetadataStore(), new \pocketmine\metadata\EntityMetadataStore()];
	}

	public function getPlayerMetadata(){
		return $this->stores[0];
	}

	public function getLevelMetadata(){
		return $this->stores[1];
	}

	public function getEntityMetadata(){
		return $this->stores[2];
	}

	public function getLevels(){
		return [$this->world];
	}

	public function getScheduler(){
		return new class{
			public function cancelTasks(Plugin $plugin){
			}
		};
	}

	public function getPluginManager(){
		return $this->manager;
	}

	public function getPluginPath(){
		return $this->pluginDirectory;
	}

	public function getDefaultLevel(){
		return $this->world;
	}

	public function getPlayer(string $name){
		return $this->players[$name] ?? null;
	}

	public function getOnlinePlayers(){
		++$this->onlinePlayerReads;
		return $this->players;
	}
}

class AuditPluginApiManager extends PluginManager{
	public $loadedPath;
	public $loadedPlugin;

	public function __construct(Server $server){
		$prop = new ReflectionProperty(PluginManager::class, "server");
		$prop->setAccessible(true);
		$prop->setValue($this, $server);
	}

	public function loadPlugin($path, $loaders = null){
		$this->loadedPath = $path;
		return $this->loadedPlugin;
	}
}

class AuditPluginApiPlayer extends Player{
	public $messages = [];
	public $grants = [];
	public $effectReads = 0;
	private $testName;

	public function __construct(Server $server, string $name){
		$this->server = $server;
		$this->testName = $name;
	}

	public function __destruct(){
	}

	public function getName(){
		return $this->testName;
	}

	public function getPing(){
		return 42;
	}

	public function hasPermission($name) : bool{
		return $this->grants[$name] ?? false;
	}

	public function sendMessage($message){
		$this->messages[] = (string) $message;
	}

	public function getEffects(){
		++$this->effectReads;
		return [];
	}
}

class AuditPluginApiSender extends ConsoleCommandSender{
	public $messages = [];

	public function sendMessage($message){
		$this->messages[] = (string) $message;
	}

	public function isOp() : bool{
		return false;
	}
}

class AuditPluginApiTest{
	public static function run() : array{
		$server = new AuditPluginApiServer();
		$instance = new ReflectionProperty(Server::class, "instance");
		$instance->setAccessible(true);
		$previous = $instance->getValue();
		$instance->setValue(null, $server);
		Timings::init();
		try{
			return array_merge(self::metadataAndEvents($server), self::commands($server), self::selectorDispatch($server), self::pluginPaths($server));
		}finally{
			$instance->setValue(null, $previous);
		}
	}

	private static function plugin(Server $server, string $name) : PluginBase{
		$plugin = new class extends PluginBase{};
		$description = new PluginDescription(["name" => $name, "main" => "Audit\\Fixture", "version" => "1", "api" => "2.0.0"]);
		$loader = new class($server) extends FolderPluginLoader{
			public function enablePlugin(Plugin $plugin){
				$plugin->setEnabled(true);
			}

			public function disablePlugin(Plugin $plugin){
				$plugin->setEnabled(false);
			}
		};
		// Register state without constructing a real logger or running plugin files.
		foreach(["description" => $description, "loader" => $loader] as $property => $value){
			$prop = new ReflectionProperty(PluginBase::class, $property);
			$prop->setAccessible(true);
			$prop->setValue($plugin, $value);
		}
		$plugin->setEnabled(true);
		return $plugin;
	}

	private static function metadata(Plugin $plugin, string $value) : MetadataValue{
		return new class($plugin, $value) extends MetadataValue{
			private $value;
			public $invalidated = false;

			public function __construct(Plugin $plugin, string $value){
				parent::__construct($plugin);
				$this->value = $value;
			}

			public function value(){
				return $this->value;
			}

			public function invalidate(){
				$this->invalidated = true;
			}
		};
	}

	private static function metadataAndEvents(AuditPluginApiServer $server) : array{
		$a = self::plugin($server, "AuditA");
		$b = self::plugin($server, "AuditB");
		$level = $server->world;
		$block = new Block(Block::STONE);
		$block->position(new Position(1, 2, 3, $level));
		$store = $level->getBlockMetadata();
		$value = self::metadata($a, "first");
		$second = self::metadata($b, "second");
		$store->setMetadata($block, "label", $value);
		$result[] = ["metadata_first_write", $store->hasMetadata($block, "label") && $store->getMetadata($block, "label")[$a] === $value && $value->getOwningPlugin() === $a, "first write and PHP 7.3 owner"];
		$replacement = self::metadata($a, "replacement");
		$store->setMetadata($block, "label", $replacement);
		$store->setMetadata($block, "label", $second);
		$store->invalidateAll($a);
		$result[] = ["metadata_overwrite_and_invalidate", $store->getMetadata($block, "label")[$a]->value() === "replacement" && $replacement->invalidated && !$second->invalidated, "per-plugin value"];
		$store->removeMetadata($block, "label", $b);
		$result[] = ["block_metadata_remove", count($store->getMetadata($block, "label")) === 1 && $store->getMetadata($block, "label")[$a] === $replacement, "other owner unaffected"];

		$listener = new class implements Listener{
			public $calls = [];

			/**
			 * @priority LOW
			 */
			public function onChild(EntityDamageByEntityEvent $event){
				$this->calls[] = "child";
				$event->setCancelled();
			}

			/**
			 * @ignoreCancelled true
			 */
			public function onUncancelled(EntityDamageEvent $event){
				$this->calls[] = "uncancelled";
			}

			/**
			 * @priority MONITOR
			 */
			public function onParent(EntityDamageEvent $event){
				$this->calls[] = "parent";
			}
		};
		$manager = $server->manager;
		$manager->registerEvents($listener, $a);
		$actor = new AuditPluginApiPlayer($server, "Alex");
		$other = new AuditPluginApiPlayer($server, "Steve");
		$event = new EntityDamageByEntityEvent($actor, $other, EntityDamageEvent::CAUSE_CUSTOM, 1);
		$manager->callEvent($event);
		$result[] = ["inherited_event_and_cancel", $event->isCancelled() && $listener->calls === ["child", "parent"], "priority, parent subscription and cancellation"];
		$listener->calls = [];
		$manager->callEvent(new EntityDamageByBlockEvent($block, $other, EntityDamageEvent::CAUSE_CUSTOM, 1));
		$manager->callEvent(new EntityDamageEvent($other, EntityDamageEvent::CAUSE_CUSTOM, 1));
		$result[] = ["inherited_event_type_filter", $listener->calls === ["uncancelled", "parent", "uncancelled", "parent"], "child listener receives neither sibling nor parent"];
		$registered = array_values($event->getHandlers()->getRegisteredListeners($a));
		$result[] = ["handler_list_returns_objects", count($registered) === 3 && $registered[0] instanceof \pocketmine\plugin\RegisteredListener, "filtered registration objects"];

		$store->setMetadata($block, "other", $second);
		$manager->disablePlugin($a);
		$result[] = ["plugin_disable_cleanup", !$store->hasMetadata($block, "label") && $store->getMetadata($block, "label") === [] && $store->hasMetadata($block, "other") && $event->getHandlers()->getRegisteredListeners($a) === [], "only disabled plugin is removed"];
		return $result;
	}

	private static function commands(AuditPluginApiServer $server) : array{
		DefaultPermissions::registerCorePermissions();
		$sender = new AuditPluginApiSender();
		$plugin = self::plugin($server, "AuditCommandPermissions");
		$sender->addAttachment($plugin, "pocketmine.command.effect", true);
		$result[] = ["effect_legacy_grant", $sender->hasPermission("pocketmine.command.effect") && !$sender->hasPermission("pocketmine.command.effect.other"), "legacy self grant remains narrow"];
		$both = new AuditPluginApiSender();
		$both->addAttachment($plugin, "pocketmine.command.effect.all", true);
		$result[] = ["effect_permission_tree", $both->hasPermission("pocketmine.command.effect") && $both->hasPermission("pocketmine.command.effect.other"), "explicit group grant includes both scopes"];
		$both->addAttachment($plugin, "pocketmine.command.effect.other", false);
		$result[] = ["effect_permission_revocation", $both->hasPermission("pocketmine.command.effect") && !$both->hasPermission("pocketmine.command.effect.other"), "leaf revocation can narrow a group grant"];

		$player = new AuditPluginApiPlayer($server, "Alex");
		$other = new AuditPluginApiPlayer($server, "Steve");
		$server->players = ["Alex" => $player, "Steve" => $other];
		$effect = new EffectCommand("effect");
		$player->grants = ["pocketmine.command.effect" => true];
		$effect->execute($player, "effect", ["Alex", "clear"]);
		$effect->execute($player, "effect", ["Steve", "clear"]);
		$player->grants = ["pocketmine.command.effect.other" => true];
		$effect->execute($player, "effect", ["Alex", "clear"]);
		$effect->execute($player, "effect", ["Steve", "clear"]);
		$result[] = ["effect_target_permissions", $player->effectReads === 1 && $other->effectReads === 1, "each leaf authorizes its own target scope"];

		$ping = new PingCommand("ping");
		$player->messages = [];
		$ping->execute($player, "ping", []);
		$player->grants = ["pocketmine.command.ping" => true];
		$ping->execute($player, "ping", ["Steve"]);
		$result[] = ["ping_permission", strpos($player->messages[0], "permission") !== false && strpos($player->messages[1], "42ms") !== false, "explicit denial and normal named lookup"];

		// Only the blocks needed by this command fixture; no full block/item registry startup.
		$previousBlocks = Block::$list;
		Block::$list = [Block::STONE => \pocketmine\block\Stone::class, Block::AIR => \pocketmine\block\Air::class, Block::WOOL => \pocketmine\block\Wool::class];
		try{
			return array_merge($result, self::worldCommands($server, $sender, $plugin));
		}finally{
			Block::$list = $previousBlocks;
		}
	}

	private static function worldCommands(AuditPluginApiServer $server, AuditPluginApiSender $sender, Plugin $plugin) : array{
		$world = $server->world;
		$sender->addAttachment($plugin, "pocketmine.command.fill", true);
		$fill = new FillCommand("fill");
		$world->current = Block::get(Block::WOOL, 3);
		$world->writeResults = [true, false];
		$ok = $fill->execute($sender, "fill", ["2", "64", "3", "1", "64", "3", "minecraft:wool:3"]);
		$result[] = ["fill_normal_and_unchanged", $ok && $world->writes === [[1, 64, 3, Block::WOOL, 3], [2, 64, 3, Block::WOOL, 3]] && strpos(end($sender->messages), "1 already matching") !== false, "reversed corners and real update count"];
		$world->writes = [];
		$world->current = Block::get(Block::AIR);
		$world->writeResults = [false];
		$ok = $fill->execute($sender, "fill", ["1", "64", "3", "2", "64", "3", "stone"]);
		$result[] = ["fill_write_status", !$ok && count($world->writes) === 1 && strpos(end($sender->messages), "0 changed") !== false, "world write result propagated"];
		$world->writes = [];
		$ok = $fill->execute($sender, "fill", ["0", "64", "0", "16", "79", "15", "stone"]);
		$result[] = ["fill_volume_limit", !$ok && $world->writes === [] && strpos(end($sender->messages), "4096") !== false, "request above command budget leaves world unchanged"];
		$ok = $fill->execute($sender, "fill", ["0", "64", "0", "2.5", "64", "3", "stone"]);
		$result[] = ["fill_validates_each_coordinate", !$ok && $world->writes === [] && strpos(end($sender->messages), "argument 4") !== false, "fractional second corner is not a block coordinate"];

		$sender->addAttachment($plugin, "pocketmine.command.particle", true);
		$particle = new ParticleCommand("particle");
		$particle->execute($sender, "particle", ["flame", "0.5", "64", "-2", "0", "0", "0", "3"]);
		$result[] = ["particle_count", $world->particles === array_fill(0, 3, [0.5, 64.0, -2.0]), "requested count and position"];
		$world->particles = [];
		$particle->execute($sender, "particle", ["flame", "0", "64", "0", "0", "0", "0", "0"]);
		$result[] = ["particle_legacy_zero", count($world->particles) === 1, "zero continues to emit one particle"];
		$world->particles = [];
		$particle->execute($sender, "particle", ["flame", "0", "64", "0", "0", "0", "0", "1025"]);
		$result[] = ["particle_limit", $world->particles === [] && strpos(end($sender->messages), "1024") !== false, "clear limit without rendering"];
		return $result;
	}

	private static function selectorDispatch(AuditPluginApiServer $server) : array{
		// Use the real map and registration path, without loading unrelated built-ins.
		$mapClass = new ReflectionClass(SimpleCommandMap::class);
		$map = $mapClass->newInstanceWithoutConstructor();
		$property = $mapClass->getProperty("server");
		$property->setAccessible(true);
		$property->setValue($map, $server);
		$map->register("pocketmine", new PingCommand("ping"));
		$map->register("pocketmine", new EffectCommand("effect"));
		$record = new class("record") extends Command{
			public $calls = 0;
			public $received = [];

			public function execute(CommandSender $sender, $label, array $args){
				++$this->calls;
				if(!$this->testPermission($sender)){
					return true;
				}
				$this->received[] = $args;
				return true;
			}
		};
		$record->setPermission("audit.command.record");
		$record->setPermissionMessage("Record permission: <permission>");
		$map->register("audit", $record);

		$alex = new AuditPluginApiPlayer($server, "Alex");
		$steve = new AuditPluginApiPlayer($server, "Steve");
		$server->players = ["Alex" => $alex, "Steve" => $steve];
		$alex->level = $steve->level = $server->world;
		$alex->x = 0;
		$steve->x = 2;
		$server->world->testPlayers = $server->players;
		$reads = $server->onlinePlayerReads;
		$map->dispatch($alex, "record @a");
		$result[] = ["selector_permission_before_lookup", $server->onlinePlayerReads === $reads && $record->calls === 0 && $alex->messages === ["Record permission: audit.command.record"], "single denial before listing players or executing"];
		$alex->messages = [];
		$map->dispatch($alex, "record literal");
		$result[] = ["selector_free_permission_unchanged", $server->onlinePlayerReads === $reads && $record->calls === 1 && $alex->messages === ["Record permission: audit.command.record"], "literal dispatch still delegates permission feedback to execute"];

		$alex->grants = ["pocketmine.command.ping" => true];
		$alex->messages = [];
		$map->dispatch($alex, "ping @a");
		$result[] = ["selector_normal_targets", $alex->messages === ["Alex的延迟: 42ms", "Steve的延迟: 42ms"], "real ping runs once per matching player in order"];
		$alex->grants = ["pocketmine.command.effect.other" => true];
		$map->dispatch($alex, "effect @p clear");
		$result[] = ["selector_effect_other_leaf", $alex->effectReads === 0 && $steve->effectReads === 1, "effect.other alone can clear the nearest other player's effects"];

		$alex->grants = ["audit.command.record" => true];
		$map->dispatch($alex, "record @a for @a");
		$result[] = ["selector_multitarget_order", $record->received === [["Alex", "for", "Alex"], ["Alex", "for", "Steve"], ["Steve", "for", "Alex"], ["Steve", "for", "Steve"]], "nested selectors preserve dispatch order and literal arguments"];
		$record->received = [];
		$server->players = [];
		for($i = 0; $i < 10; ++$i){
			$name = "Team" . $i;
			$server->players[$name] = new AuditPluginApiPlayer($server, $name);
		}
		$alex->messages = [];
		$map->dispatch($alex, "record @a @a @a");
		$result[] = ["selector_positive_expansion_boundary", count($record->received) === 1000 && $record->received[0] === ["Team0", "Team0", "Team0"] && end($record->received) === ["Team9", "Team9", "Team9"] && $alex->messages === [], "bounded batch at cap, with no truncation"];
		$record->received = [];
		$server->players = ["Steve" => $steve];
		$map->dispatch($alex, "record @r");
		$result[] = ["selector_budget_per_dispatch", $record->received === [["Steve"]], "later dispatch has a fresh budget and selects its sole candidate"];
		$server->advancedCommandSelector = false;
		$map->dispatch($alex, "record @a");
		$result[] = ["selector_disabled_remains_literal", end($record->received) === ["@a"], "selector-disabled map passes arguments through unchanged"];
		$server->advancedCommandSelector = true;
		return $result;
	}

	private static function pluginPaths(AuditPluginApiServer $server) : array{
		$root = sys_get_temp_dir() . "/zenith-audit-plugin-" . uniqid();
		$plugins = $root . "/plugins";
		mkdir($plugins . "/Example", 0700, true);
		try{
			$server->pluginDirectory = $plugins . DIRECTORY_SEPARATOR;
			$sender = new AuditPluginApiSender();
			$plugin = self::plugin($server, "AuditLoader");
			$plugin->setEnabled(false);
			$server->manager->loadedPlugin = $plugin;
			$sender->addAttachment(self::plugin($server, "AuditPathPermissions"), "pocketmine.command.loadplugin", true);
			$ok = (new LoadPluginCommand("loadplugin"))->execute($sender, "loadplugin", ["Example"]);
			$result[] = ["load_plugin_local_folder", $ok && $server->manager->loadedPath === realpath($plugins . "/Example") && $plugin->isEnabled(), "canonical path to local folder passed to loader stub"];
			if(!ini_get("phar.readonly")){
				$sender->addAttachment($plugin, "pocketmine.command.extractphar", true);
				$archive = new Phar($plugins . "/Example.phar");
				$archive->addFromString("docs/readme.txt", "example plugin notes");
				unset($archive);
				$extract = new ExtractPharCommand("extractphar");
				$ok = $extract->execute($sender, "extractphar", ["Example.phar"]);
				$extracted = $plugins . "/Genisys/Example.phar/docs/readme.txt";
				$result[] = ["extract_local_phar", $ok && is_file($extracted) && file_get_contents($extracted) === "example plugin notes", $ok ? "regular nested file extracted, no plugin code loaded" : end($sender->messages)];
				$ok = $extract->execute($sender, "extractphar", [$plugins . "/Example.phar"]);
				$result[] = ["extract_keeps_previous_output", !$ok && is_file($extracted) && file_get_contents($extracted) === "example plugin notes", "repeated extraction does not overwrite existing output"];
			}
			return $result;
		}finally{
			$children = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
			foreach($children as $entry){
				$entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
			}
			rmdir($root);
		}
	}
}
