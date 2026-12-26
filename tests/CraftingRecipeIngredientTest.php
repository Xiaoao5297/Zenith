<?php

/*
 *  _  __   __
 * | |/ /__| |_ _  _ _ _  _ ___
 * | ' </ -_)  _| || | ' \/ -_)
 * |_|\_\___|\__|\_,_|_||_\___|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 *
 * @author Xiaoao
 * @link https://github.com/Xiaoao5297/Zenith
 */

use pocketmine\inventory\CraftingManager;
use pocketmine\inventory\ShapedRecipe;
use pocketmine\item\Item;

spl_autoload_register(function($class){
	$path = dirname(__DIR__) . "/src/" . str_replace("\\", "/", $class) . ".php";
	if(file_exists($path)){
		require_once $path;
	}
});

/**
 * 合成原料数量语义：setIngredient() 的 count 是整份配方的总数，
 * 多格配方要平摊到每一格，否则会要求“格子数 x 总数”的材料。
 */
class CraftingRecipeIngredientTest{

	/** @var CraftingManager */
	private static $manager = null;

	private static function manager() : CraftingManager{
		if(self::$manager === null){
			self::$manager = new CraftingManager(false);
		}
		return self::$manager;
	}

	/**
	 * @param int $resultId
	 * @return ShapedRecipe|null
	 */
	private static function findShaped(int $resultId){
		foreach(self::manager()->recipes as $recipe){
			if($recipe instanceof ShapedRecipe and $recipe->getResult()->getId() === $resultId){
				return $recipe;
			}
		}
		return null;
	}

	/**
	 * @param Item[] $items
	 * @return int
	 */
	private static function totalCount(array $items) : int{
		$total = 0;
		foreach($items as $item){
			$total += $item->getCount();
		}
		return $total;
	}

	public static function run() : array{
		$results = [];

		$furnace = self::findShaped(Item::FURNACE);
		$results[] = ["furnace_recipe_exists", $furnace !== null, "熔炉配方必须存在"];
		if($furnace !== null){
			$list = $furnace->getIngredientList();
			$results[] = ["furnace_cells", count($list) === 8, "熔炉占 8 个格子，实际 " . count($list)];
			$results[] = ["furnace_total_is_eight", self::totalCount($list) === 8, "熔炉只应消耗 8 个圆石，实际 " . self::totalCount($list)];
			$perCellOne = true;
			foreach($list as $item){
				if($item->getCount() !== 1){
					$perCellOne = false;
				}
			}
			$results[] = ["furnace_per_cell_one", $perCellOne, "熔炉每格只需要 1 个圆石"];
		}

		$chest = self::findShaped(Item::CHEST);
		if($chest !== null){
			$list = $chest->getIngredientList();
			$results[] = ["chest_total_is_eight", self::totalCount($list) === 8, "箱子应消耗 8 个木板，实际 " . self::totalCount($list)];
		}else{
			$results[] = ["chest_recipe_exists", false, "箱子配方必须存在"];
		}

		$table = self::findShaped(Item::ENCHANTMENT_TABLE);
		if($table !== null){
			$list = $table->getIngredientList();
			$byId = [];
			foreach($list as $item){
				$id = $item->getId();
				$byId[$id] = isset($byId[$id]) ? $byId[$id] + $item->getCount() : $item->getCount();
			}
			$results[] = ["enchant_obsidian_is_four", isset($byId[Item::OBSIDIAN]) && $byId[Item::OBSIDIAN] === 4, "附魔台应消耗 4 个黑曜石，实际 " . ($byId[Item::OBSIDIAN] ?? 0)];
			$results[] = ["enchant_diamond_is_two", isset($byId[Item::DIAMOND]) && $byId[Item::DIAMOND] === 2, "附魔台应消耗 2 个钻石，实际 " . ($byId[Item::DIAMOND] ?? 0)];
		}else{
			$results[] = ["enchant_recipe_exists", false, "附魔台配方必须存在"];
		}

		$snow = self::findShaped(Item::SNOW_LAYER);
		if($snow !== null){
			$list = $snow->getIngredientList();
			$results[] = ["snow_single_cell_keeps_count", count($list) === 1 and $list[0]->getCount() === 3, "雪层是单格 3 个雪块，不能被平摊成 1"];
			$results[] = ["snow_total_is_three", self::totalCount($list) === 3, "雪层应消耗 3 个雪块，实际 " . self::totalCount($list)];
		}else{
			$results[] = ["snow_recipe_exists", false, "雪层配方必须存在"];
		}

		$fenceGate = self::findShaped(Item::FENCE_GATE);
		if($fenceGate !== null){
			$list = $fenceGate->getIngredientList();
			$results[] = ["fence_gate_cells", count($list) === 6, "栅栏门占 6 个格子，实际 " . count($list)];
			$results[] = ["fence_gate_total", self::totalCount($list) === 6, "栅栏门应消耗 4 木棍 + 2 木板，实际 " . self::totalCount($list)];
		}else{
			$results[] = ["fence_gate_recipe_exists", false, "栅栏门配方必须存在"];
		}

		return $results;
	}
}
