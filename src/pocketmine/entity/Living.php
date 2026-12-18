<?php


namespace pocketmine\entity;


use pocketmine\block\Block;
use pocketmine\event\entity\EntityDamageByChildEntityEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\EntityDeathEvent;
use pocketmine\event\entity\EntityRegainHealthEvent;
use pocketmine\event\Timings;
use pocketmine\item\enchantment\Enchantment;
use pocketmine\item\Item as ItemItem;
use pocketmine\math\Vector3;
use pocketmine\nbt\tag\ShortTag;
use pocketmine\network\Network;
use pocketmine\network\protocol\EntityEventPacket;

use pocketmine\Player;
use pocketmine\Server;
use pocketmine\utils\BlockIterator;

abstract class Living extends Entity implements Damageable{

	protected $gravity = 0.08;
	protected $drag = 0.02;

	protected $attackTime = 0;
	
	protected $invisible = false;

	/** @var int */
	private $lastLootingLevel = 0;

	protected function initEntity(){
		parent::initEntity();

		if(isset($this->namedtag->HealF)){
			$this->namedtag->Health = new ShortTag("Health", (int) $this->namedtag["HealF"]);
			unset($this->namedtag->HealF);
		}

		if(!isset($this->namedtag->Health) or !($this->namedtag->Health instanceof ShortTag)){
			$this->namedtag->Health = new ShortTag("Health", $this->getMaxHealth());
		}
		
		if($this->namedtag["Health"] <= 0)
			$this->setHealth(20);
		else $this->setHealth($this->namedtag["Health"]);
	}

	public function setHealth($amount){
		$wasAlive = $this->isAlive();
		parent::setHealth($amount);
		if($this->isAlive() and !$wasAlive){
			$pk = new EntityEventPacket();
			$pk->eid = $this->getId();
			$pk->event = EntityEventPacket::RESPAWN;
			Server::broadcastPacket($this->hasSpawned, $pk);
		}
	}

	public function saveNBT(){
		parent::saveNBT();
		$this->namedtag->Health = new ShortTag("Health", $this->getHealth());
	}

	public abstract function getName();

	public function hasLineOfSight(Entity $entity){
		//TODO: head height
		return true;
		//return $this->getLevel()->rayTraceBlocks(Vector3::createVector($this->x, $this->y + $this->height, $this->z), Vector3::createVector($entity->x, $entity->y + $entity->height, $entity->z)) === null;
	}

	public function heal($amount, EntityRegainHealthEvent $source){
		parent::heal($amount, $source);
		if($source->isCancelled()){
			return;
		}

		$this->attackTime = 0;
	}

	public function attack($damage, EntityDamageEvent $source){
		if($this->attackTime > 0 or $this->noDamageTicks > 0){
			$lastCause = $this->getLastDamageCause();
			if($lastCause !== null and $lastCause->getDamage() >= $damage){
                $source->setCancelled();
			}
		}

		$this->captureLootingLevel($source);
		if(!$source->isCancelled() and !($this instanceof Player) and method_exists($this, "getArmorContents")){
			switch($source->getCause()){
				case EntityDamageEvent::CAUSE_CONTACT:
				case EntityDamageEvent::CAUSE_ENTITY_ATTACK:
				case EntityDamageEvent::CAUSE_PROJECTILE:
				case EntityDamageEvent::CAUSE_FIRE:
				case EntityDamageEvent::CAUSE_LAVA:
				case EntityDamageEvent::CAUSE_BLOCK_EXPLOSION:
				case EntityDamageEvent::CAUSE_ENTITY_EXPLOSION:
				case EntityDamageEvent::CAUSE_LIGHTNING:
					$source->setDamage(VanillaMobEquipment::applyArmorReduction($source->getDamage(), $this->getArmorContents(), $source->getCause()));
					$damage = $source->getFinalDamage();
					break;
			}
		}

        parent::attack($damage, $source);

        if($source->isCancelled()){
            return;
        }

		if($source instanceof EntityDamageByEntityEvent){
			$e = $source->getDamager();
			if($source instanceof EntityDamageByChildEntityEvent){
				$e = $source->getChild();
			}

			if($e->isOnFire() > 0){
				$this->setOnFire(2 * $this->server->getDifficulty());
			}

			$deltaX = $this->x - $e->x;
			$deltaZ = $this->z - $e->z;
			$this->knockBack($e, $damage, $deltaX, $deltaZ, $source->getKnockBack());
		}

		$pk = new EntityEventPacket();
		$pk->eid = $this->getId();
		$pk->event = $this->getHealth() <= 0 ? EntityEventPacket::DEATH_ANIMATION : EntityEventPacket::HURT_ANIMATION; //Ouch!
		Server::broadcastPacket($this->hasSpawned, $pk);

		$this->attackTime = 10; //0.5 seconds cooldown
	}

	public function knockBack(Entity $attacker, $damage, $x, $z, $base = 0.4){
		$f = sqrt($x * $x + $z * $z);
		if($f <= 0){
			return;
		}

		$f = 1 / $f;

		$motion = new Vector3($this->motionX, $this->motionY, $this->motionZ);

		$motion->x /= 2;
		$motion->y /= 2;
		$motion->z /= 2;
		$motion->x += $x * $f * $base;
		$motion->y += $base;
		$motion->z += $z * $f * $base;

		// 防止下落或水中负速度把竖直击退抵消，确保有明显的抛物线起跳而不是纯平移
		$minLift = min($base, 0.36);
		if($motion->y < $minLift){
			$motion->y = $minLift;
		}
		if($motion->y > $base){
			$motion->y = $base;
		}

		// 显式离地，避免 Entity::move() 把击退当作贴地台阶走平
		$this->onGround = false;

		// 击退方向有方块阻挡时减少水平击退，防止穿墙(#003)
		if(($motion->x != 0 or $motion->z != 0) and $this->level !== null){
			$pos = new Vector3(
				$this->x + $motion->x * 2,
				$this->y + 1.8,
				$this->z + $motion->z * 2
			);
			if($this->level->getBlock($pos)->isSolid()){
				$motion->x *= 0.2;
				$motion->z *= 0.2;
			}
		}

		$this->setMotion($motion);

		// 寻路/移动控制层每 tick 都会重写 motion，这里开一个短窗口让击退
		// 真正生效（水平位移 + 离地的竖直速度），窗口结束后 AI 再接管。
		$this->knockbackTicks = max($this->knockbackTicks, 10);
	}

	public function kill(){
		if(!$this->isAlive()){
			return;
		}
		parent::kill();
		$dropDisabled = $this->server->isWorldMobDeathDropsAndExperienceDisabled($this->getLevel());
		$drops = $dropDisabled ? [] : ($this->handlesLootingDrops() ? $this->getDrops() : $this->applyLootingDrops($this->getDrops()));
		$this->server->getPluginManager()->callEvent($ev = new EntityDeathEvent($this, $drops));
		if(!$dropDisabled){
			foreach($ev->getDrops() as $item){
				$this->getLevel()->dropItem($this, $item);
			}
		}
	}

	protected function getLastDamageLootingLevel() : int{
		return $this->lastLootingLevel;
	}

	protected function handlesLootingDrops() : bool{
		return false;
	}

	private function captureLootingLevel(EntityDamageEvent $source){
		$this->lastLootingLevel = 0;
		if($source instanceof EntityDamageByEntityEvent){
			$damager = $source->getDamager();
			if($source instanceof EntityDamageByChildEntityEvent){
				$damager = $source->getChild();
			}

			if($damager instanceof Player){
				$this->lastLootingLevel = min(3, $damager->getInventory()->getItemInHand()->getEnchantmentLevel(Enchantment::TYPE_WEAPON_LOOTING));
			}
		}
	}

	private function applyLootingDrops(array $drops){
		if($this->lastLootingLevel <= 0 || $this instanceof Player){
			return $drops;
		}

		foreach($drops as $item){
			if(!$item instanceof ItemItem || $item->getId() === ItemItem::AIR){
				continue;
			}

			$extra = mt_rand(0, $this->lastLootingLevel);
			if($extra <= 0){
				continue;
			}

			$bonus = clone $item;
			$bonus->setCount($extra);
			$drops[] = $bonus;
		}

		return $drops;
	}

	public function entityBaseTick($tickDiff = 1){
		Timings::$timerLivingEntityBaseTick->startTiming();

		$hasUpdate = parent::entityBaseTick($tickDiff);

		if($this->isAlive()){
			if($this->isInsideOfSolid()){
				$hasUpdate = true;
				$ev = new EntityDamageEvent($this, EntityDamageEvent::CAUSE_SUFFOCATION, 1);
				$this->attack($ev->getFinalDamage(), $ev);
			}

			if(!$this->hasEffect(Effect::WATER_BREATHING) and $this->isInsideOfWater()){
				if($this instanceof WaterAnimal){
					$this->setDataProperty(self::DATA_AIR, self::DATA_TYPE_SHORT, 300);
				}else{
					$hasUpdate = true;
					$airTicks = $this->getDataProperty(self::DATA_AIR) - $tickDiff;
					if($airTicks <= -20){
						$airTicks = 0;

						$ev = new EntityDamageEvent($this, EntityDamageEvent::CAUSE_DROWNING, 2);
						$this->attack($ev->getFinalDamage(), $ev);
					}
					$this->setDataProperty(self::DATA_AIR, self::DATA_TYPE_SHORT, $airTicks);
				}
			}else{
				if($this instanceof WaterAnimal){
					$hasUpdate = true;
					$airTicks = $this->getDataProperty(self::DATA_AIR) - $tickDiff;
					if($airTicks <= -20){
						$airTicks = 0;

						$ev = new EntityDamageEvent($this, EntityDamageEvent::CAUSE_SUFFOCATION, 2);
						$this->attack($ev->getFinalDamage(), $ev);
					}
					$this->setDataProperty(self::DATA_AIR, self::DATA_TYPE_SHORT, $airTicks);
				}else{
					$this->setDataProperty(self::DATA_AIR, self::DATA_TYPE_SHORT, 300);
				}
			}
		}

		if($this->attackTime > 0){
			$this->attackTime -= $tickDiff;
		}

		Timings::$timerLivingEntityBaseTick->stopTiming();

		return $hasUpdate;
	}

	/**
	 * @return ItemItem[]
	 */
	public function getDrops(){
		return [];
	}

	/**
	 * @param int   $maxDistance
	 * @param int   $maxLength
	 * @param array $transparent
	 *
	 * @return Block[]
	 */
	public function getLineOfSight($maxDistance, $maxLength = 0, array $transparent = []){
		if($maxDistance > 120){
			$maxDistance = 120;
		}

		if(count($transparent) === 0){
			$transparent = null;
		}

		$blocks = [];
		$nextIndex = 0;

		$itr = new BlockIterator($this->level, $this->getPosition(), $this->getDirectionVector(), $this->getEyeHeight(), $maxDistance);

		while($itr->valid()){
			$itr->next();
			$block = $itr->current();
			$blocks[$nextIndex++] = $block;

			if($maxLength !== 0 and count($blocks) > $maxLength){
				array_shift($blocks);
				--$nextIndex;
			}

			$id = $block->getId();

			if($transparent === null){
				if($id !== 0){
					break;
				}
			}else{
				if(!isset($transparent[$id])){
					break;
				}
			}
		}

		return $blocks;
	}

	/**
	 * @param int   $maxDistance
	 * @param array $transparent
	 *
	 * @return Block
	 */
	public function getTargetBlock($maxDistance, array $transparent = []){
		try{
			$block = $this->getLineOfSight($maxDistance, 1, $transparent)[0];
			if($block instanceof Block){
				return $block;
			}
		}catch (\ArrayOutOfBoundsException $e){

		}

		return null;
	}
}
