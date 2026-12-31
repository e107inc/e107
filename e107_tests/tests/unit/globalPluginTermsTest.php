<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The names of the plugins, which their pages use, are known on every page, also on a site from e107 1.x that hasn't run its updates and has no list of these language files yet.
 */
class globalPluginTermsTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\CorePrefs;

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

	public function testASiteWithoutTheListKnowsTheNewsAndItsInstalledPlugins()
	{
		$this->store(array('plug_installed' => array('forum' => '1.0')), 'lan_global_list');

		self::assertSame(array('News', 'Forum', ''), $this->names());
	}

	public function testLookingForTheListDoesNotAddOneToThePreferences()
	{
		$this->store(array(), 'lan_global_list');

		self::assertSame(array('no'), $this->marksFromBootedCli("echo '@@'.(array_key_exists('lan_global_list', \$GLOBALS['pref']) ? 'yes' : 'no').'@@'; ", 1));
	}

	public function testTheListDecidesWhereThereIsOne()
	{
		$this->store(array('plug_installed' => array('forum' => '1.0'), 'lan_global_list' => array('poll' => 'poll')));

		self::assertSame(array('', '', 'Poll'), $this->names());
	}

	/**
	 * @param array $prefs
	 * @param string $without a preference to remove
	 */
	private function store(array $prefs, $without = '')
	{
		$config = e107::getConfig();

		foreach($prefs as $name => $value)
		{
			$config->set($name, $value);
		}

		if($without !== '')
		{
			$config->remove($without);
		}

		$config->save(false, true, false);
	}

	/**
	 * @return string[] what a page that has just started calls the news, the forum and the polls
	 */
	private function names()
	{
		return $this->marksFromBootedCli("foreach(array('NEWS', 'FORUM', 'POLL') as \$plugin) { echo '@@'.defset('LAN_PLUGIN_'.\$plugin.'_NAME', '').'@@ '; } ", 3);
	}
}
