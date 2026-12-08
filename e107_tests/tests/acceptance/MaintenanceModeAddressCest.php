<?php

/**
 * While the site is in maintenance mode, the admin sign-in and the maintenance page stay reachable because of the script that runs, never because of the address a visitor asks for.
 */
class MaintenanceModeAddressCest
{
	/** Main administrators only, so the visitor of each test is outside it. */
	const MAIN_ADMIN = 250;

	public function _before(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('maintainance_flag', self::MAIN_ADMIN);
		$I->stopFollowingRedirects();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->startFollowingRedirects();
		$I->restoreSitePrefs();
	}

	public function aFriendlyAddressEndingInAdminPhpIsSentToTheMaintenancePage(AcceptanceTester $I)
	{
		$this->seeSentToTheMaintenancePage($I, '/news/1/admin.php');
		$this->seeSentToTheMaintenancePage($I, '/search/admin.php');
	}

	public function aFriendlyAddressEndingInSitedownPhpIsSentToTheMaintenancePage(AcceptanceTester $I)
	{
		$this->seeSentToTheMaintenancePage($I, '/news/1/sitedown.php');
	}

	public function aPageOpenedByItsOwnScriptIsSentToTheMaintenancePage(AcceptanceTester $I)
	{
		$this->seeSentToTheMaintenancePage($I, '/news.php');
		$this->seeSentToTheMaintenancePage($I, '/news.php?admin.php');
	}

	public function theAdminSignInStaysReachable(AcceptanceTester $I)
	{
		$I->amOnPage('/e107_admin/admin.php');

		$I->seeResponseCodeIs(200);
		$I->seeElement('input[name=authname]');
	}

	public function theMaintenancePageAnswersItself(AcceptanceTester $I)
	{
		$I->amOnPage('/sitedown.php');

		$I->seeResponseCodeIs(503);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $address
	 */
	private function seeSentToTheMaintenancePage(AcceptanceTester $I, $address)
	{
		$I->amOnPage($address);

		$I->seeResponseCodeIs(307);
		$I->seeRedirectTo('sitedown.php');
	}
}
