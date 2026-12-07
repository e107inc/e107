<?php

/**
 * With every switch off, a site on the Functional privacy tier asks e107.org for nothing an administrator did not ask for, and still asks for what one does.
 */
class PrivacySwitchesCest extends \Test\PrivacyJourney
{
	public function nothingIsAskedUnpromptedWithEverySwitchOff(AcceptanceTester $I)
	{
		$this->switchEverythingOff($I);
		$this->startWithNothingKeptButOldNews($I);
		$I->amSignedInAs();

		$this->onEachDashboard($I, function () use ($I)
		{
			$I->seeInSource("'s Control Panel");
		});

		$this->seeNothingIsAskedInTheBackground($I, $this->dashboardRequests($I, $this->requestsToE107Org()));

		$this->onEachDashboard($I, function () use ($I)
		{
			$this->seeTheDashboardAsksE107OrgForNothing($I);
		});
	}

	public function whatAnAdministratorAsksForIsStillAskedWithEverySwitchOff(AcceptanceTester $I)
	{
		$I->expectOutboundRequest('e107.org');
		$this->switchEverythingOff($I);
		$this->startWithNothingKeptButOldNews($I);
		$I->amSignedInAs();

		foreach(array(self::FIND_PLUGINS, self::FIND_THEMES, self::LANGUAGE_TOOLS) as $page)
		{
			$I->amOnPage($page);
			$I->seeResponseCodeIs(200);
		}

		$I->seeInSource(self::ONLINE_PACKS);

		$I->assertSame(
			array('outbound_addon_catalogue.php', 'outbound_language_pack_list.php'),
			$I->grabProbeJson('act=attempts'),
			'the pages an administrator opened have to have asked, and nothing else may have'
		);
	}

	/**
	 * @param AcceptanceTester $I
	 * @return void
	 */
	private function switchEverythingOff(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('privacy_tier', 'functional');

		foreach(array('check_updates', 'privacy_news_feed', 'privacy_plugin_feed', 'privacy_theme_feed', 'privacy_addon_update_check') as $switch)
		{
			$I->haveSitePrefUntilAfter($switch, 0);
		}
	}
}
