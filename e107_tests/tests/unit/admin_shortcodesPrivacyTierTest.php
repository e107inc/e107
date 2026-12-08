<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

/**
 * The admin area's update notices once the Dark privacy tier or their own switch turns them off: none asks e107.org, and none is shown from what an earlier check kept.
 */
class admin_shortcodesPrivacyTierTest extends \Test\Unit
{
	const REPORT = 'ADDON-NOTICE ';

	/** @var admin_shortcodes */
	private $sc;

	/** @var mixed the cache as found, restored in _after() */
	private $savedCache;

	protected function _before()
	{
		e107::coreLan('admin', true);

		require_once(e_CORE.'shortcodes/batch/admin_shortcodes.php');

		$this->sc = $this->make('admin_shortcodes');
		$this->savedCache = e107::getRegistry('core/e107/singleton/ecache');
	}

	protected function _after()
	{
		e107::setRegistry('core/e107/singleton/ecache', $this->savedCache);
		eHelper::clearSystemNotification('sc_admin_update');
	}

	/**
	 * Registers a cache that answers with $kept and counts what is read from it.
	 *
	 * @param array $kept what an earlier check kept, by tag
	 * @param int $reads
	 * @return void
	 */
	private function keep(array $kept, &$reads)
	{
		e107::setRegistry('core/e107/singleton/ecache', $this->make('ecache', array(
			'retrieve' => function ($tag) use (&$reads, $kept)
			{
				$reads++;

				return isset($kept[$tag]) ? $kept[$tag] : false;
			},
		)));
	}

	/**
	 * @return array[] the pref that turns the core update notice off, then the value that does, null for a site that stores none
	 */
	public function whatTurnsTheCoreUpdateNoticeOff()
	{
		return array(
			'the Dark tier'                   => array('privacy_tier', 'dark'),
			'its switch'                      => array('check_updates', 0),
			'a site that stored no switch'    => array('check_updates', null),
		);
	}

	/**
	 * @dataProvider whatTurnsTheCoreUpdateNoticeOff
	 * @param string $pref
	 * @param mixed $off
	 */
	public function testTheCoreUpdateNoticeThatIsOffIsNotShownAndItsKeptAnswerIsNotRead($pref, $off)
	{
		$reads = 0;
		$this->keep(array('Update_core' => e107::serialize(array('version' => '99.0.0', 'url' => 'https://e107.org/download', 'infourl' => 'https://e107.org/release-notes'), 'json')), $reads);

		$restore = $this->withCorePrefs(array('check_updates' => 1, 'privacy_tier' => null));

		try
		{
			self::assertStringContainsString('core-update-available', (string) $this->sc->sc_admin_update(), 'the control: on the default tier with the check switched on the kept answer is shown');
			self::assertArrayHasKey('sc_admin_update', eHelper::getSystemNotification());
			self::assertSame(1, $reads);

			self::putCorePref(e107::getConfig(), $pref, $off);

			self::assertNull($this->sc->sc_admin_update());
			self::assertArrayNotHasKey('sc_admin_update', (array) eHelper::getSystemNotification());
			self::assertSame(1, $reads, 'the kept answer must not be read once the check is off');
		}
		finally
		{
			$restore();
		}
	}

	/**
	 * @dataProvider whatTurnsTheCoreUpdateNoticeOff
	 * @param string $pref
	 * @param mixed $off
	 */
	public function testTheCoreUpdateShortcodeNoCoreTemplateRendersIsHeldToTheSameSwitch($pref, $off)
	{
		$reads = 0;
		$this->keep(array('releasecheck' => '99.0.0'), $reads);

		$restore = $this->withCorePrefs(array('check_updates' => 1, 'privacy_tier' => null));

		try
		{
			self::assertStringContainsString('e107 v99.0.0', (string) $this->sc->sc_admin_coreupdate('icon'), 'the control: on the default tier with the check switched on the kept answer is shown');
			self::assertSame(1, $reads);

			self::putCorePref(e107::getConfig(), $pref, $off);

			self::assertSame('', $this->sc->sc_admin_coreupdate('icon'));
			self::assertSame(1, $reads, 'the kept answer must not be read once the check is off');
		}
		finally
		{
			$restore();
		}
	}

	/**
	 * @return array[] the pref that turns the add-on update notice off, then the value that does
	 */
	public function whatTurnsTheAddonUpdateNoticeOff()
	{
		return array(
			'the Dark tier' => array('privacy_tier', 'dark'),
			'its switch'    => array('privacy_addon_update_check', 0),
		);
	}

	/**
	 * @dataProvider whatTurnsTheAddonUpdateNoticeOff
	 * @param string $pref
	 * @param mixed $off
	 */
	public function testOnTheAdminHomePageTheAddonUpdateNoticeThatIsOffIsNotRendered($pref, $off)
	{
		$php = 'require_once(e_CORE."shortcodes/batch/admin_shortcodes.php"); ';
		$php .= '$sc = new admin_shortcodes(); ';
		$php .= 'e107::getConfig()->remove("privacy_tier")->remove("privacy_addon_update_check"); ';
		$php .= '$shown = $sc->sc_admin_addon_updates(); ';
		$php .= 'e107::getConfig()->set('.var_export($pref, true).', '.var_export($off, true).'); ';
		$php .= '$off = $sc->sc_admin_addon_updates(); ';
		$php .= 'echo "'.self::REPORT.'".json_encode(array($shown, $off))."\n";';

		list($output) = $this->runInBootedCliDefining(array('e_ADMIN_HOME' => true), $php);

		self::assertSame(
			array("<div id='e-admin-addons-update'><!-- --></div>", null),
			self::reportedAfter($output, self::REPORT, 'the child rendering the add-on update notice'),
			'a site that stored nothing gets the element the dashboard\'s update check fills, and one that turned the check off gets nothing'
		);
	}
}
