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
 *
 * A column holds from one to a hundred items.
 */
class featureboxShortcodeParametersTest extends \Test\Unit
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

	public function testTheUrlPrintsTheTextItIsGiven()
	{
		self::assertStringEndsWith('>Download</a>', $this->printed('{FEATUREBOX_URL=button=1&text=Download}'));
		self::assertStringEndsWith('>Download</a>', $this->printed('{FEATUREBOX_URL: button=1&text=Download}'));
	}

	public function testTheUrlPrintsThePhraseItsTextNames()
	{
		self::assertStringEndsWith('>'.LAN_SEARCH.'</a>', $this->printed('{FEATUREBOX_URL=text=LAN_SEARCH}'));
	}

	public function testTheUrlWithoutTextPrintsMore()
	{
		self::assertStringEndsWith('>'.LAN_MORE.'</a>', $this->printed('{FEATUREBOX_URL=button=1}'));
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

	public function testAColumnHoldsAtMostAHundredItems()
	{
		$this->haveDefaultCategory();

		$hundred = $this->shortcodes()->sc_featurebox_items('cols=100');

		self::assertNotSame($this->shortcodes()->sc_featurebox_items('cols=99'), $hundred, 'a column still takes a hundred items');
		self::assertSame($hundred, $this->shortcodes()->sc_featurebox_items('cols=1000'));
	}

	public function testAColumnHoldsAtLeastOneItem()
	{
		$this->haveDefaultCategory(2);
		$shortcodes = $this->shortcodes();
		$category = $shortcodes->getCategoryModel('default');

		self::assertSame(
			$shortcodes->render(clone $category, 'bootstrap_tabs', array('cols' => 1)),
			$shortcodes->render(clone $category, 'bootstrap_tabs', array('cols' => -2)),
			'each column the tabs open, they close'
		);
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

	public function testTheFieldReadsAnEncodedAmpersand()
	{
		$raw = $this->printed('{FEATUREBOX_FIELD=name=photo&amp;mode=raw}');

		self::assertStringContainsString('featurebox_32.png', $raw);
		self::assertStringNotContainsString('<', $raw, 'an address for an attribute, not a tag');
	}

	public function testTheFeatureboxReadsAnEncodedAmpersand()
	{
		$bare = $this->shortcodes()->sc_featurebox('cols=1&notablestyle=1', 'bootstrap3_carousel');

		self::assertNotSame($this->shortcodes()->sc_featurebox('cols=1', 'bootstrap3_carousel'), $bare, 'notablestyle has to show');
		self::assertSame($bare, $this->shortcodes()->sc_featurebox('cols=1&amp;notablestyle=1', 'bootstrap3_carousel'));
	}

	protected function _after()
	{
		e107::getDb()->createQueryBuilder()->delete('featurebox')->whereLike('fb_title', self::PREFIX.'%')->execute();
		e107::getDb()->createQueryBuilder()->delete('featurebox_category')->whereLike('fb_category_title', self::PREFIX.'%')->execute();
	}

	/**
	 * @param int $items how many items to put in it
	 */
	private function haveDefaultCategory($items = 1)
	{
		$category = (int) e107::getDb()->createQueryBuilder()->insert('featurebox_category')->insertGetId(array(
			'fb_category_title'    => self::PREFIX.'category',
			'fb_category_icon'     => '',
			'fb_category_template' => 'default',
			'fb_category_random'   => 0,
			'fb_category_class'    => 0,
			'fb_category_limit'    => 0,
			'fb_category_parms'    => '',
		));

		for($order = 1; $order <= $items; $order++)
		{
			self::assertGreaterThan(0, (int) e107::getDb()->createQueryBuilder()->insert('featurebox')->insertGetId(array(
				'fb_title'      => self::PREFIX.'item',
				'fb_text'       => 'Text',
				'fb_mode'       => 0,
				'fb_class'      => 0,
				'fb_rendertype' => 0,
				'fb_template'   => 'default',
				'fb_order'      => $order,
				'fb_image'      => '',
				'fb_imageurl'   => '',
				'fb_category'   => $category,
			)), 'the item was not seeded');
		}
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
		$category = new plugin_featurebox_category();
		$category->setData(array(
			'fb_category_id'     => 7,
			'fb_category_fields' => json_encode(array('photo' => array('title' => 'Photo', 'type' => 'image', 'writeParms' => '', 'help' => ''))),
		));

		$item = new plugin_featurebox_item();
		$item->setData(array(
			'fb_id'       => 42,
			'fb_title'    => 'Featured',
			'fb_image'    => '{e_PLUGIN}featurebox/images/featurebox_32.png',
			'fb_imageurl' => self::ADDRESS,
			'fb_category' => 7,
			'fb_fields'   => json_encode(array('photo' => '{e_PLUGIN}featurebox/images/featurebox_32.png')),
		));
		$item->setCategory($category);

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
