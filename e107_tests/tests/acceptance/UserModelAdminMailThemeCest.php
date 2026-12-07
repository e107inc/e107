<?php

/**
 * The email template renderEmail() reads for mail sent from the admin area.
 */
class UserModelAdminMailThemeCest
{
	const PROBE_FILE = 'e107_tests_admin_mail_theme_probe.php';
	const SITE_THEME = 'bootstrap5';
	const BODY = 'quick add body from the site theme';

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function renderEmailFromTheAdminAreaReadsTheSiteThemesEntry(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('sitetheme', self::SITE_THEME);
		$I->writeAppFile('e107_themes/'.self::SITE_THEME.'/templates/email_template.php',
			"<?php\n\$EMAIL_TEMPLATE['quickadduser']['body'] = '".self::BODY."';\n");
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());

		$I->assertNotSame(self::SITE_THEME, $I->grabProbe('act=admintheme'),
			'the admin theme has to differ from the site theme, or the assertion below is vacuous');
		$I->assertSame(self::BODY, $I->grabProbe('act=quickadd'));
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		return <<<'PHP'
<?php
define('e_ADMIN_AREA', true);
$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');

switch($_GET['act'])
{
	case 'admintheme':
		echo e107::getThemeInfo(true);
		break;

	case 'quickadd':
		$mail = e107::getSystemUser(0)->renderEmail('quickadd', array(
			'mail_subject'   => 'quick add',
			'user_id'        => 0,
			'user_name'      => 'quickadd',
			'user_login'     => '',
			'user_loginname' => 'quickadd',
			'user_email'     => 'quickadd@example.invalid',
			'user_password'  => 'quickadd',
			'user_sess'      => '',
			'user_website'   => '',
			'activation_url' => '',
		));
		echo $mail['email_body'];
		break;
}
PHP;
	}
}
