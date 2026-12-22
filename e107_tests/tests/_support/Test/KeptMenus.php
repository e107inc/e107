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
 * Keeps the menus table for a test that runs Menu Manager's scan, which adds, removes and reorders rows.
 */
trait KeptMenus
{
	/**
	 * Keeps every placement as it stands; call what it returns in _after().
	 *
	 * @return callable puts the rows back as they were found and forgets the cached placements
	 */
	protected function keepMenus()
	{
		$rows = \e107::getDb()->createQueryBuilder()->select('*')->from('menus')->fetchAll();

		return static function () use ($rows)
		{
			$db = \e107::getDb();
			$db->createQueryBuilder()->delete('menus')->where('menu_id', '>', 0)->execute();

			foreach($rows as $row)
			{
				$db->createQueryBuilder()->insert('menus')->values($row)->execute();
			}

			\e107::getCache()->clear_sys('menus_');
		};
	}
}
