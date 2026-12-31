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
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());
		$I->haveSignupOpen(1);
		$I->haveSitePrefUntilAfter('user_audit_opts/11', 11);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->dropSignedUpMember(self::NAME);
		$I->probe('act=teardown');
	}

	public function theSignupEntryLeavesTheActivationKeyOut(AcceptanceTester $I)
	{
		$I->signUpAs(self::NAME, self::PASSWORD);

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
	e107::getDb()->delete('audit_log', "dblog_remarks LIKE '%$name%'");
	echo "PROBE_OK\\n";
}
PHP;
	}
}
