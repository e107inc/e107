<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The alt_auth method pages answer to the plugin's own permission, as its main settings page does.
 *
 * @see e107_plugins/alt_auth/alt_auth_adminmenu.php  the check every alt_auth admin page includes
 */
class AltAuthMethodPagesPermissionCest
{
	const METHOD_PAGES = array(
		'/e107_plugins/alt_auth/otherdb_conf.php',
		'/e107_plugins/alt_auth/e107db_conf.php',
		'/e107_plugins/alt_auth/importdb_conf.php',
		'/e107_plugins/alt_auth/ldap_conf.php',
		'/e107_plugins/alt_auth/radius_conf.php',
	);

	const ROUTE_OTHERDB = '/e107_plugins/alt_auth/otherdb_conf.php';

	const SERVER = 'p7aa.e107help.test';

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('alt_auth');
	}

	public function _after(AcceptanceTester $I)
	{
		$I->startFollowingRedirects();
		$I->dropPluginInstall('alt_auth');
		$I->dropPluginProbe();
	}

	public function anAdministratorWithoutThePluginsPermissionIsTurnedAway(AcceptanceTester $I)
	{
		$I->loginAsDelegatedAdmin('p7aaother', 'B.');
		$I->stopFollowingRedirects();

		foreach(self::METHOD_PAGES as $page)
		{
			$I->amOnPage($page);
			$I->seeResponseCodeIsRedirection();
		}
	}

	public function anAdministratorWithoutThePluginsPermissionCannotSaveAMethod(AcceptanceTester $I)
	{
		$I->loginAsDelegatedAdmin('p7aaother', 'B.');
		$token = $I->grabFreshAdminToken('/e107_admin/comment.php');

		$I->sendPostRequest(self::ROUTE_OTHERDB, array(
			'update'         => '1',
			'otherdb_server' => self::SERVER,
			'e-token'        => $token,
		));

		$I->dontSeeInDatabase('e107_alt_auth', array('auth_parmname' => 'otherdb_server'));
	}

	public function anAdministratorWithThePluginsPermissionOpensEveryMethodPage(AcceptanceTester $I)
	{
		$pluginId = (int) $I->grabFromDatabase('e107_plugin', 'plugin_id', array('plugin_path' => 'alt_auth'));
		$I->loginAsDelegatedAdmin('p7aaholder', 'P'.$pluginId.'.');
		$I->stopFollowingRedirects();

		foreach(self::METHOD_PAGES as $page)
		{
			$I->amOnPage($page);
			$I->seeResponseCodeIs(200);
		}
	}
}
