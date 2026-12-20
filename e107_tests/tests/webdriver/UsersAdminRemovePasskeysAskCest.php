<?php

/** The Users list's Remove passkeys item asks before it acts, and a cancelled question sends nothing. */
class UsersAdminRemovePasskeysAskCest
{
	use \Test\PasskeyTables;
	use \Test\MembersWithPasskeys;

	const PROBE = 'e107_tests_users_remove_passkeys_ask_probe.php';

	const PASSKEYS = array('Phone', 'Laptop');

	public function _before(\WebDriverTester $I)
	{
		$this->haveThePasskeyTables($I, self::PROBE);
		$I->haveSitePrefUntilAfter('mail_log_options', '1,1');
		$I->clearMailLog();
	}

	public function _after(\WebDriverTester $I)
	{
		$I->clearMailLog();
		$I->restoreSitePrefs();
		$this->dropThePasskeyTables($I);
	}

	public function cancellingTheQuestionSendsNothing(\WebDriverTester $I)
	{
		$member = $this->haveMemberWithPasskeys($I, 'rmpkcancel', self::PASSKEYS);
		$I->amSignedInAs();
		$I->amOnPage(\Test\RemovePasskeysText::USERS_LIST);

		$I->executeJS('window.e107TestsSamePage = true;');
		$this->chooseRemovePasskeys($I, $member);
		$asked = $this->cancelAnyQuestion($I);

		$I->assertSame(array(
			'same page'    => true,
			'action field' => '',
			'passkeys'     => 'PROBE_OK count '.count(self::PASSKEYS),
			'log entries'  => 0,
			'mails'        => 0,
		), array(
			'same page'    => $I->executeJS('return window.e107TestsSamePage === true;'),
			'action field' => $I->grabValueFrom('#user-action-'.$member),
			'passkeys'     => trim($I->probe('act=count&user='.$member)),
			'log entries'  => $I->grabNumRecords('e107_admin_log', array('dblog_eventcode' => 'USET_16', 'dblog_remarks like' => 'ACCOUNT: '.$member.'[!br!]%')),
			'mails'        => substr_count($I->grabMailLog(), \Test\RemovePasskeysText::MAILED),
		), 'Cancel must send nothing');
		$I->assertSame(\Test\RemovePasskeysText::question('rmpkcancel'), $asked);
	}

	public function acceptingTheQuestionRemovesThem(\WebDriverTester $I)
	{
		$member = $this->haveMemberWithPasskeys($I, 'rmpkaccept', self::PASSKEYS);
		$I->amSignedInAs();
		$I->amOnPage(\Test\RemovePasskeysText::USERS_LIST);

		$this->chooseRemovePasskeys($I, $member);
		$I->seeInPopup(\Test\RemovePasskeysText::question('rmpkaccept'));
		$I->acceptPopup();

		$I->waitForText(\Test\RemovePasskeysText::removed(count(self::PASSKEYS)), 15);
		$I->assertSame('PROBE_OK count 0', trim($I->probe('act=count&user='.$member)));
	}

	/**
	 * Open the member's row menu and choose Remove passkeys, as the administrator would.
	 *
	 * @param \WebDriverTester $I
	 * @param int $member
	 * @return void
	 */
	private function chooseRemovePasskeys(\WebDriverTester $I, $member)
	{
		$item = 'li.user-action-removepasskeys a[data-action-user="'.$member.'"]';
		$I->click('#user-action-indicator-'.$member);
		$I->waitForElementVisible($item, 10);
		$I->click($item);
	}

	/**
	 * @param \WebDriverTester $I
	 * @return string|null what the open question asked, now cancelled; null when none was open
	 */
	private function cancelAnyQuestion(\WebDriverTester $I)
	{
		return $I->executeInSelenium(function (\Facebook\WebDriver\Remote\RemoteWebDriver $webDriver)
		{
			try
			{
				$question = $webDriver->switchTo()->alert();
				$asked = $question->getText();
				$question->dismiss();

				return $asked;
			}
			catch (\Facebook\WebDriver\Exception\NoSuchAlertException $e)
			{
				return null;
			}
		});
	}
}
