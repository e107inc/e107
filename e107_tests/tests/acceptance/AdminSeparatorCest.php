<?php

/** An admin theme that defines no SEP still opens the admin pages that print it in a caption (#7692). */
class AdminSeparatorCest
{
	const THEME = 'adminside_class';

	public function _before(AcceptanceTester $I)
	{
		$I->resetAllCookies();
		$I->loginAsAdmin();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	/**
	 * @example ["/e107_admin/prefs.php", "Preferences - Site Information"]
	 * @example ["/e107_admin/db.php?mode=importForm", "Database Utilities - Import Site Data"]
	 * @example ["/e107_admin/db.php?mode=verify_sql", "Database Utilities - SQL Verification"]
	 * @example ["/e107_admin/docs.php", "System Docs - "]
	 */
	public function aThemeWithoutASeparatorGetsTheCoreOne(AcceptanceTester $I, \Codeception\Example $example)
	{
		$I->haveThemeFixture(self::THEME);
		$I->haveSitePrefUntilAfter('admintheme', self::THEME);

		$I->amOnPage($example[0]);

		$I->seeResponseCodeIs(200);
		$I->see($example[1]);
	}

	public function aThemeKeepsItsOwnSeparator(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('admintheme', 'bootstrap3');

		$I->amOnPage('/e107_admin/db.php?mode=importForm');

		$I->seeElement('.e-breadcrumb');
		$I->dontSee('Database Utilities - ');
	}
}
