<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A bounce marks an account only when it carries an identifier this site signed on mail it sent, so nobody can bounce an account by writing one.
 */
class mailBounceIdentifierTest extends \Codeception\Test\Unit
{
	use \Test\CorePrefs;

	const NAME = 'bounceprobe';

	const SOURCE = 8301;

	const TARGET = 8302;

	const GUEST_TARGET = 8303;

	/** @var int */
	private $userId;

	protected function _before()
	{
		require_once(e_HANDLER . 'mail_manager_class.php');
		require_once(e_HANDLER . 'user_handler.php');

		$this->userId = (int) e107::getDb()->insert('user', array(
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
		$this->assertGreaterThan(0, $this->userId);

		e107::getDb()->insert('mail_content', array(
			'mail_source_id'      => self::SOURCE,
			'mail_content_status' => 0,
			'mail_total_count'    => 1,
			'mail_sent_count'     => 1,
			'mail_create_app'     => 'core',
			'mail_title'          => self::NAME,
			'mail_subject'        => self::NAME,
			'mail_body'           => self::NAME,
			'mail_other'          => e107::serialize(array('mail_selectors' => array('core' => array('email_to' => 'all'))), false),
		));

		e107::getDb()->insert('mail_recipients', array(
			'mail_target_id'       => self::TARGET,
			'mail_recipient_id'    => $this->userId,
			'mail_recipient_email' => self::NAME . '@example.com',
			'mail_recipient_name'  => self::NAME,
			'mail_status'          => 0,
			'mail_detail_id'       => self::SOURCE,
			'mail_target_info'     => '',
		));
	}

	protected function _after()
	{
		e107::getDb()->delete('audit_log', 'dblog_user_id = ' . $this->userId);
		e107::getDb()->delete('user', 'user_id = ' . $this->userId);
		e107::getDb()->delete('mail_content', 'mail_source_id = ' . self::SOURCE);
		e107::getDb()->delete('mail_recipients', 'mail_target_id IN (' . self::TARGET . ', ' . self::GUEST_TARGET . ')');
	}

	/**
	 * @dataProvider identifiersThisSiteDidNotSign
	 * @param callable $identify the identifier and the address a bounce would carry, given the account's id
	 */
	public function testABounceThisSiteDidNotSignLeavesTheAccountAlone($identify)
	{
		list($identifier, $address) = $identify($this->userId);

		(new e107MailManager())->markBounce($identifier, $address);

		$this->assertSame(array('user_ban' => '0', 'user_email' => self::NAME . '@example.com'), $this->account());
	}

	/**
	 * @return array the identifier shapes e107 used to send, one with a signature under another key, and an address with no identifier
	 */
	public function identifiersThisSiteDidNotSign()
	{
		return array(
			'user id'                 => array(function ($uid) { return array((string) $uid, ''); }),
			'mailout id with its md5' => array(function ($uid) { $id = $uid . '/' . self::SOURCE . '/' . self::TARGET . '/'; return array($id . md5($id), ''); }),
			'another signature'       => array(function ($uid) { return array($uid . '/' . str_repeat('0', 32), ''); }),
			'address alone'           => array(function ($uid) { return array('', self::NAME . '@example.com'); }),
		);
	}

	public function testABounceOfASingleEmailMarksItsRecipient()
	{
		(new e107MailManager())->markBounce($this->signed((string) $this->userId));

		$this->assertSame(array('user_ban' => (string) USER_EMAIL_BOUNCED, 'user_email' => ''), $this->account());
	}

	public function testABounceOfAMailoutCopyMarksItsRecipient()
	{
		$manager = new e107MailManager();
		$make = new ReflectionMethod($manager, 'makeEmailBlock');
		$make->setAccessible(true);
		$copy = $make->invoke($manager, array(
			'mail_recipient_id' => $this->userId,
			'mail_source_id'    => self::SOURCE,
			'mail_target_id'    => self::TARGET,
			'mail_target_info'  => array(),
			'mail_send_style'   => 'textonly',
		));

		$manager->markBounce($this->signed($copy['e107_header']));

		$this->assertSame(array('user_ban' => (string) USER_EMAIL_BOUNCED, 'user_email' => ''), $this->account());
	}

	/**
	 * @dataProvider statusesABounceLeavesAlone
	 * @param string $statusName
	 */
	public function testABounceLeavesAnAccountThatIsNotValidatedAsItWas($statusName)
	{
		$status = constant($statusName);
		$this->setStatus($status);

		(new e107MailManager())->markBounce($this->signed((string) $this->userId));

		$this->assertSame(array('user_ban' => (string) $status, 'user_email' => self::NAME . '@example.com'), $this->account());
	}

	/**
	 * @return array the names of every account status other than validated and bounced
	 */
	public function statusesABounceLeavesAlone()
	{
		return array(
			'banned'           => array('USER_BANNED'),
			'unactivated'      => array('USER_REGISTERED_NOT_VALIDATED'),
			'deleted in Users' => array('USER_BOUNCED_RESET'),
			'temporary'        => array('USER_TEMPORARY_ACCOUNT'),
		);
	}

	public function testOnlyABounceThatMarksTheAccountIsAudited()
	{
		e107::getLog();
		$restore = $this->withCorePrefs(array('user_audit_opts' => array(USER_AUDIT_MAIL_BOUNCE => 1)));

		try
		{
			$this->setStatus(USER_BANNED);
			(new e107MailManager())->markBounce($this->signed((string) $this->userId));
			$whileBanned = $this->bounceAuditCount();

			$this->setStatus(USER_VALIDATED);
			(new e107MailManager())->markBounce($this->signed((string) $this->userId));
			$afterMarking = $this->bounceAuditCount();
		}
		finally
		{
			$restore();
		}

		$this->assertSame(array(0, 1), array($whileBanned, $afterMarking));
	}

	public function testAMailoutBounceForNoAccountMarksNoAccount()
	{
		e107::getDb()->insert('mail_recipients', array(
			'mail_target_id'       => self::GUEST_TARGET,
			'mail_recipient_id'    => 0,
			'mail_recipient_email' => self::NAME . '@example.com',
			'mail_recipient_name'  => 'guest',
			'mail_status'          => 0,
			'mail_detail_id'       => self::SOURCE,
			'mail_target_info'     => '',
		));
		$before = $this->accounts();

		try
		{
			(new e107MailManager())->markBounce($this->signed('0/' . self::SOURCE . '/' . self::GUEST_TARGET), self::NAME . '@example.com');
			$after = $this->accounts();
		}
		finally
		{
			foreach($before as $row)
			{
				e107::getDb()->update('user', array('data' => array('user_ban' => $row['user_ban'], 'user_email' => $row['user_email']), 'WHERE' => 'user_id = ' . (int) $row['user_id']));
			}
		}

		$this->assertSame($before, $after);
	}

	public function testASecretThatCannotBeSavedSignsNothingAndIsNotKept()
	{
		$config = e107::getConfig();
		$stored = $config->get('token_secret');
		$config->remove('token_secret');
		$config->addValidationError('mailBounceIdentifierTest');

		try
		{
			$mail = new e107Email();
			$mail->arraySet(array('e107_header' => '7'));
			$kept = $config->get('token_secret');
		}
		finally
		{
			$config->getValidator()->reset();
			$config->set('token_secret', $stored);
		}

		$this->assertSame(array(), array_filter($mail->getCustomHeaders(), function ($header) { return $header[0] === 'X-e107-id'; }));
		$this->assertNull($kept);
	}

	/**
	 * A queued mail that wasn't written on the Mail page, such as a notification, holds no mail_selectors.
	 */
	public function testABounceOfAQueuedEmailWithoutSelectorsIsAccepted()
	{
		e107::getDb()->update('mail_content', array('data' => array('mail_other' => e107::serialize(array(), false)), 'WHERE' => 'mail_source_id = ' . self::SOURCE));

		$this->assertFalse((new e107MailManager())->markBounce($this->signed($this->userId . '/' . self::SOURCE . '/' . self::TARGET)), 'The bounce was reported as an error.');

		$this->assertSame((string) MAIL_STATUS_BOUNCED, (string) e107::getDb()->retrieve('mail_recipients', 'mail_status', 'mail_target_id = ' . self::TARGET));
	}

	/**
	 * The signature is HKDF-SHA256 over token_secret, pinned by known answers.
	 */
	public function testTheSignatureIsKeyedFromTheSitesTokenSecret()
	{
		$restore = $this->withCorePrefs(array('token_secret' => str_repeat('0123456789abcdef', 8)));

		try
		{
			$this->assertSame('7/d44d8f24aab53ce9e37b4156cc0eae0c', $this->signed('7'));
			$this->assertSame('7/2/3/102a0f34f9ddb96c7b97a0e13b7c1c3d', $this->signed('7/2/3'));
		}
		finally
		{
			$restore();
		}
	}

	/**
	 * @param string $id
	 * @return string the identifier header's value as the mailer writes it for mail sent with $id
	 */
	private function signed($id)
	{
		$mail = new e107Email();
		$mail->arraySet(array('e107_header' => $id));

		foreach($mail->getCustomHeaders() as $header)
		{
			if($header[0] === 'X-e107-id')
			{
				return $header[1];
			}
		}

		$this->fail('The mail was given no identifier header.');
	}

	/**
	 * @return array every account's id, ban state and address as stored
	 */
	private function accounts()
	{
		return e107::getDb()->retrieve('user', 'user_id, user_ban, user_email', '1 ORDER BY user_id', true);
	}

	/**
	 * @param int $status
	 * @return void
	 */
	private function setStatus($status)
	{
		e107::getDb()->update('user', array('data' => array('user_ban' => (int) $status), 'WHERE' => 'user_id = ' . $this->userId));
	}

	/**
	 * @return int how many mail bounce entries the user audit log holds for the account
	 */
	private function bounceAuditCount()
	{
		return (int) e107::getDb()->count('audit_log', '(*)', "dblog_user_id = " . $this->userId . " AND dblog_eventcode = 'USER_" . USER_AUDIT_MAIL_BOUNCE . "'");
	}

	/**
	 * @return array the account's ban state and address as stored
	 */
	private function account()
	{
		return e107::getDb()->retrieve('user', 'user_ban, user_email', 'user_id = ' . $this->userId);
	}
}
