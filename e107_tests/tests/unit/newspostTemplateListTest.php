<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The Template lists in the news admin offer the layouts a news page can be drawn with, and not the parts a layout is built from.
 *
 * @see https://github.com/e107inc/e107/issues/4880
 */
class newspostTemplateListTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\HtmlAttributes;

	public function testACategoryIsOfferedTheListLayoutsWithoutTheRelatedNewsPart()
	{
		$this->assertOffered(array('', 'default', 'list', 'category', '2-column'), 'related', 'category_template', 'mode=cat&action=create');
	}

	public function testANewsItemIsOfferedTheViewLayoutsWithoutThePreviousAndNextLinks()
	{
		$this->assertOffered(array('default', 'videos'), 'nav', 'news_template', 'mode=main&action=create');
	}

	/**
	 * @param string[] $layouts the values the list has to hold
	 * @param string $part the value it must not hold
	 * @param string $field the name of the list
	 * @param string $query the news admin page that draws it
	 */
	private function assertOffered(array $layouts, $part, $field, $query)
	{
		$page = $this->openAdminPage('e107_admin/newspost.php', $query);
		$offered = $this->attributesOf($page, "//select[@name='".$field."']/option/@value");

		self::assertSame(array(), array_values(array_diff($layouts, $offered)), "the list misses these layouts:\n".$page);
		self::assertNotContains($part, $offered, 'the list offers a part of a template as a layout');
	}
}
