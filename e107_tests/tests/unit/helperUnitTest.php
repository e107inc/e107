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
 * A unit test's failed sign-ins and the ban they end in go when it ends ({@see \Helper\Unit::_after()}).
 */
class helperUnitTest extends \Codeception\Test\Unit
{
	use \Test\CorePrefs;

	const LIMIT = 3;

	public function testFailedSignInsAndTheirBanEndWithTheTest()
	{
		$restorePrefs = $this->withCorePrefs(array(
			'autoban'            => 1,
			'failed_login_limit' => self::LIMIT,
			'ban_durations'      => array(eIPHandler::BAN_TYPE_LOGINS => 1),
		));

		try
		{
			for($try = 0; $try <= self::LIMIT; $try++)
			{
				$login = new userlogin();
				$this->assertFalse($login->login('no-such-member', 'wrong', 0, '', true));
			}
		}
		finally
		{
			$restorePrefs();
		}

		$this->assertFalse($this->isAllowedIn(), 'the failed sign-ins have to end in a ban for this test to say anything');

		$this->getModule('\Helper\Unit')->_after($this);

		$this->assertTrue($this->isAllowedIn(), 'the ban outlived the test');
		$this->assertSame(0, $this->signInRecords(), 'the records of the failed sign-ins outlived the test');
	}

	/**
	 * @return bool what e107 asks before it takes a sign-in, without the exit
	 */
	private function isAllowedIn()
	{
		return e107::getIPHandler()->checkBan("banlist_ip='".e107::getIPHandler()->getIP()."'", false, true);
	}

	/**
	 * @return int
	 */
	private function signInRecords()
	{
		return (int) e107::getDb()->count('generic', '(*)', "WHERE gen_type IN ('failed_login','auto_banned') AND gen_ip='".e107::getIPHandler()->getIP()."'");
	}
}
