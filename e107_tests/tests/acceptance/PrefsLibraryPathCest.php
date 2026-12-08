<?php

/** The Libraries table in Preferences shows where the front end loads a library from, and which version, when that differs from core's (#5135). */
class PrefsLibraryPathCest
{
	const PREFERENCES = '/e107_admin/prefs.php';

	/** A fixture theme whose theme_library.php points core's local Bootstrap 5 at {THEME} and declares {@see self::VERSION}. */
	const THEME = 'librarypath';

	/** Core's path for its local Bootstrap 5, as the table writes it. */
	const CORE_PATH = '{e_WEB}lib/bootstrap/5';

	/** The version the fixture theme declares for its own copy, which no core release ships. */
	const VERSION = '5.0.0-librarypath';

	/** A pattern for core's version, whichever version core ships. */
	const CORE_VERSION = '\d+(?:\.\d+)+';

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

	public function aLibraryTheSiteThemeSetsShowsTheFrontEndVersionBesideCores(AcceptanceTester $I)
	{
		$I->haveThemeFixture(self::THEME);
		$I->haveSiteTheme(self::THEME);

		$I->amOnPage(self::PREFERENCES);

		$I->assertMatchesRegularExpression('#^'.self::CORE_VERSION.'<br />Front end: '.preg_quote(self::VERSION, '#').'$#', $this->grabVersionCell($I));
	}

	public function aLibraryNothingRepointsShowsCoresPathAndVersionAlone(AcceptanceTester $I)
	{
		$I->amOnPage(self::PREFERENCES);

		$I->seeInSource('<td class="smalltext">'.self::CORE_PATH.'</td>');
		$I->assertMatchesRegularExpression('#^'.self::CORE_VERSION.'$#', $this->grabVersionCell($I));
	}

	/**
	 * @return string the contents of core's local Bootstrap 5 row's Version cell, whichever version core ships
	 */
	private function grabVersionCell(AcceptanceTester $I)
	{
		$row = '#<td class="smalltext">'.preg_quote(self::CORE_PATH, '#').'(?:<br />[^<]*)?</td><td class="text-center">(.*?)</td>#';

		$I->assertSame(1, preg_match($row, $I->grabPageSource(), $cell), 'The table has no row for core\'s local Bootstrap 5.');

		return $cell[1];
	}
}
