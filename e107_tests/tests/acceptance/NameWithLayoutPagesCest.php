<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The name of a link, the caption of a custom menu and a short description show icons and layout, and nothing else, on every page that prints them.
 */
class NameWithLayoutPagesCest
{
	const ICONS = 'k7n <i class="fa fa-tea" aria-hidden="true"></i><svg viewBox="0 0 9 9"><path d="M1 1h7"/></svg> <button type="button" data-id="7">Tea</button>';

	const SHOWN = 'k7n <i class="fa fa-tea" aria-hidden="true"></i><svg viewbox="0 0 9 9"><path d="M1 1h7"></path></svg> <span>Tea</span>';

	const OLDER = 'k7n <img alt=&quot;x&quot;&#039; onmouseover=go() y&quot; src=&quot;/tea.png&quot;><b class=&quot;k7n&quot; ontoggle=go()>Milk</b><svg onload=go()></svg>';

	/** @var string|null the plugin a test installed */
	private $plugin = null;

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->deleteAppFile(self::templates('chapter'));
		$I->deleteAppFile(self::templates('page'));
		$I->dropThemeFixtures();

		if($this->plugin !== null)
		{
			$I->dropPluginInstall($this->plugin);
			$this->plugin = null;
		}

		$I->dropPluginProbe();
	}

	public function aLinkInTheNavigation(AcceptanceTester $I)
	{
		$I->haveSiteTheme('bootstrap5');

		$this->haveLink($I, '<i class="fa fa-tea" aria-hidden="true"></i><b data-id="7">Tea</b>');
		$this->haveLink($I, '<i class=&quot;fa&quot; aria-label=&quot;Tea&quot;></i><b data-id=&quot;8&quot;>Tea</b>');
		$this->haveLink($I, '<img alt=&quot;x&quot;&#039; onmouseover=go() y&quot;><b class=&quot;k7n&quot;>Milk</b>');
		$this->haveLink($I, '<span class="chat" onclick="openChat()">Chat</span>');
		$I->amOnPage('/news.php');
		$I->seeInSource('<i class="fa fa-tea" aria-hidden="true"></i><b>Tea</b>');
		$I->seeInSource('<i class="fa" aria-label="Tea"></i><b>Tea</b>');
		$I->see('Milk', 'a b.k7n');
		$I->dontSeeElement('[onmouseover="go()"]');
		$I->see('Chat', 'a span.chat');
		$I->dontSeeElement('[onclick^="openChat"]');
		$I->seeInDatabase('e107_links', array('link_name' => '<span class="chat" onclick="openChat()">Chat</span>'));
	}

	public function theCaptionOfACustomMenu(AcceptanceTester $I)
	{
		$I->haveSiteTheme('bootstrap3');

		$having = function ($caption) use ($I)
		{
			$name = uniqid('k7n-', false);
			$page = $I->haveInDatabase('e107_page', \Test\Rows::page(array('page_title' => '', 'page_sef' => '', 'menu_name' => $name, 'menu_title' => $caption, 'menu_text' => 'words', 'menu_class' => 0)));
			$I->haveInDatabase('e107_menus', \Test\Rows::menu(array('menu_name' => $name, 'menu_path' => $page, 'menu_location' => 1)));

			return array('/news.php');
		};

		$this->seeEachTextOn($I, $having);

		$having('k7n frame <iframe class="k7n" src="https://www.youtube.com/embed/tea"></iframe>');
		$I->amOnPage('/news.php');
		$I->see('k7n frame');
		$I->dontSeeElement('iframe.k7n');
	}

	public function theDescriptionOfAForum(AcceptanceTester $I)
	{
		$I->haveForumPluginInstalled();
		$I->haveSiteTheme('bootstrap5');

		$this->seeEachTextOn($I, function ($description) use ($I)
		{
			$parent = $I->haveForum('k7n parent', uniqid('k7n-', false), 0, 0);
			$forum = $I->haveForum('k7n forum', uniqid('k7n-', false), $parent, 0);
			$I->updateInDatabase('e107_forum', array('forum_description' => $description), array('forum_id' => $forum));
			$I->purgeForumPermCache();

			return array('/e107_plugins/forum/forum.php');
		});

		$I->purgeForumPermCache();
		$I->dropForumProbe();
	}

	public function theDescriptionInTheForumsAdminList(AcceptanceTester $I)
	{
		$I->haveForumPluginInstalled();
		$I->loginAsAdmin();

		$this->seeEachTextOn($I, function ($description) use ($I)
		{
			$parent = $I->haveForum('k7n parent', uniqid('k7n-', false), 0, 0);
			$I->updateInDatabase('e107_forum', array('forum_description' => $description), array('forum_id' => $parent));

			return array('/e107_plugins/forum/forum_admin.php?mode=main&action=list');
		});

		$I->dropForumProbe();
	}

	/**
	 * @example { "book": 1, "chapter": 0, "page": "/page.php" }
	 * @example { "book": 1, "chapter": 0, "page": "/page.php?bk=" }
	 * @example { "book": 0, "chapter": 1, "page": "/page.php?bk=" }
	 * @example { "book": 0, "chapter": 1, "page": "/page.php?ch=" }
	 * @example { "book": 1, "chapter": 0, "page": "/page.php?id=" }
	 * @example { "book": 0, "chapter": 1, "page": "/page.php?id=" }
	 */
	public function theDescriptionOfABookOrAChapter(AcceptanceTester $I, \Codeception\Example $example)
	{
		$I->haveSiteTheme('voux');
		$I->haveSitePrefUntilAfter('listBooks', '1');
		$I->haveSitePrefUntilAfter('listBooksTemplate', 'k7n');
		$I->writeAppFile(self::templates('chapter'), '<?php $CHAPTER_TEMPLATE[\'k7n\'] = array('
			.'\'listBooks\' => array(\'start\' => \'\', \'item\' => \'<div>{BOOK_DESCRIPTION}</div>\', \'end\' => \'\'),'
			.'\'listChapters\' => array(\'caption\' => \'\', \'start\' => \'<div>{BOOK_DESCRIPTION}</div>\', \'item\' => \'<div>{BOOK_DESCRIPTION}</div><p>{CHAPTER_DESCRIPTION}</p>\', \'end\' => \'\'),'
			.'\'listPages\' => array(\'caption\' => \'\', \'start\' => \'<p>{CHAPTER_DESCRIPTION}</p>\', \'item\' => \'\', \'end\' => \'\'));');
		$I->writeAppFile(self::templates('page'), '<?php $PAGE_TEMPLATE[\'k7n\'] = array(\'start\' => \'\', \'body\' => \'<div>{BOOK_DESCRIPTION}</div><p>{CHAPTER_DESCRIPTION}</p><p>{PAGE_CHAPTER_DESCRIPTION}</p>\', \'end\' => \'\');');

		$this->seeEachTextOn($I, function ($description) use ($I, $example)
		{
			$row = array('chapter_name' => 'k7n', 'chapter_template' => 'k7n');
			$book = $I->haveInDatabase('e107_page_chapters', \Test\Rows::chapter(array('chapter_sef' => uniqid('k7n-', false), 'chapter_meta_description' => $example['book'] ? $description : '') + $row));
			$chapter = $I->haveInDatabase('e107_page_chapters', \Test\Rows::chapter(array('chapter_sef' => uniqid('k7n-', false), 'chapter_parent' => $book, 'chapter_meta_description' => $example['chapter'] ? $description : '') + $row));
			$page = $I->haveInDatabase('e107_page', \Test\Rows::page(array('page_title' => 'k7n', 'page_sef' => uniqid('k7n-', false), 'page_chapter' => $chapter, 'page_template' => 'k7n', 'page_class' => 0)));
			$ids = array('bk=' => $book, 'ch=' => $chapter, 'id=' => $page);
			$key = (string) substr($example['page'], -3);

			return array($example['page'].(isset($ids[$key]) ? $ids[$key] : ''));
		});
	}

	public function theDescriptionOfADownloadCategory(AcceptanceTester $I)
	{
		$this->plugin = 'download';
		$I->havePluginInstalled('download');

		$this->seeEachTextOn($I, function ($description) use ($I)
		{
			$category = $I->haveInDatabase('e107_download_category', \Test\Rows::downloadCategory(array('download_category_name' => 'k7n parent', 'download_category_sef' => uniqid('k7n-', false))));
			$below = $I->haveInDatabase('e107_download_category', \Test\Rows::downloadCategory(array('download_category_name' => 'k7n category', 'download_category_sef' => uniqid('k7n-', false), 'download_category_parent' => $category, 'download_category_description' => $description)));
			$I->haveInDatabase('e107_download', \Test\Rows::download(array('download_name' => uniqid('k7n-', false), 'download_sef' => uniqid('k7n-', false), 'download_category' => $below, 'download_active' => 1, 'download_class' => 0, 'download_visible' => 0)));

			return array('/e107_plugins/download/download.php', '/e107_plugins/download/download.php?action=list&id='.$category);
		});
	}

	public function theTextOfANewsletter(AcceptanceTester $I)
	{
		$this->plugin = 'newsletter';
		$I->havePluginInstalled('newsletter');
		$I->loginAsAdmin();

		$this->seeEachTextOn($I, function ($text) use ($I)
		{
			$row = array('newsletter_datestamp' => time(), 'newsletter_title' => 'k7n letter', 'newsletter_text' => $text, 'newsletter_header' => $text, 'newsletter_footer' => $text, 'newsletter_subscribers' => '', 'newsletter_parent' => 0, 'newsletter_flag' => 0, 'newsletter_issue' => '');
			$newsletter = $I->haveInDatabase('e107_newsletter', $row);
			$issue = $I->haveInDatabase('e107_newsletter', array('newsletter_parent' => $newsletter, 'newsletter_flag' => 1) + $row);

			return array('/e107_plugins/newsletter/nl_archive.php?show.'.$newsletter.'.'.$issue);
		});
	}

	/**
	 * @param string $name
	 * @return string the path of that template in a theme that brings none
	 */
	private static function templates($name)
	{
		return 'e107_themes/voux/templates/'.$name.'_template.php';
	}

	private function haveLink(AcceptanceTester $I, $name)
	{
		$I->haveInDatabase('e107_links', array('link_name' => $name, 'link_url' => 'news.php', 'link_description' => '', 'link_button' => '', 'link_category' => 1, 'link_order' => 90, 'link_parent' => 0, 'link_open' => 0, 'link_class' => 0, 'link_function' => '', 'link_sefurl' => '', 'link_rel' => '', 'link_owner' => ''));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param Closure          $having given a stored text, makes what carries it and returns the pages that print it
	 */
	private function seeEachTextOn(AcceptanceTester $I, Closure $having)
	{
		foreach(array(self::ICONS, str_replace('"', '&quot;', self::ICONS)) as $stored)
		{
			foreach($having($stored) as $page)
			{
				$I->amOnPage($page);
				$I->seeInSource(self::SHOWN);
			}
		}

		foreach($having(self::OLDER) as $page)
		{
			$I->amOnPage($page);
			$I->see('Milk', 'b.k7n');
			$I->seeInSource('</html>');
			$I->dontSeeElement('[onload="go()"]');
			$I->dontSeeElement('[onmouseover="go()"]');
			$I->dontSeeElement('[ontoggle]');
		}
	}
}
