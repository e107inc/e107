<?php

use Codeception\Example;
use Test\Rows;

/**
 * On a site restricted to members, a line of the members-only exceptions opens to a guest the page it names and no other.
 */
class MembersOnlyExceptionsCest
{
	use \Test\MembersOnlySite
	{
		_before as private restrictSite;
	}

	const TITLE = 'Fixture Exceptions News';

	const PAGE_OPEN = 'Fixture Exceptions Open Page';

	const PAGE_CLOSED = 'Fixture Exceptions Closed Page';

	/** @var string the site's address without a slash at its end, read before the site is restricted */
	private $siteAddress;

	public function _before(AcceptanceTester $I)
	{
		$this->siteAddress = rtrim($I->grabSiteUrl(), '/');
		$this->restrictSite($I);
	}

	/**
	 * @example { "line": "contact.php", "address": "/contact.php" }
	 * @example { "line": "/contact.php", "address": "/contact.php" }
	 * @example { "line": "news", "address": "/news" }
	 * @example { "line": "news", "address": "/news.php" }
	 * @example { "line": "news/", "address": "/news/" }
	 * @example { "line": "index.php", "address": "/index.php" }
	 * @example { "line": "index.php", "address": "/" }
	 * @example { "line": "index.php", "address": "/?utm_source=letter" }
	 * @example { "line": "/", "address": "/" }
	 */
	public function aLineOpensThePageItNames(AcceptanceTester $I, Example $example)
	{
		$I->haveSitePrefUntilAfter('membersonly_exceptions', array($example['line']));

		$I->amOnPage($example['address']);

		$I->seeResponseCodeIs(200);
	}

	/**
	 * @example { "line": "contact.php", "address": "/news/contact.php" }
	 * @example { "line": "contact", "address": "/news/contact" }
	 * @example { "line": "contact", "address": "/news.php" }
	 * @example { "line": "index.php", "address": "/index.php?route=news/list/items" }
	 * @example { "line": "index.php", "address": "/index.php?1" }
	 * @example { "line": "index.php", "address": "/news.php" }
	 * @example { "line": "/", "address": "/news.php" }
	 * @example { "line": "/", "address": "/news" }
	 * @example { "line": "e", "address": "/news" }
	 * @example { "line": ".php", "address": "/index.php" }
	 */
	public function aLineLeavesOtherPagesClosed(AcceptanceTester $I, Example $example)
	{
		$I->haveSitePrefUntilAfter('membersonly_exceptions', array($example['line']));

		$I->amOnPage($example['address']);

		$this->seeSentToSignIn($I);
	}

	public function aLineMayBeWrittenFromTheTopOfTheDomainOrAsAFullAddress(AcceptanceTester $I)
	{
		$folder = $I->siteBasePath();
		$I->haveSitePrefUntilAfter('membersonly_exceptions', array(strtoupper($folder).'/contact.php', $this->siteAddress.'/search.php'));

		$I->amOnPage('/contact.php');
		$I->seeResponseCodeIs(200);

		$I->amOnPage('/search.php');
		$I->seeResponseCodeIs(200);

		$I->amOnPage('/news.php');
		$this->seeSentToSignIn($I);
	}

	/**
	 * @example { "address": "/index.php/system/xup/login?tag=fixture" }
	 * @example { "address": "/index.php?route=system/xup/login&tag=fixture" }
	 */
	public function theFrontPagesLineLeavesAPluginsPageAtTheAddressOfTheReturnClosed(AcceptanceTester $I, Example $example)
	{
		$I->havePluginInstalled('faqs');
		$I->haveSitePrefUntilAfter('url_config/system', 'core/rewrite');
		$I->haveSitePrefUntilAfter('url_disable_pathinfo', 0);
		$I->haveSitePrefUntilAfter('url_main_module', 'faqs');
		$I->haveSitePrefUntilAfter('membersonly_exceptions', array('index.php'));

		$I->amOnPage($example['address']);
		$this->seeSentToSignIn($I);

		$I->haveSitePrefUntilAfter('membersonly_enabled', 0);
		$I->amOnPage($example['address']);
		$I->seeResponseCodeIs(200);
		$I->seeInSource('faqs');
	}

	/**
	 * @example { "line": "index.php", "address": "/index.php/system/xup/login?provider=NoSuchProvider", "opens": true }
	 * @example { "line": "index.php", "address": "/index.php?route=system/xup/login&provider=NoSuchProvider", "opens": true }
	 * @example { "line": "system/xup/login", "address": "/index.php/system/xup/login?provider=NoSuchProvider", "opens": true }
	 * @example { "line": "xup/login", "address": "/index.php/system/xup/login?provider=NoSuchProvider", "opens": false }
	 * @example { "line": "index.php", "address": "/index.php/system/xup/login/1", "opens": false }
	 * @example { "line": "index.php", "address": "/index.php/system/xup/test", "opens": false }
	 * @example { "line": "index.php", "address": "/index.php/news/xup/login", "opens": false }
	 * @example { "line": "index.php", "address": "/index.php/system/xup/login?route=news/list/items", "opens": false }
	 */
	public function aLineOpensTheReturnFromASocialSignIn(AcceptanceTester $I, Example $example)
	{
		$I->haveSitePrefUntilAfter('url_config/system', 'core/rewrite');
		$I->haveSitePrefUntilAfter('url_disable_pathinfo', 0);
		$I->haveSitePrefUntilAfter('membersonly_exceptions', array($example['line']));

		$I->amOnPage($example['address']);

		if ($example['opens'])
		{
			$I->seeRedirectToTheHomePage();
		}
		else
		{
			$this->seeSentToSignIn($I);
		}
	}

	/**
	 * @example { "format": "core", "address": "/page/%s?id=%d", "opens": false }
	 * @example { "format": "core/sef", "address": "/page/%2$d/%1$s", "opens": true }
	 * @example { "format": "core/sef_noid", "address": "/page/%s", "opens": true }
	 * @example { "format": "core/sef_chapters", "address": "/page/%s", "opens": true }
	 */
	public function theNameOfAPageOpensThatPageAtItsFriendlyAddress(AcceptanceTester $I, Example $example)
	{
		$open = $this->havePage($I, self::PAGE_OPEN, 'fixture-exceptions-open');
		$I->haveSitePrefUntilAfter('url_config/page', $example['format']);
		$I->haveSitePrefUntilAfter('membersonly_exceptions', array('fixture-exceptions-open'));

		$I->amOnPage(sprintf($example['address'], 'fixture-exceptions-open', $open));

		if ($example['opens'])
		{
			$I->seeResponseCodeIs(200);
			$I->seeInSource(self::PAGE_OPEN);
		}
		else
		{
			$this->seeSentToSignIn($I);
		}
	}

	/**
	 * @example { "format": "core", "address": "/page/%1$s?id=%2$d" }
	 * @example { "format": "core/sef", "address": "/page/%2$d/%1$s" }
	 * @example { "format": "core/sef", "address": "/page/%3$d/%1$s?id=%2$d" }
	 * @example { "format": "core/sef_chapters", "address": "/page/%1$s/%1$s/%4$s" }
	 * @example { "format": "core/sef_chapters", "address": "/page/%1$s?id=%2$d" }
	 */
	public function theNameOfAPageLeavesAnotherPageClosedBehindIt(AcceptanceTester $I, Example $example)
	{
		$open = $this->havePage($I, self::PAGE_OPEN, 'fixture-exceptions-open');
		$closed = $this->havePage($I, self::PAGE_CLOSED, 'fixture-exceptions-closed');
		$I->haveSitePrefUntilAfter('url_config/page', $example['format']);
		$I->haveSitePrefUntilAfter('membersonly_exceptions', array('fixture-exceptions-open'));

		$I->amOnPage(sprintf($example['address'], 'fixture-exceptions-open', $closed, $open, 'fixture-exceptions-closed'));

		$this->seeSentToSignIn($I);
		$I->dontSeeInSource(self::PAGE_CLOSED);
	}

	/**
	 * @example { "address": "/page/fixture-exceptions-book/fixture-chapter/%d" }
	 * @example { "address": "/page/fixture-exceptions-book/fixture-chapter/%de0" }
	 * @example { "address": "/page/fixture-exceptions-book/fixture-chapter/+%d" }
	 * @example { "address": "/page/fixture-exceptions-book/fixture-chapter/%%20%d" }
	 */
	public function theNameOfABookLeavesPagesOutsideItClosed(AcceptanceTester $I, Example $example)
	{
		$closed = $this->havePage($I, self::PAGE_CLOSED, 'fixture-exceptions-closed');
		$I->haveSitePrefUntilAfter('url_config/page', 'core/sef_chapters');
		$I->haveSitePrefUntilAfter('membersonly_exceptions', array('page/fixture-exceptions-book'));

		$I->amOnPage(sprintf($example['address'], $closed));

		$this->seeSentToSignIn($I);
		$I->dontSeeInSource(self::PAGE_CLOSED);
	}

	public function theCategoryInANewsAddressOpensTheNewsOfThatCategoryOnly(AcceptanceTester $I)
	{
		$category = $I->haveInDatabase('e107_news_category', array('category_name' => 'Fixture Open', 'category_sef' => 'fixture-open', 'category_meta_description' => '', 'category_meta_keywords' => '', 'category_icon' => ''));
		$I->haveInDatabase('e107_news', Rows::news(array('news_title' => 'Fixture Open News', 'news_sef' => 'fixture-open-news', 'news_datestamp' => time() - 3600, 'news_author' => 1, 'news_category' => $category)));
		$I->haveSitePrefUntilAfter('url_config/news', 'core/sef_full');
		$I->haveSitePrefUntilAfter('membersonly_exceptions', array('news/fixture-open'));

		$I->amOnPage('/news/fixture-open/fixture-open-news');
		$I->seeResponseCodeIs(200);
		$I->seeInSource('Fixture Open News');

		$I->amOnPage('/news/fixture-open/fixture-members-only-news');
		$this->seeSentToSignIn($I);
	}

	/**
	 * @example { "format": "core/sef_full", "line": "news/tag", "address": "/news/tag/fix.ture", "opens": true }
	 * @example { "format": "core/sef_full", "line": "news/tag", "address": "/news/tag/R%26D", "opens": false }
	 * @example { "format": "core/sef_noid", "line": "/news/tag/fix.ture", "address": "/news/tag/fix.ture", "opens": true }
	 * @example { "format": "core/sef_noid", "line": "/news/tag/fix.ture", "address": "/news/tag/fix.ture/&amp;tag", "opens": false }
	 * @example { "format": "core/sef_noid", "line": "/news/tag/R%26D", "address": "/news/tag/R%26D", "opens": false }
	 */
	public function aNewsKeywordOpensUnlessItHasAnAmpersand(AcceptanceTester $I, Example $example)
	{
		$I->haveInDatabase('e107_news', Rows::news(array('news_title' => 'Fixture Keyword News', 'news_sef' => 'fixture-keyword-news', 'news_summary' => 'Fixture Keyword Summary', 'news_body' => 'Fixture Keyword Summary', 'news_meta_keywords' => 'fix.ture', 'news_datestamp' => time() - 3600, 'news_author' => 1, 'news_category' => 1)));
		$I->haveSitePrefUntilAfter('url_config/news', $example['format']);
		$I->haveSitePrefUntilAfter('membersonly_exceptions', array($example['line']));

		$I->amOnPage($example['address']);

		if ($example['opens'])
		{
			$I->seeResponseCodeIs(200);
			$I->seeInSource('Fixture Keyword Summary');
		}
		else
		{
			$this->seeSentToSignIn($I);
		}
	}

	/**
	 * @example { "line": "download/category/%1$d/fixture-open", "address": "/download/category/%1$d/fixture-open/?action=list&order=name&sort=asc&view=10&from=0&id=%1$d", "opens": true }
	 * @example { "line": "download/category/%1$d/fixture-open", "address": "/download/category/%1$d/fixture-open/?action=list&order=name&id=%2$d", "opens": false }
	 * @example { "line": "download/category/%1$d/fixture-open", "address": "/download/category/%1$d/fixture-open/?action=list&order=name&sort=asc&view=10&from=0&id=%2$d", "opens": false }
	 * @example { "line": "download/category/%1$d/fixture-open", "address": "/download/category/%1$d/fixture-open/?id=%2$d&id=%1$d", "opens": false }
	 * @example { "line": "download/category/%1$d/fixture-open", "address": "/download/category/%1$d/fixture-open/?action=view&id=%1$d", "opens": false }
	 * @example { "line": "download/category/%1$d/fixture-open", "address": "/download/category/%1$d/fixture-open/?action=list&order=name&sort=asc&view=10&from=0&id=%1$d&tag=1", "opens": false }
	 * @example { "line": "download/category/%1$d", "address": "/download/category/%1$d/fixture-open&id=%2$d", "opens": false }
	 */
	public function aDownloadCategoryOpensInEveryOrder(AcceptanceTester $I, Example $example)
	{
		$I->havePluginInstalled('download');
		$ids = array();

		foreach (array('open', 'closed') as $name)
		{
			$ids[] = $I->haveInDatabase('e107_download_category', array('download_category_name' => 'Fixture '.$name, 'download_category_sef' => 'fixture-'.$name, 'download_category_description' => '', 'download_category_icon' => '', 'download_category_parent' => 0, 'download_category_class' => 0, 'download_category_order' => 0));
		}

		$I->haveSitePrefUntilAfter('e_url_list/download', 'download');

		$I->haveSitePrefUntilAfter('membersonly_exceptions', array(vsprintf($example['line'], $ids)));

		$I->amOnPage(vsprintf($example['address'], $ids));

		if ($example['opens'])
		{
			$I->seeResponseCodeIs(200);
			$I->seeInSource('Fixture open');
		}
		else
		{
			$this->seeSentToSignIn($I);
		}
	}

	public function theSettingsPageSaysWhatEachLineOpens(AcceptanceTester $I)
	{
		$I->startFollowingRedirects();
		$I->loginAsAdmin();
		$I->haveSitePrefUntilAfter('membersonly_exceptions', array('contact.php', 'guide', 'index.php', 'page.php?id=1', $this->siteAddress.'/guide', $this->siteAddress.'/index.php'));

		$I->amOnPage('/e107_admin/prefs.php');

		$I->see('contact.php: scripts with contact.php in their path', '.membersonly-exceptions li');
		$I->see('guide: addresses that begin with guide', '.membersonly-exceptions li');
		$I->see('index.php: the front page', '.membersonly-exceptions li');
		$I->see('page.php?id=1: nothing', '.membersonly-exceptions li');
		$I->see('addresses and scripts that begin with guide, under the name', '.membersonly-exceptions li');
		$I->see('the front page, under the name', '.membersonly-exceptions li');
	}
}
