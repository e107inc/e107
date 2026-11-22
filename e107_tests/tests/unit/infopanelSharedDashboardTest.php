<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * While dashboard preferences apply to all administrators, the dashboard's menus are chosen by one who may alter site preferences.
 */
class infopanelSharedDashboardTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\CorePrefs;

	const MENU = 'e107help_shared_dashboard_menu';

	/** @var callable */
	private $restorePrefs;

	protected function _before()
	{
		$this->restorePrefs = $this->keepStoredCorePrefs();
	}

	protected function _after()
	{
		call_user_func($this->restorePrefs);
	}

	public function testAnAdministratorWhoMayNotAlterSitePreferencesChangesNoSharedMenus()
	{
		$this->postMenus('B.H');

		$this->assertNotContains(self::MENU, $this->storedMenus());
	}

	public function testOneWhoMayAlterSitePreferencesChoosesTheSharedMenus()
	{
		$this->postMenus('1');

		$this->assertContains(self::MENU, $this->storedMenus());
	}

	/**
	 * @param string $perms the posting administrator's permissions
	 */
	private function postMenus($perms)
	{
		$php = "e107::coreLan('admin', true); ";
		$php .= "\$admin = e107::getDb()->retrieve('user', '*', 'user_id = 1'); ";
		$php .= "\$admin['user_perms'] = ".var_export($perms, true)."; ";
		$php .= "e107::getUser()->setData(\$admin); ";
		$php .= "e107::getConfig()->set('adminpref', 1); ";
		$php .= "\$_POST = array('submit-mymenus' => 1, 'e-mye107' => array('e-news'), 'e-mymenus' => array(".var_export(self::MENU, true).")); ";
		$php .= "require_once(e_ADMIN.'includes/infopanel.php'); ";
		$php .= "new adminstyle_infopanel(); ";
		$php .= "echo PHP_EOL, 'E107HELP_POSTED', PHP_EOL; ";

		list($output) = $this->runInBootedCli($php, self::buffered());

		$this->assertContains('E107HELP_POSTED', $output, implode("\n", $output));
	}

	/**
	 * @return array the menus the stored core preferences give the shared dashboard
	 */
	private function storedMenus()
	{
		$prefs = e107::unserialize(self::storedPrefsValue('SitePrefs'));

		return isset($prefs['core-infopanel-menus']) ? (array) $prefs['core-infopanel-menus'] : array();
	}
}
