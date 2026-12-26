<?php

namespace pocketmine\command\defaults;

use pocketmine\command\CommandSender;
use pocketmine\Player;
use pocketmine\utils\TextFormat;

class PingCommand extends VanillaCommand{

	public function __construct($name){
		parent::__construct(
			$name,
			"PING玩家",
			"/ping (player)"
		);
		$this->setPermission("pocketmine.command.ping");
	}
	
	public function execute(CommandSender $sender, $commandLabel, array $args){
		if(!$this->testPermission($sender)){
			return true;
		}

		if(!isset($args[0])){
			if(!($sender instanceof Player)){
				$sender->sendMessage("只能在游戏中使用!");
				return true;
			}
			$sender->sendMessage("延迟: " . $sender->getPing() . "ms");
			return true;
		}

		$target = $sender->getServer()->getPlayer($args[0]);
		if($target === null){
			$sender->sendMessage(TextFormat::RED . "找不到该玩家");
			return true;
		}

		$sender->sendMessage($target->getName() . "的延迟: " . $target->getPing() . "ms");
		return true;
	}
}
