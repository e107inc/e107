<?php

/**
 * The link in the mail a sign-up sends starts with the Site URL, whichever host the request arrived on. {@see SignupResendCest} covers the mail that is sent again.
 */
class SignupMailAddressCest
{
	const PROBE_FILE = 'e107_tests_signup_mail_address_probe.php';

	const NAME = 'signupaddresscest';

	const PASSWORD = 'signup-address-cest-password';

	public function _before(AcceptanceTester $I)
	{
		$I->resetFloodProtection();
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());
		$I->probe('act=clear');

		$prefs = array(
			'antiflood1'       => 0,
			'user_reg'         => 1,
			'user_reg_veri'    => 1,
			'signup_maxip'     => 1000,
			'mailer'           => 'sendmail',
			'sendmail'         => '/bin/false',
			'mail_log_options' => '1,1',
		);

		foreach($prefs as $name => $value)
		{
			$I->haveSitePrefUntilAfter($name, $value);
		}
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->probe('act=clear');
	}

	public function theSignupEmailLinksToTheSiteUrl(AcceptanceTester $I)
	{
		$siteUrl = $I->haveSiteUrlOnTheParentDomain();

		$I->amOnPage('/signup.php');
		$I->selectOption('coppa', '1');
		$I->click('newver');

		$I->fillField('loginname', self::NAME);
		$I->fillField('email', self::NAME.'@e107-signup-probe.invalid');
		$I->fillField('password1', self::PASSWORD);
		$I->fillField('password2', self::PASSWORD);
		$I->click('register');

		$I->assertStringContainsString($siteUrl.'signup.php?activate.', $I->grabProbe('act=maillog'));
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		$name = self::NAME;

		return <<<PHP
<?php
// Fixture for SignupMailAddressCest.
\$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');
echo "PROBE_OK\n";

\$logFile = e_LOG.'mailoutlog.log';

if(\$_GET['act'] === 'clear')
{
	@unlink(\$logFile);
	e107::getDb()->delete('user', "user_loginname='$name'");
}
else
{
	echo is_readable(\$logFile) ? file_get_contents(\$logFile) : '';
}
PHP;
	}
}
