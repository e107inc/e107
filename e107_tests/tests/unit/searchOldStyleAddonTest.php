<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * search.php finds what a plugin with an e_search.php written for e107 v1 has to offer, on a table without a FULLTEXT index.
 *
 * @see https://github.com/e107inc/e107/issues/7544
 */
class searchOldStyleAddonTest extends \Test\Unit
{
	use \Helper\SearchPage;

	const PLUGIN = 'e107help_oldsearch';

	protected function _before()
	{
		$this->writeAppFile('e107_plugins/'.self::PLUGIN.'/e_search.php', "<?php\n\$search_info[] = array('sfile' => e_PLUGIN.'".self::PLUGIN."/search.php', 'qtype' => 'Old Items', 'refpage' => 'old.php', 'id' => '".self::PLUGIN."');\n");
		$this->writeAppFile('e107_plugins/'.self::PLUGIN.'/search.php', <<<'PHP'
<?php
$ps = $sch->parsesearch('e107help_oldsearch', 'item_id, item_name, item_text', array('item_name', 'item_text'), array('1.2', '0.6'), 'search_e107help_oldsearch', LAN_198, '', array('item_id' => 'DESC'));
$text .= $ps['text'];
$results = $ps['results'];

function search_e107help_oldsearch($row)
{
	return array('link' => 'old.php?'.$row['item_id'], 'pre_title' => '', 'title' => $row['item_name'], 'summary' => $row['item_text'], 'detail' => '');
}
PHP
		);

		$this->dropTable();
		e107::getDb()->execute('CREATE TABLE `'.MPREFIX.self::PLUGIN.'` (item_id INT NOT NULL PRIMARY KEY, item_name VARCHAR(200) NOT NULL, item_text TEXT NOT NULL) ENGINE=InnoDB');
		e107::getDb()->execute('INSERT INTO `'.MPREFIX.self::PLUGIN."` VALUES (1, 'Zorblattonium', 'The metal'), (2, 'Brass', 'About zorblattonium'), (3, 'Tin', 'Another')");
	}

	protected function _after()
	{
		$this->dropTable();
	}

	public function testAnOldStyleAreaIsFound()
	{
		$html = $this->renderSearchPage(self::PLUGIN, "\$searchConfig->setPref('mysql_sort', 1); ", array('q' => 'zorblattonium', 'r' => 0));
		preg_match_all('/<a\s[^>]*\bhref=["\'](old\.php\?\d+)["\']/', $html, $links);

		self::assertSame(array('old.php?1', 'old.php?2'), $links[1]);
	}

	private function dropTable()
	{
		e107::getDb()->execute('DROP TABLE IF EXISTS `'.MPREFIX.self::PLUGIN.'`');
	}
}
