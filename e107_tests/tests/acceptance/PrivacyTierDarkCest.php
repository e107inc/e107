<?php

/**
 * In the Dark privacy tier the admin area contacts neither e107.org nor the e107 project's downloads: the pages that did still load, the ones that exist for the online service say why they show nothing, and the dashboard shows no copy an earlier request kept.
 */
class PrivacyTierDarkCest
{
	const PROBE_FILE = 'e107_tests_privacy_tier_probe.php';

	const REFUSED = "This site's privacy tier is Dark, so e107 does not contact e107.org or the e107 project's downloads.";

	/** A feed copy the probe keeps, as a request before the tier was set would have. */
	const KEPT = 'PRIVACY_TIER_KEPT_COPY';

	const DASHBOARD = '/e107_admin/admin.php';
	const FIND_PLUGINS = '/e107_admin/plugin.php?mode=online&action=grid';
	const FIND_THEMES = '/e107_admin/theme.php?mode=main&action=online';
	const LANGUAGE_TOOLS = '/e107_admin/language.php?mode=main&action=tools';
	const DATABASE_TOOLS = '/e107_admin/db.php';

	/** The heading Language > Tools puts over the packs e107.org offers. */
	const ONLINE_PACKS = "<th colspan='5'>Available</th>";

	/** The dashboard's background requests that ask e107.org for something. */
	const NEWS = 'mode=core&type=feed';
	const PLUGIN_NEWS = 'mode=addons&type=plugin';
	const THEME_NEWS = 'mode=addons&type=theme';
	const ADDON_UPDATES = 'mode=addons&type=update';

	/** The dashboard's background request that asks only this site's own database. */
	const DATABASE_UPDATE = 'mode=core&type=update';

	public function _before(AcceptanceTester $I)
	{
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->probe('act=reset');
	}

	public function nothingLeavesTheSiteInDark(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('privacy_tier', 'dark');
		$this->startWithNothingKeptButOldNews($I);
		$I->amSignedInAs();

		foreach(array('infopanel', 'flexpanel') as $style)
		{
			$I->haveSitePrefUntilAfter('adminstyle', $style);
			$I->amOnPage(self::DASHBOARD);
			$I->seeInSource("'s Control Panel");
		}

		$answers = $this->askInTheBackground($I, array_merge(
			$this->dashboardRequests($I, array(self::NEWS, self::PLUGIN_NEWS, self::THEME_NEWS, self::ADDON_UPDATES)),
			array(self::FIND_PLUGINS, self::FIND_THEMES)
		));

		foreach(array(self::FIND_PLUGINS, self::FIND_THEMES, self::LANGUAGE_TOOLS) as $page)
		{
			$I->amOnPage($page);
			$I->seeResponseCodeIs(200);
		}

		foreach($answers as $address => $answer)
		{
			$I->assertSame('', trim($answer), $address.' has to answer a background request with nothing');
		}

		$I->assertSame(array(), $I->grabProbeJson('act=attempts'), 'a request the gate lets through leaves a record, and there must be none');

		foreach(array('infopanel', 'flexpanel') as $style)
		{
			$I->haveSitePrefUntilAfter('adminstyle', $style);
			$I->amOnPage(self::DASHBOARD);

			$I->dontSee('Latest e107 News');
			$I->dontSeeInSource("id='e-adminfeed");
			$I->dontSeeInSource(self::KEPT);
			$I->dontSeeInSource("id='e-admin-addons-update'");

			foreach(array(self::NEWS, self::PLUGIN_NEWS, self::THEME_NEWS, self::ADDON_UPDATES) as $request)
			{
				$I->dontSeeInSource($request);
			}

			$I->seeInSource(self::DATABASE_UPDATE);
		}

		$I->amOnPage(self::FIND_PLUGINS);
		$I->see(self::REFUSED);
		$I->see('Find Plugins');

		$token = $I->grabFreshAdminToken(\Helper\AdminLogin::TOKEN_FORM_PATH);

		$I->amOnPage('/e107_admin/plugin.php?mode=online&action=download&src='.base64_encode('plugin_id=1&plugin_folder=nothing').'&e-token='.$token);
		$I->see(self::REFUSED);

		$I->amOnPage(self::FIND_THEMES);
		$I->see(self::REFUSED);
		$I->see('Find Themes');

		$I->amOnPage('/e107_admin/theme.php?mode=main&action=download&src='.base64_encode('id=1&mode=nothing').'&e-token='.$token);
		$I->see(self::REFUSED);

		$I->amOnPage(self::LANGUAGE_TOOLS);
		$I->see('Installed');
		$I->dontSeeInSource(self::ONLINE_PACKS);
		$I->dontSee(self::REFUSED);

		$I->amOnPage('/e107_admin/language.php?mode=main&action=download&id=Spanish&e-token='.$token);
		$I->see(self::REFUSED);

		$I->haveSitePrefUntilAfter('developer', 1);

		$I->amOnPage(self::DATABASE_TOOLS);
		$I->dontSeeInSource('mode=github');

		$I->amOnPage(self::DATABASE_TOOLS.'?mode=github');
		$I->see(self::REFUSED);
		$I->dontSee('Overwrite Files');

		$I->sendPostRequest(self::DATABASE_TOOLS, array('githubSyncProcess' => 1, 'e-token' => $token));
		$I->see(self::REFUSED);
	}

	public function theSamePagesStillAskOnTheDefaultTier(AcceptanceTester $I)
	{
		$I->expectOutboundRequest('e107.org');
		$I->haveSitePrefUntilAfter('privacy_tier', 'functional');
		$this->startWithNothingKeptButOldNews($I);
		$I->amSignedInAs();

		foreach(array('infopanel', 'flexpanel') as $style)
		{
			$I->haveSitePrefUntilAfter('adminstyle', $style);
			$I->amOnPage(self::DASHBOARD);

			$I->see('Latest e107 News');
			$I->seeNumberOfElements('#e-adminfeed', 1);
			$I->seeInSource(self::KEPT);
			$I->seeInSource("id='e-admin-addons-update'");

			foreach(array(self::NEWS, self::PLUGIN_NEWS, self::THEME_NEWS, self::ADDON_UPDATES) as $request)
			{
				$I->seeInSource($request);
			}
		}

		$kept = $this->askInTheBackground($I, $this->dashboardRequests($I, array(self::NEWS, self::PLUGIN_NEWS, self::THEME_NEWS)));

		foreach($kept as $address => $answer)
		{
			$I->assertStringContainsString(self::KEPT, $answer, $address.' has to answer with the copy it kept when e107.org cannot be reached');
		}

		$this->askInTheBackground($I, array_merge($this->dashboardRequests($I, array(self::ADDON_UPDATES)), array(self::FIND_PLUGINS, self::FIND_THEMES)));

		$I->amOnPage(self::FIND_PLUGINS);
		$I->dontSee(self::REFUSED);

		$I->amOnPage(self::FIND_THEMES);
		$I->dontSee(self::REFUSED);

		$I->amOnPage(self::LANGUAGE_TOOLS);
		$I->see('Installed');
		$I->seeInSource(self::ONLINE_PACKS);

		$attempted = $I->grabProbeJson('act=attempts');

		foreach(array('update_check', 'news_feed', 'plugin_feed', 'theme_feed', 'addon_catalogue', 'language_pack_list') as $endpoint)
		{
			$I->assertContains('outbound_'.$endpoint.'.php', $attempted, 'the default tier has to have tried '.$endpoint);
		}

		$I->haveSitePrefUntilAfter('developer', 1);

		$I->amOnPage(self::DATABASE_TOOLS);
		$I->seeInSource('mode=github');

		$I->amOnPage(self::DATABASE_TOOLS.'?mode=github');
		$I->see('Overwrite Files');
		$I->dontSee(self::REFUSED);
	}

	/**
	 * Empties the system cache and the gate's records, so that nothing kept can stand in for a request, then keeps an expired copy of each news feed.
	 *
	 * @param AcceptanceTester $I
	 * @return void
	 */
	private function startWithNothingKeptButOldNews(AcceptanceTester $I)
	{
		$I->probe('act=reset');
		$I->probe('act=keep');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string[] $requests query strings of the dashboard's background requests
	 * @return string[] their addresses, carrying this session's token as the dashboard's script would send it
	 */
	private function dashboardRequests(AcceptanceTester $I, array $requests)
	{
		$token = $I->grabFreshAdminToken(\Helper\AdminLogin::TOKEN_FORM_PATH);
		$addresses = array();

		foreach($requests as $request)
		{
			$addresses[] = self::DASHBOARD.'?'.$request.'&e-token='.$token;
		}

		return $addresses;
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string[] $addresses
	 * @return string[] the body each answers a script's request with, by address
	 */
	private function askInTheBackground(AcceptanceTester $I, array $addresses)
	{
		$answers = array();
		$I->haveHttpHeader('X-Requested-With', 'XMLHttpRequest');

		foreach($addresses as $address)
		{
			$I->amOnPage($address);
			$I->seeResponseCodeIs(200);
			$answers[$address] = $I->grabResponseBody();
		}

		$I->deleteHeader('X-Requested-With');

		return $answers;
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		return <<<'PHP'
<?php
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}

switch(isset($_GET['act']) ? $_GET['act'] : '')
{
	case 'reset':
		e107::getCache()->clearAll('system');
		array_map('unlink', glob(e_CACHE.'outbound_*.php'));
		echo "PROBE_OK reset\n";
		break;

	case 'keep':
		$expired = time() - 10860;

		foreach(array('core', 'plugin', 'theme') as $feed)
		{
			e107::getCache()->set('Infopanel_'.$feed, json_encode(array('html' => '<p>PRIVACY_TIER_KEPT_COPY</p>', 'fetched' => $expired, 'checked' => $expired)), true, false, true);
		}

		echo "PROBE_OK keep\n";
		break;

	case 'attempts':
		echo "PROBE_OK attempts\n".json_encode(array_map('basename', glob(e_CACHE.'outbound_*.php')));
		break;
}
PHP;
	}
}
