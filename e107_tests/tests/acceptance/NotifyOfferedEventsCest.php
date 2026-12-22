<?php

/**
 * Which events the notification settings may mail to somebody.
 *
 * @see notify::registerEvents()
 */
class NotifyOfferedEventsCest
{
	const PROBE_FILE = 'e107_tests_notify_offered_probe.php';

	const NOTIFY = '/e107_admin/notify.php';

	const PASSWORD = 'p7-current-password';

	public function _before(AcceptanceTester $I)
	{
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());
		$I->probe('act=clear');
		$I->haveSitePrefUntilAfter('mail_log_options', '1,1');
	}

	public function _after(AcceptanceTester $I)
	{
		$I->resetAllCookies();
		$I->probe('act=clear');
		$I->restoreSitePrefs();
	}

	public function anEventTheSettingsDoNotOfferIsNotMailed(AcceptanceTester $I)
	{
		$this->mailTheEvent($I, 'p7notifyunoffered', 'postuserset');
		$this->changeAddress($I, 'p7changesunoffered');

		$I->assertStringNotContainsString(self::PASSWORD, $I->grabProbe('act=maillog'));
	}

	public function anUnofferedEventFiledUnderAPluginLeavesNoPasswordInTheLog(AcceptanceTester $I)
	{
		$I->havePluginInstalled('chatbox_menu');
		$this->mailTheEvent($I, 'p7notifyplugin', 'postuserset', 'chatbox_menu');
		$this->changeAddress($I, 'p7changesplugin');
		$I->dropPluginInstall('chatbox_menu');

		$I->seeInDatabase('e107_admin_log', array('dblog_eventcode' => 'EVENT_01', 'dblog_remarks like' => '%method does not exist%'));
		$I->dontSeeInDatabase('e107_admin_log', array('dblog_remarks like' => '%'.self::PASSWORD.'%'));
	}

	public function anEventTheSettingsOfferIsMailed(AcceptanceTester $I)
	{
		$this->mailTheEvent($I, 'p7notifyoffered', 'user_profile_edit');
		$this->changeAddress($I, 'p7changesoffered');

		$I->assertStringContainsString('p7changesoffered-new@example.test', $I->grabProbe('act=maillog'));
	}

	public function anAccountIsMailedWithoutItsCredentials(AcceptanceTester $I)
	{
		$this->mailTheEvent($I, 'p7notifyaccount', 'user_xup_login');
		$I->probe('act=login');

		$log = $I->grabProbe('act=maillog');
		$I->assertStringContainsString('p7-account-name', $log);
		$I->assertStringNotContainsString('p7-credential', $log);
	}

	public function aSignUpStoredUnderItsFormerNameIsMailedWithoutItsCredentials(AcceptanceTester $I)
	{
		$this->mailTheEvent($I, 'p7notifyformer', 'usersup');
		$I->probe('act=login&event=usersup');

		$log = $I->grabProbe('act=maillog');
		$I->assertStringContainsString('p7-account-name', $log);
		$I->assertStringNotContainsString('p7-credential', $log);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name an administrator who may only manage notifications
	 * @param string $event
	 * @param string $plugin the plugin folder the entry is filed under, '' for a core event
	 * @return void
	 */
	private function mailTheEvent(AcceptanceTester $I, $name, $event, $plugin = '')
	{
		$I->loginAsDelegatedAdmin($name, 'O.');

		$I->sendPostRequest(self::NOTIFY, array(
			'event'   => array($event => array(
				'class'   => 'email',
				'email'   => $name.'@example.test',
				'include' => $plugin,
				'legacy'  => '0',
			)),
			'update'  => 'update',
			'e-token' => $I->grabFreshAdminToken(self::NOTIFY),
		));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name a member who changes their address and confirms it with their password
	 * @return void
	 */
	private function changeAddress(AcceptanceTester $I, $name)
	{
		$id = $I->haveMember($name, self::PASSWORD, array('user_email' => $name.'@example.test'));
		$I->loginAsMember($name, self::PASSWORD);

		$I->amOnPage('/usersettings.php');
		$I->sendPostRequest('/usersettings.php', array(
			'email'          => $name.'-new@example.test',
			'hideemail'      => '1',
			'password1'      => '',
			'password2'      => '',
			'e-token'        => $I->grabToken(),
			'updatesettings' => 'Update Settings',
		));

		preg_match("#name='pending' value='([^']+)'#", $I->grabResponseBody(), $pending);
		preg_match("#name='e-token' value='([^']+)'#", $I->grabResponseBody(), $token);

		$I->sendPostRequest('/usersettings.php', array(
			'currentpassword'   => self::PASSWORD,
			'pending'           => $pending[1],
			'e-token'           => $token[1],
			'SaveValidatedInfo' => '1',
		));

		$I->seeInDatabase('e107_user', array('user_id' => $id, 'user_email' => $name.'-new@example.test'));
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		return <<<'PHP'
<?php
// Fixture for NotifyOfferedEventsCest.
$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');

$logFile = e_LOG.'mailoutlog.log';

switch(isset($_GET['act']) ? $_GET['act'] : '')
{
	case 'clear':
		@unlink($logFile);
		e107::getConfig('notify')->removePref('event/postuserset')->removePref('event/user_profile_edit')->removePref('event/user_xup_login')->removePref('event/usersup')->save(false, true, false);
		echo "PROBE_OK\n";
		break;

	case 'login':
		e107::getEvent()->trigger(isset($_GET['event']) ? $_GET['event'] : 'user_xup_login', array(
			'user_name'     => 'p7-account-name',
			'user_password' => 'p7-credential-1',
			'user_sess'     => 'p7-credential-2',
			'user_prefs'    => 'p7-credential-3',
		));
		echo "PROBE_OK\n";
		break;

	case 'maillog':
		echo "PROBE_OK\n";
		echo is_readable($logFile) ? file_get_contents($logFile) : '';
		break;

	default:
		echo "PROBE_UNKNOWN_ACTION\n";
}
PHP;
	}
}
