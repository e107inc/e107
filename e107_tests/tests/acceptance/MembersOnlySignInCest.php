<?php

use Codeception\Example;

/**
 * On a site restricted to members, a sign-in form signs a member in whichever page it is sent to, and a wrong password leaves a visitor a guest.
 */
class MembersOnlySignInCest
{
	use \Test\MembersOnlySite
	{
		_before as private restrictSite;
	}

	const TITLE = 'Fixture Sign-in News';

	const NAME = 'membersonlysignincest';

	const PASSWORD = 'members-only-cest-password';

	const REFUSED = "Your login details don't match any registered user.";

	public function _before(AcceptanceTester $I)
	{
		$I->haveMember(self::NAME, self::PASSWORD);
		$I->haveSitePrefUntilAfter('user_reg', 1);
		$this->restrictSite($I);
	}

	/**
	 * @example { "address": "/news.php" }
	 * @example { "address": "/news" }
	 * @example { "address": "/contact.php" }
	 * @example { "address": "/contact.php?id=1" }
	 * @example { "address": "/login.php" }
	 */
	public function theRightPasswordSignsAMemberInOnAnyPage(AcceptanceTester $I, Example $example)
	{
		$I->haveSitePrefUntilAfter('membersonly_exceptions', array('contact.php'));

		$this->signIn($I, $example['address'], self::PASSWORD);

		$I->seeResponseCodeIs(302);
		$I->seeRedirectTo($example['address']);
		$I->amOnPage('/news.php');
		$I->seeResponseCodeIs(200);
		$I->seeInSource(self::TITLE);
	}

	public function theRightPasswordSignsAMemberInOnAnOpenedAddressWhoseQueryNamesAnotherPage(AcceptanceTester $I)
	{
		$this->havePage($I, 'Fixture Opened Page', 'fixture-sign-in-open');
		$closed = $this->havePage($I, 'Fixture Closed Page', 'fixture-sign-in-closed');
		$I->haveSitePrefUntilAfter('url_config/page', 'core/sef_chapters');
		$I->haveSitePrefUntilAfter('membersonly_exceptions', array('page/fixture-sign-in-open'));
		$I->amOnPage('/page/fixture-sign-in-open');
		$I->seeResponseCodeIs(200);
		$I->seeInSource('Fixture Opened Page');

		$this->signIn($I, '/page/fixture-sign-in-open?id='.$closed, 'not-the-password');
		$this->seeSentToSignIn($I);
		$I->dontSeeInSource('Fixture Closed Page');

		$this->signIn($I, '/page/fixture-sign-in-open?id='.$closed, self::PASSWORD);
		$I->seeResponseCodeIs(302);
		$I->seeRedirectTo('/page/fixture-sign-in-open?id='.$closed);
		$I->amOnPage('/news.php');
		$I->seeInSource(self::TITLE);
	}

	/**
	 * @example { "address": "/news.php" }
	 * @example { "address": "/news" }
	 * @example { "address": "/index.php?route=news/list/items" }
	 */
	public function aWrongPasswordSentToAClosedPageLeavesItClosed(AcceptanceTester $I, Example $example)
	{
		$this->signIn($I, $example['address'], 'not-the-password');

		$this->seeSentToSignIn($I);
		$I->amOnPage($example['address']);
		$this->seeSentToSignIn($I);
	}

	public function theSignInPageSaysOnceThatThePasswordWasWrong(AcceptanceTester $I)
	{
		$this->signIn($I, '/news.php', 'not-the-password');

		$I->amOnPage('/login.php');
		$I->see(self::REFUSED);

		$I->amOnPage('/login.php');
		$I->dontSee(self::REFUSED);
	}

	public function theSignInPageKeepsQuietAboutASignInThatRanOut(AcceptanceTester $I)
	{
		$this->signIn($I, '/news.php', self::PASSWORD);
		$I->amOnPage('/news.php');
		$I->seeInSource(self::TITLE);
		$I->updateInDatabase('e107_user', array('user_password' => md5('another-password')), array('user_loginname' => self::NAME));

		$I->amOnPage('/news.php');
		$this->seeSentToSignIn($I);
		$I->amOnPage('/login.php');
		$I->dontSee('Corrupted cookie detected');
	}

	public function anOpenedPageSaysItselfThatThePasswordWasWrong(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('membersonly_exceptions', array('login_probe.php'));
		$I->haveProbe('login_probe.php', '<?php {{E107_TEST_PROBE_GUARD}} require_once(__DIR__.\'/class2.php\'); echo defset(\'LOGINMESSAGE\');');

		$this->signIn($I, '/login_probe.php', 'not-the-password');

		$I->seeResponseCodeIs(200);
		$I->see(self::REFUSED);
	}

	public function aWrongPasswordLeavesAClosedScriptUnrun(AcceptanceTester $I)
	{
		$I->haveProbe('login_probe.php', '<?php {{E107_TEST_PROBE_GUARD}} require_once(__DIR__.\'/class2.php\'); echo \''.self::TITLE.'\';');

		$this->signIn($I, '/login_probe.php', 'not-the-password');

		$this->seeSentToSignIn($I);
	}

	public function aSignInSentByScriptIsAnsweredTheSameWay(AcceptanceTester $I)
	{
		$I->haveHttpHeader('X-Requested-With', 'XMLHttpRequest');

		$this->signIn($I, '/news.php', 'not-the-password');
		$this->seeSentToSignIn($I);

		$this->signIn($I, '/news.php', self::PASSWORD);
		$I->deleteHeader('X-Requested-With');
		$I->amOnPage('/news.php');
		$I->seeInSource(self::TITLE);
	}

	public function aSiteClosedForMaintenanceSignsNobodyInOnItsPages(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('maintainance_flag', 254);

		$this->signIn($I, '/news.php', self::PASSWORD);

		$I->seeRedirectTo('sitedown.php');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $address
	 * @param string $password
	 * @return void
	 */
	private function signIn(AcceptanceTester $I, $address, $password)
	{
		$I->resetAllCookies();
		$I->sendPostRequest($address, array('username' => self::NAME, 'userpass' => $password, 'userlogin' => 'Sign In'));
	}
}
