<?php

/**
 * A banner client signs in on banner.php and sees their statistics there.
 */
class BannerClientStatsCest
{
	const LOGIN = 'statsclient';
	const PASSWORD = 'statspass';
	const EMPTY_TO_THE_DATABASE = array('', "\xE2\x80\x8B");

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('banner');
		$I->writeAppFile('e107_themes/'.\Helper\Acceptance::INSTALL_SITETHEME.'/templates/banner/banner_template.php', <<<'PHP'
<?php
$BANNER_LOGIN_TABLE = "<form method='post' action='".e_SELF."'>{BANNER_LOGIN_TABLE_LOGIN}{BANNER_LOGIN_TABLE_PASSW}{BANNER_LOGIN_TABLE_SUBMIT}</form>";
$BANNER_TABLE_START = '<table>';
$BANNER_TABLE = '<tr><td>{BANNER_TABLE_ACTIVE}</td><td>{BANNER_TABLE_STARTDATE} {BANNER_TABLE_ENDDATE}</td></tr>';
$BANNER_TABLE_END = '</table>';
PHP
		);

		$I->haveInDatabase('e107_banner', \Test\Rows::banner(array(
			'banner_clientname'     => 'Stats client',
			'banner_clientlogin'    => self::LOGIN,
			'banner_clientpassword' => self::PASSWORD,
			'banner_campaign'       => 'stats',
		)));
	}

	public function _after(AcceptanceTester $I)
	{
		$I->dropPluginInstall('banner');
		$I->dropPluginProbe();
	}

	public function aWrongClientLoginIsToldSo(AcceptanceTester $I)
	{
		$this->signIn($I, self::LOGIN, 'not the password');

		$this->seeRefused($I);
		$I->dontSee('PAGE_NAME');
	}

	public function aBlankSignInIsRefused(AcceptanceTester $I)
	{
		$this->seeEveryBlankRefused($I, null, null);
	}

	public function aClientLoginWithNoPasswordIsRefused(AcceptanceTester $I)
	{
		$I->haveInDatabase('e107_banner', \Test\Rows::banner(array(
			'banner_clientname'  => 'Passwordless client',
			'banner_clientlogin' => 'passwordless',
			'banner_campaign'    => 'passwordless',
		)));

		$this->seeEveryBlankRefused($I, 'passwordless', null);
	}

	public function aClientPasswordWithNoLoginIsRefused(AcceptanceTester $I)
	{
		$I->haveInDatabase('e107_banner', \Test\Rows::banner(array(
			'banner_clientname'     => 'Loginless client',
			'banner_clientpassword' => 'loginlesspass',
			'banner_campaign'       => 'loginless',
		)));

		$this->seeEveryBlankRefused($I, null, 'loginlesspass');
	}

	public function aSignedInClientSeesTheStatisticsLabels(AcceptanceTester $I)
	{
		$this->signIn($I, self::LOGIN, self::PASSWORD);

		$I->see('Visibility Yes');
		$I->see('Start Not applicable');
		$I->see('End Not applicable');
		$I->dontSee('LAN_VISIBILITY');
		$I->dontSee('LAN_START');
		$I->dontSee('LAN_END');
		$I->dontSee('PAGE_NAME');
	}

	private function signIn(AcceptanceTester $I, $login, $password)
	{
		$I->resetAllCookies();
		$I->amOnPage('/e107_plugins/banner/banner.php');

		$I->fillField('clientlogin', $login);
		$I->fillField('clientpassword', $password);
		$I->click('clientsubmit');
	}

	/**
	 * @param string|null $login null signs in with each of {@see self::EMPTY_TO_THE_DATABASE} as the login
	 * @param string|null $password null signs in with each of them as the password
	 */
	private function seeEveryBlankRefused(AcceptanceTester $I, $login, $password)
	{
		foreach (self::EMPTY_TO_THE_DATABASE as $blank)
		{
			$this->signIn($I, ($login === null) ? $blank : $login, ($password === null) ? $blank : $password);

			$this->seeRefused($I);
		}
	}

	private function seeRefused(AcceptanceTester $I)
	{
		$I->see('unable to find those details');
		$I->dontSee('Not applicable');
	}
}
