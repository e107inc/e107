<?php

/**
 * The dashboard tells a main administrator who only ever signed in through a social login to set a password here.
 */
class AdminOwnPasswordNoticeCest
{
	const PASSWORD = 'CorrectHorse1';

	const NOTICE = 'have not set a password of your own here';

	const JOINED = 1700000000;

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function aLinkedMainAdministratorIsToldUntilTheySetOne(AcceptanceTester $I)
	{
		$this->signInToTheDashboard($I, 'linkedmain', array('user_xup' => 'OpenID_https://id.e107help.test/linkedmain'));
		$I->see(self::NOTICE);
		$I->see('With that password you sign in as linkedmain.');

		$I->click('Admin password', '.alert');
		$I->fillField('a_password', 'AnotherHorse2');
		$I->fillField('a_password2', 'AnotherHorse2');
		$I->click('update_settings');

		$I->amOnPage('/e107_admin/admin.php');
		$I->see('linkedmain');
		$I->dontSee(self::NOTICE);
	}

	public function whereOnlyAnEmailAddressSignsInTheAddressIsNamed(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('allowEmailLogin', 1);
		$this->signInToTheDashboard($I, 'linkedbyemail', array('user_xup' => 'OpenID_https://id.e107help.test/linkedbyemail', 'user_email' => 'linkedbyemail@e107help.test'), 'linkedbyemail@e107help.test');
		$I->see('With that password you sign in as linkedbyemail@e107help.test.');
	}

	public function aMainAdministratorWithoutASocialLoginIsNotTold(AcceptanceTester $I)
	{
		$this->signInToTheDashboard($I, 'plainmain', array());
		$I->dontSee(self::NOTICE);
	}

	public function anAdministratorWhoCanResetTheirPasswordIsNotTold(AcceptanceTester $I)
	{
		$this->signInToTheDashboard($I, 'linkedother', array('user_xup' => 'OpenID_https://id.e107help.test/linkedother', 'user_perms' => 'H.'));
		$I->dontSee(self::NOTICE);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name
	 * @param array $row what differs from a main administrator who never changed their password
	 * @param string|null $typed what they type as their name, when it is not $name
	 */
	private function signInToTheDashboard(AcceptanceTester $I, $name, array $row, $typed = null)
	{
		$I->haveMember($name, self::PASSWORD, $row + array('user_admin' => 1, 'user_perms' => '0', 'user_join' => self::JOINED, 'user_pwchange' => self::JOINED));
		$I->loginAsAdmin($typed === null ? $name : $typed, self::PASSWORD);
		$I->amOnPage('/e107_admin/admin.php');
		$I->see($name);
	}
}
