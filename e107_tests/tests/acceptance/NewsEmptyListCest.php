<?php

/**
 * An empty news list says there are no news items, whatever words its query string holds.
 */
class NewsEmptyListCest
{
	public function aTagNoItemCarriesShowsTheNoNewsMessage(AcceptanceTester $I)
	{
		$I->wantTo('see the no-news message on a tag listing that matches nothing');

		$I->amOnPage('/news.php?tag=monthlynewsemptylisttag');

		$I->see('No news items at the moment', '.news-empty');
		$I->dontSee('No news items for specified month');
	}
}
