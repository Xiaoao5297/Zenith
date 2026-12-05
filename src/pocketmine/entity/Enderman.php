<?php


namespace pocketmine\entity;

use pocketmine\network\protocol\AddEntityPacket;
use pocketmine\nbt\tag\ShortTag;
use pocketmine\Player;
use pocketmine\item\Item as ItemItem;
use pocketmine\block\Block;
use pocketmine\entity\ai\behavior\{AttackEnemyBehavior, StrollBehavior, RandomLookAroundBehavior, LookAtPlayerBehavior};
use pocketmine\entity\ai\navigation\NodeEvaluator;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\level\sound\EndermanTeleportSound;
use pocketmine\math\Vector3;

class Enderman extends Monster{
	const NETWORK_ID = 38;

	public $width = 0.3;
	public $length = 0.9;
	public $height = 1.8;

	public $dropExp = [5, 5];
	
	public function initEntity(){
		if(!isset($this->namedtag->carriedData)){
			$this->namedtag->carriedData = new ShortTag("carriedData", 0);
			$this->namedtag->carried = new ShortTag("carried", 0);
		}
		$this->addBehavior(new AttackEnemyBehavior($this, [], true, 0.65, 0.50, true));
		$this->addBehavior(new StrollBehavior($this));
		$this->addBehavior(new LookAtPlayerBehavior($this));
		$this->addBehavior(new RandomLookAroundBehavior($this));
		parent::initEntity();
	}
	
	public function getName() : string{
		return "Enderman";
	}

	public function attack($damage, EntityDamageEvent $source){
		parent::attack($damage, $source);
		if(!$this->isBehaviorsEnabled() or $source->isCancelled() or $this->getLastDamageCause() !== $source or $this->closed or !$this->isAlive() or !($source instanceof EntityDamageByEntityEvent)){
			return;
		}
		$damager = $source->getDamager();
		if($damager instanceof Player and $damager->isAlive() and $damager->isSurvival() and $damager->isConnected() and $damager->getLevel() === $this->level){
			$this->tryTeleportNearTarget($damager);
		}
	}

	protected function tryTeleportNearTarget(Player $target) : bool{
		$level = $this->getLevel();
		if($level === null or $this->distanceSquared($target) > 256){
			return false;
		}
		$evaluator = new NodeEvaluator($level);
		$baseY = (int) floor($target->y);
		for($i = 0; $i < 8; ++$i){
			$angle = deg2rad(mt_rand(0, 359));
			$radius = mt_rand(3, 8);
			$x = (int) floor($target->x + cos($angle) * $radius);
			$z = (int) floor($target->z + sin($angle) * $radius);
			if(!$level->isChunkLoaded($x >> 4, $z >> 4)){
				continue;
			}
			foreach([0, -1, 1, -2, 2, -3, 3] as $offset){
				$y = $evaluator->findGroundY($x + 0.5, $baseY + $offset, $z + 0.5, $this->height, $this->width, 0.0, 0.999);
				if($y === null){
					continue;
				}
				for($layer = (int) floor($y); $layer < $y + $this->height; ++$layer){
					$id = $evaluator->getBlockId($x, $layer, $z);
					if($id === Block::WATER or $id === Block::STILL_WATER){
						continue 2;
					}
				}
				$pos = new Vector3($x + 0.5, $y, $z + 0.5);
				if($this->distanceSquared($pos) > 256){
					continue;
				}
				$from = $this->getPosition();
				if(!$this->teleport($pos)){
					return false;
				}
				$this->getNavigator()->clearPath();
				$level->addSound(new EndermanTeleportSound($from));
				$this->level->addSound(new EndermanTeleportSound($this));
				return true;
			}
		}
		return false;
	}

	/**
	 * 客户端末影人模型是 0.6 x 2.9，服务端碰撞箱只有 1.8。
	 * 按 3 层（脚底 + 两格头顶空间）检测，避免它钻进 2 格高的隧道，
	 * 否则客户端模型会直接穿过天花板。
	 */
	public function getBodyLayers() : int{
		return 3;
	}
	
	public function setTremble(bool $setting){
		$this->setDataProperty(self::DATA_ENDERMAN_TREMBLE, self::DATA_TYPE_BYTE, $setting ? 1 : 0);
	}
	
	public function setBlockInHand(int $id, int $meta){
		$this->setDataProperty(self::DATA_ENDERMAN_HELD_ITEM_ID, self::DATA_TYPE_SHORT, $id);
		$this->setDataProperty(self::DATA_ENDERMAN_HELD_ITEM_DAMAGE, self::DATA_TYPE_SHORT, $meta);
		$this->namedtag->carriedData = new ShortTag("carriedData", $id);
		$this->namedtag->carried = new ShortTag("carried", $meta);
	}
	
	public function getBlockInHand(&$id, &$meta){
		$id = $this->namedtag["carriedData"];
		$meta = $this->namedtag["carried"];
	}
	
	public function spawnTo(Player $player){
		$pk = new AddEntityPacket();
		$pk->eid = $this->getId();
		$pk->type = Enderman::NETWORK_ID;
		$pk->x = $this->x;
		$pk->y = $this->y;
		$pk->z = $this->z;
		$pk->speedX = $this->motionX;
		$pk->speedY = $this->motionY;
		$pk->speedZ = $this->motionZ;
		$pk->yaw = $this->yaw;
		$pk->pitch = $this->pitch;
		$pk->metadata = $this->dataProperties;
		$player->dataPacket($pk);

		parent::spawnTo($player);
	}
	
	public function getDrops(){
        return [
            ItemItem::get(ItemItem::END_STONE, 0, \mt_rand(0, 2))
        ];
    }
}
