<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A plugin described by a plugin.php takes its settings along when it's uninstalled, and leaves everybody else's.
 */
class pluginPhpUninstallTest extends \Codeception\Test\Unit
{
	use \Test\CorePrefs;

	const OWN = 'plugin_php_uninstall_test';

	const SHARED = 'plugin_php_uninstall_shared';

	const OTHERS = 'plugin_php_uninstall_others';

	/**
	 * @var string a new one for each test, because {@see e_plugin} remembers the row of a folder it has seen
	 */
	private $folder;

	/** @var callable */
	private $restorePrefs;

	protected function _before()
	{
		$this->restorePrefs = $this->keepStoredCorePrefs();
		$this->folder = uniqid('aaa_plugin_php_uninstall_');
		$this->getModule('\Helper\Unit')->writeAppFile($this->declarationFile(), "<?php\n\$eplug_name = 'Fixture'; \$eplug_version = '1.0'; \$eplug_folder = '".$this->folder."'; \$eplug_prefs = array('".self::OWN."' => 'a'); \$eplug_array_pref = array('".self::SHARED."' => '".$this->folder."');\n");

		e107::getConfig()->setPref(self::SHARED, 'another')->setPref(self::OTHERS, 'kept')->save(false, true, false);
		e107::getPlug()->clearCache();
		e107::getPlugin()->install($this->folder);
	}

	protected function _after()
	{
		$this->getModule('\Helper\Unit')->deleteAppFile($this->declarationFile());
		e107::getDb()->delete('plugin', "plugin_path='".$this->folder."'");
		e107::getPlug()->clearCache();
		call_user_func($this->restorePrefs);
	}

	public function testUninstallingRemovesThePluginsSettings()
	{
		$before = $this->stored();
		self::assertSame(array('a', 'another,'.$this->folder), array($before[self::OWN], $before[self::SHARED]));
		self::assertArrayHasKey($this->folder, $before['plug_installed']);

		e107::getPlugin()->uninstall($this->folder);

		$after = $this->stored();
		self::assertArrayNotHasKey(self::OWN, $after);
		self::assertSame(array('another', 'kept'), array($after[self::SHARED], $after[self::OTHERS]));
		self::assertArrayNotHasKey($this->folder, $after['plug_installed']);
		self::assertSame(array(), array_diff(array_keys($before), array_keys($after), array(self::OWN)));
	}

	public function testASettingNamedByAValueIsRemovedToo()
	{
		e107::getPlugin()->manage_prefs('remove', array(self::OWN));

		$after = $this->stored();
		self::assertArrayNotHasKey(self::OWN, $after);
		self::assertSame('kept', $after[self::OTHERS]);
	}

	public function testASettingWithASlashInItsNameIsRemovedAndAnUnsavedChangeIsKept()
	{
		e107::getConfig()->add(self::OWN.'/slash', 'a')->save(false, true, false);
		self::assertArrayHasKey(self::OWN.'/slash', $this->stored());

		$GLOBALS['pref'] = e107::getPref();
		$GLOBALS['pref'][self::OTHERS] = 'changed';
		e107::getPlugin()->manage_prefs('remove', array(self::OWN.'/slash' => 'a', self::OWN => 'a'));

		$after = $this->stored();
		self::assertArrayNotHasKey(self::OWN.'/slash', $after);
		self::assertArrayNotHasKey(self::OWN, $after);
		self::assertSame('changed', $after[self::OTHERS]);
	}

	public function testUninstallingRemovesThePluginsAddressesWithoutSettingsOfItsOwn()
	{
		$this->getModule('\Helper\Unit')->writeAppFile($this->declarationFile(), "<?php\n\$eplug_name = 'Fixture'; \$eplug_version = '1.0'; \$eplug_folder = '".$this->folder."';\n");
		$this->getModule('\Helper\Unit')->writeAppFile($this->addressFile(), "<?php\nclass plugin_".$this->folder."_url extends eUrlConfig { public function config() { return array('config' => array(), 'rules' => array()); } }\n");

		try
		{
			e107::getPlugin()->rebuildUrlConfig();
			self::assertTrue(e107::isInstalled($this->folder));
			self::assertArrayHasKey($this->folder, e107::getPref('url_config'));

			e107::getPlugin()->uninstall($this->folder);

			$after = $this->stored();
			self::assertArrayNotHasKey($this->folder, $after['url_config']);
			self::assertNotContains($this->folder, $after['url_modules']['plugin']);
		}
		finally
		{
			$this->getModule('\Helper\Unit')->deleteAppFile($this->addressFile());
		}
	}

	public function testUninstallingAPluginWithAPluginXmlRemovesItsAddressesToo()
	{
		e107::getPlugin()->uninstall($this->folder);
		$this->getModule('\Helper\Unit')->writeAppFile($this->xmlFile(), '<?xml version="1.0" encoding="utf-8"?>'."\n".'<e107Plugin name="Fixture" version="1.0" date="2026-12-30" compatibility="2.0" installRequired="true"><author name="e107 Inc." url="https://e107.org" /><description>Fixture</description><category>misc</category></e107Plugin>'."\n");
		$this->getModule('\Helper\Unit')->writeAppFile($this->addressFile(), "<?php\nclass plugin_".$this->folder."_url extends eUrlConfig { public function config() { return array('config' => array(), 'rules' => array()); } }\n");

		try
		{
			e107::getPlug()->clearCache();
			e107::getPlugin()->install($this->folder);
			self::assertTrue(e107::isInstalled($this->folder));
			self::assertArrayHasKey($this->folder, e107::getPref('url_config'));

			e107::getPlugin()->uninstall($this->folder);

			$after = $this->stored();
			self::assertArrayNotHasKey($this->folder, $after['url_config']);
			self::assertNotContains($this->folder, $after['url_modules']['plugin']);
		}
		finally
		{
			$this->getModule('\Helper\Unit')->deleteAppFile($this->addressFile());
			$this->getModule('\Helper\Unit')->deleteAppFile($this->xmlFile());
		}
	}

	/**
	 * @return array the site's core preferences
	 */
	private function stored()
	{
		return e107::getConfig()->clearPrefCache()->load('core', true)->getPref();
	}

	/**
	 * @return string
	 */
	private function xmlFile()
	{
		return 'e107_plugins/'.$this->folder.'/plugin.xml';
	}

	/**
	 * @return string
	 */
	private function addressFile()
	{
		return 'e107_plugins/'.$this->folder.'/url/url.php';
	}

	/**
	 * @return string
	 */
	private function declarationFile()
	{
		return 'e107_plugins/'.$this->folder.'/plugin.php';
	}
}
