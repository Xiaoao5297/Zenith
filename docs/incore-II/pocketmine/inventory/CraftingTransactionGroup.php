<?php

/*
 * ██╗███╗   ██╗ ██████╗ ██████╗ ██████╗ ███████╗
 * ██║████╗  ██║██╔════╝██╔═══██╗██╔══██╗██╔════╝
 * ██║██╔╗ ██║██║     ██║   ██║██████╔╝█████╗
 * ██║██║╚██╗██║     ██║   ██║██╔══██╗██╔══╝
 * ██║██║ ╚████║╚██████╗╚██████╗██║  ██║███████╗
 * ╚═╝╚═╝  ╚═══╝ ╚═════╝ ╚═════╝╚═╝  ╚═╝╚══════╝
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @Author: The_Bird, GoodCat456872
 *
 * @Links:
 *  > https://github.com/QwQ12222/InCore-II#incore-ii
 *  > https://gitcode.com/bad-cat-factory/InCore-II-InCore/tree/InCore-II
*/

namespace pocketmine\inventory;

use pocketmine\event\inventory\CraftItemEvent;
use pocketmine\item\Item;
use pocketmine\Server;

/**
 * 0.9/0.10 协议专用：事务式合成验证。
 *
 * 0.9/0.10 客户端没有 CraftingEventPacket / CraftingDataPacket，合成格（背包 2x2 与
 * 工作台 3x3）完全由客户端本地渲染，配方也内置于客户端。玩家合成时，客户端只会通过
 * ContainerSetSlotPacket(windowid=0) 报告背包槽位变化：
 *   - 材料被移入客户端本地合成格 -> 对应背包槽位变空（消耗）
 *   - 合成结果被取走 -> 某个背包槽位出现产物（产出）
 *
 * 本类把一个无法平衡的 SimpleTransactionGroup 解释为一次合成：
 * matchItems() 对冲后，剩余的 haveItems 即消耗的材料（input），
 * 剩余的 needItems 即产出（output，必须恰好 1 个），再交由
 * CraftingManager::matchTransaction() 反查配方校验。
 */
class CraftingTransactionGroup extends SimpleTransactionGroup{
	/** @var Item[] 被消耗的材料 */
	protected $input = [];
	/** @var Item[] 合成产物（对冲后剩余的 needItems） */
	protected $output = [];

	/** @var Recipe|null */
	protected $recipe = null;

	public function __construct(SimpleTransactionGroup $group){
		parent::__construct($group->getSource());
		$this->transactions = $group->getTransactions();
		$this->inventories = $group->getInventories();
		if(!$this->matchItems($this->output, $this->input)){
			//槽位一致性校验失败：丢弃半成品状态，避免误判
			$this->input = [];
			$this->output = [];
		}
	}

	/**
	 * 获取被消耗的材料列表
	 *
	 * @return Item[]
	 */
	public function getRecipe() : array{
		return $this->input;
	}

	/**
	 * 获取合成产物
	 *
	 * 注意：matchItems() 对冲时会 unset 掉数组元素，剩余元素的下标不一定从 0 开始。
	 * 典型场景："原木 x2 -> x1" 的部分数量消耗会在产物数组下标 0 产生一个被对冲
	 * 删除的条目，真正的产物（木板 x4）残留在下标 1——直接取下标 0 会得到 null，
	 * 导致"材料多于 1 个就无法合成"。必须用 reset()/current() 取第一个元素。
	 *
	 * @return Item|null
	 */
	public function getResult(){
		if(count($this->output) === 0){
			return null;
		}

		\reset($this->output);

		return \current($this->output);
	}

	public function canExecute() : bool{
		if(count($this->output) !== 1 or count($this->input) === 0){
			return false;
		}

		return $this->getMatchingRecipe() instanceof Recipe;
	}

	/**
	 * @return Recipe|null
	 */
	public function getMatchingRecipe(){
		if($this->recipe === null){
			$this->recipe = Server::getInstance()->getCraftingManager()->matchTransaction($this);
		}

		return $this->recipe;
	}

	public function execute() : bool{
		if($this->hasExecuted() or !$this->canExecute()){
			return false;
		}

		$inputs = [];
		foreach($this->input as $item){
			$inputs[] = clone $item;
		}

		Server::getInstance()->getPluginManager()->callEvent($ev = new CraftItemEvent($this->source, $inputs, $this->getMatchingRecipe()));
		if($ev->isCancelled()){
			foreach($this->inventories as $inventory){
				if($inventory instanceof PlayerInventory){
					$inventory->sendArmorContents($this->source);
				}
				$inventory->sendContents($this->source);
			}

			return false;
		}

		$normalizedTargetItems = $this->getNormalizedTargetItems();
		foreach($this->transactions as $hash => $transaction){
			$transaction->getInventory()->setItem($transaction->getSlot(), $normalizedTargetItems[$hash]);
		}

		$this->hasExecuted = true;

		return true;
	}
}
