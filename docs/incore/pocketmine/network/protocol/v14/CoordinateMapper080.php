<?php

/*
 * ██╗███╗   ██╗ ██████╗ ██████╗ ██████╗ ███████╗
 * ██║████╗  ██║██╔════╝██╔═══██╗██╔══██╗██╔════╝
 * ██║██╔██╗ ██║██║     ██║   ██║██████╔╝█████╗
 * ██║██║╚██╗██║██║     ██║   ██║██╔══██╗██╔══╝
 * ██║██║ ╚████║╚██████╗╚██████╔╝██║  ██║███████╗
 * ╚═╝╚═══╝ ╚═══╝ ╚═════╝ ╚═════╝ ╚═╝  ╚═╝╚══════╝
 *
 * Translation layer between real (infinite) world coordinates and the finite
 * 256x256 window a 0.8 client is able to render.
*/

namespace pocketmine\network\protocol\v14;

use pocketmine\Player;

/**
 * A 0.8 client can only address chunk 0..15 on both axes, so the server keeps a
 * WorldWindow080 anchored near the player and every packet that carries a world
 * position is rewritten into (or out of) that window.
 *
 * Block coordinates are translated on X and Z only: Y is already 0..127 in both
 * spaces. Chunk coordinates use the same offset measured in chunks.
 */
final class CoordinateMapper080{

	/**
	 * Outbound packets (server -> 0.8 client): real coordinates must become
	 * window-local. "drop" means the packet is meaningless once the target lies
	 * outside the window and is therefore discarded instead of clamped.
	 *
	 * @var array<string, array{0: string, 1: string, 2: string, 3?: bool}>
	 */
	private const PACKET_FIELDS = [
		AddEntityPacket::class        => ["x", "y", "z", true],
		AddItemEntityPacket::class    => ["x", "y", "z", true],
		AddMobPacket::class           => ["x", "y", "z", true],
		AddPaintingPacket::class      => ["x", "y", "z"],
		AddPlayerPacket::class        => ["x", "y", "z"],
		ContainerOpenPacket::class    => ["x", "y", "z"],
		ExplodePacket::class          => ["x", "y", "z"],
		LevelEventPacket::class       => ["x", "y", "z"],
		MoveEntityPosRotPacket::class => ["x", "y", "z", true],
		MovePlayerPacket::class       => ["x", "y", "z"],
		RemoveBlockPacket::class      => ["x", "y", "z"],
		RespawnPacket::class          => ["x", "y", "z"],
		SetSpawnPositionPacket::class => ["x", "y", "z"],
		StartGamePacket::class        => ["x", "y", "z"],
		TileEventPacket::class        => ["x", "y", "z"],
		UpdateBlockPacket::class      => ["x", "y", "z", true],
		PlayerActionPacket::class     => ["x", "y", "z"],
		UseItemPacket::class          => ["x", "y", "z"],
	];

	/** Packets whose coordinates are chunk indices instead of block positions. */
	private const CHUNK_FIELDS = [
		ChunkDataPacket::class    => ["chunkX", "chunkZ"],
		RequestChunkPacket::class => ["chunkX", "chunkZ"],
	];

	private function __construct(){
	}

	/**
	 * Rewrites real world coordinates into the player's window.
	 *
	 * @return bool false when the packet must be dropped (target outside window)
	 */
	public static function toWindow($packet, Player $player = null) : bool{
		return self::translate($packet, self::windowFor($player), false);
	}

	/**
	 * Rewrites window-local coordinates coming from the client back into world space.
	 */
	public static function fromWindow($packet, Player $player = null) : void{
		self::translate($packet, self::windowFor($player), true);
	}

	private static function windowFor(Player $player = null) : ?WorldWindow080{
		if($player === null or !method_exists($player, "getWorldWindow080")){
			return null;
		}

		return $player->getWorldWindow080();
	}

	/**
	 * @param bool $inverse true = window -> world, false = world -> window
	 * @return bool false when the packet has to be dropped
	 */
	private static function translate($packet, ?WorldWindow080 $window, bool $inverse) : bool{
		if(!is_object($packet) or $window === null){
			//Without a window the client sees raw coordinates, which is exactly
			//what a plain finite 0.8 world does.
			return true;
		}

		$class = \get_class($packet);
		$offsetX = $inverse ? $window->getBlockOffsetX() : -$window->getBlockOffsetX();
		$offsetZ = $inverse ? $window->getBlockOffsetZ() : -$window->getBlockOffsetZ();

		if(isset(self::CHUNK_FIELDS[$class])){
			[$fx, $fz] = self::CHUNK_FIELDS[$class];
			$chunkX = isset($packet->{$fx}) ? (int) $packet->{$fx} : 0;
			$chunkZ = isset($packet->{$fz}) ? (int) $packet->{$fz} : 0;

			if($inverse){
				$chunkX += $window->getBaseX();
				$chunkZ += $window->getBaseZ();
			}else{
				//Anything the client cannot address would land outside its
				//finite world and show up as a hole, so skip it entirely.
				if(!$window->containsChunk($chunkX, $chunkZ)){
					return false;
				}
				$chunkX -= $window->getBaseX();
				$chunkZ -= $window->getBaseZ();
			}

			$packet->{$fx} = $chunkX;
			$packet->{$fz} = $chunkZ;

			return true;
		}

		$fields = self::PACKET_FIELDS[$class] ?? null;
		if($fields === null){
			return true;
		}

		[$fx, $fy, $fz] = $fields;
		$dropOutside = ($fields[3] ?? false) === true;

		if(!isset($packet->{$fx}, $packet->{$fz})){
			return true;
		}

		$realX = (float) $packet->{$fx};
		$realZ = (float) $packet->{$fz};
		$targetX = $realX + $offsetX;
		$targetZ = $realZ + $offsetZ;

		if($dropOutside and !$inverse and !$window->containsBlock($realX, $realZ)){
			return false;
		}

		if(!$inverse and !$window->containsBlock($realX, $realZ)){
			//Relocation packets (respawn, spawn, teleport) must still go out, so
			//keep the coordinate addressable. Player re-anchors the window on
			//these anyway; this is only the safety net.
			$targetX = $window->clampWindowCoord($targetX);
			$targetZ = $window->clampWindowCoord($targetZ);
		}

		$packet->{$fx} = self::castLike($packet->{$fx}, $targetX);
		$packet->{$fz} = self::castLike($packet->{$fz}, $targetZ);

		return true;
	}

	/**
	 * Keeps integers integral: block updates and entity spawns are written as
	 * ints on the wire, so a float would change the encoding.
	 */
	private static function castLike($original, float $value){
		if(\is_int($original) or (\is_string($original) and \ctype_digit((string) $original))){
			return (int) \floor($value);
		}

		return $value;
	}
}
