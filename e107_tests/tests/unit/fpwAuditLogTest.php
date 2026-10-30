<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A password reset the user audit log records leaves out the reset code, the new password and its hash.
 */
class fpwAuditLogTest extends \Test\Unit
{
	const NAME = 'fpwauditprobe';

	const CODE = 'QwErTyUiOpAs';

	/** @var int */
	private $userId;

	protected function _before()
	{
		e107::getLog();
		$this->userId = (int) e107::getDb()->createQueryBuilder()->insert('user')->insertGetId(array(
			'user_name'      => self::NAME,
			'user_loginname' => self::NAME,
			'user_email'     => self::NAME . '@example.com',
			'user_password'  => '$2y$04$fpwauditprobeHASHHASHHASHHASHHASHHASHHASHHASHHASHHASHHA',
			'user_ban'       => 0,
			'user_join'      => 1262304000,
			'user_class'     => '',
			'user_perms'     => '',
			'user_prefs'     => '',
			'user_realm'     => '',
			'user_xup'       => '',
		));
		self::assertGreaterThan(0, $this->userId);
	}

	protected function _after()
	{
		e107::getDb()->createQueryBuilder()->delete('user')->where('user_id', $this->userId)->execute();
		e107::getDb()->createQueryBuilder()->delete('tmp')->where('tmp_ip', 'pwreset')->execute();
		e107::getDb()->createQueryBuilder()->delete('audit_log')->where('dblog_eventcode', 'USER_' . USER_AUDIT_PW_RES)->execute();
	}

	public function testARequestedResetDoesNotLogItsCode()
	{
		$seed = $this->auditingPasswordResets();
		$seed .= "\$pref['fpwcode'] = 0; e107::getConfig()->set('mail_log_options', '1,0'); ";
		$seed .= "\$_POST = array('pwsubmit' => 1, 'email' => '" . self::NAME . "@example.com', 'username' => '" . self::NAME . "'); ";

		$page = $this->renderInBootedCli('fpw.php', $seed, '', $this->visitor());

		$row = e107::getDb()->createQueryBuilder()->select('tmp_info')->from('tmp')->where('tmp_ip', 'pwreset')->fetchRow();
		self::assertNotEmpty($row, "No reset code was issued, so nothing below can be trusted.\n" . $page);
		$code = (string) substr(strrchr($row['tmp_info'], '#'), 1);

		$logged = $this->loggedResets();
		self::assertStringContainsString(self::NAME, $logged, "The request was not audited, so nothing below can be trusted.\n" . $page);
		self::assertStringNotContainsString($code, $logged);
	}

	public function testARedeemedResetLogsNeitherTheCodeNorTheNewPassword()
	{
		e107::getDb()->createQueryBuilder()->insert('tmp')->values(array(
			'tmp_ip'   => 'pwreset',
			'tmp_time' => time() + 600,
			'tmp_info' => $this->userId . '#' . self::NAME . '#' . self::CODE,
		))->execute();

		$page = $this->renderInBootedCli('fpw.php', $this->auditingPasswordResets(), '', $this->visitor() + array('e_QUERY' => self::CODE));

		$hash = (string) e107::getDb()->createQueryBuilder()->select('user_password')->from('user')->where('user_id', $this->userId)->fetchOne();
		self::assertStringStartsNotWith('$2y$04$fpwauditprobe', $hash, "The code was not redeemed, so nothing below can be trusted.\n" . $page);
		self::assertSame(1, preg_match("#font-weight:bold'> (\S+)</td>#", $page, $shown), 'The new password was not shown on the page.');

		$logged = $this->loggedResets();
		self::assertStringContainsString(self::NAME, $logged, 'The redemption was not audited, so nothing below can be trusted.');
		self::assertStringNotContainsString(self::CODE, $logged);
		self::assertStringNotContainsString($shown[1], $logged);
		self::assertStringNotContainsString($hash, $logged);
	}

	/**
	 * @return array constants that make the booted child a signed-out visitor
	 */
	private function visitor()
	{
		return array('USER' => false, 'ADMINPERMS' => '');
	}

	/**
	 * @return string PHP that turns on the user audit log's password reset events
	 */
	private function auditingPasswordResets()
	{
		return "e107::getLog(); e107::getConfig()->set('user_audit_opts', array(USER_AUDIT_PW_RES => 1)); ";
	}

	/**
	 * @return string every password reset event's remarks, one after another
	 */
	private function loggedResets()
	{
		$rows = e107::getDb()->createQueryBuilder()->select('dblog_remarks')->from('audit_log')
			->where('dblog_eventcode', 'USER_' . USER_AUDIT_PW_RES)
			->fetchAll();

		return implode("\n", array_column((array) $rows, 'dblog_remarks'));
	}
}
