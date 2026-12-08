<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

/**
 * What the emails of {@see private_message} say, what {@see private_message::pm_send_notify()} reports about the one it sends (which the plugin's Test button shows the administrator), and what sending one leaves of the request's time limit.
 */
class private_messageNotifyTest extends \Test\Unit
{
	use \Test\MemberRows;

	const MAILER = 'core/e107/singleton/e107Email';

	const QUOTES_AS_TEXT = 'Ask &quot;why&quot; &amp; &#039;how&#039;';

	/** @var object|null */
	private $mailer;

	/** @var bool */
	private $createdPrivateMsgTable = false;

	protected function _before()
	{
		require_once(e_PLUGIN . 'pm/pm_class.php');
		require_once(e_HANDLER . 'mail.php');
		e107::includeLan(e_PLUGIN . 'pm/languages/' . e_LANGUAGE . '.php');

		$this->mailer = e107::getRegistry(self::MAILER);
	}

	protected function _after()
	{
		e107::setRegistry(self::MAILER, $this->mailer);
		$this->dropMemberRows();
		$this->dropPrivateMsgTable();
	}

	/**
	 * e107Email::sendEmail() answers a failed send with the mailer's error message, never with false.
	 */
	public function testANotificationThatCouldNotBeSentIsReportedAsNotSent()
	{
		$this->haveMailerAnswering('Could not execute: /bin/false');

		$pm = new private_message();

		self::assertFalse($pm->pm_send_notify(null, $this->pmInfo(), 1),
			'A notification the mailer could not send must not be reported as sent.');
	}

	public function testANotificationThatWasSentIsReportedAsSent()
	{
		$this->haveMailerAnswering(true);

		$pm = new private_message();

		self::assertTrue($pm->pm_send_notify(null, $this->pmInfo(), 1));
	}

	public function testANotificationPrintsTheSendersStoredNameAsText()
	{
		$this->assertPrintsTheStoredNameAsText($this->htmlPartOf($this->noticeSentFrom(self::storedName())));
	}

	public function testANotificationPrintsTheQuotesInTheSendersNameEncodedOnce()
	{
		self::assertStringContainsString(self::QUOTES_AS_TEXT, $this->htmlPartOf($this->noticeSentFrom('Ask "why" & \'how\'')));
	}

	public function testANotificationPrintsTheTagsOfItsStoredSubjectAsText()
	{
		self::assertStringContainsString('&lt;b&gt;bold&lt;/b&gt;', $this->htmlPartOf($this->noticeSentFrom('sender', '<b>bold</b>')));
	}

	public function testANotificationPrintsItsStoredSubjectEncodedOnce()
	{
		self::assertStringContainsString(self::QUOTES_AS_TEXT, $this->htmlPartOf($this->noticeSentFrom('sender', self::QUOTES_AS_TEXT)));
	}

	public function testANewMessagesNotificationCarriesTheSubjectAsAMembersMessageStoresIt()
	{
		$html = $this->htmlPartOf($this->withPostClasses(e_UC_NOBODY, e_UC_NOBODY, function ()
		{
			return $this->noticeOfAMessageWith('<b>bold</b> & more');
		}));

		self::assertStringContainsString('bold &amp; more', $html);
		self::assertStringNotContainsString('b&gt;', $html);
	}

	public function testAQueuedMessagesNotificationCarriesTheSubjectTheQueueStores()
	{
		self::assertStringContainsString(self::QUOTES_AS_TEXT, $this->htmlPartOf($this->noticeOfAMessageWith(self::QUOTES_AS_TEXT, true)));
	}

	/**
	 * @return array[] the execution time limit in force before a send, whether the send comes from the queue, and the limit in force after it
	 */
	public function timeLimitsAroundASend()
	{
		return array(
			'none, to one member'         => array(0, false, 0),
			'none, from the queue'        => array(0, true, 0),
			'ten seconds, to one member'  => array(10, false, 20),
			'ten seconds, from the queue' => array(10, true, 30),
			'ten minutes, to one member'  => array(600, false, 600),
			'ten minutes, from the queue' => array(600, true, 600),
		);
	}

	/**
	 * @dataProvider timeLimitsAroundASend
	 * @param int $before
	 * @param bool $queued
	 * @param int $after
	 */
	public function testANewMessageOnlyEverLengthensATimeLimitInForce($before, $queued, $after)
	{
		$found = (int) ini_get('max_execution_time');
		set_time_limit($before);

		try
		{
			$this->noticeOfAMessageWith('e107tests time limit', $queued);

			self::assertSame((string) $after, ini_get('max_execution_time'));
		}
		finally
		{
			set_time_limit($found);
		}
	}

	public function testAReadReceiptPrintsTheReadersStoredNameAsText()
	{
		$this->assertPrintsTheStoredNameAsText($this->htmlPartOf($this->receiptSentFor(self::storedName())));
	}

	public function testAReadReceiptPrintsItsStoredSubjectEncodedOnce()
	{
		self::assertStringContainsString(self::QUOTES_AS_TEXT, $this->htmlPartOf($this->receiptSentFor('reader', self::QUOTES_AS_TEXT)));
	}

	/**
	 * @param bool|string $answer what sendEmail() returns
	 * @return void
	 */
	private function haveMailerAnswering($answer)
	{
		e107::setRegistry(self::MAILER, $this->make('e107Email', array('sendEmail' => $answer)));
	}

	/**
	 * @param string $senderName the stored display name of the member who sent the message
	 * @param string|null $subject the message's subject as stored, pmInfo()'s when null
	 * @return string the notice as the mailer handed it to sendmail
	 */
	private function noticeSentFrom($senderName, $subject = null)
	{
		$pmInfo = $this->pmInfo();
		$pmInfo['from_id'] = $this->haveMemberNamed($senderName, 'e107tests_pm_notify_sender');

		if($subject !== null)
		{
			$pmInfo['pm_subject'] = $subject;
		}

		return $this->mailSentBy(function () use ($pmInfo)
		{
			return (new private_message())->pm_send_notify(null, $pmInfo, 1);
		});
	}

	/**
	 * @param string $subject the subject as the sender posts it, or as the queue stores it when $queued
	 * @param bool $queued whether the cron task sends the message from the queue, rather than its sender
	 * @return string the notice {@see private_message::add()} sends a member about the message
	 */
	private function noticeOfAMessageWith($subject, $queued = false)
	{
		$this->requirePrivateMsgTable();
		$recipient = e107::user($this->haveMemberNamed('recipient', 'e107tests_pm_notify_recipient'));
		$restore = $this->withConfigPrefs(e107::getPlugConfig('pm'), array('notify_class' => e_UC_MEMBER));

		$vars = $queued ? array(
			'pm_from'        => USERID,
			'pm_sent'        => time(),
			'pm_read'        => 0,
			'pm_subject'     => $subject,
			'pm_text'        => 'e107tests notify message',
			'pm_sent_del'    => 0,
			'pm_read_del'    => 0,
			'pm_attachments' => '',
			'pm_option'      => '',
			'pm_size'        => 0,
			'to_array'       => array($recipient),
		) : array(
			'from_id'    => USERID,
			'pm_subject' => $subject,
			'pm_message' => 'e107tests notify message',
			'to_info'    => $recipient,
		);

		try
		{
			return $this->mailSentBy(function () use ($vars, $queued)
			{
				(new private_message())->add($vars, $queued);

				return true;
			});
		}
		finally
		{
			$restore();
			e107::getDb()->createQueryBuilder()->delete('private_msg')->where('pm_to', $recipient['user_id'])->execute();
		}
	}

	/**
	 * @param string $readerName the stored display name of the member who read the message
	 * @param string $subject the message's subject as stored
	 * @return string the receipt as the mailer handed it to sendmail
	 */
	private function receiptSentFor($readerName, $subject = 'Receipt test subject')
	{
		return $this->mailSentBy(function () use ($readerName, $subject)
		{
			return (new private_message())->pm_send_receipt(array(
				'pm_id'      => 5,
				'pm_sent'    => time(),
				'pm_subject' => $subject,
				'sent_name'  => $readerName,
				'from_name'  => 'receipt-test',
				'from_email' => 'receipt-test@example.invalid',
			));
		});
	}

	/**
	 * @param callable $send sends one mail, through {@see e107::getEmail()} or sendemail(), and returns whether it was sent
	 * @return string the mail as the mailer handed it to sendmail
	 */
	private function mailSentBy(callable $send)
	{
		$capture = tempnam(sys_get_temp_dir(), 'e107tests_pm_mail');
		$script = $capture.'.sh';
		file_put_contents($script, "cat > '".$capture."'\n");

		$sendmail = array('mailer' => 'sendmail', 'sendmail' => '/bin/sh '.$script);
		$overrides = isset($GLOBALS['EMAIL_OVERRIDES']) ? $GLOBALS['EMAIL_OVERRIDES'] : null;
		$GLOBALS['EMAIL_OVERRIDES'] = $sendmail;
		e107::setRegistry(self::MAILER, new e107Email($sendmail));

		try
		{
			self::assertTrue($send());

			return file_get_contents($capture);
		}
		finally
		{
			$GLOBALS['EMAIL_OVERRIDES'] = $overrides;
			unlink($script);
			unlink($capture);
		}
	}

	/**
	 * @param string $html the HTML part of a sent mail
	 * @return void
	 */
	private function assertPrintsTheStoredNameAsText($html)
	{
		$mail = new DOMDocument();
		$mail->loadHTML($html, LIBXML_NOERROR);

		self::assertSame(0, $mail->getElementsByTagName('name-x')->length);
		self::assertStringContainsString(self::storedName(), $mail->textContent);
		self::assertStringContainsString(self::storedNameAsText(), $html);
	}

	/**
	 * @param string $mime a message as sendmail is handed it
	 * @return string its HTML part, decoded
	 */
	private function htmlPartOf($mime)
	{
		self::assertSame(1, preg_match('#^Content-Type: text/html;[^\n]*\n(?:Content-Transfer-Encoding: ([\w-]+)\r?\n)?\r?\n(.*?)\r?\n--#ms', $mime, $part), "No HTML part in:\n".$mime);

		return $part[1] === 'quoted-printable' ? quoted_printable_decode($part[2]) : $part[2];
	}

	/**
	 * @return array the message the plugin's Test button notifies about
	 */
	private function pmInfo()
	{
		return array(
			'pm_sent'    => time(),
			'pm_subject' => 'Notify test subject',
			'from_id'    => 1,
			'to_info'    => array(
				'user_id'    => 1,
				'user_name'  => 'notify-test',
				'user_email' => 'notify-test@example.invalid',
			),
		);
	}

	/**
	 * The unit install carries no plugin tables, so the table the pm plugin declares is built from its own schema file, for {@see private_messageNotifyTest::dropPrivateMsgTable()} to drop again.
	 */
	private function requirePrivateMsgTable()
	{
		$db = e107::getDb();

		if($db->isTable('private_msg'))
		{
			return;
		}

		$catalogue = new \e107\Database\Schema\Declared\SqlFileCatalogue();
		$declared = $catalogue->parse(file_get_contents(e_PLUGIN . 'pm/pm_sql.php'), 'pm');

		self::assertArrayHasKey('private_msg', $declared, 'pm_sql.php no longer declares private_msg');

		$created = $db->schema()->createTableRaw('private_msg',
			$db->createQueryBuilder()->raw($declared['private_msg']->getBody()));

		self::assertNotEmpty($created, 'Could not create the private_msg table pm_sql.php declares');

		$this->createdPrivateMsgTable = true;
	}

	/**
	 * @return void
	 */
	private function dropPrivateMsgTable()
	{
		if($this->createdPrivateMsgTable)
		{
			e107::getDb()->schema()->dropTable('private_msg');
			$this->createdPrivateMsgTable = false;
		}
	}
}
