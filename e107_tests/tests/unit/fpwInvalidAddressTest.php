<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A password reset request whose address is not an email address matches no account, not even one with no address on record.
 */
class fpwInvalidAddressTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;

	const NAME = 'fpwaddressprobe';

	/** @var int */
	private $userId;

	protected function _before()
	{
		$this->userId = (int) e107::getDb()->insert('user', array(
			'user_name'      => self::NAME,
			'user_loginname' => self::NAME,
			'user_email'     => '',
			'user_password'  => '',
			'user_ban'       => 0,
			'user_join'      => 1262304000,
			'user_class'     => '',
			'user_perms'     => '',
			'user_prefs'     => '',
			'user_realm'     => '',
			'user_xup'       => '',
		));
		$this->assertGreaterThan(0, $this->userId);
	}

	protected function _after()
	{
		e107::getDb()->delete('user', 'user_id = ' . $this->userId);
		e107::getDb()->delete('tmp', "tmp_ip = 'pwreset'");
	}

	public function testTextThatIsNotAnAddressIsAnsweredAsAnUnknownAddress()
	{
		$seed = "\$pref['fpwcode'] = 0; e107::getConfig()->set('mail_log_options', '1,0'); ";
		$seed .= "\$_POST = array('pwsubmit' => 1, 'email' => 'not-an-address', 'username' => '" . self::NAME . "'); ";

		$page = $this->renderInBootedCli('fpw.php', $seed, '', array('USER' => false, 'ADMINPERMS' => ''));

		$this->assertStringContainsString('If that address belongs to an account here', $page);
		$this->assertEmpty(e107::getDb()->retrieve('tmp', 'tmp_info', "tmp_ip = 'pwreset' AND tmp_info LIKE '" . $this->userId . "#%'"));
	}
}
