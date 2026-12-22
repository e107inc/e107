<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The session table names the member each stored session is signed in as.
 */
class SessionMemberCest
{
	const MEMBER = 'sessionmember';

	public function aRequestRefusedBeforeSignInIsReadLeavesTheMemberNamed(AcceptanceTester $I)
	{
		$userId = $I->haveMember(self::MEMBER, self::MEMBER);
		$I->loginAsMember(self::MEMBER, self::MEMBER);
		$I->amOnPage('/usersettings.php');
		$I->seeNumRecords(1, 'e107_session', array('session_user' => $userId));

		$I->amOnPage('/usersettings.php?e-token=wrong');
		$I->see('Unauthorized access!');

		$I->seeNumRecords(1, 'e107_session', array('session_user' => $userId));
	}
}
