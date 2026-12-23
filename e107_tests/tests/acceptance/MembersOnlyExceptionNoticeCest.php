<?php

/**
 * After an update the dashboard names the members-only exceptions that open less than they did, until each is changed or confirmed.
 */
class MembersOnlyExceptionNoticeCest
{
	const DASHBOARD = '/e107_admin/admin.php';

	const SETTINGS = '/e107_admin/prefs.php';

	const NOTICE = 'open less than they did before e107 2.3.15';

	const PASSWORD = 'CorrectHorse1';

	public function _before(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('admin_notice_suppressions', null);
		$I->haveSitePrefUntilAfter('membersonly_enabled', 1);
		$I->haveSitePrefUntilAfter('membersonly_exceptions', array('contact.php', 'index.php', 'fixture-guide'));
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function aMainAdministratorIsToldWhichLinesAndWhatTheyOpenNow(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$I->amOnPage(self::DASHBOARD);

		$I->see(self::NOTICE);
		$I->see('index.php: the front page', '.alert li');
		$I->see('fixture-guide: addresses that begin with fixture-guide', '.alert li');
		$I->dontSee('contact.php', '.alert li');

		$I->click('Members-only URL exceptions', '.alert');
		$I->seeInField('membersonly_exceptions', "contact.php\nindex.php\nfixture-guide");
	}

	public function theNoticeGoesOnceItIsConfirmed(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$I->amOnPage(self::DASHBOARD);
		$I->click("Don't show again", '.alert');

		$I->amOnPage(self::DASHBOARD);
		$I->dontSee(self::NOTICE);
	}

	public function aChangedLineIsNotNamedAnyMoreAndTheOthersAre(AcceptanceTester $I)
	{
		$I->expectOutboundRequest('e107.org');
		$I->loginAsAdmin();
		$I->amOnPage(self::SETTINGS);
		$I->fillField('membersonly_exceptions', "contact.php\nindex.php\nfixture-handbook");
		$I->click('updateprefs');

		$I->amOnPage(self::DASHBOARD);
		$I->see('index.php', '.alert li');
		$I->dontSee('fixture-guide');
		$I->dontSee('fixture-handbook');
	}

	public function anAdministratorWhoCannotChangeTheSettingIsNotTold(AcceptanceTester $I)
	{
		$I->haveMember('fixturenewsadmin', self::PASSWORD, array('user_admin' => 1, 'user_perms' => 'H.'));
		$I->loginAsAdmin('fixturenewsadmin', self::PASSWORD);
		$I->amOnPage(self::DASHBOARD);

		$I->see('fixturenewsadmin');
		$I->dontSee(self::NOTICE);
	}
}
