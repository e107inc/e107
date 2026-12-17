<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

/**
 * What the Cests about the privacy tier and its switches share: a probe that empties what earlier requests kept and lists the requests the outbound gate let through, the dashboard's background requests, and what a dashboard that asks e107.org for nothing looks like.
 *
 * Keep this class in PHP 5.6 syntax: the acceptance suite runs on 5.6.
 */
abstract class PrivacyJourney
{
	const PROBE_FILE = 'e107_tests_privacy_tier_probe.php';

	/** A feed copy the probe keeps, as a request before the feed was turned off would have. */
	const KEPT = 'PRIVACY_TIER_KEPT_COPY';

	const DASHBOARD = '/e107_admin/admin.php';
	const FIND_PLUGINS = '/e107_admin/plugin.php?mode=online&action=grid';
	const FIND_THEMES = '/e107_admin/theme.php?mode=main&action=online';
	const LANGUAGE_TOOLS = '/e107_admin/language.php?mode=main&action=tools';

	/** What a page that exists for e107.org's online service says in the Dark tier instead of asking it. */
	const REFUSED = "This site's privacy tier is Dark, so e107 does not contact e107.org or the e107 project's download sites. The tier is set in Admin -> Settings -> Privacy.";

	/** The heading Language > Tools puts over the packs e107.org offers. */
	const ONLINE_PACKS = "<th colspan='5'>Available</th>";

	/** The dashboard's background requests that ask e107.org for something. */
	const NEWS = 'mode=core&type=feed';
	const PLUGIN_NEWS = 'mode=addons&type=plugin';
	const THEME_NEWS = 'mode=addons&type=theme';
	const ADDON_UPDATES = 'mode=addons&type=update';

	/** The dashboard's background request that asks only this site's own database. */
	const DATABASE_UPDATE = 'mode=core&type=update';

	public function _before(\AcceptanceTester $I)
	{
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());
	}

	public function _after(\AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->probe('act=reset');
	}

	/**
	 * Empties the system cache and the gate's records and takes back a dismissal of the Survey outage notice, so that nothing kept can stand in for a request, then keeps an expired copy of each news feed.
	 *
	 * @param \AcceptanceTester $I
	 * @return void
	 */
	protected function startWithNothingKeptButOldNews(\AcceptanceTester $I)
	{
		$I->probe('act=reset');
		$I->probe('act=keep');
	}

	/**
	 * Opens the dashboard in each of its two styles.
	 *
	 * @param \AcceptanceTester $I
	 * @param callable $check runs on each
	 * @return void
	 */
	protected function onEachDashboard(\AcceptanceTester $I, $check)
	{
		foreach(array('infopanel', 'flexpanel') as $style)
		{
			$I->haveSitePrefUntilAfter('adminstyle', $style);
			$I->amOnPage(self::DASHBOARD);
			$check();
		}
	}

	/**
	 * @return string[] the query strings of the dashboard's background requests that ask e107.org for something
	 */
	protected function requestsToE107Org()
	{
		return array(self::NEWS, self::PLUGIN_NEWS, self::THEME_NEWS, self::ADDON_UPDATES);
	}

	/**
	 * The dashboard the browser is on shows nothing an earlier request to e107.org kept and schedules no request to it.
	 *
	 * @param \AcceptanceTester $I
	 * @return void
	 */
	protected function seeTheDashboardAsksE107OrgForNothing(\AcceptanceTester $I)
	{
		$I->dontSee('Latest e107 News');
		$I->dontSeeInSource("id='e-adminfeed");
		$I->dontSeeInSource(self::KEPT);
		$I->dontSeeInSource("id='e-admin-addons-update'");

		foreach($this->requestsToE107Org() as $request)
		{
			$I->dontSeeInSource($request);
		}

		$I->seeInSource(self::DATABASE_UPDATE);
	}

	/**
	 * @param \AcceptanceTester $I
	 * @param string[] $requests query strings of the dashboard's background requests
	 * @return string[] their addresses, carrying this session's token as the dashboard's script would send it
	 */
	protected function dashboardRequests(\AcceptanceTester $I, array $requests)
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
	 * @param \AcceptanceTester $I
	 * @param string[] $addresses
	 * @return string[] the body each answers a script's request with, by address
	 */
	protected function askInTheBackground(\AcceptanceTester $I, array $addresses)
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
	 * Every one of $addresses answers a script's request with nothing, and no request the gate let through left a record.
	 *
	 * @param \AcceptanceTester $I
	 * @param string[] $addresses
	 * @return void
	 */
	protected function seeNothingIsAskedInTheBackground(\AcceptanceTester $I, array $addresses)
	{
		foreach($this->askInTheBackground($I, $addresses) as $address => $answer)
		{
			$I->assertSame('', trim($answer), $address.' has to answer a background request with nothing');
		}

		$I->assertSame(array(), $I->grabProbeJson('act=attempts'), 'a request the gate lets through leaves a record, and there must be none');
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
		(new e107\Admin\NoticeSuppression(e107::getConfig(), e107::getLog(), 0))->release(e107\Admin\Notices::SURVEY_OUTAGE);
		echo "PROBE_OK reset\n";
		break;

	case 'failing':
		$began = time() - 86400 * (int) $_GET['days'];
		(new e107\Cache\Stamp(e_CACHE))->write('outbound_update_check', array('last_success' => 0, 'last_attempt' => time(), 'succeeded' => false, 'reason' => 'dns', 'failing_since' => $began));
		echo "PROBE_OK failing\n";
		break;

	case 'succeeded':
		(new e107\Outbound\Attempts(new e107\Cache\Stamp(e_CACHE)))->record(e107\Outbound\Endpoints::UPDATE_CHECK, true);
		echo "PROBE_OK succeeded\n";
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
