<?php

use Codeception\Example;

/**
 * A query parameter in name=value form, such as a language switch's elan=, leaves the news page it is added to as it is.
 */
class NewsQueryParameterCest
{
	/** A shipped theme whose layouts print the page caption as the only h1. */
	const THEME = 'bootstrap5';

	public function _before(AcceptanceTester $I)
	{
		$I->haveSiteTheme(self::THEME);
		$I->haveSitePrefUntilAfter('news_default_template', 'list');
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	/**
	 * @example {"query": "elan=en"}
	 * @example {"query": "utm_source=newsletter"}
	 * @example {"query": "all&elan=en"}
	 */
	public function aQueryParameterLeavesTheNewsFrontPageAsItIs(AcceptanceTester $I, Example $example)
	{
		$I->wantTo('see the same news front page with a query parameter as without it');

		$I->amOnPage('/news.php');
		$heading = $I->grabTextFrom('h1');
		$title = $I->grabTextFrom('title');

		$I->amOnPage('/news.php?' . $example['query']);

		$I->assertSame($heading, $I->grabTextFrom('h1'));
		$I->assertSame($title, $I->grabTextFrom('title'));
	}

	/**
	 * A URL library that adds a parameter to news.php?extend.5 writes news.php?extend.5=&utm_source=newsletter; a tool that knows no better writes a second question mark.
	 *
	 * @example {"action": "extend", "added": "=&utm_source=newsletter"}
	 * @example {"action": "list", "added": "=&utm_source=newsletter"}
	 * @example {"action": "cat", "added": "=&utm_source=newsletter"}
	 * @example {"action": "extend", "added": "?utm_source=newsletter"}
	 * @example {"action": "extend", "added": "=1"}
	 */
	public function aParameterAddedToAPositionalAddressLeavesItAsItIs(AcceptanceTester $I, Example $example)
	{
		$I->wantTo('see the same item or category once a parameter has been added to its address');

		$I->haveSitePrefUntilAfter('newsposts', 1);
		$I->haveSitePrefUntilAfter('news_list_limit', 1);

		$category = $I->haveInDatabase('e107_news_category', array('category_name' => 'NewsQueryCategory', 'category_sef' => 'newsquerycategory', 'category_meta_description' => ''));
		$item = $I->haveInDatabase('e107_news', \Test\Rows::publishedNews('NewsQueryOlder', array('news_category' => $category, 'news_datestamp' => 1000000000)));
		$I->haveInDatabase('e107_news', \Test\Rows::publishedNews('NewsQueryNewer', array('news_category' => $category, 'news_datestamp' => 1000000001)));

		$address = '/news.php?' . $example['action'] . '.' . ($example['action'] === 'extend' ? $item : $category);

		$I->amOnPage($address);
		$title = $I->grabTextFrom('title');
		$pager = $I->grabMultiple('.pagination a', 'href');

		$I->amOnPage($address . $example['added']);

		$I->assertSame($title, $I->grabTextFrom('title'));
		$I->assertSame($pager, $I->grabMultiple('.pagination a', 'href'));
	}
}
