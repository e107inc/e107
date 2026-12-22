<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The address a member is recorded at keeps the page they are on, and never the security token that was in it.
 */
class OnlineLocationTokenCest
{
	const MEMBER = 'onlinetokenmember';

	public function _before(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('track_online', 1);
		$I->haveMember(self::MEMBER, self::MEMBER);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function theOnlinePageLinksToAMembersPageWithoutTheirToken(AcceptanceTester $I)
	{
		$token = $this->openAPageByATokenLink($I);

		$I->resetAllCookies();
		$I->amOnPage('/online.php');

		$I->seeInSource('/contact.php?from=menu');
		$I->dontSeeInSource($token);
		$I->dontSeeInDatabase('e107_online', array('online_location like' => '%'.$token.'%'));
	}

	public function theDashboardShowsAnotherAdministratorNoToken(AcceptanceTester $I)
	{
		$token = $this->openAPageByATokenLink($I);

		$I->resetAllCookies();
		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/admin.php');

		$I->seeInSource('/contact.php?from=menu');
		$I->dontSeeInSource($token);
	}

	public function theUserAuditTrailKeepsNoToken(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('user_audit_class', 253);
		$I->haveSitePrefUntilAfter('user_audit_opts/25', 25);

		$token = $this->openAPageByATokenLink($I);

		$I->seeInDatabase('e107_audit_log', array('dblog_eventcode' => 'USER_25', 'dblog_remarks like' => '%/contact.php?from=menu%'));
		$I->dontSeeInDatabase('e107_audit_log', array('dblog_remarks like' => '%'.$token.'%'));
	}

	/**
	 * @param AcceptanceTester $I
	 * @return string the token the member's session is guarded by
	 */
	private function openAPageByATokenLink(AcceptanceTester $I)
	{
		$I->loginAsMember(self::MEMBER, self::MEMBER);
		$I->amOnPage('/usersettings.php');
		$token = $I->grabToken();
		$I->assertNotEmpty($token);

		$I->amOnPage('/contact.php?from=menu&e-token='.$token);

		return $token;
	}
}
