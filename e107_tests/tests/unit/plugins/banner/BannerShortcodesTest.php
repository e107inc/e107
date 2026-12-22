<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

/**
 * @group plugins
 */
class BannerShortcodesTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;

	/**
	 * In a process of its own, where nothing but the shortcode can have loaded the banner plugin's phrases.
	 */
	public function testABannerWithoutAnImageSaysSo()
	{
		list($output, $status) = $this->runInBootedCli(
			"require_once(e_PLUGIN.'banner/e_shortcode.php'); \$sc = new banner_shortcodes(); echo '<<'.\$sc->renderBanner(array('banner_id' => 7, 'banner_image' => '')).'>>';"
		);
		$printed = implode("\n", $output);

		self::assertSame(0, $status, $printed);
		self::assertStringContainsString("banner.php?7' rel='external'>No image assigned to this banner.</a>>>", $printed);
	}
}
