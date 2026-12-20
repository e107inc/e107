<?php

/**
 * The admin login's link to its passkey step, the step as the server draws and answers it, and what the password and the passkey ways in share; {@see PasskeysAdminLoginCest} signs in there with a passkey in a real browser.
 */
class AdminLoginPasskeyCest
{
	use \Test\PasskeyTables;

	const PROBE = 'e107_tests_admin_login_passkey_probe.php';

	const STEP = '/e107_admin/admin.php?passkey';

	const PASSWORD_FORM = "<form id='admin-login' method='post'";

	const STEP_FORM = "<form id='passkey-signin'";

	const EXPIRED = 'The form has expired. Try again.';

	/** The folder of a plugin this test writes its files into. */
	const PLUGIN = 'e107_tests_admin_login_plugin';

	/** e_UC_ADMIN */
	const CLASS_ADMIN = 254;

	public function _after(AcceptanceTester $I)
	{
		$I->deleteHeader('Sec-Fetch-Site');
		$I->deleteHeader('Sec-Fetch-Mode');
		$I->deleteHeader('Sec-Fetch-Dest');
		$I->deleteHeader('X-Requested-With');
		$I->startFollowingRedirects();
		$I->resetAllCookies();
		$I->restoreSitePrefs();
		$I->removeAppPath('e107_plugins/'.self::PLUGIN);
		$this->dropThePasskeyTables($I);
	}

	public function withTheSwitchOffTheAdminLoginOffersNoPasskeyAndIgnoresTheQueryWord(AcceptanceTester $I)
	{
		$this->haveASiteThatCanUsePasskeysWithTheProbeAt($I, self::PROBE);
		$I->haveSitePrefUntilAfter('passkeys', 0);

		$this->seeThePasswordFormAloneAt($I, array(\Helper\AdminLogin::LOGIN_PATH, self::STEP));
	}

	public function whilePasskeysCannotBeUsedHereTheAdminLoginOffersNoPasskeyAndIgnoresTheQueryWord(AcceptanceTester $I)
	{
		$this->haveASiteThatCanUsePasskeysWithTheProbeAt($I, self::PROBE);
		$I->haveSitePrefUntilAfter('siteurl', $this->probedSiteUrl($I, 'http'));

		$this->seeThePasswordFormAloneAt($I, array(\Helper\AdminLogin::LOGIN_PATH, self::STEP));
	}

	public function whereAPasskeyCanBeUsedTheLoginLinksToTheStepAndIsOtherwiseAsItWas(AcceptanceTester $I)
	{
		$this->haveASiteThatCanUsePasskeysWithTheProbeAt($I, self::PROBE);
		$link = " <a class='passkey-signin btn btn-default' href='".$this->addressOf($I, self::STEP)."'>Sign in with a passkey</a>";
		$I->haveSitePrefUntilAfter('passkeys', 0);
		$I->amOnPage(\Helper\AdminLogin::LOGIN_PATH);
		$off = $this->withoutWhatEachRequestChanges($I->grabPageSource());

		$I->haveSitePrefUntilAfter('passkeys', 1);
		$I->amOnPage(\Helper\AdminLogin::LOGIN_PATH);
		$on = $this->withoutWhatEachRequestChanges($I->grabPageSource());

		$I->assertSame(1, substr_count($on, $link));
		$I->assertSame($off, str_replace($link, '', $on));
		$I->assertGreaterThan(strpos($on, "name='authsubmit'"), strpos($on, $link));
		$I->assertLessThan(strpos($on, "name='__logindest'"), strpos($on, $link));
	}

	public function theStepIsThePasskeySignInFormInTheAdminLoginsBox(AcceptanceTester $I)
	{
		$this->haveASiteThatCanUsePasskeysWithTheProbeAt($I, self::PROBE);
		$login = $this->addressOf($I, \Helper\AdminLogin::LOGIN_PATH);
		$step = $this->addressOf($I, self::STEP);

		foreach(array(self::STEP, self::STEP.'&x=1') as $address)
		{
			$I->amOnPage($address);

			$I->seeResponseCodeIs(200);
			$I->seeInSource(self::STEP_FORM." method='post' action='".$step."' data-passkey-ceremony='get' data-passkey-options='");
			$I->seeInSource('js/core/passkey.js');
			$I->seeElement('#login-admin .panel-body form#passkey-signin');
			$I->seeElement("#passkey-signin a[href='".$login."']");
			$I->seeElement('#passkey-signin [data-passkey-start]');
			$I->dontSeeInSource(self::PASSWORD_FORM);
			$I->dontSeeElement('input[name=authname]');
			$I->dontSeeInSource("<div id='login-template'>");
			$I->assertStringContainsString('no-store', (string) $I->grabHttpHeader('Cache-Control'));
		}
	}

	public function aQueryThatDoesNotLeadWithTheWordDrawsThePasswordForm(AcceptanceTester $I)
	{
		$this->haveASiteThatCanUsePasskeysWithTheProbeAt($I, self::PROBE);

		foreach(array('/e107_admin/admin.php?passkeys', '/e107_admin/admin.php?x=1&passkey', '/e107_admin/admin.php?passkey=1', '/e107_admin/admin.php?Passkey') as $address)
		{
			$I->amOnPage($address);

			$I->seeResponseCodeIs(200);
			$I->seeInSource(self::PASSWORD_FORM);
			$I->dontSeeInSource(self::STEP_FORM);
		}
	}

	public function theStepAsksForNoCode(AcceptanceTester $I)
	{
		$this->haveASiteThatCanUsePasskeysWithTheProbeAt($I, self::PROBE);
		$I->haveSitePrefUntilAfter('admincode', 1);

		$I->amOnPage(\Helper\AdminLogin::LOGIN_PATH);
		$I->seeElement('#admin-login input[name=code_verify]');

		$I->amOnPage(self::STEP);
		$I->seeInSource(self::STEP_FORM);
		$I->dontSeeElement('input[name=code_verify]');
	}

	public function aRefusedPasskeyDrawsTheStepAgainAndIsNotedAsAFailedAdminLoginWithNothingPosted(AcceptanceTester $I)
	{
		$this->haveASiteThatCanUsePasskeysWithTheProbeAt($I, self::PROBE);
		$I->haveSitePrefUntilAfter('roll_log_active', 1);
		$form = $this->theStepsForm($I);
		$form['passkey_answer'] = '{"id":"AdminLoginPasskeyCestAnswer"}';
		$failures = $I->grabFailedAdminLoginCount();

		$I->sendPostRequest(self::STEP, $form);

		$I->seeResponseCodeIs(200);
		$this->seeTheStepAgainWithANewTicketAnd($I, \Test\PasskeyText::REFUSED, $form['passkey_ticket']);
		$I->assertSame($failures + 1, $I->grabFailedAdminLoginCount());
		$I->seeInDatabase('e107_dblog', array('dblog_title' => \Helper\AdminLogin::LOGIN_FAILED_TITLE, 'dblog_remarks' => ''));

		foreach(array('AdminLoginPasskeyCestAnswer', $form['passkey_ticket']) as $posted)
		{
			$I->dontSeeInDatabase('e107_dblog', array('dblog_remarks like' => '%'.$posted.'%'));
			$I->dontSeeInDatabase('e107_dblog', array('dblog_caller like' => '%'.$posted.'%'));
		}
	}

	public function aWrongPasswordIsNotedAsAFailedAdminLoginWithTheNameGiven(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('roll_log_active', 1);
		$failures = $I->grabFailedAdminLoginCount();
		$I->amOnPage(\Helper\AdminLogin::LOGIN_PATH);

		$I->submitAdminLoginForm('adminloginpasskeynobody', 'wrong password');

		$I->see("Your login details don't match any registered user");
		$I->assertSame($failures + 1, $I->grabFailedAdminLoginCount());
		$I->seeInDatabase('e107_dblog', array('dblog_title' => \Helper\AdminLogin::LOGIN_FAILED_TITLE, 'dblog_remarks' => 'U: adminloginpasskeynobody'));
	}

	public function aFormWhoseTokenHasExpiredDrawsTheStepAgainAndCountsNothing(AcceptanceTester $I)
	{
		$this->haveASiteThatCanUsePasskeysWithTheProbeAt($I, self::PROBE);
		$I->haveSitePrefUntilAfter('roll_log_active', 1);
		$form = $this->theStepsForm($I);
		$form['e-token'] .= 'x';
		$failures = $I->grabFailedAdminLoginCount();
		$notes = $I->grabNumRecords('e107_generic', array('gen_type' => 'failed_login'));
		$I->haveHttpHeader('Sec-Fetch-Site', 'same-origin');
		$I->haveHttpHeader('Sec-Fetch-Mode', 'navigate');
		$I->haveHttpHeader('Sec-Fetch-Dest', 'document');

		$I->sendPostRequest(self::STEP, $form);

		$I->seeResponseCodeIs(200);
		$this->seeTheStepAgainWithANewTicketAnd($I, self::EXPIRED, $form['passkey_ticket']);
		$I->assertSame($failures, $I->grabFailedAdminLoginCount());
		$I->assertSame($notes, $I->grabNumRecords('e107_generic', array('gen_type' => 'failed_login')));
	}

	public function maintenanceLeavesTheStepOpen(AcceptanceTester $I)
	{
		$this->haveASiteThatCanUsePasskeysWithTheProbeAt($I, self::PROBE);
		$link = $this->addressOf($I, self::STEP);
		$I->haveSitePrefUntilAfter('maintainance_flag', self::CLASS_ADMIN);
		$I->amOnPage('/index.php');
		$I->seeCurrentSiteUrlEquals('/sitedown.php');

		$I->amOnPage(\Helper\AdminLogin::LOGIN_PATH);
		$I->seeElement("#admin-login a.passkey-signin[href='".$link."']");

		$I->amOnPage(self::STEP);
		$I->seeResponseCodeIs(200);
		$I->seeInSource(self::STEP_FORM);
	}

	public function aSignedInMemberIsSentFromTheStepToTheAdminLogin(AcceptanceTester $I)
	{
		$this->haveASiteThatCanUsePasskeysWithTheProbeAt($I, self::PROBE);
		$login = $this->addressOf($I, \Helper\AdminLogin::LOGIN_PATH);
		$I->haveMember('adminloginpasskey', 'adminloginpasskey-pw');
		$I->loginAsMember('adminloginpasskey', 'adminloginpasskey-pw');

		$I->stopFollowingRedirects();
		$I->amOnPage(self::STEP);

		$I->seeResponseCodeIs(303);
		$I->assertSame($login, $I->grabHttpHeader('Location'));
	}

	public function anotherAdminPageIgnoresTheQueryWord(AcceptanceTester $I)
	{
		$this->haveASiteThatCanUsePasskeysWithTheProbeAt($I, self::PROBE);

		$I->amOnPage('/e107_admin/credits.php?passkey');

		$I->seeInSource(self::PASSWORD_FORM);
		$I->dontSeeInSource(self::STEP_FORM);
	}

	public function aPluginWhoseMetaFileSetsObjLeavesThePasswordFormAndTheStepDrawn(AcceptanceTester $I)
	{
		$this->haveASiteThatCanUsePasskeysWithTheProbeAt($I, self::PROBE);
		$I->writeAppFile('e107_plugins/'.self::PLUGIN.'/e_meta.php', "<?php\n\$obj = 'set by a plugin';\n");
		$I->haveSitePrefUntilAfter('e_meta_list', array(self::PLUGIN));

		foreach(array(\Helper\AdminLogin::LOGIN_PATH => self::PASSWORD_FORM, self::STEP => self::STEP_FORM) as $address => $form)
		{
			$I->amOnPage($address);

			$I->seeResponseCodeIs(200);
			$I->seeInSource('<!-- '.self::PLUGIN.' meta -->');
			$I->seeInSource($form);
			$I->seeElement('#login-admin .panel-body');
		}
	}

	public function anAdminPageThatMakesItsOwnLoginObjectDrawsThePasswordForm(AcceptanceTester $I)
	{
		$this->haveASiteThatCanUsePasskeysWithTheProbeAt($I, self::PROBE);
		$I->writeAppFile('e107_plugins/'.self::PLUGIN.'/own_login.php', "<?php\nrequire_once(__DIR__.'/../../class2.php');\n".\Helper\ProbeGuard::MARKER."\nrequire_once(e_ADMIN.'auth.php');\n\$login = new auth;\n\$login->authform();\nrequire_once(e_ADMIN.'footer.php');\n");
		$I->amSignedInAs();

		$I->amOnPage('/e107_plugins/'.self::PLUGIN.'/own_login.php');

		$I->seeResponseCodeIs(200);
		$I->seeInSource(self::PASSWORD_FORM);
		$I->dontSeeInSource(self::STEP_FORM);
	}

	public function aScriptsRequestForTheLoginOrTheStepIsRefusedBeforeAnythingIsNoted(AcceptanceTester $I)
	{
		$this->haveASiteThatCanUsePasskeysWithTheProbeAt($I, self::PROBE);
		$I->haveSitePrefUntilAfter('roll_log_active', 1);
		$form = $this->theStepsForm($I);
		$form['passkey_answer'] = '{"id":"AdminLoginPasskeyCestAnswer"}';
		$failures = $I->grabFailedAdminLoginCount();
		$I->haveHttpHeader('X-Requested-With', 'XMLHttpRequest');

		foreach(array(\Helper\AdminLogin::LOGIN_PATH, self::STEP) as $address)
		{
			$I->amOnPage($address);
			$I->seeResponseCodeIs(403);
			$I->dontSeeInSource('passkey_ticket');
		}

		$I->sendPostRequest(self::STEP, $form);

		$I->seeResponseCodeIs(403);
		$I->assertSame($failures, $I->grabFailedAdminLoginCount());
	}

	/**
	 * Opens $path to read the address it is at.
	 *
	 * @param AcceptanceTester $I
	 * @param string $path below the site's address
	 * @return string $path below the folder the site is served from, as its pages write it
	 */
	private function addressOf(AcceptanceTester $I, $path)
	{
		$I->amOnPage($path);

		return $I->grabFromCurrentUrl();
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string[] $addresses
	 * @return void
	 */
	private function seeThePasswordFormAloneAt(AcceptanceTester $I, array $addresses)
	{
		$I->stopFollowingRedirects();

		foreach($addresses as $address)
		{
			$I->amOnPage($address);

			$I->seeResponseCodeIs(200);
			$I->seeInSource(self::PASSWORD_FORM);
			$I->seeElement('#admin-login input[name=authname]');
			$I->dontSeeInSource('passkey');
		}
	}

	/**
	 * @param AcceptanceTester $I
	 * @return string[] the step's form as a browser posts it, with the answer still empty
	 */
	private function theStepsForm(AcceptanceTester $I)
	{
		$I->amOnPage(self::STEP);

		return array(
			'e-token'        => $I->grabValueFrom("#passkey-signin input[name='e-token']"),
			'passkey_action' => $I->grabValueFrom("#passkey-signin input[name='passkey_action']"),
			'passkey_ticket' => $I->grabValueFrom("#passkey-signin input[name='passkey_ticket']"),
			'passkey_answer' => '',
		);
	}

	/**
	 * Reads the page's source.
	 *
	 * @param AcceptanceTester $I
	 * @param string $message the one message shown, in the admin login's place for messages
	 * @param string $ticket the one posted
	 * @return void
	 */
	private function seeTheStepAgainWithANewTicketAnd(AcceptanceTester $I, $message, $ticket)
	{
		$html = $I->grabPageSource();

		$I->assertSame(1, preg_match("#<form id='passkey-signin' [^>]* data-passkey-wait=''>#", $html), 'the step waits for the button');
		$I->assertSame(1, preg_match("#name='passkey_ticket' value='([^']+)'#", $html, $newTicket));
		$I->assertNotSame($ticket, html_entity_decode($newTicket[1], ENT_QUOTES, 'UTF-8'));
		$I->assertSame(1, preg_match_all("#<div class='s-message-item'>(.*?)</div>#", $html, $messages));
		$I->assertSame($message, $messages[1][0]);
		$I->assertLessThan(strpos($html, "<div class='panel well panel-primary'>"), strpos($html, $message));
	}

	/**
	 * @param string $html
	 * @return string with each sealed token and each asset's cache key replaced by the same text
	 */
	private function withoutWhatEachRequestChanges($html)
	{
		return preg_replace(array('/eyJ[A-Za-z0-9_.-]+/', '/\?\d{10}\.[0-9a-f]{8}/'), array('SEALED', '?CACHEKEY'), $html);
	}
}
