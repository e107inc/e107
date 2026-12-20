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

	const SIGN_IN = '/index.php?passkey';

	const PAGE = '/index.php?passkeys';

	const REFUSED = 'You could not be signed in with that passkey.';

	/** @var int[] the accounts whose passkeys this test added */
	private $accounts = array();

	public function _before(\WebDriverTester $I)
	{
		$this->haveThePasskeyTables($I, self::PROBE);
		$this->accounts = array();
	}

	public function _after(\WebDriverTester $I)
	{
		foreach($this->accounts as $account)
		{
			$I->probe('act=forget&user='.$account);
		}

		$this->dropThePasskeyTables($I);
		$I->restoreSitePrefs();
	}

	/**
	 * @env tls
	 */
	public function aMemberSignsInFromTheLoginPageAndLandsWhereAPasswordSignInLands(\WebDriverTester $I)
	{
		$this->haveASiteWhereAGuestCanSignIn($I);
		$member = $this->amSignedInAsAMemberWithAPasskey($I);
		$this->signOut($I);

		$this->seeAPasskeySignInLandWhereAPasswordSignInLands($I, $member);
	}

	/**
	 * @env tls
	 */
	public function anAdministratorWithoutEveryPermissionLandsWhereAPasswordSignInLands(\WebDriverTester $I)
	{
		$this->haveASiteWhereAGuestCanSignIn($I);
		$member = $this->amSignedInAsAMemberWithAPasskey($I, array('user_admin' => 1, 'user_perms' => 'B'));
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

		$I->amOnPage(self::PAGE);
		$I->waitForElementVisible('.passkey-list', 10);
		$I->dontSee('Never', '.passkey-list');
	}

	/**
	 * @env tls
	 */
	public function aPasskeyTheSiteNoLongerHasDoesNotSignIn(\WebDriverTester $I)
	{
		$this->haveASiteWhereAGuestCanSignIn($I);
		$member = $this->amSignedInAsAMemberWithAPasskey($I);
		$this->signOut($I);
		$I->probe('act=forget&user='.$member);
		$sessions = $this->probedCount($I, 'sessions', $member);

		$I->amOnPage(self::SIGN_IN);
		$I->waitForElement('form#passkey-signin[data-passkey-wait]', 15);

		$I->see(self::REFUSED, '.alert');
		$I->seeElement('#passkey-signin [data-passkey-start]');
		$I->assertSame($sessions, $this->probedCount($I, 'sessions', $member));
		$I->amOnPage(self::PAGE);
		$I->seeInCurrentUrl(self::LOGIN);
	}

	/**
	 * @env tls
	 */
	public function aMembersOnlySiteLetsAGuestSignInWithAPasskey(\WebDriverTester $I)
	{
		$this->haveASiteWhereAGuestCanSignIn($I);
		$member = $this->amSignedInAsAMemberWithAPasskey($I);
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
		$I->amSignedInAs();
		$I->haveVirtualAuthenticator();
		$this->accounts[] = 1;
		$this->addAPasskey($I, \Helper\AdminLogin::ADMIN_PASS);
		$this->signOut($I);
		$sessions = $this->probedCount($I, 'sessions', 1);

		$I->amOnPage(self::SIGN_IN);
		$this->waitToLeaveTheSignInPage($I);

		$I->assertSame($sessions + 1, $this->probedCount($I, 'sessions', 1));
		$I->assertSame(1, $this->probedCount($I, 'used', 1));
		$I->amOnPage(self::PAGE);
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
			array(self::SIGN_IN)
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

	/**
	 * @param \WebDriverTester $I
	 * @param array<string, mixed> $row more for the member's user row
	 * @return int the member's id
	 */
	private function amSignedInAsAMemberWithAPasskey(\WebDriverTester $I, array $row = array())
	{
		$member = (int) $I->haveForumMember(self::MEMBER);
		$this->accounts[] = $member;

		if(!empty($row))
		{
			$I->updateInDatabase('e107_user', $row, array('user_id' => $member));
		}

		$I->amSignedInAs(self::MEMBER);
		$I->haveVirtualAuthenticator();
		$this->addAPasskey($I, \Helper\ForumFixture::MEMBER_PASS);

		return $member;
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $password
	 * @return void
	 */
	private function addAPasskey(\WebDriverTester $I, $password)
	{
		$I->amOnPage(self::PAGE);
		$I->waitForElementVisible('#passkey-add', 10);
		$this->addAPasskeyNamed($I, 'Phone', $password);
		$I->waitForElement('.alert-success', 15);
		$I->see('Passkey Phone added.', '.alert-success');
		$I->see('Never', '.passkey-list');
	}

	/**
	 * @param \WebDriverTester $I
	 * @return void
	 */
	private function signOut(\WebDriverTester $I)
	{
		$I->amOnPage('/index.php?logout');
		$I->click('form button[type=submit]');
		$I->waitForJS('return location.search.indexOf("logout") === -1;', 10);
	}

	/**
	 * The page asks the authenticator as it loads, and the browser posts its answer.
	 *
	 * @param \WebDriverTester $I
	 * @return void
	 */
	private function waitToLeaveTheSignInPage(\WebDriverTester $I)
	{
		$I->assertNotFalse(\Test\Poll::until(function () use ($I) { return strpos($I->grabFromCurrentUrl(), 'passkey') === false; }, 15), 'the browser left the sign-in page');
	}
}
