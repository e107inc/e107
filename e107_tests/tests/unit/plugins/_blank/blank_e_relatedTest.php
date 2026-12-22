<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The example plugin's related items name their author, as the related list needs to render a summary under that author's rights.
 */
class blank_e_relatedTest extends \Test\Unit
{
	protected function _before()
	{
		require_once(e_PLUGIN.'_blank/e_related.php');

		e107::getDb()->execute('CREATE TABLE IF NOT EXISTS `'.MPREFIX.'_blank` (_blank_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, _blank_keywords VARCHAR(255) NOT NULL, _blank_datestamp INT NOT NULL, blank_title VARCHAR(255) NOT NULL, blank_summary TEXT NOT NULL, blank_author_id INT NOT NULL) ENGINE=MyISAM');
	}

	protected function _after()
	{
		e107::getDb()->execute('DROP TABLE IF EXISTS `'.MPREFIX.'_blank`');
	}

	public function testEachRelatedItemCarriesItsAuthorsUserId()
	{
		e107::getDb()->createQueryBuilder()->insert('_blank')
			->values(array('_blank_keywords' => 'probe', '_blank_datestamp' => 1, 'blank_title' => 'Probe item', 'blank_summary' => 'Probe summary', 'blank_author_id' => 7))
			->execute();

		$items = (new _blank_related())->compile('probe', array('current' => 0, 'limit' => 5));

		$this->assertSame(array('Probe item' => 7), array_column($items, 'author_id', 'title'));
	}
}
