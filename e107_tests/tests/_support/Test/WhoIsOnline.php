<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

/** A member in the lists of who is online, at an address the test chooses. */
trait WhoIsOnline
{
	/** @var string relative to the app root */
	private $onlineMenuProbe = 'e107_tests_online_menu_probe.php';

	/**
	 * @param \AcceptanceTester $I
	 * @param int $id
	 * @param string $name
	 * @param string $location
	 * @return void
	 */
	private function haveMemberOnlineAt(\AcceptanceTester $I, $id, $name, $location)
	{
		$I->resetFloodProtection();
		$I->haveInDatabase('e107_online', array(
			'online_timestamp' => time(),
			'online_flag'      => 0,
			'online_user_id'   => $id.'.'.$name,
			'online_ip'        => '203.0.113.9',
			'online_location'  => $location,
			'online_pagecount' => 3,
			'online_active'    => 1,
			'online_agent'     => 'fixture',
			'online_language'  => '',
		));
	}

	/**
	 * Make the online menu with its extended list the page that amOnProbe() opens.
	 *
	 * @param \AcceptanceTester $I
	 * @return void
	 */
	private function haveOnlineMenuProbe(\AcceptanceTester $I)
	{
		$I->haveProbe($this->onlineMenuProbe, "<?php\nrequire_once(__DIR__.'/class2.php');\n{{E107_TEST_PROBE_GUARD}}\n"
			."e107::getConfig('menu')->set('online_show_memberlist_extended', 1);\n"
			."include(e_PLUGIN.'online/online_menu.php');\n");
	}
}
