<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The preferences of e107_admin/newspost.php show what is stored, so saving them untouched changes nothing.
 */
class newspostPrefsTest extends \Test\Unit
{
	use \Test\ScriptClassPages;

	/**
	 * @dataProvider sizes
	 * @param string $stored the preference as PHP source in ASCII, which is all PHP 5.6 hands a child
	 * @param string $shown
	 */
	public function testTheSmallestPictureForSubmittedNewsShowsTheStoredSize($stored, $shown)
	{
		$page = $this->openAsScriptClass(e_UC_NOBODY, 'e107_admin/newspost.php', 'mode=main&action=prefs', array(),
			"e107::getConfig()->setPref('subnews_attach_minsize', $stored); ");

		self::assertSame(1, preg_match("~<select[^>]*name='subnews_attach_minsize'.*?</select>~s", $page, $select), "the preference did not render:\n".$page);
		self::assertStringContainsString($shown, $select[0]);
		self::assertMatchesRegularExpression("~<select[^>]*>\s*<option value=''>Any Size</option>~", $select[0]);
	}

	public function sizes()
	{
		return array(
			'none, as on a new site' => array('null', "<option value=''>Any Size</option>"),
			'a chosen one'           => array('"800\xC3\x97600"', "<option value='800×600' selected='selected'>"),
		);
	}
}
