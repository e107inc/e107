<?php

/** The Libraries table in Preferences shows where the front end loads a library from when that differs from core's path (#5135). */
class PrefsLibraryPathCest
{
	const PREFERENCES = '/e107_admin/prefs.php';

	/** A fixture theme whose theme_library.php points core's local Bootstrap 5 at {THEME}. */
	const THEME = 'librarypath';

	/** Core's path for its local Bootstrap 5, as the table writes it. */
	const CORE_PATH = '{e_WEB}lib/bootstrap/5';

	public function _before(AcceptanceTester $I)
	{
		$I->resetAllCookies();
		$I->loginAsAdmin();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->dropThemeFixtures();
	}

	public function aLibraryTheSiteThemeRepointsShowsTheFrontEndPathBesideCores(AcceptanceTester $I)
	{
		$I->haveThemeFixture(self::THEME);
		$I->haveSiteTheme(self::THEME);

		$I->amOnPage(self::PREFERENCES);

		$I->seeInSource('<td class="smalltext">'.self::CORE_PATH.'<br />Front end: {THEME}</td>');
	}

	public function aLibraryNothingRepointsShowsCoresPathAlone(AcceptanceTester $I)
	{
		$I->amOnPage(self::PREFERENCES);

		$I->seeInSource('<td class="smalltext">'.self::CORE_PATH.'</td>');
	}
}
