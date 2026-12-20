<?php

/**
 * The password of an account that always asks for a passkey, at the front end and at the admin login, as the server answers it.
 */
class PasskeyAlwaysAsksCest
{
	use \Test\PasskeyTables;

	const PROBE = 'e107_tests_passkey_always_asks_probe.php';

	const PASSWORD = 'always-asks-password';

	const SIGN_IN_FORM = "<form id='passkey-signin'";

	public function _after(AcceptanceTester $I)
	{
		$I->startFollowingRedirects();
		$I->resetAllCookies();
		$I->restoreSitePrefs();
		$this->dropThePasskeyTables($I);
	}

	public function aMembersPasswordLeadsToThePasskeyPageWithTheNoticeAndSignsNobodyIn(AcceptanceTester $I)
	{
		$this->haveASiteThatCanUsePasskeysWithTheProbeAt($I, self::PROBE);
		$member = $this->haveAnAccountThatAlwaysAsks($I, $I->haveMember('alwaysasks', self::PASSWORD));
		$passkeyPage = $this->probedSiteUrl($I, 'https').ltrim(\Test\PasskeyText::SIGN_IN_PAGE, '/');
		$sessions = $I->probe('act=sessions&user='.$member);

		$I->stopFollowingRedirects();
		$this->postThePassword($I, 'alwaysasks');

		$I->seeResponseCodeIsRedirection();
		$I->seeHttpHeader('Location', $passkeyPage);
		$I->amOnPage(\Test\PasskeyText::SIGN_IN_PAGE);
		$I->seeResponseCodeIs(200);
		$I->see(\Test\PasskeyText::ALWAYS_ASKS);
		$I->seeInSource(self::SIGN_IN_FORM);
		$I->assertSame($sessions, $I->probe('act=sessions&user='.$member), 'no session recorded');
		$I->startFollowingRedirects();
		$I->seeSignedOut();
	}

	public function theAdministratorsPasswordRedrawsTheAdminLoginWithTheNoticeAndItsPasskeyLink(AcceptanceTester $I)
	{
		$this->haveASiteThatCanUsePasskeysWithTheProbeAt($I, self::PROBE);
		$admin = $this->haveAnAccountThatAlwaysAsks($I, $I->grabFromDatabase('e107_user', 'user_id', array('user_loginname' => \Helper\AdminLogin::ADMIN_USER)));
		$link = "a.passkey-signin[href='".$this->addressOf($I, '/e107_admin/admin.php?passkey')."']";
		$sessions = $I->probe('act=sessions&user='.$admin);

		$I->amOnPage(\Helper\AdminLogin::LOGIN_PATH);
		$I->submitAdminLoginForm(\Helper\AdminLogin::ADMIN_USER, \Helper\AdminLogin::ADMIN_PASS);

		$I->see(\Test\PasskeyText::ALWAYS_ASKS);
		$I->seeElement('#admin-login input[name=authname]');
		$I->seeElement($link);
		$I->dontSee(\Helper\AdminLogin::CONTROL_PANEL_MARKER);
		$I->assertSame($sessions, $I->probe('act=sessions&user='.$admin), 'no session recorded');
	}

	public function whilePasskeysCannotBeUsedHereThePasswordStaysOnThePageWithTheNoticeAndWhy(AcceptanceTester $I)
	{
		$this->haveASiteThatCanUsePasskeysWithTheProbeAt($I, self::PROBE);
		$I->haveSitePrefUntilAfter('siteurl', $this->probedSiteUrl($I, 'http'));
		$this->haveAnAccountThatAlwaysAsks($I, $I->haveMember('alwaysasksplain', self::PASSWORD));

		$I->stopFollowingRedirects();
		$this->postThePassword($I, 'alwaysasksplain');

		$I->seeResponseCodeIs(200);
		$I->see(\Test\PasskeyText::ALWAYS_ASKS.' '.\Test\PasskeyText::UNAVAILABLE);
		$I->startFollowingRedirects();
		$I->seeSignedOut();
	}

	public function withPasskeysSwitchedOffThePasswordSignsTheMemberIn(AcceptanceTester $I)
	{
		$this->haveASiteThatCanUsePasskeysWithTheProbeAt($I, self::PROBE);
		$this->haveAnAccountThatAlwaysAsks($I, $I->haveMember('alwaysasksoff', self::PASSWORD));
		$I->haveSitePrefUntilAfter('passkeys', 0);

		$I->loginAsMember('alwaysasksoff', self::PASSWORD);
	}

	public function withPasskeysSwitchedOnBeforeTheirTableIsMadeThePasswordSignsInAndShowsNothingOfIt(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('passkeys', 1);
		$I->haveMember('alwaysasksupdate', self::PASSWORD);

		$this->postThePassword($I, 'alwaysasksupdate');

		$I->dontSeeElement('.s-message');
		$I->dontSee(\Test\PasskeyText::ALWAYS_ASKS);
		$I->seeSignedInAs('alwaysasksupdate');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name
	 * @return void
	 */
	private function postThePassword(AcceptanceTester $I, $name)
	{
		$I->amOnPage('/login.php');
		$I->fillField('username', $name);
		$I->fillField('userpass', self::PASSWORD);
		$I->click('userlogin');
	}
}
