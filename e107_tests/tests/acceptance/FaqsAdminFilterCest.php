<?php

/**
 * The FAQ administration's menu holds its own entries only, whatever filter the address names.
 *
 * @see e107_plugins/faqs/admin_config.php faq_admin::init()
 */
class FaqsAdminFilterCest
{
	const PAGE = '/e107_plugins/faqs/admin_config.php?mode=main&action=list&filter';

	const MARKUP = 'FILTER"><b>x</b>';

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('faqs');
		$I->loginAsAdmin();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->dropPluginInstall('faqs');
	}

	public function anUnknownFilterAddsNoMenuEntry(AcceptanceTester $I)
	{
		$I->amOnPage(self::PAGE.'='.rawurlencode(self::MARKUP));

		$I->seeResponseCodeIs(200);
		$I->seeInSource('action=create');
		$I->dontSeeInSource('FILTER"><b>');
		$I->dontSeeInSource('action=FILTER');
	}

	public function anUnknownFilterAddsNoMenuEntryWhileThePluginIsNotInstalled(AcceptanceTester $I)
	{
		$I->dropPluginInstall('faqs');

		$I->amOnPage(self::PAGE.'='.rawurlencode(self::MARKUP));

		$I->dontSeeInSource('FILTER"><b>');
	}

	public function theUnansweredFilterStillMarksItsMenuEntry(AcceptanceTester $I)
	{
		$I->amOnPage(self::PAGE.'=pending');

		$I->seeResponseCodeIs(200);
		$I->seeElement('a.link-active[href*="filter=pending"]');
	}
}
