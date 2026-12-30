<?php

/**
 * Preferences that a site may never have stored: the page shows what the site uses, stores what is chosen, and stores nothing when nothing is.
 */
class PrefsNotStoredYetCest
{
	const SETTINGS = '/e107_admin/prefs.php';

	/** The page shows the GeSHi settings only when this file is there. */
	const GESHI = 'e107_plugins/geshi/geshi.php';

	public function _before(AcceptanceTester $I)
	{
		$I->writeAppFile(self::GESHI, "<?php\n");
		$I->haveSitePrefUntilAfter('session_save_method', null);
		$I->haveSitePrefUntilAfter('defaultLanGeshi', null);
		$I->haveSitePrefUntilAfter('sitetag', 'The tag line before');
		$I->expectOutboundRequest('e107.org');
		$I->resetAllCookies();
		$I->loginAsAdmin();
		$I->amOnPage(self::SETTINGS);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->deleteAppFile(self::GESHI);
	}

	public function savingThePageWithoutChoosingStoresNeither(AcceptanceTester $I)
	{
		$I->seeOptionIsSelected('session_save_method', 'Files');
		$I->seeInField('defaultLanGeshi', 'php');

		$I->fillField('sitetag', 'A tag line of this test');
		$this->save($I);

		$I->assertSame('A tag line of this test', $this->takeStored($I, 'sitetag'));
		$I->assertSame('', $this->takeStored($I, 'session_save_method'));
		$I->assertSame('', $this->takeStored($I, 'defaultLanGeshi'));
	}

	public function whatIsChosenIsStored(AcceptanceTester $I)
	{
		$I->selectOption('session_save_method', 'Database');
		$I->fillField('defaultLanGeshi', 'css');
		$this->save($I);

		$I->resetAllCookies();
		$I->loginAsAdmin();
		$I->amOnPage(self::SETTINGS);
		$I->seeOptionIsSelected('session_save_method', 'Database');

		$I->assertSame('db', $this->takeStored($I, 'session_save_method'));
		$I->assertSame('css', $this->takeStored($I, 'defaultLanGeshi'));
	}

	private function save(AcceptanceTester $I)
	{
		$I->click('updateprefs');
		$I->dontSeeElement('.alert-danger');
	}

	/**
	 * @return string|array what was stored, empty when nothing was; it is removed
	 */
	private function takeStored(AcceptanceTester $I, $name)
	{
		return $I->haveSitePref($name, null);
	}
}
