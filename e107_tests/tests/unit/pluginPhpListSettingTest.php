<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A plugin described by a plugin.php may have a list among its settings, and add to a setting that holds one.
 */
class pluginPhpListSettingTest extends \Codeception\Test\Unit
{
	use \Test\CorePrefs;

	const OWN = 'plugin_php_list_test';

	const SHARED = 'plugin_php_list_shared';

	/**
	 * @var string a new one for each test, because {@see e_plugin} remembers the row of a folder it has seen
	 */
	private $folder;

	/** @var callable */
	private $restorePrefs;

	protected function _before()
	{
		$this->restorePrefs = $this->keepStoredCorePrefs();
		$this->folder = uniqid('aaa_plugin_php_list_');
	}

	protected function _after()
	{
		$this->getModule('\Helper\Unit')->deleteAppFile($this->declarationFile());
		e107::getDb()->delete('plugin', "plugin_path='".$this->folder."'");
		e107::getPlug()->clearCache();
		call_user_func($this->restorePrefs);
	}

	/**
	 * @dataProvider settings
	 * @param string $declared
	 * @param mixed $stored
	 */
	public function testASettingIsStoredAsThePluginDeclaresIt($declared, $stored)
	{
		$this->install("\$eplug_prefs = array('".self::OWN."' => ".$declared.");");

		$after = $this->stored();
		self::assertSame($stored, $after[self::OWN]);
		self::assertArrayHasKey($this->folder, $after['plug_installed']);
	}

	/**
	 * @return array
	 */
	public static function settings()
	{
		return array(
			'a list'                     => array("array('a', 'b')", array('a', 'b')),
			'an empty list'              => array('array()', array()),
			'a list with names'          => array("array('one' => array('a'), 'two' => 2)", array('one' => array('a'), 'two' => 2)),
			'a text'                     => array("'a'", 'a'),
			'a number'                   => array('5', 5),
			'the name of a user class'   => array("'e_UC_MEMBER'", 253),
		);
	}

	public function testThePluginIsAddedToASharedListAndTakenOutAgain()
	{
		$others = array('another' => 'same', 'third' => 'same', 7 => 'seven', 'on' => true, 'off' => 0);
		e107::getConfig()->setPref(self::SHARED, $others)->save(false, true, false);
		$this->install("\$eplug_array_pref = array('".self::SHARED."' => '".$this->folder."');");

		$after = $this->stored();
		self::assertSame($others + array(8 => $this->folder), $after[self::SHARED]);

		e107::getPlugin()->manage_plugin_prefs('remove', self::SHARED, $this->folder, $this->folder);

		$after = $this->stored();
		self::assertSame($others, $after[self::SHARED]);
	}

	/**
	 * @param string $declarations
	 * @return void
	 */
	private function install($declarations)
	{
		$this->getModule('\Helper\Unit')->writeAppFile($this->declarationFile(), "<?php\n\$eplug_name = 'Fixture'; \$eplug_version = '1.0'; \$eplug_folder = '".$this->folder."'; ".$declarations."\n");
		e107::getPlug()->clearCache();
		e107::getPlugin()->install($this->folder);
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
	private function declarationFile()
	{
		return 'e107_plugins/'.$this->folder.'/plugin.php';
	}
}
