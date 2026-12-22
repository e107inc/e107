<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2020 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

use e107\Reflection\ReflectionProperty;

class e_admin_dispatcherTest extends \Test\Unit
{

	protected $dp;

	/** @var e_admin_controller */
	protected $controller;

	protected $req;

	protected function _before()
	{

		try
		{
			$this->controller = $this->make(e_admin_controller_ui::class);
			// PHPUnit renamed setMethods() to onlyMethods() in 8.x and
			// dropped the old form in 10.x. The legacy PHP cells run
			// Codeception 4.x with a PHPUnit that only has setMethods();
			// the modern cells run Codeception 5.x with a PHPUnit that
			// only has onlyMethods(). Pick whichever the active mock
			// builder exposes so the same test source runs on both ends
			// of the matrix.
			$mockedMethods = ['hasPerms', 'hasRouteAccess', 'getMenuData', 'getMenuAliases', 'getMenuIcon', 'getMenuTitle', 'hasModeAccess'];
			$mockBuilder = $this->getMockBuilder('e_admin_dispatcher')->disableOriginalConstructor();
			$mockBuilder = method_exists($mockBuilder, 'onlyMethods')
				? $mockBuilder->onlyMethods($mockedMethods)
				: $mockBuilder->setMethods($mockedMethods);
			$this->dp = $mockBuilder->getMock();

			$this->req = $this->make(e_admin_request::class);
			$this->dp->setRequest($this->req);

			// Shared mocks for both tests
			$this->dp->expects($this->any())
				->method('hasPerms')
				->willReturnCallback(function ($perm)
				{

					return $perm === 'P';
				});

			$this->dp->expects($this->any())
				->method('hasModeAccess')
				->willReturn(true);

			// Mock getMenuData to return $this->adminMenu (set by setMenuData)
			$this->dp->expects($this->any())
				->method('getMenuData')
				->willReturnCallback(function ()
				{

					$adminMenuProperty = new ReflectionProperty($this->dp, 'adminMenu');

					return $adminMenuProperty->getValue($this->dp) ?: [];
				});

			$this->dp->expects($this->any())
				->method('getMenuAliases')
				->willReturn([]);

			$this->dp->expects($this->any())
				->method('getMenuIcon')
				->willReturn('');

			$this->dp->expects($this->any())
				->method('getMenuTitle')
				->willReturn('Admin Menu');


		}
		catch(Exception $e)
		{
			$this::fail("Setup failed: " . $e->getMessage());
		}
	}

	public function testAnItemsOwnSubArrayIsShownBesideItsLinkWithTheEntriesTheAdministratorHolds()
	{
		$this->req->setMode('main');
		$this->req->setAction('tools');

		$this->dp->method('hasRouteAccess')->willReturn(true);
		$this->dp->setMenuData(array(
			'main/list'  => array('caption' => 'Manage', 'perm' => 'P'),
			'main/tools' => array('caption' => 'Tools', 'perm' => 'P', 'sub' => array(
				'open'   => array('text' => 'Open to all', 'link' => 'tools.php?open'),
				'held'   => array('text' => 'Held', 'link' => 'tools.php?held', 'perm' => 'P'),
				'denied' => array('text' => 'Denied', 'link' => 'tools.php?denied', 'perm' => '0'),
				'nobody' => array('text' => 'For nobody', 'link' => 'tools.php?nobody', 'userclass' => e_UC_NOBODY),
			)),
			'main/none'  => array('caption' => 'None', 'perm' => 'P', 'sub' => array(
				'nobody' => array('text' => 'For nobody', 'link' => 'none.php', 'userclass' => e_UC_NOBODY),
			)),
		));

		$menu = self::pageXPath($this->dp->renderMenu());
		$links = array();

		foreach($menu->query('//a[starts-with(@href, "tools.php?") or @href = "none.php"]/@href') as $href)
		{
			$links[] = $href->nodeValue;
		}

		$this::assertSame(array('tools.php?open', 'tools.php?held'), $links);
		$this::assertSame(1, $menu->query('//a[contains(@href, "?mode=main&action=tools")]')->length, 'the item keeps its own link');
	}

	public function testRenderMenuGroupPerms()
	{

		$this->req->setMode('main');
		$this->req->setAction('list');

		$adminMenu = [
			'main/list'     => ['caption' => 'Manage', 'perm' => '0'],
			'main/create'   => ['caption' => 'LAN_CREATE', 'perm' => 'P'],
			'main/prefs'    => ['caption' => 'Settings', 'perm' => 'J', 'icon' => 'fa-cog'],

			'main/custom'   => ['caption' => 'Custom Pages', 'perm' => '0', 'icon' => 'fa-asterisk'],
			'main/custom1'  => ['group' => 'main/custom', 'caption' => 'Custom Page 1', 'perm' => 'P'],
			'main/custom2'  => ['group' => 'main/custom', 'caption' => 'Custom Page 2', 'perm' => '0'],

			'other/custom'  => ['caption' => 'Other Pages', 'perm' => 'P', 'icon' => 'fa-asterisk'], // should be ignored since no access to sub-items. 			'other/custom1' => ['group' => 'other/custom', 'caption' => 'Other Page 1', 'perm' => '0'],
			'other/custom2' => ['group' => 'other/custom', 'caption' => 'Other Page 2', 'perm' => '0'],

			'misc/custom'   => ['caption' => 'Misc Pages', 'perm' => 'P', 'icon' => 'fa-asterisk'],
			'misc/custom1'  => ['group' => 'misc/custom', 'caption' => 'misc Page 1', 'perm' => '0'],
			'misc/custom2'  => ['group' => 'misc/custom', 'caption' => 'misc Page 2', 'perm' => 'P'],
		];

		// Use real setMenuData
		$this->dp->setMenuData($adminMenu);

		// Override hasRouteAccess for this test
		$this->dp->method('hasRouteAccess')
			->willReturnCallback(function ($route) use (&$access)
			{

				if(isset($access[$route]) && ((int) $access[$route] === 255))
				{
					return false;
				}

				return true;
			});

		$result = $this->dp->renderMenu(true);

		$this::assertNotEmpty($result, 'Render menu result is empty');
		$this::assertNotEmpty($result['main/create'], 'Main create menu item should be present');
		$this::assertArrayNotHasKey('main/custom', $result, 'Main custom group should not be present');
		$this::assertArrayNotHasKey('other/custom', $result, 'Other custom menu item should NOT be present');
		$this::assertNotEmpty($result['misc/custom'], 'Misc custom group should be present');
		$this::assertArrayNotHasKey('misc/custom1', $result['misc/custom']['sub'], 'Misc custom1 sub-item should not be present');
		$this::assertNotEmpty($result['misc/custom']['sub']['misc/custom2'], 'Misc custom2 sub-item should be present');


	}

	public function testRenderMenuCollapseSpellsEveryBootstrapVersion()
	{

		$this->req->setMode('main');
		$this->req->setAction('custom1');

		$this->dp->setMenuData([
			'main/custom'  => ['caption' => 'Custom Pages', 'perm' => 'P'],
			'main/custom1' => ['group' => 'main/custom', 'caption' => 'Custom Page 1', 'perm' => 'P'],
		]);

		$this->dp->method('hasRouteAccess')->willReturn(true);

		$expectedData = [
			'data-toggle'    => 'collapse',
			'data-bs-toggle' => 'collapse',
			'data-target'    => '#sub-main-custom',
			'data-bs-target' => '#sub-main-custom',
			'role'           => 'button',
			'aria-expanded'  => 'true',
		];

		$tp = e107::getParser();
		$found = $this->parserState();

		try
		{
			foreach([3 => 'collapse in', 4 => 'collapse show', 5 => 'collapse show'] as $version => $subClass)
			{
				$tp->setBootstrap($version);

				$result = $this->dp->renderMenu(true);

				$this::assertEquals($expectedData, $result['main/custom']['link_data'], 'Bootstrap ' . $version . ' link attributes');
				$this::assertSame($subClass, $result['main/custom']['sub_class'], 'Bootstrap ' . $version . ' collapse class');
			}
		}
		finally
		{
			$this->restoreParserState($found);
		}
	}

	public function testRenderMenuUserclassAccess()
	{

		$this->req->setMode('main');
		$this->req->setAction('list');


		$adminMenu = [
			'main/list'     => ['caption' => 'Manage', 'perm' => '0'],
			'main/create'   => ['caption' => 'LAN_CREATE', 'perm' => 'P'],
			'main/prefs'    => ['caption' => 'Settings', 'perm' => 'P', 'icon' => 'fa-cog'],

			'main/custom'   => ['caption' => 'Custom Pages', 'perm' => '0', 'icon' => 'fa-asterisk'],
			'main/custom1'  => ['group' => 'main/custom', 'caption' => 'Custom Page 1', 'perm' => 'P'],
			'main/custom2'  => ['group' => 'main/custom', 'caption' => 'Custom Page 2', 'perm' => 'P'],

			'other/custom'  => ['caption' => 'Other Pages', 'perm' => 'P', 'icon' => 'fa-asterisk'],
			'other/custom1' => ['group' => 'other/custom', 'caption' => 'Other Page 1', 'perm' => 'P'],
			'other/custom2' => ['group' => 'other/custom', 'caption' => 'Other Page 2', 'perm' => 'P'],

			'misc/custom'   => ['caption' => 'Misc Pages', 'perm' => 'P', 'icon' => 'fa-asterisk'],
			'misc/custom1'  => ['group' => 'misc/custom', 'caption' => 'misc Page 1', 'perm' => 'P'],
			'misc/custom2'  => ['group' => 'misc/custom', 'caption' => 'misc Page 2', 'perm' => 'P'],

			'cat/custom'   => ['caption' => 'Category Pages', 'perm' => 'P', 'icon' => 'fa-asterisk'],
			'cat/custom1'  => ['group' => 'cat/custom', 'caption' => 'Category Page 1', 'perm' => 'P'],
			'cat/custom2'  => ['group' => 'cat/custom', 'caption' => 'Category Page 2', 'perm' => 'P'],

			'treatment'         => array('caption'=> "Treatment", 'perm' => 'P', 'icon'=>'fas-syringe'),
			'treatment/day' 	=> array('group'=>'treatment', 'caption'=> "Treatment Today (Status)", 'perm' => 'P', 'icon'=>'fas-syringe'),
			'schedule/week' 	=> array('group'=>'treatment', 'caption'=> "Treatment Today (Scheduled)", 'perm' => 'P', 'icon'=>'fas-calendar-week'),

		];

		$access = [
			'main/list'     => e_UC_ADMIN,
			'main/create'   => e_UC_ADMIN,
			'main/prefs'    => e_UC_NOBODY,

			'main/custom'   => e_UC_ADMIN,
			'main/custom1'  => e_UC_ADMIN,
			'main/custom2'  => e_UC_ADMIN,

			'other/custom'  => e_UC_NOBODY,
			'other/custom1' => e_UC_NOBODY,
			'other/custom2' => e_UC_NOBODY,

			'misc/custom'   => e_UC_ADMIN,
			'misc/custom1'  => e_UC_ADMIN,
			'misc/custom2'  => e_UC_NOBODY,

			'cat/custom1'   => e_UC_NOBODY,
			'cat/custom2'   => e_UC_NOBODY,

			'treatment/day' => e_UC_ADMIN,
			'schedule/week' => e_UC_ADMIN,
		];

		// Use real setMenuData and setAccess
		$this->dp->setMenuData($adminMenu);
		$this->dp->setAccess($access);


		// Override hasRouteAccess for this test
		$this->dp->method('hasRouteAccess')
			->willReturnCallback(function ($route) use (&$access)
			{

				if(isset($access[$route]) && ((int) $access[$route] === 255))
				{
					return false;
				}

				return true;
			});

		$result = $this->dp->renderMenu(true);


		$this::assertNotEmpty($result, 'Render menu result is empty');
		$this::assertArrayNotHasKey('main/list', $result, 'Main list menu item should NOT be present');
		$this::assertNotEmpty($result['main/create'], 'Main create menu item should be present');
		$this::assertArrayNotHasKey('main/prefs', $result, 'Main prefs menu item should NOT be present');
		$this::assertArrayNotHasKey('main/custom', $result, 'Main custom menu item should NOT be present');
		$this::assertArrayNotHasKey('other/custom', $result, 'Other custom group should NOT be present');

		$this::assertArrayNotHasKey('cat/custom', $result, 'Category group should NOT be present');
		$this::assertArrayHasKey('treatment', $result, 'Treatment group should be present '); // This is failing.

		$this::assertArrayHasKey('schedule/week', $result['treatment']['sub'], 'Treatment Today (Status) should be present '); // This is failing.

		$this::assertArrayHasKey('treatment/day', $result['treatment']['sub'], 'Treatment Today (Scheduled) should be present'); // This is failing.
	}
}