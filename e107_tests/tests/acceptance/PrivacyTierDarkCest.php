<?php

/**
 * In the Dark privacy tier the admin area contacts neither e107.org nor the e107 project's downloads: the pages that did still load, the ones that exist for the online service say why they show nothing, and the dashboard shows no copy an earlier request kept.
 */
class PrivacyTierDarkCest extends \Test\PrivacyJourney
{
	const REFUSED = "This site's privacy tier is Dark, so e107 does not contact e107.org or the e107 project's download sites. The tier is set in Admin -> Settings -> Privacy.";

	const DATABASE_TOOLS = '/e107_admin/db.php';

	public function nothingLeavesTheSiteInDark(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('privacy_tier', 'dark');
		$this->startWithNothingKeptButOldNews($I);
		$I->amSignedInAs();

		$this->onEachDashboard($I, function () use ($I)
		{
			$I->seeInSource("'s Control Panel");
		});

		foreach(array(self::FIND_PLUGINS, self::FIND_THEMES, self::LANGUAGE_TOOLS) as $page)
		{
			$I->amOnPage($page);
			$I->seeResponseCodeIs(200);
		}

		$this->seeNothingIsAskedInTheBackground($I, array_merge(
			$this->dashboardRequests($I, $this->requestsToE107Org()),
			array(self::FIND_PLUGINS, self::FIND_THEMES)
		));

		$this->onEachDashboard($I, function () use ($I)
		{
			$this->seeTheDashboardAsksE107OrgForNothing($I);
		});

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

		$this->onEachDashboard($I, function () use ($I)
		{
			$I->see('Latest e107 News');
			$I->seeNumberOfElements('#e-adminfeed', 1);
			$I->seeInSource(self::KEPT);
			$I->seeInSource("id='e-admin-addons-update'");

			foreach($this->requestsToE107Org() as $request)
			{
				$I->seeInSource($request);
			}
		});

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
}
