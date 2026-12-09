<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The value of a Checkboxes extended field as the profile, {USER_EUF} and the Users list show it.
 */
class userExtendedCheckboxValueTest extends \Codeception\Test\Unit
{
	use \Test\PageXPath;
	use \Test\HtmlAttributes;

	public function testTheTickedChoicesAreShownAsText()
	{
		$ue = e107::getUserExt();

		$stored = $ue->renderValue(e107::serialize(array('<details open ontoggle=uecheckbox>x</details>', 'b'), 'json'), EUF_CHECKBOX);
		self::assertSame('&lt;details open ontoggle=uecheckbox&gt;x&lt;/details&gt;, b', $stored);
		self::assertSame(array(), $this->handlerAttributes(e107::getParser()->toHTML($stored, true, 'no_make_clickable')), 'the profile would print the value as markup');

		self::assertSame('Tom&#039;s, a &amp; b', $ue->renderValue(e107::serialize(array('a &amp; b', 'Tom&#039;s'), 'json'), EUF_CHECKBOX), 'choices stored as plain text must print as before');
	}
}
