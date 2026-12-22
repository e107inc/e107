<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The changes e107_admin/menus.php takes in the background, without loading the page again.
 *
 * @see https://github.com/e107inc/e107/issues/4679
 */
class menusAjaxSaveTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\CorePrefs;
	use \Test\KeptMenus;
	use \Test\ScriptClassPages;

	const PROBE = 'menusajaxprobe';

	/** @var callable[] */
	private $restore = array();

	protected function _before()
	{
		$this->restore = array($this->keepMenus(), $this->keepStoredCorePrefs());
		$this->getModule('\Helper\Unit')->writeAppFile(e107::getFolder('plugins') . self::PROBE . '/' . self::PROBE . '_menu.php', "<?php\n");
	}

	protected function _after()
	{
		array_map('call_user_func', $this->restore);
	}

	public function testRemovingAMenuFromItsAreaForgetsTheCachedPlacements()
	{
		$placed = (int) e107::getDb()->insert('menus', \Test\Rows::menu(array(
			'menu_name'     => self::PROBE . '_menu',
			'menu_location' => 1,
			'menu_path'     => self::PROBE . '/',
		)));
		e107::getCache()->set_sys('menus_' . self::PROBE, 'placements', true);

		$out = $this->openAsScriptClass(e_UC_NOBODY, 'e107_admin/menus.php', '', array(
			'mode'     => 'delete',
			'area'     => 'remove',
			'removeid' => 'remove-' . $placed . '-1',
		), "define('USER_AREA', false); define('ADMIN_AREA', true); ", true);

		$locations = array_column(e107::getDb()->retrieve('menus', 'menu_location', 'menu_id = ' . $placed, true), 'menu_location');

		self::assertSame(array(0), array_map('intval', $locations), "the menu must be kept, out of its area:\n" . $out);
		self::assertFalse(e107::getCache()->retrieve_sys('menus_' . self::PROBE, false, true));
	}
}
