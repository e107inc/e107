<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * The settings update stores "Database" for the sessions only once their table is ready, because nobody can sign in without it.
 */
class update_routinesSessionSaveMethodTest extends \Codeception\Test\Unit
{
	use \Test\CorePrefs;

	const SETTING = 'session_save_method';

	/** @var callable */
	private $restorePrefs;

	protected function _before()
	{
		require_once(e_ADMIN.'update_routines.php');
		$this->restorePrefs = $this->keepStoredCorePrefs();
		$GLOBALS['e107info'] = array('e107_version' => e_VERSION);

		$config = e107::getConfig('core', true, true);
		$config->setPref(array_diff_key(get_default_prefs(), $config->getPref()))->removePref(self::SETTING)->save(false, true, false);
		e107::getDb()->gen('RENAME TABLE `#session` TO `#session_aside`');
	}

	protected function _after()
	{
		e107::getDb()->gen('DROP TABLE IF EXISTS `#session`');
		e107::getDb()->gen('RENAME TABLE `#session_aside` TO `#session`');
		call_user_func($this->restorePrefs);
		e107::getConfig('core', true, true);
	}

	/**
	 * @dataProvider tablesNotReady
	 * @param string $table SQL for the table the site has, none when empty
	 */
	public function testTheMethodIsStoredOnceItsTableIsReady($table)
	{
		if($table !== '')
		{
			e107::getDb()->gen($table);
		}

		$this->assertTrue(update_core_prefs(), 'Nothing is offered while the table is not ready.');
		update_core_prefs('do');
		$this->assertArrayNotHasKey(self::SETTING, $this->stored());

		e107::getDb()->gen('DROP TABLE IF EXISTS `#session`');
		e107::getDb()->gen('CREATE TABLE `#session` LIKE `#session_aside`');

		$this->assertFalse(update_core_prefs(), 'update_needed() reports by returning false');
		update_core_prefs('do');
		$stored = $this->stored();
		$this->assertSame('db', $stored[self::SETTING]);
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

	public function testAMissingSettingIsStillAddedWithoutTheTable()
	{
		e107::getConfig()->removePref('timezone')->save(false, true, false);

		$this->assertFalse(update_core_prefs(), 'update_needed() reports by returning false');
		update_core_prefs('do');

		$this->assertArrayHasKey('timezone', $this->stored());
	}

	/**
	 * @return array the site's core preferences
	 */
	private function stored()
	{
		return e107::getConfig('core', true, true)->getPref();
	}
}
