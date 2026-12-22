<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2020 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

class social_setupTest extends \Test\Unit
{
	use \Test\MemberRows;

	public function _before()
	{
		include_once(e_PLUGIN . "social/includes/social_login_config.php");
		include_once(e_PLUGIN . "social/social_setup.php");
	}

	public function testUpgradeProviderNameNormalization()
	{
		$restore = $this->withCorePrefs(array(social_login_config::SOCIAL_LOGIN_PREF => SOCIAL_LOGIN_LEGACY_DATA));

		try
		{
			$social_setup = new social_setup();
			$this->assertTrue($social_setup->upgrade_required());
			$this->assertIsArray(e107::getConfig()->getPref(social_login_config::SOCIAL_LOGIN_PREF . "/AOL"));
			$this->assertIsNotArray(e107::getConfig()->getPref(social_login_config::SOCIAL_LOGIN_PREF . "/AOL-OpenID"));
			$this->assertIsArray(e107::getConfig()->getPref(social_login_config::SOCIAL_LOGIN_PREF . "/Github"));
			$this->assertIsNotArray(e107::getConfig()->getPref(social_login_config::SOCIAL_LOGIN_PREF . "/GitHub-OAuth2"));
			$this->assertIsArray(e107::getConfig()->getPref(social_login_config::SOCIAL_LOGIN_PREF . "/Live"));
			$this->assertIsNotArray(e107::getConfig()->getPref(social_login_config::SOCIAL_LOGIN_PREF . "/WindowsLive"));

			$social_setup->upgrade_pre();
			$this->assertFalse($social_setup->upgrade_required());
			$this->assertIsNotArray(e107::getConfig()->getPref(social_login_config::SOCIAL_LOGIN_PREF . "/AOL"));
			$this->assertIsArray(e107::getConfig()->getPref(social_login_config::SOCIAL_LOGIN_PREF . "/AOL-OpenID"));
			$this->assertIsNotArray(e107::getConfig()->getPref(social_login_config::SOCIAL_LOGIN_PREF . "/Github"));
			$this->assertIsArray(e107::getConfig()->getPref(social_login_config::SOCIAL_LOGIN_PREF . "/GitHub-OAuth2"));
			$this->assertIsNotArray(e107::getConfig()->getPref(social_login_config::SOCIAL_LOGIN_PREF . "/Live"));
			$this->assertIsArray(e107::getConfig()->getPref(social_login_config::SOCIAL_LOGIN_PREF . "/WindowsLive-OAuth2"));
		}
		finally
		{
			$restore();
		}
	}

	/**
	 * @see https://github.com/e107inc/e107/issues/6633
	 */
	public function testUpgradeProviderNameNormalizationLeavesTheSitesProvidersAsItFoundThem()
	{
		$restore = $this->withCorePrefs(array(social_login_config::SOCIAL_LOGIN_PREF => array()));

		try
		{
			e107::getConfig()->saveWithoutLog(false, true, false);
			$seeded = self::socialLoginProviders();

			$this->testUpgradeProviderNameNormalization();

			self::assertSame($seeded, self::socialLoginProviders(), 'the normalization test left its provider list in the site preferences');
		}
		finally
		{
			$restore();
		}
	}

	public function testUpgradeFixRenamedProvidersXup()
	{
		foreach (social_setup::RENAMED_PROVIDERS as $oldProviderName => $newProviderName)
		{
			$this->assertUpgradeRewritesXup(
				$oldProviderName . '012345',
				'559b3b2f2d54b647ae7a5beb5c8c36c3',
				$oldProviderName . '_ThisSegmentDoesNotMatter',
				$newProviderName . '_ThisSegmentDoesNotMatter'
			);
		}
	}

	/**
	 * @see https://github.com/e107inc/e107/pull/4099#issuecomment-590579521
	 */
	public function testUpgradeFixSteamXupBug()
	{
		$this->assertUpgradeRewritesXup(
			'SteambB8047',
			'$2y$10$.u22u/U392cUhvJm2DJ57.wsKtxKKj3WsZ.x6LsXoUVHVuprZGgUu',
			'Steam_https://steamcommunity.com/openid/id/76561198006790310',
			'Steam_76561198006790310'
		);
	}

	/**
	 * @see https://github.com/e107inc/e107/issues/6633
	 */
	public function testTheXupUpgradeTestsLeaveNoAccountBehind()
	{
		$accounts = self::accountCount();

		$this->testUpgradeFixRenamedProvidersXup();
		$this->testUpgradeFixSteamXupBug();

		self::assertSame($accounts, self::accountCount(), 'an xup upgrade test left an account behind');
	}

	/**
	 * @return array the site's social login providers as the core preferences hold them, then as the database holds them
	 */
	private static function socialLoginProviders()
	{
		$stored = self::storedPrefsArray('SitePrefs');

		return array(
			e107::getConfig()->get(social_login_config::SOCIAL_LOGIN_PREF),
			isset($stored[social_login_config::SOCIAL_LOGIN_PREF]) ? $stored[social_login_config::SOCIAL_LOGIN_PREF] : null,
		);
	}

	/**
	 * Plants an account signed in through $xup, runs the upgrade, checks that it rewrote the account's xup to $upgradedXup, and takes the account away.
	 *
	 * @param string $loginName
	 * @param string $password
	 * @param string $xup
	 * @param string $upgradedXup
	 * @return void
	 */
	private function assertUpgradeRewritesXup($loginName, $password, $xup, $upgradedXup)
	{
		try
		{
			$id = $this->haveMemberNamed($loginName, $loginName, null, array('user_password' => $password, 'user_xup' => $xup));

			$social_setup = new social_setup();
			$this->assertTrue($social_setup->upgrade_required());
			$social_setup->upgrade_pre();

			$result = e107::getDb()->retrieve('user', '*', 'user_id=' . $id);
			$this->assertEquals($upgradedXup, $result['user_xup']);
			$this->assertFalse($social_setup->upgrade_required());
		}
		finally
		{
			$this->dropMemberRows();
		}
	}

	/**
	 * @return int
	 */
	private static function accountCount()
	{
		return e107::getDb()->createQueryBuilder()->from('user')->count();
	}
}
const SOCIAL_LOGIN_LEGACY_DATA =
array(
	'FakeProviderNeverExisted' =>
		array(
			'enabled' => '1',
		),
	'AOL' =>
		array(
			'enabled' => '1',
		),
	'Facebook' =>
		array(
			'keys' =>
				array(
					'id' => 'a',
					'secret' => 'b',
				),
			'scope' => 'c',
			'enabled' => '1',
		),
	'Foursquare' =>
		array(
			'keys' =>
				array(
					'id' => 'a',
					'secret' => 'b',
				),
			'enabled' => '1',
		),
	'Github' =>
		array(
			'keys' =>
				array(
					'id' => 'a',
					'secret' => 'b',
				),
			'scope' => 'c',
			'enabled' => '1',
		),
	'Google' =>
		array(
			'keys' =>
				array(
					'id' => 'a',
					'secret' => 'b',
				),
			'scope' => 'c',
			'enabled' => '1',
		),
	'LinkedIn' =>
		array(
			'keys' =>
				array(
					'id' => 'a',
					'secret' => 'b',
				),
			'enabled' => '1',
		),
	'Live' =>
		array(
			'keys' =>
				array(
					'id' => 'a',
					'secret' => 'b',
				),
			'enabled' => '1',
		),
	'OpenID' =>
		array(
			'enabled' => '1',
		),
	'Steam' =>
		array(
			'keys' =>
				array(
					'key' => 'a',
				),
			'enabled' => '1',
		),
	'Twitter' =>
		array(
			'keys' =>
				array(
					'key' => 'a',
					'secret' => 'b',
				),
			'enabled' => '1',
		),
	'Yahoo' =>
		array(
			'keys' =>
				array(
					'id' => 'a',
					'secret' => 'b',
				),
			'enabled' => '1',
		),
);