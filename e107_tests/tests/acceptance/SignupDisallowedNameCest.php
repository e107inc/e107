<?php

/** Signup keeps words on the disallowed list out of the name a member is shown under, whichever way displayname_class is set. */
class SignupDisallowedNameCest
{
	const PASSWORD = 'Disallowed1Name!';

	const DISALLOWED = 'reservedword';

	const EVERYONE = 0;
	const MEMBERS = 253;
	const NOBODY = 255;

	public function _before(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('signup_disallow_text', self::DISALLOWED);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function aDisallowedLoginNameIsRefusedWhereMembersChooseADisplayName(AcceptanceTester $I)
	{
		$this->signUp($I, self::MEMBERS, self::DISALLOWED.'one');

		$I->dontSeeInDatabase('e107_user', array('user_loginname' => self::DISALLOWED.'one'));
		$I->seeInSource("name='loginname'");
	}

	public function aDisallowedLoginNameIsRefusedWhereNobodyChoosesADisplayName(AcceptanceTester $I)
	{
		$this->signUp($I, self::NOBODY, self::DISALLOWED.'two');

		$I->dontSeeInDatabase('e107_user', array('user_loginname' => self::DISALLOWED.'two'));
	}

	public function anotherLoginNameBecomesTheDisplayName(AcceptanceTester $I)
	{
		$this->signUp($I, self::MEMBERS, 'allowedname');

		$I->seeInDatabase('e107_user', array('user_loginname' => 'allowedname', 'user_name' => 'allowedname'));
	}

	public function aDisplayNameSignupAskedForIsKept(AcceptanceTester $I)
	{
		$this->signUp($I, self::EVERYONE, 'allowedlogin', array('username' => 'Allowed Display'));

		$I->seeInDatabase('e107_user', array('user_loginname' => 'allowedlogin', 'user_name' => 'Allowed Display'));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $chooses displayname_class
	 * @param string $name login name
	 * @param array $more further fields to send
	 */
	private function signUp(AcceptanceTester $I, $chooses, $name, array $more = array())
	{
		$I->haveSitePrefUntilAfter('displayname_class', $chooses);
		$I->signUpOnOpenSite($name, self::PASSWORD, $more);
	}
}
