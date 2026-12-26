<?php

namespace pocketmine\command\defaults;

/** Local path resolution for built-in plugin management commands. */
final class PluginCommandPath{

	/** Returns the canonical path of an existing strict descendant of the plugin directory. */
	public static function resolve(string $pluginPath, string $input, bool $allowWorkingDirectoryPath = false) : ?string{
		if($input === "" or preg_match('/[\x00-\x1f\x7f]/', $input) or strpos($input, "://") !== false){
			return null;
		}
		$root = realpath($pluginPath);
		if($root === false or !is_dir($root)){
			return null;
		}

		$prefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
		$path = realpath($prefix . $input);
		if($path === false and $allowWorkingDirectoryPath){
			// /extractphar historically took a path relative to the working directory.
			$path = realpath($input);
		}

		return $path !== false && $path !== $root && strpos($path, $prefix) === 0 ? $path : null;
	}
}
