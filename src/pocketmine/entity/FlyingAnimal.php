<?php

namespace pocketmine\entity;

use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\math\Vector3;

abstract class FlyingAnimal extends Mob{

    protected $gravity = 0;
    protected $drag = 0.02;

    /** @var Vector3 */
    public $flyDirection = null;
    public $flySpeed = 0.5;
    public $highestY = 128;

    private $switchDirectionTicker = 0;
    public $switchDirectionTicks = 300;

    public function onUpdate($currentTick){
        if($this->closed !== false){
            return false;
        }
        if ($this->willMove(100) and $this->getLevel()->getServer()->aiEnabled) {
            if(++$this->switchDirectionTicker === $this->switchDirectionTicks){
                $this->switchDirectionTicker = 0;
                if(mt_rand(0, 100) < 50){
                    $this->flyDirection = null;
                }
            }

            $this->lastUpdate = $currentTick;

            $this->timings->startTiming();

            if($this->isAlive()){

                if($this->y > $this->highestY and $this->flyDirection !== null){
                    $this->flyDirection->y = -0.5;
                }

                $inAir = !$this->isInsideOfSolid() and !$this->isInsideOfWater();
                if(!$inAir){
                    $this->flyDirection = null;
                }

                if(!$this->isMovementControlled() and !$this->isKnockedBack()){
                    if($this->flyDirection === null){
                        $this->flyDirection = $this->generateRandomDirection();
                        $this->flySpeed = mt_rand(50, 100) / 500;
                    }
                    $this->setMotion($this->flyDirection->multiply($this->flySpeed));

                    $horizontal = hypot($this->motionX, $this->motionZ);
                    if($horizontal > 0.00001){
                        $this->yaw = rad2deg(-atan2($this->motionX, $this->motionZ));
                    }
                    if($horizontal > 0.00001 or abs($this->motionY) > 0.00001){
                        $this->pitch = rad2deg(-atan2($this->motionY, $horizontal));
                    }
                }

                // 移动和更新由 parent::onUpdate (Mob → Creature) 处理
            }
        }

        $hasUpdate = parent::onUpdate($currentTick);
        $this->timings->stopTiming();

        // 撞地反弹 (移动后 onGround 已更新) - 仅在无活跃 Behavior 时处理
        if(!$this->isMovementControlled()){
            if($this->onGround and $this->flyDirection instanceof Vector3){
                $this->flyDirection->y *= -1;
            }
        }

        return $hasUpdate;
    }

	public function flyToward(Vector3 $target, float $speed) : void{
		if($this->isKnockedBack()){
			return;
		}
		$targetY = max(0.0, min($target->y, $this->highestY, 128 - $this->height));
		$delta = new Vector3($target->x - $this->x, $targetY - $this->y, $target->z - $this->z);
		$distance = $delta->length();
		$motion = $distance > 0.00001 ? $delta->multiply(min(1.0, $speed / $distance)) : new Vector3();
		$this->motionX = $motion->x;
		$this->motionY = $motion->y;
		$this->motionZ = $motion->z;
	}

    private function generateRandomDirection(){
        return new Vector3(mt_rand(-1000, 1000) / 1000, mt_rand(-500, 500) / 1000, mt_rand(-1000, 1000) / 1000);
    }

	public function initEntity(){
		parent::initEntity();
		if($this->getDataProperty(self::DATA_AGEABLE_FLAGS) === null){
			$this->setDataProperty(self::DATA_AGEABLE_FLAGS, self::DATA_TYPE_BYTE, 0);
		}
	}

    public function attack($damage, EntityDamageEvent $source){
        if($source->isCancelled()){
            return;
        }
        if ($source->getCause() == EntityDamageEvent::CAUSE_FALL) {
            $source->setCancelled();
            return;
        }
        parent::attack($damage, $source);
    }

}
