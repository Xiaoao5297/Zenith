# 生物 AI 与 InCore 差异分析

> 日期：2026-11-29
> 范围：`src/pocketmine/entity/ai/`、`src/pocketmine/entity/ai/navigation/`、`src/pocketmine/entity/Mob.php`、各具体生物类
> 参考：`docs/incore-II/pocketmine/entity/`（InCore-II 参考树）
> 状态：只读静态审查，未修改任何 PHP、配置或世界，未启动服务器
> 基线：`feat/incore-port`，HEAD `79b936e`，与 `origin/feat/incore-port` 同步

## 1. 结论

当前 AI 的问题主要不在 A* 本身。Zenith 的 A*、行为调度和身体/头部朝向分离比 InCore 更接近 Java；真正造成“不够智能”和明显 bug 的是下面几类：

1. 行为优先级冲突，最典型的是白天僵尸/骷髅的 `FleeSunGoal` 与攻击行为同为 priority 2、同抢 `CONTROL_MOVE`。
2. 生物碰撞尺寸和攻击目标表有遗漏，例如 CaveSpider 高度为 null、IronGolem/Villager 尺寸偏小、僵尸不打村民。
3. A* 的地形分类只看 `isSolid()`，不处理栅栏、石墙、玻璃板、实体宽度和悬崖。
4. 飞行生物没有垂直追击；Ghast/Blaze 锁定玩家后高度基本不变。
5. 若干实体特有能力和事件链缺失：Enderman 不反击/不传送、Creeper 爆炸没有 source、Blaze 不防火、女巫不选药水。
6. 配置和可观测性有死键，测试覆盖集中在移动层，调度冲突与地形碰撞没有回归用例。

本文把问题分成“确认 bug”“设计差异”“InCore 有而 Zenith 未实现”“需要上服验证”四类，避免把所有差异都当成 bug。

## 2. 参考边界

InCore-II 参考树里没有 `PathNavigate`、`NodeEvaluator`、`Path.php`。它用的是 `Mob::tickPm1eGroundAi()` 加 `AIHolder::ifjump()/whatBlock()` 的直线地面 AI，不是 A*。

因此不能写“InCore 有寻路而 Zenith 没有”，也不能要求把 Zenith 回退成 InCore 的移动方式。`docs/mob-movement-incore.md` 已记录 2026-11-22 的选择：保留 A* + `MoveControl`。本文只比较行为完整性、碰撞契约和特殊能力。

## 3. 每 tick 调用顺序

当前 `Mob::onUpdate()` 的关键顺序：

```text
Mob::onUpdate
  -> 头部回正（无 LOOK 行为时，headYaw 向 yaw 靠 10°/tick）
  -> tickBehaviors()
       停止失效行为
       按 priority 尝试启动新行为
       运行中行为 onTick()
       计算 currentBehavior（priority 最小者）
  -> navigator->update()
  -> moveControl->tick()
  -> parent::onUpdate()（Entity::move / updateMovement）
  -> pushAwayFromPlayers()
```

这个顺序说明两件事：

- 行为只声明“想做什么”，真正的 motion 在 `navigator` 和 `moveControl` 里落地。
- `currentBehavior` 只是“当前运行行为中 priority 最小者”，不是“正在控制移动的行为”。`FloatGoal` priority 0、control flags 0，因此玩家在水里时它可能成为 `currentBehavior`，插件读取会误判。

## 4. 架构对照

| 层 | Zenith 当前 | InCore 参考 | 影响 |
|---|---|---|---|
| 行为调度 | 多行为并行，priority + `CONTROL_MOVE/LOOK/JUMP/TARGET` 互斥，可抢占 | 单当前行为，按数组顺序取第一个 `shouldStart()`，无控制位 | Zenith 更接近 Java GoalSelector；但同优先级冲突更隐蔽 |
| 目标选择 | 行为内部各自找目标；`AttackEnemyBehavior` 读 `getLastDamageCause()` 做自身反击 | 行为内部找目标，另有 `AIHolder::EntityDamage()` 事件驱动的跨实体反击 | Zenith 没有村庄护卫、狼群、骷髅对怪反击 |
| 移动控制 | `MoveControl` 每 tick 只写一次水平 motion，沿身体 yaw 前进 | `tickPm1eGroundAi()` 直接朝目标施力，带后退、停留、移动计时 | 机制不同，不能简单比较“谁更聪明” |
| 寻路 | A* + `PathNavigate` + `NodeEvaluator` + `Path`，含捷径拉直、卡住重算、失败降级 | 没有寻路；直线 + 局部跳跃/障碍判断 | Zenith 是额外能力，但地形分类不完整 |
| 朝向 | 身体 yaw + headYaw 分离；身体 30°/tick，头 clamp ±75°，空闲回正 | 单 yaw，地面 AI 每 tick 直接 atan2 转向 | Zenith 更接近 Java；InCore 的 `LookAtPlayer` 会扭身体 |
| 攻击 | 近战固定 `getHurt()`；远程统一投掷物 | 近战武器基础伤害 + 附魔 + 击退；远程有蓄力、弓附魔、女巫选药 | Zenith 装备/附魔基本不生效 |
| 繁殖 | `InLoveBehavior` + `TemptGoal`，配对后生成幼体 | `inLoveBehavior` + `findFoodBehavior`，无独立 TemptGoal | 两边都没有完整的求爱计时；Zenith 有重复注册 |
| 逃避 | `PanicBehavior` + `FleeSunGoal`（Zenith 独有） | `PanicBehavior`，没有 FleeSun/RestrictSun | FleeSun 与攻击冲突，见 §5 |
| 漫游 | `StrollBehavior` 采样 10 个点打分，走 A* | `StrollBehavior` 直接沿当前朝向施力，另有随机漫游目标 | Zenith 更“原版 Goal”，开销更高 |
| 飞行 | `FlyingAnimal` 只在未被 MOVE 行为控制时随机飞；无垂直追击 | `tickPm1eFlyingAi()` + `setPm1eFlyFollowTarget()`，有 `motionY` 垂直跟随 | Ghast/Blaze 当前不能上下追击 |
| 击退 | `knockbackTicks=10`，`MoveControl` 让路，但导航仍改 yaw | 额外 `pm1eKnockbackTicks=6`、`pm1eNoRotateTicks=6` | Zenith 被击退时仍会扭头/转向 |
| 配置 | `ai.cow/zombie/.../mobgenerate` 大量定义，实际只消费少数键 | `AIHolder` 读取每生物 AI/生成开关 | Zenith 多个配置键是死键 |

## 5. 行为调度冲突（P0）

### 5.1 FleeSun 与攻击同优先级

确认值：

- `FleeSunGoal::getPriority()` = 2，control = `CONTROL_MOVE`
- `AttackEnemyBehavior::getPriority()` = 2，control = `CONTROL_MOVE | CONTROL_LOOK`
- `ShootPlayerBehavior::getPriority()` = 2，control = `CONTROL_MOVE | CONTROL_LOOK`
- `Mob::canStartBehavior()`：控制位重叠时，若已运行行为 `priority <= 候选 priority`，直接拒绝
- `Mob::sortBehaviors()` 只按 priority 排序，同优先级顺序在 PHP 7.3 下不稳定

后果：

- 白天暴露在天空下的僵尸/骷髅如果先启动 FleeSun，就会占住 MOVE；同 priority 的 Attack/Shoot 无法启动。
- FleeSun 单次 timeout 约 200 tick，`onEnd()` 不清冷却，下一 tick 仍满足条件，可能立即重启。
- 表现就是“白天只知道躲阴影、不追玩家”，且是否复现取决于行为注册/排序顺序。

这是当前最值得先修的调度 bug。现有 `FleeSunTest` 只断言 priority=2，没有覆盖“与攻击冲突”。

### 5.2 同优先级冲突矩阵

| 行为 A | 行为 B | 冲突控制位 | 结果 |
|---|---|---|---|
| FleeSun (2) | AttackEnemy (2) | MOVE | 后启动者被拒绝 |
| FleeSun (2) | ShootPlayer (2) | MOVE/LOOK | 后启动者被拒绝 |
| TemptGoal (4) | FindFood (5) | MOVE/LOOK | Tempt 优先；Tempt 结束后 FindFood 接手，出现跟随距离/停顿突变 |
| Panic | Stroll | MOVE | Panic 应可抢占；需确认 priority 与 canInterrupt |

> Tempt 的 priority 是 4，FindFood 是 5；两者都会在 `shouldStart()` 里每 tick 扫描玩家，且 Tempt 结束后 FindFood 会立即接手。

### 5.3 当前行为选择语义

`currentBehavior` 取运行中 priority 最小者。`FloatGoal` priority 0、control 0，会参与“最小 priority”竞争，因此：

- 玩家在水里时，`getCurrentBehavior()` 可能返回 FloatGoal，而不是 Attack/Stroll。
- 插件如果用它判断“AI 正在做什么”，会得到错误答案。

这是语义漂移，不是移动 bug。应改为“真正控制 MOVE 的行为”，或给 `currentBehavior` 明确的兼容语义。

## 6. 移动与寻路

### 6.1 A* 的地形契约

`NodeEvaluator::isWalkable()` 当前只判断：

```php
if(!$this->isSolid($x, $y - 1, $z)) return false; // 脚下必须是固体
if($this->isSolid($x, $y, $z)) return false;      // 身体位置必须是空气
```

它没有检查：

- 实体宽度/长度/高度对应的碰撞盒；
- 方块的实际碰撞盒形状（栅栏、石墙、玻璃板、楼梯、半砖）；
- `stepHeight`；
- 悬崖/落差；
- 上方净空是否足够。

### 6.2 栅栏、石墙、玻璃板

- `Fence`/`FenceGate` 的 `isSolid()` 为 true，碰撞盒高 1.5 格。`pickGroundY()` 会把它当 1 格台阶，`needsStepJump()` 认为 `stepUp <= stepHeight=1.0`，不跳；`moveInDirection()` 写入水平 motion，`blocked` 仍为 false。生物顶在栅栏上，既不重算路径，也不触发卡住检测。
- `StoneWall::isSolid()` 返回 false，`NodeEvaluator` 会把石墙当空气，A* 可能生成穿墙路径；移动层同样不把它算作阻挡。
- 玻璃板、铁栏杆、部分楼梯/半砖也有同类问题。

### 6.3 2 格以上实心墙

`pickGroundY()` 返回 null 时，`moveInDirection()` 设置 `$blocked=true` 并返回，body 层循环在写入 motion 前就退出。实际效果是生物停在离墙约 `speed+0.5` 格处，`MoveControl` 每 10 tick 重算，形成“停一下/抖一下”，没有贴墙滑行。

### 6.4 降级状态没有卡住检查

`PathNavigate::checkStuck()` 只在 `PATH_FOLLOWING` 调用。A* 失败进入 FALLBACK 后，只判断距离 <0.8；如果 `moveInDirection()` 返回 true 但实际没有位移（例如顶栅栏），生物会永久顶墙，不会重算。

### 6.5 宽度盲区

`NodeEvaluator` 只检查中心列。铁傀儡宽度修正为 1.4 后，A* 仍会把它带进 1 格宽门洞，实体碰撞后卡住。同理，长度较大的生物在拐角处会被路径“切角”。

### 6.6 2 格落差会主动走下

`moveInDirection()` 对 `groundY - y < -1.1` 设置 `motionY=-0.15`，即 2 格落差会直接走下去。`docs/manual-verification.md` 5.16 要求“悬崖边不应直接走下去”，当前行为与文档不一致。最多 2 格，不会摔死，但观感/安全性不对。

### 6.7 跨世界导航

`PathNavigate` 构造时 `new NodeEvaluator($entity->getLevel())`，之后不随 `switchLevel()`/`teleport()` 更新。跨世界传送后 A* 仍查旧 Level，可能原地转圈或朝空气走。

## 7. 实体差异

### 7.1 尺寸

| 实体 | Zenith | InCore | 影响 |
|---|---|---|---|
| CaveSpider | `height` 未赋值（null） | 0.5 | 眼高 0.1，包围盒高度 0；视线/命中/碰撞全部异常 |
| IronGolem | width=0.3, height=2.8 | width=1.4, height=2.9 | 碰撞箱过窄，可穿 1 格缝隙；攻击距离按 1.6 算，正常应约 2.6 |
| Villager | height=0.8 | 1.8 | 只有半高碰撞箱，可钻 1 格缝隙 |
| Wolf | width=0.3 | 0.6 | 推挤/相机保护偏弱 |
| Zombie | height=1.95 | 1.8 | 轻微差异，优先度低 |
| Witch | height=1.95 | 1.8 | 轻微差异，优先度低 |

Cow `width=0.3`、Sheep/Pig 的部分尺寸与 InCore 相同，不要按原版模型误报。CaveSpider/IronGolem/Villager/Wolf 是明确与 InCore 不同且会造成功能问题的。

### 7.2 攻击目标表

| 实体 | Zenith | InCore | 后果 |
|---|---|---|---|
| Zombie / ZombieVillager / Husk | `[20]` | `[15,20,21]` | 不主动打村民/雪傀儡，村庄围攻基本不存在 |
| PigZombie | `[]` | 含铁傀儡/雪傀儡 | 只打玩家 |
| Spider | `[20]` | 含雪傀儡 | 不防守雪傀儡 |
| CaveSpider | `[]` | 含雪傀儡 | 只打玩家 |
| Silverfish | `[20]` | `[20,21]` | 不打雪傀儡 |
| Wolf | `[13]` | Skeleton/Rabbit/Sheep | 只打羊 |

编号按当前 NetworkId 表：15 村民、20 铁傀儡、21 雪傀儡、13 羊。

### 7.3 Enderman

`Enderman.php` 只注册 `PanicBehavior`、`StrollBehavior`、`LookAtPlayerBehavior`、`RandomLookAroundBehavior`。被玩家攻击后进入 Panic 逃跑，不会反击。

InCore 有：

- `attackEnemyBehavior`，被攻击后设置反击目标；
- `tryTeleportNearTarget()`，受击/遇水时传送；
- 遇水/雨伤害；
- `setTremble()` 等表现。

当前 Enderman 更像“会跑的被动生物”，与 InCore/原版差距很大。

### 7.4 Creeper

两个问题：

1. `Creeper.php:90` 的 `new Explosion(new Position(...), 5)` 没有第三个参数 `$this`。`Explosion` 只有在 `$what instanceof Entity` 时才发 `EntityExplodeEvent` / `EntityDamageByEntityEvent`，所以苦力怕爆炸丢失击杀归属，插件无法按苦力怕取消/统计。
2. `CreeperBehavior` 在距离 >2.6 或短暂失去视线时立即 `setSwelled(false)`，不像原版/InCore 在 7 格内继续倒计时；缺少打火石强制引爆、豹猫/猫驱散。

### 7.5 Ghast / Blaze

`FlyingAnimal::$gravity = 0`，只有 `!isMovementControlled()` 时才使用随机 `flyDirection`。`ShootPlayerBehavior` 占用 `CONTROL_MOVE`，于是：

- `MoveControl` 只写水平 motion；
- 重力为 0，不产生下落；
- 没有 `motionY` 垂直追击。

结果是 Ghast/Blaze 锁定玩家后高度基本固定在生成高度，不能上升/下降追击或后退。

另外 `pitch = -atan2(水平速度, motionY)` 在水平飞行（motionY=0）时得到 -90°，客户端会看到持续仰头/俯冲；motion 归零时 `atan2(0,0)=0`，yaw 还会突然朝北。

### 7.6 Slime

`SlimeBehavior` 只沿当前 yaw 直线弹跳，撞墙才 `yaw += 180`；没有随机转向或目标选择。跳跃力度 `0.45 * size`，size 4 时为 1.8，远高于 InCore 的 0.38/0.40/0.42。下一 tick 的 `setMotion($motion)` 还可能把 `motionY` 清 0，出现“跳起一 tick 后被截断”的弹道。

### 7.7 Blaze

`Blaze::initEntity()` 没有设置 `fireProof = true`，会被火/岩浆/火焰弹烧伤，与 InCore/原版相反。

### 7.8 僵尸/骷髅与阳光

当前只有 `FleeSunGoal`/`RestrictSunGoal`，没有“白天暴露在天空下着火/受伤”的逻辑。僵尸/骷髅不会燃烧，却会为了躲太阳放弃追击（叠加 §5.1）。这是半移植状态：要么补阳光伤害，要么删掉 FleeSun/RestrictSun，不能只保留“躲”的行为。

## 8. 近战、远程与装备

- `AttackEnemyBehavior` 固定使用 `getHurt()`，不读主手武器基础伤害、附魔伤害加成、击退强度。僵尸拿剑、猪人拿金剑时伤害不变。
- `ShootPlayerBehavior` 只设置 `PotionId=23`，不按距离/目标血量选择 17/25/23/34；骷髅弓的 Power/Punch/Flame 不生效。
- 女巫永远扔瞬间伤害药水，不会根据距离/血量切换缓慢、中毒、虚弱。
- Wolf 的 `getHurt()` 缺失时近战回退 3，InCore 是 4；僵尸攻击冷却 10–30 tick，InCore 30–40 tick。这些属于调参差异，不是崩溃级。

## 9. 繁殖、引诱与性能

### 9.1 重复注册

Sheep/Cow/Pig/Chicken 同时注册 `TemptGoal(296)` 与 `FindFoodBehavior(296)`。两者都在 `shouldStart()` 里每 tick 遍历 `getPlayers()` 并扫描手持物/背包：

- Tempt 半径 10、停 2 格；
- FindFood 半径 8、停 1.5 格。

Tempt 结束后 FindFood 立刻接手，表现为跟随距离/停顿突变。动物和玩家多时是 `O(动物数 × 玩家数)` 的 TPS 风险。

### 9.2 求爱

`InLoveBehavior` 只检查 `isInLove()`：

- 不检查 `isBaby()`，幼体也可能被喂食后求爱；
- 没有“求爱计时到期自动结束”，没有伴侣的动物会永久求爱并反复启动行为。

InCore 也缺完整计时，但当前实现仍应记录为缺陷。

## 10. 配置与可观测性

`Server` 定义了 `ai.cow/chicken/zombie/.../mobgenerate/pathfinding-*`，实际消费的只有：

- `Creeper` 的 `creeperexplode`；
- `PathNavigate` 的 `pathfinding-*`。

`ai.zombie`、`ai.cow`、`ai.mobgenerate` 等没有消费者；`gameplay.yml` 模板也没有这些键。管理员关闭它们不会生效。`pathfinding-*` 反过来只存在于旧配置/高级配置，模板里没有。

## 11. 测试覆盖

已有：

- `AStarNavigationTest`
- `MoveControlTest`
- `MobStepTest`
- `MobMovementTest`
- `FleeSunTest`
- `TemptGoalTest`
- `AttackEnemyRetaliationTest`
- `ShootEnemyBehaviorTest`
- `AntiXrayNeighborTest`（本轮反矿透修复新增，与 AI 无关）

缺口：

- 同优先级/同控制位调度矩阵，尤其是 FleeSun vs Attack/Shoot；
- `pickGroundY`/`moveInDirection` 对 Fence/FenceGate/StoneWall/Thin/Slab/Stair/2 格落差的契约；
- 实体尺寸/eyeHeight 回归；
- 飞行垂直 motion 与 pitch；
- Creeper 爆炸 source；
- 跨世界传送后的 navigator；
- Tempt/FindFood 每 tick 扫描的性能基线。

## 12. 优先修复顺序

### P0

1. 解决 FleeSun 与 Attack/Shoot 的 priority 2 冲突：让 FleeSun 明确低于攻击，或允许攻击打断 FleeSun，或把“躲太阳”从 MOVE 互斥中拆出。`onEnd()` 要设置冷却，避免立即重启。
2. 修 CaveSpider `height`，并给实体尺寸加离线回归测试。
3. Creeper 爆炸传入 `$this`，补 `EntityExplodeEvent`/击杀归属验证。
4. Ghast/Blaze 补垂直飞行目标，或禁止它们使用地面 `MoveControl`；修正 FlyingAnimal pitch。
5. Enderman 补“被攻击→反击 + 传送”，不要用 Panic 替代战斗。
6. Zombie 系补村民/雪傀儡目标，PigZombie/Spider/CaveSpider/Silverfish 同步。
7. 修 `NodeEvaluator`/`pickGroundY` 的碰撞分类：Fence/FenceGate/StoneWall/Thin 不能只用 `isSolid()`；`moveInDirection` 的墙分支要真正处理滑行/停下。
8. 修 IronGolem/Villager 尺寸；Wolf 宽度按需对齐。修正前先确认是否为了 0.14 客户端模型故意缩小。

### P1

9. Creeper 膨胀不要因短暂失去视线/超出 2.5 格立即清零；补打火石与猫驱散。
10. PathNavigate 在 `switchLevel`/teleport 后重建 evaluator，或按当前 Level 懒查询。
11. 消费或删除 `aiConfig` 的每生物开关；把 `pathfinding-*` 加入模板/文档。
12. 近战接武器/附魔；骷髅弓接 Power/Punch/Flame；女巫按距离/血量选药水。
13. Tempt/FindFood 节流/合并，删除重复注册。
14. Slime 改随机转向、合理跳跃力度，避免 `setMotion` 清空 `motionY`。
15. 补白天阳光伤害，或明确关闭 FleeSun/RestrictSun；Blaze `fireProof`。

### P2

16. 补击退后的 no-rotate 窗口；修正 `getCurrentBehavior()` 对 Float 的返回；过滤 2 格落差/上坡目标；求爱计时与幼体过滤；补齐目标表微差。

## 13. 需要上服验证

静态分析无法替代实际客户端/服务器行为，以下项需要上服确认：

1. FleeSun/Attack 冲突的实际复现率和 `usort` 顺序影响。
2. 栅栏/石墙/玻璃板通道是否稳定卡死，以及 `MoveControl` 重算节奏。
3. A* 拐角/贴墙滑行的视觉观感。
4. 飞行生物 pitch = -90° 的客户端表现，以及火球命中率。
5. SnowGolem/Skeleton 的弹道是否普遍打高/打低。
6. Creeper 爆炸在现有插件（经济/统计/保护）下的实际影响。
7. CaveSpider 0 高度碰撞是否能被打中、是否穿方块。
8. IronGolem/Villager/Wolf 尺寸修正后的碰撞手感；是否与 0.14 客户端模型绑定。
9. 跨世界传送后的寻路异常。
10. 100+ 动物/20+ 玩家下 Tempt/FindFood 的 TPS 影响。
11. `ai.zombie` 等配置键是“待实现”还是“已废弃”，需要维护者确认。

## 14. 附录：代码地图

- 调度与移动：`src/pocketmine/entity/Mob.php`
- 移动层：`src/pocketmine/entity/ai/control/MoveControl.php`
- 导航：`src/pocketmine/entity/ai/navigation/PathNavigate.php`、`NodeEvaluator.php`、`Path.php`
- 行为：`src/pocketmine/entity/ai/behavior/`
- 具体生物：`src/pocketmine/entity/*.php`
- InCore 参考：`docs/incore-II/pocketmine/entity/`、`docs/incore-II/pocketmine/entity/behavior/`
- 历史决策：`docs/mob-movement-incore.md`、`docs/ai-java-mcpe.md`
- 人工验证清单：`docs/manual-verification.md`
