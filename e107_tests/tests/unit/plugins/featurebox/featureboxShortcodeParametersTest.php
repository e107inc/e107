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
 * Issue #7216: a featurebox shortcode reads its parameters whether the tag hands them over as a string
 * ({SC=a=1}) or as an array ({SC: a=1}, and array() for a bare {SC}).
 */
class featureboxShortcodeParametersTest extends \Codeception\Test\Unit
{
	const ADDRESS = 'https://e107.org/featured';

	const PREFIX = 'issue7216_';

	public function testTheUrlReadsTheColonForm()
	{
		self::assertSame(array(self::ADDRESS, self::ADDRESS), array(
			$this->printed('{FEATUREBOX_URL: href=1}'),
			$this->printed('{FEATUREBOX_URL=href=1}'),
		));
	}

	public function testABareUrlPrintsTheLink()
	{
		$printed = $this->printed('{FEATUREBOX_URL}');

		self::assertStringStartsWith('<a ', $printed);
		self::assertStringContainsString('href="'.self::ADDRESS.'"', $printed);
	}

	public function testTheThumbReadsTheColonForm()
	{
		$src = $this->printed('{FEATUREBOX_THUMB=src}');

		self::assertStringContainsString('featurebox_32.png', $src);
		self::assertStringNotContainsString('<', $src, 'an address for an attribute, not a tag');
		self::assertSame($src, $this->printed('{FEATUREBOX_THUMB: src=1}'));
	}

	public function testABareThumbPrintsTheImage()
	{
		self::assertStringStartsWith('<img id="featurebox-thumb-42"', $this->printed('{FEATUREBOX_THUMB}'));
	}

	public function testTheItemsReadAnArray()
	{
		$this->haveDefaultCategory();

		$twoColumns = $this->shortcodes()->sc_featurebox_items('cols=2');

		self::assertStringContainsString(self::PREFIX.'item', $twoColumns);
		self::assertNotSame($this->shortcodes()->sc_featurebox_items(array()), $twoColumns, 'a second column fills with an empty item');
		self::assertSame($twoColumns, $this->shortcodes()->sc_featurebox_items(array('cols' => '2')));
	}

	public function testTheNavigationReadsAnArray()
	{
		$list = $this->navigation('base=list');

		self::assertStringContainsString('carousel-inner', $list);
		self::assertSame($list, $this->navigation(array('base' => 'list')));
		self::assertStringNotContainsString('carousel-inner', $this->navigation(array()));
	}

	public function testTheTitleReadsAnEncodedAmpersand()
	{
		self::assertStringContainsString('rel="nofollow"', $this->printed('{FEATUREBOX_TITLE=url=1&amp;rel=nofollow}'));
	}

	public function testTheImageReadsAnEncodedAmpersand()
	{
		self::assertStringStartsWith('<img id="featurebox-image-42"', $this->printed('{FEATUREBOX_IMAGE=rel=x&amp;nourl=1}'));
	}

	public function testTheFeatureboxReadsAnEncodedAmpersand()
	{
		$bare = $this->shortcodes()->sc_featurebox('cols=1&notablestyle=1', 'bootstrap3_carousel');

		self::assertNotSame($this->shortcodes()->sc_featurebox('cols=1', 'bootstrap3_carousel'), $bare, 'notablestyle has to show');
		self::assertSame($bare, $this->shortcodes()->sc_featurebox('cols=1&amp;notablestyle=1', 'bootstrap3_carousel'));
	}

	protected function _after()
	{
		e107::getDb()->delete('featurebox', "fb_title LIKE '".self::PREFIX."%'");
		e107::getDb()->delete('featurebox_category', "fb_category_title LIKE '".self::PREFIX."%'");
	}

	private function haveDefaultCategory()
	{
		$category = (int) e107::getDb()->insert('featurebox_category', array(
			'fb_category_title'    => self::PREFIX.'category',
			'fb_category_icon'     => '',
			'fb_category_template' => 'default',
			'fb_category_random'   => 0,
			'fb_category_class'    => 0,
			'fb_category_limit'    => 0,
			'fb_category_parms'    => '',
		));

		self::assertGreaterThan(0, (int) e107::getDb()->insert('featurebox', array(
			'fb_title'      => self::PREFIX.'item',
			'fb_text'       => 'Text',
			'fb_mode'       => 0,
			'fb_class'      => 0,
			'fb_rendertype' => 0,
			'fb_template'   => 'default',
			'fb_order'      => 1,
			'fb_image'      => '',
			'fb_imageurl'   => '',
			'fb_category'   => $category,
		)), 'the item was not seeded');
	}

	/**
	 * @param array|string $parm
	 * @return string the sample carousel's navigation
	 */
	private function navigation($parm)
	{
		return $this->shortcodes()->sc_featurebox_navigation($parm, 'bootstrap3_carousel');
	}

	/**
	 * @param string $template
	 * @return string
	 */
	private function printed($template)
	{
		$item = new plugin_featurebox_item();
		$item->setData(array(
			'fb_id'       => 42,
			'fb_title'    => 'Featured',
			'fb_image'    => '{e_PLUGIN}featurebox/images/featurebox_32.png',
			'fb_imageurl' => self::ADDRESS,
		));

		return e107::getParser()->parseTemplate($template, true, $item);
	}

	/**
	 * @return featurebox_shortcodes a fresh batch, since each caches the categories it has loaded
	 */
	private function shortcodes()
	{
		require_once(e_PLUGIN.'featurebox/e_shortcode.php');

		return new featurebox_shortcodes();
	}
}
