<?php

/**
 * A guest the site lets submit news gets the whole form, labelled from the front end's own phrases.
 */
class SubmitNewsGuestFormCest
{
	/** e_UC_PUBLIC, as the preference stores it. */
	const PUBLIC_CLASS = '0';

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function aGuestLetInSeesTheMetaDescriptionField(AcceptanceTester $I)
	{
		$I->wantTo('open the submit-news form as a guest and see its meta description field labelled');

		$I->haveSitePrefUntilAfter('subnews_class', self::PUBLIC_CLASS);
		$I->resetAllCookies();
		$I->amOnPage('/submitnews.php');

		$I->seeElement('#dataform');
		$I->seeElement('#dataform textarea[name=submitnews_description]');
		$I->see('Meta Description', '#dataform');
	}
}
