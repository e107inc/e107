<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

class siteinfo_shortcodesButtonTest extends \Codeception\Test\Unit
{
	private $post;

	protected function _before()
	{
		require_once(e_PLUGIN.'siteinfo/e_shortcode.php');
		$this->post = $_POST;
	}

	protected function _after()
	{
		$_POST = $this->post;
	}

	public function testTheButtonShowsThePictureFromPreferences()
	{
		$shortcodes = new siteinfo_shortcodes();

		$_POST = array();
		$expected = $shortcodes->sc_sitebutton();

		$_POST = array('sitebutton' => '{e_IMAGE}another.png', 'ajax_used' => '1');

		self::assertStringContainsString('class="sitebutton"', $expected);
		self::assertStringContainsString(SITEBUTTON, $expected);
		self::assertSame($expected, $shortcodes->sc_sitebutton());
	}
}
