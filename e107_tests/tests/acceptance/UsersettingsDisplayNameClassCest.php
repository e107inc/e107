<?php

/** usersettings.php takes a new display name only from a member its form offers the box to: one displayname_class covers, or anybody on a site where people sign in by email alone. */
class UsersettingsDisplayNameClassCest
{
	const PASSWORD = 'Display1Member!';

	const CHOSEN = 'Chosen Name';

	/** @var int */
	private $userId;

	public function _before(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('allowEmailLogin', 2);
		$this->userId = $I->haveMember('displayname', self::PASSWORD);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function aMemberTheClassLeavesOutKeepsTheirDisplayName(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('displayname_class', 255);

		$this->saveDisplayName($I);

		$this->seeStored($I, 'displayname');
	}

	public function aMemberTheClassCoversChangesTheirDisplayName(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('displayname_class', 253);

		$this->saveDisplayName($I);

		$this->seeStored($I, self::CHOSEN);
	}

	public function anyMemberChangesTheirDisplayNameWhereSignInIsByEmailAlone(AcceptanceTester $I)
	{
		$I->loginAsMember('displayname', self::PASSWORD);
		$I->haveSitePrefUntilAfter('displayname_class', 255);
		$I->haveSitePrefUntilAfter('allowEmailLogin', 1);

		$I->saveUserSettings('displayname@example.com', array('username' => self::CHOSEN));

		$this->seeStored($I, self::CHOSEN);
	}

	private function saveDisplayName(AcceptanceTester $I)
	{
		$I->loginAsMember('displayname', self::PASSWORD);
		$I->saveUserSettings('displayname@example.com', array('username' => self::CHOSEN));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $displayName
	 */
	private function seeStored(AcceptanceTester $I, $displayName)
	{
		$I->assertSame($displayName, $I->grabFromDatabase('e107_user', 'user_name', array('user_id' => $this->userId)));
		$I->assertSame('0', (string) $I->grabFromDatabase('e107_user', 'user_hideemail', array('user_id' => $this->userId)),
			'the rest of the form was not saved, so the display name proves nothing');
	}
}
