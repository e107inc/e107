<?php

/** The user list's Resend control acts only on an account awaiting activation. */
class UsersAdminResendActivationCest
{
	const ROUTE_USERS = '/e107_admin/users.php?mode=main&action=list';

	const PASSWORD = 'resend-pending-only-password';

	const CODE = 'Rz3kP8wQ1mT6vB0nH4jL7sX2cF5gD9aE';

	const REFUSED = 'is not awaiting activation';

	const LANGUAGE = 'user_language';

	const PROBE_FILE = 'e107_tests_resend_language_probe.php';

	public function _before(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('signup_option_password', 0);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$dbh = $I->getDbModule()->_getDbh();

		if($dbh->query("SHOW COLUMNS FROM e107_user_extended LIKE '".self::LANGUAGE."'")->fetch())
		{
			$dbh->exec('ALTER TABLE e107_user_extended DROP COLUMN '.self::LANGUAGE);
			$this->clearFieldCache($I);
		}
	}

	public function aResendToABannedAccountIsRefused(AcceptanceTester $I)
	{
		$this->resendIsRefused($I, 'resendbanned', 1);
	}

	public function aResendToABouncedAccountIsRefused(AcceptanceTester $I)
	{
		$this->resendIsRefused($I, 'resendbounced', 3);
	}

	/** The control: an account awaiting activation still gets a new password and its link. */
	public function aResendToAnAccountAwaitingActivationStillRuns(AcceptanceTester $I)
	{
		$id = $I->haveMember('resendpending', self::PASSWORD, array('user_ban' => 2, 'user_sess' => self::CODE));
		$password = $I->grabFromDatabase('e107_user', 'user_password', array('user_id' => $id));

		$this->resend($I, $id);

		$I->assertNotSame($password, $I->grabFromDatabase('e107_user', 'user_password', array('user_id' => $id)));
		$I->dontSee(self::REFUSED);
	}

	/**
	 * @example { "trigger": "etrigger_resend", "ban": 2 }
	 * @example { "trigger": "etrigger_reqverify", "ban": 3 }
	 */
	public function theReportNamesTheLanguageOfTheMail(AcceptanceTester $I, \Codeception\Example $example)
	{
		$I->haveSitePrefUntilAfter('mailer', 'sendmail');
		$I->haveSitePrefUntilAfter('sendmail', '/bin/true');
		$I->getDbModule()->_getDbh()->exec('ALTER TABLE e107_user_extended ADD '.self::LANGUAGE.' VARCHAR(255)');
		$news = $I->haveInDatabase('e107_news', \Test\Rows::publishedNews('<b id="resendlan">Local</b> news'));
		$I->haveInDatabase('e107_user_extended_struct', \Test\Rows::userExtendedStruct(array(
			'user_extended_struct_name'       => substr(self::LANGUAGE, 5),
			'user_extended_struct_text'       => 'Favourite news',
			'user_extended_struct_type'       => 4,
			'user_extended_struct_values'     => 'news,news_id,news_title,news_title',
			'user_extended_struct_read'       => 0,
			'user_extended_struct_applicable' => 0,
		)));
		$id = $I->haveMember('resendlanguage', self::PASSWORD, array('user_ban' => $example['ban'], 'user_sess' => self::CODE));
		$I->haveInDatabase('e107_user_extended', array('user_extended_id' => $id, self::LANGUAGE => $news));
		$this->clearFieldCache($I);

		$this->resend($I, $id, $example['trigger']);

		$I->seeInSource('(resendlanguage@example.com)</a> (English)');
		$I->dontSeeInSource('id="resendlan"');
	}

	/** With auto-generated passwords a resend replaces the password before it mails the link, so a refused one leaves it as it was. */
	private function resendIsRefused(AcceptanceTester $I, $name, $ban)
	{
		$id = $I->haveMember($name, self::PASSWORD, array('user_ban' => $ban, 'user_sess' => self::CODE));
		$password = $I->grabFromDatabase('e107_user', 'user_password', array('user_id' => $id));

		$this->resend($I, $id);

		$I->assertSame($password, $I->grabFromDatabase('e107_user', 'user_password', array('user_id' => $id)));
		$I->see(self::REFUSED);
	}

	/** Press the row's Resend control on $id, or the one $trigger names, as the main administrator. */
	private function resend(AcceptanceTester $I, $id, $trigger = 'etrigger_resend')
	{
		$I->loginAsAdmin();
		$I->amOnPage(self::ROUTE_USERS);
		$I->sendPostRequest(self::ROUTE_USERS, array(
			$trigger  => $id,
			'e-token' => $I->grabToken(),
		));
	}

	private function clearFieldCache(AcceptanceTester $I)
	{
		$I->haveProbe(self::PROBE_FILE, <<<'PHP'
<?php
{{E107_TEST_PROBE_GUARD}}
require_once(__DIR__.'/class2.php');
e107::getCache()->clear_sys('nomd5_user_extended_struct');
echo 'PROBE_OK';
PHP
		);
		$I->assertSame('PROBE_OK', $I->grabProbe());
	}
}
