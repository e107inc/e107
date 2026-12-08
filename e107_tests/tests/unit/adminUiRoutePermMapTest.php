<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A page that maps its routes to admin permissions answers for every route it serves: a route the map names answers to its
 * entry, and an action route it does not name answers to main administrators. A page with no map is checked as before.
 */
class adminUiRoutePermMapTest extends \Codeception\Test\Unit
{
	/** @var array the signed-in user's data before the test */
	private $savedUser;

	/** @var mixed the phpunit flag that stops check_class() granting every class on the command line, before the test */
	private $savedPhpunitFlag;

	/** @var array $_GET before the test, which the request writes its action into */
	private $savedGet;

	protected function _before()
	{
		require_once(e_HANDLER . 'admin_ui.php');
		require_once(__DIR__ . '/fixtures/AdminUiDefaultActionProbeFixture.php');
		require_once(__DIR__ . '/fixtures/AdminUiRoutePermMapFixture.php');

		$this->savedGet = $_GET;
		$this->savedUser = e107::getUser()->getData();
		$this->savedPhpunitFlag = isset($GLOBALS['_E107']['phpunit']) ? $GLOBALS['_E107']['phpunit'] : null;
		$GLOBALS['_E107']['phpunit'] = true;
	}

	protected function _after()
	{
		e107::getUser()->setData($this->savedUser);
		$this->restoreClassChecks();
		$_GET = $this->savedGet;
	}

	public function testARouteTheMapNamesAnswersToItsEntry()
	{
		$this->assertTrue($this->dispatcher(array('main/list' => 'X'), array('X'))->hasRouteAccess('main/list'));
		$this->assertFalse($this->dispatcher(array('main/list' => 'X'), array('Y'))->hasRouteAccess('main/list'));
	}

	public function testARouteTheMapNamesAnswersToItsEntryInEverySpellingTheDispatcherAccepts()
	{
		foreach(array('main/LIST', 'Main/list', 'main/li_st') as $route)
		{
			$this->assertTrue($this->dispatcher(array('main/list' => 'X'), array('X'))->hasRouteAccess($route), $route);
		}
	}

	public function testAnActionRouteTheMapDoesNotNameIsRefusedToADelegatedAdministrator()
	{
		$this->assertFalse($this->dispatcher(array('main/list' => 'X'), array('X'))->hasRouteAccess('main/edit'));
	}

	public function testAnActionRouteTheMapDoesNotNameIsOpenToAMainAdministrator()
	{
		$this->assertTrue($this->dispatcher(array('main/list' => 'X'), array('0'))->hasRouteAccess('main/edit'));
	}

	public function testARouteTheMapNamesWithNullIsOpenToWhoeverThePageAdmits()
	{
		$this->assertTrue($this->dispatcher(array('main/list' => 'X', 'main/edit' => null), array('Y'))->hasRouteAccess('main/edit'));
	}

	public function testARouteNamingNoActionIsNotChecked()
	{
		foreach(array('other', 'main/') as $route)
		{
			$this->assertTrue($this->dispatcher(array('main/list' => 'X'), array('Y'))->hasRouteAccess($route), $route);
		}
	}

	public function testAPageWithNoMapAnEmptyMapOrOneCodeChecksNoRoute()
	{
		foreach(array(null, array(), 'X') as $perm)
		{
			$this->assertTrue($this->dispatcher($perm, array('Y'))->hasRouteAccess('main/edit'), var_export($perm, true));
		}
	}

	public function testARequestNamingAnActionRouteTheMapDoesNotNameIsSentToTheRefusal()
	{
		$dispatcher = $this->dispatcher(array('main/edit' => 'X'), array('X'), 'list');

		$this->assertFalse($dispatcher->checkAccess());
		$this->assertSame('e403', $dispatcher->getRequest()->getAction());
	}

	public function testARequestNamingAnUnnamedActionWithNoPageIsServedAsTheDefaultAction()
	{
		$dispatcher = $this->dispatcher(array('main/list' => 'X'), array('X'), 'p7rpnopage');

		$this->assertTrue($dispatcher->checkAccess());
		$this->assertSame('list', $dispatcher->getRequest()->getAction());
	}

	public function testARequestNamingAnUnnamedActionWithNoPageIsRefusedWhenTheDefaultActionIs()
	{
		$dispatcher = $this->dispatcher(array('main/list' => 'X'), array('Y'), 'p7rpnopage');

		$this->assertFalse($dispatcher->checkAccess());
		$this->assertSame('e403', $dispatcher->getRequest()->getAction());
	}

	public function testARequestNamingAnActionWithNoPageThatTheMapRefusesIsStillRefused()
	{
		$dispatcher = $this->dispatcher(array('main/list' => 'Y', 'main/p7rpnopage' => 'X'), array('Y'), 'p7rpnopage');

		$this->assertFalse($dispatcher->checkAccess());
		$this->assertSame('e403', $dispatcher->getRequest()->getAction());
	}

	public function testARefusalOfARouteTheMapDoesNotNameRaisesANoticeNamingThePageAndTheRoute()
	{
		$dispatcher = $this->dispatcher(array('main/edit' => 'X'), array('X'), 'list');

		$notices = $this->deprecationsRaisedBy($dispatcher);

		$this->assertSame('e403', $dispatcher->getRequest()->getAction());
		$this->assertCount(1, $notices);
		$this->assertNotFalse(strpos($notices[0], 'AdminUiRoutePermMapDispatcherFixture::$perm does not name the route main/list.'), $notices[0]);
	}

	public function testARefusalByTheRoutesOwnEntryRaisesNoNotice()
	{
		$dispatcher = $this->dispatcher(array('main/list' => 'Y'), array('X'), 'list');

		$this->assertSame(array(), $this->deprecationsRaisedBy($dispatcher));
		$this->assertSame('e403', $dispatcher->getRequest()->getAction());
	}

	public function testARefusalByTheRoutesUserclassRaisesNoNotice()
	{
		$dispatcher = $this->dispatcher(array('main/edit' => 'X'), array('0'), 'list', array('main/list' => e_UC_NOBODY));

		$this->assertSame(array(), $this->deprecationsRaisedBy($dispatcher));
		$this->assertSame('e403', $dispatcher->getRequest()->getAction());
	}

	public function testALinkMenuItemTheMapDoesNotNameStillShows()
	{
		$dispatcher = $this->dispatcher(array('main/list' => 'X', 'main/named' => 'Y'), array('X'));
		$opens = new \e107\Reflection\ReflectionMethod($dispatcher, 'opensMenuItem');

		$this->assertTrue($opens->invoke($dispatcher, 'main/pending', array('caption' => 'Pending', 'uri' => 'main/list&filter=pending')));
		$this->assertTrue($opens->invoke($dispatcher, 'main/elsewhere', array('caption' => 'Elsewhere', 'url' => 'https://example.test/')));
		$this->assertFalse($opens->invoke($dispatcher, 'main/named', array('caption' => 'Named', 'url' => 'https://example.test/')));
		$this->assertFalse($opens->invoke($dispatcher, 'main/edit', array('caption' => 'Edit')));
	}

	public function testALinkMenuItemTheMapDoesNotNameStillAnswersToItsUserclass()
	{
		$dispatcher = $this->dispatcher(array('main/list' => 'X'), array('X'), 'list', array('main/pending' => e_UC_NOBODY));
		$opens = new \e107\Reflection\ReflectionMethod($dispatcher, 'opensMenuItem');

		$this->assertFalse($opens->invoke($dispatcher, 'main/pending', array('caption' => 'Pending', 'uri' => 'main/list&filter=pending')));
	}

	/**
	 * Sign in as an administrator holding the given perm codes and build the dispatcher.
	 *
	 * @param string|array|null $perm
	 * @param string[] $held perm codes the administrator holds, '0' for a main administrator
	 * @param string $action
	 * @param array $access
	 * @return AdminUiRoutePermMapDispatcherFixture
	 */
	private function dispatcher($perm, array $held, $action = 'list', array $access = array())
	{
		e107::getUser()->setData(array('user_id' => 1, 'user_admin' => 1, 'user_perms' => implode('.', $held)));

		return new AdminUiRoutePermMapDispatcherFixture($perm, $action, $access);
	}

	/**
	 * Put back the phpunit flag that stops check_class() granting every class on the command line.
	 */
	private function restoreClassChecks()
	{
		if($this->savedPhpunitFlag === null)
		{
			unset($GLOBALS['_E107']['phpunit']);
		}
		else
		{
			$GLOBALS['_E107']['phpunit'] = $this->savedPhpunitFlag;
		}
	}

	/**
	 * Run the dispatcher's access check and collect the deprecation notices it raises.
	 *
	 * @return string[]
	 */
	private function deprecationsRaisedBy(AdminUiRoutePermMapDispatcherFixture $dispatcher)
	{
		$notices = array();

		set_error_handler(function($level, $message) use (&$notices)
		{
			$notices[] = $message;

			return true;
		}, E_USER_DEPRECATED);

		try
		{
			$dispatcher->checkAccess();
		}
		finally
		{
			restore_error_handler();
		}

		return $notices;
	}
}
