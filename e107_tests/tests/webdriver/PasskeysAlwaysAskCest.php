<?php

/**
 * An account that always asks for a passkey, in a real browser with a virtual authenticator answering: a member switches it on and their password leads to the passkey that signs them in, an administrator's removal of their passkeys lets the password in again, the admin login asks an administrator the same way, and the Security row counts the accounts.
 *
 * Each test makes the tables the suite's site lacks from core_sql.php, and drops them again.
 */
class PasskeysAlwaysAskCest
{
	use \Test\PasskeyBrowser;

	const PROBE = 'e107_tests_passkeys_always_ask_probe.php';

	const MEMBER = 'passkeyalwaysaskmember';

	const LOGIN = '/login.php';

	const ADMIN_LINK = "#admin-login a.passkey-signin[href$='/e107_admin/admin.php?passkey']";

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
	 * @group sign-in
	 */
	public function aMemberSwitchesItOnAndTheirPasswordLeadsToThePasskeyThatSignsThemIn(\WebDriverTester $I)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$member = $this->amSignedInAsAMemberWithAPasskey($I, self::MEMBER);

		$this->switchItOn($I, \Helper\ForumFixture::MEMBER_PASS);
		$I->see('Your account always asks for a passkey and this is its last one for this site, so it cannot be removed. Add another passkey first, or stop always asking.', '.passkey-list');
		$I->dontSeeElement('.passkey-list a[href*="remove="]');
		$I->seeElement('#passkey-stop-asking');
		$this->signOut($I);
		$sessions = $this->probedCount($I, 'sessions', $member);

		$I->amOnPage(self::LOGIN);
		$origin = $this->origin($I);
		$answer = $I->executeAsyncJS(
			'var done = arguments[arguments.length - 1], form = document.querySelector("#login-page input[name=username]").form, data = new FormData(form);'
			.'data.set("username", arguments[0]); data.set("userpass", arguments[1]); data.set("userlogin", "1");'
			.'fetch(form.action, {method: "POST", body: data, credentials: "same-origin"})'
			.'.then(function (r) { return r.text().then(function (t) { done([r.url, t]); }); }, function (e) { done(["", String(e)]); });',
			array(self::MEMBER, \Helper\ForumFixture::MEMBER_PASS)
		);

		$I->assertSame($origin.\Test\PasskeyText::SIGN_IN_PAGE, $answer[0]);
		$I->assertStringContainsString(\Test\PasskeyText::ALWAYS_ASKS, $answer[1]);
		$I->assertStringContainsString("<form id='passkey-signin'", $answer[1]);
		$I->assertSame($sessions, $this->probedCount($I, 'sessions', $member), 'the password signed nobody in');

		$this->postThePassword($I, self::MEMBER, \Helper\ForumFixture::MEMBER_PASS);
		$I->waitForJS('return location.pathname.indexOf("login.php") === -1 && location.search.indexOf("passkey") === -1;', 15);

		$I->assertSame($sessions + 1, $this->probedCount($I, 'sessions', $member), 'the passkey signed the member in');
		$I->assertSame(1, $this->probedCount($I, 'used', $member));
	}

	/**
	 * @env tls
	 * @group sign-in
	 */
	public function aStoppedSignInIsSentToThePasskeyPageAtTheSitesAddressWithTheNotice(\WebDriverTester $I)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$origin = $this->origin($I);
		$this->haveAnAccountThatAlwaysAsks($I, $I->haveForumMember(self::MEMBER));

		$I->amOnUrl('http://'.parse_url($origin, PHP_URL_HOST));
		$this->postThePassword($I, self::MEMBER, \Helper\ForumFixture::MEMBER_PASS);

		$I->waitForText(\Test\PasskeyText::ALWAYS_ASKS, 15);
		$I->assertSame($origin.\Test\PasskeyText::SIGN_IN_PAGE, $I->executeJS('return location.href;'));
	}

	/**
	 * @env tls
	 * @group sign-in
	 */
	public function anAdministratorRemovesTheMembersPasskeysAndTheirPasswordSignsThemInAgain(\WebDriverTester $I)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$member = $this->haveAnAccountThatAlwaysAsks($I, $I->haveForumMember(self::MEMBER));

		$this->postThePassword($I, self::MEMBER, \Helper\ForumFixture::MEMBER_PASS);
		$I->waitForText(\Test\PasskeyText::ALWAYS_ASKS, 15);
		$I->seeInCurrentUrl(\Test\PasskeyText::SIGN_IN_PAGE);
		$sessions = $this->probedCount($I, 'sessions', $member);

		$I->amSignedInAs();
		$I->amOnPage(\Test\RemovePasskeysText::USERS_LIST);
		$this->chooseRemovePasskeys($I, $member);
		$I->seeInPopup(\Test\RemovePasskeysText::question(self::MEMBER));
		$I->acceptPopup();
		$I->waitForText(\Test\RemovePasskeysText::removed(1), 15);
		$this->signOut($I);

		$this->postThePassword($I, self::MEMBER, \Helper\ForumFixture::MEMBER_PASS);
		$I->waitForJS('return location.pathname.indexOf("login.php") === -1;', 15);

		$I->dontSee(\Test\PasskeyText::ALWAYS_ASKS);
		$I->assertSame($sessions + 1, $this->probedCount($I, 'sessions', $member), 'the password signed the member in');
	}

	/**
	 * @env tls
	 * @group sign-in
	 */
	public function theAdminLoginAsksAnAdministratorWhoSwitchedItOnForTheirPasskey(\WebDriverTester $I)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$administrator = $this->amSignedInAsTheAdministratorWithAPasskey($I);
		$this->switchItOn($I, \Helper\AdminLogin::ADMIN_PASS);
		$this->signOut($I);
		$sessions = $this->probedCount($I, 'sessions', $administrator);

		$I->amOnPage(\Helper\AdminLogin::LOGIN_PATH);
		$I->submitAdminLoginForm(\Helper\AdminLogin::ADMIN_USER, \Helper\AdminLogin::ADMIN_PASS);
		$I->waitForText(\Test\PasskeyText::ALWAYS_ASKS, 15);

		$I->seeElement('#admin-login input[name=authname]');
		$I->seeElement(self::ADMIN_LINK);
		$I->dontSee(\Helper\AdminLogin::CONTROL_PANEL_MARKER);
		$I->assertSame($sessions, $this->probedCount($I, 'sessions', $administrator), 'the password signed nobody in');

		$I->amOnPage(\Helper\AdminLogin::LOGIN_PATH);
		$I->click(self::ADMIN_LINK);
		$I->waitForText(\Helper\AdminLogin::CONTROL_PANEL_MARKER, 15);

		$I->assertSame($sessions + 1, $this->probedCount($I, 'sessions', $administrator), 'the passkey signed the administrator in');
		$I->assertSame(1, $this->probedCount($I, 'used', $administrator));
	}

	/**
	 * @env tls
	 * @example ["css/modern-light.css"]
	 * @example ["css/modern-dark.css"]
	 */
	public function theSecurityRowCountsTheAccountsThatAlwaysAsk(\WebDriverTester $I, \Codeception\Example $example)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$I->haveSitePrefUntilAfter('admincss', $example[0]);
		$this->haveAnAccountThatAlwaysAsks($I, $I->haveForumMember(self::MEMBER));
		$this->haveAnAccountThatAlwaysAsks($I, $I->haveForumMember(self::MEMBER.'2'));
		$I->amSignedInAs();

		$this->amOnTheSecurityPanel($I);

		$I->see('2 accounts always ask for a passkey. Their passkeys work only at the address in Site URL (under Site Information), so moving the site to another address locks them out until an administrator removes their passkeys. If one of them is yours, stop always asking before you move the site.', '#core-prefs-security .has-warning .text-warning');
	}

	/**
	 * Fills the Passkeys page's form that switches always asking for a passkey on, and waits for the page to say it is.
	 *
	 * @param \WebDriverTester $I
	 * @param string $password
	 * @return void
	 */
	private function switchItOn(\WebDriverTester $I, $password)
	{
		$I->amOnPage(\Test\PasskeyText::PASSKEYS_PAGE);
		$I->waitForElementVisible('#passkey-always-ask', 10);
		$I->see('If you are this site\'s only main administrator, your passkeys would have to be removed in the database.', '#passkey-always-ask');
		$I->see('Switching it on signs you out everywhere else.', '#passkey-always-ask');
		$I->fillField('#passkey-always-ask input[name=passkey_password]', $password);
		$I->click('#passkey-always-ask button[type=submit]');
		$I->waitForText('Your account now always asks for a passkey.', 10);
	}

	/**
	 * Sends the login page's form with this name and password.
	 *
	 * @param \WebDriverTester $I
	 * @param string $name
	 * @param string $password
	 * @return void
	 */
	private function postThePassword(\WebDriverTester $I, $name, $password)
	{
		$I->amOnPage(self::LOGIN);
		$I->fillField('#login-page input[name=username]', $name);
		$I->fillField('#login-page input[name=userpass]', $password);
		$I->click('#login-page input[name=userlogin]');
	}
}
