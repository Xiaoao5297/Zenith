<?php
namespace pocketmine\entity;

use pocketmine\event\entity\EntityDamageEvent;

abstract class Creature extends Living{
    public $attackingTick = 0;

    public function onUpdate($currentTick){
        if(!$this instanceof Human){
            if($this->attackingTick > 0){
                $this->attackingTick--;
            }
            if(!$this->isAlive() and $this->hasSpawned){
                ++$this->deadTicks;
                if($this->deadTicks >= 20){
                    $this->despawnFromAll();
                    $this->close();
                    return false;
                }
                return true;
            }
            if($this->isAlive()){
                $this->travel();
            }
        }
        return parent::onUpdate($currentTick);
    }

    /**
     * 物理步进前的钩子（供 Mob 消费 JumpControl 等控制意图）。
     */
    protected function beforeTravel() : void{
    }

    /**
     * 物理步进后、Entity::updateMovement() 发包前的钩子
     * （供 Mob 执行实体分离推离等修正，确保发包坐标与最终位置一致）。
     */
    protected function afterTravel() : void{
    }

    /**
     * 统一物理步进入口（对应 Java LivingEntity::travel）：
     * 消费起跳意图 -> 重力积分（区分水中/陆地）-> 碰撞移动 -> 半砖高度恢复 -> 摩擦力衰减。
     */
    protected function travel() : void{
        $this->beforeTravel();

        // 贴地时不再持续施加重力，避免落地瞬间的微小下沉；
        // move() 前后都尝试恢复“站在半砖/台阶上”的高度，防止走下台阶时悬空抖动。
        $this->recoverPartialBlockStandingHeight();

        $inWater = $this->isInsideOfWater();

        // 只有在贴地、非击退且没有向上起跳速度时才清零 motionY；
        // 否则保留地面起跳（如 JumpControl / 提前起跳跨台阶）与击退抛物线，并施加重力。
        // 水中重力按原版取陆地的 1/4（约 0.02），使 FloatGoal (+0.04) 能平稳上浮而不沉底。
        if($this->onGround and !$this->isKnockedBack() and $this->motionY <= 0.0){
            $this->motionY = 0.0;
        }else{
            $this->motionY -= $inWater ? ($this->gravity * 0.25) : $this->gravity;
        }

        $this->move($this->motionX, $this->motionY, $this->motionZ);

        $this->recoverPartialBlockStandingHeight();

        if($inWater){
            $waterDrag = $this->isKnockedBack() ? 0.92 : 0.8;
            $this->motionX *= $waterDrag;
            $this->motionY *= $waterDrag;
            $this->motionZ *= $waterDrag;
        }else{
            $friction = 1 - $this->drag;

            if($this->onGround and (abs($this->motionX) > 0.00001 or abs($this->motionZ) > 0.00001)){
                $friction = $this->getLevel()->getBlock($this->temporalVector->setComponents((int) floor($this->x), (int) floor($this->y - 1), (int) floor($this->z)))->getFrictionFactor() * $friction;
            }

            $this->motionX *= $friction;
            $this->motionY *= 1 - $this->drag;
            $this->motionZ *= $friction;
        }

        if($this->onGround and $this->motionY < 0.0){
            $this->motionY = 0.0;
        }

        $this->afterTravel();
    }

    public function willMove($distance = 36){
        foreach($this->getViewers() as $player){
            if($player->distance($this->getLocation()) <= $distance) return true;
        }
        return false;
    }

    public function attack($damage, EntityDamageEvent $source){
        parent::attack($damage, $source);
        if(!$source->isCancelled() and $source->getCause() == EntityDamageEvent::CAUSE_ENTITY_ATTACK){
            $this->attackingTick = 20;
        }
    }

}
