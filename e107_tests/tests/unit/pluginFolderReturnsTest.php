<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * An installed plugin whose files are missing while somebody opens the Plugin Manager, as during an upload, stays installed.
 */
class pluginFolderReturnsTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\CorePrefs;

	const FOLDER = 'aaa_plugin_folder_returns_test';

	const OTHER = 'aab_plugin_folder_returns_test';

	/** @var callable */
	private $restorePrefs;

	protected function _before()
	{
		$this->restorePrefs = $this->keepStoredCorePrefs();
		$this->haveFiles(self::FOLDER);
		e107::getPlug()->clearCache();
		$this->openPluginManager("e107::getPlugin()->install('".self::FOLDER."'); ");
		self::assertSame(array('1', '1.0'), $this->row(self::FOLDER));
	}

	protected function _after()
	{
		foreach(array(self::FOLDER, self::OTHER) as $folder)
		{
			$this->loseFiles($folder);
			e107::getDb()->delete('plugin', "plugin_path='".$folder."'");
		}

		call_user_func($this->restorePrefs);
		e107::getPlug()->clearCache();
	}

	public function testThePluginStaysInstalledWithTheVersionItHas()
	{
		$this->loseFiles(self::FOLDER);
		$this->openPluginManager();
		self::assertSame(array('2', '1.0'), $this->row(self::FOLDER));

		$this->haveFiles(self::FOLDER, '2.0');
		$this->openPluginManager();

		self::assertSame(array('1', '1.0'), $this->row(self::FOLDER));
		$stored = $this->stored();
		self::assertSame('1.0', $stored['plug_installed'][self::FOLDER]);

		$this->openPluginManager($this->installingAnother());
		$this->assertBothEventHandlersAreListed();
	}

	public function testThePluginTableUpdateKeepsItInstalledToo()
	{
		e107::getConfig('core', true, true);
		$this->loseFiles(self::FOLDER);
		e107::getPlugin()->update_plugins_table('update');
		e107::getPlugin()->save_addon_prefs('update');
		self::assertNotNull($this->row(self::FOLDER));

		$this->haveFiles(self::FOLDER, '2.0');
		e107::getPlugin()->update_plugins_table('update');
		e107::getPlug()->clearCache();
		self::assertSame(array('1', '1.0'), $this->row(self::FOLDER));
		$stored = $this->stored();
		self::assertArrayHasKey(self::FOLDER, $stored['e_event_list']);
	}

	public function testItHasToBeInstalledAgainWhenAnotherPluginWasInstalledMeanwhile()
	{
		$this->loseFiles(self::FOLDER);
		$this->openPluginManager($this->installingAnother());
		$stored = $this->stored();
		self::assertArrayNotHasKey(self::FOLDER, $stored['e_event_list']);
		self::assertNull($this->row(self::FOLDER));

		$this->haveFiles(self::FOLDER);
		$this->openPluginManager();
		self::assertSame(array('0', '1.0'), $this->row(self::FOLDER));

		$this->openPluginManager("e107::getPlugin()->install('".self::FOLDER."'); ");
		$this->assertBothEventHandlersAreListed();
	}

	public function testAPluginThatNeedsItIsNotInstalledWhileItsFilesAreMissing()
	{
		$this->loseFiles(self::FOLDER);
		$this->openPluginManager($this->installingAnother('<dependencies><plugin name="'.self::FOLDER.'" /></dependencies>'));

		self::assertSame(array('0', '1.0'), $this->row(self::OTHER));
	}

	public function testAScanThatFindsNoPluginAtAllBringsNoneBack()
	{
		$this->loseFiles(self::FOLDER);
		$this->openPluginManager();

		$plugin = e107::getPlug();
		$found = new ReflectionProperty('e_plugin', '_data');
		if(PHP_VERSION_ID < 80100)
		{
			$found->setAccessible(true);
		}
		$found->setValue($plugin, array());

		$readRows = new ReflectionMethod('e_plugin', '_initIDs');
		if(PHP_VERSION_ID < 80100)
		{
			$readRows->setAccessible(true);
		}
		$readRows->invoke($plugin);

		self::assertSame(array('2', '1.0'), $this->row(self::FOLDER));
	}

	public function testAPluginThatWasUninstalledStaysSo()
	{
		$this->openPluginManager("e107::getPlugin()->uninstall('".self::FOLDER."'); ");
		$this->loseFiles(self::FOLDER);
		$this->openPluginManager();
		self::assertNull($this->row(self::FOLDER));

		$this->haveFiles(self::FOLDER);
		$this->openPluginManager();
		self::assertSame(array('0', '1.0'), $this->row(self::FOLDER));
		$stored = $this->stored();
		self::assertArrayNotHasKey(self::FOLDER, $stored['plug_installed']);
	}

	private function assertBothEventHandlersAreListed()
	{
		$stored = $this->stored();
		self::assertArrayHasKey(self::FOLDER, $stored['e_event_list']);
		self::assertArrayHasKey(self::OTHER, $stored['e_event_list']);
	}

	/**
	 * @param string $tags more for its plugin.xml
	 * @return string PHP that installs a second plugin
	 */
	private function installingAnother($tags = '')
	{
		$this->haveFiles(self::OTHER, '1.0', $tags);

		return "e107::getPlug()->clearCache(); e107::getPlugin()->install('".self::OTHER."'); ";
	}

	/**
	 * @param string $folder
	 * @param string $version
	 * @param string $tags more for its plugin.xml
	 */
	private function haveFiles($folder, $version = '1.0', $tags = '')
	{
		$this->files()->writeAppFile('e107_plugins/'.$folder.'/plugin.xml', '<?xml version="1.0" encoding="utf-8"?>'."\n"
			.'<e107Plugin name="'.$folder.'" version="'.$version.'" date="2026-12-30" compatibility="2.0" installRequired="true">'
			.'<author name="e107 Inc." url="https://e107.org" /><description>Fixture</description><category>misc</category>'.$tags.'</e107Plugin>'."\n");
		$this->files()->writeAppFile('e107_plugins/'.$folder.'/e_event.php', "<?php\nclass ".$folder."_event { function config() { return array(); } }\n");
	}

	/**
	 * @param string $folder
	 */
	private function loseFiles($folder)
	{
		$this->files()->removeAppPath('e107_plugins/'.$folder);
	}

	/**
	 * @return \Helper\Unit
	 */
	private function files()
	{
		return $this->getModule('\Helper\Unit');
	}

	/**
	 * @param string $seed PHP to run before the page
	 */
	private function openPluginManager($seed = '')
	{
		$this->openAdminPage('e107_admin/plugin.php', '', '0', $seed);
	}

	/**
	 * @param string $folder
	 * @return string[]|null whether the site has the plugin as installed, and in which version; null without a row
	 */
	private function row($folder)
	{
		$row = e107::getDb()->retrieve('plugin', 'plugin_installflag, plugin_version', "plugin_path='".$folder."'");

		return $row ? array((string) $row['plugin_installflag'], $row['plugin_version']) : null;
	}

	/**
	 * @return array the site's core preferences
	 */
	private function stored()
	{
		return e107::getConfig('core', true, true)->clearPrefCache()->load('core', true)->getPref();
	}
}
