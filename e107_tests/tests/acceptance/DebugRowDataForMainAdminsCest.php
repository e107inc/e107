<?php

use Codeception\Example;

/**
 * The debug output of the users area names what a save did to every administrator, and shows the member's row, session key and password hash behind it to a main administrator only.
 */
class DebugRowDataForMainAdminsCest
{
	const LIST_ROUTE = '/e107_admin/users.php?mode=main&action=list';

	const INLINE_ROUTE = '/e107_admin/users.php?mode=main&action=inline&ajax_used=1&id=';

	const ADD_ROUTE = '/e107_admin/users.php?mode=main&action=add';

	const BASIC = 'level=1';

	const SQL_QUERIES = 'level=2';

	const SESSION_KEY = 'DEBUGROWDATAHELDKEY';

	const PROBE_FILE = 'e107_tests_debug_row_data_probe.php';

	/** Login name of the account the quick-add test creates, which the probe removes. */
	const CREATED = 'debugrowdataadded';

	public function _before(AcceptanceTester $I)
	{
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());
		$I->resetFloodProtection();
		$I->startFollowingRedirects();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->probe();
		$I->resetFloodProtection();
	}

	/**
	 * @example {"who": "U0", "shown": false}
	 * @example {"who": "main", "shown": true}
	 */
	public function aRefusedNameEditShowsTheMembersRowToAMainAdministratorOnly(AcceptanceTester $I, Example $example)
	{
		$member = $this->seedMember($I, 'debugrowdatainline', 2);
		$I->haveMember('debugrowdatataken', 'debugrowdatataken');
		$this->signInAt($I, $example['who'], self::SQL_QUERIES);

		$I->amOnPage(self::LIST_ROUTE);
		$I->sendPostRequest(self::INLINE_ROUTE.$member['id'], array(
			'name'    => 'user_name',
			'value'   => 'debugrowdatataken',
			'pk'      => $member['id'],
			'token'   => $I->grabInlineToken(),
			'e-token' => $I->grabToken(),
		));
		$I->seeResponseCodeIs(400);

		$I->seeInSource('Event triggers fired');
		$this->seeOnlyIf($I, $example['shown'], array('Toggle data', 'SQL Qry', self::SESSION_KEY, $member['hash']));
	}

	/**
	 * @example {"who": "U0", "shown": false}
	 * @example {"who": "main", "shown": true}
	 */
	public function aDeleteShowsTheMembersRowToAMainAdministratorOnly(AcceptanceTester $I, Example $example)
	{
		$member = $this->seedMember($I, 'debugrowdatadelete', 0);
		$this->signInAt($I, $example['who'], self::BASIC);

		$I->amOnPage(self::LIST_ROUTE);
		$I->sendPostRequest(self::LIST_ROUTE, array(
			'etrigger_delete'         => array($member['id'] => $member['id']),
			'etrigger_delete_confirm' => 'Confirm',
			'delete_confirm_value'    => $member['id'],
			'e-token'                 => $I->grabToken(),
		));
		$I->dontSeeInDatabase('e107_user', array('user_id' => $member['id']));

		$I->seeInSource('Event triggers fired');
		$this->seeOnlyIf($I, $example['shown'], array('Toggle data', self::SESSION_KEY, $member['hash']));
	}

	/**
	 * @example {"who": "U0", "shown": false}
	 * @example {"who": "main", "shown": true}
	 */
	public function aRefusedResendShowsTheSessionKeyToAMainAdministratorOnly(AcceptanceTester $I, Example $example)
	{
		$member = $this->seedMember($I, 'debugrowdataresend', 0);
		$this->signInAt($I, $example['who'], self::BASIC);

		$I->amOnPage(self::LIST_ROUTE);
		$I->sendPostRequest(self::LIST_ROUTE, array('etrigger_resend' => $member['id'], 'e-token' => $I->grabToken()));

		$I->seeInSource('ban: 0');
		$this->seeOnlyIf($I, $example['shown'], array(self::SESSION_KEY));
	}

	/**
	 * @example {"who": "U0", "shown": false}
	 * @example {"who": "main", "shown": true}
	 */
	public function aQuickAddShowsThePasswordHashToAMainAdministratorOnly(AcceptanceTester $I, Example $example)
	{
		$this->signInAt($I, $example['who'], self::BASIC);

		$I->amOnPage(self::ADD_ROUTE);
		$I->sendPostRequest(self::ADD_ROUTE, array(
			'etrigger_submit' => 'Add user',
			'username'        => self::CREATED,
			'loginname'       => self::CREATED,
			'email'           => self::CREATED.'@example.com',
			'realname'        => '',
			'password'        => 'Debug-Row-Data-Pass-1',
			'sendconfemail'   => 0,
			'ac'              => $I->grabValueFrom('input[name=ac]'),
			'e-token'         => $I->grabToken(),
		));
		$hash = $I->grabFromDatabase('e107_user', 'user_password', array('user_loginname' => self::CREATED));

		$I->seeInSource("class='e-debug debug-info'");
		$this->seeOnlyIf($I, $example['shown'], array('Password Hash: '.$hash));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $who 'main', or the permissions of a delegated administrator
	 * @param string $level the debug cookie's value
	 * @return void
	 */
	private function signInAt(AcceptanceTester $I, $who, $level)
	{
		if($who === 'main')
		{
			$I->loginAsAdmin();
		}
		else
		{
			$I->loginAsDelegatedAdmin('debugrowdataadmin', $who);
		}

		$I->setCookie('e107_debug_level', $level);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name
	 * @param int $ban user_ban
	 * @return array the member's id and stored password hash
	 */
	private function seedMember(AcceptanceTester $I, $name, $ban)
	{
		$id = (int) $I->haveMember($name, $name, array('user_ban' => $ban, 'user_sess' => self::SESSION_KEY));

		return array('id' => $id, 'hash' => (string) $I->grabFromDatabase('e107_user', 'user_password', array('user_id' => $id)));
	}

	/**
	 * @return string a probe that removes the account the quick-add test created
	 */
	private function probeSource()
	{
		$created = self::CREATED;

		return <<<PHP
<?php
\$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');
e107::getDb()->createQueryBuilder()->delete('user')->where('user_loginname', '{$created}')->execute();
echo 'PROBE_OK';
PHP;
	}

	/**
	 * @param AcceptanceTester $I
	 * @param bool $shown whether the page shows each of them
	 * @param string[] $held
	 * @return void
	 */
	private function seeOnlyIf(AcceptanceTester $I, $shown, array $held)
	{
		foreach($held as $text)
		{
			$shown ? $I->seeInSource($text) : $I->dontSeeInSource($text);
		}
	}
}
