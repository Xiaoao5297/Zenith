<?php

/*
 * ██╗███╗   ██╗ ██████╗ ██████╗ ██████╗ ███████╗
 * ██║████╗  ██║██╔════╝██╔═══██╗██╔══██╗██╔════╝
 * ██║██╔██╗ ██║██║     ██║   ██║██████╔╝█████╗
 * ██║██║╚██╗██║██║     ██║   ██║██╔══██╗██╔══╝
 * ██║██║ ╚████║╚██████╗╚██████╔╝██║  ██║███████╗
 * ╚═╝╚═╝  ╚═══╝ ╚═════╝ ╚═════╝ ╚═╝  ╚═╝╚══════╝
 *
 * Minecraft: PE 0.8.x protocol definitions (RakNet/MCPE protocol 14).
 *
 * Same packet family as the 0.9/0.10 layers, with the 0.8-only differences:
 *  - READY_PACKET (0x84) is client -> server and asks the server to spawn the
 *    player; 0.9 dropped it in favour of implicit spawning.
 *  - Chunks travel in CHUNK_DATA_PACKET (0x9f) as a RAW column stream instead of
 *    the zlib-wrapped FULL_CHUNK_DATA_PACKET (0xba) used by 0.9+.
 *  - REQUEST_CHUNK_PACKET (0x9e) exists but the client only ever hints with it:
 *    the server is still the one pushing terrain.
 *  - StartGame has no spawn block, MovePlayer has no trailing flags byte and
 *    AddMob uses floats instead of ints.
 *
 * Wire format reference: PocketMine-MP (LiuTianyou build, CURRENT_PROTOCOL = 14).
 * Switched by the server.properties option "protocol-08".
*/

namespace pocketmine\network\protocol\v14;

interface Info{

	/**
	 * Latest 0.8.x protocol version handled by this layer.
	 */
	const CURRENT_PROTOCOL = 14;

	const LOGIN_PACKET = 0x82;
	const LOGIN_STATUS_PACKET = 0x83;
	const READY_PACKET = 0x84;

	const MESSAGE_PACKET = 0x85;
	const SET_TIME_PACKET = 0x86;
	const START_GAME_PACKET = 0x87;
	const ADD_MOB_PACKET = 0x88;
	const ADD_PLAYER_PACKET = 0x89;
	const REMOVE_PLAYER_PACKET = 0x8a;

	const ADD_ENTITY_PACKET = 0x8c;
	const REMOVE_ENTITY_PACKET = 0x8d;
	const ADD_ITEM_ENTITY_PACKET = 0x8e;
	const TAKE_ITEM_ENTITY_PACKET = 0x8f;
	const MOVE_ENTITY_PACKET = 0x90;

	const MOVE_ENTITY_PACKET_POSROT = 0x93;
	const ROTATE_HEAD_PACKET = 0x94;
	const MOVE_PLAYER_PACKET = 0x95;
	const REMOVE_BLOCK_PACKET = 0x97;
	const UPDATE_BLOCK_PACKET = 0x98;
	const ADD_PAINTING_PACKET = 0x99;
	const EXPLODE_PACKET = 0x9a;
	const LEVEL_EVENT_PACKET = 0x9b;
	const TILE_EVENT_PACKET = 0x9c;
	const ENTITY_EVENT_PACKET = 0x9d;
	const REQUEST_CHUNK_PACKET = 0x9e;
	const CHUNK_DATA_PACKET = 0x9f;

	const PLAYER_EQUIPMENT_PACKET = 0xa0;
	const PLAYER_ARMOR_EQUIPMENT_PACKET = 0xa1;
	const INTERACT_PACKET = 0xa2;
	const USE_ITEM_PACKET = 0xa3;
	const PLAYER_ACTION_PACKET = 0xa4;

	const HURT_ARMOR_PACKET = 0xa6;
	const SET_ENTITY_DATA_PACKET = 0xa7;
	const SET_ENTITY_MOTION_PACKET = 0xa8;
	const SET_HEALTH_PACKET = 0xaa;
	const SET_SPAWN_POSITION_PACKET = 0xab;
	const ANIMATE_PACKET = 0xac;
	const RESPAWN_PACKET = 0xad;
	const SEND_INVENTORY_PACKET = 0xae;
	const DROP_ITEM_PACKET = 0xaf;
	const CONTAINER_OPEN_PACKET = 0xb0;
	const CONTAINER_CLOSE_PACKET = 0xb1;
	const CONTAINER_SET_SLOT_PACKET = 0xb2;
	const CONTAINER_SET_DATA_PACKET = 0xb3;
	const CONTAINER_SET_CONTENT_PACKET = 0xb4;
	const CHAT_PACKET = 0xb6;
	const ADVENTURE_SETTINGS_PACKET = 0xb7;
	const ENTITY_DATA_PACKET = 0xb8;

	/**
	 * Number of chunks per side of the finite 0.8 world as seen by the client.
	 * The 0.8 world window is this many chunks wide and deep (256 blocks by
	 * default, matching the "Old" 256x256 world type the client understands).
	 */
	const WORLD_WINDOW_SIZE = 16;

	/**
	 * World height in 16-block sections. 0.8 only knows 8 sections (128 blocks).
	 */
	const WORLD_SECTION_COUNT = 8;
}
