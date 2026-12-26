<?php

/***
 *  _____                _  __   __
 * /__  /  ___   ____   (_)/ /_ / /_
 *   / /  / _ \ / __ \ / // __// __ \
 *  / /__/  __// / / // // /_ / / / /
 * /____/\___//_/ /_//_/ \__//_/ /_/
 *
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author Xiaoao
 * @link https://github.com/Xiaoao5297/Zenith
 *
 *
*/


namespace pocketmine\level\generator\gorigional\object;

use pocketmine\level\ChunkManager;
use pocketmine\level\format\FullChunk;

/**
 * 把核心 ChunkManager 适配为装饰器需要的 ObjectChunkManager。
 * 装饰期间反复访问邻近方块，这里缓存最近使用的区块以避免每次重新查找。
 */
class ChunkManagerAdapter implements ObjectChunkManager{
	/**
	 * 一次性装饰 adapter 通常只访问当前区块和 3×3 邻居，缓存最多 9 个
	 * 非空区块可减少区块间来回切换时重复的 ChunkManager::getChunk()。
	 * 持久化的 GeneratorWorld adapter 保持旧的单区块行为，并由
	 * clearChunkCache() 在每次生成任务前后显式释放。
	 */
	private const CHUNK_CACHE_LIMIT = 9;

	/** @var ChunkManager */
	private $manager;

	/** @var bool */
	private $neighborCache;

	/** @var int */
	private $lastCx = PHP_INT_MIN;
	/** @var int */
	private $lastCz = PHP_INT_MIN;
	/** @var FullChunk|null */
	private $lastChunk = null;

	/** @var FullChunk[] */
	private $chunkCache = [];
	/** @var string[] */
	private $chunkCacheKeys = [];

	public function __construct(ChunkManager $manager, $neighborCache = false){
		$this->manager = $manager;
		$this->neighborCache = (bool) $neighborCache;
	}

	/**
	 * 丢弃已缓存的区块引用。ChunkManager 的区块映射换了一轮
	 * （例如 worker cleanChunks()）时，持久 adapter 必须调用。
	 */
	public function clearChunkCache(){
		$this->lastCx = PHP_INT_MIN;
		$this->lastCz = PHP_INT_MIN;
		$this->lastChunk = null;
		$this->chunkCache = [];
		$this->chunkCacheKeys = [];
	}

	private function chunkAt($x, $z){
		$cx = (int) $x >> 4;
		$cz = (int) $z >> 4;
		if($cx === $this->lastCx && $cz === $this->lastCz){
			return $this->lastChunk;
		}

		if(!$this->neighborCache){
			$this->lastChunk = $this->manager->getChunk($cx, $cz);
			$this->lastCx = $cx;
			$this->lastCz = $cz;
			return $this->lastChunk;
		}

		$key = $cx . ":" . $cz;
		if(isset($this->chunkCache[$key])){
			$chunk = $this->chunkCache[$key];
		}else{
			$chunk = $this->manager->getChunk($cx, $cz);
			if($chunk !== null){
				if(count($this->chunkCache) >= self::CHUNK_CACHE_LIMIT){
					$oldest = array_shift($this->chunkCacheKeys);
					unset($this->chunkCache[$oldest]);
				}
				$this->chunkCache[$key] = $chunk;
				$this->chunkCacheKeys[] = $key;
			}
		}

		$this->lastCx = $cx;
		$this->lastCz = $cz;
		$this->lastChunk = $chunk;
		return $chunk;
	}

	public function getChunkAt($x, $z){
		return $this->chunkAt($x, $z);
	}

	public function getBlockId($x, $y, $z){
		if($y < 0 || $y >= 128){
			return 0;
		}
		$chunk = $this->chunkAt($x, $z);
		if($chunk === null){
			return 0;
		}
		return $chunk->getBlockId((int) $x & 15, $y, (int) $z & 15);
	}

	public function setBlock($x, $y, $z, $id, $meta){
		if($y < 0 || $y >= 128){
			return;
		}
		$chunk = $this->chunkAt($x, $z);
		if($chunk === null){
			return;
		}
		$chunk->setBlock((int) $x & 15, $y, (int) $z & 15, $id, $meta);
	}

	public function getSkyLight($x, $y, $z){
		if($y < 0 || $y >= 128){
			return 0;
		}
		$chunk = $this->chunkAt($x, $z);
		if($chunk === null){
			return 0;
		}
		return $chunk->getBlockSkyLight((int) $x & 15, $y, (int) $z & 15);
	}

	public function getBlockLight($x, $y, $z){
		if($y < 0 || $y >= 128){
			return 0;
		}
		$chunk = $this->chunkAt($x, $z);
		if($chunk === null){
			return 0;
		}
		return $chunk->getBlockLight((int) $x & 15, $y, (int) $z & 15);
	}

	public function getBiomeId($x, $z){
		$chunk = $this->chunkAt($x, $z);
		if($chunk === null){
			return 0;
		}
		return $chunk->getBiomeId((int) $x & 15, (int) $z & 15);
	}

	public function getHeight($x, $z){
		$chunk = $this->chunkAt($x, $z);
		if($chunk === null){
			return 0;
		}
		return $chunk->getHighestBlockAt((int) $x & 15, (int) $z & 15);
	}

	/**
	 * Java getTopSolidOrLiquidBlock：返回最高的非空气方块（水/岩浆也算），
	 * 供水下沙/黏土/砂砾斑块定位。
	 */
	public function getTopSolidOrLiquidBlock($x, $z){
		$chunk = $this->chunkAt($x, $z);
		if($chunk === null){
			return 0;
		}
		// Java 每次从实际列反扫。整列字节串一次取得，避免最多 128 次逐格
		// getBlockId 调用；每次重新取列，装饰期间的 setBlock 仍然可见。
		$column = $chunk->getBlockIdColumn((int) $x & 15, (int) $z & 15);
		if(is_string($column) && strlen($column) >= 128){
			// 128 字节是 0.14 的完整列；更高（如 256）也只取旧世界 y=0..127。
			for($y = 127; $y >= 0; $y--){
				if($column[$y] !== "\x00"){
					return $y;
				}
			}
			return 0;
		}

		// FullChunk 接口不保证短列的高位就是空气（自定义实现可能仍能
		// getBlockId 到非零方块），非字符串同理。非标准列退回旧的逐格查询。
		for($y = 127; $y >= 0; $y--){
			if($chunk->getBlockId((int) $x & 15, $y, (int) $z & 15) !== 0){
				return $y;
			}
		}
		return 0;
	}
}
