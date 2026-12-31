<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The export form of e107_admin/db.php offers the tables it can export and leaves a hand-made copy with an odd name out.
 */
class dbExportFormTest extends \Test\Unit
{
	/** Copies made by hand, whose names no query can be built for. */
	private static $copies = array('user_old-2024', 'news.bak');

	protected function _before()
	{
		foreach(self::$copies as $copy)
		{
			e107::getDb()->execute('CREATE TABLE `'.MPREFIX.$copy.'` (copy_id INT NOT NULL)');
			e107::getDb()->execute('INSERT INTO `'.MPREFIX.$copy.'` VALUES (1)');
		}
	}

	protected function _after()
	{
		foreach(self::$copies as $copy)
		{
			e107::getDb()->execute('DROP TABLE IF EXISTS `'.MPREFIX.$copy.'`');
		}
	}

	public function testATableWithAnOddNameIsLeftOut()
	{
		$page = $this->openAdminPage('e107_admin/db.php', 'mode=exportForm');

		$this->assertStringContainsString("name='xml_tables[user]'", $page);

		foreach(self::$copies as $copy)
		{
			$this->assertStringNotContainsString($copy, $page);
		}
	}
}
