<?php
namespace pocketmine\command\defaults;

use pocketmine\command\CommandSender;
use pocketmine\utils\TextFormat;

class LoadPluginCommand extends VanillaCommand{

	public function __construct($name){
		parent::__construct(
			$name,
			"Load a plugin",
			"/loadplugin <file name or folder name>"
		);
		$this->setPermission("pocketmine.command.loadplugin");
	}

	public function execute(CommandSender $sender, $commandLabel, array $args){
		if(!$this->testPermission($sender)){
			return false;
		}

		if(count($args) === 0){
			$sender->sendMessage(TextFormat::RED . "Usage: " . $this->usageMessage);
			return true;
		}

		$server = $sender->getServer();
		$path = PluginCommandPath::resolve($server->getPluginPath(), $args[0]);
		if($path === null or (!is_file($path) and !is_dir($path))){
			$sender->sendMessage(TextFormat::RED . "Choose a plugin file or folder inside the plugin directory.");
			return false;
		}

		$manager = $server->getPluginManager();
		$plugin = $manager->loadPlugin($path);
		if($plugin !== null){
			$manager->enablePlugin($plugin);
			return true;
		}
		$sender->sendMessage(TextFormat::RED . "No registered loader could load that plugin.");
		return false;
	}
}
