<?php

/**
 * Settings > Privacy as an administrator uses it: what is saved on the page decides what the next dashboard asks e107.org for, the page's list of requests says so, and a save that brings no token stores nothing.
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
