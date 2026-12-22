<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

/**
 * The Menu Manager's Visibility form: which pages and which option it shows for a stored menu.
 */
class e_menuManagerVisibilityTest extends \Codeception\Test\Unit
{
	use \Test\HtmlAttributes;
	use \Test\MenuRows;

	protected function _after()
	{
		$this->removePlacedMenus();
	}

	/**
	 * @dataProvider provideStoredPages
	 * @param string $stored menu_pages as stored
	 * @param string $pages the page box's text
	 * @param string[] $rule the value of the ticked option, if any
	 */
	public function testTheVisibilityFormShowsTheStoredPagesWhole($stored, $pages, array $rule)
	{
		$form = $this->visibilityFormFor($stored);

		self::assertSame(array($pages), $this->attributesOf($form, '//textarea[@name="pagelist"]'), 'the page box');
		self::assertSame($rule, $this->attributesOf($form, '//input[@name="listtype"][@checked]/@value'), 'the ticked option');
	}

	public function testTheVisibilityFormsHintPrintsItsExampleInBold()
	{
		$form = $this->visibilityFormFor('');

		self::assertSame(array('page.php?1!'), $this->attributesOf($form, '//small/strong'));
		self::assertStringNotContainsString('[b]', $form);
	}

	/**
	 * @return array[]
	 */
	public static function provideStoredPages()
	{
		return array(
			'shown on two pages'     => array('1-a.php|b.php', "a.php\nb.php", array('1')),
			'hidden on one page'     => array('2-my-page.php', 'my-page.php', array('2')),
			'pages without a rule'   => array('-contact.php', 'contact.php', array()),
			'no pages, on every one' => array('', '', array()),
		);
	}

	/**
	 * @param string $pages menu_pages as stored
	 * @return string the Visibility form for a menu stored with those pages
	 */
	private function visibilityFormFor($pages)
	{
		require_once(e_HANDLER.'menumanager_class.php');

		$get = $_GET;
		$_GET = array('vis' => (string) $this->placeMenu(array('menu_name' => 'login_menu', 'menu_path' => 'login_menu/', 'menu_pages' => $pages)));

		try
		{
			return (new ReflectionClass('e_menuManager'))->newInstanceWithoutConstructor()->menuVisibilityOptions();
		}
		finally
		{
			$_GET = $get;
		}
	}
}
