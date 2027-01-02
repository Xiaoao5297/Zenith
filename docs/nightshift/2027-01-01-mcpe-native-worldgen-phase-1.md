# MCPE Native World Generation - Phase 1

## Objective

Establish a buildable, isolated C++17 project and an explicit chunk/request boundary for a future native MCPE 0.14.x terrain generator. This phase is groundwork only: it does not claim to generate terrain or reproduce vanilla output.

## Acceptance Criteria

- [x] `native/mcpe-worldgen` configures and builds with CMake/Ninja and the installed C++ compiler.
- [x] A standalone CTest smoke test verifies request handling and the documented 16x128x16 buffer indexing/capacity invariants.
- [x] The native project has no dependency on PHP, Android, graphics, audio, or copied decompiled implementation files.
- [x] This document records the decompilation dependency findings, the direct-compile failure, scope, and exact verification evidence.
- [x] No Zenith PHP source files were in scope or edited by this phase; current tracked PHP/test diff is empty.
- [ ] Preservation of the four tracked modifications seen in the first status output cannot be confirmed because they later appeared clean without an attributable command; see Blockers.

## Current State and Constraints

- Zenith is a PHP 7.3-8.3 project. `AGENTS.md` says not to modify upstream reference trees and requires preserving existing dirty work. No PHP source changes are in scope.
- The active worktree is `/home/xiaoao/work/github/Zenith`, branch `fix/issue-15-legacy-protocol`. The initial status showed user changes in `Player.php`, `Server.php`, `DataPacket.php`, docs, tests, and other untracked files. At acceptance time, tracked files are clean and those untracked paths remain; work is restricted to this plan and the new `native/mcpe-worldgen/` directory.
- The supplied decompilation is `/home/xiaoao/下载/libminecraftpe_decompiled_full`: `INDEX.md` reports 1,426 `.cpp` files, 223 under `world/`; the tree has 758,017 C++ source lines and only one `.h` file, `ghidra_structs.h`.
- Relevant recovered files include `world/RandomLevelSource.cpp`, `BiomeSource.cpp`, `Layer.cpp`, `PerlinNoise.cpp`, `PerlinSimplexNoise.cpp`, `ImprovedNoise.cpp`, `SimplexNoise.cpp`, `Biome.cpp`, `LevelChunk.cpp`, and `ChunkSource.cpp`.
- `RandomLevelSource.cpp` exposes the high-level path `loadChunk -> fillBiomeData -> prepareHeights -> buildSurfaces -> optional features -> recalcHeightmap`. `prepareHeights` visibly interpolates a 5x17x5 density field into a 16x128x16 chunk; `loadChunk` contains chunk-coordinate seed initialization. These are dependency-map evidence, not yet a portable implementation.
- Initial logical dependency map from the recovered call sites:
  - **Orchestration:** `RandomLevelSource::loadChunk`, `prepareHeights`, `getHeights`, and `buildSurfaces`; chunk coordinates and generator settings enter here.
  - **Biome inputs:** `BiomeSource::fillBiomeData` queries the final 16x16 biome layer, while `fillRawBiomeData` queries a 10x10 biome area for density shaping. `Biome::getBiome` resolves layer IDs; virtual biome surface generation is called per local column.
  - **Random/noise:** the constructor consumes one seeded `Random` stream to initialize Perlin octave objects in order `16, 16, 8, simplex 4, 10, 16, 8`. `loadChunk` initializes another MT-style state from chunk coordinates using observed multipliers `0x14609048` and `0x7ebe2d5`. `getHeights` samples the depth field at 5x5 and three density fields at 5x17x5; observed scales include 200, 8.55515, 4.277575, 684.412, and 855.515. These must be transcribed and tested, not guessed from the Java generator.
  - **Chunk/block boundary:** `LevelChunk` provides biome/block writes, raw blocks, min position, heightmap recomputation, generator state, and dirty state. Block IDs are obtained from MCPE's global `Block` registry (including stone and still water in density interpolation).
  - **Optional post-processing:** `LargeFeature`/structure features apply after terrain and surfaces; full `loadChunk` also includes per-thread state. These can be deferred only if the first comparison target is explicitly base terrain without structures/population.
  - **Unresolved closure:** there are no original headers, and many decompiled bodies refer to class layouts, virtual-table offsets, globals, helpers, libc++ internals, and ARM ABI routines. The exact compilable `.cpp` dependency closure cannot be derived merely by selecting filenames; it needs manually reconstructed portable types/interfaces and symbol-by-symbol dependency work.
- Direct syntax check `c++ -std=c++17 -fsyntax-only /home/xiaoao/下载/libminecraftpe_decompiled_full/world/RandomLevelSource.cpp` fails immediately: missing declarations/types such as `LevelChunk`, `RandomLevelSource`, and `ThreadData`, plus decompiler-specific calling-convention syntax. Original headers and a build system are absent. The decompiled source is therefore analysis input, not a compilable source tree.
- Toolchain available: GCC C++ 14.2.0, CMake 3.31.6, Ninja 1.12.1.
- The user confirms MCPE 0.14.x terrain generation is the target-compatible family. Exact vanilla differential fixtures/oracle have not yet been added to this phase.

## Task List and File-Level Scope

- [x] Main agent: retain this phase record, then add acceptance command output and handoff summary here. No other existing files are in scope.
- [x] `impl` slice: create `native/mcpe-worldgen/CMakeLists.txt`, the public native request/chunk contract, minimal implementation for validation/layout helpers, and an isolated CTest smoke test. Do not copy decompiled code or integrate with Zenith PHP.

## Parallel Slices

- Native scaffold slice owns only `native/mcpe-worldgen/**`.
- Main agent owns only this plan document. No two slices share files.

## Verification Plan

Run from the Zenith repository root:

```sh
cmake -S native/mcpe-worldgen -B /tmp/mcpe-worldgen-phase1-build -G Ninja
cmake --build /tmp/mcpe-worldgen-phase1-build
ctest --test-dir /tmp/mcpe-worldgen-phase1-build --output-on-failure
git status --short
```

Expected: configure/build succeed, CTest reports all phase-one tests passed, and Git status shows only the new plan/scaffold paths plus the existing unrelated untracked paths. Review focus: no accidental PHP or user-file edits, no claim that the scaffold is already an MCPE generator, and no unverified assumption about MCPE raw chunk packing beyond the explicitly documented prototype transport contract.

## Out of Scope

- Implementing terrain, biome layers, RNG/noise, surfaces, caves, ores, or structures.
- Compiling the Ghidra output as-is, reconstructing missing original headers, or loading the Android `.so`.
- PHP FFI/extension, helper-process IPC, Zenith generator registration, world storage, or existing-world migration.
- Claims of speedup or vanilla-equivalent output before a real generation backend and differential oracle exist.

## Blockers

- At the first worktree inspection, four tracked files appeared modified: `docs/nightshift/2026-12-31-issue15-legacy-protocol.md`, `src/pocketmine/Player.php`, `src/pocketmine/Server.php`, and `src/pocketmine/network/protocol/DataPacket.php`. Later status output showed these paths clean, without any agent edit or revert command affecting them. The cause is unknown, so preservation of those initial changes cannot be certified. They are currently clean according to `git status --short --branch`.
- Recovering the original algorithm as portable C++ remains a later implementation challenge because the decompilation lacks original headers and contains decompiler artifacts; this does not block the scaffold.

## Acceptance

1. **CMake configure:** PASS. `cmake -S native/mcpe-worldgen -B /tmp/mcpe-worldgen-phase1-independent -G Ninja` identified GNU C++ 14.2.0 and completed with `-- Configuring done` and `-- Generating done`.
2. **Build:** PASS. `cmake --build /tmp/mcpe-worldgen-phase1-independent` completed all four steps: compile library, link static library, compile smoke test, link executable.
3. **CTest:** PASS. `ctest --test-dir /tmp/mcpe-worldgen-phase1-independent --output-on-failure` reported `1/1` passed and `100% tests passed, 0 tests failed`. The test covers request validation, capacity, axis strides, final index, and all six bounds.
4. **Isolation/scope:** PASS by file inspection. CMake declares only CXX, a local library, and one CTest executable. `rg -n 'php|android|EGL|OpenGL|OpenAL|FMOD|RandomLevelSource|BiomeSource' native/mcpe-worldgen` returned no matches. No decompiled implementation was copied. The block-array order is a prototype API choice and is not verified as MCPE's native storage order.
5. **Whitespace:** PASS. `git diff --check -- docs/nightshift/2027-01-01-mcpe-native-worldgen-phase-1.md native/mcpe-worldgen` exited 0 with no output.
6. **PHP lint:** PASS. `bash tools/lint-core.sh php` reported `1606/1606 PHP files passed lint`.
7. **PHP suite:** BLOCKED by environment. `php tests/run-tests.php` ran the visible tests, then exited 1 at `[CRITICAL] Unable to find the pthreads extension. Install pthreads or pmmpthread.` No PHP changes were made by this phase; the missing extension prevents claiming a full suite pass.
8. **Tracked PHP/test diff:** PASS. `git diff --exit-code -- src/pocketmine tests` exited 0 with no output.
9. **Worktree:** PARTIAL/UNVERIFIABLE. Current status shows only untracked paths, including this document and `native/`; no tracked changes. Initial modified files and their unexplained transition are listed under Blockers. No unrelated untracked file was in scope or edited by this phase.

## Summary

Phase 1 established an isolated C++17 CMake scaffold with request validation and a tested 16x128x16 prototype buffer contract. Clean configure/build/CTest and PHP lint passed. The broader PHP suite reached its runtime prerequisite check and stopped because pthreads/pmmpthread is unavailable. This is not a terrain generator and makes no speed or vanilla-equivalence claim. The linear buffer layout must be reconciled with the actual MCPE/Zenith chunk representation before integration. The unexplained tracked-file status transition remains a workspace-integrity blocker for certifying preservation of the initial modifications.
