<?php

/*
 *
 *  ____            _        _   __  __ _                  __  __ ____
 * |  _ \ ___   ___| | _____| |_|  \/  (_)_ __   ___      |  \/  |  _ \
 * | |_) / _ \ / __| |/ / _ \ __| |\/| | | '_ \ / _ \_____| |\/| | |_) |
 * |  __/ (_) | (__|   <  __/ |_| |  | | | | | |  __/_____| |  | |  __/
 * |_|   \___/ \___|_|\_\___|\__|_|  |_|_|_| |_|\___|     |_|  |_|_|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author PocketMine Team
 * @link http://www.pocketmine.net/
 *
 *
*/

namespace pocketmine\command;

use pocketmine\command\defaults\BackupCommand;
use pocketmine\command\defaults\BanCommand;
use pocketmine\command\defaults\BanIpCommand;
use pocketmine\command\defaults\BanListCommand;
use pocketmine\command\defaults\BiomeCommand;
use pocketmine\command\defaults\CaveCommand;
use pocketmine\command\defaults\ChunkInfoCommand;
use pocketmine\command\defaults\DefaultGamemodeCommand;
use pocketmine\command\defaults\DeopCommand;
use pocketmine\command\defaults\DifficultyCommand;
use pocketmine\command\defaults\DumpMemoryCommand;
use pocketmine\command\defaults\EffectCommand;
use pocketmine\command\defaults\AntiCheatCommand;
use pocketmine\command\defaults\EnchantCommand;
use pocketmine\command\defaults\GamemodeCommand;
use pocketmine\command\defaults\GarbageCollectorCommand;
use pocketmine\command\defaults\GiveCommand;
use pocketmine\command\defaults\HelpCommand;
use pocketmine\command\defaults\KickCommand;
use pocketmine\command\defaults\KillCommand;
use pocketmine\command\defaults\ListCommand;
use pocketmine\command\defaults\LoadPluginCommand;
use pocketmine\command\defaults\LvdatCommand;
use pocketmine\command\defaults\MeCommand;
use pocketmine\command\defaults\OpCommand;
use pocketmine\command\defaults\PardonCommand;
use pocketmine\command\defaults\PardonIpCommand;
use pocketmine\command\defaults\ParticleCommand;
use pocketmine\command\defaults\PluginsCommand;
use pocketmine\command\defaults\ReloadCommand;
use pocketmine\command\defaults\SaveCommand;
use pocketmine\command\defaults\SaveOffCommand;
use pocketmine\command\defaults\SaveOnCommand;
use pocketmine\command\defaults\SayCommand;
use pocketmine\command\defaults\SeedCommand;
use pocketmine\command\defaults\SetBlockCommand;
use pocketmine\command\defaults\SetWorldSpawnCommand;
use pocketmine\command\defaults\SpawnpointCommand;
use pocketmine\command\defaults\StatusCommand;
use pocketmine\command\defaults\StopCommand;
use pocketmine\command\defaults\SummonCommand;
use pocketmine\command\defaults\TeleportCommand;
use pocketmine\command\defaults\TellCommand;
use pocketmine\command\defaults\TimeCommand;
use pocketmine\command\defaults\PingCommand;
use pocketmine\command\defaults\TimingsCommand;
use pocketmine\command\defaults\VanillaCommand;
use pocketmine\command\defaults\VersionCommand;
use pocketmine\command\defaults\WhitelistCommand;
use pocketmine\command\defaults\XpCommand;
use pocketmine\command\defaults\FillCommand;
use pocketmine\command\defaults\GameruleCommand;
use pocketmine\command\defaults\EmojiCommand;
use pocketmine\event\TranslationContainer;
use pocketmine\Player;
use pocketmine\Server;
use pocketmine\utils\MainLogger;
use pocketmine\utils\TextFormat;

use pocketmine\command\defaults\MakeServerCommand;
use pocketmine\command\defaults\ExtractPluginCommand;
use pocketmine\command\defaults\ExtractPharCommand;
use pocketmine\command\defaults\MakePluginCommand;
use pocketmine\command\defaults\BancidbynameCommand;
use pocketmine\command\defaults\BanipbynameCommand;
use pocketmine\command\defaults\BanCidCommand;
use pocketmine\command\defaults\PardonCidCommand;
use pocketmine\command\defaults\WeatherCommand;
use pocketmine\command\defaults\OplistCommand;
use pocketmine\command\defaults\ClearbagCommand;

class SimpleCommandMap implements CommandMap{
	private const MAX_SELECTOR_ARGUMENTS = 64;
	private const MAX_SELECTOR_EXPANSIONS = 1000;
	private const MAX_SELECTOR_WORK = 8192;

	/**
	 * @var Command[]
	 */
	protected $knownCommands = [];

	/** @var Server */
	private $server;

	public function __construct(Server $server){
		$this->server = $server;
		$this->setDefaultCommands();
	}

	private function setDefaultCommands(){
		$this->register("pocketmine", new WeatherCommand("weather"));

		$this->register("pocketmine", new BanCidCommand("bancid"));
		$this->register("pocketmine", new PardonCidCommand("pardoncid"));
		$this->register("pocketmine", new BancidbynameCommand("bancidbyname"));
		$this->register("pocketmine", new BanipbynameCommand("banipbyname"));

		$this->register("pocketmine", new ExtractPharCommand("extractphar"));
		$this->register("pocketmine", new ExtractPluginCommand("extractplugin"));
		$this->register("pocketmine", new MakePluginCommand("makeplugin"));
		$this->register("pocketmine", new MakeServerCommand("ms"));
		$this->register("pocketmine", new MakeServerCommand("makeserver"));
		$this->register("pocketmine", new ExtractPluginCommand("ep"));
		$this->register("pocketmine", new MakePluginCommand("mp"));

		$this->register("pocketmine", new LoadPluginCommand("loadplugin"));

		$this->register("pocketmine", new LvdatCommand("lvdat"));
		$this->register("pocketmine", new BiomeCommand("biome"));
		$this->register("pocketmine", new CaveCommand("cave"));
		$this->register("pocketmine", new ChunkInfoCommand("chunkinfo"));
		$this->register("pocketmine", new GameruleCommand("gamerule"));

		$this->register("pocketmine", new VersionCommand("version"));
		$this->register("pocketmine", new FillCommand("fill"));
		$this->register("pocketmine", new PluginsCommand("plugins"));
		$this->register("pocketmine", new SeedCommand("seed"));
		$this->register("pocketmine", new HelpCommand("help"));
		$this->register("pocketmine", new StopCommand("stop"));
		$this->register("pocketmine", new TellCommand("tell"));
		$this->register("pocketmine", new DefaultGamemodeCommand("defaultgamemode"));
		$this->register("pocketmine", new BanCommand("ban"));
		$this->register("pocketmine", new BanIpCommand("ban-ip"));
		$this->register("pocketmine", new BanListCommand("banlist"));
		$this->register("pocketmine", new PardonCommand("pardon"));
		$this->register("pocketmine", new PardonIpCommand("pardon-ip"));
		$this->register("pocketmine", new SayCommand("say"));
		$this->register("pocketmine", new MeCommand("me"));
		$this->register("pocketmine", new ListCommand("list"));
		$this->register("pocketmine", new DifficultyCommand("difficulty"));
		$this->register("pocketmine", new KickCommand("kick"));
		$this->register("pocketmine", new OpCommand("op"));
		$this->register("pocketmine", new DeopCommand("deop"));
		$this->register("pocketmine", new WhitelistCommand("whitelist"));
		$this->register("pocketmine", new SaveOnCommand("save-on"));
		$this->register("pocketmine", new SaveOffCommand("save-off"));
		$this->register("pocketmine", new SaveCommand("save-all"));
		$this->register("pocketmine", new BackupCommand("backup"));
		$this->register("pocketmine", new AntiCheatCommand("ac"));
		$this->register("pocketmine", new GiveCommand("give"));
		$this->register("pocketmine", new EffectCommand("effect"));
		$this->register("pocketmine", new EnchantCommand("enchant"));
		$this->register("pocketmine", new ParticleCommand("particle"));
		$this->register("pocketmine", new GamemodeCommand("gamemode"));
		$this->register("pocketmine", new KillCommand("kill"));
		$this->register("pocketmine", new SpawnpointCommand("spawnpoint"));
		$this->register("pocketmine", new SetWorldSpawnCommand("setworldspawn"));
		$this->register("pocketmine", new SummonCommand("summon"));
		$this->register("pocketmine", new TeleportCommand("tp"));
		$this->register("pocketmine", new TimeCommand("time"));
		$this->register("pocketmine", new TimingsCommand("timings"));
		$this->register("pocketmine", new ReloadCommand("reload"));
		$this->register("pocketmine", new XpCommand("xp"));
		$this->register("pocketmine", new SetBlockCommand("setblock"));
		$this->register("pocketmine", new OplistCommand("oplist"));
		$this->register("pocketmine", new ClearbagCommand("clearbag"));
		$this->register("pocketmine", new EmojiCommand("emoji"));
		$this->register("pocketmine", new PingCommand("ping"));

		if($this->server->getProperty("debug.commands", false)){
			$this->register("pocketmine", new StatusCommand("status"));
			$this->register("pocketmine", new GarbageCollectorCommand("gc"));
			$this->register("pocketmine", new DumpMemoryCommand("dumpmemory"));
		}
	}


	public function registerAll($fallbackPrefix, array $commands){
		foreach($commands as $command){
			$this->register($fallbackPrefix, $command);
		}
	}

	public function register($fallbackPrefix, Command $command, $label = null){
		if($label === null){
			$label = $command->getName();
		}
		$label = strtolower(trim($label));
		$fallbackPrefix = strtolower(trim($fallbackPrefix));

		$registered = $this->registerAlias($command, false, $fallbackPrefix, $label);

		$aliases = $command->getAliases();
		foreach($aliases as $index => $alias){
			if(!$this->registerAlias($command, true, $fallbackPrefix, $alias)){
				unset($aliases[$index]);
			}
		}
		$command->setAliases($aliases);

		if(!$registered){
			$command->setLabel($fallbackPrefix . ":" . $label);
		}

		$command->register($this);

		return $registered;
	}

	private function registerAlias(Command $command, $isAlias, $fallbackPrefix, $label){
		$this->knownCommands[$fallbackPrefix . ":" . $label] = $command;
		if(($command instanceof VanillaCommand or $isAlias) and isset($this->knownCommands[$label])){
			return false;
		}

		if(isset($this->knownCommands[$label]) and $this->knownCommands[$label]->getLabel() !== null and $this->knownCommands[$label]->getLabel() === $label){
			return false;
		}

		if(!$isAlias){
			$command->setLabel($label);
		}

		$this->knownCommands[$label] = $command;

		return true;
	}

	private function dispatchAdvanced(CommandSender $sender, Command $command, $label, array $args, array $positions){
		// Use the command's own gate (including OR permissions). Target-specific
		// authorization is still enforced by execute() on each resolved invocation.
		if(!$command->testPermission($sender)){
			return;
		}

		// Charge the initial argument scan against the same budget as planning.
		$work = self::MAX_SELECTOR_WORK - count($args);
		$pending = [];
		if(count($positions) > self::MAX_SELECTOR_ARGUMENTS or !$this->collectSelectorInvocations($sender, $args, $positions, 0, [], $work, $pending)){
			$sender->sendMessage(TextFormat::RED . "Command selector expansion limit exceeded; nothing was run.");
			return;
		}
		foreach($pending as $invocation){
			if(is_string($invocation)){
				$sender->sendMessage(TextFormat::RED . $invocation);
			}else{
				$command->execute($sender, $label, $invocation);
			}
		}
	}

	/** Collect in dispatch order without running commands until the whole plan fits. */
	private function collectSelectorInvocations(CommandSender $sender, array $args, array $positions, int $depth, array $replacements, int &$work, array &$pending) : bool{
		if(--$work < 0){
			return false;
		}
		if(!isset($positions[$depth])){
			// Charge the argument copy as well as visits to branches and candidates.
			$work -= count($args);
			if($work < 0 or count($pending) >= self::MAX_SELECTOR_EXPANSIONS){
				return false;
			}
			$pending[] = array_replace($args, $replacements);
			return true;
		}

		$position = $positions[$depth];
		$selector = $args[$position];
		$message = null;
		if($selector === "@p" and !($sender instanceof Player)){
			$players = [];
			$message = "You must be a player!";
		}else{
			if($selector === "@p"){
				$level = $sender->getLevel();
				$players = $level !== null ? $level->getPlayers() : [];
			}else{
				$players = $this->server->getOnlinePlayers();
			}
			$work -= count($players);
			if($work < 0){
				return false;
			}

			if($selector === "@p"){
				$nearest = null;
				$distance = 5;
				foreach($players as $player){
					if($player !== $sender and ($candidateDistance = $player->distance($sender)) < $distance){
						$nearest = $player;
						$distance = $candidateDistance;
					}
				}
				$players = $nearest !== null ? [$nearest] : [];
				if($nearest === null){
					$message = "No player is near you!";
				}
			}elseif($selector === "@r" and $players !== []){
				$players = [$players[array_rand($players)]];
			}elseif($selector === "@a" and $players === []){
				$message = "No players online";
			}
		}

		if($message !== null){
			if(count($pending) >= self::MAX_SELECTOR_EXPANSIONS){
				return false;
			}
			$pending[] = $message;
		}
		foreach($players as $player){
			$replacements[$position] = $player->getName();
			if(!$this->collectSelectorInvocations($sender, $args, $positions, $depth + 1, $replacements, $work, $pending)){
				return false;
			}
		}
		return true;
	}

	public function dispatch(CommandSender $sender, $commandLine){
		$args = explode(" ", $commandLine);

		if(count($args) === 0){
			return false;
		}

		$sentCommandLabel = strtolower(array_shift($args));
		$target = $this->getCommand($sentCommandLabel);

		if($target === null){
			return false;
		}

		$target->timings->startTiming();
		try{
			$positions = [];
			if($this->server->advancedCommandSelector){
				foreach($args as $position => $arg){
					if($arg === "@a" or $arg === "@r" or $arg === "@p"){
						$positions[] = $position;
						if(count($positions) > self::MAX_SELECTOR_ARGUMENTS){
							break;
						}
					}
				}
			}
			if($positions !== []){
				$this->dispatchAdvanced($sender, $target, $sentCommandLabel, $args, $positions);
			}else{
				$target->execute($sender, $sentCommandLabel, $args);
			}
		}catch(\Throwable $e){
			$sender->sendMessage(new TranslationContainer(TextFormat::RED . "%commands.generic.exception"));
			$this->server->getLogger()->critical($this->server->getLanguage()->translateString("pocketmine.command.exception", [$commandLine, (string) $target, $e->getMessage()]));
			$logger = $sender->getServer()->getLogger();
			if($logger instanceof MainLogger){
				$logger->logException($e);
			}
		}
		$target->timings->stopTiming();

		return true;
	}

	public function clearCommands(){
		foreach($this->knownCommands as $command){
			$command->unregister($this);
		}
		$this->knownCommands = [];
		$this->setDefaultCommands();
	}

	public function getCommand($name){
		if(isset($this->knownCommands[$name])){
			return $this->knownCommands[$name];
		}

		return null;
	}

	/**
	 * @return Command[]
	 */
	public function getCommands(){
		return $this->knownCommands;
	}


	/**
	 * @return void
	 */
	public function registerServerAliases(){
		$values = $this->server->getCommandAliases();

		foreach($values as $alias => $commandStrings){
			if(strpos($alias, ":") !== false or strpos($alias, " ") !== false){
				$this->server->getLogger()->warning($this->server->getLanguage()->translateString("pocketmine.command.alias.illegal", [$alias]));
				continue;
			}

			$targets = [];

			$bad = "";
			foreach($commandStrings as $commandString){
				$args = explode(" ", $commandString);
				$command = $this->getCommand($args[0]);

				if($command === null){
					if(strlen($bad) > 0){
						$bad .= ", ";
					}
					$bad .= $commandString;
				}else{
					$targets[] = $commandString;
				}
			}

			if(strlen($bad) > 0){
				$this->server->getLogger()->warning($this->server->getLanguage()->translateString("pocketmine.command.alias.notFound", [$alias, $bad]));
				continue;
			}

			//These registered commands have absolute priority
			if(count($targets) > 0){
				$this->knownCommands[strtolower($alias)] = new FormattedCommandAlias(strtolower($alias), $targets);
			}else{
				unset($this->knownCommands[strtolower($alias)]);
			}

		}
	}


}
