<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The name of a page, a book, a chapter, a forum, a category or a user class looks the same in every place that prints it.
 */
class PrintedNamePagesCest
{
	const ORDINARY = 'k7n Tom&#039;s &quot;tea&quot; &amp; <b>more</b>';

	const PICTURE = 'k7n <img src=&quot;/tea.png&quot; title=&quot;x onload=go() y&quot;>';

	const UNFINISHED = 'k7n <b title=&quot;x';

	/** @var string[] the plugins a test installed */
	private $plugins = array();

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->dropThemeFixtures();

		foreach($this->plugins as $plugin)
		{
			$I->dropPluginInstall($plugin);
		}

		$this->plugins = array();
		$I->dropPluginProbe();
	}

	public function theBreadcrumbNamesTheBookTheChapterAndThePage(AcceptanceTester $I)
	{
		$I->haveSiteTheme('bootstrap5');

		foreach(array('book', 'chapter', 'page') as $n => $named)
		{
			$ordinary = $this->havePage($I, array($named => self::ORDINARY));
			$picture = $this->havePage($I, array($named => self::PICTURE));
			$unfinished = $this->havePage($I, array($named => self::UNFINISHED));

			$I->amOnPage('/page.php?id='.$ordinary);
			$I->seeInSource(self::ORDINARY);
			$I->see('k7n Tom\'s "tea" & more', '.breadcrumb li:nth-child('.($n + 2).')');

			$I->amOnPage('/page.php?id='.$picture);
			$I->seeElement('.breadcrumb li:nth-child('.($n + 2).') img[title="x onload=go() y"]');
			$this->seeNoHandler($I);

			$I->amOnPage('/page.php?id='.$unfinished);
			$I->see('k7n <b title="x', '.breadcrumb li:nth-child('.($n + 2).')');
			$I->seeNumberOfElements('.breadcrumb li', 4);
		}
	}

	public function theSearchFormOffersEachChapterByItsText(AcceptanceTester $I)
	{
		$I->haveTheSearchSettingsOpened();
		$this->havePage($I, array('book' => self::ORDINARY, 'chapter' => 'one'));
		$this->havePage($I, array('book' => self::UNFINISHED, 'chapter' => 'two onload=go()'));
		$this->havePage($I, array('book' => 'k7n book', 'chapter' => self::PICTURE));
		$I->resetAllCookies();

		$I->amOnPage('/search.php?t=page');

		$I->seeInSource('>k7n Tom&#039;s &quot;tea&quot; &amp; more - one</option>');
		$I->seeInSource('>k7n &lt;b title=&quot;x - two onload=go()</option>');
		$I->seeInSource('>k7n book - k7n </option>');
	}

	public function theForumNamesItsForums(AcceptanceTester $I)
	{
		$I->haveForumPluginInstalled();
		$I->haveSiteTheme('bootstrap5');

		$parent = $I->haveForum(self::PICTURE, 'k7n-parent', 0, 0);
		$forum = $I->haveForum(self::PICTURE, 'k7n-forum', $parent, 0);
		$sub = $I->haveForum(self::ORDINARY, 'k7n-sub', $parent, 0, 1, 0, null, null, $forum);
		$thread = $I->haveForumThread('k7n thread', $sub, 1);
		$I->haveForumPost('words', $thread, $sub, 1);
		$I->purgeForumPermCache();

		foreach(array('forum_viewforum.php?id='.$sub, 'forum_viewtopic.php?id='.$thread) as $page)
		{
			$I->amOnPage('/e107_plugins/forum/'.$page);
			$I->seeInSource(self::ORDINARY.'</');
			$I->seeElement('.breadcrumb img[title="x onload=go() y"]');
			$this->seeNoHandler($I);
		}

		$I->amOnPage('/e107_plugins/forum/forum.php');
		$I->seeElement('img[title="x onload=go() y"]');
		$this->seeNoHandler($I);

		$I->purgeForumPermCache();
		$I->dropForumProbe();
	}

	public function theAdminPagesNameAClass(AcceptanceTester $I)
	{
		foreach(array(171 => array(self::ORDINARY, 'k7n words'), 172 => array(self::PICTURE, self::PICTURE), 173 => array(self::UNFINISHED, 'y onload=go()')) as $id => $words)
		{
			$I->haveUserClass($id, $words[0]);
			$I->updateInDatabase('e107_userclass_classes', array('userclass_description' => $words[1]), array('userclass_id' => $id));
		}

		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/users.php?mode=main&action=add');
		$I->seeInSource(self::ORDINARY.'  (k7n words)');
		$I->see('k7n <b title="x  (y onload=go())');
		$this->seeNoHandler($I);

		$I->amOnPage('/e107_admin/notify.php');
		$I->seeInSource('>k7n Tom&#039;s &quot;tea&quot; &amp; more</option>');
		$I->seeInSource('>k7n &lt;b title=&quot;x</option>');
		$I->dontSeeInSource('onload=go() y&quot;');
	}

	public function theFrontPageListNamesAPage(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('frontpage', array(
			'254' => 'page.php?'.$this->havePage($I, array('page' => self::ORDINARY)),
			'250' => 'page.php?'.$this->havePage($I, array('page' => self::PICTURE)),
			'247' => 'page.php?'.$this->havePage($I, array('page' => self::UNFINISHED)),
			'all' => 'news.php',
		));

		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/frontpage.php');

		$I->seeInSource(': '.self::ORDINARY.'</td>');
		$I->seeElement('td img[title="x onload=go() y"]');
		$I->see('k7n <b title="x', 'td');
		$this->seeNoHandler($I);
	}

	public function theFeedPagesNameACategoryAndItsFeed(AcceptanceTester $I)
	{
		$this->plugins[] = 'rss_menu';
		$I->havePluginInstalled('rss_menu');
		$I->haveInDatabase('e107_rss', array('rss_name' => self::ORDINARY, 'rss_url' => 'k7n-1', 'rss_topicid' => '', 'rss_path' => 'k7n', 'rss_text' => self::PICTURE, 'rss_datestamp' => time(), 'rss_class' => 0, 'rss_limit' => 9));
		$I->haveInDatabase('e107_rss', array('rss_name' => self::PICTURE, 'rss_url' => 'k7n-2', 'rss_topicid' => '', 'rss_path' => 'k7n', 'rss_text' => self::ORDINARY, 'rss_datestamp' => time(), 'rss_class' => 0, 'rss_limit' => 9));

		$I->amOnPage('/e107_plugins/rss_menu/rss.php');
		$I->see('k7n Tom\'s "tea" & more');
		$I->seeNumberOfElements('img[title="x onload=go() y"]', 2);
		$this->seeNoHandler($I);

		foreach(array(self::ORDINARY, self::PICTURE, self::UNFINISHED) as $n => $name)
		{
			$I->haveInDatabase('e107_news_category', array('category_name' => $name, 'category_sef' => 'k7n-'.$n, 'category_meta_description' => '', 'category_meta_keywords' => '', 'category_manager' => 254, 'category_icon' => '', 'category_order' => 0, 'category_template' => ''));
		}

		$I->loginAsAdmin();
		$I->amOnPage('/e107_plugins/rss_menu/admin_prefs.php?mode=main&action=import');

		$I->seeInSource(self::ORDINARY.'</label>');
		$I->see('k7n <b title="x');
		$I->seeElement('label img[title="x onload=go() y"]');
		$this->seeNoHandler($I);
	}

	/**
	 * @param AcceptanceTester $I
	 */
	private function seeNoHandler(AcceptanceTester $I)
	{
		$I->seeInSource('</html>');
		$I->dontSeeElement('[onload="go()"]');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string[]         $names the stored names of its 'book', its 'chapter' and the 'page' itself
	 * @return int the id of the page
	 */
	private function havePage(AcceptanceTester $I, array $names)
	{
		$names += array('book' => 'a book', 'chapter' => 'a chapter', 'page' => 'a page');
		$book = $I->haveInDatabase('e107_page_chapters', \Test\Rows::chapter(array('chapter_parent' => 0, 'chapter_name' => $names['book'], 'chapter_sef' => uniqid('k7n-', false))));
		$chapter = $I->haveInDatabase('e107_page_chapters', \Test\Rows::chapter(array('chapter_parent' => $book, 'chapter_name' => $names['chapter'], 'chapter_sef' => uniqid('k7n-', false))));

		return $I->haveInDatabase('e107_page', \Test\Rows::page(array('page_title' => $names['page'], 'page_sef' => uniqid('k7n-', false), 'page_chapter' => $chapter)));
	}
}
