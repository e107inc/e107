<?php

/**
 * A member's passkeys in a real browser: the switch, the settings row, and a passkey added, renamed and removed
 * with a virtual authenticator answering the browser's prompt.
 *
 * The suite's site is the v2.3.0 dump, which has neither the passkey table nor the table that records a sign-in's
 * handle, so each test makes the ones it lacks from core_sql.php and drops them again.
 */
class PasskeysEnrolCest
{
	use \Test\PasskeyBrowser;

	const PROBE = 'e107_tests_passkeys_enrol_probe.php';

	const MEMBER = 'passkeyenrolmember';

	const NAME = '<b>x</b>[b]y[/b]';

	const SETTINGS = '/usersettings.php';

	/** @var int|null */
	private $member;

	public function _before(\WebDriverTester $I)
	{
		$this->haveThePasskeyTables($I, self::PROBE);
		$this->member = null;
	}

	public function _after(\WebDriverTester $I)
	{
		if(null !== $this->member)
		{
			$I->probe('act=forget&user='.$this->member);
		}

		$this->dropThePasskeyTables($I);
		$I->restoreSitePrefs();
	}

	/**
	 * @env tls
	 */
	public function aMemberAddsRenamesAndRemovesAPasskey(\WebDriverTester $I)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$this->amSignedInAsAMember($I);
		$I->haveVirtualAuthenticator();

		$I->amOnPage(self::SETTINGS);
		$I->see('None yet', '.passkey-count');
		$I->click('Manage passkeys');
		$I->waitForElementVisible('#passkey-add', 10);
		$I->seeInCurrentUrl(\Test\PasskeyText::PASSKEYS_PAGE);

		$this->addAPasskeyNamed($I, self::NAME, 'not the password');
		$I->waitForText('That is not your current password.', 10);
		$I->assertSame(array(), $I->grabVirtualCredentials());
		$I->dontSeeElement('form[data-passkey-ceremony]');

		$this->addAPasskeyNamed($I, self::NAME, \Helper\ForumFixture::MEMBER_PASS);
		$I->waitForElement('.alert-success', 15);
		$I->see('Passkey '.self::NAME.' added.', '.alert-success');

		$credentials = $I->grabVirtualCredentials();
		$I->assertCount(1, $credentials);
		$I->assertSame(parse_url($this->origin($I), PHP_URL_HOST), $credentials[0]['rpId']);
		$I->see(self::NAME, '.passkey-list bdi');
		$I->dontSeeElement('.passkey-list b');
		$I->dontSeeElement('.passkey-list strong');

		$I->click('Rename', '.passkey-list');
		$I->waitForElementVisible('#passkey-rename', 10);
		$I->seeInField('#passkey-rename input[name=passkey_name]', self::NAME);
		$I->fillField('#passkey-rename input[name=passkey_name]', 'Laptop '.self::NAME);
		$I->click('#passkey-rename button[type=submit]');
		$I->waitForText('Passkey renamed.', 10);
		$I->see('Laptop '.self::NAME, '.passkey-list bdi');

		$I->click('Remove', '.passkey-list');
		$I->waitForElementVisible('#passkey-remove', 10);
		$I->see('Laptop '.self::NAME, '#passkey-remove bdi');
		$I->see('Removing it here does not delete it from your device or password manager.', '#passkey-remove');
		$I->fillField('#passkey-remove input[name=passkey_password]', \Helper\ForumFixture::MEMBER_PASS);
		$I->click('#passkey-remove button[type=submit]');
		$I->waitForText('Passkey Laptop '.self::NAME.' removed.', 10);
		$I->see('You have no passkeys yet.');
		$I->assertSame(0, $this->probedCount($I, 'count', $this->member));

		$I->amOnPage(self::SETTINGS);
		$I->see('None yet', '.passkey-count');
	}

	/**
	 * @env tls
	 */
	public function theCreationViewIsNeverStored(\WebDriverTester $I)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$this->amSignedInAsAMember($I);

		$I->amOnPage(\Test\PasskeyText::PASSKEYS_PAGE);
		$I->waitForElementVisible('#passkey-add', 10);

		$answer = $I->executeAsyncJS(
			'var done = arguments[arguments.length - 1], form = document.getElementById("passkey-add"), data = new FormData(form);'
			.'data.set("passkey_name", "Phone"); data.set("passkey_password", arguments[0]);'
			.'fetch(form.action, {method: "POST", body: data, credentials: "same-origin"})'
			.'.then(function (r) { return r.text().then(function (t) { done([r.status, r.headers.get("cache-control"), t.indexOf("data-passkey-ceremony") > -1]); }); },'
			.' function (e) { done([0, String(e), false]); });',
			array(\Helper\ForumFixture::MEMBER_PASS)
		);

		$I->assertSame(200, $answer[0]);
		$I->assertTrue($answer[2], 'the answer was not the creation view');
		$I->assertStringContainsString('no-store', (string) $answer[1]);
	}

	/**
	 * @env tls
	 */
	public function atATwinOfTheSiteUrlAMemberIsToldWherePasskeysWork(\WebDriverTester $I)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$this->amSignedInAsAMember($I);
		$I->haveVirtualAuthenticator();

		$I->amOnPage(\Test\PasskeyText::PASSKEYS_PAGE);
		$I->waitForElementVisible('#passkey-add', 10);
		$this->addAPasskeyNamed($I, 'Laptop', \Helper\ForumFixture::MEMBER_PASS);
		$I->waitForElement('.alert-success', 15);
		$I->see('Passkey Laptop added.', '.alert-success');

		$twin = 'https://www.'.parse_url($this->origin($I), PHP_URL_HOST).'/';
		$I->haveSitePrefUntilAfter('siteurl', $twin);
		$I->amOnPage(\Test\PasskeyText::PASSKEYS_PAGE);

		$I->waitForText('Passkeys on this site work at', 10);
		$I->see($twin, 'a[href="'.$twin.'index.php?passkeys"]');
		$I->see('You can still remove the ones you have.');
		$I->dontSee('This site cannot use passkeys at the moment.');
		$I->dontSeeElement('#passkey-add');
		$I->see('Remove', '.passkey-list');
	}

	/**
	 * @env http
	 */
	public function overPlainHttpAtTheSiteUrlsHostTheListSaysWherePasskeysWorkInPlaceOfTheFormToAddOne(\WebDriverTester $I)
	{
		$I->amOnPage('/');
		$siteUrl = 'https://'.parse_url($this->origin($I), PHP_URL_HOST).'/';
		$I->haveSitePrefUntilAfter('siteurl', $siteUrl);
		$I->haveSitePrefUntilAfter('passkeys', 1);
		$this->amSignedInAsAMember($I);

		$I->amOnPage(\Test\PasskeyText::PASSKEYS_PAGE);
		$I->waitForElementVisible('[data-passkey-insecure]', 10);
		$I->see('Passkeys on this site work at', '[data-passkey-insecure]');
		$I->see($siteUrl, '[data-passkey-insecure] a[href="'.$siteUrl.'index.php?passkeys"]');
		$I->dontSeeElement('#passkey-add');
		$I->dontSee('Add a passkey');
		$I->dontSeeElement('[data-passkey-unsupported]');
	}

	/**
	 * @env tls
	 */
	public function inABrowserWithoutPasskeySupportTheListSaysSoInPlaceOfTheFormToAddOne(\WebDriverTester $I)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$this->amSignedInAsAMember($I);
		$I->haveABrowserWithoutWebAuthn();

		$I->amOnPage(\Test\PasskeyText::PASSKEYS_PAGE);
		$I->waitForElementVisible('[data-passkey-unsupported]', 10);
		$I->see('This browser cannot use passkeys.', '[data-passkey-unsupported]');
		$I->dontSeeElement('#passkey-add');
		$I->dontSee('Add a passkey');
		$I->dontSeeElement('[data-passkey-insecure]');
	}

	/**
	 * @env tls
	 */
	public function theListShowsItsOwnNoteAndHidesItsOwnFormWhateverElseThePageCarries(\WebDriverTester $I)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$this->amSignedInAsAMember($I);
		$I->haveABrowserWithoutWebAuthn();
		$I->haveEveryPageStartWith("<div id='elsewhere'><div data-passkey-insecure='' hidden='hidden'>Not the list's</div><div data-passkey-unsupported='' hidden='hidden'>Not the list's</div><div data-passkey-add=''>Kept</div></div>");

		$I->amOnPage(\Test\PasskeyText::PASSKEYS_PAGE);
		$I->waitForElementVisible('[data-passkey-offer] > [data-passkey-unsupported]', 10);
		$I->dontSeeElement('#passkey-add');
		$I->see('Kept', '#elsewhere');
		$I->dontSee("Not the list's");
	}

	/**
	 * @env tls
	 */
	public function withTheSwitchOffNothingIsOfferedAndThePageLeadsAway(\WebDriverTester $I)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$I->haveSitePrefUntilAfter('passkeys', 0);
		$this->amSignedInAsAMember($I);

		$I->amOnPage(self::SETTINGS);
		$I->seeElement('input[name=password2]');
		$I->dontSee('Passkeys');
		$I->dontSeeElement('.passkey-count');

		$I->amOnPage(\Test\PasskeyText::PASSKEYS_PAGE);
		$I->waitForElement('input[name=password2]', 10);
		$I->seeInCurrentUrl(self::SETTINGS);
		$I->dontSeeElement('form[id^=passkey-]');
	}

	/**
	 * @env tls
	 * @example ["css/modern-light.css"]
	 * @example ["css/modern-dark.css"]
	 */
	public function theSecurityRowHasNoNoteWhenNothingStandsInTheWay(\WebDriverTester $I, \Codeception\Example $example)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$I->haveSitePrefUntilAfter('admincss', $example[0]);
		$I->amSignedInAs();

		$this->amOnTheSecurityPanel($I);
		$I->seeElementInDOM('#core-prefs-security input[type=hidden][name=passkeys][value="1"]');
		$I->assertSame(0, (int) $I->executeJS('return document.querySelector("#core-prefs-security input[name=passkeys]").closest("td").querySelectorAll(".text-warning").length;'));
	}

	/**
	 * @env http
	 * @example ["css/modern-light.css"]
	 * @example ["css/modern-dark.css"]
	 */
	public function overPlainHttpTheSecurityRowSaysWhy(\WebDriverTester $I, \Codeception\Example $example)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$I->haveSitePrefUntilAfter('admincss', $example[0]);
		$I->amSignedInAs();

		$this->amOnTheSecurityPanel($I);
		$I->see('Passkeys need the Site URL (under Site Information) to be this site\'s full address, starting with https:// and using a domain name, not an IP address. If the site is also reached at a second domain, list that domain under Trusted Hosts on the same page before you save.', '#core-prefs-security .has-warning .text-warning');
	}

	/**
	 * @env http
	 */
	public function overPlainHttpAMemberIsOfferedNothing(\WebDriverTester $I)
	{
		$this->haveASiteThatCanUsePasskeys($I);
		$this->amSignedInAsAMember($I);

		$I->amOnPage(self::SETTINGS);
		$I->seeElement('input[name=password2]');
		$I->dontSeeElement('.passkey-count');

		$I->amOnPage(\Test\PasskeyText::PASSKEYS_PAGE);
		$I->waitForElement('input[name=password2]', 10);
		$I->seeInCurrentUrl(self::SETTINGS);
		$I->dontSeeElement('form[id^=passkey-]');
	}

	/**
	 * @param \WebDriverTester $I
	 * @return void
	 */
	private function amOnTheSecurityPanel(\WebDriverTester $I)
	{
		$I->amOnPage('/e107_admin/prefs.php');
		$I->click("a.e-nav-pane[href='#core-prefs-security']");
		$I->waitForElementVisible('#core-prefs-security', 10);
		$I->waitForEffectsEnded('#core-prefs-security', 10);
	}

	/**
	 * @param \WebDriverTester $I
	 * @return void
	 */
	private function amSignedInAsAMember(\WebDriverTester $I)
	{
		$this->member = (int) $I->haveForumMember(self::MEMBER);
		$I->amSignedInAs(self::MEMBER);
	}
}
