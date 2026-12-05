# 夜班记录：提前起跳与末影人 3 格净空

> 日期：2026-12-05
> 分支：`feat/incore-port`
> 相关测试：`tests/EndermanClearanceTest.php`（8 项）、`tests/MobStepTest.php`、`tests/MobKnockbackTest.php`
> 上服验证：`docs/manual-verification.md` 5.18

## 1. 现象

1. 生物跳上一格方块时会**先卡进方块，再升上去**，看起来像“穿模后被顶出来”。
2. 末影人客户端模型有近 3 格高，但它能走进只有 2 格净空的隧道，模型上半身穿过天花板。

## 2. 根因一：台阶抬升期间的视觉下陷

`Entity::move()` 的台阶逻辑抬升成功时：

```php
$this->ySize += 0.5;
$this->y = $this->boundingBox->minY - $this->ySize;   // y 比脚底低半格
```

`ySize` 之后随每次真实移动 `*= 0.4` 衰减，所以模型会在 3–4 tick 内从“低半格”平滑回到脚底。
这段动画本来是给玩家上台阶用的，但生物也吃到了：服务端坐标在这几 tick 内确实低于脚底，
客户端按坐标绘制，就表现为**先陷进方块再被顶出来**。

此外 `Mob::$stepHeight = 1.0`，1 格台阶不满足 `needsStepJump()`，生物必须先贴到台阶侧面、
由 `move()` 碰撞逻辑抬升，才触发上面那段下陷动画。

### 修复

1. **提前起跳**：`Mob::EARLY_STEP_JUMP = 0.5`。
   `moveInDirection()` 在探测列前方是**整格台阶**（碰撞盒顶面 ≥ 0.9）且高度差在 `stepHeight` 内时，
   在身体还没贴上台阶前就设置 `motionY = max(motionY, 0.5)`。
   0.42 在当前离散重力下峰值约 0.9 格，从半格远起跳不一定赶得上；0.5 峰值约 1.3 格，
   3–8 tick 内可稳定越过 1 格台阶。
   半砖/楼梯等部分方块（顶面 < 0.9）不触发，避免平地踩半砖也起跳。
2. **生物不再应用视觉偏移**：`Entity::getVisualYSize()` 只对玩家返回 `$ySize`，
   生物返回 0。4 处 `y = boundingBox->minY - $ySize` 全部改为 `- getVisualYSize()`。
   `ySize` 仍保留，用于 `$ySize < 0.05` 的抬升节流（防止一 tick 连爬多格），但不再影响生物坐标。

结果：生物在台阶前起跳、空中前进、落到台阶顶面，全程 `y == boundingBox->minY`，不会下陷。

## 3. 根因二：末影人按 2 层做净空检测

- `Mob::moveInDirection()` 用 `ceil($this->height)` 检查头顶空间；末影人服务端 `height = 1.8` → 2 层。
- `PathNavigate` 把 `$entity->height` 传给 `NodeEvaluator::isWalkable()`，同样按 2 层计算。
- 但客户端末影人模型是 `Entity::setSize(this, 0.6, 2.9)`（2.9 格高）。2 格净空时模型直接穿过天花板。

### 修复：`getBodyLayers()`

- `Mob::getBodyLayers()` 默认 `max(1, ceil($this->height))`（普通生物 2 层）。
- `Enderman::getBodyLayers()` 返回 **3**（脚底 + 两格头顶空间）。
- `Mob::moveInDirection()` 与 `PathNavigate::getBodyLayers()` 都改用它；
  `NodeEvaluator::isWalkable()` 参数从 `$entityHeight` 改名为 `$bodyLayers`，按 `ceil` 后的层数逐格检查头顶。
- `PathNavigate` 的辅助方法对非 `Mob` 实体回退到 `ceil($entity->height)`（测试里用 `stdClass` 桩）。

效果：末影人会绕开 2 格高的隧道，3 格净空可以正常通过；其它生物行为不变。

## 4. 测试

- `tests/MobStepTest.php`：台阶场景断言改为
  `step_climb_jumps_early`（起跳点 < 2.0）、`step_climb_jumps_reasonably`（1–2 次）、
  `step_climb_never_sinks`（`maxSink < 0.01`）、`step_climb_never_reverses`、高度上限 65.35；
  平地仍 0 跳。
  （`MobStepTestLevel::getBlock()` 必须传 `Position`，否则方块碰撞盒退化成局部坐标，早期起跳判定失效。）
- `tests/MobKnockbackTest.php`：台阶段改为检测“最终站上台阶顶面且全程不下陷”。
- `tests/PathFollowingSmoothnessTest.php`：`step_jumps_early`、高度上限 65.35。
- `tests/EndermanClearanceTest.php`（新增 8 项）：
  末影人 3 层 / 普通生物 2 层；`NodeEvaluator` 对 2 格净空在 2 层时放行、3 层时拒绝；
  `moveInDirection()` 在 2 格隧道里对 3 层生物返回 false、对 2 层生物返回 true；
  `PathNavigate` 与 `Mob` 源码确实调用 `getBodyLayers()`。

全量：`php73 tests/run-tests.php` → **1028/1028 passed**。

## 5. 上服验证要点（5.18）

1. 引生物走向 1 格台阶：应在台阶前起跳，不应先陷进方块。
2. 台阶抬升过程中观察模型：`y` 始终贴合脚底，不应出现半格下沉。
3. 半砖/楼梯：直接踩上去，不应起跳。
4. 平地漫游：不应周期性起跳。
5. 让末影人走进 2 格高的隧道：应绕行或停下，不应穿过天花板。
6. 3 格高的走廊：末影人应能正常通过。

## 6. 已知限制

- 早期起跳用固定 0.5 的竖直速度，未按台阶高度缩放（半砖不会触发）。
- `getBodyLayers()` 是硬编码层数：末影人 3 层；其它模型高于碰撞箱的生物（如未来的大型怪）需要各自覆写。
- 该修复不改变碰撞箱，只影响移动/寻路的净空判定与起跳时机。
