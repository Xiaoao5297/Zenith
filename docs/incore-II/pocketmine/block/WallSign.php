<?php

/*
 * ██╗███╗   ██╗ ██████╗ ██████╗ ██████╗ ███████╗
 * ██║████╗  ██║██╔════╝██╔═══██╗██╔══██╗██╔════╝
 * ██║██╔██╗ ██║██║     ██║   ██║██████╔╝█████╗
 * ██║██║╚██╗ ██║██║     ██║   ██║██╔══██╗██╔══╝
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

use pocketmine\level\Level;

class WallSign extends SignPost{

	protected $id = self::WALL_SIGN;

	public function getName() : string{
		return "Wall Sign";
	}

	public function onUpdate($type){
		
		$faces = [
			2 => 3,
			3 => 2,
			4 => 5,
			5 => 4
		];

		if($type === Level::BLOCK_UPDATE_NORMAL){
			$meta = (int) $this->meta;
			if(isset($faces[$meta])){
				$attachedSide = $faces[$meta];
				if($this->getSide($attachedSide)->getId() === self::AIR){
					$this->getLevel()->useBreakOn($this);
					return Level::BLOCK_UPDATE_NORMAL;
				}
			}
		}
		return false;
	}
}
