<?php

namespace pocketmine\entity\ai\navigation;

use pocketmine\level\Level;
use pocketmine\math\AxisAlignedBB;
use pocketmine\math\Vector3;

class NodeEvaluator{

	/** @var Level */
	private $level;

	/** @var bool 子类若覆盖 getBlock()（测试桩），继续走原 Vector3 路径以保留覆盖语义。 */
	private $useIntegerBlockLookup;

	public function __construct(Level $level){
		$this->level = $level;
		//真实 Level 直接走整数路径；只有子类可能覆盖 getBlock() 时才需要反射确认。
		if(get_class($level) === Level::class){
			$this->useIntegerBlockLookup = true;
		}else{
			$this->useIntegerBlockLookup = (new \ReflectionMethod($level, "getBlock"))->getDeclaringClass()->getName() === Level::class;
		}
	}

	/** 整数路点代表其下方一格内的实际承托面（包含下半砖）。 */
	public function isWalkable(int $x, int $y, int $z, float $height, float $width = 0.6) : bool{
		return $this->findGroundY($x + 0.5, $y, $z + 0.5, $height, $width, 0.0, 0.999) !== null;
	}

	public function findGroundY(float $x, float $y, float $z, float $height, float $width, float $maxRise, float $maxDrop) : ?float{
		$bx = (int) floor($x);
		$bz = (int) floor($z);
		$minY = $y - $maxDrop;
		$maxY = $y + $maxRise;
		for($by = min(127, (int) ceil($maxY) - 1); $by >= max(0, (int) floor($minY) - 1); --$by){
			$block = $this->lookupBlock($bx, $by, $bz);
			$box = $block->canPassThrough() ? null : $block->getBoundingBox();
			if($box === null or $box->maxY > $by + 1 or $box->maxY < $minY or $box->maxY > $maxY
				or $x < $box->minX or $x > $box->maxX or $z < $box->minZ or $z > $box->maxZ){
				continue;
			}
			return !$this->isDangerous($block->getId()) && $this->isBodyClear($x, $box->maxY, $z, $height, $width) ? $box->maxY : null;
		}
		return null;
	}

	public function isBodyClear(float $x, float $y, float $z, float $height, float $width, bool $avoidHazards = true) : bool{
		$half = $width / 2;
		$body = new AxisAlignedBB($x - $half, $y, $z - $half, $x + $half, $y + $height, $z + $half);
		if($y < 0 or $body->maxY > 128){
			return false;
		}
		for($bx = (int) floor($body->minX); $bx < $body->maxX; ++$bx){
			for($bz = (int) floor($body->minZ); $bz < $body->maxZ; ++$bz){
				// 栅栏或墙的碰撞箱能伸到其所在方块上方。
				for($by = max(0, (int) floor($y) - 1); $by < $body->maxY; ++$by){
					$block = $this->lookupBlock($bx, $by, $bz);
					if($avoidHazards and $by + 1 > $y and $this->isDangerous($block->getId())){
						return false;
					}
					if(!$block->canPassThrough() and $block->collidesWithBB($body)){
						return false;
					}
				}
			}
		}
		return true;
	}

	private function isDangerous(int $id) : bool{
		return $id === 10 or $id === 11 or $id === 51 or $id === 81;
	}

	/**
	 * 获取方块的移动代价（水中代价更高）
	 */
	public function getCost(int $x, int $y, int $z, float $waterCost = 2.0) : float{
		$id = $this->getBlockId($x, $y, $z);
		if($id === 8 or $id === 9){ // 水
			return $waterCost;
		}
		return 1.0;
	}

	public function getBlockId(int $x, int $y, int $z) : int{
		return $this->lookupBlock($x, $y, $z)->getId();
	}

	private function lookupBlock(int $x, int $y, int $z){
		if($this->useIntegerBlockLookup){
			return $this->level->getBlockAt($x, $y, $z);
		}
		return $this->level->getBlock(new Vector3($x, $y, $z));
	}
}
