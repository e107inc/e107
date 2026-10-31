<?php

/**
 * A member's activation key signs the member in through the activation link, so the user list keeps it from the administrator who issues it.
 */
class UsersActivationKeyCest
{
	const LIST_PAGE = '/e107_admin/users.php?mode=main&action=list';

	/** The member a user moderator asks to verify their address again. */
	const MEMBER = 'p7akmember';

	/** Moderates users and bans, which does not include signing in as a member. */
	const MODERATOR = 'p7akmoderator';

	/** @var int user_id of the member */
	private $member;

	public function _before(AcceptanceTester $I)
	{
		$I->resetFloodProtection();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function theUserListDoesNotShowTheKeyItIssues(AcceptanceTester $I)
	{
		$key = $this->requestVerification($I);

		$this->postToList($I, array('etrigger_ecolumns' => 1, 'e-columns' => array('user_name', 'user_sess')));
		$I->amOnPage(self::LIST_PAGE);

		$I->seeInSource(self::MEMBER);
		$I->dontSeeInSource($key);
	}

	/** A query of several words is matched against every column, so the key is asked for in two halves. */
	public function theListSearchDoesNotMatchTheKey(AcceptanceTester $I)
	{
		$key = $this->requestVerification($I);

		$I->amOnPage(self::LIST_PAGE.'&searchquery='.urlencode(substr($key, 0, 16).' '.substr($key, 16)));

		$I->dontSeeInSource(self::MEMBER);
	}

	/** A refused field search must answer a piece of the key the same as a string the key cannot hold. */
	public function theFieldSearchDoesNotMatchTheKey(AcceptanceTester $I)
	{
		$key = $this->requestVerification($I);

		$I->amOnPage(self::LIST_PAGE.'&filter_options=searchfield__user_sess&searchquery='.substr($key, 0, 8));
		$withPiece = strpos($I->grabPageSource(), self::MEMBER) !== false;

		$I->amOnPage(self::LIST_PAGE.'&filter_options=searchfield__user_sess&searchquery=zzzzzzzz');
		$withoutPiece = strpos($I->grabPageSource(), self::MEMBER) !== false;

		$I->assertSame($withoutPiece, $withPiece, 'The user list told a piece of the key from a string the key cannot hold.');
	}

	public function theResentNoticeLeavesTheActivationLinkOut(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('mailer', 'sendmail');
		$I->haveSitePrefUntilAfter('sendmail', '/bin/true');
		$I->haveSitePrefUntilAfter('mail_log_options', '0,0');

		$key = $this->requestVerification($I);

		$I->seeInSource('mailto:'.self::MEMBER.'@example.com');
		$I->dontSeeInSource($key);
	}

	/** Positive control: the key the member is mailed still activates the account. */
	public function theKeyStillActivatesTheMember(AcceptanceTester $I)
	{
		$key = $this->requestVerification($I);

		$I->resetAllCookies();
		$I->amOnPage('/signup.php?activate.'.$this->member.'.'.$key);

		$I->seeInDatabase('e107_user', array('user_id' => $this->member, 'user_ban' => 0, 'user_sess' => ''));
	}

	/** Sign in as the moderator, ask the user list to verify the member's address again, and return the key it stores. */
	private function requestVerification(AcceptanceTester $I)
	{
		$this->member = (int) $I->haveMember(self::MEMBER, self::MEMBER);
		$I->loginAsDelegatedAdmin(self::MODERATOR, 'U0');

		$this->postToList($I, array('etrigger_reqverify' => $this->member));

		$I->seeInDatabase('e107_user', array('user_id' => $this->member, 'user_ban' => 2));

		return (string) $I->grabFromDatabase('e107_user', 'user_sess', array('user_id' => $this->member));
	}

	private function postToList(AcceptanceTester $I, array $payload)
	{
		$I->amOnPage(self::LIST_PAGE);
		$payload['e-token'] = $I->grabToken();
		$I->sendPostRequest(self::LIST_PAGE, $payload);
	}
}
