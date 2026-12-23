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

	/**
	 * @param AcceptanceTester $I
	 * @param string $title
	 * @param string $name the page's name in a friendly address
	 * @return int
	 */
	private function havePage(AcceptanceTester $I, $title, $name)
	{
		return (int) $I->haveInDatabase('e107_page', Rows::page(array('page_title' => $title, 'page_sef' => $name, 'page_text' => $title, 'page_author' => 1, 'page_datestamp' => time(), 'page_template' => 'default')));
	}
}
