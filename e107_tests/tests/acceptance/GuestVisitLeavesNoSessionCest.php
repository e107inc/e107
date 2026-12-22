<?php

use GuzzleHttp\Client;
use Helper\ProbeGuard;

/**
 * A visitor who only reads leaves nothing in the session storage.
 *
 * @see https://github.com/e107inc/e107/issues/5262
 */
class GuestVisitLeavesNoSessionCest
{
	const PROBE_FILE = 'e107_tests_guest_session_probe.php';

	public function _before(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('session_save_method', 'db');
		$I->haveProbe(self::PROBE_FILE, <<<'PHP'
<?php
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
$_SESSION['guest_visit_probe'] = 1;
echo "PROBE_OK\n".json_encode(e107::getDb()->createQueryBuilder()->from('session')->count());
PHP
		);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function aGuestWhoReadsAPageStoresNoSession(AcceptanceTester $I)
	{
		$I->grabProbeJson();
		$before = $I->grabProbeJson();

		$this->visit($I, self::PROBE_FILE.'?'.ProbeGuard::query());
		$I->assertSame($before + 1, $I->grabProbeJson(), 'precondition: a new visitor whose session holds something is counted');

		$this->visit($I, 'news.php');
		$this->visit($I, 'contact.php', array('Cookie' => 'PHPSESSID='.str_repeat('a', 32)));
		$I->assertSame($before + 1, $I->grabProbeJson(), 'a visit that stored nothing left a session behind');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $page
	 * @param array $headers sent with the request, which carries no cookie but one named here
	 */
	private function visit(AcceptanceTester $I, $page, array $headers = array())
	{
		$I->executeInGuzzle(function (Client $client) use ($page, $headers)
		{
			$client->request('GET', $page, array('cookies' => false, 'http_errors' => false, 'headers' => $headers));
		});
	}
}
