<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * @group plugins
 *
 * {USERLIST} on the forum index: the label, the members online, and the link to the detailed list, in any theme's template.
 */
class forum_shortcodesUserListTest extends \Test\Unit
{
	/** @var forum_shortcodes */
	private $sc;

	/** @var array|null $listuserson as this test found it */
	private $online;

	protected function _before()
	{
		e107::lan('forum', 'front', true);
		require_once(e_PLUGIN.'forum/shortcodes/batch/forum_shortcodes.php');

		$this->sc = $this->make('forum_shortcodes');
		$this->online = isset($GLOBALS['listuserson']) ? $GLOBALS['listuserson'] : null;
	}

	protected function _after()
	{
		$GLOBALS['listuserson'] = $this->online;
	}

	public function testTheLabelAndTheLinkPrintWithNobodyOnline()
	{
		$GLOBALS['listuserson'] = array();

		self::assertSame(LAN_FORUM_0036.': '.$this->detailedListLink(), $this->sc->sc_userlist());
	}

	public function testTheLabelAndTheLinkSurroundTheNames()
	{
		$GLOBALS['listuserson'] = array('7.Ann' => 'index.php');

		$names = $this->sc->sc_userlist_names();

		self::assertStringStartsWith("<a href='".e_HTTP."user.php?id.7'>Ann</a>", $names);
		self::assertSame(LAN_FORUM_0036.': '.$names.$this->detailedListLink(), $this->sc->sc_userlist());
	}

	private function detailedListLink()
	{
		return "<br /><a rel='external' href='".e_HTTP."online.php'>".LAN_FORUM_0037.'</a> '.LAN_FORUM_0038;
	}
}
