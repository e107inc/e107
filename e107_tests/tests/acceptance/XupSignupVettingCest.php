<?php

/**
 * Signing up through a social login provider meets the ban list and the disallowed names as the signup form does.
 */
class XupSignupVettingCest
{
	const ROUTE = '/index.php?route=system/xup/login&provider=Steam&back=';

	const PASSWORD = 'CorrectHorse1';

	/** @var string */
	private $back;

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('social');
		$I->haveSocialLogin(array('Steam' => array()));
		$I->haveInDatabase('e107_banlist', array('banlist_ip' => '*@banned.e107help.test', 'banlist_bantype' => 1, 'banlist_datestamp' => time(), 'banlist_banexpires' => 0, 'banlist_admin' => 1, 'banlist_reason' => '', 'banlist_notes' => ''));
		$this->back = $I->grabSiteUrl();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->dropSocialLogin();
		$I->dropPluginProbe();
	}

	public function aVisitorSignsUp(AcceptanceTester $I)
	{
		$this->comeBackFromTheProvider($I, 'xupnew1', 'xupnew one', 'xupnew1@e107help.test');

		$this->seeSignedInAs($I, 'xupnew one');
	}

	public function aBannedDomainIsRefusedAndSaidToBe(AcceptanceTester $I)
	{
		$messages = $this->comeBackFromTheProvider($I, 'xupnew2', 'xupnew two', 'xupnew2@banned.e107help.test');

		$I->dontSeeInDatabase('e107_user', array('user_xup' => 'Steam_xupnew2'));
		$I->assertNotFalse(strpos($messages, 'Banned email address'), $messages);
	}

	public function anApostropheDoesNotHideABannedDomain(AcceptanceTester $I)
	{
		$this->comeBackFromTheProvider($I, 'xupnew3', 'xupnew three', "o'three@banned.e107help.test");

		$I->dontSeeInDatabase('e107_user', array('user_xup' => 'Steam_xupnew3'));
	}

	public function aBannedAddressIsRefused(AcceptanceTester $I)
	{
		$I->haveInDatabase('e107_banlist', array('banlist_ip' => 'xupnew6@e107help.test', 'banlist_bantype' => 1, 'banlist_datestamp' => time(), 'banlist_banexpires' => 0, 'banlist_admin' => 1, 'banlist_reason' => '', 'banlist_notes' => ''));

		$this->comeBackFromTheProvider($I, 'xupnew6', 'xupnew six', 'xupnew6@e107help.test');

		$I->dontSeeInDatabase('e107_user', array('user_xup' => 'Steam_xupnew6'));
	}

	public function theAddressOfABannedMemberIsRefused(AcceptanceTester $I)
	{
		$I->haveMember('xupbanned', self::PASSWORD, array('user_email' => 'xupbanned@e107help.test', 'user_ban' => 1));

		$this->comeBackFromTheProvider($I, 'xupnew7', 'xupnew seven', 'xupbanned@e107help.test');

		$I->dontSeeInDatabase('e107_user', array('user_xup' => 'Steam_xupnew7'));
	}

	public function aDisallowedNameWrittenWithAnEntityIsReplacedToo(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('signup_disallow_text', 'support');

		$this->comeBackFromTheProvider($I, 'xupnew8', 'Site &#83;upport', 'xupnew8@e107help.test');

		$loginName = $I->grabFromDatabase('e107_user', 'user_loginname', array('user_xup' => 'Steam_xupnew8'));
		$this->seeSignedInAs($I, $loginName);
	}

	public function aDisallowedNameIsReplacedByTheLoginName(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('signup_disallow_text', 'support');

		$this->comeBackFromTheProvider($I, 'xupnew4', 'Site Support', 'xupnew4@e107help.test');

		$loginName = $I->grabFromDatabase('e107_user', 'user_loginname', array('user_xup' => 'Steam_xupnew4'));
		$this->seeSignedInAs($I, $loginName);
	}

	public function aDisallowedNameDoesNotReplaceAMembers(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('signup_disallow_text', 'support');
		$I->haveSocialLoginPref('xup_login_update_username', 1);
		$I->haveMember('xupnew5', self::PASSWORD, array('user_xup' => 'Steam_xupnew5'));

		$this->comeBackFromTheProvider($I, 'xupnew5', 'Site Support', '');

		$this->seeSignedInAs($I, 'xupnew5');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $identifier
	 * @param string $displayName
	 * @param string $email
	 * @return string the messages the sign-in left
	 */
	private function comeBackFromTheProvider(AcceptanceTester $I, $identifier, $displayName, $email)
	{
		$I->haveProviderConnected('Steam', $identifier, $displayName, $email);
		$I->stopFollowingRedirects();
		$I->amOnPage(self::ROUTE.rawurlencode($this->back));
		$I->startFollowingRedirects();

		return $I->grabQueuedMessages();
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name
	 */
	private function seeSignedInAs(AcceptanceTester $I, $name)
	{
		$member = $I->grabSignedInMember();

		$I->assertSame($name, $member['name']);
	}
}
