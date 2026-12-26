<?php

namespace pocketmine\level\format\mcregion;

use pocketmine\level\format\FullChunk;
use pocketmine\level\format\LevelProvider;
use pocketmine\nbt\NBT;
use pocketmine\utils\Binary;
use pocketmine\utils\ChunkException;
use pocketmine\utils\MainLogger;

class RegionLoader{
	const VERSION = 1;
	const COMPRESSION_GZIP = 1;
	const COMPRESSION_ZLIB = 2;
	const MAX_SECTOR_LENGTH = 255 << 12; //8-bit sector count in the location table
	protected const FILE_EXTENSION = "mcr";
	public static $COMPRESSION_LEVEL = 7;

	protected $x;
	protected $z;
	protected $filePath;
	protected $filePointer;
	protected $lastSector;
	/** @var LevelProvider */
	protected $levelProvider;
	protected $locationTable = [];

	public $lastUsed;
	protected $closed = false;
	private $locationTableDirty = false;
	private $unreadableChunks = [];

	public function __construct(LevelProvider $level, $regionX, $regionZ){
		$this->x = $regionX;
		$this->z = $regionZ;
		$this->levelProvider = $level;
		$this->filePath = $this->levelProvider->getPath() . "region/r.$regionX.$regionZ." . static::FILE_EXTENSION;
		$this->filePointer = @fopen($this->filePath, "r+b");
		$created = false;
		if($this->filePointer === false){
			// Only initialize a file that this attempt exclusively created.
			$this->filePointer = @fopen($this->filePath, "x+b");
			$created = $this->filePointer !== false;
		}
		if($this->filePointer === false){
			throw new ChunkException("Could not open region " . $this->filePath);
		}
		try{
			stream_set_read_buffer($this->filePointer, 1024 * 16);
			stream_set_write_buffer($this->filePointer, 1024 * 16);
			if($created){
				$this->createBlank();
			}else{
				$this->loadLocationTable();
			}
		}catch(\Throwable $e){
			fclose($this->filePointer);
			$this->closed = true;
			throw $e;
		}

		$this->lastUsed = time();
	}

	public function __destruct(){
		if(!$this->closed and is_resource($this->filePointer)){
			try{
				$this->close();
			}catch(\Throwable $e){
				$logger = class_exists(MainLogger::class, false) ? MainLogger::getLogger() : null;
				if($logger !== null){
					$logger->error($e->getMessage());
				}else{
					error_log($e->getMessage());
				}
			}
		}
	}

	protected function isChunkGenerated($index){
		return isset($this->locationTable[$index]) && $this->locationTable[$index][1] !== 0;
	}

	public function readChunk($x, $z){
		$index = self::getChunkOffset($x, $z);
		$this->lastUsed = time();

		if(!$this->isChunkGenerated($index)){
			return null;
		}

		try{
			$chunk = $this->unserializeChunk($this->readChunkData($index));
			if(!($chunk instanceof FullChunk)){
				throw new ChunkException("Invalid or oversized chunk NBT at index $index in " . $this->filePath);
			}
			return $chunk;
		}catch(\Throwable $e){
			$this->unreadableChunks[$index] = true;
			throw $e;
		}
	}

	private function readChunkData(int $index) : string{
		[$sector, $sectors] = $this->locationTable[$index];
		if(fseek($this->filePointer, $sector << 12) !== 0){
			throw new ChunkException("Could not seek to chunk $index in " . $this->filePath);
		}
		$header = fread($this->filePointer, 5);
		if($header === false or strlen($header) !== 5){
			throw new ChunkException("Truncated chunk header at index $index in " . $this->filePath);
		}
		$length = Binary::readInt(substr($header, 0, 4));
		$compression = ord($header[4]);
		if($length < 2 or $length > ($sectors << 12) - 4 or ($compression !== self::COMPRESSION_ZLIB and $compression !== self::COMPRESSION_GZIP)){
			throw new ChunkException("Invalid chunk header at index $index in " . $this->filePath);
		}
		$data = stream_get_contents($this->filePointer, $length - 1);
		if($data === false or strlen($data) !== $length - 1){
			throw new ChunkException("Truncated chunk data at index $index in " . $this->filePath);
		}
		return $data;
	}

	protected function unserializeChunk($data){
		return Chunk::fromBinary($data, $this->levelProvider);
	}

	public function chunkExists($x, $z){
		return $this->isChunkGenerated(self::getChunkOffset($x, $z));
	}

	protected function saveChunk($x, $z, $chunkData){
		if(!is_string($chunkData) or $chunkData === ""){
			throw new ChunkException("Could not encode chunk in " . $this->filePath);
		}
		$length = strlen($chunkData) + 1;
		if($length + 4 > self::MAX_SECTOR_LENGTH){
			throw new ChunkException("Chunk is too big! ".($length + 4)." > ".self::MAX_SECTOR_LENGTH);
		}
		$sectors = (int) ceil(($length + 4) / 4096);
		$index = self::getChunkOffset($x, $z);
		if($index < 0){
			throw new ChunkException("Chunk is outside region " . $this->filePath);
		}
		if(isset($this->unreadableChunks[$index])){
			throw new ChunkException("Refusing to overwrite unreadable chunk $index in " . $this->filePath);
		}
		$start = $this->locationTable[$index][0];
		if($this->locationTable[$index][1] < $sectors){
			$start = $this->lastSector + 1;
			if($start > 0xffffff){
				throw new ChunkException("Region sector offset exceeds format limit in " . $this->filePath);
			}
			$this->lastSector += $sectors; //The GC will clean this shift "later"
		}
		if(fseek($this->filePointer, $start << 12) !== 0 or
			fwrite($this->filePointer, str_pad(Binary::writeInt($length) . chr(self::COMPRESSION_ZLIB) . $chunkData, $sectors << 12, "\x00", STR_PAD_RIGHT)) !== ($sectors << 12) or
			!fflush($this->filePointer)){
			throw new ChunkException("Could not write chunk $index in " . $this->filePath);
		}

		$this->locationTable[$index] = [$start, $sectors, time()];
		$this->writeLocationIndex($index);
	}

	public function removeChunk($x, $z){
		$index = self::getChunkOffset($x, $z);
		if($index < 0 or isset($this->unreadableChunks[$index])){
			return;
		}
		$this->locationTable[$index][0] = 0;
		$this->locationTable[$index][1] = 0;
		$this->locationTableDirty = true;
	}

	public function writeChunk(FullChunk $chunk){
		$this->lastUsed = time();
		$chunkData = $chunk->toBinary();
		$this->saveChunk($chunk->getX() - ($this->getX() * 32), $chunk->getZ() - ($this->getZ() * 32), $chunkData);
	}

	protected static function getChunkOffset($x, $z){
		return $x >= 0 && $x < 32 && $z >= 0 && $z < 32 ? $x + ($z << 5) : -1;
	}

	public function close(){
		if(!$this->closed){
			try{
				if($this->locationTableDirty){
					$this->writeLocationTable();
				}
			}finally{
				fclose($this->filePointer);
				$this->closed = true;
			}
		}
		$this->levelProvider = null;
	}

	public function doSlowCleanUp(){
		// Validate all chunks before changing any bytes. Never discard an unreadable entry.
		for($i = 0; $i < 1024; ++$i){
			if($this->isChunkGenerated($i)){
				$this->readChunk($i & 31, $i >> 5);
			}
		}
		for($i = 0; $i < 1024; ++$i){
			if($this->locationTable[$i][0] === 0 or $this->locationTable[$i][1] === 0){
				continue;
			}
			$chunk = NBT::decodeCompressed($this->readChunkData($i), NBT::MAX_CHUNK_NBT_BYTES);
			$this->saveChunk($i & 31, $i >> 5, zlib_encode($chunk, ZLIB_ENCODING_DEFLATE, 9));
		}
		$this->writeLocationTable();
		$n = $this->cleanGarbage();
		$this->writeLocationTable();

		return $n;
	}

	private function cleanGarbage(){
		$sectors = [];
		foreach($this->locationTable as $index => $data){ //Calculate file usage
			if($data[0] === 0 or $data[1] === 0){
				$this->locationTable[$index] = [0, 0, 0];
				continue;
			}
			for($i = 0; $i < $data[1]; ++$i){
				$sectors[$data[0] + $i] = $index;
			}
		}

		if(count($sectors) === ($this->lastSector - 1)){ //No collection needed
			return 0;
		}

		ksort($sectors);
		$shift = 0;
		$lastSector = 1; //First chunk - 1

		fseek($this->filePointer, 8192);
		$sector = 1;
		foreach($sectors as $sector => $index){
			if(($sector - $lastSector) > 1){
				$shift += $sector - $lastSector - 1;
			}
			if($shift > 0){
				fseek($this->filePointer, $sector << 12);
				$old = fread($this->filePointer, 4096);
				fseek($this->filePointer, ($sector - $shift) << 12);
				fwrite($this->filePointer, $old, 4096);
			}
			if($this->locationTable[$index][0] === $sector){
				$this->locationTable[$index][0] -= $shift;
			}
			$lastSector = $sector;
		}
		$this->lastSector = $sector - $shift;
		if(!ftruncate($this->filePointer, ($this->lastSector + 1) << 12)){
			throw new ChunkException("Could not truncate compacted region " . $this->filePath);
		}
		return $shift;
	}

	protected function loadLocationTable(){
		$stat = fstat($this->filePointer);
		$header = fread($this->filePointer, 8192);
		if($stat === false or $header === false or strlen($header) !== 8192){
			throw new ChunkException("Incomplete region header in " . $this->filePath);
		}
		$sectorCount = intdiv($stat["size"], 4096);
		$this->lastSector = 1;
		$used = [];
		$data = unpack("N*", $header);
		for($i = 0; $i < 1024; ++$i){
			$index = $data[$i + 1];
			$start = $index >> 8;
			$count = $index & 0xff;
			$this->locationTable[$i] = [$start, $count, $data[1024 + $i + 1]];
			if($index === 0){
				continue;
			}
			$end = $start + $count;
			if($start < 2 or $count === 0 or $end > $sectorCount){
				throw new ChunkException("Out-of-bounds region entry $i in " . $this->filePath);
			}
			for($sector = $start; $sector < $end; ++$sector){
				if(isset($used[$sector])){
					throw new ChunkException("Overlapping region entry $i in " . $this->filePath);
				}
				$used[$sector] = true;
			}
			$this->lastSector = max($this->lastSector, $end - 1);
		}
	}

	private function writeLocationTable(){
		$write = [];

		for($i = 0; $i < 1024; ++$i){
			$write[] = (($this->locationTable[$i][0] << 8) | $this->locationTable[$i][1]);
		}
		for($i = 0; $i < 1024; ++$i){
			$write[] = $this->locationTable[$i][2];
		}
		if(fseek($this->filePointer, 0) !== 0 or fwrite($this->filePointer, pack("N*", ...$write)) !== 8192 or !fflush($this->filePointer)){
			throw new ChunkException("Could not write region header in " . $this->filePath);
		}
	}

	protected function writeLocationIndex($index){
		if(fseek($this->filePointer, $index << 2) !== 0 or
			fwrite($this->filePointer, Binary::writeInt(($this->locationTable[$index][0] << 8) | $this->locationTable[$index][1])) !== 4 or
			fseek($this->filePointer, 4096 + ($index << 2)) !== 0 or
			fwrite($this->filePointer, Binary::writeInt($this->locationTable[$index][2])) !== 4 or !fflush($this->filePointer)){
			throw new ChunkException("Could not write region entry $index in " . $this->filePath);
		}
	}

	protected function createBlank(){
		fseek($this->filePointer, 0);
		ftruncate($this->filePointer, 0);
		$this->lastSector = 1;
		$table = "";
		for($i = 0; $i < 1024; ++$i){
			$this->locationTable[$i] = [0, 0];
			$table .= Binary::writeInt(0);
		}

		$time = time();
		for($i = 0; $i < 1024; ++$i){
			$this->locationTable[$i][2] = $time;
			$table .= Binary::writeInt($time);
		}

		if(fwrite($this->filePointer, $table) !== 8192 or !fflush($this->filePointer)){
			throw new ChunkException("Could not initialize region header in " . $this->filePath);
		}
	}

	public function getX(){
		return $this->x;
	}

	public function getZ(){
		return $this->z;
	}

}
