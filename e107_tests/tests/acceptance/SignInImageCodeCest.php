<?php

/**
 * With an image code on the sign-in form, nothing is said about a password until the code is right, whichever authentication method checks the password.
 */
class SignInImageCodeCest
{
	const NAME = 'imagecodecest';

	const PASSWORD = 'image-code-cest-password';

	public function _before(AcceptanceTester $I)
	{
		$I->resetFloodProtection();
		$I->haveMember(self::NAME, self::PASSWORD);
		$I->haveSitePrefUntilAfter('logcode', 1);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->dropPluginInstall('alt_auth');
		$I->dropPluginProbe();
	}

	public function aWrongCodeGetsOneAnswerWhateverThePassword(AcceptanceTester $I)
	{
		$this->seeOnlyTheCodeRefused($I);
	}

	public function aWrongCodeGetsOneAnswerWhenAltAuthChecksPasswordsHere(AcceptanceTester $I)
	{
		$I->havePluginInstalled('alt_auth');
		$I->haveSitePrefUntilAfter('auth_method', 'e107');

		foreach(array(0, 1) as $tryAnotherMethod)
		{
			$I->haveSitePrefUntilAfter('auth_badpassword', $tryAnotherMethod);
			$this->seeOnlyTheCodeRefused($I);
		}
	}

	/**
	 * @param AcceptanceTester $I
	 * @return void
	 */
	private function seeOnlyTheCodeRefused(AcceptanceTester $I)
	{
		foreach(array(self::PASSWORD, 'not-the-password') as $password)
		{
			$I->resetAllCookies();
			$I->sendPostRequest('/login.php', array(
				'username'    => self::NAME,
				'userpass'    => $password,
				'userlogin'   => 'Sign In',
				'rand_num'    => 'no-such-code',
				'code_verify' => 'wrong',
			));
			$I->see('Incorrect code entered');
			$I->dontSee("details don't match");
		}
	}
}
