<?php
/*
 * Copyright e107 Inc e107.org, Licensed under GNU GPL (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * An inverted userclass ("all but VIP") is stored as a negative class id, which
 * no IN() list of the visitor's classes can ever match. The fetch therefore
 * hands every menu row to {@see e_menu::isVisible()}, which is where the class
 * is decided. See issue #6279.
 *
 * check_class() grants everything to a CLI caller unless $_E107['phpunit'] is
 * set, so these tests set it for their own duration.
 */
class menu_classTest extends \Codeception\Test\Unit
{
	const AREA = 97;
	const FIXTURE_PATH = 'menu_classTest/';
	const FIXTURE_TITLE = 'menu_classTest page';

	/** @var e_menu */
	protected $menu;

	/** @var int userclass the runtime user is not a member of */
	protected $absentClass = 42;

	protected function _before()
	{
		global $_E107;

		require_once(e_HANDLER.'menu_class.php');

		$_E107['phpunit'] = true;

		if(!defined('THEME_LAYOUT'))
		{
			define('THEME_LAYOUT', (string) e107::getPref('sitetheme_deflayout'));
		}

		$this->menu = new e_menu();
		$this->removeFixtureMenus();
	}

	protected function _after()
	{
		global $_E107;

		unset($_E107['phpunit']);
		$this->removeFixtureMenus();
	}

	public function testFetchKeepsMenusOfEveryUserclass()
	{
		$this->assertNotContains(
			(string) $this->absentClass,
			explode(',', USERCLASS_LIST),
			'This test needs a userclass the runtime user is outside of.'
		);

		$this->addFixtureMenu('inverted_menu', '-'.$this->absentClass);
		$this->addFixtureMenu('restricted_menu', (string) $this->absentClass);

		$names = array();

		foreach($this->fetchArea() as $row)
		{
			$names[] = $row['menu_name'];
		}

		$this->assertContains('inverted_menu', $names, 'A menu excluded from one class must survive the fetch, or it is invisible to everybody.');
		$this->assertContains('restricted_menu', $names, 'Restricted menus are dropped by isVisible(), not by the query.');
	}

	public function testIsVisibleHonoursTheMenuClass()
	{
		$this->assertFalse($this->isVisible(1, (string) $this->absentClass), 'A menu limited to a class the user is outside of stays hidden.');
		$this->assertTrue($this->isVisible(2, '-'.$this->absentClass), 'A menu hidden from one class is shown to everybody else.');
		$this->assertTrue($this->isVisible(3, '0'), 'Class 0 is public.');
		$this->assertTrue($this->isVisible(4, 0), 'A numeric class reads the same as its string form.');
		$this->assertTrue($this->isVisible(5, ''), 'A blank class is no restriction, which is how the Menu Manager list reads it.');
	}

	public function testInitDropsMenusTheVisitorMayNotSee()
	{
		$this->addFixtureMenu('inverted_menu', '-'.$this->absentClass);
		$this->addFixtureMenu('restricted_menu', (string) $this->absentClass);
		$this->addFixtureMenu('public_menu', '0');

		$names = array();

		foreach($this->activeArea() as $row)
		{
			$names[] = $row['menu_name'];
		}

		$this->assertContains('public_menu', $names, 'A public menu is active.');
		$this->assertContains('inverted_menu', $names, 'A menu hidden from one class reaches everybody else. #6279');
		$this->assertNotContains('restricted_menu', $names, 'The fetch no longer filters by class, so init() is the only thing keeping a restricted menu off the page.');
	}

	/**
	 * @see https://github.com/e107inc/e107/issues/5105
	 */
	public function testAWithheldMenuPageClosesTheBufferItOpened()
	{
		$this->addFixtureMenuPage('shown', '0');
		$this->addFixtureMenuPage('withheld', (string) $this->absentClass);

		$html = array();

		foreach(array('shown', 'withheld') as $name)
		{
			$open = $this->buffersLeftOpenBy(function() use ($name, &$html)
			{
				$html[$name] = $this->menu->renderMenu($name, false, false, true);
			});

			$this->assertSame(0, $open, 'output buffers left open by the '.$name.' menu');
		}

		$this->assertStringContainsString('the text of shown', $html['shown']);
		$this->assertSame('', $html['withheld'], 'A theme wraps whatever a shortcode returns, so a withheld menu returns nothing to wrap.');
	}

	/**
	 * @return array
	 */
	public function waysToDraw()
	{
		return array(
			'a menu'  => array('renderMenu', array(self::FIXTURE_PATH, 'fixture_menu', '', true)),
			'an area' => array('renderArea', array((string) self::AREA)),
		);
	}

	/**
	 * @return array
	 */
	public function throwingMenus()
	{
		$throw = "throw new RuntimeException('from the menu');";
		$menus = array();

		foreach($this->waysToDraw() as $name => $way)
		{
			$menus[$name] = array_merge($way, array($throw));
			$menus[$name.', a buffer of its own open'] = array_merge($way, array('ob_start(); '.$throw));
		}

		return $menus;
	}

	/**
	 * @dataProvider throwingMenus
	 * @param string $method
	 * @param array $arguments
	 * @param string $php the menu file's code
	 */
	public function testAMenuThatThrowsClosesTheBufferItOpened($method, $arguments, $php)
	{
		$this->fillAreaWithMenu($php);

		$thrown = null;

		$open = $this->buffersLeftOpenBy(function() use ($method, $arguments, &$thrown)
		{
			try
			{
				call_user_func_array(array($this->menu, $method), $arguments);
			}
			catch(RuntimeException $e)
			{
				$thrown = $e->getMessage();
			}
		});

		$this->assertSame('from the menu', $thrown);
		$this->assertSame(0, $open);
		$this->assertNull(e107::getRender()->eMenuArea);
	}

	/**
	 * @dataProvider waysToDraw
	 * @param string $method
	 * @param array $arguments
	 */
	public function testAMenuThatForgetsItsOwnBufferLosesNoOutput($method, $arguments)
	{
		$this->fillAreaWithMenu("echo 'first, '; ob_start(); echo 'second';");

		$html = null;

		$open = $this->buffersLeftOpenBy(function() use ($method, $arguments, &$html)
		{
			$html = call_user_func_array(array($this->menu, $method), $arguments);
		});

		$this->assertSame(0, $open);
		$this->assertStringContainsString('first, second', $html);
	}

	public function testAnAreaIsReturnedOrPrintedAsAsked()
	{
		$this->fillAreaWithMenu("e107::getRender()->tablerender('caption', 'the text of the area');");

		ob_start();
		$returned = $this->menu->renderArea((string) self::AREA);
		$printedWhenReturned = ob_get_clean();

		ob_start();
		$returnedWhenPrinted = $this->menu->renderArea(self::AREA.':echo');
		$printed = ob_get_clean();

		$this->assertStringContainsString('the text of the area', $returned);
		$this->assertSame('', $printedWhenReturned);
		$this->assertStringContainsString('the text of the area', $printed);
		$this->assertNull($returnedWhenPrinted);
		$this->assertSame(0, e107::getRender()->eMenuCount);
	}

	/**
	 * @param string $php the code of the fixture area's one menu
	 * @return void
	 */
	private function fillAreaWithMenu($php)
	{
		$this->getModule('\Helper\Unit')->writeAppFile('e107_plugins/'.self::FIXTURE_PATH.'fixture_menu.php', "<?php\n".$php."\n");

		$this->menu->eMenuActive = array(self::AREA => array(
			array('menu_path' => self::FIXTURE_PATH, 'menu_name' => 'fixture_menu', 'menu_parms' => ''),
		));
	}

	/**
	 * @param callable $render
	 * @return int how many output buffers $render opened and did not close; they are closed here
	 */
	private function buffersLeftOpenBy(callable $render)
	{
		$level = ob_get_level();
		$render();
		$open = ob_get_level() - $level;

		while(ob_get_level() > $level)
		{
			ob_end_clean();
		}

		return $open;
	}

	/**
	 * @param int $id distinct per row: {@see e_menu::isVisible()} caches by menu_id
	 * @param string|int $class
	 * @return bool
	 */
	private function isVisible($id, $class)
	{
		return $this->visible(array('menu_id' => $id, 'menu_class' => $class, 'menu_pages' => ''));
	}

	private function visible($row)
	{
		$method = new ReflectionMethod('e_menu', 'isVisible');
		$method->setAccessible(true);

		return $method->invoke($this->menu, $row);
	}

	/**
	 * @return array the fixture area's rows that {@see e_menu::init()} made active
	 */
	private function activeArea()
	{
		global $_E107;

		$cli = $_E107['cli'];
		$request = varset($_SERVER['REQUEST_URI']);

		$_E107['cli'] = false;
		$_SERVER['REQUEST_URI'] = '/';
		e107::getCache()->clear_sys('menus_');

		try
		{
			$this->menu->init();
		}
		finally
		{
			$_E107['cli'] = $cli;
			$_SERVER['REQUEST_URI'] = $request;
			e107::getCache()->clear_sys('menus_');
		}

		return isset($this->menu->eMenuActive[self::AREA]) ? $this->menu->eMenuActive[self::AREA] : array();
	}

	/**
	 * @return array the fixture area's rows as {@see e_menu::init()} receives them
	 */
	private function fetchArea()
	{
		$method = new ReflectionMethod('e_menu', 'getDataLegacy');
		$method->setAccessible(true);

		e107::getCache()->clear_sys('menus_');
		$data = $method->invoke($this->menu);
		e107::getCache()->clear_sys('menus_');

		return isset($data[self::AREA]) ? $data[self::AREA] : array();
	}

	private function addFixtureMenu($name, $class)
	{
		$id = e107::getDb()->insert('menus', array(
			'menu_name'     => $name,
			'menu_location' => self::AREA,
			'menu_order'    => 1,
			'menu_class'    => $class,
			'menu_pages'    => '',
			'menu_path'     => self::FIXTURE_PATH,
			'menu_layout'   => $this->layoutField(),
			'menu_parms'    => '',
		));

		$this->assertNotEmpty($id, 'could not write the menus row this test needs');
	}

	private function addFixtureMenuPage($name, $class)
	{
		$id = e107::getDb()->insert('page', array(
			'page_title' => self::FIXTURE_TITLE,
			'menu_name'  => $name,
			'menu_text'  => 'the text of '.$name,
			'menu_class' => $class,
		));

		$this->assertNotEmpty($id, 'could not write the page row this test needs');
	}

	private function removeFixtureMenus()
	{
		e107::getDb()->delete('menus', "menu_path = '".self::FIXTURE_PATH."'");
		e107::getDb()->delete('page', "page_title = '".self::FIXTURE_TITLE."'");
	}

	/**
	 * @return string the menu_layout value {@see e_menu::getDataLegacy()} queries for
	 */
	private function layoutField()
	{
		return THEME_LAYOUT != e107::getPref('sitetheme_deflayout') ? THEME_LAYOUT : '';
	}
}
