<?php

/**
 * The members search answers only a visitor the member list answers, by memberlist_access.
 */
class UserSearchMemberlistAccessCest
{
	/** e_UC_PUBLIC, as the preference stores it. */
	const PUBLIC_CLASS = '0';

	const PASSWORD = 'Search1Member!';

	/** @var string */
	private $marker;

	public function _before(AcceptanceTester $I)
	{
		$this->marker = strtolower(uniqid('usersearch', false));
		$I->haveMember($this->marker.'member', self::PASSWORD, array(
			'user_signature' => 'Before '.$this->marker.'keyword after.',
		));
		$I->haveTheSearchSettingsOpened();
		$I->resetAllCookies();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function aGuestTheMemberListRefusesFindsNoMemberThroughTheSearch(AcceptanceTester $I)
	{
		$this->search($I);

		$I->dontSeeInSource($this->marker.'member');
	}

	public function aGuestFindsMembersOnceTheMemberListIsPublic(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('memberlist_access', self::PUBLIC_CLASS);

		$this->search($I);

		$I->see($this->marker.'member');
	}

	public function aMemberStillFindsMembersThroughTheSearch(AcceptanceTester $I)
	{
		$I->loginAsMember($this->marker.'member', self::PASSWORD);
		$this->search($I);

		$I->see($this->marker.'member');
	}

	private function search(AcceptanceTester $I)
	{
		$I->amOnPage('/search.php?q='.$this->marker.'keyword&t=user&r=0');
		$I->seeResponseCodeIs(200);
	}
}
