<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * An admin list finds a row by one word of the columns it shows.
 */
class adminListOneWordSearchTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;

	/** @var array table => the row a test planted there, by its id column */
	private $planted = array();

	protected function _before()
	{
		$this->plant('page_chapters', 'chapter_id', array('chapter_name' => 'Quokka Chapter', 'chapter_sef' => 'bilby-chapter', 'chapter_meta_description' => 'Numbat words'));
		$this->plant('links', 'link_id', array('link_name' => 'Quokka Link', 'link_url' => 'bilby.php', 'link_description' => 'Numbat words', 'link_category' => 1));
	}

	protected function _after()
	{
		foreach($this->planted as $table => $row)
		{
			e107::getDb()->delete($table, key($row).' = '.current($row));
		}
	}

	private function plant($table, $idColumn, array $row)
	{
		$this->planted[$table] = array($idColumn => (int) e107::getDb()->insert($table, $row));
	}

	/**
	 * @dataProvider searches
	 * @param string $list
	 * @param string $table
	 * @param string $word
	 */
	public function testOneWordFindsTheRowThatHoldsIt($list, $table, $word)
	{
		self::assertSame(array('row-'.current($this->planted[$table])), $this->rowsFor($list, $word));
	}

	public function searches()
	{
		$cases = array();

		foreach(array('cpage.php?mode=cat&action=list' => 'page_chapters', 'links.php?mode=main&action=list' => 'links') as $list => $table)
		{
			foreach(array('quokka', 'bilby', 'numbat') as $word)
			{
				$cases[$table.' '.$word] = array($list, $table, $word);
			}
		}

		return $cases;
	}

	public function testAWordNoRowHoldsFindsNone()
	{
		self::assertSame(array(), $this->rowsFor('cpage.php?mode=cat&action=list', 'wombat'));
		self::assertSame(array(), $this->rowsFor('links.php?mode=main&action=list', 'wombat'));
	}

	/**
	 * @param string $list
	 * @param string $word
	 * @return string[] the id of each row the list draws
	 */
	private function rowsFor($list, $word)
	{
		list($script, $query) = explode('?', $list);
		$page = $this->openAdminPage('e107_admin/'.$script, $query.'&searchquery='.$word);

		self::assertStringContainsString('adminlist', $page, 'precondition: the page has to draw a list');
		preg_match_all('/<tr[^>]*\sid=[\'"](row-\d+)[\'"]/', $page, $found);

		return $found[1];
	}
}
