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
		$this->haveNewsItemsAroundTheirDates($this->marker, array('news_meta_keywords' => $this->marker));

		$this->assertSame(array($this->marker.'-current'), $this->relatedTitles($this->marker, 10));
	}

	public function testARelatedListForSeveralKeywordsShowsOnlyItemsInsideTheirDates()
	{
		$this->haveNewsItemsAroundTheirDates($this->marker, array('news_meta_keywords' => $this->marker));

		$this->assertSame(array($this->marker.'-current'), $this->relatedTitles($this->marker.','.uniqid('other', false), 10));
	}

	public function testTheActiveTreeKeepsItsConditionsAroundACallersAlternatives()
	{
		$this->haveNewsItemsAroundTheirDates($this->marker, array('news_meta_keywords' => $this->marker));

		/** @var e_news_tree $tree */
		$tree = e107::getObject('e_news_tree');
		$rows = $tree->loadJoinActive(0, true, array(
			'db_where' => "n.news_meta_keywords = '".$this->marker."' OR n.news_meta_keywords = 'unused'",
		))->toArray();

		$this->assertSame(array($this->marker.'-current'), array_column($rows, 'news_title'));
	}

	public function testARelatedListAskedForNoItemsShowsNone()
	{
		$this->haveNewsItemsAroundTheirDates($this->marker, array('news_meta_keywords' => $this->marker));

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
		$this->haveNewsItemsAroundTheirDates($this->marker, array('news_meta_keywords' => $this->marker));

		$links = new news_sitelink();
		$titles = array_column((array) $links->last_ten(), 'link_name');

		$this->assertContains($this->marker.'-current', $titles);
		$this->assertNotContains($this->marker.'-scheduled', $titles);
		$this->assertNotContains($this->marker.'-ended', $titles);
		$this->assertNotContains($this->marker.'-noone', $titles);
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
}
