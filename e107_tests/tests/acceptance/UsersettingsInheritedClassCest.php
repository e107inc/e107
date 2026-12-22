<?php

/** Joining or leaving a class on usersettings.php stores the classes the member was given, never the ones those bring with them. */
class UsersettingsInheritedClassCest
{
	const PASSWORD = 'Inherited1Member!';

	const STAFF = 31;

	/** Sits under {@see UsersettingsInheritedClassCest::STAFF}, so its members count as staff too. */
	const EDITORS = 32;

	/** Members may join and leave this one themselves. */
	const NEWSLETTER = 33;

	public function _before(AcceptanceTester $I)
	{
		$I->haveUserClass(self::STAFF, 'fixture_staff', 0, '0,'.self::STAFF);
		$I->haveUserClass(self::EDITORS, 'fixture_editors', self::STAFF, '0,'.self::STAFF.','.self::EDITORS);
		$I->haveUserClass(self::NEWSLETTER, 'fixture_newsletter', 0, '0,'.self::NEWSLETTER);
		$I->updateInDatabase('e107_userclass_classes', array('userclass_editclass' => 253), array('userclass_id' => self::NEWSLETTER));
	}

	public function joiningAClassStoresNoParentOfTheMembersOwnClass(AcceptanceTester $I)
	{
		$I->assertSame(array(self::EDITORS, self::NEWSLETTER),
			$this->classesAfterSaving($I, 'classjoiner', array(self::EDITORS), array(self::NEWSLETTER)));
	}

	public function leavingAClassStoresNoParentOfTheMembersOwnClass(AcceptanceTester $I)
	{
		$I->assertSame(array(self::EDITORS),
			$this->classesAfterSaving($I, 'classleaver', array(self::EDITORS, self::NEWSLETTER), array('')));
	}

	public function aParentClassTheMemberWasGivenStays(AcceptanceTester $I)
	{
		$I->assertSame(array(self::STAFF, self::EDITORS, self::NEWSLETTER),
			$this->classesAfterSaving($I, 'classkeeper', array(self::STAFF, self::EDITORS), array(self::NEWSLETTER)));
	}

	public function aMemberOfNoClassJoinsOne(AcceptanceTester $I)
	{
		$I->assertSame(array(self::NEWSLETTER),
			$this->classesAfterSaving($I, 'classnewcomer', array(), array(self::NEWSLETTER)));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name
	 * @param int[] $given the classes an administrator gave the member
	 * @param array $ticked what the form's class boxes send
	 * @return int[] the classes stored for the member after they save the form, in order
	 */
	private function classesAfterSaving(AcceptanceTester $I, $name, array $given, array $ticked)
	{
		$id = $I->haveMember($name, self::PASSWORD, array('user_class' => implode(',', $given)));
		$I->loginAsMember($name, self::PASSWORD);
		$I->amOnPage('/usersettings.php');
		$I->seeElement("input[name='class[]']");
		$I->saveUserSettings($name.'@example.com', array('class' => $ticked));

		$stored = array_map('intval', explode(',', $I->grabFromDatabase('e107_user', 'user_class', array('user_id' => $id))));
		sort($stored);

		return $stored;
	}
}
