<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\User;

/**
 * index.php?passkeys as the route table composes it, opened in a booted child by the main administrator.
 */
class PasskeySettingsRouteTest extends \Test\Unit
{
	use \Test\PasskeyFixtures;

	const PASSWORD = 'the administrator password';

	/** @var int */
	private $since;

	/** @var callable */
	private $restorePrefs;

	protected function _before()
	{
		$this->restorePrefs = $this->keepStoredCorePrefs();
		$this->havePasskeyTable();
		$this->since = time();
	}

	protected function _after()
	{
		\e107::getDb()->createQueryBuilder()->delete('generic')->where('gen_type', 'failed_login')->where('gen_datestamp', '>=', $this->since)->execute();
		$this->dropPasskeyTable();
		call_user_func($this->restorePrefs);
	}

	public function testWithTheSwitchOffThePageLeadsToSettingsAndAsksTheServiceNothing()
	{
		foreach(array('GET' => array(), 'POST' => array('passkey_action' => 'add', 'passkey_name' => 'n', 'passkey_password' => 'x')) as $method => $form)
		{
			$page = $this->open(0, $method, $form, "class PasskeySettingsRouteTestService extends \\e107\\Passkey\\Passkeys { public function __construct() {} public function isSwitchedOn() { return false; } public function isAvailable() { echo 'SERVICE ASKED'; return true; } public function isAvailableAtSiteUrl() { echo 'SERVICE ASKED'; return true; } public function getPasskeysOf(\$u) { echo 'SERVICE ASKED'; return array(); } public function beginRegistration(\$a, \$b, \$c, \$d, \$e) { echo 'SERVICE ASKED'; } } "
				."e107::setRegistry('core/e107/passkeys', new PasskeySettingsRouteTestService()); ");

			self::assertStringContainsString('REDIRECTED TO '.\e107::getUrl()->create('user/myprofile/edit'), $page, $method);
			self::assertStringNotContainsString('SERVICE ASKED', $page, $method);
			self::assertStringNotContainsString("id='passkey-", $page, $method);
		}
	}

	public function testWithTheSwitchOnTheMemberSeesTheirPasskeysPage()
	{
		$page = $this->open(1, 'GET', array(), $this->atTheSite());

		self::assertStringNotContainsString('REDIRECTED TO', $page);
		self::assertStringContainsString("<form id='passkey-add' method='post' action='".e_HTTP."index.php?passkeys'><input type='hidden' name='e-token' value='", $page);
		self::assertStringContainsString("name='passkey_password'", $page);
	}

	public function testAWrongPasswordCountsAsAFailedSignIn()
	{
		$failures = $this->failedSignIns();

		$page = $this->open(1, 'POST', array('passkey_action' => 'add', 'passkey_name' => 'Phone', 'passkey_password' => 'not the password'), $this->atTheSite());

		self::assertStringContainsString('REDIRECTED TO '.e_HTTP.'index.php?passkeys', $page);
		self::assertSame($failures + 1, $this->failedSignIns());
	}

	public function testAtATwinOfTheSiteUrlTheListLinksToThePageAtTheSiteUrl()
	{
		$this->haveAPasskey();

		foreach(array('https://example.org/' => 'www.example.org', 'https://www.example.org/' => 'example.org') as $siteUrl => $host)
		{
			$page = $this->open(1, 'GET', array(), $this->atTheSite($siteUrl, $host));

			self::assertStringNotContainsString('REDIRECTED TO', $page, $host);
			self::assertStringContainsString("Passkeys on this site work at <a href='".$siteUrl."index.php?passkeys'>".$siteUrl."</a>. You can still remove the ones you have.", $page, $host);
			self::assertStringNotContainsString('This site cannot use passkeys at the moment.', $page, $host);
			self::assertStringNotContainsString("id='passkey-add'", $page, $host);
		}
	}

	public function testAtATwinOfTheSiteUrlAMemberWithoutPasskeysIsShownWhereTheyWork()
	{
		$page = $this->open(1, 'GET', array(), $this->atTheSite('https://example.org/', 'www.example.org'));

		self::assertStringNotContainsString('REDIRECTED TO', $page);
		self::assertStringContainsString("<div class='alert alert-info'>Passkeys on this site work at <a href='https://example.org/index.php?passkeys'>https://example.org/</a>.</div>", $page);
		self::assertStringContainsString('You have no passkeys yet.', $page);
		self::assertStringNotContainsString('You can still remove the ones you have.', $page);
		self::assertStringNotContainsString("id='passkey-add'", $page);
	}

	public function testAtASiteUrlThatCannotHavePasskeysAMemberWithoutPasskeysIsSentToSettings()
	{
		foreach(self::siteUrlsThatCannotHavePasskeys() as $site)
		{
			$page = $this->open(1, 'GET', array(), $this->atTheSite($site[0], $site[1]));

			self::assertStringContainsString('REDIRECTED TO '.\e107::getUrl()->create('user/myprofile/edit'), $page, $site[0].' at '.$site[1]);
		}
	}

	public function testASiteUrlThatCannotHavePasskeysGivesTheGenericNoteAndNoLink()
	{
		$this->haveAPasskey();

		foreach(self::siteUrlsThatCannotHavePasskeys() as $site)
		{
			$page = $this->open(1, 'GET', array(), $this->atTheSite($site[0], $site[1]));

			self::assertStringContainsString('This site cannot use passkeys at the moment. You can still remove the ones you have.', $page, $site[0].' at '.$site[1]);
			self::assertStringNotContainsString('Passkeys on this site work at', $page, $site[0].' at '.$site[1]);
			self::assertStringNotContainsString('data-passkey-', $page, $site[0].' at '.$site[1]);
		}
	}

	public function testAQuoteOrBracketInTheSiteUrlsPathIsEscapedInTheLink()
	{
		$this->haveAPasskey();

		$page = $this->open(1, 'GET', array(), $this->atTheSite('https://example.org/a\'"<b>/', 'www.example.org'));

		self::assertStringContainsString("Passkeys on this site work at <a href='https://example.org/a&#039;&quot;&lt;b&gt;/index.php?passkeys'>https://example.org/a&#039;&quot;&lt;b&gt;/</a>.", $page);
		self::assertStringNotContainsString('<b>/index.php', $page);
	}

	public function testAThemesPartialTemplateIsFilledFromCores()
	{
		$this->haveAPasskey();
		$this->writeAppFile('e107_themes/'.\e107::getPref('sitetheme').'/templates/passkey_template.php', "<?php\n\$PASSKEY_TEMPLATE['list']['row'] = \"<tr class='theme-row'><td>{PASSKEY_NAME}</td></tr>\";\n");

		$page = $this->open(1, 'GET', array(), $this->atTheSite());

		self::assertStringContainsString("A passkey lets you sign in with your fingerprint, your face or your device's PIN instead of typing your password.", $page);
		self::assertStringContainsString("<table class='table table-striped passkey-list'>", $page);
		self::assertStringContainsString("<tr class='theme-row'><td>", $page);
		self::assertStringNotContainsString('index.php?passkeys&amp;remove=', $page);
		self::assertStringContainsString("<form id='passkey-add' ", $page);
	}

	public function testAPartAThemeLeavesEmptyStaysEmpty()
	{
		$this->writeAppFile('e107_themes/'.\e107::getPref('sitetheme').'/templates/passkey_template.php', "<?php\n\$PASSKEY_TEMPLATE['list']['start'] = '';\n");

		$page = $this->open(1, 'GET', array(), $this->atTheSite());

		self::assertStringNotContainsString('A passkey lets you sign in with', $page);
		self::assertStringContainsString('You have no passkeys yet.', $page);
		self::assertStringContainsString("<form id='passkey-add' ", $page);
	}

	public function testTheRightPasswordOpensTheCreationView()
	{
		$failures = $this->failedSignIns();

		$page = $this->open(1, 'POST', array('passkey_action' => 'add', 'passkey_name' => 'Phone', 'passkey_password' => self::PASSWORD), $this->atTheSite());

		self::assertStringNotContainsString('REDIRECTED TO', $page);
		self::assertStringContainsString("data-passkey-ceremony='create'", $page);
		self::assertStringContainsString('js/core/passkey.js', $page);
		self::assertSame($failures, $this->failedSignIns());
	}

	/**
	 * @return string[][] a Site URL passkeys cannot work at, and the Host the page is reached at
	 */
	private static function siteUrlsThatCannotHavePasskeys()
	{
		$sites = array();

		foreach(array('/', 'http://example.org/', 'javascript://example.org/', "https://exa'mple.org/") as $siteUrl)
		{
			foreach(array('example.org', 'www.example.org') as $host)
			{
				$sites[] = array($siteUrl, $host);
			}
		}

		return $sites;
	}

	/**
	 * @return int
	 */
	private function failedSignIns()
	{
		return (int) \e107::getDb()->createQueryBuilder()->selectCount()->from('generic')->where('gen_type', 'failed_login')->fetchOne();
	}

	/**
	 * @param string $siteUrl the Site URL preference
	 * @param string $host the Host the request is made to
	 * @return string PHP that has the page reached at that Host, with the passkeys service the site composes
	 */
	private function atTheSite($siteUrl = 'https://example.org/', $host = 'example.org')
	{
		return "e107::getConfig()->set('siteurl', ".var_export($siteUrl, true)."); \$_SERVER['HTTP_HOST'] = ".var_export($host, true)."; ";
	}

	/**
	 * @return void
	 */
	private function haveAPasskey()
	{
		$this->plantPasskey(1, (int) \e107::getDb()->createQueryBuilder()->select('user_join')->from('user')->where('user_id', 1)->fetchOne());
	}

	/**
	 * Opens index.php?passkeys signed in with a record of the session, posting the session's own form token with any form, and prints each redirect instead of sending it.
	 *
	 * @param int $switch the passkeys preference
	 * @param string $method
	 * @param array $form
	 * @param string $seed more PHP run before the page
	 * @return string
	 */
	private function open($switch, $method, array $form, $seed)
	{
		$setup = "e107::getConfig()->set('passkeys', ".$switch."); ";
		$setup .= "e107::getUser()->setData(array('user_password' => ".var_export(\Test\Password::hash(self::PASSWORD), true).") + e107::getUser()->getData()); ";
		$setup .= "\$_SESSION[e107::getPref('cookie_name')] = USERID.'.0123456789abcdef0123456789abcdef.handle'; ";
		$setup .= "\$_SERVER['REQUEST_METHOD'] = ".var_export($method, true)."; \$_SERVER['QUERY_STRING'] = 'passkeys'; ";
		$setup .= "\$_POST = ".var_export($form, true)."; ";

		if(array() !== $form)
		{
			$setup .= "\$_POST['e-token'] = e107::getSession()->getFormToken(); ";
		}

		$setup .= 'e107::getRedirect(); ';
		$setup .= 'class PasskeySettingsRouteTestRedirect extends redirection { public function go($url = "", $replace = true, $http_response_code = null, $preventCache = true, $allowOffsite = false) { echo "REDIRECTED TO ".$url."\n"; } } ';
		$setup .= "e107::setRegistry('core/e107/singleton/redirection', new PasskeySettingsRouteTestRedirect()); ";

		return $this->openAdminPage('index.php', 'passkeys', '0', $setup.$seed, array('e_ADMIN_AREA' => false));
	}
}
