<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Covers the front-end search page, whose results caption is assembled in
 * search.php itself rather than in any handler.
 */
class searchTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Helper\SearchPage;
	use \Test\NewsRows;

	/** The word in the title of every news item the offset test plants. */
	const OFFSET_QUERY = 'zzoffsetprobezz';

	protected function _before()
	{
		e107::coreLan('search');
	}

	protected function _after()
	{
		$this->removeNewsItems();
	}

	/**
	 * @return array
	 */
	public function offsetsThatAreNoPage()
	{
		return array(
			'negative'     => array('-5'),
			'not a number' => array('abc'),
		);
	}

	/**
	 * @dataProvider offsetsThatAreNoPage
	 * @param string $offset what $_GET['r'] holds
	 */
	public function testAnOffsetThatIsNoPageStartsAPhpSortedSearchAtItsFirstResult($offset)
	{
		for($i = 1; $i <= 3; $i++)
		{
			$this->haveNewsItem(self::OFFSET_QUERY.' '.$i);
		}

		$page = $this->renderSearchPage('news', self::phpSortedSeed(), array('q' => self::OFFSET_QUERY, 'r' => $offset));

		self::assertSame(3, $this->searchPageXPath($page)->query("//ul[@id='search-results-news']/li")->length, "The results must start at the first one, with nothing before it.\n".$page);
		self::assertStringContainsString(LAN_SEARCH_11.' 1 - 3 '.LAN_SEARCH_12.' 3', $page, "The caption must count from the first result.\n".$page);
	}
}
