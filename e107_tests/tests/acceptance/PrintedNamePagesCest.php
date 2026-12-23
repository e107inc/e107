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

	const PRINTED = 'k7n Tom\'s "tea" &amp; <b>more</b>';

	const OLDER = 'k7n <b title=&quot;x ontoggle=go() y&quot; ontoggle=go()>:-) [b]a[/b]</b><svg onload=go()></svg>';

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
	 * @example { "theme": "bootstrap3" }
	 * @example { "theme": "bootstrap5" }
	 */
	public function theBookPagesNameTheirBooksAndChapters(AcceptanceTester $I, \Codeception\Example $example)
	{
		$I->haveSiteTheme($example['theme']);
		$I->haveSitePrefUntilAfter('listBooks', 1);
		$I->haveSitePrefUntilAfter('listBooksTemplate', 'default');

		$this->seeEachNameOn($I, function ($name) use ($I)
		{
			$page = $this->havePage($I, array('book' => $name, 'chapter' => $name, 'page' => $name));
			$chapter = $I->grabFromDatabase('e107_page', 'page_chapter', array('page_id' => $page));
			$I->updateInDatabase('e107_page_chapters', array('chapter_template' => 'default'), array('chapter_name' => $name));

			return array('/page.php?bk='.$I->grabFromDatabase('e107_page_chapters', 'chapter_parent', array('chapter_id' => $chapter)), '/page.php?ch='.$chapter, '/page.php');
		});
	}

	public function theNavigationNamesPagesChaptersAndCategories(AcceptanceTester $I)
	{
		$I->haveSiteTheme('bootstrap5');

		foreach(array('page::pageNav', 'news::news_category_list') as $n => $function)
		{
			$I->haveInDatabase('e107_links', array('link_name' => 'k7n menu', 'link_url' => '#', 'link_description' => '', 'link_button' => '', 'link_category' => 1, 'link_order' => 90 + $n, 'link_parent' => 0, 'link_open' => 0, 'link_class' => 0, 'link_function' => $function, 'link_sefurl' => '', 'link_rel' => '', 'link_owner' => ''));
		}

		$this->seeEachNameOn($I, function ($name) use ($I)
		{
			$this->havePage($I, array('book' => $name, 'chapter' => $name, 'page' => $name));
			$this->haveNewsCategory($I, $name);

			return array('/contact.php');
		}, 2);
	}

	public function theNewsNamesItsCategory(AcceptanceTester $I)
	{
		$this->seeEachNameOn($I, function ($name) use ($I)
		{
			$category = $this->haveNewsCategory($I, $name);
			$news = $I->haveInDatabase('e107_news', \Test\Rows::publishedNews('k7n item', array('news_category' => $category)));

			return array('/news.php?extend.'.$news, '/news.php?list.'.$category);
		});
	}

	public function theSubmitFormOffersEachNewsCategoryByItsText(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('subnews_class', 0);
		$this->haveNewsCategory($I, self::ORDINARY);
		$this->haveNewsCategory($I, self::OLDER);
		$I->haveMember('k7nsubmitter', 'k7nsubmitterPass');
		$I->loginAsMember('k7nsubmitter', 'k7nsubmitterPass');

		$I->amOnPage('/submitnews.php');

		$I->seeInSource('>k7n Tom\'s "tea" &amp; more</option>');
		$I->seeInSource('>k7n :-) [b]a[/b]</option>');
	}

	public function theForumPagesNameEveryForum(AcceptanceTester $I)
	{
		$I->haveForumPluginInstalled();
		$I->haveSiteTheme('bootstrap5');
		$I->loginAsAdmin();

		$this->seeEachNameOn($I, function ($name) use ($I)
		{
			$parent = $I->haveForum($name, uniqid('k7n-', false), 0, 0);
			$forum = $I->haveForum($name, uniqid('k7n-', false), $parent, 0);
			$sub = $I->haveForum($name, uniqid('k7n-', false), $parent, 0, 1, 0, null, null, $forum);
			$thread = $I->haveForumThread('k7n thread', $sub, 1);
			$I->haveForumPost('words', $thread, $sub, 1);
			$I->purgeForumPermCache();

			return array(
				'/e107_plugins/forum/forum.php',
				'/e107_plugins/forum/forum_viewforum.php?id='.$forum,
				'/e107_plugins/forum/forum_viewtopic.php?id='.$thread,
				'/e107_plugins/forum/forum_post.php?f=nt&id='.$sub,
				'/userposts.php?0.forums.1',
			);
		});

		$I->purgeForumPermCache();
		$I->dropForumProbe();
	}

	public function theFaqNamesItsCategory(AcceptanceTester $I)
	{
		$this->plugins[] = 'faqs';
		$I->havePluginInstalled('faqs');
		$order = 0;

		$this->seeEachNameOn($I, function ($name) use ($I, &$order)
		{
			$category = $I->haveInDatabase('e107_faqs_info', array('faq_info_title' => $name, 'faq_info_about' => '', 'faq_info_parent' => 0, 'faq_info_class' => 0, 'faq_info_order' => ++$order, 'faq_info_icon' => '', 'faq_info_metad' => '', 'faq_info_metak' => '', 'faq_info_sef' => uniqid('k7n-', false)));
			$I->haveInDatabase('e107_faqs', array('faq_parent' => $category, 'faq_question' => 'k7n question', 'faq_answer' => 'k7n answer', 'faq_comment' => 0, 'faq_datestamp' => time(), 'faq_author' => 1, 'faq_author_ip' => '', 'faq_tags' => '', 'faq_order' => 0));

			return array('/e107_plugins/faqs/faqs.php');
		});
	}

	public function theNewsletterArchiveNamesEachNewsletter(AcceptanceTester $I)
	{
		$this->plugins[] = 'newsletter';
		$I->havePluginInstalled('newsletter');
		$I->loginAsAdmin();

		$this->seeEachNameOn($I, function ($name) use ($I)
		{
			$row = array('newsletter_datestamp' => time(), 'newsletter_title' => $name, 'newsletter_text' => '', 'newsletter_header' => '', 'newsletter_footer' => '', 'newsletter_subscribers' => '', 'newsletter_parent' => 0, 'newsletter_flag' => 0, 'newsletter_issue' => '');
			$newsletter = $I->haveInDatabase('e107_newsletter', $row);
			$issue = $I->haveInDatabase('e107_newsletter', array('newsletter_parent' => $newsletter, 'newsletter_flag' => 1) + $row);

			return array('/e107_plugins/newsletter/nl_archive.php?show.'.$newsletter, '/e107_plugins/newsletter/nl_archive.php?show.'.$newsletter.'.'.$issue);
		}, 2);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param Closure          $having given a stored name, makes what carries it and returns the pages that print it
	 * @param int              $times how often each page prints it at least
	 */
	private function seeEachNameOn(AcceptanceTester $I, Closure $having, $times = 1)
	{
		foreach($having(self::ORDINARY) as $page)
		{
			$I->amOnPage($page);
			$I->assertGreaterThanOrEqual($times, substr_count($I->grabPageSource(), self::PRINTED), $page);
		}

		foreach($having(self::OLDER) as $page)
		{
			$I->amOnPage($page);
			$I->seeElement('b[title="x ontoggle=go() y"]');
			$this->seeNoHandler($I);
		}
	}

	private function haveNewsCategory(AcceptanceTester $I, $name)
	{
		return $I->haveInDatabase('e107_news_category', array('category_name' => $name, 'category_sef' => uniqid('k7n-', false), 'category_meta_description' => '', 'category_meta_keywords' => '', 'category_manager' => 254, 'category_icon' => '', 'category_order' => 0, 'category_template' => ''));
	}

	private function seeNoHandler(AcceptanceTester $I)
	{
		$I->seeInSource('</html>');
		$I->dontSeeElement('[onload="go()"]');
		$I->dontSeeElement('[ontoggle]');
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
