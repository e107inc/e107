<?php

/**
 * The email address a social login provider sends for a linked member who has none, and how the admin user list shows what members and providers filled in.
 */
class XupProviderEmailCest
{
	const ROUTE = '/index.php?route=system/xup/login&provider=Steam';

	const PASSWORD = 'CorrectHorse1';

	const MARKUP = '<img src="x" alt=e107tests>';

	const ADDRESS_WITH_MARKUP = '"<img/src=x>"@e107help.test';

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('social');
		$I->haveSocialLogin(array('Steam' => array()));
	}

	public function _after(AcceptanceTester $I)
	{
		$I->dropSocialLogin();
		$I->dropPluginProbe();
	}

	public function anAddressIsStoredForAMemberWithNone(AcceptanceTester $I)
	{
		$I->assertSame('xupmail1@e107help.test', $this->storedAfterSignIn($I, 'xupmail1', 'xupmail1@e107help.test'));
	}

	public function anAddressAMemberAlreadyHasIsKept(AcceptanceTester $I)
	{
		$I->assertSame('own@e107help.test', $this->storedAfterSignIn($I, 'xupmail2', 'xupmail2@e107help.test', 'own@e107help.test'));
	}

	public function textThatIsNotAnAddressIsNotStored(AcceptanceTester $I)
	{
		$I->assertSame('', $this->storedAfterSignIn($I, 'xupmail3', self::MARKUP.'@e107help.test'));
	}

	public function aValidAddressWithMarkupInItIsNotStored(AcceptanceTester $I)
	{
		$I->assertSame('', $this->storedAfterSignIn($I, 'xupmail9', self::ADDRESS_WITH_MARKUP));
	}

	public function aValidAddressWithMarkupInItIsNotStoredAtSignUp(AcceptanceTester $I)
	{
		$I->assertSame('', $this->storedAfterSignUp($I, 'xupmail10', self::ADDRESS_WITH_MARKUP));
	}

	public function anAddressWithAnApostropheIsStored(AcceptanceTester $I)
	{
		$I->assertSame('o&#039;member@e107help.test', $this->storedAfterSignIn($I, 'xupmail6', "o'member@e107help.test"));
	}

	public function anAddressIsStoredAtSignUp(AcceptanceTester $I)
	{
		$I->assertSame('xupmail7@e107help.test', $this->storedAfterSignUp($I, 'xupmail7', 'xupmail7@e107help.test'));
	}

	public function textThatIsNotAnAddressIsNotStoredAtSignUp(AcceptanceTester $I)
	{
		$I->assertSame('', $this->storedAfterSignUp($I, 'xupmail8', self::MARKUP.'@e107help.test'));
	}

	public function anAddressAnotherMemberHasIsNotStored(AcceptanceTester $I)
	{
		$I->haveMember('xupmailowner', self::PASSWORD, array('user_email' => 'xupmailowner@e107help.test'));

		$I->assertSame('', $this->storedAfterSignIn($I, 'xupmail4', 'xupmailowner@e107help.test'));
	}

	public function anAddressTheBanListCoversIsNotStored(AcceptanceTester $I)
	{
		$I->haveInDatabase('e107_banlist', array('banlist_ip' => '*@banned.e107help.test', 'banlist_bantype' => 1, 'banlist_datestamp' => time(), 'banlist_banexpires' => 0, 'banlist_admin' => 1, 'banlist_reason' => '', 'banlist_notes' => ''));

		$I->assertSame('', $this->storedAfterSignIn($I, 'xupmail5', 'xupmail5@banned.e107help.test'));
	}

	public function theUserListShowsMarkupInAMembersDetailsAsText(AcceptanceTester $I)
	{
		$columns = array('user_name', 'user_loginname', 'user_login', 'user_customtitle', 'user_email', 'user_xup');
		$row = array();
		foreach($columns as $column)
		{
			$row[$column] = $column.self::MARKUP;
		}
		$I->haveMember('xupmarkup', self::PASSWORD, $row);

		$this->openUserListShowing($I, $columns, 'e107tests');

		foreach($row as $shown)
		{
			$I->see($shown);
		}
		$I->dontSeeElement('img', array('alt' => 'e107tests'));
	}

	public function theUserListShowsAndEditsOtherDetailsAsBefore(AcceptanceTester $I)
	{
		$encoded = 'Siobh&#039;an &amp; Co';
		$raw = "Siobh'an & Sons";
		$I->haveMember('xupencoded', self::PASSWORD, array('user_login' => $encoded));
		$I->haveMember('xupraw', self::PASSWORD, array('user_login' => $raw));

		$this->openUserListShowing($I, array('user_name', 'user_login'), 'Siobh');

		$I->see("Siobh'an & Co");
		$I->see("Siobh'an & Sons");
		$I->assertSame(array($raw, "Siobh'an & Co"), $I->grabMultiple('a[data-name=user_login]', 'data-value'), 'The inline editor opens with the characters of the edit form');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string[] $columns
	 * @param string $search
	 */
	private function openUserListShowing(AcceptanceTester $I, array $columns, $search)
	{
		$list = '/e107_admin/users.php?mode=main&action=list';

		$I->loginAsAdmin();
		$I->sendPostRequest($list, array('etrigger_ecolumns' => 1, 'e-columns' => $columns, 'e-token' => $I->grabFreshAdminToken($list)));
		$I->amOnPage($list.'&searchquery='.$search);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name
	 * @param string $sent the address the provider sends
	 * @param string $had the address the account has before the sign-in
	 * @return string the address it has afterwards
	 */
	private function storedAfterSignIn(AcceptanceTester $I, $name, $sent, $had = '')
	{
		$id = $I->haveMember($name, self::PASSWORD, array('user_xup' => 'Steam_'.$name, 'user_email' => $had));
		$I->haveProviderConnected('Steam', $name, $name, $sent);

		$I->stopFollowingRedirects();
		$I->amOnPage(self::ROUTE);
		$I->startFollowingRedirects();

		$member = $I->grabSignedInMember();
		$I->assertSame($id, $member['id'], 'The sign-in itself has to work whatever address came with it');

		return (string) $I->grabFromDatabase('e107_user', 'user_email', array('user_id' => $id));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name
	 * @param string $sent the address the provider sends
	 * @return string the address the new account has
	 */
	private function storedAfterSignUp(AcceptanceTester $I, $name, $sent)
	{
		$I->haveProviderConnected('Steam', $name, $name, $sent);

		$I->stopFollowingRedirects();
		$I->amOnPage(self::ROUTE);
		$I->startFollowingRedirects();

		$member = $I->grabSignedInMember();
		$I->assertSame($name, $member['name']);

		return (string) $I->grabFromDatabase('e107_user', 'user_email', array('user_id' => $member['id']));
	}
}
