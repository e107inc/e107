<?php

/**
 * The administration menu's links hold the key of their entry as an address, never as markup.
 *
 * @see e_admin_dispatcher::renderMenu()
 */
class adminMenuLinkTest extends \Codeception\Test\Unit
{
	protected function _before()
	{
		require_once(e_HANDLER.'admin_ui.php');
	}

	public function testAKeyCannotEndTheLinkItIsPrintedIn()
	{
		$menu = $this->renderMenuWith(array('main/x"><b>y' => array('caption' => 'Odd')));

		$this::assertStringNotContainsString('<b>y', $menu);
		$this::assertStringContainsString('?mode=main&amp;action=x%22%3E%3Cb%3Ey"', $menu);
	}

	public function testAnOrdinaryKeyIsPrintedAsItIs()
	{
		$menu = $this->renderMenuWith(array('main/list' => array('caption' => 'Manage')));

		$this::assertStringContainsString('?mode=main&amp;action=list"', $menu);
	}

	private function renderMenuWith(array $items)
	{
		$dispatcher = (new ReflectionClass('e_admin_dispatcher'))->newInstanceWithoutConstructor();
		$dispatcher->setRequest(new e_admin_request('mode=main&action=list'));

		$adminMenu = new ReflectionProperty('e_admin_dispatcher', 'adminMenu');
		if(PHP_VERSION_ID < 80100)
		{
			$adminMenu->setAccessible(true);
		}
		$adminMenu->setValue($dispatcher, $items);

		return $dispatcher->renderMenu();
	}
}
