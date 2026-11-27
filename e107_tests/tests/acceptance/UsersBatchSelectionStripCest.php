<?php

/**
 * The users list's row guards hold for a selected id the batch dispatcher would otherwise rewrite; each case reads the stored row.
 */
class UsersBatchSelectionStripCest
{
	use \Test\AdminListPosting;

	const PROBE_FILE = 'e107_tests_selstrip_probe.php';

	/** The users list's checkbox column, which a batch names its rows by. */
	const SELECTION = 'multiselect';

	/** The user list, and the batch that hangs off it. */
	const ROUTE_LIST = '/e107_admin/users.php?mode=main&action=list';

	/** A delegated administrator who may manage users and nothing else. */
	const ADMIN_LOGIN = 'p7slua4';
	const ADMIN_PERMS = '4';

	/** A character no well-formed id holds. */
	const STRIP = '!';

	/** PRIVATEMENU, whose userclass_editclass is 254 on the stock dump, so every administrator may assign it. */
	const MANAGED_CLASS = 1;

	/** Forum Moderators, userclass_editclass 250: only a main administrator manages it. */
	const BARRED_CLASS = 248;

	public function _before(AcceptanceTester $I)
	{
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());
		$I->startFollowingRedirects();
		$I->resetFloodProtection();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->probe('act=reset');
		$I->resetFloodProtection();
	}

	public function aBanBatchBehindAStrippedCharDoesNotBanAProtectedAdministrator(AcceptanceTester $I)
	{
		$I->wantTo('Refuse a ban batch that carries a protected administrator id behind a stripped character');

		$mainAdminId = (int) $I->grabFromDatabase('e107_user', 'user_id', array('user_loginname' => 'admin'));
		$adm2Id = $this->seedAdministrator($I, 'p7sladm2');

		$I->loginAsDelegatedAdmin(self::ADMIN_LOGIN, self::ADMIN_PERMS);

		foreach(array($mainAdminId, $adm2Id) as $targetId)
		{
			$this->sendBatch($I, self::ROUTE_LIST, 'user_ban__1', self::STRIP.$targetId);

			$banned = $I->grabFromDatabase('e107_user', 'user_ban', array('user_id' => $targetId));

			$I->assertSame('0', (string) $banned,
				'A delegated administrator holding "'.self::ADMIN_PERMS.'" banned administrator '.$targetId
				.' by posting user_ban__1 with the selection "'.self::STRIP.$targetId.'". holdsProtectedAdmin() '
				.'read (int) "'.self::STRIP.$targetId.'" as 0 and skipped it; _handleListBatch() stripped the '
				.'leading character and banned user '.$targetId.'. user_ban became '.var_export($banned, true).'.');
		}
	}

	public function aUserClassBatchBehindAStrippedCharDoesNotWithdrawABarredClass(AcceptanceTester $I)
	{
		$I->wantTo('Refuse a user_class batch that carries a member id behind a stripped character from withdrawing a barred class');

		$memberId = $this->seedMember($I, 'p7slmema', self::BARRED_CLASS.','.self::MANAGED_CLASS);

		$I->loginAsDelegatedAdmin(self::ADMIN_LOGIN, self::ADMIN_PERMS);

		$this->sendBatch($I, self::ROUTE_LIST, 'user_class__'.self::MANAGED_CLASS, self::STRIP.$memberId);

		$stored = (string) $I->grabFromDatabase('e107_user', 'user_class', array('user_id' => $memberId));

		$I->assertContains(self::BARRED_CLASS, $this->classIds($stored),
			'A delegated administrator holding "'.self::ADMIN_PERMS.'" withdrew class '.self::BARRED_CLASS
			.' (Forum Moderators, userclass_editclass 250) from p7slmema by posting user_class__'.self::MANAGED_CLASS
			.' with the selection "'.self::STRIP.$memberId.'". selectedClassIds() read (int) "'.self::STRIP.$memberId
			.'" as 0 and judged no row, so the wholesale batch ran and replaced the class set. user_class became '
			.var_export($stored, true).'.');
	}

	public function aConfirmedDeleteBehindAStrippedCharDoesNotDeleteAProtectedAdministrator(AcceptanceTester $I)
	{
		$I->wantTo('Refuse a confirmed batch delete that carries a protected administrator id behind a stripped character');

		$adm2Id = $this->seedAdministrator($I, 'p7sladm2');

		$I->loginAsDelegatedAdmin(self::ADMIN_LOGIN, self::ADMIN_PERMS);

		$this->sendConfirmedBatchDelete($I, self::ROUTE_LIST, self::STRIP.$adm2Id);

		$survivor = $I->grabFromDatabase('e107_user', 'user_id', array('user_id' => $adm2Id));

		$I->assertSame((string) $adm2Id, (string) $survivor,
			'A delegated administrator holding "'.self::ADMIN_PERMS.'" deleted administrator '.$adm2Id
			.' by posting a confirmed batch delete with delete_confirm_value "'.self::STRIP.$adm2Id.'". '
			.'confirmedSelection() read (int) "'.self::STRIP.$adm2Id.'" as 0 and skipped it; handleListDeleteBatch() '
			.'stripped the leading character and deleted user '.$adm2Id.'.');
	}

	public function aPlainBatchOnAMemberStillRuns(AcceptanceTester $I)
	{
		$I->wantTo('Keep a plain batch on a member the delegated administrator may act on working');

		$memberId = $this->seedMember($I, 'p7slmemb', '253');

		$I->loginAsDelegatedAdmin(self::ADMIN_LOGIN, self::ADMIN_PERMS);

		$this->sendBatch($I, self::ROUTE_LIST, 'user_ban__1', $memberId);

		$banned = $I->grabFromDatabase('e107_user', 'user_ban', array('user_id' => $memberId));

		$I->assertSame('1', (string) $banned,
			'A delegated administrator holding "'.self::ADMIN_PERMS.'" could not ban a plain member through a '
			.'plain user_ban__1 batch, so the refusals asserted above are a broken feature rather than a guard. '
			.'user_ban is '.var_export($banned, true).'.');
	}

	/**
	 * @param string $login
	 * @return int user id of a seeded full administrator
	 */
	private function seedAdministrator(AcceptanceTester $I, $login)
	{
		return (int) $I->haveMember($login, $login, array(
			'user_admin' => 1,
			'user_perms' => '0',
			'user_class' => '254',
		));
	}

	/**
	 * @param string $login
	 * @param string $class user_class the member starts with
	 * @return int user id
	 */
	private function seedMember(AcceptanceTester $I, $login, $class)
	{
		return (int) $I->haveMember($login, $login, array('user_class' => $class));
	}

	/**
	 * @param string $value comma-separated user_class
	 * @return int[] the class ids in it
	 */
	private function classIds($value)
	{
		$ids = array();

		foreach(explode(',', $value) as $part)
		{
			$part = trim($part);

			if($part !== '')
			{
				$ids[] = (int) $part;
			}
		}

		return $ids;
	}

	protected function tokenFor(AcceptanceTester $I, $route)
	{
		return $I->grabFreshAdminToken($route);
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		return <<<PHP
<?php
// Fixture for UsersBatchSelectionStripCest.
\$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');

\$db = e107::getDb();

switch(isset(\$_GET['act']) ? \$_GET['act'] : '')
{
	case 'reset':
		\$db->update('user', 'user_ban=0 WHERE user_admin=1');
		\$db->delete('online');
		\$db->delete('banlist', 'banlist_bantype IN (2, -2)');
		e107::getUserClass()->clearCache();
		echo "PROBE_OK\\n";
		break;

	default:
		echo "PROBE_UNKNOWN_ACTION\\n";
}
PHP;
	}
}
