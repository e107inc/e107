<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

class admin_shortcodesDebugMenuTest extends \Test\Unit
{
	protected function _before()
	{
		require_once(e_CORE.'shortcodes/batch/admin_shortcodes.php');
	}

	public function testTheDebugMenuWithNoDebugModeChosenRaisesNoDeprecation()
	{
		$this->assertNull(e107_debug::getShortcut(), 'This process already has a debug mode chosen, so the menu never looks up a null mode.');

		$shortcodes = $this->make('admin_shortcodes');
		$menu = null;
		$restore = $this->withCorePrefs(array('admin_navbar_debug' => e_UC_PUBLIC));

		try
		{
			$deprecations = self::deprecationsDuring(function () use ($shortcodes, &$menu)
			{
				$menu = (string) $shortcodes->sc_admin_debug();
			});
		}
		finally
		{
			$restore();
		}

		$this->assertSame(array(), $deprecations);
		$this->assertStringContainsString('title="Set DEBUG mode"', $menu);
	}
}
