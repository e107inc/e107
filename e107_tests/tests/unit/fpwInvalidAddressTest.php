<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A password reset request whose address is not an email address matches no account, so no account is sent a reset for it.
 */
class fpwInvalidAddressTest extends \Test\Unit
{
	const NAME = 'fpwaddressprobe';

	/** @var int */
	private $userId;

	protected function _before()
	{
		$this->userId = (int) e107::getDb()->createQueryBuilder()->insert('user')->insertGetId(array(
			'user_name'      => self::NAME,
			'user_loginname' => self::NAME,
			'user_email'     => self::NAME . '@example.com',
			'user_password'  => '',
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
	}

	/**
	 * @dataProvider addresses
	 * @param string $address what the form's email field held
	 * @param bool $issued whether the account is sent a reset code
	 */
	public function testOnlyTheAccountsAddressIssuesItAResetCode($address, $issued)
	{
		$seed = "\$pref['fpwcode'] = 0; e107::getConfig()->set('mail_log_options', '1,0'); ";
		$seed .= "\$_POST = array('pwsubmit' => 1, 'email' => " . var_export($address, true) . ", 'username' => '" . self::NAME . "'); ";

		$page = $this->renderInBootedCli('fpw.php', $seed, '', array('USER' => false, 'ADMINPERMS' => ''));

		$qb = e107::getDb()->createQueryBuilder();
		$codes = $qb->select('tmp_info')->from('tmp')
			->where('tmp_ip', 'pwreset')
			->where($qb->expr()->like('tmp_info', $this->userId . '#%'))
			->fetchAll();

		self::assertSame($issued, !empty($codes), $page);
	}

	public function testTextTheAddressCheckRefusesRaisesNoAdminIncidentWithoutAUsername()
	{
		$incidents = new \e107\Admin\Incident(new \e107\Cache\Stamp(e_CACHE));
		$incidents->clear(\e107\Admin\Notices::FPW_ADMIN_RESET);

		$seed = "\$pref['fpwcode'] = 0; e107::getConfig()->set('mail_log_options', '1,0'); ";
		$seed .= "\$_POST = array('pwsubmit' => 1, 'email' => 'not-an-address'); ";

		try
		{
			$page = $this->renderInBootedCli('fpw.php', $seed, '', array('USER' => false, 'ADMINPERMS' => ''));

			self::assertNull($incidents->last(\e107\Admin\Notices::FPW_ADMIN_RESET), $page);
		}
		finally
		{
			$incidents->clear(\e107\Admin\Notices::FPW_ADMIN_RESET);
		}
	}

	/**
	 * @return array the account's own address, and text the address check refuses
	 */
	public function addresses()
	{
		return array(
			"the account's address" => array(self::NAME . '@example.com', true),
			'not an address'        => array('not-an-address', false),
		);
	}
}
