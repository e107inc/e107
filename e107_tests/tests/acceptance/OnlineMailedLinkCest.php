<?php

/**
 * The address a member is recorded at never holds the query of a mailed link: a code that acts for somebody, or a member's email address.
 */
class OnlineMailedLinkCest
{
	const MEMBER = 'onlinelinkmember';

	public function _before(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('track_online', 1);
		$I->haveMember(self::MEMBER, self::MEMBER);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	/**
	 * @dataProvider mailedLinks
	 */
	public function aMailedLinkIsRecordedWithoutItsQuery(AcceptanceTester $I, \Codeception\Example $link)
	{
		$this->openAsMember($I, $link['page'].'?'.$link['query']);

		$I->seeInDatabase('e107_online', array('online_user_id like' => '%.'.self::MEMBER, 'online_location like' => '%'.$link['page']));
		$I->resetAllCookies();
		$I->amOnPage('/online.php');
		$I->seeInSource("<a href='".$I->siteBasePath().$link['page']."'>");
		$I->dontSeeInSource($link['query']);
	}

	public function anotherPageIsRecordedWithItsQuery(AcceptanceTester $I)
	{
		$this->openAsMember($I, '/contact.php?from=keptquery');

		$I->resetAllCookies();
		$I->amOnPage('/online.php');
		$I->seeInSource('/contact.php?from=keptquery');
	}

	public function theUserAuditTrailKeepsNoResetCode(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('user_audit_class', 253);
		$I->haveSitePrefUntilAfter('user_audit_opts/25', 25);

		$this->openAsMember($I, '/fpw.php?fixtureauditedcode');

		$I->seeInDatabase('e107_audit_log', array('dblog_eventcode' => 'USER_25', 'dblog_remarks like' => '%/fpw.php%'));
		$I->dontSeeInDatabase('e107_audit_log', array('dblog_remarks like' => '%fixtureauditedcode%'));
	}

	/**
	 * @return array[]
	 */
	protected function mailedLinks()
	{
		return array(
			array('page' => '/fpw.php', 'query' => 'fixtureresetcode'),
			array('page' => '/signup.php', 'query' => 'activate.99999.fixtureactivationcode'),
			array('page' => '/unsubscribe.php', 'query' => 'id=fixturefields'),
			array('page' => '/usersettings.php', 'query' => 'del=fixturedeletioncode'),
		);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $address opened with no redirect followed, so it is the last address the member was at
	 */
	private function openAsMember(AcceptanceTester $I, $address)
	{
		$I->loginAsMember(self::MEMBER, self::MEMBER);
		$I->stopFollowingRedirects();
		$I->amOnPage($address);
		$I->startFollowingRedirects();
	}
}
