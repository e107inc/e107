<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The dashboard asks admin.php whether the core or the add-ons need updating only for the main admin, the one administrator boot.php answers.
 */
class infopanelUpdateCheckTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\CorePrefs;

	const INFOPANEL = "e107::getConfig()->set('adminstyle', 'infopanel'); ";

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

	public function testAnAdministratorWhoIsNotMainAdminIsSentNeitherUpdateCheck()
	{
		$page = $this->openAdminPage('e107_admin/admin.php', '', 'B.H', self::INFOPANEL);

		$this->assertStringContainsString('core-infopanel_mye107', $page);
		$this->assertStringNotContainsString('mode=core&type=update', $page);
		$this->assertStringNotContainsString('e-admin-core-update', $page);
		$this->assertStringNotContainsString('mode=addons&type=update', $page);
	}

	public function testTheMainAdminIsSentBothUpdateChecks()
	{
		$page = $this->openAdminPage('e107_admin/admin.php', '', '0', self::INFOPANEL);

		$this->assertStringContainsString('mode=core&type=update', $page);
		$this->assertStringContainsString('mode=addons&type=update', $page);
	}
}
