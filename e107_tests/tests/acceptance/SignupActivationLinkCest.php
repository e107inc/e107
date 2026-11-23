<?php

/**
 * One unauthenticated activation request must not sign a visitor in as the main administrator.
 */
class SignupActivationLinkCest
{
	const PENDING = 'activationpending';

	const PENDING_CODE = 'Ck7mZ2qR4tW6yB1dF3hJ5lN8sV0xA9eG';

	public function _before(AcceptanceTester $I)
	{
		$I->haveSitePref('user_reg', 1);
		$I->haveSitePref('auth_method', 'e107');
		$I->haveSitePref('autologinpostsignup', 1);
	}

	public function aControlCharacterCodeDoesNotSignInTheMainAdministrator(AcceptanceTester $I)
	{
		$this->followTheLinkAndStaySignedOut($I, '%01');
	}

	public function aSpaceCodeDoesNotSignInTheMainAdministrator(AcceptanceTester $I)
	{
		$this->followTheLinkAndStaySignedOut($I, '%20');
	}

	/** The control: a pending account's own activation link signs that account in. */
	public function aPendingAccountsOwnLinkSignsItIn(AcceptanceTester $I)
	{
		$id = $I->haveMember(self::PENDING, 'activation-cest-password', array(
			'user_ban'   => 2,
			'user_sess'  => self::PENDING_CODE,
			'user_class' => '',
		));

		$I->resetAllCookies();
		$I->amOnPage('/signup.php?activate.'.$id.'.'.self::PENDING_CODE);
		$I->amOnPage('/usersettings.php');
		$I->seeInSource(self::PENDING);
		$I->assertSame('0', (string) $I->grabFromDatabase('e107_user', 'user_ban', array('user_id' => $id)),
			'a pending account must be activated by its own link');
	}

	/** The admin area must show its login form after the link, never the control panel. */
	private function followTheLinkAndStaySignedOut(AcceptanceTester $I, $code)
	{
		$I->resetAllCookies();
		$I->amOnPage('/signup.php?activate.0.'.$code);
		$I->amOnPage('/e107_admin/admin.php');
		$I->seeElement('input[name=authpass]');
		$I->dontSee(\Helper\AdminLogin::CONTROL_PANEL_MARKER);
	}
}
