<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The update that e107_admin/plugin.php runs for an installed plugin described by a plugin.php, without a plugin.xml.
 */
class pluginPhpUpdateTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;

	const TABLE = 'plugin_php_update_test';

	const PREFERENCE = 'plugin_php_update_test';

	/**
	 * @var string a new one for each test, because {@see e_plugin} remembers the row of a folder it has seen
	 */
	private $folder;

	protected function _before()
	{
		$this->folder = uniqid('aaa_plugin_php_update_');
		$this->getModule('\Helper\Unit')->writeAppFile($this->declarationFile(), $this->declaration('1.0', '$eplug_tables = array("CREATE TABLE ".MPREFIX."'.self::TABLE.' (id int(10) unsigned NOT NULL) ENGINE=InnoDB;");'));

		e107::getPlug()->clearCache();
		e107::getPlugin()->install($this->folder);
	}

	protected function _after()
	{
		e107::getConfig('notify')->removePref('plugins/'.$this->folder)->save(false, true, false);
		e107::getConfig()->removePref('plug_installed/'.$this->folder)->removePref(self::PREFERENCE)->save(false, true, false);
		$this->getModule('\Helper\Unit')->deleteAppFile($this->declarationFile());

		e107::getDb()->gen('DROP TABLE IF EXISTS `'.MPREFIX.self::TABLE.'`');
		e107::getDb()->delete('plugin', "plugin_path='".$this->folder."'");
		e107::getPlug()->clearCache();
	}

	public function testTheUpdateRunsAndTheSiteHasTheNewVersion()
	{
		e107::getConfig()->setPref(self::PREFERENCE, 'old')->save(false, true, false);
		self::assertSame('1.0', $this->storedVersion());
		$others = $this->otherVersions();

		$stored = $this->updateTo('2.0 beta', '$upgrade_alter_tables = array("ALTER TABLE ".MPREFIX."'.self::TABLE.' ADD added int(10) unsigned NOT NULL;"); $upgrade_add_prefs = array("'.self::PREFERENCE.'" => "new");');

		self::assertSame(array('id', 'added'), $this->columns());
		self::assertSame('new', $stored[self::PREFERENCE]);
		self::assertSame(array('2.0ba', '2.0ba'), array($this->storedVersion(), $stored['plug_installed'][$this->folder]));
		self::assertSame($others, $this->otherVersions());
	}

	public function testAPluginCanChooseItsStepsByTheInstalledVersion()
	{
		$this->updateTo('2.0', 'if (!empty($plug["plugin_installflag"]) && $plug["plugin_version"] === "1.0") $upgrade_alter_tables = array("ALTER TABLE ".MPREFIX."'.self::TABLE.' ADD since_1_0 int(10) unsigned NOT NULL;");');

		self::assertSame(array('id', 'since_1_0'), $this->columns());
	}

	public function testAPluginThatHasBeenUninstalledStaysUninstalled()
	{
		e107::getPlugin()->uninstall($this->folder);

		$stored = $this->updateTo('2.0', '');

		self::assertArrayNotHasKey($this->folder, $stored['plug_installed']);
	}

	public function testAPluginThatNoLongerNotifiesIsUpdated()
	{
		e107::getConfig('notify')->setPref('plugins/'.$this->folder, 1)->save(false, true, false);

		$this->updateTo('2.0', '');

		self::assertSame('2.0', $this->storedVersion());
		self::assertArrayNotHasKey($this->folder, (array) e107::getConfig('notify')->clearPrefCache()->load('notify', true)->getPref('plugins'));
	}

	/**
	 * @param string $version
	 * @param string $steps further statements of the new plugin.php
	 * @return array the site's core preferences after the update
	 */
	private function updateTo($version, $steps)
	{
		$this->getModule('\Helper\Unit')->writeAppFile($this->declarationFile(), $this->declaration($version, $steps));
		e107::getPlug()->clearCache();

		$this->openAdminPage('e107_admin/plugin.php', http_build_query(array('mode' => 'installed', 'action' => 'upgrade', 'path' => $this->folder, 'e-token' => 'e107tests')));

		return e107::getConfig()->clearPrefCache()->load('core', true)->getPref();
	}

	/**
	 * @param string $version
	 * @param string $more further statements of the plugin.php
	 * @return string
	 */
	private function declaration($version, $more)
	{
		return "<?php\n\$eplug_name = 'Fixture'; \$eplug_version = '".$version."'; \$eplug_folder = '".$this->folder."'; \$eplug_status = true;\n".$more."\n";
	}

	/**
	 * @return string
	 */
	private function declarationFile()
	{
		return 'e107_plugins/'.$this->folder.'/plugin.php';
	}

	/**
	 * @return string[]
	 */
	private function columns()
	{
		return array_column(e107::getDb()->retrieve('SHOW COLUMNS FROM `'.MPREFIX.self::TABLE.'`', true), 'Field');
	}

	/**
	 * @return string the version the site has for the plugin
	 */
	private function storedVersion()
	{
		return (string) e107::getDb()->retrieve('plugin', 'plugin_version', "plugin_path='".$this->folder."'");
	}

	/**
	 * @return string[][] the version the site has for each other plugin
	 */
	private function otherVersions()
	{
		return e107::getDb()->retrieve('plugin', 'plugin_path, plugin_version', "plugin_path != '".$this->folder."' ORDER BY plugin_path", true);
	}
}
