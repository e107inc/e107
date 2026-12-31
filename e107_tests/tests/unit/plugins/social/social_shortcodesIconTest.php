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
 */
class social_shortcodesIconTest extends \Test\Unit
{
	/** The names in v2.3's icon font that the present font has a glyph for. */
	const EARLIER_NAMES = array('e-social-blogger-rect', 'e-social-email', 'e-social-instagram-1', 'e-social-instagram-filled', 'e-social-pinboard', 'e-social-pocket', 'e-social-spread');

	public function testEveryShareButtonHasAGlyph()
	{
		$social = $this->socialShortcodes();
		$icons = array_column($social->getProviders(), 'icon');

		self::assertNotEmpty($icons);
		self::assertSame(array(), array_values(array_diff($icons, $this->namesWithAGlyph())));
	}

	public function testTheDropdownButtonHasAGlyph()
	{
		$markup = $this->socialShortcodes()->sc_socialshare(array('dropdown' => 1, 'url' => 'https://e107.org/', 'title' => 'Title'));

		self::assertSame(1, preg_match("/class='[^']*(e-social-[a-z0-9-]+)/", $markup, $found), $markup);
		self::assertContains($found[1], $this->namesWithAGlyph());
	}

	public function testTheEarlierFontsNamesKeepAGlyph()
	{
		self::assertSame(array(), array_values(array_diff(self::EARLIER_NAMES, $this->namesWithAGlyph())));
	}

	/**
	 * @return social_shortcodes
	 */
	private function socialShortcodes()
	{
		e107::includeLan(e_PLUGIN.'social/languages/English/English_front.php');
		require_once(e_PLUGIN.'social/e_shortcode.php');

		return $this->make('social_shortcodes');
	}

	/**
	 * @return string[] the class names the plugin's stylesheet gives a character of its font
	 */
	private function namesWithAGlyph()
	{
		preg_match_all('/\.(e-social-[a-z0-9-]+):before/', file_get_contents(e_PLUGIN.'social/style.css'), $found);

		return $found[1];
	}
}
