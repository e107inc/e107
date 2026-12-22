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
class searchHideBlocksTest extends \Test\Unit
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
	 * @return array[] 1 sorts in the database, 0 in PHP
	 */
	public function sortingMethods()
	{
		return array(array(1), array(0));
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

	public function testAWordInABlockIsFoundWithoutAnIndexToo()
	{
		e107::getDb()->gen('ALTER TABLE `#search_hide_probe` DROP KEY probe_title, DROP KEY probe_text, ENGINE=InnoDB');
		$this->haveRows(array(
			SearchOpeningOneRowFixture::OPEN => array('First entry', 'Opening [hide]pelicanword[/hide] closing'),
			2 => array('Second entry', 'Opening [hide]pelicanword[/hide] closing'),
		));

		self::assertSame(array(SearchOpeningOneRowFixture::OPEN), $this->found('pelicanword', 1, 'SearchOpeningOneRowFixture'));
	}

	/**
	 * @dataProvider sortingMethods
	 */
	public function testABlockChangesNeitherTheOrderNorTheWeightOfARowFoundByItsTitle($mysqlSort)
	{
		$this->haveRows(array(
			1 => array('Pelicanword entry', 'Opening [hide]nothing of the kind[/hide] closing'),
			2 => array('Pelicanword entry', 'Opening [hide]pelicanword pelicanword[/hide] closing'),
		));

		self::assertSame(array(1, 2), $this->found('pelicanword', $mysqlSort));
		self::assertSame(1, count(array_unique($this->weights)));
	}

	/**
	 * @dataProvider sortingMethods
	 */
	public function testABlockWithAnUnfinishedTagInItCountsForNothing($mysqlSort)
	{
		$this->haveRows(array(
			1 => array('Pelicanword entry', 'Opening [HIDE]narwhalword [h[/hide] closing'),
			2 => array('Pelicanword entry', 'Opening [HIDE]nothing of the kind [h[/hide] closing'),
		));

		self::assertSame(array(1, 2), $this->found('pelicanword narwhalword', $mysqlSort));
		self::assertSame(1, count(array_unique($this->weights)));
	}

	public function testAHandlerMayGiveItsFieldsKeysOfItsOwn()
	{
		$this->haveRows(array(
			1 => array('Pelicanword entry', 'Opening [hide]narwhalword[/hide] closing'),
			2 => array('Pelicanword entry', 'Opening [hide]nothing of the kind[/hide] closing'),
		));

		self::assertSame(array(1, 2), $this->found('pelicanword narwhalword', 0, 'e_search', array('p.title' => 'probe_title', 'p.text' => 'probe_text')));
		self::assertSame(1, count(array_unique($this->weights)));
	}

	public function testAFieldWithAKeyOfItsOwnKeepsItsWeight()
	{
		$this->haveRows(array(
			1 => array('First entry', 'A pelicanword for everybody'),
			2 => array('Pelicanword entry', 'Opening nothing closing'),
		));

		self::assertSame(array(2, 1), $this->found('pelicanword', 0, 'e_search', array('p.title' => 'probe_title', 'p.text' => 'probe_text')));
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
	public function testAnExcludedWordInABlockExcludesNothing($mysqlSort)
	{
		$this->haveRows(array(
			1 => array('Narwhalword entry', 'Opening [hide]pelicanword[/hide] closing'),
			2 => array('Narwhalword entry', 'Opening [hide]nothing of the kind[/hide] closing'),
		));

		self::assertSame(array(1, 2), $this->found('+narwhalword -pelicanword', $mysqlSort));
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

	/**
	 * @dataProvider engines
	 */
	public function testAWordInABlockDoesNotChangeTheOrderOfOtherRows($engine)
	{
		if(!e107::getDb()->gen('ALTER TABLE `#search_hide_probe` ENGINE='.$engine) && e107::getDb()->getLastErrorNumber())
		{
			$this->markTestSkipped('This server cannot build a FULLTEXT index on '.$engine.'.');
		}

		$this->haveRows(array(
			1 => array('First entry', 'Opening pelicanword closing'),
			2 => array('Second entry', 'Opening narwhalword closing'),
			3 => array('Third entry', 'Opening [hide]pelicanword[/hide] closing'),
		));

		self::assertSame(array(1, 2), $this->found('pelicanword narwhalword', 1));
		self::assertSame(array(1, 2), $this->found('pelicanw* narwhalw*', 1));
		self::assertSame(1, count(array_unique($this->weights)));
	}

	/**
	 * @dataProvider engines
	 */
	public function testARowWithMoreOfTheWordsComesFirst($engine)
	{
		if(!e107::getDb()->gen('ALTER TABLE `#search_hide_probe` ENGINE='.$engine) && e107::getDb()->getLastErrorNumber())
		{
			$this->markTestSkipped('This server cannot build a FULLTEXT index on '.$engine.'.');
		}

		$this->haveRows(array(
			1 => array('First entry', 'Opening narwhalword closing'),
			2 => array('Second entry', 'Opening narwhalword and a grey pelicanword closing'),
			3 => array('Pelicanword entry', 'Opening narwhalword closing'),
		));

		self::assertSame(array(3, 2, 1), $this->found('pelicanword narwhalword', 1));
		self::assertSame(array(2, 1, 3), $this->found('+narwhalword "grey pelicanword"', 1));
	}

	/**
	 * @dataProvider engines
	 */
	public function testAWordInABlockDoesNotChangeTheWeightOfARowWithAWordRatedDown($engine)
	{
		if(!e107::getDb()->gen('ALTER TABLE `#search_hide_probe` ENGINE='.$engine) && e107::getDb()->getLastErrorNumber())
		{
			$this->markTestSkipped('This server cannot build a FULLTEXT index on '.$engine.'.');
		}

		$rows = array(1 => array('First entry', 'Opening pelicanword narwhalword closing'));

		for($id = 2; $id < 20; $id++)
		{
			$rows[$id] = array('Another entry', $id < 12 ? 'Opening [hide]narwhalword[/hide]' : 'Opening');
		}

		$this->haveRows($rows);
		self::assertSame(array(1), $this->found('pelicanword ~narwhalword', 1));
		$weights = $this->weights;

		e107::getDb()->gen("UPDATE `#search_hide_probe` SET probe_text = 'Opening [hide]narwhalword pelicanword[/hide]' WHERE probe_id BETWEEN 2 AND 11");
		self::assertSame(array(1), $this->found('pelicanword ~narwhalword', 1));
		self::assertSame($weights, $this->weights);
	}

	/**
	 * @dataProvider engines
	 */
	public function testPunctuationInTheSearchKeepsItsResults($engine)
	{
		if(!e107::getDb()->gen('ALTER TABLE `#search_hide_probe` ENGINE='.$engine) && e107::getDb()->getLastErrorNumber())
		{
			$this->markTestSkipped('This server cannot build a FULLTEXT index on '.$engine.'.');
		}

		$this->haveRows(array(
			1 => array('First entry', 'Opening narwhalword closing'),
			2 => array('Second entry', 'Opening pelicanword closing'),
		));

		foreach(array('narwhalword (pelicanword zebraword)', '(narwhalword zebraword) pelicanword', '"opening narwhalword" (pelicanword zebraword)', 'narwhalword, pelicanword:', '+(narwhalword pelicanword) zebraword') as $words)
		{
			$ids = $this->found($words, 1);
			sort($ids);

			self::assertSame(array(1, 2), $ids, $words);
			self::assertGreaterThan(0, min($this->weights), $words);
		}

		self::assertContains(2, $this->found('narwhalword+ pelicanword', 1));
	}

	/**
	 * @dataProvider sortingMethods
	 */
	public function testTheWordsInFrontOfTheFirstBlockAreFound($mysqlSort)
	{
		$this->haveRows(array(
			1 => array('First entry', 'A pelicanword and a narwhalword [HIDE]otterword[/HIDE] a walrusword'),
			2 => array('Second entry', 'A pelicanword and a narwhalword [hide]something else[/hide] a walrusword'),
		));

		self::assertSame(array(1, 2), $this->found('pelicanword', $mysqlSort));
		self::assertSame(array(1, 2), $this->found('pelic*', $mysqlSort));
		self::assertSame(array(1, 2), $this->found('+pelicanword +narwhalword', $mysqlSort));
		self::assertSame(array(1, 2), $this->found('"a narwhalword"', $mysqlSort));
		self::assertSame(array(), $this->found('pelican', $mysqlSort));
		self::assertSame(array(), $this->found('+pelicanword +walrusword', $mysqlSort));
	}

	/**
	 * @dataProvider sortingMethods
	 */
	public function testMoreThanEightWordsOrASingleFieldKeepTheRowWithABlockOut($mysqlSort)
	{
		$this->haveRows(array(
			1 => array('First entry', 'A pelicanword [hide]otterword[/hide]'),
			2 => array('Second entry', 'A pelicanword'),
		));
		$eight = 'pelicanword wordone wordtwo wordthree wordfour wordfive wordsix wordseven';

		self::assertCount(2, $this->found($eight, $mysqlSort));
		self::assertSame(array(2), $this->found($eight.' wordeight', $mysqlSort));
		self::assertSame(array(2), $this->found('pelicanword', $mysqlSort, 'e_search', array('probe_text')));
	}

	public function testARequiredWordOfThreeLettersKeepsOnlyTheRowWithABlockOut()
	{
		$this->haveRows(array(
			1 => array('First entry', 'A narwhalword and a pelicanword in a zoo [hide]otterword[/hide]'),
			2 => array('Second entry', 'A narwhalword and a pelicanword in a zoo'),
		));

		self::assertSame(array(2), $this->found('+narwhalword +pelicanword +zoo', 1));
	}

	/**
	 * @dataProvider engines
	 */
	public function testWhatABlockHoldsChangesNoAnswer($engine)
	{
		if(!e107::getDb()->gen('ALTER TABLE `#search_hide_probe` ENGINE='.$engine) && e107::getDb()->getLastErrorNumber())
		{
			$this->markTestSkipped('This server cannot build a FULLTEXT index on '.$engine.'.');
		}

		$this->haveRows(array(
			1 => array('Greyseal entry', 'Open'),
			2 => array('Third entry', 'A cat, a caf&eacute;, a café and a pelicanword [hide]otterword narwhalword cat caf[/hide] then a walrusword'),
			3 => array('Third entry', 'A cat, a caf&eacute;, a café and a pelicanword [hide]nothing of the kind is in here[/hide] then a walrusword'),
		));

		foreach(array(1, 0) as $mysqlSort)
		{
			foreach(array('otterword', 'pelicanword', 'pelicanword otterword', 'cat otterword', 'caf', 'cat', '+cat otterword', '+pelicanword +otterword', '+pelicanword otterword', '+pelicanword -otterword', 'greyseal otterword', 'otter*', 'pelic* narw*', 'walrusword', 'pelicanword walrusword', '"pelicanword otterword"', '"a pelicanword" cat', 'third -narwhalword') as $words)
			{
				$found = $this->found($words, $mysqlSort);
				$weights = array_combine($found, $this->weights);

				self::assertSame(in_array(3, $found), in_array(2, $found), $words);
				self::assertSame(isset($weights[3]) ? $weights[3] : null, isset($weights[2]) ? $weights[2] : null, $words);
			}
		}
	}

	/**
	 * @return array[]
	 */
	public function engines()
	{
		return array(array('MyISAM'), array('InnoDB'));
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
