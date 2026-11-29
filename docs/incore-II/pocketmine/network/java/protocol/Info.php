<?php

/*
 * Java Edition (PC) 互通层 - Minecraft Java 1.8.9 协议定义 (protocol 47)
 *
 * 由 BigBrother 插件的思路移植进核心：让 Java 版客户端直接连接本服务器。
 * Java 客户端通过 TCP 连接（与 RakNet UDP 同端口），协议版本 47（Java 1.8.0 ~ 1.8.9
 * 全系列使用同一协议号，向下兼容 1.8.x 任意版本，默认面向 1.8.9）。
 */

namespace pocketmine\network\java\protocol;

interface Info{

	const PROTOCOL_VERSION = 47; // Minecraft Java 1.8.9（1.8.x 全系列共用协议号 47）

	const STATE_HANDSHAKE = 0;
	const STATE_STATUS = 1;
	const STATE_LOGIN = 2;
	const STATE_PLAY = 3;

	// ---- Handshake (client -> server) ----
	const HANDSHAKE_PACKET = 0x00;

	// ---- Status ----
	const STATUS_REQUEST_PACKET = 0x00;
	const STATUS_RESPONSE_PACKET = 0x00;
	const STATUS_PING_PACKET = 0x01;
	const STATUS_PONG_PACKET = 0x01;

	// ---- Login ----
	const LOGIN_START_PACKET = 0x00;
	const LOGIN_ENCRYPTION_REQUEST_PACKET = 0x01;
	const LOGIN_ENCRYPTION_RESPONSE_PACKET = 0x01;
	const LOGIN_SUCCESS_PACKET = 0x02;
	const LOGIN_SET_COMPRESSION_PACKET = 0x03;

	// ---- Play: server -> client (1.8) ----
	const P_S_KEEP_ALIVE = 0x00;
	const P_S_JOIN_GAME = 0x01;
	const P_S_CHAT_MESSAGE = 0x02;
	const P_S_TIME_UPDATE = 0x03;
	const P_S_ENTITY_EQUIPMENT = 0x04;
	const P_S_SPAWN_POSITION = 0x05;
	// 1.8 clientbound 0x06 is Update Health (Use Bed is 0x0A, it was moved up
	// in 1.8). Missing this mapping means health/death never reach the client.
	const P_S_UPDATE_HEALTH = 0x06;
	const P_S_USE_BED = 0x0A;
	const P_S_RESPAWN = 0x07;
	const P_S_PLAYER_POS_LOOK = 0x08;
	const P_S_HELD_ITEM_CHANGE = 0x09;
	const P_S_ANIMATION = 0x0B;
	const P_S_SPAWN_PLAYER = 0x0C;
	const P_S_COLLECT_ITEM = 0x0D;
	const P_S_SPAWN_OBJECT = 0x0E;
	const P_S_SPAWN_MOB = 0x0F;
	const P_S_SPAWN_PAINTING = 0x10;
	const P_S_SPAWN_EXPERIENCE_ORB = 0x11;
	const P_S_ENTITY_VELOCITY = 0x12;
	const P_S_DESTROY_ENTITIES = 0x13;
	const P_S_ENTITY = 0x14;
	const P_S_ENTITY_RELATIVE_MOVE = 0x15;
	const P_S_ENTITY_LOOK = 0x16;
	const P_S_ENTITY_LOOK_AND_RELATIVE_MOVE = 0x17;
	const P_S_ENTITY_TELEPORT = 0x18;
	const P_S_ENTITY_HEAD_LOOK = 0x19;
	const P_S_ENTITY_STATUS = 0x1A;
	const P_S_ATTACH_ENTITY = 0x1B;
	const P_S_ENTITY_METADATA = 0x1C;
	const P_S_ENTITY_EFFECT = 0x1D;
	const P_S_REMOVE_ENTITY_EFFECT = 0x1E;
	const P_S_SET_EXPERIENCE = 0x1F;
	const P_S_ENTITY_PROPERTIES = 0x20;
	const P_S_CHUNK_DATA = 0x21;
	const P_S_MULTI_BLOCK_CHANGE = 0x22;
	const P_S_BLOCK_CHANGE = 0x23;
	const P_S_BLOCK_ACTION = 0x24;
	const P_S_BLOCK_BREAK_ANIMATION = 0x25;
	const P_S_MAP_CHUNK_BULK = 0x26;
	const P_S_EXPLOSION = 0x27;
	const P_S_EFFECT = 0x28;
	const P_S_SOUND_EFFECT = 0x29;
	const P_S_PARTICLE = 0x2A;
	const P_S_CHANGE_GAME_STATE = 0x2B;
	const P_S_SPAWN_GLOBAL_ENTITY = 0x2C;
	const P_S_OPEN_WINDOW = 0x2D;
	const P_S_CLOSE_WINDOW = 0x2E;
	const P_S_SET_SLOT = 0x2F;
	const P_S_WINDOW_ITEMS = 0x30;
	const P_S_WINDOW_PROPERTY = 0x31;
	const P_S_CONFIRM_TRANSACTION = 0x32;
	const P_S_UPDATE_SIGN = 0x33;
	const P_S_MAP_DATA = 0x34;
	const P_S_BLOCK_ENTITY_DATA = 0x35;
	const P_S_OPEN_SIGN_EDITOR = 0x36;
	const P_S_STATISTICS = 0x37;
	const P_S_PLAYER_LIST = 0x38;
	const P_S_PLAYER_ABILITIES = 0x39;
	const P_S_TAB_COMPLETE = 0x3A;
	const P_S_SCOREBOARD_OBJECTIVE = 0x3B;
	const P_S_UPDATE_SCORE = 0x3C;
	const P_S_DISPLAY_SCOREBOARD = 0x3D;
	const P_S_TEAMS = 0x3E;
	const P_S_PLUGIN_MESSAGE = 0x3F;
	const P_S_DISCONNECT = 0x40;
	const P_S_SERVER_DIFFICULTY = 0x41;
	const P_S_COMBAT_EVENT = 0x42;
	const P_S_CAMERA = 0x43;
	const P_S_WORLD_BORDER = 0x44;
	const P_S_TITLE = 0x45;
	const P_S_SET_COMPRESSION = 0x46;

	// ---- Play: client -> server (1.8) ----
	const P_C_KEEP_ALIVE = 0x00;
	const P_C_CHAT_MESSAGE = 0x01;
	const P_C_USE_ENTITY = 0x02;
	const P_C_PLAYER = 0x03;
	const P_C_PLAYER_POSITION = 0x04;
	const P_C_PLAYER_LOOK = 0x05;
	const P_C_PLAYER_POS_LOOK = 0x06;
	const P_C_PLAYER_DIGGING = 0x07;
	const P_C_PLAYER_BLOCK_PLACEMENT = 0x08;
	const P_C_HELD_ITEM_CHANGE = 0x09;
	const P_C_ANIMATION = 0x0A;
	const P_C_ENTITY_ACTION = 0x0B;
	const P_C_STEER_VEHICLE = 0x0C;
	const P_C_CLOSE_WINDOW = 0x0D;
	const P_C_CLICK_WINDOW = 0x0E;
	const P_C_CONFIRM_TRANSACTION = 0x0F;
	const P_C_CREATIVE_INVENTORY_ACTION = 0x10;
	const P_C_ENCHANT_ITEM = 0x11;
	const P_C_UPDATE_SIGN = 0x12;
	const P_C_PLAYER_ABILITIES = 0x13;
	const P_C_TAB_COMPLETE = 0x14;
	const P_C_CLIENT_SETTINGS = 0x15;
	const P_C_CLIENT_STATUS = 0x16;
	const P_C_PLUGIN_MESSAGE = 0x17;
	const P_C_SPECTATE = 0x18;
	const P_C_RESOURCE_PACK_STATUS = 0x19;

	const GAME_MODE_SURVIVAL = 0;
	const GAME_MODE_CREATIVE = 1;
	const GAME_MODE_ADVENTURE = 2;
	const GAME_MODE_SPECTATOR = 3;
}
