<?php

/*
 * 实体类型转换：核心 Entity NETWORK_ID (PE 0.14) <-> Java 1.8.9 mob type ID
 *
 * Java 1.8.9 使用 1.8 引入的 new entity IDs：
 *   动物/中立 90+（Pig=90, Sheep=91, Cow=92, Chicken=93...）
 *   怪物 50+（Creeper=50, Skeleton=51, Zombie=54...）
 *   弹射物/物品 1..20（Item=1, XPOrb=2, Arrow=5, Snowball=6...）
 */

namespace pocketmine\network\java\translator;

class EntityConverter{

	/**
	 * 核心实体 NETWORK_ID -> Java 1.8.9 type
	 */
	public static function toJava(int $networkId) : int{
		return self::$peToJava[$networkId] ?? 90; // 默认猪
	}

	private static $peToJava = [
		// --- 投掷物/物品 ---
		80 => 5,   // Arrow -> Arrow
		81 => 6,   // Snowball -> Snowball
		82 => 11,  // ThrownPotion -> ThrownPotion
		83 => 9,   // ThrownEnderpearl
		84 => 7,   // Fireball
		85 => 8,   // SmallFireball
		86 => 12,  // ThrownExpBottle
		63 => 1,   // DroppedItem -> Item
		64 => 15,  // PrimedTNT -> PrimedTnt
		66 => 16,  // FallingSand -> FallingSand
		69 => 2,   // ExperienceOrb -> XPOrb
		70 => 13,  // ItemFrame
		71 => 4,   // Painting
		// --- 动物 ---
		10 => 93,  // Chicken
		11 => 92,  // Cow
		12 => 90,  // Pig
		13 => 91,  // Sheep
		14 => 95,  // Wolf
		15 => 120, // Villager
		16 => 96,  // Mooshroom
		17 => 94,  // Squid
		19 => 65,  // Bat
		20 => 99,  // IronGolem -> VillagerGolem
		21 => 97,  // SnowGolem -> Snowman
		22 => 98,  // Ocelot
		23 => 100, // Horse
		// --- 怪物 ---
		32 => 54,  // Zombie
		33 => 50,  // Creeper
		34 => 51,  // Skeleton
		35 => 52,  // Spider
		36 => 57,  // ZombiePigman -> PigZombie
		37 => 55,  // Slime
		38 => 58,  // Enderman
		39 => 60,  // Silverfish
		40 => 59,  // CaveSpider
		41 => 56,  // Ghast
		42 => 62,  // MagmaCube -> LavaSlime
		43 => 61,  // Blaze
		45 => 66,  // Witch
		53 => 63,  // EnderDragon
	];
}
