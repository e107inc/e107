<?php

/** The user list's Resend control acts only on an account awaiting activation. */
class UsersAdminResendActivationCest
{
	const ROUTE_USERS = '/e107_admin/users.php?mode=main&action=list';

	const PASSWORD = 'resend-pending-only-password';

	const CODE = 'Rz3kP8wQ1mT6vB0nH4jL7sX2cF5gD9aE';

	const REFUSED = 'is not awaiting activation';

	public function _before(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('signup_option_password', 0);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function aResendToABannedAccountIsRefused(AcceptanceTester $I)
	{
		$this->resendIsRefused($I, 'resendbanned', 1);
	}

	public function aResendToABouncedAccountIsRefused(AcceptanceTester $I)
	{
		$this->resendIsRefused($I, 'resendbounced', 3);
	}

	/** The control: an account awaiting activation still gets a new password and its link. */
	public function aResendToAnAccountAwaitingActivationStillRuns(AcceptanceTester $I)
	{
		$id = $I->haveMember('resendpending', self::PASSWORD, array('user_ban' => 2, 'user_sess' => self::CODE));
		$password = $I->grabFromDatabase('e107_user', 'user_password', array('user_id' => $id));

		$this->resend($I, $id);

		$I->assertNotSame($password, $I->grabFromDatabase('e107_user', 'user_password', array('user_id' => $id)));
		$I->dontSee(self::REFUSED);
	}

	/** With auto-generated passwords a resend replaces the password before it mails the link, so a refused one leaves it as it was. */
	private function resendIsRefused(AcceptanceTester $I, $name, $ban)
	{
		$id = $I->haveMember($name, self::PASSWORD, array('user_ban' => $ban, 'user_sess' => self::CODE));
		$password = $I->grabFromDatabase('e107_user', 'user_password', array('user_id' => $id));

		$this->resend($I, $id);

		$I->assertSame($password, $I->grabFromDatabase('e107_user', 'user_password', array('user_id' => $id)));
		$I->see(self::REFUSED);
	}

	/** Press the row's Resend control on $id as the main administrator. */
	private function resend(AcceptanceTester $I, $id)
	{
		$I->loginAsAdmin();
		$I->amOnPage(self::ROUTE_USERS);
		$I->sendPostRequest(self::ROUTE_USERS, array(
			'etrigger_resend' => $id,
			'e-token'         => $I->grabToken(),
		));
	}
}
