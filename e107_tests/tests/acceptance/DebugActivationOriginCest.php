<?php

use Helper\AdminLogin;

/**
 * A debug level, from the address or from the cookie the address sets, and the showsql query listing are honoured only on a request the browser says came from this site or its own address bar, or one carrying the site's token where the browser says nothing; turning a debug level off is honoured from anywhere.
 */
class DebugActivationOriginCest
{
	const PROBE_FILE = 'e107_tests_debug_origin_probe.php';

	const COOKIE = 'e107_debug_level';

	const LISTING = "class='e-debug query-notice'";

	/** e_UC_ADMIN, the class that may see the admin bar's debug menu once admin_navbar_debug names it */
	const ADMINS = 254;

	public function _before(AcceptanceTester $I)
	{
		$I->resetFloodProtection();
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());
	}

	public function _after(AcceptanceTester $I)
	{
		$this->browserSaysNothing($I);
		$I->restoreSitePrefs();
	}

	public function aLinkFromAnotherSiteSwitchesNothingOn(AcceptanceTester $I)
	{
		$this->browserSays($I, 'cross-site');

		$this->open($I, '[debug=basic!]');
		$I->seeInSource('LEVEL=0;PANELS=0;');
		$I->dontSeeCookie(self::COOKIE);

		$this->open($I, 'x=1&debug=1');
		$I->seeInSource('PANELS=0;');
	}

	public function aStuckLevelIsNotUsedOnARequestFromAnotherSite(AcceptanceTester $I)
	{
		$I->setCookie(self::COOKIE, 'level=255');

		$this->browserSays($I, 'cross-site');
		$this->open($I);
		$I->seeInSource('LEVEL=0;PANELS=0;');

		$this->browserSays($I, 'same-origin', 'cors', 'empty');
		$this->open($I);
		$I->seeInSource('LEVEL=255;PANELS=1;');
	}

	public function theAddressBarAndThisSitesOwnLinksStillSwitchItOn(AcceptanceTester $I)
	{
		$this->browserSays($I, 'none');
		$this->open($I, '[debug=basic!]');
		$I->seeInSource('LEVEL=255;PANELS=1;');
		$I->seeCookie(self::COOKIE);

		$this->browserSays($I, 'same-origin');
		$this->open($I, '[debug=sql]');
		$I->seeInSource('LEVEL=512;PANELS=1;');

		$this->open($I, 'x=1&debug=1');
		$I->seeInSource('PANELS=1;');

		$this->open($I, '[debug=-]');
		$I->dontSeeCookie(self::COOKIE);
	}

	public function anImageOnThisSiteCannotSwitchItOn(AcceptanceTester $I)
	{
		$this->browserSays($I, 'same-origin', 'no-cors', 'image');

		$this->open($I, '[debug=basic!]');
		$I->seeInSource('LEVEL=0;PANELS=0;');
		$I->dontSeeCookie(self::COOKIE);
	}

	public function aBrowserThatSaysNothingNeedsTheSitesToken(AcceptanceTester $I)
	{
		$this->open($I, '[debug=basic!]');
		$I->seeInSource('LEVEL=0;PANELS=0;');
		$I->dontSeeCookie(self::COOKIE);

		$this->open($I, '[debug=basic!]e-token=' . rawurlencode($this->grabTokenFromProbe($I)));
		$I->seeInSource('LEVEL=255;PANELS=1;');
		$I->seeCookie(self::COOKIE);

		$this->open($I);
		$I->seeInSource('LEVEL=255;PANELS=1;');
	}

	public function aForgedTokenLeavesNoCookieBehind(AcceptanceTester $I)
	{
		$this->open($I, '[debug=basic!]e-token=forged');
		$I->seeInSource('Unauthorized access!');
		$I->dontSeeCookie(self::COOKIE);
	}

	public function aTokenNothingJudgesCannotSwitchItOn(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('csrf_enforce', 0);

		$this->open($I, '[debug=basic!]e-token=');
		$I->seeInSource('Unauthorized access!');
		$I->dontSeeInSource('LEVEL=');
		$I->dontSeeCookie(self::COOKIE);
	}

	public function aStuckLevelCanBeTurnedOffFromAnywhere(AcceptanceTester $I)
	{
		$this->browserSays($I, 'same-origin');
		$this->open($I, '[debug=basic!]');
		$I->seeCookie(self::COOKIE);

		$this->browserSaysNothing($I);
		$this->open($I, '[debug=-]');
		$I->dontSeeCookie(self::COOKIE);
	}

	public function theAdminDebugMenuCarriesTheTokenWhereTheBrowserSaysNothing(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('admin_navbar_debug', self::ADMINS);
		$I->loginAsAdmin();

		$I->amOnPage('/e107_admin/admin.php?x=1');
		$links = $this->grabDebugMenuLinks($I);
		$I->assertArrayHasKey('basic', $links);

		foreach($links as $link)
		{
			$I->assertStringContainsString(']e-token=', $link);
			$I->assertStringNotContainsString('x=1', $link);
		}

		$I->assertSame(1, preg_match('/e-token=([^&]+)/', $links['basic'], $token));
		$I->amOnPage($links['basic']);
		$I->dontSeeInSource('Unauthorized access!');
		$this->open($I);
		$I->seeInSource('LEVEL=255;PANELS=1;');

		$this->browserSays($I, 'same-origin');
		$I->amOnPage('/e107_admin/admin.php?x=1&e-token=' . $token[1]);
		$links = $this->grabDebugMenuLinks($I);
		$I->assertArrayHasKey('basic', $links);

		foreach($links as $link)
		{
			$I->assertStringNotContainsString('e-token=', $link);
		}
	}

	public function aLinkFromAnotherSiteCannotListTheQueries(AcceptanceTester $I)
	{
		$I->loginAsAdmin();

		$this->browserSays($I, 'cross-site');
		$this->open($I, 'showsql');
		$I->seeInSource('LISTED=0;');

		$I->amOnPage('/e107_admin/admin.php?showsql');
		$I->seeInSource(AdminLogin::CONTROL_PANEL_MARKER);
		$I->dontSeeInSource(self::LISTING);
	}

	public function theAddressBarAndThisSitesOwnLinksStillListTheQueries(AcceptanceTester $I)
	{
		$I->loginAsAdmin();

		$this->browserSays($I, 'none');
		$this->open($I, 'showsql');
		$this->seeQueriesListed($I);

		$I->amOnPage('/e107_admin/admin.php?showsql');
		$I->seeInSource(self::LISTING);

		$this->browserSays($I, 'same-origin');
		$this->open($I, 'showsql');
		$this->seeQueriesListed($I);

		$I->amOnPage('/e107_admin/admin.php?showsql');
		$I->seeInSource(self::LISTING);
	}

	public function aBrowserThatSaysNothingNeedsTheSitesTokenToListTheQueries(AcceptanceTester $I)
	{
		$this->open($I, 'showsql');
		$I->seeInSource('LISTED=0;');

		$this->open($I, 'showsql&e-token=' . rawurlencode($this->grabTokenFromProbe($I)));
		$this->seeQueriesListed($I);
	}

	public function aTokenNothingJudgesCannotListTheQueries(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('csrf_enforce', 0);

		$this->open($I, 'showsql&e-token=');
		$I->seeInSource('LISTED=0;');
	}

	/**
	 * @param AcceptanceTester $I
	 * @return void
	 */
	private function seeQueriesListed(AcceptanceTester $I)
	{
		$I->assertSame(1, preg_match('/LISTED=[1-9]/', $I->grabPageSource()));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $query
	 * @return void
	 */
	private function open(AcceptanceTester $I, $query = '')
	{
		$I->amOnPage('/' . self::PROBE_FILE . (($query === '') ? '' : '?' . $query));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $site
	 * @param string $mode
	 * @param string $dest
	 * @return void
	 */
	private function browserSays(AcceptanceTester $I, $site, $mode = 'navigate', $dest = 'document')
	{
		$I->haveHttpHeader('Sec-Fetch-Site', $site);
		$I->haveHttpHeader('Sec-Fetch-Mode', $mode);
		$I->haveHttpHeader('Sec-Fetch-Dest', $dest);
	}

	/**
	 * @param AcceptanceTester $I
	 * @return void
	 */
	private function browserSaysNothing(AcceptanceTester $I)
	{
		foreach(array('Sec-Fetch-Site', 'Sec-Fetch-Mode', 'Sec-Fetch-Dest') as $header)
		{
			$I->deleteHeader($header);
		}
	}

	/**
	 * @param AcceptanceTester $I
	 * @return string
	 */
	private function grabTokenFromProbe(AcceptanceTester $I)
	{
		$this->open($I);
		$I->seeInSource('TOKEN=');

		return (string) preg_replace('/^.*TOKEN=(\S*).*$/s', '$1', $I->grabPageSource());
	}

	/**
	 * @param AcceptanceTester $I
	 * @return array<string, string> the decoded href of every entry in the admin bar's debug menu, by the alias it chooses
	 */
	private function grabDebugMenuLinks(AcceptanceTester $I)
	{
		preg_match_all('/href="([^"]*)"/', $I->grabPageSource(), $matches);
		$links = array();

		foreach($matches[1] as $href)
		{
			$href = html_entity_decode($href, ENT_QUOTES, 'UTF-8');

			if(preg_match('/\[debug=([a-z]+)!\]/', $href, $level))
			{
				$links[$level[1]] = $href;
			}
		}

		return $links;
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		return <<<'PHP'
<?php
$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
global $error_handler, $queryinfo;
e107::getDb()->execute('SELECT 1');
echo 'LEVEL='.E107_DEBUG_LEVEL.';PANELS='.($error_handler->debug ? 1 : 0).'; LISTED='.count((array) $queryinfo).'; TOKEN='.defset('e_TOKEN');
PHP;
	}
}
