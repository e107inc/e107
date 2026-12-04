<?php

/**
 * The flood check adds a ban only from the request that flags the address, once per counting window, and answers 429;
 * a banned address is answered 403, and a feed fetched through its SEF address is not counted.
 */
class FloodBanCest
{
	public function aRequestOverTheThresholdAddsNoBanWhenItsAddressIsAlreadyFlagged(AcceptanceTester $I)
	{
		$stored = '0000:0000:0000:0000:0000:ffff:cb00:7153';
		$this->haveOnlineRow($I, '0', $stored, 150, 1, time());

		$this->requestAsGuestFrom($I, '203.0.113.83');

		$I->seeInDatabase('e107_online', array('online_ip' => $stored, 'online_pagecount' => 151));
		$I->seeNumRecords(0, 'e107_banlist', array('banlist_ip' => $stored));
	}

	public function theRequestThatFlagsTheAddressAddsTheBanAndStops(AcceptanceTester $I)
	{
		$stored = '0000:0000:0000:0000:0000:ffff:cb00:7154';
		$this->haveOnlineRow($I, '0', $stored, 150, 0, time());

		$this->requestAsGuestFrom($I, '203.0.113.84');

		$I->seeResponseCodeIs(429);
		$I->assertSame('', trim($I->grabPageSource()));
		$I->seeNumRecords(1, 'e107_banlist', array('banlist_ip' => $stored));
		$I->seeInDatabase('e107_online', array('online_ip' => $stored, 'online_flag' => 1));
	}

	public function aRequestNearTheThresholdIsWarnedWith429(AcceptanceTester $I)
	{
		$stored = '0000:0000:0000:0000:0000:ffff:cb00:715a';
		$this->haveOnlineRow($I, '0', $stored, 95, 0, time());

		$this->requestAsGuestFrom($I, '203.0.113.90');

		$I->seeResponseCodeIs(429);
		$I->see('The flood protection on this site has been activated');
		$I->seeNumRecords(0, 'e107_banlist', array('banlist_ip' => $stored));
	}

	public function theNextRequestFromABannedAddressIsRefusedWith403(AcceptanceTester $I)
	{
		$this->haveOnlineRow($I, '0', '0000:0000:0000:0000:0000:ffff:cb00:715b', 150, 0, time());
		$this->requestAsGuestFrom($I, '203.0.113.91');

		$this->requestAsGuestFrom($I, '203.0.113.91');

		$I->seeResponseCodeIs(403);
	}

	public function aFeedFetchedThroughItsSefAddressIsNotCounted(AcceptanceTester $I)
	{
		$this->seeTheFeedServedUncounted($I, '203.0.113.92', '0000:0000:0000:0000:0000:ffff:cb00:715c', '/feed/news/rss');
	}

	public function aFeedAddressOnlyItsPathMatchesIsNotCountedEither(AcceptanceTester $I)
	{
		$this->seeTheFeedServedUncounted($I, '203.0.113.94', '0000:0000:0000:0000:0000:ffff:cb00:715e', '/feed/news/rss?utm_source=reader');
	}

	public function aSefPageWithoutTheExemptionIsStillCounted(AcceptanceTester $I)
	{
		$stored = '0000:0000:0000:0000:0000:ffff:cb00:715d';
		$this->haveOnlineRow($I, '0', $stored, 10, 0, time());

		$this->requestAsGuestFrom($I, '203.0.113.93', '/feed');

		$I->seeInDatabase('e107_online', array('online_ip' => $stored, 'online_pagecount' => 11));
	}

	public function aNewCountingWindowClearsTheFlag(AcceptanceTester $I)
	{
		$stored = '0000:0000:0000:0000:0000:ffff:cb00:7155';
		$this->haveOnlineRow($I, '0', $stored, 10, 1, time() - 600);

		$this->requestAsGuestFrom($I, '203.0.113.85');

		$I->seeInDatabase('e107_online', array('online_ip' => $stored, 'online_pagecount' => 1, 'online_flag' => 0));
	}

	public function aMembersNewCountingWindowClearsTheFlag(AcceptanceTester $I)
	{
		$member = $this->haveLoggedInMember($I, 'floodwindow');
		$this->haveOnlineRow($I, $member, '0000:0000:0000:0000:0000:ffff:cb00:7156', 10, 1, time() - 600);

		$this->requestFrom($I, '203.0.113.86');

		$I->seeInDatabase('e107_online', array('online_user_id' => $member, 'online_pagecount' => 1, 'online_flag' => 0));
	}

	public function aMemberAlreadyFlaggedAtTheSameAddressAddsNoBan(AcceptanceTester $I)
	{
		$member = $this->haveLoggedInMember($I, 'floodstayer');
		$stored = '0000:0000:0000:0000:0000:ffff:cb00:7159';
		$this->haveOnlineRow($I, $member, $stored, 250, 1, time());

		$this->requestFrom($I, '203.0.113.89');

		$I->seeInDatabase('e107_online', array('online_user_id' => $member, 'online_pagecount' => 251));
		$I->seeNumRecords(0, 'e107_banlist', array('banlist_ip' => $stored));
	}

	public function aMemberFlaggedAtOneAddressIsBannedAtTheNextOne(AcceptanceTester $I)
	{
		$member = $this->haveLoggedInMember($I, 'floodmover');
		$this->haveOnlineRow($I, $member, '0000:0000:0000:0000:0000:ffff:cb00:7157', 250, 1, time());

		$this->requestFrom($I, '203.0.113.88');

		$I->assertSame('', trim($I->grabPageSource()));
		$I->seeNumRecords(1, 'e107_banlist', array('banlist_ip' => '0000:0000:0000:0000:0000:ffff:cb00:7158'));
	}

	/**
	 * An online row for the visitor, as eIPHandler stores the address.
	 *
	 * @param AcceptanceTester $I
	 * @param string $userId    '0' for a guest, or the member's "id.name"
	 * @param string $stored    the address in its stored form
	 * @param int    $pagecount hits counted in the window
	 * @param int    $flag      online_flag
	 * @param int    $since     when the window started
	 * @return void
	 */
	private function haveOnlineRow(AcceptanceTester $I, $userId, $stored, $pagecount, $flag, $since)
	{
		$I->haveInDatabase('e107_online', array(
			'online_timestamp' => $since,
			'online_flag'      => $flag,
			'online_user_id'   => $userId,
			'online_ip'        => $stored,
			'online_location'  => '/index.php',
			'online_pagecount' => $pagecount,
			'online_active'    => 0,
			'online_agent'     => '',
			'online_language'  => 'en',
		));
	}

	/**
	 * A member logged in through the form, with the online row the login wrote taken away.
	 *
	 * @param AcceptanceTester $I
	 * @param string $name
	 * @return string the member's online_user_id
	 */
	private function haveLoggedInMember(AcceptanceTester $I, $name)
	{
		$id = $I->haveMember($name, $name.'-password');
		$I->loginAsMember($name, $name.'-password');

		$member = $id.'.'.$name;
		$I->getDbModule()->_getDbh()
			->prepare('DELETE FROM e107_online WHERE online_user_id = ?')
			->execute(array($member));

		return $member;
	}

	/**
	 * Fetches the feed at $page from an address already over the ban threshold, which is served, counted no further and not banned.
	 *
	 * @param AcceptanceTester $I
	 * @param string $address the address the harness forwards the request for
	 * @param string $stored the same address as e107_online stores it
	 * @param string $page
	 * @return void
	 */
	private function seeTheFeedServedUncounted(AcceptanceTester $I, $address, $stored, $page)
	{
		$this->haveOnlineRow($I, '0', $stored, 150, 0, time());

		$this->requestAsGuestFrom($I, $address, $page);

		$I->seeResponseCodeIs(200);
		$I->seeInSource('<rss');
		$I->seeInDatabase('e107_online', array('online_ip' => $stored, 'online_pagecount' => 150));
		$I->seeNumRecords(0, 'e107_banlist', array('banlist_ip' => $stored));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $address the address the harness forwards the request for
	 * @param string $page
	 * @return void
	 */
	private function requestAsGuestFrom(AcceptanceTester $I, $address, $page = '/index.php')
	{
		$I->resetAllCookies();
		$this->requestFrom($I, $address, $page);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $address the address the harness forwards the request for
	 * @param string $page
	 * @return void
	 */
	private function requestFrom(AcceptanceTester $I, $address, $page = '/index.php')
	{
		$I->haveHttpHeader('X-Forwarded-For', $address);
		$I->amOnPage($page);
		$I->unsetHttpHeader('X-Forwarded-For');
	}
}
