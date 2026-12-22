<?php

/**
 * A sign-in another website sends is refused, though it arrives without the visitor's cookies and so passes the check every other form goes through.
 */
class SignInFromAnotherSiteCest
{
	const PROBE_FILE = 'e107_tests_other_site_sign_in_probe.php';

	const NAME = 'othersitecest';

	const PASSWORD = 'other-site-cest-password';

	const REFUSED = 'because another website sent that sign-in';

	const OTHER_ORIGIN = 'https://another-site.example';

	public function _before(AcceptanceTester $I)
	{
		$I->resetFloodProtection();
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());
		$I->probe('act=clear');
		$I->haveMember(self::NAME, self::PASSWORD);
	}

	public function _after(AcceptanceTester $I)
	{
		$this->haveBrowserSay($I);
		$I->restoreSitePrefs();
		$I->probe('act=clear');
	}

	public function theBrowserNamingAnotherSiteIsRefused(AcceptanceTester $I)
	{
		$this->haveBrowserSay($I, 'cross-site', self::OTHER_ORIGIN);
		$this->signIn($I);
		$I->see(self::REFUSED);
		$this->seeSignedIn($I, false);
	}

	/**
	 * On plain HTTP a browser sends no Sec-Fetch-Site, and Origin is all there is.
	 */
	public function anOriginThatIsNotThisSiteIsRefused(AcceptanceTester $I)
	{
		foreach(array(self::OTHER_ORIGIN, 'null') as $origin)
		{
			$this->haveBrowserSay($I, null, $origin);
			$this->signIn($I);
			$I->see(self::REFUSED);
			$this->seeSignedIn($I, false);
		}
	}

	public function aRefusedSignInDoesNotCountTowardsABan(AcceptanceTester $I)
	{
		$this->haveBrowserSay($I, 'cross-site', self::OTHER_ORIGIN);
		$this->signIn($I, 'not-the-password');
		$I->assertSame(0, $I->grabProbeJson('act=failures')['rows']);

		$this->haveBrowserSay($I);
		$this->signIn($I, 'not-the-password');
		$I->assertSame(1, $I->grabProbeJson('act=failures')['rows'], 'a wrong password sent by this site must still count');
	}

	public function theAdminSignInIsRefusedToo(AcceptanceTester $I)
	{
		$this->haveBrowserSay($I, 'cross-site', self::OTHER_ORIGIN);
		$this->signInAsAdmin($I);
		$I->seeElement('input[name=authname]');

		$this->haveBrowserSay($I);
		$this->signInAsAdmin($I);
		$I->dontSeeElement('input[name=authname]');
	}

	public function thisSitesOwnFormAndAScriptStillSignIn(AcceptanceTester $I)
	{
		$this->haveBrowserSay($I, 'same-origin', $I->grabProbeJson('act=origin')['origin']);
		$this->signIn($I);
		$this->seeSignedIn($I, true);

		$this->haveBrowserSay($I, null, $I->grabProbeJson('act=origin')['origin']);
		$this->signIn($I);
		$this->seeSignedIn($I, true);

		$this->haveBrowserSay($I);
		$this->signIn($I);
		$this->seeSignedIn($I, true);
	}

	public function aSiteThatOnlyLogsMissingProofStillAdmitsIt(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('csrf_enforce', 1);

		$this->haveBrowserSay($I, 'cross-site', self::OTHER_ORIGIN);
		$this->signIn($I);
		$this->seeSignedIn($I, true);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string|null $site Sec-Fetch-Site, or null for a browser that sends none
	 * @param string|null $origin
	 * @return void
	 */
	private function haveBrowserSay(AcceptanceTester $I, $site = null, $origin = null)
	{
		$I->haveFetchMetadata($site);
		$I->deleteHeader('Origin');

		if($origin !== null)
		{
			$I->haveHttpHeader('Origin', $origin);
		}
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $password
	 * @return void
	 */
	private function signIn(AcceptanceTester $I, $password = self::PASSWORD)
	{
		$I->resetAllCookies();
		$I->sendPostRequest('/login.php', array(
			'username'  => self::NAME,
			'userpass'  => $password,
			'userlogin' => 'Sign In',
		));
	}

	/**
	 * Post the admin sign-in form with the right password as the browser haveBrowserSay() describes, then open the admin area.
	 *
	 * @param AcceptanceTester $I
	 * @return void
	 */
	private function signInAsAdmin(AcceptanceTester $I)
	{
		$I->expectOutboundRequest('e107.org');
		$I->resetAllCookies();
		$I->sendPostRequest('/e107_admin/admin.php', array(
			'authname'   => \Helper\AdminLogin::ADMIN_USER,
			'authpass'   => \Helper\AdminLogin::ADMIN_PASS,
			'authsubmit' => 'Log In',
		));

		$this->haveBrowserSay($I);
		$I->amOnPage('/e107_admin/admin.php');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param bool $expected
	 * @return void
	 */
	private function seeSignedIn(AcceptanceTester $I, $expected)
	{
		$this->haveBrowserSay($I);
		$I->assertSame($expected ? self::NAME : '', $I->grabProbeJson('act=whoami')['name']);
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		$name = self::NAME;

		return <<<PHP
<?php
// Fixture for SignInFromAnotherSiteCest.
\$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');
echo "PROBE_OK\\n";

switch(isset(\$_GET['act']) ? \$_GET['act'] : '')
{
	case 'clear':
		e107::getDb()->delete('user', "user_loginname='$name'");
		e107::getDb()->delete('generic', "gen_type='failed_login' AND gen_chardata LIKE '%$name%'");
		break;

	case 'failures':
		echo json_encode(array('rows' => (int) e107::getDb()->count('generic', '(*)', "gen_type='failed_login' AND gen_chardata LIKE '%$name%'")));
		break;

	case 'origin':
		echo json_encode(array('origin' => rtrim(SITEURLBASE, '/')));
		break;

	case 'whoami':
		echo json_encode(array('name' => (string) e107::getUser()->getValue('loginname')));
		break;
}
PHP;
	}
}
