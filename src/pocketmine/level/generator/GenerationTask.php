<?php

namespace pocketmine\level\generator;


use pocketmine\event\level\GeneratorTimingEvent;
use pocketmine\level\format\FullChunk;

use pocketmine\level\Level;
use pocketmine\level\SimpleChunkManager;
use pocketmine\scheduler\AsyncTask;
use pocketmine\Server;


class GenerationTask extends AsyncTask{

	public $state;
	public $levelId;
	public $chunk;
	public $chunkClass;

	/** @var int */
	public $chunkX;
	/** @var int */
	public $chunkZ;
	/** @var string|null */
	public $errorMessage = null;

	/** @var string 世界名，用于主线程事件 */
	public $levelName = "";
	/** @var bool 是否在 worker 中采集阶段数据 */
	public $timingEnabled = false;

	public function __construct(Level $level, FullChunk $chunk){
		$this->state = true;
		$this->levelId = $level->getId();
		$this->chunk = $chunk->toFastBinary();
		$this->chunkClass = get_class($chunk);
		$this->chunkX = $chunk->getX();
		$this->chunkZ = $chunk->getZ();
		$this->levelName = $level->getName();
		$this->timingEnabled = (bool) $level->getServer()->getProperty("debug.generator-timing", false);
	}

	public function onRun(){
		try{
			$this->runGeneration();
		}catch(\Throwable $e){
			$this->state = false;
			$this->errorMessage = "GenerationTask failed for chunk ({$this->chunkX}, {$this->chunkZ}): " . $e->getMessage();
		}
	}

	private function runGeneration(){
		/** @var SimpleChunkManager $manager */
		$manager = $this->getFromThreadStore("generation.level{$this->levelId}.manager");
		/** @var Generator $generator */
		$generator = $this->getFromThreadStore("generation.level{$this->levelId}.generator");
		if($manager === null or $generator === null){
			$this->state = false;
			return;
		}

		if($this->timingEnabled && method_exists($generator, "takeTimingRecords")){
			// 丢弃上一个任务可能遗留的记录，保证本次结果只包含本任务阶段。
			$generator->takeTimingRecords();
		}

		/** @var FullChunk $chunk */
		$chunk = $this->chunkClass;
		$chunk = $chunk::fromFastBinary($this->chunk);
		if($chunk === null){
			//TODO error
			return;
		}

		$manager->setChunk($chunk->getX(), $chunk->getZ(), $chunk);

		$generator->generateChunk($chunk->getX(), $chunk->getZ());

		$chunk = $manager->getChunk($chunk->getX(), $chunk->getZ());
		$chunk->setGenerated();
		$this->chunk = $chunk->toFastBinary();

		$manager->setChunk($chunk->getX(), $chunk->getZ(), null);

		if($this->timingEnabled && method_exists($generator, "takeTimingRecords")){
			$records = $generator->takeTimingRecords();
			if(count($records) > 0){
				$this->setResult($records);
			}
		}
	}

	public function onCompletion(Server $server){
		$level = $server->getLevel($this->levelId);
		if($level !== null){
			if($this->state === false){
				if($this->errorMessage !== null){
					$level->getServer()->getLogger()->error($this->errorMessage);
				}
				$level->cancelChunkGeneration($this->chunkX, $this->chunkZ);
				$level->registerGenerator();
				return;
			}
			/** @var FullChunk $chunk */
			$chunk = $this->chunkClass;
			$chunk = $chunk::fromFastBinary($this->chunk, $level->getProvider());
			if($chunk === null){
				$level->cancelChunkGeneration($this->chunkX, $this->chunkZ);
				return;
			}
			$level->generateChunkCallback($chunk->getX(), $chunk->getZ(), $chunk);
			$this->dispatchTimingEvent($server);
		}
	}

	private function dispatchTimingEvent(Server $server){
		if(!$this->timingEnabled || !$this->hasResult()){
			return;
		}
		$stages = $this->getResult();
		if(!is_array($stages) || count($stages) === 0){
			return;
		}
		$server->getPluginManager()->callEvent(new GeneratorTimingEvent("generation", $this->levelName, $this->chunkX, $this->chunkZ, $stages));
	}
}
