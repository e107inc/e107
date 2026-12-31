<?php

/**
 * Settings > Privacy as an administrator uses it: what is saved on the page decides what the next dashboard asks e107.org for, the page's list of requests says so, a save that brings no token stores nothing, and the page tests the connection to e107.org when asked to and when a save turns contact on, on a stack where no request can leave.
 */
class PrivacyPageCest extends \Test\PrivacyJourney
{
	const SETTINGS = '/e107_admin/privacy.php';
	const CONTACTS = '/e107_admin/privacy.php?mode=main&action=contacts';

	/** The states the page's list gives a request. */
	const ALLOWED = 'Allowed';
	const DARK = 'Off: Dark tier';
	const SWITCHED_OFF = 'Automatic: off';

	/** The label the page's list gives the plugin news feed. */
	const PLUGIN_FEED = 'Plugin news feed';

	/** The form Test Now is in, and what a request made by hand has to post to stand in for it. */
	const TEST_FORM = '#privacy-connectivity-test';
	const TEST_NOW = 'etrigger_test';

	/** Where the page says how the newest request to e107.org went, and what it says while there is none. */
	const LAST_ATTEMPT = '#privacy-connectivity tbody tr:nth-child(2) td:nth-child(2)';
	const NONE_RECORDED = 'None recorded';

	/** What the page says of a test of the connection. */
	const CONFIRMED = 'Connection to e107.org confirmed.';
	const TEST_FAILED = 'The test request to e107.org failed.';
	const BLOCKED = 'Outbound requests to e107.org are blocked by your host. Your selection is saved, but nothing will reach e107.org until connectivity is restored.';
	const DARK_REFUSAL = "This site's privacy tier is Dark, so e107 does not contact e107.org or the e107 project's download sites.";

	/** The lines of What Survey sends, the label the page gives each, and what the panel says where a Survey site makes no update check automatically. */
	const SURVEY_FACTS = '#privacy-survey tbody tr';
	const SURVEY_LABELS = array('e107 version', 'PHP version', 'Site theme (folder name)', 'Number of installed plugins', 'Default language');
	const SURVEY_ONLY_WHEN_ASKED = 'The core update check is not made automatically on this site, so e107 sends these facts only when an administrator chooses Test Now on this page or saves Survey in place of another tier, or when a scheduled task checks e107.org for core updates.';

	/** What the admin home tells the main administrator of a Survey site whose update checks have failed for a week, around the date, and the link that dismisses it. */
	const SURVEY_OUTAGE = 'The privacy tier is Survey, but every core update check since';
	const SURVEY_OUTAGE_ADVICE = 'You can test the connection or change the tier in Admin -> Settings -> Privacy.';
	const SURVEY_OUTAGE_DISMISSAL = '#admin\.php\?dismiss=survey-outage&amp;e-token=[^\'"]+#';

	/** Why a request fails on this stack, where no name outside it can be looked up. */
	const UNRESOLVED = "The address's name could not be looked up, or the address leads somewhere e107 does not fetch from, such as a private network.";

	public function darkSetOnThePageStopsTheNextDashboardAskingForAnything(AcceptanceTester $I)
	{
		$this->startAs($I, null, 0);

		$this->onEachDashboard($I, function () use ($I)
		{
			foreach($this->requestsToE107Org() as $request)
			{
				$I->seeInSource($request);
			}
		});

		$I->assertNotContains(self::DARK, $this->listedStates($I));

		$this->save($I, array('privacy_tier' => 'dark'));
		$this->seeTheTierIs($I, 'dark');

		$this->onEachDashboard($I, function () use ($I)
		{
			$this->seeTheDashboardAsksE107OrgForNothing($I);
		});

		$this->seeNothingIsAskedInTheBackground($I, $this->dashboardRequests($I, $this->requestsToE107Org()));

		$I->assertSame(array(self::DARK), array_values(array_unique($this->listedStates($I))));
	}

	public function functionalSetOnThePageWithThePluginFeedOffLeavesTheOtherFeedsAsking(AcceptanceTester $I)
	{
		$I->expectOutboundRequest('e107.org');
		$this->startAs($I, 'dark', 1);

		$I->assertSame(array(self::DARK), array_values(array_unique($this->listedStates($I))));

		$this->save($I, array('privacy_tier' => 'functional', 'privacy_plugin_feed' => '0'));
		$this->seeTheTierIs($I, 'functional');

		$this->onEachDashboard($I, function () use ($I)
		{
			$I->seeInSource("id='e-adminfeed'");
			$I->seeInSource(self::NEWS);
			$I->seeInSource("id='e-adminfeed-theme'");
			$I->seeInSource(self::THEME_NEWS);
			$I->dontSeeInSource("id='e-adminfeed-plugin'");
			$I->dontSeeInSource(self::PLUGIN_NEWS);
		});

		$feeds = $this->dashboardRequests($I, array(self::PLUGIN_NEWS, self::NEWS, self::THEME_NEWS));
		$answers = $this->askInTheBackground($I, $feeds);

		$I->assertSame('', trim($answers[$feeds[0]]), 'the plugin feed is switched off, so its background request has to answer with nothing');
		$I->assertSame(
			array('outbound_news_feed.php', 'outbound_theme_feed.php', 'outbound_update_check.php'),
			$I->grabProbeJson('act=attempts'),
			'the two feeds left on and the update check have to have asked, and the plugin feed must not have'
		);

		$states = $this->listedStates($I);

		$I->assertSame(self::SWITCHED_OFF, $states[self::PLUGIN_FEED]);
		unset($states[self::PLUGIN_FEED]);
		$I->assertSame(array(self::ALLOWED), array_values(array_unique($states)));
	}

	public function aSaveThatBringsNoTokenIsRefusedAndStoresNothing(AcceptanceTester $I)
	{
		$this->startAs($I, null, 0);

		$save = array('privacy_tier' => 'dark', 'etrigger_save' => 'update');

		$I->sendPostRequest(self::SETTINGS, $save);
		$I->seeInSource('Unauthorized access!');
		$this->seeTheTierIs($I, 'functional');

		$I->sendPostRequest(self::SETTINGS, $save + array('e-token' => $I->grabFreshAdminToken(self::SETTINGS)));
		$this->seeTheTierIs($I, 'dark');
	}

	public function testNowAsksE107OrgForTheUpdateCheckAndSaysWhyItFailed(AcceptanceTester $I)
	{
		$I->expectOutboundRequest('e107.org');
		$this->startAs($I, null, 0);

		$I->amOnPage(self::SETTINGS);
		$I->see(self::NONE_RECORDED, self::LAST_ATTEMPT);
		$I->submitForm(self::TEST_FORM, array(), self::TEST_NOW);

		$I->see(self::TEST_FAILED.' '.self::UNRESOLVED);
		$I->dontSee(self::CONFIRMED);
		$I->see('Core update check', self::LAST_ATTEMPT);
		$I->see('Failed '.self::UNRESOLVED, self::LAST_ATTEMPT);
		$I->assertSame(array('outbound_update_check.php'), $I->grabProbeJson('act=attempts'));
	}

	public function testNowWithoutATokenIsRefusedAndRecordsNothing(AcceptanceTester $I)
	{
		$this->startAs($I, null, 0);

		$I->sendPostRequest(self::SETTINGS, array(self::TEST_NOW => 'test'));
		$I->seeInSource('Unauthorized access!');
		$I->assertSame(array(), $I->grabProbeJson('act=attempts'));

		$I->amOnPage(self::SETTINGS);
		$I->see(self::NONE_RECORDED, self::LAST_ATTEMPT);
	}

	public function inDarkTestNowIsNotOfferedAndARequestMadeByHandIsRefused(AcceptanceTester $I)
	{
		$this->startAs($I, 'dark', 0);

		$I->amOnPage(self::SETTINGS);
		$I->see(self::NONE_RECORDED, self::LAST_ATTEMPT);
		$I->dontSeeElement(self::TEST_FORM);
		$I->dontSeeElement('[name='.self::TEST_NOW.']');
		$I->dontSee(self::DARK_REFUSAL);

		$I->sendPostRequest(self::SETTINGS, array(self::TEST_NOW => 'test', 'e-token' => $I->grabFreshAdminToken(self::SETTINGS)));

		$I->see(self::DARK_REFUSAL);
		$I->dontSee(self::CONFIRMED);
		$I->dontSee(self::TEST_FAILED);
		$I->see(self::NONE_RECORDED, self::LAST_ATTEMPT);
		$I->assertSame(array(), $I->grabProbeJson('act=attempts'));
	}

	public function functionalSavedOverDarkSaysE107OrgIsOutOfReachAndStaysSaved(AcceptanceTester $I)
	{
		$I->expectOutboundRequest('e107.org');
		$this->startAs($I, 'dark', 0);

		$this->save($I, array('privacy_tier' => 'functional'));

		$I->see(self::BLOCKED.' '.self::UNRESOLVED);
		$I->dontSee(self::CONFIRMED);
		$I->see('Core update check', self::LAST_ATTEMPT);
		$I->see('Failed '.self::UNRESOLVED, self::LAST_ATTEMPT);
		$I->seeElement(self::TEST_FORM);
		$I->assertSame(array('outbound_update_check.php'), $I->grabProbeJson('act=attempts'));
		$this->seeTheTierIs($I, 'functional');
	}

	public function surveySavedOverFunctionalIsKeptSaysWhatItSendsAndMakesOneUpdateCheck(AcceptanceTester $I)
	{
		$I->expectOutboundRequest('e107.org');
		$this->startAs($I, 'functional', 0);

		$I->amOnPage(self::SETTINGS);
		$I->seeElement('input[name=privacy_tier][value=survey]');
		$I->assertSame(self::SURVEY_LABELS, $I->grabMultiple(self::SURVEY_FACTS.' td:first-child'));
		$I->dontSee(self::SURVEY_ONLY_WHEN_ASKED);
		$shown = $I->grabMultiple(self::SURVEY_FACTS.' td:nth-child(2)');

		$this->save($I, array('privacy_tier' => 'survey'));

		$I->see(self::BLOCKED.' '.self::UNRESOLVED);
		$I->see(self::SURVEY_ONLY_WHEN_ASKED);
		$I->assertSame(array('outbound_update_check.php'), $I->grabProbeJson('act=attempts'));
		$this->seeTheTierIs($I, 'survey');

		$I->submitForm(self::TEST_FORM, array(), self::TEST_NOW);
		$I->see(self::TEST_FAILED.' '.self::UNRESOLVED);
		$I->seeElement('input[name=privacy_tier][value=survey][checked]');

		$I->assertSame($shown, $I->grabMultiple(self::SURVEY_FACTS.' td:nth-child(2)'), 'the page shows the same facts before Survey is chosen and after');
		$I->assertNotContains('', $shown, 'an installed site holds every fact');
		$I->assertRegExp('/^\d+\.\d+\.\d+$/', $shown[1]);
		$I->assertRegExp('/^\d+$/', $shown[3]);

		$this->save($I, array('privacy_tier' => 'survey', 'privacy_plugin_feed' => '0'));

		$I->dontSee(self::BLOCKED);
		$this->seeTheTierIs($I, 'survey');
	}

	public function aSurveySiteWhoseUpdateChecksFailedForAWeekIsToldOnTheAdminHomeUntilThatIsDismissed(AcceptanceTester $I)
	{
		$this->startAs($I, 'survey', 0);

		$I->probe('act=failing&days=6');
		$I->amOnPage(self::DASHBOARD);
		$I->dontSee(self::SURVEY_OUTAGE);

		$I->probe('act=failing&days=8');
		$I->amOnPage(self::DASHBOARD);
		$I->see(self::SURVEY_OUTAGE, '#admin-notifications');
		$I->see(self::SURVEY_OUTAGE_ADVICE, '#admin-notifications');
		$I->seeElement("#admin-notifications a[href$='/e107_admin/privacy.php']");

		$I->assertSame(1, preg_match(self::SURVEY_OUTAGE_DISMISSAL, $I->grabPageSource(), $dismissal), 'the admin home published no link that dismisses the notice');

		$I->amOnPage(self::DASHBOARD.'?dismiss=survey-outage');
		$I->amOnPage(self::DASHBOARD);
		$I->see(self::SURVEY_OUTAGE, '#admin-notifications');

		$I->amOnPage('/e107_admin/'.str_replace('&amp;', '&', $dismissal[0]));
		$I->dontSee(self::SURVEY_OUTAGE);
		$I->amOnPage(self::DASHBOARD);
		$I->dontSee(self::SURVEY_OUTAGE);

		$I->probe('act=failing&days=9');
		$I->amOnPage(self::DASHBOARD);
		$I->see(self::SURVEY_OUTAGE, '#admin-notifications');

		$I->haveSitePrefUntilAfter('privacy_tier', 'functional');
		$I->amOnPage(self::DASHBOARD);
		$I->dontSee(self::SURVEY_OUTAGE);

		$I->haveSitePrefUntilAfter('privacy_tier', 'survey');
		$I->amOnPage(self::DASHBOARD);
		$I->see(self::SURVEY_OUTAGE, '#admin-notifications');
		$I->amOnPage(self::SETTINGS);
		$I->see(self::SURVEY_OUTAGE, '#admin-notifications');

		$I->probe('act=succeeded');
		$I->amOnPage(self::SETTINGS);
		$I->dontSee(self::SURVEY_OUTAGE);

		$I->probe('act=failing&days=9');
		$I->amOnPage(self::DASHBOARD);
		$I->see(self::SURVEY_OUTAGE, '#admin-notifications');
		$this->save($I, array('privacy_tier' => 'dark'));
		$I->dontSee(self::SURVEY_OUTAGE);
	}

	public function aSaveThatLeavesTheTierOrSavesDarkTestsNothing(AcceptanceTester $I)
	{
		$this->startAs($I, 'functional', 0);

		$this->save($I, array('privacy_tier' => 'functional', 'privacy_plugin_feed' => '0'));

		$I->dontSee(self::BLOCKED);
		$I->dontSee(self::CONFIRMED);
		$I->see(self::NONE_RECORDED, self::LAST_ATTEMPT);

		$states = $this->listedStates($I);
		$I->assertSame(self::SWITCHED_OFF, $states[self::PLUGIN_FEED], 'the save has to have stored what it posted for the test to say anything');

		$this->save($I, array('privacy_tier' => 'dark'));

		$I->dontSee(self::BLOCKED);
		$I->dontSee(self::CONFIRMED);
		$I->see(self::NONE_RECORDED, self::LAST_ATTEMPT);
		$I->assertSame(array(), $I->grabProbeJson('act=attempts'));
		$this->seeTheTierIs($I, 'dark');
	}

	/**
	 * Signs in on a site that stores $tier and none of the page's switches, with nothing kept but old news.
	 *
	 * @param AcceptanceTester $I
	 * @param string|null $tier null stores none, as a site that never saved the page
	 * @param int $updateCheck the core update check's switch, which Preferences sets
	 * @return void
	 */
	private function startAs(AcceptanceTester $I, $tier, $updateCheck)
	{
		$I->haveSitePrefUntilAfter('privacy_tier', $tier);
		$I->haveSitePrefUntilAfter('check_updates', $updateCheck);

		foreach(array('privacy_news_feed', 'privacy_plugin_feed', 'privacy_theme_feed', 'privacy_addon_update_check') as $switch)
		{
			$I->haveSitePrefUntilAfter($switch, null);
		}

		$this->startWithNothingKeptButOldNews($I);
		$I->amSignedInAs();
	}

	/**
	 * Saves the page's form with $fields changed; a switch's field is the hidden one the page's script fills when the switch is flipped.
	 *
	 * @param AcceptanceTester $I
	 * @param array $fields name => value
	 * @return void
	 */
	private function save(AcceptanceTester $I, array $fields)
	{
		$I->amOnPage(self::SETTINGS);
		$I->submitForm('#core-form', $fields, 'etrigger_save');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $tier the tier the page, opened afresh, has to show as chosen
	 * @return void
	 */
	private function seeTheTierIs(AcceptanceTester $I, $tier)
	{
		$I->amOnPage(self::SETTINGS);
		$I->seeElement("input[name=privacy_tier][value=".$tier."][checked]");
		$I->seeNumberOfElements('input[name=privacy_tier][checked]', 1);
	}

	/**
	 * @param AcceptanceTester $I
	 * @return string[] the state the page's list gives each request now, by the request's label
	 */
	private function listedStates(AcceptanceTester $I)
	{
		$I->amOnPage(self::CONTACTS);

		return array_combine(
			$I->grabMultiple('table.adminlist tbody td:first-child strong'),
			$I->grabMultiple('table.adminlist tbody td:nth-child(5) span')
		);
	}
}
