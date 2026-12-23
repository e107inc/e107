<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A search finds the text of a [hide] block only for a reader who may open it, with either sorting method.
 */
class searchHideBlocksTest extends \Codeception\Test\Unit
{
	/** @var array */
	private $globalsBefore = array();

	protected function _before()
	{
		require_once(e_HANDLER.'search_class.php');
		require_once(__DIR__.'/fixtures/SearchOpeningOneRowFixture.php');
		e107::coreLan('search');

		foreach(array('query', 'search_prefs', 'pre_title', 'pre_title_alt', 'search_chars', 'search_res', 'result_flag') as $name)
		{
			$this->globalsBefore[$name] = isset($GLOBALS[$name]) ? $GLOBALS[$name] : null;
		}

		$sql = e107::getDb();
		$sql->gen('DROP TABLE IF EXISTS `#search_hide_probe`');
		$sql->gen('CREATE TABLE `#search_hide_probe` (probe_id INT NOT NULL, probe_title VARCHAR(255) NOT NULL, probe_text TEXT NULL, FULLTEXT KEY probe_title (probe_title), FULLTEXT KEY probe_text (probe_text)) ENGINE=MyISAM');
	}

	protected function _after()
	{
		e107::getDb()->gen('DROP TABLE IF EXISTS `#search_hide_probe`');

		foreach($this->globalsBefore as $name => $value)
		{
			$GLOBALS[$name] = $value;
		}
	}

	/**
	 * @return array[] 1 sorts in the database, 0 in PHP; and the order in which that lists two rows of the same weight
	 */
	public function sortingMethods()
	{
		return array(array(1, array(1, 2)), array(0, array(2, 1)));
	}

	/**
	 * @dataProvider sortingMethods
	 */
	public function testAWordInABlockIsNotFound($mysqlSort)
	{
		$this->haveRows(array(
			1 => array('First entry', 'Opening [hide]pelicanword[/hide] closing'),
			2 => array('Second entry', 'Opening [HIDE=x]pelicanword[/HIDE] closing'),
			3 => array('Third entry', 'A pelicanword for everybody'),
		));

		self::assertSame(array(3), $this->found('pelicanword', $mysqlSort));
		self::assertSame(array(3), $this->found('pelicanw*', $mysqlSort));
	}

	/**
	 * @dataProvider sortingMethods
	 */
	public function testAWordInABlockIsFoundWhereTheReaderMayOpenIt($mysqlSort)
	{
		$this->haveRows(array(
			SearchOpeningOneRowFixture::OPEN => array('First entry', 'Opening [hide]pelicanword[/hide] closing'),
			2 => array('Second entry', 'Opening [hide]pelicanword[/hide] closing'),
			3 => array('Questions about [hide]', 'Opening narwhalword closing'),
		));

		self::assertSame(array(SearchOpeningOneRowFixture::OPEN), $this->found('pelicanword', $mysqlSort, 'SearchOpeningOneRowFixture'));
		self::assertSame(array(3), $this->found('questions', $mysqlSort, 'SearchOpeningOneRowFixture'));
	}

	/**
	 * @dataProvider sortingMethods
	 */
	public function testABlockChangesNeitherTheOrderNorTheWeightOfARowFoundByItsTitle($mysqlSort, $equals)
	{
		$this->haveRows(array(
			1 => array('Pelicanword entry', 'Opening [hide]nothing of the kind[/hide] closing'),
			2 => array('Pelicanword entry', 'Opening [hide]pelicanword pelicanword[/hide] closing'),
		));

		self::assertSame($equals, $this->found('pelicanword', $mysqlSort));
		self::assertSame(1, count(array_unique($this->weights)));
	}

	/**
	 * @dataProvider sortingMethods
	 */
	public function testABlockWithAnUnfinishedTagInItCountsForNothing($mysqlSort, $equals)
	{
		$this->haveRows(array(
			1 => array('Pelicanword entry', 'Opening [HIDE]narwhalword [h[/hide] closing'),
			2 => array('Pelicanword entry', 'Opening [HIDE]nothing of the kind [h[/hide] closing'),
		));

		self::assertSame($equals, $this->found('pelicanword narwhalword', $mysqlSort));
		self::assertSame(1, count(array_unique($this->weights)));
	}

	public function testTwoColumnsWithOneIndexAreSearchedAsOne()
	{
		e107::getDb()->gen('ALTER TABLE `#search_hide_probe` ADD FULLTEXT KEY probe_both (probe_title, probe_text)');
		$this->haveRows(array(
			1 => array('Pelicanword entry', null),
			2 => array('Second entry', 'Opening [hide]pelicanword[/hide] closing'),
			3 => array('Third entry', 'A pelicanword for everybody'),
		));

		self::assertSame(array(1, 3), $this->found('pelicanword', 1, 'e_search', array('probe_title, probe_text')));
	}

	/**
	 * @dataProvider sortingMethods
	 */
	public function testAnExcludedWordInABlockExcludesNothing($mysqlSort, $equals)
	{
		$this->haveRows(array(
			1 => array('Narwhalword entry', 'Opening [hide]pelicanword[/hide] closing'),
			2 => array('Narwhalword entry', 'Opening [hide]nothing of the kind[/hide] closing'),
		));

		self::assertSame($equals, $this->found('+narwhalword -pelicanword', $mysqlSort));
	}

	/**
	 * @dataProvider collations
	 */
	public function testTheCollationOfTheColumnDoesNotDecideWhatABlockIs($collation)
	{
		e107::getDb()->gen('ALTER TABLE `#search_hide_probe` MODIFY probe_text TEXT CHARACTER SET utf8 COLLATE '.$collation);
		$this->haveRows(array(
			1 => array('First entry', 'Opening [HIDE]pelicanword[/HIDE] closing'),
			2 => array('Second entry', 'Opening [hide]pelicanword[/hide] closing'),
			3 => array('Third entry', 'A pelicanword for everybody'),
		));

		self::assertSame(array(3), $this->found('pelicanword', 1));
		self::assertSame(array(3), $this->found('pelicanword', 0));
	}

	/**
	 * @return array[]
	 */
	public function collations()
	{
		return array(array('utf8_general_ci'), array('utf8_turkish_ci'), array('utf8_bin'));
	}

	/** @var string[] the weight printed for each row found */
	private $weights = array();

	/**
	 * @param array[] $rows title and text by id
	 * @return void
	 */
	private function haveRows(array $rows)
	{
		foreach($rows as $id => $row)
		{
			e107::getDb()->insert('search_hide_probe', array('probe_id' => $id, 'probe_title' => $row[0], 'probe_text' => $row[1]));
		}
	}

	/**
	 * @param string $words
	 * @param int    $mysqlSort
	 * @param string $class the search
	 * @param array  $fields the search fields
	 * @return int[] the ids of the rows found, in the order of the result list
	 */
	private function found($words, $mysqlSort, $class = 'e_search', $fields = array('probe_title', 'probe_text'))
	{
		global $query, $search_prefs, $pre_title, $search_chars, $search_res, $result_flag;

		$query = $words;
		$search_prefs = array('mysql_sort' => $mysqlSort, 'boundary' => 1, 'php_limit' => 10, 'relevance' => 1);
		$pre_title = 0;
		$search_chars = 200;
		$search_res = 10;
		$result_flag = 0;

		$search = new $class($words);
		$result = $search->parsesearch('search_hide_probe', 'probe_id, probe_title, probe_text', $fields, array(1.2, 0.6), array($this, 'compileRow'), '', '', array('probe_id' => 'ASC'));

		preg_match_all("~href='row(\d+)'~", $result['text'], $ids);
		preg_match_all('~: ([\d.]+)</span>~', $result['text'], $weights);
		$this->weights = $weights[1];

		return array_map('intval', $ids[1]);
	}

	/**
	 * @param array $row
	 * @return array the row as {@see e_search::parsesearch()} takes it from a handler
	 */
	public function compileRow($row)
	{
		return array('omit_result' => '', 'pre_title' => '', 'title' => $row['probe_title'], 'link' => 'row'.$row['probe_id'], 'pre_summary' => '', 'summary' => $row['probe_text'], 'detail' => '', 'post_summary' => '');
	}
}
