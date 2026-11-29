<?php

namespace pocketmine\network\protocol\v14;

/**
 * Per-player finite world window for Minecraft: PE 0.8.x clients.
 *
 * 0.8 predates infinite terrain: the client only ever renders chunk coordinates
 * 0..(size-1) of a fixed size x size world (16x16 chunks = 256x256 blocks with
 * the default "Old" world type). InCore on the other hand runs a genuinely
 * infinite world, so instead of dumping the player into a 256x256 box the server
 * keeps a MOVING window over the real world:
 *
 *   real chunk (X, Z)  ->  client chunk (X - baseX, Z - baseZ)
 *   real block (x, z)  ->  client block (x - baseX * 16, z - baseZ * 16)
 *
 * The window is re-anchored (baseX/baseZ jump, terrain is reloaded) as soon as
 * the player gets close enough to an edge that they could see past it. To the
 * player this looks exactly like walking into freshly generated terrain: they
 * hit the edge of what is loaded, the next slice of chunks streams in, and the
 * journey continues forever.
 *
 * Every other protocol version renders the infinite world natively and never
 * touches this class - Player only creates a window for protocol 0.8.x clients.
 */
final class WorldWindow080{

	/** @var int chunks per side of the window as seen by the client */
	private $size;

	/** @var int how close to the edge (in chunks) a re-anchor is triggered */
	private $margin;

	/** @var int real chunk coordinate shown to the client as chunk 0 */
	private $baseX = 0;

	/** @var int real chunk coordinate shown to the client as chunk 0 */
	private $baseZ = 0;

	public function __construct(int $size = Info::WORLD_WINDOW_SIZE, int $margin = 3){
		$this->size = max(4, $size);
		$this->margin = max(1, min($margin, (int) floor($this->size / 2) - 1));
	}

	public function getSize() : int{
		return $this->size;
	}

	public function getMargin() : int{
		return $this->margin;
	}

	public function getBaseX() : int{
		return $this->baseX;
	}

	public function getBaseZ() : int{
		return $this->baseZ;
	}

	public function getBlockOffsetX() : int{
		return $this->baseX << 4;
	}

	public function getBlockOffsetZ() : int{
		return $this->baseZ << 4;
	}

	/**
	 * Largest real coordinate the window can still show (exclusive).
	 */
	public function getMaxBlockX() : int{
		return $this->getBlockOffsetX() + ($this->size << 4);
	}

	public function getMaxBlockZ() : int{
		return $this->getBlockOffsetZ() + ($this->size << 4);
	}

	public function toWindowChunkX(int $chunkX) : int{
		return $chunkX - $this->baseX;
	}

	public function toWindowChunkZ(int $chunkZ) : int{
		return $chunkZ - $this->baseZ;
	}

	public function containsChunk(int $chunkX, int $chunkZ) : bool{
		$x = $chunkX - $this->baseX;
		$z = $chunkZ - $this->baseZ;

		return $x >= 0 and $z >= 0 and $x < $this->size and $z < $this->size;
	}

	public function containsBlock(float $x, float $z) : bool{
		$wx = $x - $this->getBlockOffsetX();
		$wz = $z - $this->getBlockOffsetZ();

		return $wx >= 0 and $wz >= 0 and $wx < ($this->size << 4) and $wz < ($this->size << 4);
	}

	public function toWindowX(float $x) : float{
		return $x - $this->getBlockOffsetX();
	}

	public function toWindowZ(float $z) : float{
		return $z - $this->getBlockOffsetZ();
	}

	public function toRealX(float $x) : float{
		return $x + $this->getBlockOffsetX();
	}

	public function toRealZ(float $z) : float{
		return $z + $this->getBlockOffsetZ();
	}

	/**
	 * Keeps a coordinate inside the client-visible range so an out-of-window
	 * value (a distant spawn point, for instance) can never be sent as a
	 * negative or > 255 block coordinate.
	 */
	public function clampWindowCoord(float $coord) : int{
		$max = ($this->size << 4) - 1;
		$value = (int) floor($coord);
		if($value < 0){
			return 0;
		}
		if($value > $max){
			return $max;
		}

		return $value;
	}

	/**
	 * Real chunk coordinate the window should be anchored at to centre a player.
	 */
	public function centerBase(int $chunk) : int{
		return $chunk - (int) floor($this->size / 2);
	}

	/**
	 * Moves the window without any re-anchor check. Used once at login so the
	 * player starts in the middle of their own window.
	 */
	public function centerOn(int $chunkX, int $chunkZ) : bool{
		$baseX = $this->centerBase($chunkX);
		$baseZ = $this->centerBase($chunkZ);
		if($baseX === $this->baseX and $baseZ === $this->baseZ){
			return false;
		}

		$this->baseX = $baseX;
		$this->baseZ = $baseZ;

		return true;
	}

	/**
	 * True when the player is close enough to an edge that the next chunks they
	 * walk into would fall outside the client-visible world, i.e. the moment the
	 * server has to load the next slice of terrain.
	 */
	public function needsReanchor(int $chunkX, int $chunkZ) : bool{
		$x = $chunkX - $this->baseX;
		$z = $chunkZ - $this->baseZ;

		if($x < 0 or $z < 0 or $x >= $this->size or $z >= $this->size){
			return true;
		}

		return $x < $this->margin or $z < $this->margin or
			$x >= ($this->size - $this->margin) or $z >= ($this->size - $this->margin);
	}

	/**
	 * Re-anchors the window on the given real chunk.
	 *
	 * @return bool true when the window actually moved (terrain has to be reloaded)
	 */
	public function reanchor(int $chunkX, int $chunkZ) : bool{
		return $this->centerOn($chunkX, $chunkZ);
	}
}
