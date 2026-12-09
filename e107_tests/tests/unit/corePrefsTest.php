<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * {@see \Test\CorePrefs}, whose overrides and kept rows every test that borrows a preference relies on to leave the next test the site it found.
 */
class corePrefsTest extends \Codeception\Test\Unit
{
	use \Test\CorePrefs;

	/**
	 * An override that a save stored while it was set is taken out of storage as well as memory when it is put back.
	 */
	public function testAPreferenceOverrideThatASaveStoredIsPutBackInStorage()
	{
		$config = e107::getConfig();
		$restore = $this->withCorePrefs(array(__CLASS__ => 1));

		try
		{
			$config->saveWithoutLog(false, true, false);

			self::assertSame(1, self::storedPref('SitePrefs', __CLASS__), 'the save has to have stored the override for the test to say anything');
		}
		finally
		{
			$restore();
		}

		self::assertNull($config->get(__CLASS__));
		self::assertNull(self::storedPref('SitePrefs', __CLASS__), 'the override a save stored was left in storage');
	}

	/**
	 * An override on another configuration's row, such as a plugin's, is taken out of storage too when a save stored it.
	 */
	public function testAnOverrideOnAnotherRowThatASaveStoredIsPutBackInStorage()
	{
		$this->withScratchRow(function (e_pref $config)
		{
			$config->set('found', 1)->saveWithoutLog(false, true, false);
			$restore = $this->withConfigPrefs($config, array('found' => 2));
			$config->saveWithoutLog(false, true, false);
			$restore();

			self::assertSame(1, self::storedPref(__CLASS__, 'found'));
		});
	}

	/**
	 * A row there was none of is taken out of the memory of the configuration that caches it too when it is removed again.
	 */
	public function testARowRemovedAgainIsTakenOutOfMemoryToo()
	{
		$this->withScratchRow(function (e_pref $config)
		{
			$restoreAbsent = $this->keepStoredPrefs(__CLASS__, $config);
			$config->set('kept', 1)->saveWithoutLog(false, true, false);

			self::assertNotNull(self::storedPrefsValue(__CLASS__), 'the save has to have stored the row for the test to say anything');

			$restoreAbsent();

			self::assertNull(self::storedPrefsValue(__CLASS__));
			self::assertNull($config->get('kept'));
		});
	}

	/**
	 * A preference override nothing saved is put back in memory alone, so its restore stores nothing else the process has set.
	 */
	public function testAPreferenceOverrideNothingSavedLeavesStorageAlone()
	{
		$config = e107::getConfig();
		$before = self::storedPrefsValue('SitePrefs');
		$config->set(__CLASS__, 1);

		try
		{
			$restore = $this->withCorePrefs(array('post_html' => e_UC_NOBODY));
			$restore();

			self::assertSame($before, self::storedPrefsValue('SitePrefs'));
		}
		finally
		{
			$config->remove(__CLASS__);
		}
	}

	/**
	 * Runs $run with a configuration of a row of its own, which is gone again afterwards.
	 *
	 * @param callable $run given the {@see \e_pref}
	 * @return void
	 */
	private function withScratchRow($run)
	{
		$config = new e_pref(__CLASS__, __CLASS__);
		$restoreRow = $this->keepStoredPrefs(__CLASS__, $config);

		try
		{
			$run($config);
		}
		finally
		{
			$restoreRow();
		}
	}
}
