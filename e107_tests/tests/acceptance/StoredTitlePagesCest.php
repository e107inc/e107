<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A title or a name stored with markup keeps the markup on every page that shows it, and no page prints script from it.
 */
class StoredTitlePagesCest
{
	const HANDLER = 'k7t <em class=&quot;kept&quot; onclick=&quot;go()&quot;>tea</em><iframe src="/tea.html"></iframe>';

	const PICTURE = 'k7t <img src=&quot;/tea.png&quot; title=&quot;x onload=go() y&quot;>';

	/** @var string[] the plugins a test installed */
	private $plugins = array();

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();

		foreach($this->plugins as $plugin)
		{
			$I->dropPluginInstall($plugin);
		}

		$this->plugins = array();
		$I->dropPluginProbe();
	}

	public function theCommentPagesPrintATitleWithoutScript(AcceptanceTester $I)
	{
		$this->install($I, 'download');
		$news = $this->haveNews($I);
		$downloads = $this->haveDownloads($I);
		$comments = array();

		foreach($this->titles() as $title => $stored)
		{
			$comments[$title] = $I->haveInDatabase('e107_comments', \Test\Rows::comment(array(
				'comment_item_id' => $news[$title], 'comment_subject' => $stored, 'comment_author_id' => 1, 'comment_author_name' => 'admin', 'comment_datestamp' => time(), 'comment_comment' => 'words',
			)));
		}

		$I->loginAsAdmin();

		foreach($comments as $title => $id)
		{
			foreach(array('reply.news.'.$id.'.'.$news[$title], 'reply.news.0.'.$news[$title], 'reply.download.'.$id.'.'.$downloads[$title], 'reply.download.0.'.$downloads[$title]) as $reply)
			{
				$this->showsTitles($I, '/comment.php?'.$reply, array($title));
				$I->seeInTitle('k7t <');
				$I->dontSeeInTitle('onclick');
			}

			$this->showsTitles($I, '/comment.php?comment.download.'.$downloads[$title], array($title));
		}

		$this->showsTitles($I, '/e107_admin/comment.php');
		$this->showsTitles($I, '/userposts.php?0.comments.1');
	}

	public function theDownloadPagesPrintANameWithoutScript(AcceptanceTester $I)
	{
		$this->install($I, 'download');
		$downloads = $this->haveDownloads($I);
		$I->loginAsAdmin();

		foreach($downloads as $title => $id)
		{
			$this->showsTitles($I, '/e107_plugins/download/download.php?action=view&id='.$id, array($title));
			$this->showsTitles($I, '/e107_plugins/download/download.php?action=report&id='.$id, array($title));
		}

		$I->amOnPage('/e107_plugins/download/download.php?action=view&id='.$downloads['picture']);
		$I->seeElement('a[title$=\'<iframe src="/tea.html"></iframe>\']');
		$I->updateInDatabase('e107_download', array('download_name' => 'k7t'), array('download_id' => $downloads['picture']));
		$I->updateInDatabase('e107_download', array('download_name' => self::PICTURE), array('download_id' => $downloads['handler']));
		$I->updateInDatabase('e107_download', array('download_name' => self::HANDLER), array('download_id' => $downloads['picture']));
		$I->amOnPage('/e107_plugins/download/download.php?action=view&id='.$downloads['handler']);
		$I->seeElement('a[title$=\'<iframe src="/tea.html"></iframe>\']');

		$this->showsTitles($I, '/e107_plugins/download/admin_download.php');
		$I->writeAppFile('e107_media/'.\Helper\Acceptance::INSTALL_SITE_PATH.'/files/k7t.txt', 'tea');

		foreach(array('duplicates' => array(), 'missing' => array(), 'filesize' => array('download_url' => 'k7t.txt'), 'inactive' => array('download_active' => 0), 'nocategory' => array('download_category' => 0)) as $maintenance => $columns)
		{
			$I->updateInDatabase('e107_download', $columns + array('download_sef' => 'k7t'), array('download_sef' => 'k7t'));
			$I->amOnPage('/e107_plugins/download/admin_download.php?mode=main&action=maint');
			$I->submitForm('#core-db-main-form', array('dl_maint' => $maintenance), 'trigger_db_execute');
			$this->showsTitlesHere($I);
		}
	}

	public function aVisitorsOwnQuestionsAreListedWithoutScript(AcceptanceTester $I)
	{
		$this->install($I, 'faqs');
		$I->havePluginPref('faqs', 'submit_question', '0');
		$I->amOnPage('/e107_plugins/faqs/faqs.php');
		$address = $I->grabFromDatabase('e107_online', 'online_ip', array());

		foreach($this->titles() as $stored)
		{
			$I->haveInDatabase('e107_faqs', array('faq_parent' => 1, 'faq_question' => $stored, 'faq_answer' => '', 'faq_comment' => 0, 'faq_datestamp' => time(), 'faq_author' => 0, 'faq_author_ip' => $address, 'faq_order' => 0));
		}

		$this->showsTitles($I, '/e107_plugins/faqs/faqs.php');
	}

	public function theSiteDisclaimerKeepsItsFrame(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('sitedisclaimer', 'k7t <iframe src="/tea.html"></iframe>');
		$I->amOnPage('/');

		$I->seeInSource('k7t <iframe src="/tea.html"></iframe>');
	}

	public function theSiteMapPrintsANameWithoutScriptAndImportsItSo(AcceptanceTester $I)
	{
		$this->install($I, 'gsitemap');
		$news = $this->haveNews($I);
		$I->loginAsAdmin();

		$this->showsTitles($I, '/e107_plugins/gsitemap/admin_config.php?mode=main&action=import');

		foreach($I->grabMultiple("//tr[td[3]//label[contains(., 'k7t')]]//input[@name='importid[]']", 'id') as $box)
		{
			$I->checkOption('#'.$box);
		}

		$I->click('import_links');

		$I->seeInDatabase('e107_gsitemap', array('gsitemap_table' => 'news', 'gsitemap_table_id' => $news['handler'], 'gsitemap_name like' => 'k7t <em class=&quot;kept&quot;>tea</em>%'));
		$I->seeInDatabase('e107_gsitemap', array('gsitemap_table' => 'news', 'gsitemap_table_id' => $news['picture'], 'gsitemap_name like' => 'k7t <img src=&quot;/tea.png&quot; title=&quot;x onload%go() y&quot;>'));

		$I->updateInDatabase('e107_gsitemap', array('gsitemap_name' => self::HANDLER), array('gsitemap_table_id' => $news['handler']));
		$this->showsTitles($I, '/gsitemap.php?show');
		$this->showsTitles($I, '/e107_plugins/gsitemap/admin_config.php');
	}

	public function theNewsPagesPrintATitleWithoutScript(AcceptanceTester $I)
	{
		$this->install($I, 'list_new');

		foreach($this->haveNews($I) as $title => $id)
		{
			$this->showsTitles($I, '/news.php?extend.'.$id, array($title));
		}

		foreach($this->titles() as $stored)
		{
			$I->haveInDatabase('e107_submitnews', \Test\Rows::submittedNews(array('submitnews_title' => $stored)));
		}

		$this->showsTitles($I, '/news.php');
		$this->showsTitles($I, '/e107_plugins/list_new/list.php');

		$I->loginAsAdmin();
		$this->showsTitles($I, '/e107_admin/newspost.php');
		$this->showsTitles($I, '/e107_admin/newspost.php?mode=sub&action=list');
	}

	public function theOnlinePagePrintsTheTitleOfANewsItemWithoutScript(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('track_online', 1);
		$I->haveMember('k7tmember', 'k7tmember');

		foreach($this->haveNews($I) as $title => $id)
		{
			$I->loginAsMember('k7tmember', 'k7tmember');
			$I->stopFollowingRedirects();
			$I->amOnPage('/comment.php?x.php.comment.news.'.$id);
			$I->startFollowingRedirects();
			$I->resetAllCookies();

			$this->showsTitles($I, '/online.php', array($title));
		}
	}

	/**
	 * @return string[] titles as stored, by the name a test calls them
	 */
	private function titles()
	{
		return array('handler' => self::HANDLER, 'picture' => self::PICTURE);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string           $page
	 * @param string[]         $titles the titles the page is to show, by the names {@see StoredTitlePagesCest::titles()} gives them
	 */
	private function showsTitles(AcceptanceTester $I, $page, $titles = array('handler', 'picture'))
	{
		$I->amOnPage($page);
		$this->showsTitlesHere($I, $titles);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string[]         $titles
	 */
	private function showsTitlesHere(AcceptanceTester $I, $titles = array('handler', 'picture'))
	{
		$elements = array('handler' => 'em.kept', 'picture' => 'img[title="x onload=go() y"]');

		foreach($titles as $title)
		{
			$I->seeElement($elements[$title]);
		}

		$I->seeInSource('</html>');
		$I->dontSeeElement('[onclick="go()"]');
		$I->dontSeeElement('[onload="go()"]');
		$I->dontSeeElement('iframe[src="/tea.html"]');
	}

	/**
	 * @param AcceptanceTester $I
	 * @return int[] the id of a published news item for each title, with that title and that summary
	 */
	private function haveNews(AcceptanceTester $I)
	{
		$ids = array();

		foreach($this->titles() as $title => $stored)
		{
			$ids[$title] = $I->haveInDatabase('e107_news', \Test\Rows::publishedNews($stored, array('news_sef' => 'k7t-'.$title, 'news_summary' => $stored, 'news_category' => 1)));
		}

		return $ids;
	}

	/**
	 * @param AcceptanceTester $I
	 * @return int[] the id of a download for each title, with that name
	 */
	private function haveDownloads(AcceptanceTester $I)
	{
		$parent = $I->haveInDatabase('e107_download_category', \Test\Rows::downloadCategory(array('download_category_name' => 'k7t parent', 'download_category_sef' => 'k7t-parent')));
		$category = $I->haveInDatabase('e107_download_category', \Test\Rows::downloadCategory(array('download_category_name' => 'k7t category', 'download_category_sef' => 'k7t-category', 'download_category_parent' => $parent)));
		$ids = array();

		foreach($this->titles() as $title => $stored)
		{
			$ids[$title] = $I->haveInDatabase('e107_download', \Test\Rows::download(array('download_name' => $stored, 'download_sef' => 'k7t', 'download_category' => $category, 'download_comment' => 1)));
		}

		return $ids;
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string           $plugin installed until the test ends
	 */
	private function install(AcceptanceTester $I, $plugin)
	{
		$I->havePluginInstalled($plugin);
		$this->plugins[] = $plugin;
	}
}
