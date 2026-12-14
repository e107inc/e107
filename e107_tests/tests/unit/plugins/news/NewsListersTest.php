<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Everything that lists, counts or dates news items outside the news pages shows only the items a news page would show.
 */
class NewsListersTest extends \Test\Unit
{
	use \Test\NewsRows;

	/** @var string */
	private $marker;

	/** @var int[] news_id by current, scheduled, ended and noone */
	private $ids;

	/** @var int */
	private $category = 0;

	protected function _before()
	{
		$this->marker = uniqid('NewsListersTest', false);
		$this->ids = $this->haveNewsItemsAroundTheirDates($this->marker, array('news_render_type' => '2,3,5'));

		$this->clearMenuCaches();
	}

	protected function _after()
	{
		$this->clearMenuCaches();

		if($this->category)
		{
			e107::getDb()->createQueryBuilder()->delete('news_category')->where('category_id', $this->category)->execute();
			$this->category = 0;
		}

		$this->removeNewsItems();
	}

	public function testTheNewsSearchFindsOnlyTheItemsANewsPageShows()
	{
		$this->assertSame(array('current'), $this->markedIn(implode(' ', $this->searchTitles())));
	}

	public function testTheNewsSearchBindsTheValuesOfItsVisibilityRule()
	{
		require_once(e_HANDLER.'search_class.php');
		require_once(e_PLUGIN.'news/e_search.php');

		$area = new news_search('');

		$unbound = preg_replace('/:[a-z]+\d+/', ':p', (string) $area->where(array()));

		$this->assertSame(0, preg_match('/\d{3,}/', $unbound), 'A date or a class id written into the SQL text rather than bound: '.$unbound);
	}

	public function testTheNewsSearchFindsAnItemOpenToSeveralClassesForAMemberOfAnyOfThem()
	{
		$this->assertNotContains('252', explode(',', USERCLASS_LIST), 'This test needs a class list whose first entry the runtime user is outside of.');
		$this->haveNewsItem($this->marker.'-several', array('news_class' => '252,253'));

		$this->assertContains($this->marker.'-several', $this->searchTitles());
	}

	public function testTheOtherNewsMenuShowsOnlyTheItemsANewsPageShows()
	{
		$this->assertSame(array('current'), $this->markedIn(e107::getMenu()->renderMenu('news', 'other_news_menu', '', true)));
	}

	public function testTheSecondOtherNewsMenuShowsOnlyTheItemsANewsPageShows()
	{
		$this->assertSame(array('current'), $this->markedIn(e107::getMenu()->renderMenu('news', 'other_news2_menu', '', true)));
	}

	public function testListNewItemsShowsOnlyTheItemsANewsPageShowsAsRecent()
	{
		$this->assertSame(array('current'), $this->markedIn($this->listNewHeadings('recent_page')));
	}

	public function testListNewItemsShowsOnlyTheItemsANewsPageShowsAsNew()
	{
		$this->assertSame(array('current'), $this->markedIn($this->listNewHeadings('new_page')));
	}

	public function testTheNewsSitemapListsOnlyTheItemsANewsPageShows()
	{
		require_once(e_PLUGIN.'news/e_gsitemap.php');

		$sitemap = new news_gsitemap();

		$this->assertSame(array('current'), $this->markedIn(implode(' ', array_column($sitemap->import(), 'name'))));
	}

	public function testTheItemModelLoadsOnlyTheItemsANewsPageShows()
	{
		$loaded = array();
		foreach($this->ids as $name => $id)
		{
			$item = new e_news_item();
			$item->load($id, true);
			if((int) $item->get('news_id') === $id)
			{
				$loaded[] = $name;
			}
		}

		$this->assertSame(array('current'), $loaded);
	}

	public function testTheActiveCategoriesCountOnlyTheItemsANewsPageShows()
	{
		$this->haveNewsItemsAroundTheirDates($this->marker.'-in', array('news_category' => $this->haveCategory()));

		$tree = new e_news_category_tree();
		$counts = array_column($tree->loadActive(true)->toArray(), 'category_news_count', 'category_id');

		$this->assertSame(1, (int) $counts[$this->category]);
	}

	public function testTheNewsCategoriesListShowsOnlyTheItemsANewsPageShows()
	{
		$this->haveNewsItemsAroundTheirDates($this->marker.'-in', array('news_category' => $this->haveCategory()));

		$this->assertSame(array('current'), $this->markedIn(e107::getParser()->parseTemplate('{NEWS_CATEGORIES}', true), $this->marker.'-in'));
	}

	public function testTheNewsFeatureboxSourceGivesOnlyTheItemsANewsPageShows()
	{
		require_once(e_PLUGIN.'news/e_featurebox.php');

		$source = new news_featurebox();

		$this->assertSame(array('current'), $this->markedIn(implode(' ', array_column((array) $source->process(), 'title'))));
	}

	public function testTheMonthsMenuCountsOnlyTheItemsANewsPageShows()
	{
		$ids = $this->haveNewsItemsAroundTheirDates($this->marker.'-m', array('news_datestamp' => mktime(12, 0, 0, 6, 15, 2003), 'news_render_type' => '0'));
		$withHidden = e107::getMenu()->renderMenu('news', 'news_months_menu', 'year=2003 6', true);
		$this->assertNotSame('', trim($withHidden), 'the months menu showed nothing for the planted month');

		$this->removeHidden($ids);
		$this->clearMenuCaches();

		$this->assertSame(e107::getMenu()->renderMenu('news', 'news_months_menu', 'year=2003 6', true), $withHidden);
	}

	public function testTheBlogCalendarMenuLinksOnlyTheDaysOfItemsANewsPageShows()
	{
		$ids = $this->haveNewsItemsAroundTheirDates($this->marker.'-b', array('news_datestamp' => mktime(0, 0, 1, (int) date('n'), 1, (int) date('Y')), 'news_render_type' => '0'));
		$withCurrent = $this->blogCalendarMenu();
		e107::getDb()->createQueryBuilder()->delete('news')->where('news_id', $ids['current'])->execute();
		$hiddenOnly = $this->blogCalendarMenu();
		$this->removeHidden($ids);
		$none = $this->blogCalendarMenu();

		$this->assertNotSame($none, $withCurrent, 'the blog calendar menu did not link the day of an item a news page shows');
		$this->assertSame($none, $hiddenOnly);
	}

	public function testTheLoginMenuCountsOnlyTheNewItemsANewsPageShows()
	{
		$this->assertTrue(USER || ADMIN, 'The login menu counts only for a signed-in visitor, so this test needs the runtime one signed in.');
		$menuPrefs = e107::getConfig('menu');
		$before = $menuPrefs->getPref('login_menu');
		$menuPrefs->setPref('login_menu', array_merge((array) $before, array('new_news' => 1)));

		try
		{
			$withHidden = $this->loginMenuNewNews();
			$this->removeHidden($this->ids);
			$this->assertSame($this->loginMenuNewNews(), $withHidden);
		}
		finally
		{
			$menuPrefs->setPref('login_menu', $before);
		}
	}

	/**
	 * @return int the new news items the login menu counted
	 */
	private function loginMenuNewNews()
	{
		global $sc_style;
		$found = $sc_style;
		e107::setRegistry('login_menu_data', null);

		try
		{
			e107::getMenu()->renderMenu('login_menu', 'login_menu', '', true);
		}
		finally
		{
			$sc_style = $found;
		}

		$data = e107::getRegistry('login_menu_data');

		$this->assertArrayHasKey('new_news', (array) $data, 'the login menu did not count new news');

		return (int) $data['new_news'];
	}

	/**
	 * @return string the blog calendar menu for the current month, built afresh
	 */
	private function blogCalendarMenu()
	{
		$this->clearMenuCaches();

		return e107::getMenu()->renderMenu('blogcalendar_menu', 'blogcalendar_menu', '', true);
	}

	/**
	 * @param int[] $ids news_id by current, scheduled, ended and noone
	 * @return void
	 */
	private function removeHidden(array $ids)
	{
		e107::getDb()->createQueryBuilder()->delete('news')->whereIn('news_id', array($ids['scheduled'], $ids['ended'], $ids['noone']))->execute();
	}

	/**
	 * @return int category_id of a category this test plants and takes away again
	 */
	private function haveCategory()
	{
		$this->category = (int) e107::getDb()->createQueryBuilder()->insert('news_category')->insertGetId(array(
			'category_name'             => $this->marker,
			'category_sef'              => strtolower($this->marker),
			'category_meta_description' => '',
		));
		$this->assertNotEmpty($this->category, 'could not plant the news category this test needs');

		return $this->category;
	}

	/**
	 * @return string[] the planted titles the news search area finds
	 */
	private function searchTitles()
	{
		require_once(e_HANDLER.'search_class.php');
		require_once(e_PLUGIN.'news/e_search.php');
		e107::coreLan('search');

		$area = new news_search('');
		$config = $area->config();
		$where = $area->where(array());

		$sql = e107::getDb();
		$sql->execute(
			"SELECT n.news_title FROM #".$config['table']." WHERE ".$where->getSql()." n.news_title LIKE :marker",
			array_merge($where->getParameters(), array('marker' => $this->marker.'-%'))
		);

		$titles = array();
		while($row = $sql->fetch())
		{
			$titles[] = $row['news_title'];
		}

		return $titles;
	}

	/**
	 * @param string $mode recent_page or new_page
	 * @return string every heading the news section of List New Items gave in that mode
	 */
	private function listNewHeadings($mode)
	{
		require_once(e_PLUGIN.'list_new/list_class.php');
		require_once(e_PLUGIN.'list_new/section/list_news.php');

		$list = new listclass();
		$list->mode = $mode;
		$list->list_pref = array($mode.'_icon_default' => '', $mode.'_icon_use' => '', $mode.'_char_heading' => '');
		$list->settings = array('icon' => '', 'caption' => '', 'open' => '1', 'amount' => '50', 'author' => '', 'category' => '', 'date' => '');

		$section = new list_news($list);
		$data = $section->getListData();

		return implode(' ', array_column(is_array($data['records']) ? $data['records'] : array(), 'heading'));
	}

	/**
	 * @param string $text
	 * @param string|null $marker the planted set's marker, when not the one every test plants
	 * @return string[] the planted items named in $text, as current, scheduled, ended or noone, sorted
	 */
	private function markedIn($text, $marker = null)
	{
		preg_match_all('/'.preg_quote(($marker === null) ? $this->marker : $marker, '/').'-(current|scheduled|ended|noone)/', (string) $text, $matches);

		$named = array_values(array_unique($matches[1]));
		sort($named);

		return $named;
	}

	/**
	 * @return void
	 */
	private function clearMenuCaches()
	{
		e107::getCache()->clear('nq_othernews');
		e107::getCache()->clear('nq_othernews2');
		e107::getCache()->clear('nq_news_categories_sc');
		e107::getCache()->clear('nq_news_months_menu_');
		e107::getCache()->clear('nq_news_blogacalendar_menu_');
	}
}
