<?php

/** A theme that defines no SEP still opens the admin pages that print it (#7692). On this line e107_admin/auth.php replaces such a theme, but not before the dashboard has printed SEP. */
class AdminSeparatorCest
{
	const THEME = 'tpstate3_plain';

	/** @var bool */
	private $logTableAway = false;

	public function _before(AcceptanceTester $I)
	{
		$I->resetAllCookies();
		$I->loginAsAdmin();
	}

	public function _after(AcceptanceTester $I)
	{
		if ($this->logTableAway)
		{
			$I->getDbModule()->_getDbh()->exec('RENAME TABLE e107_admin_log_away TO e107_admin_log');
			$this->logTableAway = false;
		}

		$I->restoreSitePrefs();
		$I->dropThemeFixtures();
	}

	public function aSiteWithTheDatabaseOfV1OpensTheDashboard(AcceptanceTester $I)
	{
		$I->haveThemeFixture(self::THEME);
		$I->haveSitePrefUntilAfter('admintheme', self::THEME);
		$I->getDbModule()->_getDbh()->exec('RENAME TABLE e107_admin_log TO e107_admin_log_away');
		$this->logTableAway = true;

		$I->amOnPage('/e107_admin/admin.php');

		$I->seeResponseCodeIs(200);
		$I->seeElement("a[href^='e107_update.php']");
	}

	/**
	 * @example ["/e107_admin/prefs.php?themepreview=tpstate3_plain", "Preferences - Site Information"]
	 * @example ["/e107_admin/db.php?mode=importForm&themepreview=tpstate3_plain", "Database Utilities - Import Site Data"]
	 * @example ["/e107_admin/db.php?mode=verify_sql&themepreview=tpstate3_plain", "Database Utilities - SQL Verification"]
	 * @example ["/e107_admin/docs.php?themepreview=tpstate3_plain", "System Docs - "]
	 */
	public function aPreviewedThemeWithoutASeparatorGetsTheCoreOne(AcceptanceTester $I, \Codeception\Example $example)
	{
		$I->haveThemeFixture(self::THEME);

		$I->amOnPage($example[0]);

		$I->seeResponseCodeIs(200);
		$I->see($example[1]);
	}

	public function aThemeKeepsItsOwnSeparator(AcceptanceTester $I)
	{
		$I->amOnPage('/e107_admin/db.php?mode=importForm');

		$I->seeElement('.e-breadcrumb');
		$I->dontSee('Database Utilities - ');
	}
}
