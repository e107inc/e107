<?php

/**
 * One unauthenticated activation request must not sign a visitor in as the main administrator.
 */
class SignupActivationLinkCest
{
	const PENDING = 'activationpending';

	const PENDING_CODE = 'Ck7mZ2qR4tW6yB1dF3hJ5lN8sV0xA9eG';

	const PASSWORD = 'activation-cest-password';

	const EMAIL = 'activationpending@e107-signup-probe.invalid';

	const PROBE_FILE = 'e107_tests_activation_link_probe.php';

	public function _before(AcceptanceTester $I)
	{
		$prefs = array(
			'user_reg'            => 1,
			'user_reg_veri'       => 1,
			'signup_maxip'        => 1000,
			'antiflood1'          => 0,
			'auth_method'         => 'e107',
			'autologinpostsignup' => 1,
			'mailer'              => 'sendmail',
			'sendmail'            => '/bin/false',
		);

		foreach($prefs as $name => $value)
		{
			$I->haveSitePrefUntilAfter($name, $value);
		}

		$I->haveProbe(self::PROBE_FILE, $this->probeSource());
		$I->probe('act=clear');
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->probe('act=clear');
	}

	public function aControlCharacterCodeDoesNotSignInTheMainAdministrator(AcceptanceTester $I)
	{
		$this->followTheLinkAndStaySignedOut($I, '%01');
	}

	public function aSpaceCodeDoesNotSignInTheMainAdministrator(AcceptanceTester $I)
	{
		$this->followTheLinkAndStaySignedOut($I, '%20');
	}

	/** Anyone may hold the link of an account they registered, and send a stranger's browser there. */
	public function aPendingAccountsLinkOnlyActivatesItInAnotherBrowser(AcceptanceTester $I)
	{
		$id = $I->haveMember(self::PENDING, self::PASSWORD, array(
			'user_ban'   => 2,
			'user_sess'  => self::PENDING_CODE,
			'user_class' => '',
		));

		$I->resetAllCookies();
		$I->amOnPage('/signup.php?activate.'.$id.'.'.self::PENDING_CODE);
		$I->see('Your account has now been activated');
		$I->amOnPage('/usersettings.php');
		$I->dontSeeInSource(self::PENDING);
		$this->seeActivated($I, $id);
	}

	/** The control: the browser that signed up is signed in by the link. */
	public function theBrowserThatSignedUpIsSignedInByItsLink(AcceptanceTester $I)
	{
		$I->resetAllCookies();
		$I->amOnPage('/signup.php');
		$I->selectOption('coppa', '1');
		$I->click('newver');
		$I->fillField('loginname', self::PENDING);
		$I->fillField('email', self::EMAIL);
		$I->fillField('password1', self::PASSWORD);
		$I->fillField('password2', self::PASSWORD);
		$I->click('register');

		$this->followTheSignedUpAccountsLink($I);
		$I->seeInSource(self::PENDING);
	}

	/** A form another site submits arrives without cookies, and the check on forms lets it through. */
	public function aSignUpAnotherSiteSentDoesNotCountAsThisBrowsers(AcceptanceTester $I)
	{
		$I->resetAllCookies();
		$I->haveFetchMetadata('cross-site');
		$I->sendPostRequest('/signup.php', array(
			'loginname' => self::PENDING,
			'email'     => self::EMAIL,
			'password1' => self::PASSWORD,
			'password2' => self::PASSWORD,
			'register'  => 'Register',
		));
		$I->haveFetchMetadata(null);

		$this->followTheSignedUpAccountsLink($I);
		$I->dontSeeInSource(self::PENDING);
	}

	/** Follows it in the browser as it is now, and leaves that browser on the member's settings page. */
	private function followTheSignedUpAccountsLink(AcceptanceTester $I)
	{
		$id = $I->grabFromDatabase('e107_user', 'user_id', array('user_loginname' => self::PENDING));
		$code = $I->grabFromDatabase('e107_user', 'user_sess', array('user_id' => $id));
		$I->amOnPage('/signup.php?activate.'.$id.'.'.$code);
		$I->amOnPage('/usersettings.php');
		$this->seeActivated($I, $id);
	}

	private function seeActivated(AcceptanceTester $I, $id)
	{
		$I->assertSame('0', (string) $I->grabFromDatabase('e107_user', 'user_ban', array('user_id' => $id)),
			'a pending account must be activated by its own link');
	}

	/** The admin area must show its login form after the link, never the control panel. */
	private function followTheLinkAndStaySignedOut(AcceptanceTester $I, $code)
	{
		$I->resetAllCookies();
		$I->amOnPage('/signup.php?activate.0.'.$code);
		$I->amOnPage('/e107_admin/admin.php');
		$I->seeElement('input[name=authpass]');
		$I->dontSee(\Helper\AdminLogin::CONTROL_PANEL_MARKER);
	}

	/** Removes the account the sign-up form made, which the Db module does not know about. */
	private function probeSource()
	{
		$name = self::PENDING;

		return <<<PHP
<?php
\$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
e107::getDb()->delete('user', "user_loginname='$name'");
echo "PROBE_OK\n";
PHP;
	}
}
