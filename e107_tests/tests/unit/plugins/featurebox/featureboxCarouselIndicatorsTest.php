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
 * Issue #7220: the sample carousel prints one indicator per slide, which needs its item tree's total.
 */
class featureboxCarouselIndicatorsTest extends \Test\Unit
{
	public function testTheSampleCarouselPrintsOneIndicatorPerSlide()
	{
		require_once(e_PLUGIN.'featurebox/e_shortcode.php');
		$shortcodes = new featurebox_shortcodes();

		$tree = $shortcodes->getCategoryModel('bootstrap3_carousel')->getItemTree();
		$slides = count($tree->getTree());

		self::assertGreaterThan(0, $slides, 'the sample carousel has slides');
		self::assertSame($slides, $tree->getTotal());
		self::assertSame($slides, substr_count($shortcodes->sc_featurebox_navigation('loop&uselimit=1', 'bootstrap3_carousel'), 'data-slide-to='));
	}
}
