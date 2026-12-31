<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * An update is offered for an installed plugin when its files have another version whose number isn't lower.
 */
class pluginVersionOfferTest extends \Codeception\Test\Unit
{
	/** @var string a folder no other case has used, since e_plugin remembers every folder it has seen */
	private $folder;

	/** @var int */
	private static $cases = 0;

	protected function _before()
	{
		$this->folder = 'aa_version_test_'.(++self::$cases);
	}

	protected function _after()
	{
		e107::getPlugin()->install_plugin_xml($this->folder, 'uninstall');
		$this->getModule('\Helper\Unit')->deleteAppFile('e107_plugins/'.$this->folder.'/plugin.xml');
		$this->getModule('\Helper\Unit')->deleteAppFile('e107_plugins/'.$this->folder.'/plugin.php');
		e107::getPlug()->clearCache();

		$installed = e107::getConfig()->get('plug_installed');
		unset($installed[$this->folder]);
		e107::getConfig()->setPref('plug_installed', $installed)->save(false, true, false);
	}

	/**
	 * @dataProvider updates
	 * @param string $installed
	 * @param string $uploaded
	 * @param bool $offered
	 */
	public function testAnUpdateIsOfferedOnlyWhenTheFilesBringOne($installed, $uploaded, $offered)
	{
		$this->upload($installed);
		e107::getPlugin()->install_plugin_xml($this->folder, 'install');

		self::assertSame(array(false, false), $this->offers(), 'right after installing '.$installed);
		$this->assertTheInstalledVersionIsTheFilesVersion();

		$this->upload($uploaded);

		self::assertSame(array($offered, $offered), $this->offers(), $uploaded.' over '.$installed);

		e107::getPlugin()->install_plugin_xml($this->folder, 'upgrade');

		self::assertSame(array(false, false), $this->offers(), 'right after updating to '.$uploaded);
		$this->assertTheInstalledVersionIsTheFilesVersion();
	}

	/**
	 * @return array
	 */
	public function updates()
	{
		return array(
			'numbers'               => array('1.0', '1.1', true),
			'one to ten'            => array('1.1', '1.10', true),
			'a point and a word'    => array('1.0', '1.0.beta', true),
			'the same again'        => array('1.0-beta', '1.0-beta', false),
			'from beta to beta'     => array('1.0-beta1', '1.0-beta2', true),
			'from beta to final'    => array('1.0-beta', '1.0', true),
			'a beta over its final' => array('1.0', '1.0-beta', true),
			'a letter in front'     => array('v1.0', 'v1.1', true),
			'the letter goes'       => array('v1.0', '1.1', true),
			'the letter comes'      => array('1.0', 'v1.1', true),
			'a letter at the end'   => array('1.0a', '1.0b', true),
			'a letter further on'   => array('1.0c', '1.0d', true),
			'a first letter'        => array('1.0', '1.0a', true),
			'a word'                => array('1.0-fix1', '1.0-fix2', true),
			'an older number'       => array('1.1', '1.0', false),
			'an older beta'         => array('1.1', '1.0-beta', false),
			'a point in front'      => array('.5', '.6', true),
			'eleven characters'     => array('2.0.0-beta1', '2.0.0-beta2', true),
			'a date and a number'   => array('2026.12.30.1', '2026.12.30.2', true),
		);
	}

	public function testALongVersionStaysWholeWhenThePluginTableIsRenewed()
	{
		$this->upload('2.0.0-beta1');
		e107::getPlugin()->install_plugin_xml($this->folder, 'install');

		e107::getPlugin()->update_plugins_table('update');

		self::assertSame(array(false, false), $this->offers());
	}

	/**
	 * @dataProvider storedVersions
	 * @param string $stored
	 */
	public function testAPluginWithoutAPluginXmlIsNotOfferedTheVersionItHas($stored)
	{
		$this->getModule('\Helper\Unit')->writeAppFile('e107_plugins/'.$this->folder.'/plugin.php', '<?php
$eplug_name = "Version test";
$eplug_version = "1.0 beta";
$eplug_folder = "'.$this->folder.'";
$eplug_conffile = "admin.php";
');
		e107::getPlug()->clearCache();
		e107::getDb()->update('plugin', "plugin_installflag = 1, plugin_version = '".$stored."' WHERE plugin_path = '".$this->folder."'");

		$list = (array) e107::getPlug()->clearCache()->getUpgradableList();

		self::assertArrayHasKey($this->folder, e107::getPlug()->getInstalled());
		self::assertArrayNotHasKey($this->folder, $list);
		$this->assertTheInstalledVersionIsTheFilesVersion();
	}

	/**
	 * @return array
	 */
	public function storedVersions()
	{
		return array(
			'as e107 reads it'       => array('1.0ba'),
			'as its author wrote it' => array('1.0 beta'),
		);
	}

	/**
	 * The Plugin Manager's list has an update button for every plugin where the two differ.
	 */
	private function assertTheInstalledVersionIsTheFilesVersion()
	{
		$plugin = e107::getPlug()->clearCache();
		$installed = $plugin->getInstalled();

		self::assertSame($plugin->load($this->folder)->getVersion(), $installed[$this->folder]);
	}

	/**
	 * @param string $version
	 */
	private function upload($version)
	{
		$this->getModule('\Helper\Unit')->writeAppFile('e107_plugins/'.$this->folder.'/plugin.xml', '<?xml version="1.0" encoding="utf-8"?>
<e107Plugin name="Version test" version="'.$version.'" date="2026-12-30" compatibility="2.0" installRequired="true">
<author name="e107" url="https://e107.org" />
<summary>x</summary>
<description>x</description>
<category>misc</category>
</e107Plugin>
');
		e107::getPlug()->clearCache();
	}

	/**
	 * @return bool[] whether the Plugin Manager and the admin area's update notice offer an update
	 */
	private function offers()
	{
		$list = (array) e107::getPlug()->clearCache()->getUpgradableList();
		$notice = (array) e107::getPlugin()->updateRequired();

		return array(isset($list[$this->folder]), isset($notice[$this->folder]));
	}
}
