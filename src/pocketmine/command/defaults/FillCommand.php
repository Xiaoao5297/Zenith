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

namespace pocketmine\command\defaults;

use pocketmine\block\Block;
use pocketmine\command\CommandSender;
use pocketmine\event\TranslationContainer;
use pocketmine\item\Item;
use pocketmine\Player;
use pocketmine\utils\TextFormat;
use pocketmine\math\Vector3;

class FillCommand extends VanillaCommand{
	private const MAX_BLOCKS = 4096;
	private const MAX_CHUNKS = 64;

	public function __construct($name){
		parent::__construct(
			$name,
			"%pocketmine.command.fill.description",
			"/fill <x1> <y1> <z1> <x2> <y2> <z2> <Block> [方块损害值]"
		);
		$this->setPermission("pocketmine.command.fill");
	}

	public function execute(CommandSender $sender, $label, array $args){
		if(!$this->testPermission($sender)){
			return true;
		}

		if(count($args) < 7 or count($args) > 8){
			$sender->sendMessage(new TranslationContainer("commands.generic.usage", [$this->usageMessage]));
			return false;
		}

		$coords = [];
		for($i = 0; $i < 6; ++$i){
			$value = self::parseInteger($args[$i] ?? "");
			$isY = $i % 3 === 1;
			if($value === null or $value < ($isY ? 0 : self::MIN_COORD) or $value > ($isY ? 127 : self::MAX_COORD)){
				$sender->sendMessage(TextFormat::RED . "Invalid or out-of-world coordinate at argument " . ($i + 1) . ".");
				return false;
			}
			$coords[] = $value;
		}
		[$x1, $y1, $z1, $x2, $y2, $z2] = $coords;
		$xmin = min($x1, $x2);
		$xmax = max($x1, $x2);
		$ymin = min($y1, $y2);
		$ymax = max($y1, $y2);
		$zmin = min($z1, $z2);
		$zmax = max($z1, $z2);
		$width = $xmax - $xmin + 1;
		$height = $ymax - $ymin + 1;
		$depth = $zmax - $zmin + 1;
		$chunkWidth = ($xmax >> 4) - ($xmin >> 4) + 1;
		$chunkDepth = ($zmax >> 4) - ($zmin >> 4) + 1;
		if($width > intdiv(intdiv(self::MAX_BLOCKS, $height), $depth) or $chunkWidth > intdiv(self::MAX_CHUNKS, $chunkDepth)){
			$sender->sendMessage(TextFormat::RED . "Fill is limited to " . self::MAX_BLOCKS . " blocks across " . self::MAX_CHUNKS . " chunks per command.");
			return false;
		}

		$block = self::parseBlock($args[6] ?? "", $args[7] ?? null);
		if($block === null){
			$sender->sendMessage(TextFormat::RED . "Invalid block or block damage (expected 0–15).");
			return false;
		}
		$level = $sender instanceof Player ? $sender->getLevel() : $sender->getServer()->getDefaultLevel();
		if($level === null){
			$sender->sendMessage(TextFormat::RED . "No world available for fill.");
			return false;
		}

		$changed = $unchanged = 0;
		$total = $width * $height * $depth;
		for($x = $xmin; $x <= $xmax; ++$x){
			for($y = $ymin; $y <= $ymax; ++$y){
				for($z = $zmin; $z <= $zmax; ++$z){
					if($level->setBlock(new Vector3($x, $y, $z), clone $block)){
						++$changed;
						continue;
					}
					// setBlock also returns false when the loaded block already matches.
					if($level->isChunkLoaded($x >> 4, $z >> 4)){
						$current = $level->getBlockAt($x, $y, $z, false);
						if($current->getId() === $block->getId() and $current->getDamage() === $block->getDamage()){
							++$unchanged;
							continue;
						}
					}
					$sender->sendMessage(TextFormat::RED . "Fill stopped at $x $y $z: $changed changed, $unchanged already matching out of $total blocks.");
					return false;
				}
			}
		}
		$sender->sendMessage("Fill complete: $changed changed, $unchanged already matching.");
		return true;
	}

	private static function parseInteger(string $value) : ?int{
		return is_numeric($value) && is_int($value + 0) ? $value + 0 : null;
	}

	private static function parseBlock(string $value, ?string $damage) : ?Block{
		if(!preg_match('/\A(?:minecraft:)?([a-z0-9_]+)(?::([0-9]+))?\z/i', $value, $matches)){
			return null;
		}
		$id = self::parseInteger($matches[1]);
		// Keep the names and aliases previously resolved through Item::fromString().
		$constant = Item::class . "::" . strtoupper($matches[1]);
		if($id === null and defined($constant)){
			$id = constant($constant);
		}
		$meta = self::parseInteger($damage ?? $matches[2] ?? "0");
		if(!is_int($id) or $id < 0 or $id > 255 or !isset(Block::$list[$id]) or $meta === null or $meta < 0 or $meta > 15){
			return null;
		}
		return Block::get($id, $meta);
	}
}
