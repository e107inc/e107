<?php

/**
 * The related list under a page matches other pages on whole keywords as stored, and lists only pages the visitor may read.
 */
class PageRelatedTest extends \Test\Unit
{
	use \Test\CoreColumns;
	use \Test\PageRows;

	/** @var int a userclass the runtime user is not a member of */
	private $absentClass = 42;

	/** @var string */
	private $marker;

	/** @var int the datestamp of the newest page a test plants */
	private $newest;

	protected function _before()
	{
		require_once(e_PLUGIN.'page/includes/pageHelper.php');
		require_once(e_PLUGIN.'page/e_related.php');

		$this->haveCoreColumns('page', array('page_metaimage'));
		$this->assertNotContains((string) $this->absentClass, explode(',', USERCLASS_LIST), 'This test needs a userclass the runtime user is outside of.');

		$this->marker = uniqid('PageRelatedTest', false);
		$this->newest = time() + 3600;
	}

	protected function _after()
	{
		$this->dropCoreColumns();
		e107::setRegistry('core/form/related');

		$this->removePages();
	}

	public function testAKeywordHoldingPatternCharactersMatchesAsWritten()
	{
		$keyword = '+'.$this->marker.'.(';
		$this->haveKeywordedPage('written', $keyword);

		$this->assertSame(array($this->marker.'-written'), $this->relatedTitles($keyword));
	}

	public function testAKeywordMatchesOnlyPagesCarryingItInFull()
	{
		$this->haveKeywordedPage('written', $this->marker.'.js');
		$this->haveKeywordedPage('lookalike', $this->marker.'xjs');

		$this->assertSame(array($this->marker.'-written'), $this->relatedTitles($this->marker.'.js'));
	}

	public function testAStoredKeywordMatchesAlsoForAVisitorWhoMayNotPostHtml()
	{
		$keyword = $this->marker.'&#036;';
		$this->haveKeywordedPage('priced', $keyword);

		$titles = $this->withPostClasses(e_UC_NOBODY, e_UC_NOBODY, function () use ($keyword)
		{
			return $this->relatedTitles($keyword);
		});

		$this->assertSame(array($this->marker.'-priced'), $titles);
	}

	public function testSeveralKeywordsListOnlyPagesTheVisitorMayRead()
	{
		$other = uniqid('other', false);
		$this->haveKeywordedPage('first', $this->marker);
		$current = $this->haveKeywordedPage('current', $other, 0, 1);
		$this->haveKeywordedPage('second', $other, 0, 2);
		$this->haveKeywordedPage('restricted', $other, $this->absentClass);

		$this->assertSame(array($this->marker.'-first', $this->marker.'-second'), $this->relatedTitles($this->marker.','.$other, $current));
	}

	public function testAPasswordProtectedPageIsLeftOutOfTheList()
	{
		$this->haveKeywordedPage('open', $this->marker);
		$this->haveKeywordedPage('protected', $this->marker, 0, 1, array('page_password' => 'pw'));
		$this->haveKeywordedPage('spaced', $this->marker, 0, 2, array('page_password' => ' '));

		$this->assertSame(array($this->marker.'-open'), $this->relatedTitles($this->marker));
	}

	public function testTheRenderedListRelatesNoPageThroughAnEmptyKeyword()
	{
		$this->haveKeywordedPage('shared', $this->marker);
		$this->haveKeywordedPage('unrelated', uniqid('other', false).',');

		$html = (string) e107::getForm()->renderRelated(array('types' => 'page', 'limit' => 5), $this->marker.',', array('page' => 0));

		$this->assertNotFalse(strpos($html, $this->marker.'-shared'), 'The page that shares the keyword is listed.');
		$this->assertFalse(strpos($html, $this->marker.'-unrelated'), 'A page that shares only an empty keyword is not.');
	}

	public function testTheRenderedListKeepsTheTypesItWasAskedForWhenGivenNoLimit()
	{
		$this->haveKeywordedPage('listed', $this->marker);

		$html = (string) e107::getForm()->renderRelated(array('types' => 'page'), $this->marker, array('page' => 0));

		$this->assertNotFalse(strpos($html, $this->marker.'-listed'));
	}

	public function testTheRenderedListExpandsShortcodesInASummaryAnAdministratorWrote()
	{
		$this->haveKeywordedPage('summarised', $this->marker, 0, 0, array('page_metadscr' => 'by {SITENAME}', 'page_author' => 1));

		$html = (string) e107::getForm()->renderRelated(array('types' => 'page'), $this->marker, array('page' => 0), array('start' => '', 'item' => '<p>{RELATED_SUMMARY}</p>', 'end' => ''));

		$this->assertStringContainsString('<p>by ', $html);
		$this->assertStringNotContainsString('{SITENAME}', $html);
	}

	/**
	 * @param string $tags the comma-separated keywords to relate to, as the page being read stores them
	 * @param int $current page_id of the page being read
	 * @return string[] the titles of the pages related to those keywords, newest first
	 */
	private function relatedTitles($tags, $current = 0)
	{
		$related = new page_related();

		return array_column((array) $related->compile($tags, array('current' => $current, 'limit' => 10)), 'title');
	}

	/**
	 * @param string $name how the test finds the page again
	 * @param string $keywords the page's stored keywords
	 * @param int $class who may read it
	 * @param int $age how many seconds older than the newest planted page it is
	 * @param array $columns further page columns
	 * @return int page_id
	 */
	private function haveKeywordedPage($name, $keywords, $class = 0, $age = 0, array $columns = array())
	{
		return $this->havePage($this->marker.'-'.$name, array_merge(array(
			'page_metakeys'  => $keywords,
			'page_class'     => (string) $class,
			'page_datestamp' => $this->newest - $age,
		), $columns));
	}
}
