<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A plugin's own file that ends in an error, as those of e107 1.x do on PHP 8 when an upgrade leaves them behind, doesn't end the page that loads it.
 */
class brokenPluginFileTest extends \Test\Unit
{
	const FOLDER = 'aaa_broken_file_test';

	const WORKING = 'aaa_old_batch_test';

	const MOVED = 'aaa_moved_batch_test';

	/** @var callable|null */
	private $restorePrefs;

	protected function _before()
	{
		if(PHP_VERSION_ID < 70000)
		{
			self::markTestSkipped('PHP 5.6 has no error that could be caught here.');
		}

		$this->restorePrefs = $this->keepStoredCorePrefs();
	}

	protected function _after()
	{
		if($this->restorePrefs === null)
		{
			return;
		}

		foreach(array(self::FOLDER, self::WORKING, self::MOVED) as $folder)
		{
			$this->getModule('\Helper\Unit')->removeAppPath('e107_plugins/'.$folder);
			e107::getDb()->delete('plugin', "plugin_path='".$folder."'");
		}

		call_user_func($this->restorePrefs);
		e107::getPlug()->clearCache();
	}

	/**
	 * @return array[] the file and the admin page that loads it
	 */
	public function filesOfAdminPages()
	{
		return array(
			'what the Plugin Manager reads' => array('plugin.php', 'e107_admin/plugin.php'),
			'a row of the status panel'     => array('e_status.php', 'e107_admin/admin.php'),
			'a row of the latest panel'     => array('e_latest.php', 'e107_admin/admin.php'),
		);
	}

	/**
	 * @dataProvider filesOfAdminPages
	 * @param string $file
	 * @param string $page
	 */
	public function testTheAdminPageIsShownToItsEnd($file, $page)
	{
		$this->haveBroken($file);

		$shown = $this->openAdminPage($page, '', '0', $this->installed()."define('e_ADMIN_HOME', true); ");

		self::assertStringContainsString('</html>', $shown);
	}

	public function testTheNavigationOfOldAdminThemesIsShownToItsEnd()
	{
		$this->haveRow('1');
		$this->haveBroken('plugin.php');
		e107::getPlug()->clearCache();

		$shown = $this->openAdminPage('e107_admin/admin.php', '', '0', "register_shutdown_function(function() { echo '@@', e107::getScBatch('admin')->sc_admin_nav(), '@@'; }); ");

		self::assertMatchesRegularExpression('#@@.*admin\.php\?logout.*@@#s', $shown);
	}

	public function testTheUpdatesAreListedToTheirEnd()
	{
		$this->haveBroken(self::FOLDER.'_update_check.php');

		self::assertSame(array('core_prefs'), $this->marksFromBootedCli($this->installed()
			."require_once(e_ADMIN.'update_routines.php'); end(\$dbupdate); echo '@@'.key(\$dbupdate).'@@'; ", 1));
	}

	public function testAnInstalledPluginStaysInstalled()
	{
		$this->haveRow('1');
		$this->haveBroken('plugin.php');
		e107::getPlug()->clearCache();

		self::assertSame('1', (string) e107::getDb()->retrieve('plugin', 'plugin_installflag', "plugin_path='".self::FOLDER."'"));
	}

	public function testAPluginNobodyInstalledIsNotTakenForInstalled()
	{
		$this->haveBroken('plugin.php');
		$handler = e107::getPlugin();
		$handler->parse_plugin_php(self::FOLDER);
		$read = array($handler->plug_vars['@attributes'], e107::getPlug()->clearCache()->load(self::FOLDER)->getMeta()['@attributes']);

		self::assertSame(array(self::FOLDER, self::FOLDER), array_column($read, 'name'));
		self::assertSame(array('true', 'true'), array_column($read, 'installRequired'));
	}

	public function testAnUpdateDoesNotMarkItAsInstalled()
	{
		$this->haveBroken('plugin.php');

		e107::getPlugin()->update_plugins_table('update');

		self::assertSame('0', (string) e107::getDb()->retrieve('plugin', 'plugin_installflag', "plugin_path='".self::FOLDER."'"));
		self::assertArrayNotHasKey(self::FOLDER, (array) e107::getConfig()->getPref('plug_installed'));
	}

	/**
	 * @return array[] what is asked of the old plugin handler, and whether the plugin is installed before and after
	 */
	public function refusals()
	{
		return array(
			'an install'    => array('install', '0'),
			'an uninstall'  => array('uninstall', '1'),
		);
	}

	/**
	 * @dataProvider refusals
	 * @param string $asked
	 * @param string $installed
	 */
	public function testNothingIsDoneWithAHalfReadPlugin($asked, $installed)
	{
		$this->haveRow($installed);
		$this->haveBroken('plugin.php');
		e107::getPlug()->clearCache();
		e107::getMessage()->reset(false, 'default', false);

		self::assertFalse(e107::getPlugin()->$asked(self::FOLDER));
		self::assertStringContainsString(self::FOLDER.'/plugin.php', implode(e107::getMessage()->get(E_MESSAGE_ERROR, 'default', true)));
		self::assertSame($installed, (string) e107::getDb()->retrieve('plugin', 'plugin_installflag', "plugin_path='".self::FOLDER."'"));
	}

	public function testAListWithoutItsFileIsEmpty()
	{
		$this->haveBroken('e_list.php');

		$listed = $this->marksFromBootedCli($this->installed()."require_once(e_PLUGIN.'list_new/list_class.php'); \$list = new listclass(); "
			."\$list->settings['section'] = '".self::FOLDER."'; echo '@@'.json_encode(\$list->load_elist()).'@@'; ", 1);

		self::assertSame(array('{"records":""}'), $listed);
	}

	public function testTheOtherFeedsAreStillKnown()
	{
		$this->haveBroken('e_rss.php');
		require_once(e_PLUGIN.'rss_menu/rss_addons.php');
		$known = rss_addons::legacyKeys();
		$restore = $this->withCorePrefs(array('e_rss_list' => array(self::FOLDER => self::FOLDER) + (array) e107::getPref('e_rss_list')));

		try
		{
			self::assertNotSame(array(), $known);
			self::assertSame($known, rss_addons::legacyKeys());
		}
		finally
		{
			$restore();
		}
	}

	public function testTheDebugLogNamesTheFileOnceThePagesMessagesArePrinted()
	{
		$this->haveBroken('e_list.php');

		list($output) = $this->runInBootedCliDefining(array('E107_DEBUG_LEVEL' => 1), $this->installed()."require_once(e_PLUGIN.'list_new/list_class.php'); \$list = new listclass(); "
			."\$list->settings['section'] = '".self::FOLDER."'; e107::getDebug()->active(true); \$list->load_elist(); echo json_encode(e107::getDebug()->getLog(), JSON_UNESCAPED_SLASHES); ");

		self::assertStringContainsString(self::FOLDER.'/e_list.php stopped at line 2', implode("\n", $output));
	}

	public function testTheServersErrorLogStillNamesTheFile()
	{
		$this->haveBroken('plugin.php');

		list($output) = $this->runInBootedCli("ini_set('log_errors', '1'); ini_set('error_log', ''); e107::getPlugin()->parse_plugin_php('".self::FOLDER."'); ");

		self::assertMatchesRegularExpression('#e107: \S*'.self::FOLDER.'/plugin\.php stopped at line 2: #', implode("\n", $output));
	}

	/**
	 * @return array[] the plugin's folder and its old shortcode file
	 */
	public function oldShortcodesWithoutAClass()
	{
		return array(
			'it ends in an error'       => array(self::FOLDER, self::FOLDER.'_no_such_function();'),
			'it has no class any more'  => array(self::MOVED, '// moved'),
		);
	}

	/**
	 * @dataProvider oldShortcodesWithoutAClass
	 * @param string $folder
	 * @param string $php
	 */
	public function testThePluginsNewShortcodesStandInForItsBrokenOldOnes($folder, $php)
	{
		$this->haveFile($folder, $folder.'_shortcodes.php', $php);
		$this->haveFile($folder, 'shortcodes/batch/'.$folder.'_shortcodes.php', 'class plugin_'.$folder.'_shortcodes extends e_shortcode { public $from = "new"; }');

		self::assertSame('new', e107::getScBatch($folder, true)->from);
	}

	public function testOldShortcodesThatWorkStillComeFirst()
	{
		$this->haveFile(self::WORKING, self::WORKING.'_shortcodes.php', 'class '.self::WORKING.'_shortcodes extends e_shortcode { public $from = "old"; }');
		$this->haveFile(self::WORKING, 'shortcodes/batch/'.self::WORKING.'_shortcodes.php', 'class plugin_'.self::WORKING.'_shortcodes extends e_shortcode { public $from = "new"; }');

		self::assertSame('old', e107::getScBatch(self::WORKING, true)->from);
	}

	/**
	 * @return string PHP that makes the site name the plugin wherever these files are looked for
	 */
	private function installed()
	{
		$seed = '';

		foreach(array('plug_installed' => '1.0', 'e_status_list' => self::FOLDER, 'e_latest_list' => self::FOLDER) as $pref => $value)
		{
			$seed .= "e107::getConfig()->setPref('".$pref.'/'.self::FOLDER."', '".$value."'); ";
		}

		return $seed;
	}

	/**
	 * @param string $installed
	 */
	private function haveRow($installed)
	{
		e107::getDb()->insert('plugin', array('plugin_name' => 'Old plugin', 'plugin_version' => '1.0', 'plugin_path' => self::FOLDER, 'plugin_installflag' => $installed, 'plugin_addons' => '', 'plugin_category' => 'misc'));
	}

	/**
	 * @param string $file in the plugin's folder
	 */
	private function haveBroken($file)
	{
		$this->haveFile(self::FOLDER, $file, self::FOLDER.'_no_such_function();');
	}

	/**
	 * @param string $folder
	 * @param string $file
	 * @param string $php
	 */
	private function haveFile($folder, $file, $php)
	{
		$this->writeAppFile('e107_plugins/'.$folder.'/'.$file, "<?php\n".$php."\n");
	}
}
