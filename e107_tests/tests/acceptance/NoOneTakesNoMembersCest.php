<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * No One (class 255) takes no members on the admin routes that give an account its classes, while a real class is still given.
 *
 * @see e107_admin/userclass2.php  uclass_ui::initialPageSubmit(), the classes an account takes on verification
 * @see e107_admin/users.php  users_admin_ui::refusesClassChange() and refusesClassBatch()
 */
class NoOneTakesNoMembersCest
{
	use \Test\AdminListPosting;

	const PROBE_FILE = 'e107_tests_noone_probe.php';

	const ROUTE_INITIAL = '/e107_admin/userclass2.php?mode=main&action=initial';

	const ROUTE_LIST = '/e107_admin/users.php?mode=main&action=list';

	const ROUTE_USERCLASS = '/e107_admin/users.php?mode=main&action=userclass&id=';

	/** The users list's checkbox column. */
	const SELECTION = 'multiselect';

	const MEMBER = 'p7noonecest';

	/** A class every stock site has. */
	const REAL_CLASS = 3;

	/** e_UC_NOBODY */
	const NO_ONE = 255;

	/** @var array the initial class settings the site had */
	private $stored;

	public function _before(AcceptanceTester $I)
	{
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());
		$this->stored = $I->grabProbeJson('act=dump');
	}

	public function _after(AcceptanceTester $I)
	{
		$I->probe('act=restore&prefs='.rawurlencode(json_encode($this->stored)));
	}

	public function theInitialClassesNeverHoldNoOne(AcceptanceTester $I)
	{
		$I->loginAsDelegatedAdmin('p7nooneinit', '0');

		$I->sendPostRequest(self::ROUTE_INITIAL, array(
			'set_initial_classes' => '1',
			'init_classes'        => array(self::REAL_CLASS, self::NO_ONE),
			'init_class_stage'    => '2',
			'e-token'             => $I->grabFreshAdminToken(self::ROUTE_INITIAL),
		));

		$prefs = $I->grabProbeJson('act=dump');
		$I->assertSame((string) self::REAL_CLASS, (string) $prefs['initial_user_classes'],
			'The initial classes did not come out as the real class alone.');
	}

	public function theUserClassPageDoesNotGiveAnAccountNoOne(AcceptanceTester $I)
	{
		$memberId = $I->haveMember(self::MEMBER, self::MEMBER);
		$I->loginAsDelegatedAdmin('p7noonepage', '0');

		$this->postUserClasses($I, $memberId, array(self::NO_ONE));

		$I->assertNotContains((string) self::NO_ONE, $this->classesOf($I, $memberId), 'The account was given No One.');
	}

	public function theUserClassPageStillGivesAnAccountARealClass(AcceptanceTester $I)
	{
		$memberId = $I->haveMember(self::MEMBER, self::MEMBER);
		$I->loginAsDelegatedAdmin('p7noonepage', '0');

		$this->postUserClasses($I, $memberId, array(self::REAL_CLASS));

		$I->assertContains((string) self::REAL_CLASS, $this->classesOf($I, $memberId), 'The account was not given a real class.');
	}

	public function theBatchDoesNotGiveAnAccountNoOne(AcceptanceTester $I)
	{
		$memberId = $I->haveMember(self::MEMBER, self::MEMBER);
		$I->loginAsDelegatedAdmin('p7noonebatch', '0');

		$this->sendBatch($I, self::ROUTE_LIST, 'ucadd__user_class__'.self::NO_ONE, $memberId);
		$this->sendBatch($I, self::ROUTE_LIST, 'attach__user_class__'.self::NO_ONE, $memberId);

		$I->assertNotContains((string) self::NO_ONE, $this->classesOf($I, $memberId), 'The batch gave the account No One.');
	}

	public function theBatchStillTakesNoOneAwayFromAnAccountHoldingIt(AcceptanceTester $I)
	{
		$memberId = $I->haveMember(self::MEMBER, self::MEMBER, array('user_class' => '253,'.self::NO_ONE));
		$I->loginAsDelegatedAdmin('p7noonebatch', '0');

		$this->sendBatch($I, self::ROUTE_LIST, 'ucremove__user_class__'.self::NO_ONE, $memberId);

		$I->assertNotContains((string) self::NO_ONE, $this->classesOf($I, $memberId), 'No One could not be taken away.');
	}

	protected function tokenFor(AcceptanceTester $I, $route)
	{
		return $I->grabFreshAdminToken($route);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $memberId
	 * @param int[] $classes ticked on the user class page
	 * @return void
	 */
	private function postUserClasses(AcceptanceTester $I, $memberId, array $classes)
	{
		$route = self::ROUTE_USERCLASS.$memberId;

		$I->sendPostRequest($route, array(
			'userclass'             => $classes,
			'userid'                => $memberId,
			'etrigger_updateclass'  => '1',
			'e-token'               => $I->grabFreshAdminToken($route),
		));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $memberId
	 * @return string[]
	 */
	private function classesOf(AcceptanceTester $I, $memberId)
	{
		return explode(',', (string) $I->grabFromDatabase('e107_user', 'user_class', array('user_id' => $memberId)));
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		return <<<'PHP'
<?php
$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');

$core = e107::getConfig('core');
$core->load(null, true);
$keys = array('initial_user_classes', 'init_class_stage');

switch(isset($_GET['act']) ? $_GET['act'] : '')
{
	case 'dump':
		$prefs = array();
		foreach($keys as $key)
		{
			$prefs[$key] = $core->get($key);
		}
		echo "PROBE_OK\n".json_encode($prefs)."\n";
		break;

	case 'restore':
		$prefs = json_decode((string) $_GET['prefs'], true);
		foreach($keys as $key)
		{
			if($prefs[$key] === null)
			{
				$core->remove($key);
			}
			else
			{
				$core->set($key, $prefs[$key]);
			}
		}
		$core->save(false, true, false);
		echo "PROBE_OK\n";
		break;

	default:
		echo "PROBE_UNKNOWN_ACTION\n";
}
PHP;
	}
}
