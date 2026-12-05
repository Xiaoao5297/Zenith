<?php

/*
 *   _  __   __  _   _  ___  _  _  _
 *  | |/ /  / / | | | ||_ _|| \| || |
 *  | ' /  / /  | |_| | | | | .` || |__
 *  |_|\_\ /_/   \___/ |___||_|\_||____|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author Xiaoao
 * @link https://github.com/Xiaoao5297/Zenith
 */

/**
 * 默认配置“原版化”回归测试。
 *
 * 目标：原版本来就有的机制默认开启（下界门、要塞、火焰蔓延、闪电引火、
 * 铁/雪傀儡、苦力怕炸方块、@a/@p 选择器），只有性能相关的开关保持关闭
 * （anti-xray、光照更新队列、自动 tick 率、天域维度）。
 *
 * 同时覆盖 16 个语言目录：CoreConfigTemplateTest 要求键值行与根模板一致，
 * 这里直接断言这些默认值在所有语言模板里都已经改成 true。
 */
class VanillaDefaultsTest{

	const LANGS = ["chs", "deu", "eng", "fra", "gen", "ita", "jpn", "kor", "nld", "pol", "por", "rus", "spa", "swe", "vie", "zho"];

	public static function run() : array{
		require_once \dirname(__DIR__) . "/src/pocketmine/utils/Utils.php";
		require_once \dirname(__DIR__) . "/src/pocketmine/utils/Config.php";

		$out = self::testWorldDefaults();
		$out = \array_merge($out, self::testGameplayDefaults());
		$out = \array_merge($out, self::testLanguageTemplates());
		$out = \array_merge($out, self::testCodeFallbacks());
		$out = \array_merge($out, self::testDefaultGenerator());

		return $out;
	}

	private static function load(string $relative){
		$path = \dirname(__DIR__) . "/src/pocketmine/resources/" . $relative;
		return (new \pocketmine\utils\Config($path, \pocketmine\utils\Config::YAML))->getAll();
	}

	private static function testWorldDefaults() : array{
		$world = self::load("world.yml");
		$out = [];

		$out[] = self::check("nether_enabled_by_default", ($world["nether"]["enabled"] ?? null) === true, "nether.enabled");
		$out[] = self::check("nether_dimension_loaded_by_default", ($world["nether"]["allow-nether"] ?? null) === true, "nether.allow-nether");
		$out[] = self::check("stronghold_generated_by_default", ($world["world"]["generate-stronghold"] ?? null) === true, "world.generate-stronghold");
		$out[] = self::check("lightning_starts_fire_by_default", ($world["level"]["lightning-fire"] ?? null) === true, "level.lightning-fire");
		$out[] = self::check("fire_spreads_by_default", ($world["level"]["fire-spread"] ?? null) === true, "level.fire-spread");

		// 性能/非原版开关必须保持关闭。
		$out[] = self::check("anti_xray_off_by_default", ($world["anti-xray"]["enabled"] ?? null) === false, "anti-xray.enabled");
		$out[] = self::check("skyworld_off_by_default", ($world["skyworld"]["allow-skyworld"] ?? null) === false, "skyworld.allow-skyworld");
		$out[] = self::check("light_update_queue_off_by_default", ($world["chunk-ticking"]["light-updates"] ?? null) === false, "chunk-ticking.light-updates");
		$out[] = self::check("auto_tick_rate_off_by_default", ($world["level-settings"]["auto-tick-rate"] ?? null) === false, "level-settings.auto-tick-rate");

		return $out;
	}

	private static function testGameplayDefaults() : array{
		$gameplay = self::load("gameplay.yml");
		return [
			self::check("iron_golem_enabled_by_default", ($gameplay["server"]["allow-iron-golem"] ?? null) === true, "server.allow-iron-golem"),
			self::check("snow_golem_enabled_by_default", ($gameplay["server"]["allow-snow-golem"] ?? null) === true, "server.allow-snow-golem"),
			self::check("creeper_destroy_blocks_by_default", ($gameplay["ai"]["creeper-explode-destroy-block"] ?? null) === true, "ai.creeper-explode-destroy-block"),
			self::check("advanced_command_selector_by_default", ($gameplay["server"]["advanced-command-selector"] ?? null) === true, "server.advanced-command-selector"),
			// 原版默认关闭的性能开关保持关闭。
			self::check("redstone_enabled_by_default", ($gameplay["redstone"]["enable"] ?? null) === true, "redstone.enable"),
			self::check("ai_enabled_by_default", ($gameplay["ai"]["enable"] ?? null) === true, "ai.enable"),
		];
	}

	private static function testLanguageTemplates() : array{
		$badWorld = [];
		$badGameplay = [];
		foreach(self::LANGS as $lang){
			$world = self::load($lang . "/world.yml");
			$ok = ($world["nether"]["enabled"] ?? null) === true
				&& ($world["nether"]["allow-nether"] ?? null) === true
				&& ($world["world"]["generate-stronghold"] ?? null) === true
				&& ($world["level"]["lightning-fire"] ?? null) === true
				&& ($world["level"]["fire-spread"] ?? null) === true;
			if(!$ok){
				$badWorld[] = $lang;
			}

			$gameplay = self::load($lang . "/gameplay.yml");
			$ok = ($gameplay["server"]["allow-iron-golem"] ?? null) === true
				&& ($gameplay["server"]["allow-snow-golem"] ?? null) === true
				&& ($gameplay["ai"]["creeper-explode-destroy-block"] ?? null) === true
				&& ($gameplay["server"]["advanced-command-selector"] ?? null) === true;
			if(!$ok){
				$badGameplay[] = $lang;
			}
		}

		return [
			self::check("all_language_world_defaults", \count($badWorld) === 0, "未开启: " . \implode(",", $badWorld)),
			self::check("all_language_gameplay_defaults", \count($badGameplay) === 0, "未开启: " . \implode(",", $badGameplay)),
		];
	}

	private static function testCodeFallbacks() : array{
		$server = \file_get_contents(\dirname(__DIR__) . "/src/pocketmine/Server.php");
		$helper = \file_get_contents(\dirname(__DIR__) . "/src/pocketmine/utils/NetherPortalHelper.php");
		return [
			self::check("server_fire_spread_default", \strpos($server, 'public $fireSpread = true;') !== false, "Server::\$fireSpread"),
			self::check("server_selector_default", \strpos($server, 'public $advancedCommandSelector = true;') !== false, "Server::\$advancedCommandSelector"),
			self::check("server_nether_fallback", \strpos($server, 'getAdvancedProperty("nether.allow-nether", true)') !== false, "nether.allow-nether 兑底"),
			self::check("server_ender_fallback", \strpos($server, 'getAdvancedProperty("ender.allow-ender", true)') !== false, "ender.allow-ender 兑底"),
			self::check("server_creeper_fallback", \strpos($server, 'getAdvancedProperty("ai.creeper-explode-destroy-block", true)') !== false, "creeper 兑底"),
			self::check("server_golem_fallback", \strpos($server, 'getAdvancedProperty("server.allow-iron-golem", true)') !== false, "铁傀儡兑底"),
			self::check("portal_helper_default_on", \strpos($helper, 'getAdvancedProperty("nether.enabled", true)') !== false, "NetherPortalHelper 兑底"),
		];
	}

	private static function testDefaultGenerator() : array{
		$server = \file_get_contents(\dirname(__DIR__) . "/src/pocketmine/Server.php");
		$installer = \file_get_contents(\dirname(__DIR__) . "/src/pocketmine/wizard/Installer.php");
		return [
			self::check("server_default_level_type", \strpos($server, '"level-type" => "gorigional"') !== false, "server.properties 默认"),
			self::check("server_level_type_fallback", \strpos($server, 'getConfigString("level-type", "gorigional")') !== false, "getLevelType 兑底"),
			self::check("installer_default_generator", \strpos($installer, 'const DEFAULT_LEVEL_TYPE = "gorigional";') !== false, "向导默认"),
		];
	}

	/**
	 * @param string $name
	 * @param bool   $pass
	 * @param string $detail
	 *
	 * @return array
	 */
	private static function check(string $name, bool $pass, string $detail) : array{
		return [$name, $pass, $detail];
	}
}
