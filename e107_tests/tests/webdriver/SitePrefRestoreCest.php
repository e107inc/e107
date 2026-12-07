<?php

/**
 * A core preference a test changes for itself is put back as it was stored.
 */
class SitePrefRestoreCest
{
	const PREF = 'e107_tests_restored_pref';

	const CHANGED = 'changed for one test';

	public function _after(\WebDriverTester $I)
	{
		$I->restoreSitePrefs();
		$I->haveSitePref(self::PREF);
	}

	/**
	 * @dataProvider storedValues
	 */
	public function aPreferenceChangedForOneTestIsPutBackAsItWasStored(\WebDriverTester $I, \Codeception\Example $case)
	{
		$I->haveSitePref(self::PREF, $case['stored']);
		$I->assertSame($case['stored'], $this->grabStoredPref($I), 'precondition: the preference has a stored value');

		$I->haveSitePrefUntilAfter(self::PREF, self::CHANGED);
		$I->assertSame(self::CHANGED, $this->grabStoredPref($I), 'precondition: the test changed it');

		$I->restoreSitePrefs();

		$I->assertSame($case['stored'], $this->grabStoredPref($I));
	}

	/**
	 * @return array[] a stored value of plain words, and one holding &, < and >
	 */
	protected function storedValues()
	{
		return array(
			array('stored' => 'plain words'),
			array('stored' => 'Fish & chips <twice>'),
		);
	}

	/**
	 * @param \WebDriverTester $I
	 * @return string|null the preference as the database stores it, null when it stores none
	 */
	private function grabStoredPref(\WebDriverTester $I)
	{
		$prefs = $I->grabFromDatabase(\Helper\E107Base::E107_MYSQL_PREFIX.'core', 'e107_value', array('e107_name' => 'SitePrefs'));

		return preg_match("/'".self::PREF."' => '([^']*)',/", $prefs, $stored) ? $stored[1] : null;
	}
}
