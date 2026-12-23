<?php

/**
 * An account set to Deleted in the list of users is signed out and stays out until it is set to Active again.
 */
class DeletedAccountCest
{
	const PASSWORD = 'CorrectHorse1';

	/** USER_BOUNCED_RESET, shown as Deleted in the list of users. */
	const DELETED = 4;

	/** @var string */
	private $name;

	public function _before(AcceptanceTester $I)
	{
		$this->name = 'deleted'.uniqid();
	}

	public function anOpenSessionOfTheAccountEnds(AcceptanceTester $I)
	{
		$id = $I->haveMember($this->name, self::PASSWORD);
		$I->loginAsMember($this->name, self::PASSWORD);

		$I->updateInDatabase('e107_user', array('user_ban' => self::DELETED), array('user_id' => $id));
		$I->amOnPage('/usersettings.php');

		$this->seeSignedOut($I);
	}

	public function theAccountSignsInAgainOnceItIsActive(AcceptanceTester $I)
	{
		$id = $I->haveMember($this->name, self::PASSWORD, array('user_ban' => self::DELETED));

		$I->amOnPage('/login.php');
		$I->fillField('username', $this->name);
		$I->fillField('userpass', self::PASSWORD);
		$I->click('userlogin');
		$this->seeSignedOut($I);

		$I->updateInDatabase('e107_user', array('user_ban' => 0), array('user_id' => $id));
		$I->loginAsMember($this->name, self::PASSWORD);
	}

	public function anAdministratorWithTheAccountLosesTheAdminArea(AcceptanceTester $I)
	{
		$id = $I->loginAsDelegatedAdmin($this->name, '4.');
		$I->amOnPage('/e107_admin/users.php');
		$I->dontSeeElement('input[name=authpass]');

		$I->updateInDatabase('e107_user', array('user_ban' => self::DELETED), array('user_id' => $id));
		$I->amOnPage('/e107_admin/users.php');

		$I->seeElement('input[name=authpass]');
	}

	/**
	 * @param AcceptanceTester $I
	 * @return void
	 */
	private function seeSignedOut(AcceptanceTester $I)
	{
		$I->amOnPage('/login.php');
		$I->seeElement('input[name=userpass]');
	}
}
