<?php

/**
 * Signing in with a passkey at the admin login in a real browser, a virtual authenticator answering the browser's prompt: as the administrator, while the site is closed for maintenance, on the way to an admin page, as a member without admin rights, and with a passkey the site no longer has.
 *
 * Each test makes the tables the suite's site lacks from core_sql.php, and drops them again.
 */
class PasskeysAdminLoginCest
{
	use \Test\PasskeyBrowser;

	const PROBE = 'e107_tests_passkeys_admin_login_probe.php';

	const MEMBER = 'passkeyadminloginmember';

	const LINK = "#admin-login a.passkey-signin[href$='/e107_admin/admin.php?passkey']";

	const USERS = '/e107_admin/users.php';

	/** e_UC_ADMIN */
	const CLASS_ADMIN = 254;

	public function _before(\WebDriverTester $I)
	{
		$this->haveThePasskeyTables($I, self::PROBE);
	}

	public function _after(\WebDriverTester $I)
	{
		$I->restoreSitePrefs();
		$this->forgetTheAddedPasskeys($I);
		$this->dropThePasskeyTables($I);
	}

	/**
	 * @env tls
	 */
	public function anAdministratorSignsInFromTheAdminLoginAndLandsInTheAdminArea(\WebDriverTester $I)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$administrator = $this->amSignedInAsTheAdministratorWithAPasskey($I);
		$this->signOut($I);
		$sessions = $this->probedCount($I, 'sessions', $administrator);

		$this->signInAtTheAdminLoginFrom($I, \Helper\AdminLogin::LOGIN_PATH);

		$this->seeTheAdminArea($I);
		$I->assertSame($sessions + 1, $this->probedCount($I, 'sessions', $administrator));
		$I->assertSame(1, $this->probedCount($I, 'used', $administrator));
	}

	/**
	 * @env tls
	 */
	public function anAdministratorSignsInWhileTheSiteIsClosedForMaintenance(\WebDriverTester $I)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$administrator = $this->amSignedInAsTheAdministratorWithAPasskey($I);
		$this->signOut($I);
		$I->haveSitePrefUntilAfter('maintainance_flag', self::CLASS_ADMIN);

		$this->signInAtTheAdminLoginFrom($I, \Helper\AdminLogin::LOGIN_PATH);

		$this->seeTheAdminArea($I);
		$I->assertSame(1, $this->probedCount($I, 'used', $administrator));
	}

	/**
	 * @env tls
	 */
	public function anAdministratorLandsOnTheAdminPageTheyOpened(\WebDriverTester $I)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$this->amSignedInAsTheAdministratorWithAPasskey($I);
		$this->signOut($I);

		$this->signInAtTheAdminLoginFrom($I, self::USERS);
		$landing = $I->grabFromCurrentUrl();

		$I->dontSeeElement('#admin-login');
		$I->amOnPage(self::USERS);
		$I->assertSame($I->grabFromCurrentUrl(), $landing);
	}

	/**
	 * @env tls
	 * @group sign-in
	 */
	public function aMemberWithoutAdminRightsIsSignedInAndLandsWhereAPasswordSignInThereLands(\WebDriverTester $I)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$member = $this->amSignedInAsAMemberWithAPasskey($I, self::MEMBER);
		$this->signOut($I);

		$I->amOnPage(\Helper\AdminLogin::LOGIN_PATH);
		$I->submitAdminLoginForm(self::MEMBER, \Helper\ForumFixture::MEMBER_PASS);
		$I->waitForElementNotVisible('#admin-login', 15);
		$landing = $I->grabFromCurrentUrl();
		$this->signOut($I);
		$sessions = $this->probedCount($I, 'sessions', $member);

		$this->signInAtTheAdminLoginFrom($I, \Helper\AdminLogin::LOGIN_PATH);

		$I->assertSame($landing, $I->grabFromCurrentUrl());
		$I->assertStringNotContainsString('e107_admin', $landing);
		$I->assertSame($sessions + 1, $this->probedCount($I, 'sessions', $member), 'the member is signed in');
		$I->assertSame(1, $this->probedCount($I, 'used', $member));
	}

	/**
	 * @env tls
	 */
	public function aPasskeyTheSiteNoLongerHasIsRefusedAndNotedAsAFailedAdminLogin(\WebDriverTester $I)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$I->haveSitePrefUntilAfter('roll_log_active', 1);
		$administrator = $this->amSignedInAsTheAdministratorWithAPasskey($I);
		$this->signOut($I);
		$I->probe('act=forget&user='.$administrator);
		$sessions = $this->probedCount($I, 'sessions', $administrator);
		$failures = $I->grabFailedAdminLoginCount();

		$I->amOnPage(\Helper\AdminLogin::LOGIN_PATH);
		$I->click(self::LINK);
		$I->waitForElement('form#passkey-signin[data-passkey-wait]', 15);

		$I->see(\Test\PasskeyText::REFUSED, '#login-admin .alert');
		$I->seeElement('#passkey-signin [data-passkey-start]');
		$I->assertSame($failures + 1, $I->grabFailedAdminLoginCount());
		$I->assertSame($sessions, $this->probedCount($I, 'sessions', $administrator));
		$I->amOnPage(\Helper\AdminLogin::LOGIN_PATH);
		$I->seeElement('#admin-login');
	}

	/**
	 * Opens $address while signed out, follows the admin login's link to the passkey step, and waits for the step to send the authenticator's answer.
	 *
	 * @param \WebDriverTester $I
	 * @param string $address
	 * @return void
	 */
	private function signInAtTheAdminLoginFrom(\WebDriverTester $I, $address)
	{
		$I->amOnPage($address);
		$I->waitForElementVisible(self::LINK, 10);
		$I->click(self::LINK);
		$this->waitToLeaveTheSignInPage($I);
	}

	/**
	 * @param \WebDriverTester $I
	 * @return void
	 */
	private function seeTheAdminArea(\WebDriverTester $I)
	{
		$I->waitForText(\Helper\AdminLogin::CONTROL_PANEL_MARKER, 15);
		$I->seeInCurrentUrl('/e107_admin/');
		$I->dontSeeElement('#admin-login');
	}
}
