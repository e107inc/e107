<?php

/**
 * A site that leaves sign-ins to a directory does not fall back on stored passwords when its server can no longer ask it, and a site whose server could not when it was upgraded locks nobody out.
 */
class SignInMethodLostCest
{
	const NAME = 'lostmethodcest';

	const PASSWORD = 'lost-method-cest-password';

	const SITE_WITH_LDAP = 'e107_tests_site_with_ldap.php';

	public function _before(AcceptanceTester $I)
	{
		$I->resetFloodProtection();
		$I->haveMember(self::NAME, self::PASSWORD);
		$I->havePluginInstalled('alt_auth');

		$I->haveInDatabase('e107_alt_auth', array(
			'auth_type'     => 'ldap',
			'auth_parmname' => 'ldap_server',
			'auth_parmval'  => base64_encode(base64_encode('ldap.example.com')),
		));

		$prefs = array(
			'auth_method'      => 'ldap',
			'auth_method2'     => 'none',
			'auth_noconn'      => 0,
			'auth_badpassword' => 0,
		);

		foreach($prefs as $name => $value)
		{
			$I->haveSitePrefUntilAfter($name, $value);
		}

		$I->haveProbe(self::SITE_WITH_LDAP, $this->siteWithLdap());
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->dropPluginInstall('alt_auth');
		$I->dropPluginProbe();
	}

	public function aLostMethodStopsStoredPasswordsFromWorking(AcceptanceTester $I)
	{
		$this->signIn($I, '/'.self::SITE_WITH_LDAP.'?'.\Helper\ProbeGuard::query());
		$I->seeInSource(self::NAME);

		$this->signIn($I, '/login.php');
		$I->dontSeeInSource(self::NAME);
	}

	public function aLostMethodFollowsTheFailedConnectionAction(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('auth_noconn', 1);
		$this->signIn($I, '/'.self::SITE_WITH_LDAP.'?'.\Helper\ProbeGuard::query());
		$I->seeInSource(self::NAME);

		$this->signIn($I, '/login.php');
		$I->seeInSource(self::NAME);
	}

	public function aSiteAlreadyWithoutItsMethodLocksNobodyOutAndTellsItsAdmin(AcceptanceTester $I)
	{
		$this->signIn($I, '/login.php');
		$I->seeInSource(self::NAME);

		$I->resetAllCookies();
		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/admin.php');
		$I->see('people sign in with the last password this site stored for them');
	}

	public function anAdministratorStillSignedInCanLetEverybodyBackIn(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$I->probe('act=lose');
		$I->amOnPage('/e107_admin/admin.php');
		$I->see('Nobody can sign in with a password until this is fixed');

		$I->amOnPage('/e107_plugins/alt_auth/alt_auth_conf.php');
		$I->selectOption('auth_method', 'e107');
		$I->click('updateprefs');

		$I->resetAllCookies();
		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/admin.php');
		$I->dontSee('this server could not run that method');
	}

	/** Leaves the browser on the member's settings page, which names them only when they are signed in. */
	private function signIn(AcceptanceTester $I, $page)
	{
		$I->resetAllCookies();
		$I->sendPostRequest($page, array(
			'username'  => self::NAME,
			'userpass'  => self::PASSWORD,
			'userlogin' => 'Sign In',
		));
		$I->amOnPage('/usersettings.php');
	}

	/** The site on a server that has PHP's ldap extension, and a directory that knows the member. */
	private function siteWithLdap()
	{
		$name = self::NAME;
		$password = self::PASSWORD;

		return <<<PHP
<?php
if(!extension_loaded('ldap'))
{
	define('LDAP_OPT_PROTOCOL_VERSION', 17);
	define('LDAP_ESCAPE_FILTER', 1);
	function ldap_connect() { return true; }
	function ldap_set_option() { return true; }
	function ldap_escape(\$value) { return \$value; }
	function ldap_bind(\$connection, \$dn = null, \$password = null) { return \$dn === null || \$password === '$password'; }
	function ldap_search() { return true; }
	function ldap_get_entries() { return array('count' => 1, 0 => array('dn' => 'uid=$name', 'uid' => array('count' => 1, 0 => '$name'))); }
	function ldap_unbind() { return true; }
	function ldap_errno() { return 49; }
	function ldap_error() { return 'Invalid credentials'; }
}
\$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}

if(isset(\$_GET['act']) && \$_GET['act'] === 'lose')
{
	\$health = new \\e107\\User\\SignInMethodHealth(e107::getDb('sign_in_method_health'));
	\$health->worked('ldap');
	\$health->lost('ldap');
}

echo "PROBE_OK\\n";
PHP;
	}
}
