<?php

/**
 * A visitor the member list refuses may open their own profile, and posting the list form there does not list the members.
 */
class UserListOwnProfileAddressCest
{
	/** e_UC_PUBLIC, as the preference stores it. */
	const PUBLIC_CLASS = '0';

	/** e_UC_MEMBER, as the preference stores it and as a new install ships it. */
	const MEMBER_CLASS = '253';

	/** e_UC_ADMIN, as the preference stores it. */
	const ADMIN_CLASS = '254';

	const PASSWORD = 'OwnProfile1Member!';

	const REFUSAL = 'You do not have access to view this page.';

	/** @var string */
	private $marker;

	/** @var int */
	private $memberId;

	public function _before(AcceptanceTester $I)
	{
		$this->marker = strtolower(uniqid('ownprofile', false));
		$this->memberId = $I->haveMember($this->marker.'member', self::PASSWORD);
		$I->haveMember($this->marker.'other', self::PASSWORD);
		$I->resetAllCookies();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->deleteHeader('Sec-Fetch-Site');
		$I->restoreSitePrefs();
	}

	public function aGuestTheMemberListRefusesGetsNoListByPostingItToTheirOwnProfileAddress(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('memberlist_access', self::MEMBER_CLASS);

		$this->postTheListForm($I, '/user.php?id.0');

		$I->dontSeeInSource($this->marker.'other');
	}

	public function aGuestGetsTheListFromThatPostOnceTheMemberListIsPublic(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('memberlist_access', self::PUBLIC_CLASS);

		$this->postTheListForm($I, '/user.php?id.0');

		$I->see($this->marker.'other');
	}

	public function aGuestTheMemberListRefusesIsRefusedTheProfileOfUserZero(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('memberlist_access', self::MEMBER_CLASS);

		$I->amOnPage('/user.php?id.0');

		$I->see(self::REFUSAL);
	}

	public function aMemberTheMemberListRefusesGetsNoListByPostingItToTheirOwnProfileAddress(AcceptanceTester $I)
	{
		$this->signInWithTheMemberListOpenTo($I, self::ADMIN_CLASS);

		$this->postTheListForm($I, '/user.php?id.'.$this->memberId);

		$I->dontSeeInSource($this->marker.'other');
	}

	public function aMemberTheMemberListAdmitsGetsTheListFromThatPost(AcceptanceTester $I)
	{
		$this->signInWithTheMemberListOpenTo($I, self::MEMBER_CLASS);

		$this->postTheListForm($I, '/user.php?id.'.$this->memberId);

		$I->see($this->marker.'other');
	}

	public function aMemberTheMemberListRefusesStillOpensTheirOwnProfile(AcceptanceTester $I)
	{
		$this->signInWithTheMemberListOpenTo($I, self::ADMIN_CLASS);

		$I->amOnPage('/user.php?id.'.$this->memberId);

		$this->seeTheirOwnProfile($I);
	}

	public function aMemberTheMemberListRefusesOpensTheirOwnProfileThroughSelf(AcceptanceTester $I)
	{
		$this->signInWithTheMemberListOpenTo($I, self::ADMIN_CLASS);

		$I->amOnPage('/user.php?self');

		$this->seeTheirOwnProfile($I);
	}

	public function aMemberTheMemberListRefusesStillOpensTheirOwnProfileWhenAnotherFormIsPostedThere(AcceptanceTester $I)
	{
		$this->signInWithTheMemberListOpenTo($I, self::ADMIN_CLASS);

		$this->postSameOrigin($I, '/user.php?id.'.$this->memberId, array('subject' => $this->marker));

		$this->seeTheirOwnProfile($I);
	}

	/**
	 * @param string $class the memberlist_access preference, as it stores it
	 * @return void
	 */
	private function signInWithTheMemberListOpenTo(AcceptanceTester $I, $class)
	{
		$I->haveSitePrefUntilAfter('memberlist_access', $class);
		$I->loginAsMember($this->marker.'member', self::PASSWORD);
	}

	/**
	 * @param string $address where the list form is posted instead of the member list's own address
	 * @return void
	 */
	private function postTheListForm(AcceptanceTester $I, $address)
	{
		$this->postSameOrigin($I, $address, array('records' => '50', 'order' => 'DESC'));
	}

	/**
	 * @param string $address
	 * @param array<string, string> $fields
	 * @return void
	 */
	private function postSameOrigin(AcceptanceTester $I, $address, array $fields)
	{
		$I->haveHttpHeader('Sec-Fetch-Site', 'same-origin');
		$I->sendPostRequest($address, $fields);
		$I->seeResponseCodeIs(200);
	}

	/**
	 * @return void
	 */
	private function seeTheirOwnProfile(AcceptanceTester $I)
	{
		$I->seeResponseCodeIs(200);
		$I->dontSee(self::REFUSAL);
		$I->see('Member Profile');
	}
}
