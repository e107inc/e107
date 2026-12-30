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
 * The gallery popup is sized by the Image Max. Width and Height the gallery admin page saves (#5051).
 */
class gallery_e_shortcodePopupSizeTest extends \Codeception\Test\Unit
{
	use \Test\CorePrefs;

	protected function _before()
	{
		require_once(e_PLUGIN . 'gallery/e_shortcode.php');
	}

	public function testThePopupImageIsSizedByTheMaxWidthAndHeightTheAdminPageSaves()
	{
		$restore = $this->withConfigPrefs(e107::getPlugConfig('gallery'), array('popup_w' => 640, 'popup_h' => 480));

		try
		{
			$sc = new gallery_shortcodes();
			$sc->init();
			$sc->setVars(array('media_caption' => 'Popup', 'media_description' => 'Popup', 'media_url' => '{e_IMAGE}logo.png'));
			$url = $sc->sc_gallery_thumb('thumburl');
		}
		finally
		{
			$restore();
		}

		$this->assertSame(1, preg_match('#(?:\?id=|/media/img/)([A-Za-z0-9+/]+={0,3})#', $url, $encoded), $url);
		$this->assertStringEndsWith('&amp;w=640&amp;h=480', base64_decode($encoded[1]));
	}
}
