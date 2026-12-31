<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Admin > Tools > Database > Scan plugin directories, in e107_admin/db.php.
 *
 * @see https://github.com/e107inc/e107/issues/7385
 */
class dbPluginScanTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\CorePrefs;

	/** @var callable puts back the stored core preferences */
	private $restorePrefs;

	protected function _before()
	{
		$this->restorePrefs = $this->keepStoredCorePrefs();
	}

	protected function _after()
	{
		call_user_func($this->restorePrefs);
		\eRouter::clearCache();
	}

	public function testTheScanDropsTheUrlModuleEntryOfAnInstalledPluginWithNoRouterFiles()
	{
		e107::getConfig()->setPref('plug_installed/faqs', '1.1')->setPref('url_config/faqs', 'plugin')->save(false, true, false);

		$this->openAdminPage('e107_admin/db.php', '', '0', "\$_POST['plugin_scan'] = 1; ");

		$urlConfig = self::storedPref('SitePrefs', 'url_config');
		self::assertArrayNotHasKey('faqs', $urlConfig,
			'faqs is installed with no controllers/ folder or url/url.php, yet the scan left its url_config entry, which hides the routes in its e_url.php.');
		self::assertArrayHasKey('gallery', $urlConfig, 'The scan dropped gallery, which is installed and ships url/url.php.');
	}
}
