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
 * The Online menu's template joins each phrase to a figure, so the space between them is the template's to print.
 */
class online_menu_templateTest extends \Test\Unit
{
	/**
	 * @dataProvider wrappedShortcodes
	 */
	public function testAPhraseIsSpacedFromItsValue($layout, $shortcode, $phrase)
	{
		e107::includeLan(e_PLUGIN.'online/languages/'.e_LANGUAGE.'.php');
		$ONLINE_MENU_WRAPPER = array();
		include(e_PLUGIN.'online/templates/online_menu_template.php');

		list($before) = explode('{---}', $ONLINE_MENU_WRAPPER[$layout][$shortcode]);

		self::assertStringEndsWith($phrase.' ', e107::getParser()->parseTemplate($before));
	}

	public static function wrappedShortcodes()
	{
		return array(
			array('default', 'ONLINE_GUESTS', 'Guests:'),
			array('default', 'ONLINE_MEMBERS', 'Members:'),
			array('default', 'ONLINE_ONPAGE', 'On this page:'),
			array('default', 'ONLINE_MEMBER_NEWEST', 'Newest Member:'),
			array('default', 'ONLINE_MOST', 'Most ever online:'),
			array('default', 'ONLINE_MOST_MEMBERS', 'Members:'),
			array('default', 'ONLINE_MOST_GUESTS', 'Guests:'),
			array('default', 'ONLINE_MOST_DATESTAMP', 'on'),
			array('extended', 'ONLINE_MOST_MEMBERS', 'Members:'),
			array('extended', 'ONLINE_MOST_GUESTS', 'Guests:'),
		);
	}
}
