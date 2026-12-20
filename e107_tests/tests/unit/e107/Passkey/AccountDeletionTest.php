<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\Passkey;

class AccountDeletionTest extends \Test\Unit
{
	use \Test\MemberRows;
	use \Test\PasskeyFixtures;

	const DELETE_CODE = 'AbfNV29gPW3_hQX4-JRY5cKSZ6dLT07eMU18fNV29gPW3_hQX4-JRY5cKSZ6dLT07eMU18fNV2Yz';

	/** @var int */
	private $member;

	/** @var int */
	private $other;

	protected function _before()
	{
		$this->havePasskeyTable();

		$this->member = $this->haveMemberNamed('Leaving Member', 'passkeys_leaving', 1600000000);
		$this->other = $this->haveMemberNamed('Staying Member', 'passkeys_staying', 1600000001);
	}

	protected function _after()
	{
		$this->dropPasskeyTable();
		$this->dropMemberRows();
	}

	public function testAnAdministratorDeletingAMemberLeavesNoPasskeys()
	{
		$this->plantPasskeys();
		$post = \Test\AdminListPost::confirmedRowDelete($this->member);
		$archive = \Test\CoreTable::createDeclared('admin_history', e_CORE.'sql/core_sql.php');

		try
		{
			$page = $this->openAdminPage('e107_admin/users.php', 'mode=main&action=list', '0',
				'$_POST = '.var_export($post, true)." + array('e-token' => defset('e_TOKEN')); ");
		}
		finally
		{
			if($archive)
			{
				\Test\CoreTable::drop('admin_history');
			}
		}

		self::assertNoRowLeft('user', 'user_id', array($this->member), $page);
		$this->assertOnlyTheStayingMembersPasskeysAreLeft($page);
	}

	public function testAMemberDeletingTheirOwnAccountLeavesNoPasskeys()
	{
		$this->plantPasskeys();

		$page = $this->deleteOwnAccount();

		self::assertSame('5', \e107::getDb()->createQueryBuilder()->select('user_ban')->from('user')->where('user_id', $this->member)->fetchOne(), "the account was not deleted:\n".$page);
		$this->assertOnlyTheStayingMembersPasskeysAreLeft($page);
	}

	public function testAMemberWithoutPasskeysDeletesTheirOwnAccount()
	{
		$page = $this->deleteOwnAccount();

		self::assertSame('5', \e107::getDb()->createQueryBuilder()->select('user_ban')->from('user')->where('user_id', $this->member)->fetchOne(), "the account was not deleted:\n".$page);
	}

	public function testAMemberWhosePasskeysCannotBeRemovedKeepsTheAccountAsItWas()
	{
		$this->plantPasskeys();
		$db = \e107::getDb();
		$db->createQueryBuilder()->update('user')->set('user_sess', self::DELETE_CODE)->where('user_id', $this->member)->execute();
		$account = $db->createQueryBuilder()->select('*')->from('user')->where('user_id', $this->member)->fetchRow();
		$this->createTriggerOrSkip('CREATE TRIGGER `'.MPREFIX.'passkey_kept` BEFORE DELETE ON `'.MPREFIX."passkey` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'kept'");

		try
		{
			$page = $this->deleteOwnAccount();
		}
		finally
		{
			$db->execute('DROP TRIGGER IF EXISTS `'.MPREFIX.'passkey_kept`');
		}

		self::assertSame($account, $db->createQueryBuilder()->select('*')->from('user')->where('user_id', $this->member)->fetchRow(), "the account changed:\n".$page);
		self::assertSame(2, (int) $db->createQueryBuilder()->from('passkey')->where('passkey_user_id', $this->member)->count());
		\e107::coreLan('usersettings');
		self::assertSame(array('error'), self::messageTypes($page, \LAN_USET_DELETE_NOTHING_CHANGED), "the page did not say the account was kept:\n".$page);
	}

	public function testTheExpiredSignupPurgeLeavesNoPasskeys()
	{
		$this->plantPasskeys();
		\e107::getDb()->createQueryBuilder()->update('user')->set('user_ban', 2)->where('user_id', $this->member)->execute();
		$restore = $this->withCorePrefs(array('del_unv' => 60, 'user_reg_veri' => 1));

		try
		{
			\e107::getUserSession()->deleteExpired();
		}
		finally
		{
			$restore();
		}

		self::assertNoRowLeft('user', 'user_id', array($this->member), '');
		$this->assertOnlyTheStayingMembersPasskeysAreLeft('');
	}

	public function testTheImportsEmptyingStepLeavesNoPasskeys()
	{
		require_once(e_PLUGIN.'import/import_user_class.php');

		$this->plantPasskeys();
		$db = \e107::getDb();
		$db->execute('CREATE TEMPORARY TABLE `'.MPREFIX.'user` (user_id INT UNSIGNED NOT NULL, user_perms TEXT NOT NULL, user_join INT UNSIGNED NOT NULL)');
		$db->execute('CREATE TEMPORARY TABLE `'.MPREFIX.'user_extended` (user_extended_id INT UNSIGNED NOT NULL)');

		try
		{
			$db->createQueryBuilder()->insert('user')->values(array('user_id' => 1, 'user_perms' => '0', 'user_join' => 1000000000))->execute();
			$db->createQueryBuilder()->insert('user')->values(array('user_id' => $this->member, 'user_perms' => '', 'user_join' => 1600000000))->execute();
			$db->createQueryBuilder()->insert('user')->values(array('user_id' => $this->other, 'user_perms' => '0', 'user_join' => 1600000001))->execute();

			$import = new \user_import();
			$import->userDB = $db;
			$import->emptyTargetDB();

			self::assertSame(array('1', (string) $this->other), $db->createQueryBuilder()->select('user_id')->from('user')->orderBy('user_id', 'ASC')->fetchColumn(), 'the import kept the main administrators alone');
		}
		finally
		{
			$db->execute('DROP TEMPORARY TABLE IF EXISTS `'.MPREFIX.'user_extended`');
			$db->execute('DROP TEMPORARY TABLE IF EXISTS `'.MPREFIX.'user`');
		}

		$this->assertOnlyTheStayingMembersPasskeysAreLeft('');
	}

	/**
	 * The leaving member confirms the deletion link of their own account, where members may delete their accounts.
	 *
	 * @return string the page it printed
	 */
	private function deleteOwnAccount()
	{
		\e107::getDb()->createQueryBuilder()->update('user')->set('user_sess', self::DELETE_CODE)->where('user_id', $this->member)->execute();

		$seed = "e107::getConfig()->set('del_accu', 1); ";
		$seed .= "e107::getUser()->setData(array('user_admin' => 0, 'user_perms' => '') + e107::user(USERID)); ";
		$seed .= "\$_POST = array('delete_account_confirm' => 1); ";

		return $this->openAdminPage('usersettings.php', 'del='.self::DELETE_CODE, '0', $seed, array('e_ADMIN_AREA' => false, 'USERID' => $this->member));
	}

	/**
	 * Two passkeys of the leaving member's and one of the staying member's.
	 *
	 * @return void
	 */
	private function plantPasskeys()
	{
		$this->plantPasskey($this->member, 1600000000);
		$this->plantPasskey($this->member, 1500000000);
		$this->plantPasskey($this->other, 1600000001);
	}

	/**
	 * @param string $page what the deletion printed
	 * @return void
	 */
	private function assertOnlyTheStayingMembersPasskeysAreLeft($page)
	{
		self::assertNoRowLeft('passkey', 'passkey_user_id', array($this->member), $page);
		self::assertSame(1, (int) \e107::getDb()->createQueryBuilder()->from('passkey')->where('passkey_user_id', $this->other)->count(), "the staying member's passkey went too:\n".$page);
	}
}
