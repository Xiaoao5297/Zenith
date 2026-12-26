# 地形装饰跨区块截断修复

## Objective

修复树、水池等装饰物在区块边界被截断的问题。

## Root cause

`Level::populateChunk()` 只加载中心区块，随后 `PopulationTask` 通过 `getChunk(..., false)` 快照 3x3 邻居。未加载的邻居在快照中为 `null`，异步地形填充时 `SimpleChunkManager` 没有对应区块，装饰物跨越边界的写入被静默丢弃；任务完成时 `chunkLoaded` 守卫也不会写回这些邻居，最终形成区块接缝处的截断。

## Fix

在 `Level::populateChunk()` 构造 `PopulationTask` 前，先将中心区块周围 3x3 的邻居区块通过 `getChunk(..., true)` 载入内存（磁盘已有则读取真实数据，不存在则由提供者创建空区块）。随后 PopulationTask 快照包含全部 9 个区块，边界装饰写入可随现有身份/变更计数器守卫安全写回。邻居读取失败时沿用原有 `ChunkException` 处理：延迟中心区块读取、停止计时并抛出，不调度空快照任务。

## Verification

- `php73`/`php80`/`php81`/`php82` lint：`1597/1597 PHP files passed lint`
- `php73`/`php80`/`php81`/`php82` E_ALL 离线测试：`PASS (1480/1480 passed)`，无诊断
- `bash tools/php-smoke.sh php82`：`smoke: PASS (8.2.37)`
- 新增回归用例：
  - `AuditWorldTest::population_preloads_3x3_neighbors`
  - `AuditWorldTest::population_neighbor_failure_defers_center`

## Out of scope

- 未改变地形生成算法、随机种子或装饰分布。
- 未处理地图渲染客户端的视觉问题。
