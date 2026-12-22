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
 * The Featurebox feed lists the public items of the categories its reader may see.
 */
class featurebox_e_rssTest extends \Test\Unit
{
	const TITLE = 'featurebox_e_rssTest';

	/** A userclass the runtime user is outside of. */
	const ABSENT_CLASS = 42;

	protected function _before()
	{
		require_once(e_PLUGIN.'featurebox/e_rss.php');

		self::assertNotContains((string) self::ABSENT_CLASS, explode(',', USERCLASS_LIST), 'This test needs a userclass the runtime user is outside of.');
	}

	protected function _after()
	{
		$db = e107::getDb();
		$db->createQueryBuilder()->delete('featurebox')->whereLike('fb_title', self::TITLE.'%')->execute();
		$db->createQueryBuilder()->delete('featurebox_category')->whereLike('fb_category_title', self::TITLE.'%')->execute();
	}

	public function testAnItemIsListedOnlyWithACategoryItsReaderMaySee()
	{
		$this->haveItemInCategoryFor('everyone', e_UC_PUBLIC);
		$this->haveItemInCategoryFor('nobody', e_UC_NOBODY);
		$this->haveItemInCategoryFor('others', self::ABSENT_CLASS);
		$this->haveItemInCategoryFor('all but others', -self::ABSENT_CLASS);

		self::assertSame(array(self::TITLE.' all but others', self::TITLE.' everyone'), $this->listed());
	}

	public function testAnItemForSomeReadersOnlyIsNotListed()
	{
		$this->haveItemInCategoryFor('members', e_UC_PUBLIC, e_UC_MEMBER);
		$this->haveItemInCategoryFor('everyone', e_UC_PUBLIC);

		self::assertSame(array(self::TITLE.' everyone'), $this->listed());
	}

	/**
	 * @return string[] the titles of this test's items in the feed, sorted
	 */
	private function listed()
	{
		$feed = new featurebox_rss;
		$titles = preg_grep('/^'.self::TITLE.'/', array_column($feed->data(array('limit' => 999)), 'title'));
		sort($titles);

		return $titles;
	}

	/**
	 * @param string $name what the item's title says after the test's own name
	 * @param int $categoryClass
	 * @param int $class
	 * @return void
	 */
	private function haveItemInCategoryFor($name, $categoryClass, $class = e_UC_PUBLIC)
	{
		$db = e107::getDb();
		$category = (int) $db->createQueryBuilder()->insert('featurebox_category')->insertGetId(array(
			'fb_category_title'    => self::TITLE.' '.$name,
			'fb_category_template' => $name,
			'fb_category_class'    => $categoryClass,
			'fb_category_parms'    => '',
		));
		self::assertGreaterThan(0, $category, 'the category was not seeded');

		$item = (int) $db->createQueryBuilder()->insert('featurebox')->insertGetId(array(
			'fb_title'    => self::TITLE.' '.$name,
			'fb_text'     => 'Text',
			'fb_imageurl' => '',
			'fb_class'    => $class,
			'fb_category' => $category,
		));
		self::assertGreaterThan(0, $item, 'the item was not seeded');
	}
}
