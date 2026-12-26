<?php

/*
 *
 *  ____            _        _   __  __ _                  __  __ ____
 * |  _ \ ___   ___| | _____| |_|  \/  (_)_ __   ___      |  \/  |  _ \
 * | |_) / _ \ / __| |/ / _ \ __| |\/| | | '_ \ / _ \_____| |\/| | |_) |
 * |  __/ (_) | (__|   <  __/ |_| |  | | | | | |  __/_____| |  | |  __/
 * |_|   \___/ \___|_|\_\___|\__|_|  |_|_|_| |_|\___|     |_|  |_|_|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author PocketMine Team
 * @link http://www.pocketmine.net/
 *
 *
*/

namespace pocketmine\metadata;

use pocketmine\plugin\Plugin;

abstract class MetadataValue{
	/** @var object Reference with a get() method */
	protected $owningPlugin;

	protected function __construct(Plugin $owningPlugin){
		if(class_exists(\WeakRef::class, false)){
			$this->owningPlugin = new \WeakRef($owningPlugin);
		}elseif(class_exists(\WeakReference::class, false)){
			$this->owningPlugin = \WeakReference::create($owningPlugin);
		}else{
			// PHP 7.3 without a weakref extension: the manager clears store entries on disable.
			$this->owningPlugin = new class($owningPlugin){
				/** @var Plugin */
				private $plugin;

				public function __construct(Plugin $plugin){
					$this->plugin = $plugin;
				}

				public function get() : Plugin{
					return $this->plugin;
				}
			};
		}
	}

	/**
	 * @return Plugin|null
	 */
	public function getOwningPlugin(){
		return $this->owningPlugin->get();
	}

	/**
	 * Fetches the value of this metadata item.
	 *
	 * @return mixed
	 */
	public abstract function value();

	/**
	 * Invalidates this metadata item, forcing it to recompute when next
	 * accessed.
	 */
	public abstract function invalidate();
}
