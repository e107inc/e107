<?php

/**
 * Searching a member's forum posts on userposts.php answers only a visitor the member list answers, or the member themself.
 */
class UserpostsForumSearchMemberlistAccessCest
{
	/** e_UC_PUBLIC, as the preference stores it. */
	const PUBLIC_CLASS = '0';

	/** e_UC_MEMBER, as the preference stores it and as a new install ships it. */
	const MEMBER_CLASS = '253';

	/** e_UC_ADMIN, as the preference stores it. */
	const ADMIN_CLASS = '254';

	const PASSWORD = 'Userposts1Member!';

	/** @var string */
	private $name;

	/** @var int */
	private $memberId;

	public function _before(AcceptanceTester $I)
	{
		$this->name = strtolower(uniqid('userposts', false)).'member';
		$this->memberId = $I->haveMember($this->name, self::PASSWORD);
		$I->resetAllCookies();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->deleteHeader('Sec-Fetch-Site');
		$I->restoreSitePrefs();
	}

	public function aGuestTheMemberListRefusesGetsNothingOfAMemberFromTheForumSearch(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('memberlist_access', self::MEMBER_CLASS);

		$this->searchTheMembersForumPosts($I);

		$I->dontSeeInSource($this->name);
	}

	public function aGuestSearchesAMembersForumPostsOnceTheMemberListIsPublic(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('memberlist_access', self::PUBLIC_CLASS);

		$this->searchTheMembersForumPosts($I);

		$I->see('All Forum Posts for '.$this->name);
	}

	public function aMemberTheMemberListRefusesStillSearchesTheirOwnForumPosts(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('memberlist_access', self::ADMIN_CLASS);
		$I->loginAsMember($this->name, self::PASSWORD);

		$this->searchTheMembersForumPosts($I);

		$I->see('All Forum Posts for '.$this->name);
	}

	/**
	 * @return void
	 */
	private function searchTheMembersForumPosts(AcceptanceTester $I)
	{
		$I->haveHttpHeader('Sec-Fetch-Site', 'same-origin');
		$I->sendPostRequest('/userposts.php?0.forums.'.$this->memberId, array('fsearch' => '1', 'f_query' => ''));
		$I->seeResponseCodeIs(200);
	}
}
