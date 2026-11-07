<?php
namespace Helper;

use Codeception\Exception\ModuleException;
use Codeception\Lib\Interfaces\Web;
use Codeception\Module as CodeceptionModule;
use Test\Password;

/**
 * Shared admin-login helper for the e107 Codeception suites.
 *
 * Adds loginAsAdmin() and grabFreshAdminToken() to any actor that enables the
 * module, so acceptance (PhpBrowser) and webdriver (WebDriver) tests can
 * authenticate without repeating the form fields or the success marker. Enable
 * a browser module implementing {@see Web} (PhpBrowser or WebDriver) in the
 * same suite.
 *
 * {@see ADMIN_USER} / {@see ADMIN_PASS} are the canonical test credentials, and
 * they are the ones 0000_InstallCest installs this branch with. Reference the
 * constants instead of repeating the literals so the canary password lives in
 * exactly one place.
 */
class AdminLogin extends CodeceptionModule
{
	const ADMIN_USER = 'admin';
	const ADMIN_PASS = 'admin';
	const LOGIN_PATH = '/e107_admin/admin.php';
	const CACHE_PATH = '/e107_admin/cache.php';
	// The dashboard greets "<DisplayName>'s Control Panel"; match the suffix so
	// the marker is independent of the logged-in account's display name.
	const CONTROL_PANEL_MARKER = "'s Control Panel";
	const TOKEN_FIELD_PATTERN = '/name=[\'"]e-token[\'"][^>]*value=[\'"]([^\'"]+)[\'"]/';
	const INLINE_TOKEN_PATTERN = '/data-token=[\'"]([^\'"]+)[\'"]/';

	/**
	 * Log into the admin area and assert the control-panel marker is shown, first storing a cheap hash of a matching password ({@see AdminLogin::cheapenStoredHash()}); it declares e107.org, which the dashboard it lands on asks for a new release.
	 *
	 * @param string|null $user Defaults to {@see ADMIN_USER}.
	 * @param string|null $pass Defaults to {@see ADMIN_PASS}.
	 * @return void
	 */
	public function loginAsAdmin($user = null, $pass = null)
	{
		$user = $user === null ? self::ADMIN_USER : $user;
		$pass = $pass === null ? self::ADMIN_PASS : $pass;
		$browser = $this->resolveBrowserModule();
		$this->cheapenStoredHash($user, $pass);
		$this->getModule('\Helper\Outbound')->expectOutboundRequest('e107.org');

		$browser->amOnPage(self::LOGIN_PATH);
		$this->submitAdminLoginForm($user, $pass);

		if (method_exists($browser, 'waitForText'))
		{
			$browser->waitForText(self::CONTROL_PANEL_MARKER, 10);
		}
		else
		{
			$browser->see(self::CONTROL_PANEL_MARKER);
		}
	}

	/**
	 * Sign in as the administrator and open the search settings, which register every bundled search for everyone, as on any site whose admin has opened them once; the administrator stays signed in.
	 *
	 * @return void
	 */
	public function haveTheSearchSettingsOpened()
	{
		$this->loginAsAdmin();
		$this->resolveBrowserModule()->amOnPage('/e107_admin/search.php');
	}

	/**
	 * Fill in and submit the admin login form the browser is on, asserting nothing about where it leads.
	 *
	 * @param string $user login name
	 * @param string $pass
	 * @return void
	 */
	public function submitAdminLoginForm($user, $pass)
	{
		$browser = $this->resolveBrowserModule();
		$browser->fillField('authname', $user);
		$browser->fillField('authpass', $pass);
		$browser->click('authsubmit');
	}

	/**
	 * Swaps the account's stored hash for a {@see Password::hash()} of the same password, once it is proven to match.
	 *
	 * @param string $user
	 * @param string $pass
	 * @return void
	 */
	private function cheapenStoredHash($user, $pass)
	{
		if (!$this->hasModule('\Helper\SiteDb'))
		{
			return;
		}

		try
		{
			$dbh = $this->getModule('\Helper\SiteDb')->_getDbh();
			$select = $dbh->prepare('SELECT `user_id`, `user_password` FROM `'.E107Base::E107_MYSQL_PREFIX.'user` WHERE `user_loginname` = ?');
			$select->execute(array($user));
			$row = $select->fetch(\PDO::FETCH_ASSOC);
		}
		catch (\PDOException $e)
		{
			return;
		}

		if (empty($row) || !Password::isCostly($row['user_password']) || !password_verify($pass, $row['user_password']))
		{
			return;
		}

		$update = $dbh->prepare('UPDATE `'.E107Base::E107_MYSQL_PREFIX.'user` SET `user_password` = ? WHERE `user_id` = ?');
		$update->execute(array(Password::hash($pass), $row['user_id']));
	}

	/**
	 * Grab the current `e-token` CSRF value from an authenticated admin page.
	 *
	 * @param string $adminPagePath Defaults to {@see LOGIN_PATH}.
	 * @return string
	 * @throws \RuntimeException When the page renders no `e-token` field, which
	 *         usually means the session is unauthenticated.
	 */
	public function grabFreshAdminToken($adminPagePath = self::LOGIN_PATH)
	{
		$this->resolveBrowserModule()->amOnPage($adminPagePath);

		return $this->grabToken();
	}

	/**
	 * Post one of Admin > Tools > Cache's choices as the signed-in administrator; a choice that empties the system cache declares e107.org, because the page that did it then asks for the core release ({@see e107::coreUpdateAvailable()}).
	 *
	 * @param string $option a value of the page's option_clear_cache select
	 * @return void
	 */
	public function emptyCache($option)
	{
		if (in_array($option, array('empty_all', 'empty_syscache'), true))
		{
			$this->getModule('\Helper\Outbound')->expectOutboundRequest('e107.org');
		}

		$this->getModule('\Helper\Acceptance')->sendPostRequest(self::CACHE_PATH, array(
			'option_clear_cache'  => $option,
			'trigger_empty_cache' => 1,
			'e-token'             => $this->grabFreshAdminToken(self::CACHE_PATH),
		));
	}

	/**
	 * The `e-token` the page the browser is on renders in a form.
	 *
	 * @return string
	 * @throws \RuntimeException When the page renders no `e-token` field.
	 */
	public function grabToken()
	{
		return $this->grabRendered(self::TOKEN_FIELD_PATTERN, 'e-token');
	}

	/**
	 * The `data-token` the page the browser is on gives its inline editors.
	 *
	 * @return string
	 * @throws \RuntimeException When the page renders no inline editor.
	 */
	public function grabInlineToken()
	{
		return $this->grabRendered(self::INLINE_TOKEN_PATTERN, 'inline-edit token');
	}

	/**
	 * @param string $pattern a regular expression whose first group is the value
	 * @param string $what the value's name, for the exception
	 * @return string
	 * @throws \RuntimeException When the page renders no match.
	 */
	private function grabRendered($pattern, $what)
	{
		$matches = array();
		if (!preg_match($pattern, $this->resolveBrowserModule()->grabPageSource(), $matches))
		{
			throw new \RuntimeException('The current page rendered no '.$what.' to post back.');
		}

		return $matches[1];
	}

	/**
	 * @return \Codeception\Module|Web
	 * @throws ModuleException When no supported browser module is enabled.
	 */
	private function resolveBrowserModule()
	{
		foreach (['PhpBrowser', 'WebDriver'] as $name)
		{
			if ($this->hasModule($name))
			{
				return $this->getModule($name);
			}
		}

		throw new ModuleException(
			__CLASS__,
			'Enable a browser module (PhpBrowser or WebDriver) in this suite.'
		);
	}
}
