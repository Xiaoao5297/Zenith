<?php

/*
 * ██╗███╗   ██╗ ██████╗ ██████╗ ██████╗ ███████╗
 * ██║████╗  ██║██╔════╝██╔═══██╗██╔══██╗██╔════╝
 * ██║██╔██╗ ██║██║     ██║   ██║█████╔╝█████╗
 * ██║██║╚██╗██║██║     ██║   ██║██╔══██╗██╔══╝
 * ██║██║ ╚████║╚██████╗╚██████╔╝██║  ██║███████╗
 * ╚═╝╚═╝  ╚═══╝ ╚═════╝ ╚═════╝ ╚═╝  ╚═╝╚══════╝
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @Author: The_Bird, GoodCat456872
 *
 * @Links:
 *  > https://github.com/QwQ12222/InCore-II#incore-ii
 *  > https://gitcode.com/bad-cat-factory/InCore-II-InCore/tree/InCore-II
 */

namespace pocketmine\block;

use pocketmine\item\Item;
use pocketmine\item\Tool;
use pocketmine\level\Level;
use pocketmine\Player;
use pocketmine\math\Vector3;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\tile\Tile;

class SignPost extends Transparent{

	protected $id = self::SIGN_POST;

	public function __construct($meta = 0){
		$this->meta = (int) $meta;
	}

	public function getHardness(){
		return 1;
	}

	public function isSolid(){
		return false;
	}

	public function getName() : string{
		return "Sign Post";
	}

	public function getBoundingBox(){
		return null;
	}

	public function place(
		Item $item,
		Block $block,
		Block $target,
		$face,
		$fx,
		$fy,
		$fz,
		Player $player = null
	){
		$face = (int) $face;

		if($face === Vector3::SIDE_DOWN){
			return false;
		}

		$wallFaces = [
			2 => 2,
			3 => 3,
			4 => 4,
			5 => 5
		];

		if(isset($wallFaces[$face])){
			$this->meta = $wallFaces[$face];
			$blockId = self::WALL_SIGN;
		}else{
			$yaw = 0;
			if($player !== null){
				$yaw = (float) $player->yaw;
			}
			$this->meta = ((int) floor((($yaw + 180) * 16 / 360) + 0.5)) & 0x0F;
			$blockId = self::SIGN_POST;
		}

		$this->getLevel()->setBlock(
			$block,
			Block::get($blockId, $this->meta),
			true
		);

		return true;
	}

	public function onUpdate($type){
		if($type === Level::BLOCK_UPDATE_NORMAL){
			if($this->getSide(Vector3::SIDE_DOWN)->getId() === self::AIR){
				$this->getLevel()->useBreakOn($this);
				return Level::BLOCK_UPDATE_NORMAL;
			}
		}
		return false;
	}

	public function getDrops(Item $item) : array{
		return [
			[
				Item::SIGN,
				0,
				1
			]
		];
	}

	public function getToolType(){
		return Tool::TYPE_AXE;
	}
}
