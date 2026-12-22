<?php

/** The Users list's Remove passkeys action, pressed through the list's own form. */
class UsersAdminRemovePasskeysCest
{
	use \Test\MembersWithPasskeys;

	const ROUTE_LOG = '/e107_admin/admin_log.php?mode=main&action=list';

	const FORM = '#core-user-list-form';

	const PROBE_FILE = 'e107_tests_remove_passkeys_probe.php';

	const PASSKEYS = 'e107_passkey';

	const SESSIONS = 'e107_user_session';

	const TRIGGER = 'e107_tests_passkey_stuck';

	const LOG = 'e107_admin_log';

	const SOME_LEFT = 'This account still has a passkey. Choose "Remove passkeys" again.';

	public function _before(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('mail_log_options', '1,1');
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());
		$I->probe('act=clear');
		$I->clearMailLog();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->probe('act=clear');
		$I->clearMailLog();
		$I->restoreSitePrefs();
	}

	public function theActionIsOfferedOnlyOnTheRowOfAnAccountHoldingAPasskey(AcceptanceTester $I)
	{
		$holder = $this->haveMemberWithPasskeys($I, 'rmpkoffered', array('Phone'));
		$none = $this->haveMemberWithPasskeys($I, 'rmpknone', array());
		$I->loginAsAdmin();

		$I->amOnPage(\Test\RemovePasskeysText::USERS_LIST);

		$I->seeElement(self::action($holder));
		$I->dontSeeElement(self::action($none));
		$I->seeElement('a.user-action[data-action-user="'.$none.'"]');
	}

	public function onlyTheItemAsksAndItsQuestionNamesTheAccountByItsLoginNameEscapedAndKnowsTheAdministratorsOwn(AcceptanceTester $I)
	{
		$member = $this->haveMemberWithPasskeys($I, 'rmpkasked', array('Phone'), array('user_loginname' => "rmpk'asked\"<b>"));
		$own = $I->loginAsDelegatedAdmin('rmpkown', '3.4.');
		$I->haveInDatabase(self::PASSKEYS, \Test\Rows::passkey($own, $I->grabFromDatabase('e107_user', 'user_join', array('user_id' => $own)), 'Phone'));
		$I->updateInDatabase('e107_user', array('user_loginname' => "rmpk'own\"<b>"), array('user_id' => $own));

		$I->amOnPage(\Test\RemovePasskeysText::USERS_LIST);

		$questions = array(
			$member => \Test\RemovePasskeysText::question('rmpk&#039;asked&quot;&lt;b&gt;'),
			$own    => \Test\RemovePasskeysText::ownQuestion('rmpk&#039;own&quot;&lt;b&gt;'),
		);

		foreach($questions as $account => $question)
		{
			preg_match_all('#<li class="user-action-(\w+)"><a [^>]*data-action-user="'.$account.'"[^>]*>#', $I->grabPageSource(), $items, PREG_SET_ORDER);
			$actions = array_column($items, 1);
			$I->assertContains('usersettings', $actions);
			$I->assertContains('removepasskeys', $actions);

			foreach($items as $item)
			{
				$asked = 'removepasskeys' === $item[1] ? ' data-confirm="'.$question.'"' : '';
				$I->assertSame('<li class="user-action-'.$item[1].'"><a class="user-action text-right"  data-action-user="'.$account.'" data-action-type="'.$item[1].'"'.$asked.' >', $item[0]);
			}
		}

		$I->dontSeeElement('li:not(.user-action-removepasskeys) > a.user-action[data-confirm]');
	}

	public function removingThemLeavesNoneLogsTheirIdsMailsTheMemberOnceAndEndsTheirSessions(AcceptanceTester $I)
	{
		$member = $this->haveMemberWithPasskeys($I, 'rmpkmember', array('Phone', 'Tablet'));
		$other = $this->haveMemberWithPasskeys($I, 'rmpkother', array('Laptop'));
		$I->haveAccountSession($member, 'a', time(), time());
		$I->haveAccountSession($member, 'b', time(), time());
		$I->haveAccountSession($other, 'c', time(), time());
		$ids = $I->grabColumnFromDatabase(self::PASSKEYS, 'passkey_id', array('passkey_user_id' => $member));
		$I->loginAsAdmin();

		$this->removePasskeysOf($I, $member);

		$I->see('('.$member.'.rmpkmember - ');
		$I->see(\Test\RemovePasskeysText::removed(2));
		$I->dontSee(self::SOME_LEFT);
		$I->dontSeeElement(self::action($member));
		$I->seeElement(self::action($other));
		$I->assertSame(0, $I->grabNumRecords(self::PASSKEYS, array('passkey_user_id' => $member)));
		$I->assertSame(1, $I->grabNumRecords(self::PASSKEYS, array('passkey_user_id' => $other)));
		$I->assertSame(0, $I->grabNumRecords(self::SESSIONS, array('user_session_user' => $member)));
		$I->assertSame(1, $I->grabNumRecords(self::SESSIONS, array('user_session_user' => $other)));
		$logged = $this->logged($I, $member);
		$I->assertSame('LAN_AL_USET_PASSKEYS_REMOVED', $logged[0]);
		$I->assertSame('ACCOUNT: '.$member.'[!br!]PASSKEY: '.$ids[0].'[!br!]PASSKEY: '.$ids[1], $logged[1], 'the account id and each passkey id, and no name');
		$mail = $I->grabMailLog();
		$I->assertSame(1, substr_count($mail, \Test\RemovePasskeysText::MAILED), $mail);
		$I->assertStringContainsString('An administrator removed passkeys from your account', $mail);
		$I->assertStringContainsString('If you did not ask for this, change your password', $mail);
		$I->assertStringNotContainsString('Phone', $mail);
		$I->assertStringNotContainsString('Tablet', $mail);

		$I->amOnPage(self::ROUTE_LOG);
		$I->see("User's passkeys removed");
	}

	public function aRemovalThatLeavesAPasskeyBehindWarnsAndOffersTheActionAgain(AcceptanceTester $I)
	{
		$member = $this->haveMemberWithPasskeys($I, 'rmpkleft', array('Phone', \Test\StuckPasskeyTrigger::PASSKEY_NAME));
		$phone = $I->grabFromDatabase(self::PASSKEYS, 'passkey_id', array('passkey_user_id' => $member, 'passkey_name' => 'Phone'));
		$stuck = $I->grabFromDatabase(self::PASSKEYS, 'passkey_id', array('passkey_user_id' => $member, 'passkey_name' => \Test\StuckPasskeyTrigger::PASSKEY_NAME));
		$I->probe('act=stick');
		$I->loginAsAdmin();

		$this->removePasskeysOf($I, $member);

		$I->see(\Test\RemovePasskeysText::removed(1));
		$I->see(self::SOME_LEFT);
		$I->seeElement(self::action($member));
		$I->assertSame(1, $I->grabNumRecords(self::PASSKEYS, array('passkey_user_id' => $member)));
		$I->seeInDatabase(self::PASSKEYS, array('passkey_id' => $stuck));
		$I->assertSame('ACCOUNT: '.$member.'[!br!]PASSKEY: '.$phone, $this->logged($I, $member)[1]);
		$I->assertSame(1, substr_count($I->grabMailLog(), \Test\RemovePasskeysText::MAILED));
	}

	public function aPostForAnAccountWithoutPasskeysSaysNoneWereRemovedAndLogsAndMailsNothing(AcceptanceTester $I)
	{
		$member = $this->haveMemberWithPasskeys($I, 'rmpkempty', array());
		$I->loginAsAdmin();

		$this->postRemovePasskeys($I, $member);

		$I->see('No passkeys were removed.');
		$I->dontSee(\Test\RemovePasskeysText::REMOVED);
		$I->assertSame(array(), $this->logged($I, $member));
		$I->assertSame(0, substr_count($I->grabMailLog(), \Test\RemovePasskeysText::MAILED));
	}

	public function aDelegatedAdministratorIsRefusedOnAnAdministratorsRowAndNothingIsRemoved(AcceptanceTester $I)
	{
		$admin = $this->haveMemberWithPasskeys($I, 'rmpkadmin', array('Phone'), array('user_admin' => 1, 'user_perms' => '4.'));
		$I->haveAccountSession($admin, 'd', time(), time());
		$I->loginAsDelegatedAdmin('rmpkdelegate', '4.');
		$I->amOnPage(\Test\RemovePasskeysText::USERS_LIST);
		$I->seeElement(self::action($admin, 'usersettings'));

		$this->removePasskeysOf($I, $admin);

		$I->seeInDatabase(self::LOG, self::refusalOf($admin));
		$I->assertSame(1, $I->grabNumRecords(self::PASSKEYS, array('passkey_user_id' => $admin)));
		$I->assertSame(1, $I->grabNumRecords(self::SESSIONS, array('user_session_user' => $admin)));
		$I->assertSame(array(), $this->logged($I, $admin));
		$I->assertSame(0, substr_count($I->grabMailLog(), \Test\RemovePasskeysText::MAILED));
	}

	/** The list offers Edit on a main administrator's row only on one's own and on rows of a higher id. */
	public function onMainAdministratorsRowsTheActionIsOfferedWhereEditIsAndRefusedToOneWhoMayNotGrantAdministratorRights(AcceptanceTester $I)
	{
		$earlier = $this->haveMemberWithPasskeys($I, 'rmpkmainearlier', array('Phone'), array('user_admin' => 1, 'user_perms' => '0'));
		$I->loginAsDelegatedAdmin('rmpkmaindelegate', '4.');
		$later = $this->haveMemberWithPasskeys($I, 'rmpkmainlater', array('Phone'), array('user_admin' => 1, 'user_perms' => '0'));
		$I->amOnPage(\Test\RemovePasskeysText::USERS_LIST);

		$I->see('rmpkmainearlier');
		$I->dontSeeElement(self::action($earlier, 'usersettings'));
		$I->dontSeeElement(self::action($earlier));
		$I->seeElement(self::action($later, 'usersettings'));
		$I->seeElement(self::action($later));

		$this->removePasskeysOf($I, $later);

		$I->seeInDatabase(self::LOG, self::refusalOf($later));
		$I->assertSame(1, $I->grabNumRecords(self::PASSKEYS, array('passkey_user_id' => $later)));

		$this->postRemovePasskeys($I, $earlier);

		$I->seeInDatabase(self::LOG, self::refusalOf($earlier));
		$I->assertSame(1, $I->grabNumRecords(self::PASSKEYS, array('passkey_user_id' => $earlier)));
		$I->assertSame(array(), $this->logged($I, $earlier));
		$I->assertSame(array(), $this->logged($I, $later));
		$I->assertSame(0, substr_count($I->grabMailLog(), \Test\RemovePasskeysText::MAILED));
	}

	/** The control for the refusal: one who may grant administrator rights may remove an administrator's passkeys. */
	public function anAdministratorWhoMayGrantAdministratorRightsMayRemoveAnAdministratorsPasskeys(AcceptanceTester $I)
	{
		$admin = $this->haveMemberWithPasskeys($I, 'rmpkadmin2', array('Phone'), array('user_admin' => 1, 'user_perms' => '4.'));
		$I->loginAsDelegatedAdmin('rmpkgranter', '3.4.');

		$this->removePasskeysOf($I, $admin);

		$I->dontSeeInDatabase(self::LOG, self::refusalOf($admin));
		$I->see(\Test\RemovePasskeysText::removed(1));
		$I->assertSame(0, $I->grabNumRecords(self::PASSKEYS, array('passkey_user_id' => $admin)));
	}

	public function aUserModeratorWhoMayNotEditAccountsIsNotOfferedTheActionAndCannotPostIt(AcceptanceTester $I)
	{
		$member = $this->haveMemberWithPasskeys($I, 'rmpkmoderated', array('Phone'));
		$I->loginAsDelegatedAdmin('rmpkmoderator', 'U0.');
		$I->amOnPage(\Test\RemovePasskeysText::USERS_LIST);
		$I->see('rmpkmoderated');
		$I->dontSeeElement(self::action($member));

		$this->postRemovePasskeys($I, $member);

		$I->assertSame(1, $I->grabNumRecords(self::PASSKEYS, array('passkey_user_id' => $member)));
		$I->assertSame(array(), $this->logged($I, $member));
	}

	/** The control is the same post with the token, which removes them. */
	public function aPostWithoutTheFormTokenRemovesNothing(AcceptanceTester $I)
	{
		$member = $this->haveMemberWithPasskeys($I, 'rmpkforged', array('Phone'));
		$I->haveAccountSession($member, 'e', time(), time());
		$I->loginAsAdmin();

		$this->postRemovePasskeys($I, $member, false);

		$I->seeResponseCodeIs(403);
		$I->assertSame(1, $I->grabNumRecords(self::PASSKEYS, array('passkey_user_id' => $member)));
		$I->assertSame(1, $I->grabNumRecords(self::SESSIONS, array('user_session_user' => $member)));
		$I->assertSame(array(), $this->logged($I, $member));
		$I->assertSame(0, substr_count($I->grabMailLog(), \Test\RemovePasskeysText::MAILED));

		$this->postRemovePasskeys($I, $member);

		$I->assertSame(0, $I->grabNumRecords(self::PASSKEYS, array('passkey_user_id' => $member)));
	}

	/**
	 * @param string $type the item's action, Remove passkeys unless given
	 * @return string the row's item
	 */
	private static function action($userId, $type = 'removepasskeys')
	{
		return 'li.user-action-'.$type.' a.user-action[data-action-user="'.$userId.'"][data-action-type="'.$type.'"]';
	}

	/**
	 * @return array the admin log entry of a refusal to remove the passkeys of administrator $userId
	 */
	private static function refusalOf($userId)
	{
		return array('dblog_eventcode' => 'USET_08', 'dblog_remarks like' => 'Refused the removepasskeys of administrator '.$userId.' (%');
	}

	/**
	 * Press the row's Remove passkeys item as the page's script does: set its hidden field, then submit the list's form.
	 */
	private function removePasskeysOf(AcceptanceTester $I, $userId)
	{
		$I->amOnPage(\Test\RemovePasskeysText::USERS_LIST);
		$I->seeElement(self::action($userId));
		$I->submitForm(self::FORM, array('useraction['.$userId.']' => 'removepasskeys'));
	}

	/**
	 * Post the row's Remove passkeys action straight to the list, without its menu.
	 *
	 * @param bool $withToken whether the post carries the form's token
	 */
	private function postRemovePasskeys(AcceptanceTester $I, $userId, $withToken = true)
	{
		$I->amOnPage(\Test\RemovePasskeysText::USERS_LIST);
		$token = $withToken ? array('e-token' => $I->grabToken()) : array();
		$I->sendPostRequest(\Test\RemovePasskeysText::USERS_LIST, $token + array(
			'useraction' => array($userId => 'removepasskeys'),
			'userip'     => array($userId => ''),
		));
	}

	/**
	 * @return string[] the title and the detail of the passkeys removal logged for the account; empty when none is
	 */
	private function logged(AcceptanceTester $I, $userId)
	{
		$entry = array('dblog_eventcode' => 'USET_16', 'dblog_remarks like' => 'ACCOUNT: '.$userId.'[!br!]%');
		$titles = $I->grabColumnFromDatabase(self::LOG, 'dblog_title', $entry);

		return $titles ? array($titles[0], $I->grabFromDatabase(self::LOG, 'dblog_remarks', $entry)) : array();
	}

	private function probeSource()
	{
		$create = var_export(\Test\StuckPasskeyTrigger::createStatement(self::TRIGGER, self::PASSKEYS), true);
		$drop = var_export(\Test\StuckPasskeyTrigger::dropStatement(self::TRIGGER), true);

		return <<<PHP
<?php
\$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');

\$db = e107::getDb();

switch(isset(\$_GET['act']) ? \$_GET['act'] : '')
{
	case 'clear':
		\$db->createQueryBuilder()->delete('admin_log')->where('dblog_eventcode', 'USET_16')->execute();
		\$db->createQueryBuilder()->delete('admin_log')->where('dblog_eventcode', 'USET_08')->where('dblog_remarks', 'LIKE', 'Refused the removepasskeys %')->execute();
		\$db->execute($drop);
		echo "PROBE_OK\\n";
		break;

	case 'stick':
		\$created = \$db->execute($create);
		echo false === \$created ? 'the trigger was not created' : "PROBE_OK\\n";
		break;
}
PHP;
	}
}
