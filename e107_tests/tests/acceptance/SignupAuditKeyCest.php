<?php

/**
 * The user audit entry a signup writes leaves the new account's activation key out of it.
 */
class SignupAuditKeyCest
{
	const PROBE_FILE = 'e107_tests_signup_audit_probe.php';

	const NAME = 'signupauditcest';

	const PASSWORD = 'signup-audit-cest-password';

	public function _before(AcceptanceTester $I)
	{
		$I->resetFloodProtection();
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());

		$prefs = array(
			'antiflood1'         => 0,
			'user_reg'           => 1,
			'user_reg_veri'      => 1,
			'signup_maxip'       => 1000,
			'mailer'             => 'sendmail',
			'sendmail'           => '/bin/false',
			'mail_log_options'   => '0,0',
			'user_audit_opts/11' => 11,
		);

		foreach($prefs as $name => $value)
		{
			$I->haveSitePrefUntilAfter($name, $value);
		}
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->probe('act=teardown');
	}

	public function theSignupEntryLeavesTheActivationKeyOut(AcceptanceTester $I)
	{
		$I->amOnPage('/signup.php');
		$I->selectOption('coppa', '1');
		$I->click('newver');

		$I->fillField('loginname', self::NAME);
		$I->fillField('email', self::NAME.'@example.com');
		$I->fillField('password1', self::PASSWORD);
		$I->fillField('password2', self::PASSWORD);
		$I->click('register');

		$key = (string) $I->grabFromDatabase('e107_user', 'user_sess', array('user_loginname' => self::NAME));
		$remarks = (string) $I->grabFromDatabase('e107_audit_log', 'dblog_remarks', array(
			'dblog_eventcode'    => 'USER_11',
			'dblog_remarks like' => '%'.self::NAME.'%',
		));

		$I->assertNotEmpty($key, 'the signup must have stored an activation key');
		$I->assertStringContainsString(self::NAME, $remarks, 'the signup must have been audited');
		$I->assertStringNotContainsString($key, $remarks);
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		$name = self::NAME;

		return <<<PHP
<?php
// Fixture for SignupAuditKeyCest.
\$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');

if((isset(\$_GET['act']) ? \$_GET['act'] : '') === 'teardown')
{
	e107::getDb()->delete('user', "user_loginname='$name'");
	e107::getDb()->delete('audit_log', "dblog_remarks LIKE '%$name%'");
	echo "PROBE_OK\\n";
}
PHP;
	}
}
