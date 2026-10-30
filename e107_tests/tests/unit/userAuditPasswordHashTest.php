<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The user audit log records no stored password hash from a sign-in or a user row.
 */
class userAuditPasswordHashTest extends \Test\Unit
{
	const NAME = 'audithashprobe';

	/** @var int */
	private $userId;

	/** @var string */
	private $hash;

	/** @var callable */
	private $restore;

	protected function _before()
	{
		$this->hash = password_hash('the right password', PASSWORD_BCRYPT, array('cost' => 4));
		$this->userId = (int) e107::getDb()->createQueryBuilder()->insert('user')->insertGetId(array(
			'user_name'      => self::NAME,
			'user_loginname' => self::NAME,
			'user_email'     => self::NAME . '@example.com',
			'user_password'  => $this->hash,
			'user_ban'       => 0,
			'user_join'      => 1262304000,
			'user_class'     => '',
			'user_perms'     => '',
			'user_prefs'     => '',
			'user_realm'     => '',
			'user_xup'       => '',
		));
		self::assertGreaterThan(0, $this->userId);

		$this->restore = $this->withCorePrefs(array('user_audit_opts' => array(USER_AUDIT_LOGIN => 1, USER_AUDIT_ADD_ADMIN => 1)));
	}

	protected function _after()
	{
		call_user_func($this->restore);
		e107::getDb()->createQueryBuilder()->delete('user')->where('user_id', $this->userId)->execute();
		e107::getDb()->createQueryBuilder()->delete('audit_log')->where('dblog_eventcode', 'IN', array('USER_' . USER_AUDIT_LOGIN, 'USER_' . USER_AUDIT_ADD_ADMIN))->execute();
	}

	public function testASignInWithTheWrongPasswordLogsNoHash()
	{
		$login = $this->make('userlogin');
		$login->__construct();

		self::assertFalse($login->login(self::NAME, 'a wrong password', 0, '', true));

		$this->assertTheEntriesLeaveOutTheHash(USER_AUDIT_LOGIN);
	}

	public function testAnEntryMadeFromAUserRowLogsNoHash()
	{
		$prefs = e107::serialize(array('email_password' => $this->hash, 'audit_probe' => 'kept'));
		e107::getLog()->user_audit(USER_AUDIT_ADD_ADMIN, array('user_loginname' => self::NAME, 'user_password' => $this->hash, 'user_prefs' => $prefs), 0, self::NAME);

		$logged = $this->assertTheEntriesLeaveOutTheHash(USER_AUDIT_ADD_ADMIN);

		self::assertStringContainsString('kept', $logged);
	}

	/**
	 * @param int $event a USER_AUDIT_* event type
	 * @return string what the entries recorded
	 */
	private function assertTheEntriesLeaveOutTheHash($event)
	{
		$rows = e107::getDb()->createQueryBuilder()->select('dblog_remarks')->from('audit_log')
			->where('dblog_eventcode', 'USER_' . $event)
			->fetchAll();
		$logged = implode("\n", array_column((array) $rows, 'dblog_remarks'));

		self::assertStringContainsString(self::NAME, $logged, 'The event was not audited, so nothing below can be trusted.');
		self::assertStringNotContainsString($this->hash, $logged);

		return $logged;
	}
}
