<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The Preferences page offers, and stores, only a session save method that the site can use, because nobody can sign in with any other.
 */
class prefsSessionSaveMethodTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\CorePrefs;

	const SETTING = 'session_save_method';

	/** @var callable */
	private $restorePrefs;

	/** @var bool */
	private $tableAside = false;

	protected function _before()
	{
		$this->restorePrefs = $this->keepStoredCorePrefs();
		e107::getConfig()->removePref(self::SETTING)->save(false, true, false);
	}

	protected function _after()
	{
		if($this->tableAside)
		{
			e107::getDb()->gen('DROP TABLE IF EXISTS `#session`');
			e107::getDb()->gen('RENAME TABLE `#session_aside` TO `#session`');
		}

		if(is_dir(sys_get_temp_dir().'/0'))
		{
			rmdir(sys_get_temp_dir().'/0');
		}

		call_user_func($this->restorePrefs);
	}

	public function testDatabaseAndFilesAreOfferedWhereBothCanBeUsed()
	{
		$page = $this->openAdminPage('e107_admin/prefs.php', '');

		self::assertContains('db', $this->offered($page));
		self::assertContains('files', $this->offered($page));
		self::assertStringNotContainsString('can be chosen once', $page);
		self::assertSame('db', $this->storedAfterChoosing('db'));
	}

	/**
	 * @dataProvider tablesNotReady
	 * @param string $table SQL for the table the site has, none when empty
	 */
	public function testDatabaseIsNeitherOfferedNorStoredUntilItsTableIsReady($table)
	{
		e107::getDb()->gen('RENAME TABLE `#session` TO `#session_aside`');
		$this->tableAside = true;

		if($table !== '')
		{
			e107::getDb()->gen($table);
		}

		$page = $this->openAdminPage('e107_admin/prefs.php', '');

		self::assertNotContains('db', $this->offered($page));
		self::assertContains('files', $this->offered($page));
		self::assertStringContainsString('"Database" can be chosen once the core database structure update has been run.', $page);
		self::assertNull($this->storedAfterChoosing('db'));
	}

	/**
	 * @return array
	 */
	public function tablesNotReady()
	{
		return array(
			'no table'           => array(''),
			'the table from 1.x' => array("CREATE TABLE `#session` (session_id varchar(32) NOT NULL default '', session_expire int(10) unsigned NOT NULL default '0', session_datestamp int(10) unsigned NOT NULL default '0', session_ip varchar(200) NOT NULL default '', session_data text NOT NULL)"),
			'a table from 1.x that got the new columns and kept its short key' => array("CREATE TABLE `#session` (session_id varchar(32) NOT NULL default '', session_expires int(10) unsigned NOT NULL default '0', session_user int(10) unsigned default NULL, session_data longtext NOT NULL)"),
		);
	}

	/**
	 * @dataProvider savePathsWithoutAFolder
	 * @param string $path
	 * @param string $seed PHP run before the page is loaded
	 */
	public function testFilesAreNeitherOfferedNorStoredWithoutAFolderForThem($path, $seed = '')
	{
		e107::getConfig()->set(self::SETTING, 'db')->save(false, true, false);
		$seed = $this->seedSavePath($path).$seed;

		$page = $this->openAdminPage('e107_admin/prefs.php', '', '0', $seed);

		self::assertSame(array('db'), $this->offered($page));
		self::assertStringContainsString('"Files" can\'t be chosen', $page);
		self::assertSame('db', $this->storedAfterChoosing('files', $seed));
	}

	/**
	 * @return array
	 */
	public function savePathsWithoutAFolder()
	{
		return array(
			'an address'                  => array('tcp://127.0.0.1:6379'),
			'an address without a scheme' => array('127.0.0.1:11211'),
			'a folder that is missing'    => array('/no/such/folder'),
			'a folder without the subfolders its depth asks for' => array('1;'.APP_PATH),
			'the temporary folder, which open_basedir leaves out' => array('', "ini_set('open_basedir', '".APP_PATH."'); "),
		);
	}

	/**
	 * @dataProvider savePathsWithAFolder
	 * @param string $path
	 * @param string $seed PHP run before the page is loaded
	 */
	public function testFilesAreOfferedAndStoredWithAFolderForThem($path, $seed = '')
	{
		e107::getConfig()->set(self::SETTING, 'db')->save(false, true, false);
		$seed = $this->seedSavePath($path).$seed;

		self::assertContains('files', $this->offered($this->openAdminPage('e107_admin/prefs.php', '', '0', $seed)));
		self::assertSame('files', $this->storedAfterChoosing('files', $seed));
	}

	/**
	 * @return array
	 */
	public function savePathsWithAFolder()
	{
		return array(
			'the temporary folder'             => array(''),
			'a folder with a depth before it'  => array('0;'.sys_get_temp_dir()),
			'a folder that open_basedir hides' => array(sys_get_temp_dir(), "ini_set('open_basedir', '".APP_PATH."'); "),
			'a folder with its subfolders'     => array('1;'.sys_get_temp_dir(), "is_dir(sys_get_temp_dir().'/0') || mkdir(sys_get_temp_dir().'/0'); "),
		);
	}

	/**
	 * @param string $path
	 * @return string PHP that has the page find $path as PHP's save path
	 */
	private function seedSavePath($path)
	{
		return "session_write_close(); session_save_path('".$path."'); ";
	}

	/**
	 * @param string $page
	 * @return string[] the values in the page's select
	 */
	private function offered($page)
	{
		self::assertSame(1, preg_match("#<select[^>]*name='session_save_method'[^>]*>(.*?)</select>#s", $page, $select), 'The page has no select for the save method.');
		preg_match_all("#<option value='([^']*)'#", $select[1], $options);

		return $options[1];
	}

	/**
	 * @param string $method
	 * @param string $seed PHP run before the page is loaded
	 * @return string|null
	 */
	private function storedAfterChoosing($method, $seed = '')
	{
		$this->openAdminPage('e107_admin/prefs.php', '', '0', $seed."\$_POST = array('updateprefs' => 'update', 'membersonly_exceptions' => '', 'sitetag' => 'The page was saved', '".self::SETTING."' => '".$method."', 'e-token' => defset('e_TOKEN')); ");

		$stored = e107::getConfig('core', true, true)->clearPrefCache()->load('core', true)->getPref();
		self::assertSame('The page was saved', $stored['sitetag']);

		return isset($stored[self::SETTING]) ? $stored[self::SETTING] : null;
	}
}
