<?php

/**
 * Signing in with a passkey in a real browser, a virtual authenticator answering the browser's prompt: from the login page's link, on a members-only site, as an administrator, and with a passkey the site no longer has.
 *
 * Each test makes the tables the suite's site lacks from core_sql.php, and drops them again.
 */
class PasskeysSignInCest
{
	use \Test\PasskeyBrowser;

	const PROBE = 'e107_tests_passkeys_signin_probe.php';

	const MEMBER = 'passkeysigninmember';

	const LOGIN = '/login.php';

	public function _before(\WebDriverTester $I)
	{
		$this->haveThePasskeyTables($I, self::PROBE);
	}

	public function _after(\WebDriverTester $I)
	{
		$this->forgetTheAddedPasskeys($I);
		$this->dropThePasskeyTables($I);
		$I->restoreSitePrefs();
	}

	/**
	 * @env tls
	 */
	public function aMemberSignsInFromTheLoginPageAndLandsWhereAPasswordSignInLands(\WebDriverTester $I)
	{
		$this->haveASiteWhereAGuestCanSignIn($I);
		$member = $this->amSignedInAsAMemberWithAPasskey($I, self::MEMBER);
		$this->signOut($I);

		$this->seeAPasskeySignInLandWhereAPasswordSignInLands($I, $member);
	}

	/**
	 * @env tls
	 */
	public function anAdministratorWithoutEveryPermissionLandsWhereAPasswordSignInLands(\WebDriverTester $I)
	{
		$this->haveASiteWhereAGuestCanSignIn($I);
		$member = $this->amSignedInAsAMemberWithAPasskey($I, self::MEMBER, array('user_admin' => 1, 'user_perms' => 'B'));
		$this->signOut($I);

		$this->seeAPasskeySignInLandWhereAPasswordSignInLands($I, $member);
	}

	/**
	 * Signs in from the login page with the password and then, signed out again, with the passkey.
	 *
	 * @param \WebDriverTester $I
	 * @param int $member
	 * @return void
	 */
	private function seeAPasskeySignInLandWhereAPasswordSignInLands(\WebDriverTester $I, $member)
	{
		$I->amOnPage(self::LOGIN);
		$I->fillField('#login-page input[name=username]', self::MEMBER);
		$I->fillField('#login-page input[name=userpass]', \Helper\ForumFixture::MEMBER_PASS);
		$I->click('#login-page input[name=userlogin]');
		$I->waitForJS('return location.pathname.indexOf("login.php") === -1;', 15);
		$landing = $I->grabFromCurrentUrl();
		$this->signOut($I);
		$sessions = $this->probedCount($I, 'sessions', $member);

		$I->amOnPage(self::LOGIN);
		$I->click('Sign in with a passkey');
		$this->waitToLeaveTheSignInPage($I);

		$I->assertSame($landing, $I->grabFromCurrentUrl());
		$I->assertSame($sessions + 1, $this->probedCount($I, 'sessions', $member), 'the sign-in is recorded as a password sign-in is');
		$I->assertSame(1, $this->probedCount($I, 'used', $member));

		$I->amOnPage(\Test\PasskeyText::PASSKEYS_PAGE);
		$I->waitForElementVisible('.passkey-list', 10);
		$I->dontSee('Never', '.passkey-list');
	}

	/**
	 * @env tls
	 */
	public function aPasskeyTheSiteNoLongerHasDoesNotSignIn(\WebDriverTester $I)
	{
		$this->haveASiteWhereAGuestCanSignIn($I);
		$member = $this->amSignedInAsAMemberWithAPasskey($I, self::MEMBER);
		$this->signOut($I);
		$I->probe('act=forget&user='.$member);
		$sessions = $this->probedCount($I, 'sessions', $member);

		$I->amOnPage(\Test\PasskeyText::SIGN_IN_PAGE);
		$I->waitForElement('form#passkey-signin[data-passkey-wait]', 15);

		$I->see(\Test\PasskeyText::REFUSED, '.alert');
		$I->seeElement('#passkey-signin [data-passkey-start]');
		$I->assertSame($sessions, $this->probedCount($I, 'sessions', $member));
		$I->amOnPage(\Test\PasskeyText::PASSKEYS_PAGE);
		$I->seeInCurrentUrl(self::LOGIN);
	}

	/**
	 * @env tls
	 */
	public function aMembersOnlySiteLetsAGuestSignInWithAPasskey(\WebDriverTester $I)
	{
		$this->haveASiteWhereAGuestCanSignIn($I);
		$member = $this->amSignedInAsAMemberWithAPasskey($I, self::MEMBER);
		$this->signOut($I);
		$I->haveSitePrefUntilAfter('membersonly_enabled', 1);

		$I->amOnPage('/news.php');
		$I->seeInCurrentUrl(self::LOGIN);
		$I->click('Sign in with a passkey');
		$this->waitToLeaveTheSignInPage($I);

		$I->seeInCurrentUrl('/news.php');
		$I->assertSame(1, $this->probedCount($I, 'used', $member));
	}

	/**
	 * @env tls
	 */
	public function anAdministratorSignsInOnTheFrontEnd(\WebDriverTester $I)
	{
		$this->haveASiteWhereAGuestCanSignIn($I);
		$this->amSignedInAsTheAdministratorWithAPasskey($I);
		$this->signOut($I);
		$sessions = $this->probedCount($I, 'sessions', 1);

		$I->amOnPage(\Test\PasskeyText::SIGN_IN_PAGE);
		$this->waitToLeaveTheSignInPage($I);

		$I->assertSame($sessions + 1, $this->probedCount($I, 'sessions', 1));
		$I->assertSame(1, $this->probedCount($I, 'used', 1));
		$I->amOnPage(\Test\PasskeyText::PASSKEYS_PAGE);
		$I->waitForElementVisible('.passkey-list', 10);
		$I->dontSee('Never', '.passkey-list');
	}

	/**
	 * Pins that the sign-in page is sent with Cache-Control no-store.
	 *
	 * @env tls
	 */
	public function theSignInPageIsNeverStored(\WebDriverTester $I)
	{
		$this->haveASiteWhereAGuestCanSignIn($I);

		$answer = $I->executeAsyncJS(
			'var done = arguments[arguments.length - 1];'
			.'fetch(arguments[0], {credentials: "same-origin"})'
			.'.then(function (r) { return r.text().then(function (t) { done([r.status, r.headers.get("cache-control"), t.indexOf("passkey_ticket") > -1]); }); },'
			.' function (e) { done([0, String(e), false]); });',
			array(\Test\PasskeyText::SIGN_IN_PAGE)
		);

		$I->assertSame(200, $answer[0]);
		$I->assertTrue($answer[2], 'the answer was not the sign-in page');
		$I->assertStringContainsString('no-store', (string) $answer[1]);
	}

	/**
	 * A site that can use passkeys, with the login page open to guests, until the test ends.
	 *
	 * @param \WebDriverTester $I
	 * @return void
	 */
	private function haveASiteWhereAGuestCanSignIn(\WebDriverTester $I)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$I->haveSitePrefUntilAfter('user_reg', 1);
	}
}
