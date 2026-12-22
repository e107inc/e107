<?php

/**
 * The lists of who is online do not show what an administrator typed or opened in the admin area.
 */
class OnlineAdminAddressCest
{
	const PROBE = 'e107_tests_online_menu_probe.php';

	const TYPED = 'typedbytheadministrator';

	public function _before(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('track_online', 1);
		$I->haveProbe(self::PROBE, "<?php\nrequire_once(__DIR__.'/class2.php');\n{{E107_TEST_PROBE_GUARD}}\n"
			."e107::getConfig('menu')->set('online_show_memberlist_extended', 1);\n"
			."include(e_PLUGIN.'online/online_menu.php');\n");
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->removeAppPath(self::PROBE);
	}

	/**
	 * @dataProvider adminPages
	 */
	public function anAdminPageIsRecordedWithoutItsQuery(AcceptanceTester $I, \Codeception\Example $page)
	{
		$I->loginAsAdmin();
		$I->amOnPage($page['address'].'?searchquery='.self::TYPED);

		$I->seeInDatabase('e107_online', array('online_location like' => '%'.$page['address']));
		$I->resetAllCookies();
		$I->amOnProbe();
		$I->seeInSource($page['shown']);
		$I->dontSeeInSource(self::TYPED);
		$I->amOnPage('/online.php');
		$I->dontSeeInSource(self::TYPED);
	}

	/**
	 * @return array[]
	 */
	protected function adminPages()
	{
		return array(
			array('address' => '/e107_admin/users.php', 'shown' => 'viewing users<'),
			array('address' => '/e107_plugins/online/config.php', 'shown' => ">config</a>"),
		);
	}
}
