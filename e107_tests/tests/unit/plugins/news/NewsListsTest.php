<?php

/**
 * The related list, the last ten news links and the active tree under them show only items {@see e_news_item::load()} would give, and the related list matches keywords as written.
 */
class NewsListsTest extends \Codeception\Test\Unit
{
	use \Test\NewsRows;

	/** @var string */
	private $marker;

	protected function _before()
	{
		require_once(e_PLUGIN.'news/e_related.php');
		require_once(e_PLUGIN.'news/e_sitelink.php');

		$this->marker = uniqid('NewsListsTest', false);
	}

	protected function _after()
	{
		$this->removeNewsItems();
	}

	public function testTheRelatedListShowsOnlyItemsInsideTheirDates()
	{
		$this->haveItemsAroundTheirDates();

		$this->assertSame(array($this->marker.'-current'), $this->relatedTitles($this->marker, 10));
	}

	public function testARelatedListForSeveralKeywordsShowsOnlyItemsInsideTheirDates()
	{
		$this->haveItemsAroundTheirDates();

		$this->assertSame(array($this->marker.'-current'), $this->relatedTitles($this->marker.','.uniqid('other', false), 10));
	}

	public function testTheActiveTreeKeepsItsConditionsAroundACallersAlternatives()
	{
		$this->haveItemsAroundTheirDates();

		/** @var e_news_tree $tree */
		$tree = e107::getObject('e_news_tree');
		$rows = $tree->loadJoinActive(0, true, array(
			'db_where' => "n.news_meta_keywords = '".$this->marker."' OR n.news_meta_keywords = 'unused'",
		))->toArray();

		$this->assertSame(array($this->marker.'-current'), array_column($rows, 'news_title'));
	}

	public function testARelatedListAskedForNoItemsShowsNone()
	{
		$this->haveItemsAroundTheirDates();

		$this->assertSame(array(), $this->relatedTitles($this->marker, 0));
	}

	public function testARelatedKeywordHoldingPatternCharactersMatchesAsWritten()
	{
		$keyword = '+'.$this->marker.'.(';
		$this->haveNewsItem($this->marker.'-written', array('news_meta_keywords' => $keyword));

		$this->assertSame(array($this->marker.'-written'), $this->relatedTitles($keyword, 10));
	}

	public function testTheLastTenNewsLinksShowOnlyItemsInsideTheirDates()
	{
		$this->haveItemsAroundTheirDates();

		$links = new news_sitelink();
		$titles = array_column((array) $links->last_ten(), 'link_name');

		$this->assertContains($this->marker.'-current', $titles);
		$this->assertNotContains($this->marker.'-scheduled', $titles);
		$this->assertNotContains($this->marker.'-ended', $titles);
	}

	/**
	 * @param string $tags the comma-separated keywords to relate to
	 * @param int $limit the most items the list may show
	 * @return string[] the titles of the items related to those keywords
	 */
	private function relatedTitles($tags, $limit)
	{
		$related = new news_related();

		return array_column((array) $related->compile($tags, array('current' => 0, 'limit' => $limit)), 'title');
	}

	/**
	 * Plants an item inside its dates, one before its start date and one after its end date, newer than any other and keyed by the marker.
	 *
	 * @return void
	 */
	private function haveItemsAroundTheirDates()
	{
		$columns = array('news_meta_keywords' => $this->marker, 'news_datestamp' => time() + 3600);

		$this->haveNewsItem($this->marker.'-current', $columns);
		$this->haveNewsItem($this->marker.'-scheduled', array('news_start' => time() + 86400) + $columns);
		$this->haveNewsItem($this->marker.'-ended', array('news_end' => time() - 86400) + $columns);
	}
}
