<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * @group plugins
 *
 * The private messages menu in the navigation bar shows an icon and a number, so its name for a screen reader is an attribute.
 */
class pm_e_shortcodeTest extends \Codeception\Test\Unit
{
	use \Test\HtmlAttributes;

	protected function _before()
	{
		require_once(e_PLUGIN.'pm/e_shortcode.php');
		require_once(e_PLUGIN.'pm/pm_func.php');

		e107::plugLan('pm', 'global');
	}

	public function testTheMenuIsNamedForAScreenReader()
	{
		self::assertSame(array('Private messages'), $this->menuNames(0));
	}

	public function testTheNameCountsTheUnreadMessages()
	{
		self::assertSame(array('Private messages, 3 unread'), $this->menuNames(3));
	}

	public function testEachLinkOfTheMenuIsAListItemOfItsOwn()
	{
		self::assertCount(3, $this->attributesOf($this->menu(0), '//ul/li[count(a) = 1]/a/@href'));
	}

	/**
	 * @param int $unread
	 * @return string[]
	 */
	private function menuNames($unread)
	{
		return $this->attributesOf($this->menu($unread), '//a[contains(@class, "dropdown-toggle")]/@aria-label');
	}

	/**
	 * @param int $unread
	 * @return string
	 */
	private function menu($unread)
	{
		$box = $this->make('pmbox_manager', array('pm_getInfo' => array('inbox' => array('new' => $unread))));

		return $this->make('pm_shortcodes', array('pm' => $box, 'prefs' => array('pm_class' => e_UC_PUBLIC)))->sc_pm_nav();
	}
}
