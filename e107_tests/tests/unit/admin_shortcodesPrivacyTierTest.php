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
 * The admin area's update notices in the Dark privacy tier: neither asks e107.org, and neither is shown from what an earlier check kept.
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

	public function testTheCoreUpdateNoticeIsNotShownInDarkAndItsKeptAnswerIsNotRead()
	{
		$reads = 0;
		$kept = e107::serialize(array('version' => '99.0.0', 'url' => 'https://e107.org/download', 'infourl' => 'https://e107.org/release-notes'), 'json');

		e107::setRegistry('core/e107/singleton/ecache', $this->make('ecache', array(
			'retrieve' => function ($tag) use (&$reads, $kept)
			{
				$reads++;

				return ($tag === 'Update_core') ? $kept : false;
			},
		)));

		$restore = $this->withCorePrefs(array('check_updates' => 1, 'privacy_tier' => null));

		try
		{
			self::assertStringContainsString('core-update-available', (string) $this->sc->sc_admin_update(), 'the control: on the default tier the kept answer is shown');
			self::assertArrayHasKey('sc_admin_update', eHelper::getSystemNotification());
			self::assertSame(1, $reads);

			e107::getConfig()->set('privacy_tier', 'dark');

			self::assertNull($this->sc->sc_admin_update());
			self::assertArrayNotHasKey('sc_admin_update', (array) eHelper::getSystemNotification());
			self::assertSame(1, $reads, 'the kept answer must not be read in Dark');
		}
		finally
		{
			$restore();
		}
	}

	public function testOnTheAdminHomePageTheAddonUpdateNoticeIsNotRenderedInDark()
	{
		$php = 'require_once(e_CORE."shortcodes/batch/admin_shortcodes.php"); ';
		$php .= '$sc = new admin_shortcodes(); ';
		$php .= 'e107::getConfig()->remove("privacy_tier"); ';
		$php .= '$shown = $sc->sc_admin_addon_updates(); ';
		$php .= 'e107::getConfig()->set("privacy_tier", "dark"); ';
		$php .= '$dark = $sc->sc_admin_addon_updates(); ';
		$php .= 'echo "'.self::REPORT.'".json_encode(array($shown, $dark))."\n";';

		list($output) = $this->runInBootedCliDefining(array('e_ADMIN_HOME' => true), $php);

		self::assertSame(
			array("<div id='e-admin-addons-update'><!-- --></div>", null),
			self::reportedAfter($output, self::REPORT, 'the child rendering the add-on update notice'),
			'on the default tier the dashboard gets the element its update check fills, and in Dark nothing'
		);
	}
}
