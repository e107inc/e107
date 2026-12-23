<?php

/**
 * "Ban" in the list of users turns away the address the member was last seen at, and "Unban" lets it in again.
 */
class MemberBanAddressCest
{
	const LIST_PAGE = '/e107_admin/users.php?mode=main&action=list';

	const ADDRESS = '203.0.113.95';

	const STORED = '0000:0000:0000:0000:0000:ffff:cb00:715f';

	public function theAddressOfABannedMemberIsRefusedUntilTheBanIsLifted(AcceptanceTester $I)
	{
		$member = $this->haveMemberSeenAt($I, self::STORED);

		$this->press($I, 'ban', $member);
		$I->seeInDatabase('e107_banlist', array('banlist_ip' => self::STORED, 'banlist_bantype' => -6));
		$this->seeAnswerTo($I, 403);

		$this->press($I, 'unban', $member);
		$I->dontSeeInDatabase('e107_banlist', array('banlist_ip' => self::STORED));
		$this->seeAnswerTo($I, 200);
	}

	public function aMemberWithoutAnAddressIsBannedByTheAccountAlone(AcceptanceTester $I)
	{
		$member = $this->haveMemberSeenAt($I, '0');

		$this->press($I, 'ban', $member);

		$I->seeInDatabase('e107_user', array('user_id' => $member, 'user_ban' => 1));
		$I->dontSeeInDatabase('e107_banlist', array('banlist_bantype' => -6));
		$I->amOnPage(self::LIST_PAGE);
		$I->seeResponseCodeIs(200);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $address as stored
	 * @return int user_id
	 */
	private function haveMemberSeenAt(AcceptanceTester $I, $address)
	{
		$name = 'banned'.uniqid();

		return (int) $I->haveMember($name, $name, array('user_ip' => $address));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $action
	 * @param int $member
	 * @return void
	 */
	private function press(AcceptanceTester $I, $action, $member)
	{
		$I->loginAsAdmin();
		$I->amOnPage(self::LIST_PAGE);
		$token = $I->grabAttributeFrom('input[name="e-token"]', 'value');
		$I->sendPostRequest(self::LIST_PAGE, array('e-token' => $token, 'useraction' => $action, 'userid' => $member));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $status what a guest from the member's address is answered
	 * @return void
	 */
	private function seeAnswerTo(AcceptanceTester $I, $status)
	{
		$I->resetAllCookies();
		$I->haveHttpHeader('X-Forwarded-For', self::ADDRESS);
		$I->amOnPage('/index.php');
		$I->deleteHeader('X-Forwarded-For');
		$I->seeResponseCodeIs($status);
	}
}
