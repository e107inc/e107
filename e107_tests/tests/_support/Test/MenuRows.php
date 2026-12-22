<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

/**
 * Menu placements a test stores, and takes out again from its _after().
 */
trait MenuRows
{
	/** @var int[] menu_id of each placement */
	private $placedMenus = array();

	/**
	 * @param array $columns the columns this placement is about, as {@see Rows::menu()} takes them
	 * @return int menu_id
	 */
	private function placeMenu(array $columns)
	{
		$id = (int) \e107::getDb()->createQueryBuilder()->insert('menus')->insertGetId(Rows::menu($columns));
		self::assertGreaterThan(0, $id, 'the menu was not placed');

		return $this->placedMenus[] = $id;
	}

	/**
	 * @return void
	 */
	private function removePlacedMenus()
	{
		if($this->placedMenus)
		{
			\e107::getDb()->createQueryBuilder()->delete('menus')->where('menu_id', 'IN', $this->placedMenus)->execute();
		}
	}
}
