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
 * What e107MailManager::sendEmails() answers for a send it makes at once, rather than through the queue, and what
 * the queue reads back of an email it saved.
 */
class e107MailManagerTest extends \Codeception\Test\Unit
{
	use \Test\CorePrefs;
	use \Test\Locales;

	const TURKISH_LOCALE = array('tr_TR.UTF-8', 'tr_TR.utf8');

	/** @var int[] */
	private $saved = array();

	/** @var int[] user_id of each account that a test made */
	private $members = array();

	protected function _before()
	{
		require_once(e_HANDLER . 'mail_manager_class.php');
	}

	protected function _after()
	{
		foreach($this->saved as $id)
		{
			e107::getDb()->delete('mail_recipients', 'mail_detail_id = ' . (int) $id);
			e107::getDb()->delete('mail_content', 'mail_source_id = ' . (int) $id);
		}

		foreach($this->members as $id)
		{
			e107::getDb()->delete('user', 'user_id = ' . (int) $id);
		}
	}

	/**
	 * e107Email::sendEmail() answers a failed send with the mailer's error message, never with false.
	 */
	public function testAnEmailTheMailerCouldNotSendIsReportedAsNotSent()
	{
		self::assertFalse($this->sendThrough('Could not execute: /bin/false'),
			'An email the mailer could not send must not be reported as sent.');
	}

	public function testAnEmailTheMailerSentIsReportedAsSent()
	{
		self::assertTrue($this->sendThrough(true));
	}

	/**
	 * A mail that wasn't written on the Mail page, such as a notification, holds no mail_selectors.
	 */
	public function testAQueuedEmailWithoutSelectorsReachesEveryRecipientOnce()
	{
		$recipients = array();
		for($i = 1; $i <= 6; $i++)
		{
			$recipients[] = $this->recipient('queue-' . $i . '@example.invalid');
		}

		(new e107MailManager())->sendEmails('notify', $this->email('notify'), $recipients);
		$this->saved[] = $id = (int) $this->lastSavedEmail()['mail_source_id'];

		$sent = array_merge($this->runQueue(4), $this->runQueue(4));

		self::assertSame(array_column($recipients, 'mail_recipient_email'), $sent);

		$email = $this->lastSavedEmail();
		self::assertSame(array($id, 0, 6, MAIL_STATUS_SENT), array_map('intval', array(
			$email['mail_source_id'], $email['mail_togo_count'], $email['mail_sent_count'], $email['mail_content_status'])));
	}

	/**
	 * @dataProvider emailsWhileTheQueueStandsStill
	 * @param int $queued days since the email was queued
	 * @param int $due days since its recipients were due
	 * @param int|null $sent days since the first of them was sent it
	 * @param int|null $moved days since the queue noted that it moved
	 * @param bool $goesOut whether the queue still sends it by itself
	 */
	public function testAQueueThatStoodStillLeavesOldEmailsToTheAdministrator($queued, $due, $sent, $moved, $goesOut)
	{
		$this->theQueueLastMoved($moved);
		$id = $this->queuedDaysAgo($queued, $due, $sent);
		$left = $sent === null ? array('a@example.invalid', 'b@example.invalid') : array('b@example.invalid');

		self::assertSame($goesOut ? $left : array(), $this->runQueue());
		self::assertSame($goesOut ? array() : array($id), $this->overdue());

		if(!$goesOut)
		{
			self::assertSame(1, (int) (new e107MailManager())->releaseEmails(array($id)));
			self::assertSame(array(), $this->overdue());
			self::assertSame($left, $this->runQueue(), 'Released, it reaches those who had not had it');
		}
	}

	public function emailsWhileTheQueueStandsStill()
	{
		return array(
			'queued today'                                 => array(0, 0, null, null, true),
			'six days old'                                 => array(6, 6, null, null, true),
			'eight days old'                               => array(8, 8, null, null, false),
			'begun, and stopped long ago'                  => array(20, 20, 9, null, false),
			'begun yesterday, before the queue kept a note' => array(20, 20, 1, null, false),
			'planned long ago for a date that has come'    => array(20, 1, null, null, true),
			'old, but the queue moved a month ago'         => array(20, 20, null, 31, true),
			'old, and the queue moved six weeks ago'       => array(20, 20, null, 42, false),
			'old, and the note is from a clock that was wrong' => array(20, 20, null, -3650, false),
			'old, and the note is from a clock that is a bit ahead' => array(20, 20, null, -1, true),
		);
	}

	public function testAnEmailPlannedForLaterIsNeitherHeldNorAStandstill()
	{
		$this->theQueueLastMoved(null);
		$this->plannedInDays(60);

		for($month = 1; $month <= 2; $month++)
		{
			self::assertSame(array(), $this->runQueue(), 'Its date has not come');
			$this->daysPass(29);
		}

		$behind = $this->queue(array($this->recipient('behind@example.invalid')));
		self::assertSame(array('behind@example.invalid'), $this->runQueue());
		$this->daysPass(3);

		self::assertSame(array('planned@example.invalid'), $this->runQueue());
		self::assertSame(array(), $this->overdue());
	}

	public function testAnEmailPlannedForLaterWaitsWhileAnotherIsSentAfterAStandstill()
	{
		$this->theQueueLastMoved(null);
		$this->plannedInDays(60);
		$this->daysPass(50);
		$this->queue(array($this->recipient('new@example.invalid')));

		self::assertSame(array('new@example.invalid'), $this->runQueue());
		self::assertSame(array(), $this->overdue());
	}

	public function testAnEmailWhoseLatestTimeIsOverIsNotReleased()
	{
		$this->theQueueLastMoved(null);
		$over = $this->queuedDaysAgo(20, 20, null);
		$other = $this->queuedDaysAgo(20, 20, null);
		e107::getDb()->update('mail_content', 'mail_last_date = ' . (time() - 60) . ' WHERE mail_source_id = ' . $over);
		e107::getDb()->update('mail_content', 'mail_last_date = ' . (time() + 3600) . ' WHERE mail_source_id = ' . $other);
		self::assertSame(array(), $this->runQueue());

		self::assertSame(1, (int) (new e107MailManager())->releaseEmails(array($over, $other)));
		self::assertSame(array($over), $this->overdue());
	}

	public function testReleasingOneOldEmailLeavesTheOthers()
	{
		$this->theQueueLastMoved(null);
		$ids = array($this->queuedDaysAgo(900, 900, null), $this->queuedDaysAgo(30, 30, null), $this->queuedDaysAgo(20, 20, null));
		self::assertSame(array(), $this->runQueue());

		self::assertSame(2, (int) (new e107MailManager())->releaseEmails(array($ids[0], $ids[2])));
		self::assertCount(4, $this->runQueue());
		self::assertSame(array($ids[1]), $this->overdue());
		self::assertSame(array(), $this->runQueue());
	}

	public function testAnEmailThatWasCancelledDoesNotMeanThatTheQueueMoves()
	{
		$this->theQueueLastMoved(null);
		$old = $this->queuedDaysAgo(20, 20, null);
		(new e107MailManager())->cancelEmail($this->queuedDaysAgo(0, 0, null));

		self::assertSame(array(), $this->runQueue());
		self::assertSame(array($old), $this->overdue());
	}

	public function testAnEmailBehindALongMailingWaitsForItsTurn()
	{
		$this->theQueueLastMoved(null);
		$this->queue(array_map(function($i) { return $this->recipient('long-' . $i . '@example.invalid'); }, range(1, 30)));
		$this->queue(array($this->recipient('behind@example.invalid')));

		$sent = array();
		for($day = 1; $day <= 16; $day++)
		{
			$sent = array_merge($sent, $this->runQueue(2));
			$this->daysPass(1);
		}

		self::assertCount(31, $sent);
		self::assertSame('behind@example.invalid', end($sent));
	}

	public function testATaskThatRunsOnceAMonthFinishesAMailingThoughItsFirstRunSendsNothing()
	{
		$this->theQueueLastMoved(null);
		$people = array(
			$this->recipient('gone-1@example.invalid', 4000000),
			$this->recipient('gone-2@example.invalid', 4000001),
		);
		$this->queue(array_merge($people, array_map(function($i) { return $this->recipient('monthly-' . $i . '@example.invalid'); }, range(1, 4))));

		$sent = array();
		for($month = 1; $month <= 3; $month++)
		{
			$sent = array_merge($sent, $this->runQueue(2));
			$this->daysPass(31);
		}

		self::assertCount(4, $sent);
	}

	public function testAnEmailGoesOutAfterTheMailingBeforeItIsDeleted()
	{
		$this->theQueueLastMoved(null);
		$mailing = $this->queue(array($this->recipient('mailing@example.invalid')));
		$this->queue(array($this->recipient('behind@example.invalid')));
		$this->runQueue(1);
		(new e107MailManager())->deleteEmail($mailing);
		$this->daysPass(20);

		self::assertSame(array('behind@example.invalid'), $this->runQueue());
	}

	public function testARunThatFindsNothingToSendCountsAsAMove()
	{
		$this->theQueueLastMoved(null);
		self::assertSame(array(), $this->runQueue());
		$this->queue(array($this->recipient('monthly@example.invalid')));
		$this->daysPass(20);

		self::assertSame(array('monthly@example.invalid'), $this->runQueue());
	}

	public function testARunThatBreaksIsNoMove()
	{
		$this->theQueueLastMoved(null);
		$id = $this->queue(array($this->recipient('a@example.invalid')));
		$stuck = $this->managerWhoseMailer(array('sendEmail' => function() { throw new RuntimeException('stuck'); }));

		try
		{
			$stuck->doEmailTask(1);
			self::fail('The run was meant to break');
		}
		catch(RuntimeException $e)
		{
			self::assertSame('stuck', $e->getMessage());
		}

		$this->daysPass(20);
		self::assertSame(array(), $this->runQueue());
		self::assertSame(array($id), $this->overdue());
	}

	/**
	 * Two runs at the same time can lose a count, so an email stays in the queue with nobody left.
	 */
	public function testAnEmailWithNobodyWaitingIsNotAnnounced()
	{
		$this->theQueueLastMoved(null);
		$id = $this->queuedDaysAgo(20, 20, null);
		e107::getDb()->update('mail_recipients', 'mail_status = ' . MAIL_STATUS_SENT . ' WHERE mail_detail_id = ' . $id);

		self::assertSame(array(), $this->runQueue());
		self::assertSame(array(), $this->overdue());
	}

	public function testAnEmailThatAnAdministratorPutOnHoldIsNotReleased()
	{
		$id = $this->queuedDaysAgo(20, 20, null);
		(new e107MailManager())->activateEmail($id, true);

		self::assertSame(array(), $this->overdue());
		self::assertSame(0, (new e107MailManager())->releaseEmails(array($id)));
		self::assertSame(MAIL_STATUS_HELD, (int) e107::getDb()->retrieve('mail_content', 'mail_content_status', 'mail_source_id = ' . $id));
	}

	/**
	 * @dataProvider queriesOfTheQueue
	 * @param string $method of the database handle
	 * @param string $table
	 */
	public function testAQueueThatCannotTellWhatIsOldSendsNothing($method, $table)
	{
		$this->theQueueLastMoved(null);
		$id = $this->queuedDaysAgo(900, 900, null);

		self::assertSame(array(), $this->runQueue(10, array('db' => array($method, $table))));
		self::assertSame(array(), $this->overdue(), 'It is not held on a guess either');
		self::assertSame(array(), $this->runQueue(), 'The failed run is no move');
		self::assertSame(array($id), $this->overdue());
	}

	public function queriesOfTheQueue()
	{
		return array(
			'when it last moved'  => array('select', 'core'),
			'holding what is old' => array('gen', 'UPDATE'),
		);
	}

	public function testAMemberIsKeptWhenTheLookupFails()
	{
		$member = $this->member('mailkept', 'a@example.invalid', 0);
		$id = $this->queue(array($this->recipient('a@example.invalid', $member)));

		self::assertSame(array(), $this->runQueue(10, array('db2' => array('count', 'user'))));
		self::assertSame(MAIL_STATUS_PENDING + e107MailManager::E107_EMAIL_MAX_TRIES, (int) e107::getDb()->retrieve('mail_recipients', 'mail_status', 'mail_detail_id = ' . $id));
		self::assertSame(array('a@example.invalid'), $this->runQueue());
	}

	/**
	 * @dataProvider membersSinceTheEmailWasQueued
	 * @param int|null $status the member's user_ban, or null for a member who is gone
	 * @param bool $gets
	 */
	public function testAQueuedEmailLeavesOutMembersWhoAreGone($status, $gets)
	{
		$db = e107::getDb();
		$member = $this->member('mailgone', 'a@example.invalid', (int) $status);
		if($status === null)
		{
			$db->delete('user', 'user_id = ' . $member);
		}

		$id = $this->queue(array($this->recipient('a@example.invalid', $member), $this->recipient('b@example.invalid')), array('mail_copy_to' => 'cc@example.invalid', 'mail_bcopy_to' => 'bcc@example.invalid'));
		$copies = array();

		self::assertSame($gets ? array('a@example.invalid', 'b@example.invalid') : array('b@example.invalid'), $this->runQueue(10, array(), $copies));
		self::assertSame(array('cc@example.invalid', 'bcc@example.invalid'), array_values(array_filter($copies)), 'The copies go out once, with the first message that is sent');

		$email = $db->retrieve('mail_content', '*', 'mail_source_id = ' . $id);
		self::assertSame(array(0, $gets ? 2 : 1, 0, MAIL_STATUS_SENT), array_map('intval', array(
			$email['mail_togo_count'], $email['mail_sent_count'], $email['mail_fail_count'], $email['mail_content_status'])));
		self::assertSame($gets ? MAIL_STATUS_SENT : MAIL_STATUS_CANCELLED, (int) $db->retrieve('mail_recipients', 'mail_status', 'mail_detail_id = ' . $id . ' ORDER BY mail_target_id LIMIT 1'));
	}

	public function membersSinceTheEmailWasQueued()
	{
		return array(
			'active'            => array(0, true),
			'not yet activated' => array(2, true),
			'mail came back'    => array(3, true),
			'banned'            => array(1, false),
			'set to Deleted'    => array(4, false),
			'closed by itself'  => array(5, false),
			'removed'           => array(null, false),
		);
	}

	public function testAnAddressThatAnotherAccountUsesStillGetsTheEmail()
	{
		$gone = $this->member('mailgone', 'same@example.invalid', 1);
		$here = $this->member('mailhere', 'same@example.invalid', 0);
		$this->queue(array($this->recipient('same@example.invalid', $gone), $this->recipient('same@example.invalid', $here)));

		self::assertSame(array('same@example.invalid'), $this->runQueue());
	}

	/**
	 * @param int|null $days ago; null when it isn't known, as after the update from a version that didn't note it
	 */
	private function theQueueLastMoved($days)
	{
		$db = e107::getDb();
		$db->delete('mail_recipients');
		$db->delete('mail_content');
		$db->delete('core', "e107_name = '" . e107MailManager::LAST_MOVE . "'");
		if($days !== null)
		{
			$db->insert('core', array('e107_name' => e107MailManager::LAST_MOVE, 'e107_value' => time() - $days * 86400));
		}
	}

	/**
	 * @param float $days
	 */
	private function daysPass($days)
	{
		$seconds = (int) ($days * 86400);

		e107::getDb()->update('mail_content', 'mail_create_date = mail_create_date - ' . $seconds . ' WHERE mail_source_id IN (' . implode(',', $this->saved) . ')');
		e107::getDb()->update('mail_recipients', 'mail_send_date = mail_send_date - ' . $seconds . ' WHERE mail_detail_id IN (' . implode(',', $this->saved) . ')');
		e107::getDb()->update('core', 'e107_value = e107_value - ' . $seconds . " WHERE e107_name = '" . e107MailManager::LAST_MOVE . "'");
	}

	/**
	 * @return int[] the emails that the queue holds, of those this test queued
	 */
	private function overdue()
	{
		return array_values(array_intersect((new e107MailManager())->getOverdueEmails(), $this->saved));
	}

	/**
	 * @param string $name
	 * @param string $address
	 * @param int $status user_ban
	 * @return int user_id
	 */
	private function member($name, $address, $status)
	{
		return $this->members[] = (int) e107::getDb()->insert('user', array('user_name' => $name, 'user_loginname' => $name, 'user_email' => $address, 'user_ban' => $status));
	}

	/**
	 * @param array $recipients
	 * @param array $email its fields other than the usual ones
	 * @return int its mail_source_id
	 */
	private function queue(array $recipients, array $email = array())
	{
		(new e107MailManager())->sendEmails('notify', $email + $this->email('notify'), $recipients, array('mail_force_queue' => 1));

		return $this->saved[] = (int) $this->lastSavedEmail()['mail_source_id'];
	}

	/**
	 * Send a draft to planned@example.invalid with an earliest time, as the Mail page does.
	 *
	 * @param int $days ahead
	 */
	private function plannedInDays($days)
	{
		$id = $this->queue(array($this->recipient('planned@example.invalid')));
		e107::getDb()->update('mail_content', 'mail_content_status = ' . MAIL_STATUS_SAVED . ' WHERE mail_source_id = ' . $id);

		self::assertTrue((new e107MailManager())->activateEmail($id, false, 0, time() + $days * 86400));
	}

	/**
	 * Queue an email for a@example.invalid and b@example.invalid.
	 *
	 * @param int $queued days ago
	 * @param int $due days ago
	 * @param int|null $sent days since the first of them was sent it
	 * @return int its mail_source_id
	 */
	private function queuedDaysAgo($queued, $due, $sent)
	{
		$id = $this->queue(array($this->recipient('a@example.invalid'), $this->recipient('b@example.invalid')));

		$db = e107::getDb();
		$db->update('mail_content', 'mail_create_date = ' . (time() - $queued * 86400) . ' WHERE mail_source_id = ' . $id);
		$db->update('mail_recipients', 'mail_send_date = ' . (time() - $due * 86400) . ' WHERE mail_detail_id = ' . $id);
		if($sent !== null)
		{
			$db->update('mail_recipients', 'mail_status = ' . MAIL_STATUS_SENT . ', mail_send_date = ' . (time() - $sent * 86400) . ' WHERE mail_detail_id = ' . $id . ' ORDER BY mail_target_id LIMIT 1');
			$db->update('mail_content', 'mail_togo_count = 1, mail_sent_count = 1 WHERE mail_source_id = ' . $id);
		}

		return $id;
	}

	/**
	 * @param int $limit
	 * @param array $failing database handle of the mail manager => array(method, start of its first argument) whose calls fail
	 * @param array $copies filled with the addresses that copies went to
	 * @return string[] the addresses that one run of the queue sends to
	 */
	private function runQueue($limit = 10, array $failing = array(), &$copies = array())
	{
		$sent = array();
		$manager = $this->managerWhoseMailer(array(
			'sendEmail' => function($address, $name, $email) use (&$sent, &$copies)
			{
				$sent[] = $address;
				$copies[] = isset($email['copy_to']) ? $email['copy_to'] : '';
				$copies[] = isset($email['bcopy_to']) ? $email['bcopy_to'] : '';

				return true;
			},
			'allSent'   => null,
		));

		foreach($failing as $handle => $call)
		{
			$db = new \e107\Reflection\ReflectionProperty('e107MailManager', $handle);
			$db->setValue($manager, $this->databaseThatFails($call[0], $call[1]));
		}

		$manager->doEmailTask($limit);

		return $sent;
	}

	/**
	 * @param string $method
	 * @param string $start of its first argument
	 * @return e_db a handle of its own on which such calls fail
	 */
	private function databaseThatFails($method, $start)
	{
		$real = e107::getDb('mailmanagertest');

		return $this->make(get_class($real), array_map(function($name) use ($real, $method, $start)
		{
			return function() use ($real, $name, $method, $start)
			{
				$arguments = func_get_args();

				return $name === $method && strpos($arguments[0], $start) === 0 ? false : call_user_func_array(array($real, $name), $arguments);
			};
		}, array_combine($names = array('select', 'gen', 'count', 'fetch', 'update', 'escape'), $names)));
	}

	/**
	 * @dataProvider senderNames
	 * @param string $name
	 */
	public function testAQueuedEmailReadsBackTheSenderNameItWasSavedWith($name)
	{
		foreach($this->readBack(array('mail_sender_name' => $name)) as $reader => $email)
		{
			self::assertSame($name, varset($email['mail_sender_name']), $reader);
			self::assertSame('', varset($email['mail_bcopy_to']), $reader);
		}
	}

	/**
	 * @return array[]
	 */
	public function senderNames()
	{
		return array(
			'an apostrophe' => array("O'Brien Ltd"),
			'a quoted key'  => array("Acme', 'mail_bcopy_to' => 'copy@example.invalid"),
		);
	}

	public function testAMailsTextNamesItsRecipientAsText()
	{
		$mail = $this->mailedBlock('<p>|USERNAME| |DISPLAYNAME|</p>', array(
			'USERNAME'    => '<em>Ann</em>',
			'DISPLAYNAME' => 'O&#039;Neill',
			'NAME'        => '<b>x</b>',
		));

		self::assertSame('<p>&lt;em&gt;Ann&lt;/em&gt; O&#039;Neill</p>', $mail['email_body']);
		self::assertSame('<em>Ann</em> O&#039;Neill', $mail['mail_body_alt']);
		self::assertSame('<em>Ann</em>', $mail['shortcodes']['USERNAME']);

		$mail = $this->mailedBlock('<p>|NAME|</p>', array('NAME' => '<b>x</b>'));

		self::assertSame('<p><b>x</b></p>', $mail['email_body']);
	}

	public function testAPlaceholderAnAdministratorWroteNamesTheRecipientAsText()
	{
		$mail = $this->mailedBlock('<p>{USERNAME} {NAME}</p>', array('USERNAME' => '<em>Ann</em>', 'NAME' => '<b>x</b>'), array(
			'mail_send_style' => 'default',
			'mail_body_parse' => 1,
		));

		self::assertSame('<p>&lt;em&gt;Ann&lt;/em&gt; <b>x</b></p>', $mail['email_body']);
	}

	public function testAMailsTextIsReadBeforeItsCodesAreFilledIn()
	{
		$link = '<a href=&quot;<!----|SIGNUP_LINK|><i title=&quot;b&quot;>-->&quot;>c</a>';
		$mail = $this->mailedBlock('<p>|USERNAME|</p>' . $link, array('USERNAME' => 'Ann', 'SIGNUP_LINK' => ''));

		self::assertStringStartsWith('<p>Ann</p><a href=&quot;&lt;!----', $mail['email_body']);
		self::assertStringNotContainsString('<!--', $mail['email_body']);

		$outlook = '<!--[if mso]><p>|USERNAME|</p><![endif]--><p title=&quot;|SIGNUP_LINK|&quot;>|USERNAME|</p>';
		$mail = $this->mailedBlock($outlook, array('USERNAME' => 'Ann', 'SIGNUP_LINK' => ''));

		self::assertSame('<!--[if mso]><p>Ann</p><![endif]--><p title=&quot;&quot;>Ann</p>', $mail['email_body']);
	}

	public function testACodeEndsNoCommentOfAMail()
	{
		$tail = '<i title=&quot;b&quot;>c</i>';
		$values = array('USERNAME' => 'Ann', 'SIGNUP_LINK' => '', 'UNSUBSCRIBE' => '', 'UNSUBSCRIBE_MESSAGE' => '', 'SUBJECT' => 'a --');

		foreach (array('<!-- |SUBJECT|>' . $tail . '-->', '<!-- a -|UNSUB|UNSUBSCRIBE|SCRIBE_MESSAGE|->' . $tail . '-->', '<!-- a -{NO_SUCH_CODE={b}->' . $tail . '-->', '<!-- a -{NO_SUCH_CODE=<}->' . $tail . '-->', '<iframe></ifr|UNSUB|UNSUBSCRIBE|SCRIBE_MESSAGE|ame>' . $tail . '</iframe>', '<!----|SIGNUP_LINK|>' . $tail . '-->', '<!-- a -|SIGNUP_LINK|->' . $tail . '-->', '<iframe><|SIGNUP_LINK|/iframe>' . $tail . '</iframe>', '<noscript><p title=&quot;<|SIGNUP_LINK|/noscript><i title=b&quot;>d</p></noscript>') as $body)
		{
			foreach (array(array(), array('mail_body_parse' => 1, 'mail_send_style' => 'blank')) as $options)
			{
				$mail = $this->mailedBlock('<p>|USERNAME|</p>' . $body, $values, $options);

				self::assertStringStartsWith('<p>Ann</p><', $mail['email_body']);
				self::assertStringContainsString('&lt;i', $mail['email_body']);
				self::assertStringNotContainsString('<i ', $mail['email_body']);
			}
		}
	}

	/**
	 * @return array[] the text of a mail as it is stored
	 */
	public function textsWithASignInValueOfThisSite()
	{
		return array(
			'a password'                       => array('<p>Password: {PASSWORD}</p>'),
			'both values and a full stop'      => array('<p>{LOGINNAME} / {PASSWORD}. Bye</p>'),
			'the link'                         => array('<p>Go to {ACTIVATION_LINK}.</p>'),
			'the address in a link'            => array('<p><a href=&quot;{ACTIVATION_URL}&quot;>b</a> or ({ACTIVATION_URL})</p>'),
			'a key in an address of this site' => array('<p><a class=&quot;b&quot; href=&quot;https://site.example/signup.php?activate.5.{SIGNUP_LINK}&quot;>c</a></p>'),
			'a key in a text'                  => array('<p>https://site.example/signup.php?activate.5.{SIGNUP_LINK}</p>'),
			'a picture of this site'           => array('<p><img src=&quot;https://site.example/b.php?{SIGNUP_LINK}&quot; alt=&quot;&quot; /></p>'),
			'beside a link to another site'    => array('<p>{PASSWORD} <a href=&quot;https://other.example/&quot;>b</a> https://other.example/</p>'),
			'the older spelling'               => array('<p>|LOGINNAME| |PASSWORD| |ACTIVATION_LINK|</p>'),
			'in quotation marks'               => array('<p>Go to \'https://site.example/login.php\' and sign in as {LOGINNAME}, &quot;{PASSWORD}&quot;</p>'),
			'between two quotations'           => array('<p>&quot;My Site&quot;<br />https://site.example/<br />Name: {LOGINNAME}<br />Password: {PASSWORD}<br />&quot;The team&quot;</p>'),
			'a sentence between quotations'    => array('<p>Welcome to &quot;My Site&quot;. Sign in at https://site.example/login.php, with the password {PASSWORD} today. Questions? See &quot;Help&quot;.</p>'),
			'a key as a whole address'         => array('<p>{SIGNUP_LINK} <a href=&quot;{SIGNUP_LINK}&quot;>b</a></p>'),
			'a language of its own domain'     => array('<p>https://site-fr.example/signup.php?activate.5.{SIGNUP_LINK}</p>'),
		);
	}

	/**
	 * @dataProvider textsWithASignInValueOfThisSite
	 * @param string $body
	 */
	public function testASignInValueIsFilledInWhereTheAddressIsOfThisSite($body)
	{
		list($mail, $values) = $this->mailWithSignInValues($body);
		$names = array();

		foreach ($values as $name => $value)
		{
			$names['{' . $name . '}'] = $value;
			$names['|' . $name . '|'] = $value;
		}

		self::assertSame(strtr($body, $names), $mail['email_body']);
	}

	/**
	 * @return array[] the text of a mail as it is stored, and with the blanks and line breaks it is sent with
	 */
	public function textsWithASignInValueBesideOtherText()
	{
		return array(
			'one paragraph after the other'   => array('<p>{ACTIVATION_URL}</p><p>https://site.example/</p><p>{PASSWORD}</p>', '<p> {ACTIVATION_URL} </p><p>https://site.example/</p><p> {PASSWORD} </p>'),
			'a sentence in front of it'       => array('<p>Your password is below.</p><p>{PASSWORD}</p><p>Please confirm your account.</p><p>{ACTIVATION_LINK}</p>', '<p>Your password is below.</p><p> {PASSWORD} </p><p>Please confirm your account.</p><p> {ACTIVATION_LINK} </p>'),
			'a sentence behind it'            => array('<p>Password: {PASSWORD}.</p><p>Bye</p>', '<p>Password: {PASSWORD}. </p><p>Bye</p>'),
			'the address of this site before' => array('<p>Welcome to https://site.example</p><p>{ACTIVATION_LINK}</p>', '<p>Welcome to https://site.example</p><p> {ACTIVATION_LINK} </p>'),
			'a typed address of this site'    => array('<p>Click:</p><p>https://site.example/signup.php?activate.5.{SIGNUP_LINK}</p><p>Bye</p>', '<p>Click:</p><p> https://site.example/signup.php?activate.5.{SIGNUP_LINK} </p><p>Bye</p>'),
			'the word and its address'        => array('<p>Click:https://site.example/signup.php?activate.5.{SIGNUP_LINK}</p>', '<p> Click: https://site.example/signup.php?activate.5.{SIGNUP_LINK} </p>'),
			'a link and the word before it'   => array('<p>Click:{ACTIVATION_URL} <a href=&quot;{ACTIVATION_URL}&quot;>b</a></p>', '<p>Click: {ACTIVATION_URL} <a href=&quot;{ACTIVATION_URL}&quot;>b</a></p>'),
			'two values with a slash'         => array('<p>{LOGINNAME}/{PASSWORD}</p>', '<p> {LOGINNAME} / {PASSWORD} </p>'),
			'the older spelling'              => array('<p>Password:|PASSWORD|</p>', '<p>Password: |PASSWORD| </p>'),
			'sentences in quotation marks'    => array('<p>&quot;My Site&quot;. Your password:{PASSWORD}. See &quot;Help&quot;.</p>', '<p>&quot;My Site&quot;. Your password: {PASSWORD} . See &quot;Help&quot;.</p>'),
			'signs of another script'         => array("<p>\xE8\xAF\xB7\xE7\x82\xB9\xE5\x87\xBB\xEF\xBC\x9A{ACTIVATION_LINK}</p>", "<p>\xE8\xAF\xB7\xE7\x82\xB9\xE5\x87\xBB\xEF\xBC\x9A {ACTIVATION_LINK} </p>"),
			'an address'                      => array('<p>http://other.example/{PASSWORD}</p>', '<p>http://other.example/ {PASSWORD} </p>'),
			'an address with a final dot'     => array('<p>www.other.example./?b={PASSWORD}</p>', '<p>www.other.example./?b= {PASSWORD} </p>'),
			'an address over two tags'        => array('<p>http://other.example/<b>{PASSWORD}</b></p>', '<p>http://other.example/<b> {PASSWORD} </b></p>'),
			'a host name'                     => array('<p>{PASSWORD}.other.example</p>', '<p> {PASSWORD} .other.example</p>'),
			'an address of a mailbox'         => array('<p>{LOGINNAME}@other.example</p>', '<p> {LOGINNAME} @other.example</p>'),
			'the link of this site behind it' => array('<p>http://other.example/{ACTIVATION_LINK}</p>', '<p>http://other.example/ {ACTIVATION_LINK} </p>'),
			'a folder of another computer'    => array('<p>\\\\other\\{PASSWORD}</p>', '<p>\\\\other\\ {PASSWORD} </p>'),
			'a control character'             => array("<p>http://other.example/?b=\x7f{PASSWORD}</p>", "<p>http://other.example/?b=\x7f {PASSWORD} </p>"),
			'a comment behind the address'    => array('<p>b</p><!-- <title> --><p>http://other.example/?b=<!-- c d -->{PASSWORD}</p><!-- </title> -->', '<p>b</p><!-- <title> --><p>http://other.example/?b=<!-- c d --> {PASSWORD} </p><!-- </title> -->'),
			'a paragraph in the same line'    => array('<p>b</p><!-- <title> --><p>http://other.example/?b=</p><p style=&quot;display:inline&quot;>{PASSWORD}</p><!-- </title> -->', '<p>b</p><!-- <title> --><p>http://other.example/?b=</p><p style=&quot;display:inline&quot;> {PASSWORD} </p><!-- </title> -->'),
			'a thin space'                    => array("<p>http://other.example/?b=\xE2\x80\x89{PASSWORD}</p>", "<p>http://other.example/?b=\xE2\x80\x89 {PASSWORD} </p>"),
			'a second address behind a mark'  => array('<p>https://site.example/`www.other.example/?b={PASSWORD}</p>', '<p>https://site.example/`www.other.example/?b= {PASSWORD} </p>'),
			'a second address behind a comma' => array('<p>https://site.example/,https://other.example/{PASSWORD}</p>', '<p>https://site.example/,https://other.example/ {PASSWORD} </p>'),
			'a quotation mark in between'     => array("<p>http://other.example/?b=\xC2\xAB{PASSWORD}</p>", "<p>http://other.example/?b=\xC2\xAB {PASSWORD} </p>"),
			'a comment for Outlook'           => array('<p>{PASSWORD}<!--[if mso]>.other.example<![endif]--></p>', '<p> {PASSWORD} <!--[if mso]>.other.example<![endif]--></p>'),
			'a space inside the scheme'       => array('<p>&quot;h ttp://other.example/?b= {PASSWORD}&quot;</p>', '<p>&quot;h ttp://other.example/?b=<br />{PASSWORD}<br />&quot;</p>'),
			'a mailbox in quotation marks'    => array('<p>&quot;b@other.example?subject=c {PASSWORD}&quot;</p>', '<p>&quot;b@other.example?subject=c<br />{PASSWORD}<br />&quot;</p>'),
			'this site in front of another'   => array('<p>&quot;https://site.example/,http://other.example/?b= {PASSWORD}&quot;</p>', '<p>&quot;https://site.example/,http://other.example/?b=<br />{PASSWORD}<br />&quot;</p>'),
			'a host that goes on'             => array('<p>&quot;https://site.example .other.example/ {PASSWORD}&quot;</p>', '<p>&quot;https://site.example .other.example/<br />{PASSWORD}<br />&quot;</p>'),
			'a space in quotation marks'      => array('<p>&quot;http://other.example/?b= {PASSWORD}&quot;</p>', '<p>&quot;http://other.example/?b=<br />{PASSWORD}<br />&quot;</p>'),
			'quotation marks in capitals'     => array('<p>&amp;QUOT;http://other.example/?b= {PASSWORD}&amp;QUOT;</p>', '<p>&amp;QUOT;http://other.example/?b=<br />{PASSWORD}<br />&amp;QUOT;</p>'),
			'quotation marks without an end'  => array('<p>&amp;quothttp://other.example/?b= {PASSWORD}&amp;#34</p>', '<p>&amp;quothttp://other.example/?b=<br />{PASSWORD}<br />&amp;#34</p>'),
			'a mailbox behind the sentence'   => array('<p>&quot;My Site&quot;: your password is {PASSWORD}. Write to b@other.example or see &quot;Help&quot;.</p>', '<p>&quot;My Site&quot;: your password is<br />{PASSWORD}<br />. Write to b@other.example or see &quot;Help&quot;.</p>'),
			'a line end in the source'        => array('<p>&quot;http://other.example/?b=&#13;{PASSWORD}&quot;</p>', '<p>&quot;http://other.example/?b=&#13;<br />{PASSWORD}<br />&quot;</p>'),
			'a mailbox behind a full stop'    => array('<p>&quot;{PASSWORD}. b@other.example&quot;</p>', '<p>&quot;<br />{PASSWORD}<br />. b@other.example&quot;</p>'),
		);
	}

	/**
	 * @dataProvider textsWithASignInValueBesideOtherText
	 * @param string $typed
	 * @param string $sent
	 */
	public function testASignInValueStandsApartFromTheTextBesideIt($typed, $sent)
	{
		foreach (array('blank' => array('{', '}'), 'textonly' => array('|', '|')) as $style => $signs)
		{
			list($mail, $values) = $this->mailWithSignInValues('<p>b</p>' . str_replace(array('{', '}'), $signs, $typed), $style);
			$names = array();

			foreach ($values as $name => $value)
			{
				$names['{' . $name . '}'] = $value;
				$names['|' . $name . '|'] = $value;
			}

			self::assertSame('<p>b</p>' . strtr($sent, $names), $mail['email_body'], $style);
		}
	}

	/**
	 * @return array[] the text of a mail, and the name in it
	 */
	public function textsWithASignInValueInAnotherAddress()
	{
		return array(
			'a link'                          => array('<a href=&quot;http://other.example/?b={PASSWORD}&quot;>c</a>', '{PASSWORD}'),
			'a link without a scheme'         => array('<a href=&quot;//other.example/{SIGNUP_LINK}&quot;>b</a>', '{SIGNUP_LINK}'),
			'a picture'                       => array('<img src=&quot;http://other.example/{SIGNUP_LINK}&quot; alt=&quot;b&quot;>', '{SIGNUP_LINK}'),
			'a style'                         => array('<p style=&quot;background:url(http://other.example/|SIGNUP_LINK|)&quot;>b</p>', '{SIGNUP_LINK}'),
			'the address of this site in it'  => array('<a href=&quot;http://other.example/?b={ACTIVATION_URL}&quot;>b</a>', '{ACTIVATION_URL}'),
			'this site as a sign-in name'     => array('<a href=&quot;https://site.example@other.example/{SIGNUP_LINK}&quot;>b</a>', '{SIGNUP_LINK}'),
			'a host that begins the same'     => array('<a href=&quot;https://site.example.other.example/{SIGNUP_LINK}&quot;>b</a>', '{SIGNUP_LINK}'),
			'another port'                    => array('<a href=&quot;https://site.example:8099/{SIGNUP_LINK}&quot;>b</a>', '{SIGNUP_LINK}'),
			'a password in any tag'           => array('<a href=&quot;https://site.example/?{PASSWORD}&quot;>b</a>', '{PASSWORD}'),
			'a sign-in name in any tag'       => array('<a href=&quot;https://site.example/?{LOGINNAME}&quot;>b</a>', '{LOGINNAME}'),
			'an address inside the address'   => array('<a href=&quot;https://site.example/?b=https://other.example/{SIGNUP_LINK}&quot;>c</a>', '{SIGNUP_LINK}'),
			'a port of another language'      => array('<a href=&quot;https://site-fr.example:8099/{SIGNUP_LINK}&quot;>b</a>', '{SIGNUP_LINK}'),
			'a style that begins like it'     => array('<p style=&quot;https://site.example/;background:url(http:other.example/{SIGNUP_LINK})&quot;>b</p>', '{SIGNUP_LINK}'),
			'a link with a style'             => array('<a href=&quot;https://site.example/{SIGNUP_LINK}&quot; style=&quot;background:url(//other.example/{SIGNUP_LINK})&quot;>b</a>', '{SIGNUP_LINK}'),
			'a style sheet'                   => array('<style>p{background:url(\'https://other.example/ {SIGNUP_LINK}\')}</style>', '{SIGNUP_LINK}'),
			'a comment mark in an address'    => array('<a href=&quot;https://&lt;!--[other.example/]&gt;site.example/{SIGNUP_LINK}&quot;>b</a>', '{SIGNUP_LINK}'),
			'a quotation mark in a bare one'  => array('<p>b</p><img alt=c&quot; title=http://other.example/{SIGNUP_LINK}>', '{SIGNUP_LINK}'),
			'angle brackets over two lines'   => array('<p>&lt;http://other.example/?b=<br />{PASSWORD}&gt;</p>', '{PASSWORD}'),
			'a mailbox in angle brackets'     => array('<p>&lt;{LOGINNAME} b@other.example&gt;</p>', '{LOGINNAME}'),
			'a link that reports its use'     => array('<a href=&quot;https://site.example/{SIGNUP_LINK}&quot; ping=&quot;https://other.example/&quot;>b</a>', '{SIGNUP_LINK}'),
			'a space in angle brackets'       => array('<p>&lt;http://other.example/?b= {PASSWORD}&gt;</p>', '{PASSWORD}'),
			'a space in marked brackets'      => array('<p>&lt;URL:http://other.example/?b= {PASSWORD}&gt;</p>', '{PASSWORD}'),
			'brackets named in capitals'      => array('<p>&amp;LT;http://other.example/?b= {PASSWORD}&amp;GT;</p>', '{PASSWORD}'),
			'bracket names without an end'    => array('<p>&amp;lthttp://other.example/?b= {PASSWORD}&amp;gt</p>', '{PASSWORD}'),
			'capitals without an end'         => array('<p>&amp;LThttp://other.example/?b= {PASSWORD}&amp;GT</p>', '{PASSWORD}'),
			'bracket numbers without an end'  => array('<p>&amp;#060http://other.example/?b= {PASSWORD}&amp;#62</p>', '{PASSWORD}'),
			'bracket numbers in sixteens'     => array('<p>&amp;#x3Chttp://other.example/?b= {PASSWORD}&amp;#X03e</p>', '{PASSWORD}'),
			'a longer name in brackets'       => array('<p>&amp;LT;http://other.example/?b= &amp;ltimes; {PASSWORD}&amp;GT;</p>', '{PASSWORD}'),
			'another longer name in brackets' => array('<p>&amp;LT;http://other.example/?b= &amp;gtdot; {PASSWORD}&amp;GT;</p>', '{PASSWORD}'),
			'an end with a stroke through it' => array('<p>&lt;http://other.example/?b= {PASSWORD}&amp;nvgt;</p>', '{PASSWORD}'),
			'capitals inside brackets'        => array('<!--[if mso]><p>&lt;http://other.example/?b= &LT; {PASSWORD}&gt;</p><![endif]-->', '{PASSWORD}'),
			'a number in front of the value'  => array('<!--[if mso]><p>&lt;http://other.example/?b= &#60{PASSWORD}&gt;</p><![endif]-->', '{PASSWORD}'),
			'a style with another end in it'  => array('<!--[if mso]><style></select> p{background:url(\'https://other.example/ {PASSWORD}\')}</style><![endif]-->', '{PASSWORD}'),
			'a tag in an open quotation'      => array('<img src=&quot;http://other.example/?b=>{PASSWORD}&quot; \'>', '{PASSWORD}'),
			'a base of another site'          => array('<base href=&quot;http://other.example/&quot;><a href=&quot;{SIGNUP_LINK}&quot;>b</a>', '{SIGNUP_LINK}'),
		);
	}

	/**
	 * @dataProvider textsWithASignInValueInAnotherAddress
	 * @param string $body
	 * @param string $name
	 */
	public function testAnAddressOfAnotherSiteShowsTheNameOfASignInValue($body, $name)
	{
		foreach (array('blank' => $body, 'textonly' => strtr($body, '{}', '||')) as $style => $typed)
		{
			list($mail, $values) = $this->mailWithSignInValues('<p>|USERNAME|</p>' . $typed, $style);

			self::assertStringStartsWith('<p>Ann</p>', $mail['email_body']);
			self::assertStringContainsString($name, $mail['email_body']);
			self::assertStringNotContainsString($values[trim($name, '{}')], $mail['email_body']);
		}
	}

	public function testANameWithACodeInItIsShown()
	{
		foreach (array('PASSWORD' => '<p>http://other.example/?b=|PASS{NO_SUCH_CODE}WORD|</p>', 'SIGNUP_LINK' => '<!--[if mso]><img src=&quot;http://other.example/|SIGNUP{NO_SUCH_CODE}_LINK|&quot; /><![endif]-->') as $name => $body)
		{
			list($mail, $values) = $this->mailWithSignInValues($body);

			self::assertStringContainsString('{' . $name . '}', $mail['email_body']);
			self::assertStringNotContainsString($values[$name], $mail['email_body']);
		}
	}

	public function testASignInValueStandsApartInASubject()
	{
		$values = array('PASSWORD' => 'pw9pw9');

		$mail = $this->mailedBlock('<p>|PASSWORD|</p>', $values, array('mail_subject' => 'https://other.example/{PASSWORD}'));
		self::assertSame(array('https://other.example/ {PASSWORD} ', '<p> pw9pw9 </p>'), array($mail['subject'], $mail['email_body']));

		$mail = $this->mailedBlock('<p>|PASSWORD|</p>', $values, array('mail_subject' => "https://other.example/?b=\n{PASSWORD}"));
		self::assertSame("https://other.example/?b= \n {PASSWORD} \n ", $mail['subject']);

		$mail = $this->mailedBlock('<p>|PASSWORD|</p>', $values, array('mail_subject' => 'Your password'));
		self::assertSame('<p>pw9pw9</p>', $mail['email_body']);
	}

	public function testWithoutASiteAddressOnlyAnAddressOfTheMailItselfHoldsASignInValue()
	{
		$config = e107::getConfig();
		$restorePrefs = $this->withCorePrefs(array('siteurl' => '/', 'trusted_hosts' => ''));
		$body = '<p>https://site.example/?{SIGNUP_LINK}</p>';
		$values = array('SIGNUP_LINK' => 'k3yk3y');
		$email = array('mail_send_style' => 'blank', 'mail_body_parse' => 1);

		try
		{
			$unknown = $this->mailedBlock($body, $values, $email);
			$own = $this->mailedBlock($body, $values + array('ACTIVATION_URL' => 'https://site.example/signup.php?b'), $email);
			$config->set('siteurl', 'https://site.example/');
			$known = $this->mailedBlock($body, $values, $email);
		}
		finally
		{
			$restorePrefs();
		}

		self::assertSame(array(strtr($body, array('{SIGNUP_LINK}' => ' k3yk3y ')), strtr($body, array('{SIGNUP_LINK}' => 'k3yk3y')), strtr($body, array('{SIGNUP_LINK}' => 'k3yk3y'))), array($unknown['email_body'], $own['email_body'], $known['email_body']));
	}

	public function testTheAddressAMainAdministratorUsedCountsOnlyWhereSiteUrlHasNoHost()
	{
		$config = e107::getConfig();
		$restorePrefs = $this->withCorePrefs(array('siteurl' => '/', 'trusted_hosts' => ''));
		$body = '<p>https://site.example/?{SIGNUP_LINK}</p>';
		$email = array('mail_send_style' => 'blank', 'mail_body_parse' => 1, 'mail_site' => 'https://site.example');
		$shown = array();

		try
		{
			foreach (array('/', 'https://main.example/') as $siteUrl)
			{
				$config->set('siteurl', $siteUrl);
				$mail = $this->mailedBlock($body, array('SIGNUP_LINK' => 'k3yk3y'), $email);
				$shown[] = $mail['email_body'];
			}

			$config->set('siteurl', '/');
			$mail = $this->mailedBlock(str_replace('site.', 'other.', $body), array('SIGNUP_LINK' => 'k3yk3y'), $email);
			$shown[] = $mail['email_body'];
		}
		finally
		{
			$restorePrefs();
		}

		self::assertSame(array('<p>https://site.example/?k3yk3y</p>', '<p>https://site.example/? k3yk3y </p>', '<p>https://other.example/? k3yk3y </p>'), $shown);
	}

	public function testAMailSavedByAnotherScriptKeepsNoAddressOfTheSite()
	{
		$manager = new e107MailManager();
		$mail = array('mail_title' => 'b', 'mail_body_author' => 1, 'mail_site' => 'https://other.example');
		$row = $manager->mailToDb($mail);

		self::assertSame(array('mail_body_author' => 1), e107::unserialize($row['mail_other']));
	}

	public function testAMailThatShowsANameIsNotedOnceInTheAdminLog()
	{
		$sql = e107::getDb();
		$where = "WHERE dblog_eventcode = 'MAIL_07' AND dblog_remarks LIKE 'ID: 987654 %'";
		$email = array('mail_source_id' => 987654, 'mail_send_style' => 'blank', 'mail_body_parse' => 1);
		$values = array('PASSWORD' => 'pw9pw9', 'SIGNUP_LINK' => 'k3yk3y');

		try
		{
			$this->mailedBlock('<p>{PASSWORD}</p>', $values, $email);
			self::assertSame(0, (int) $sql->count('admin_log', '(*)', $where));

			$this->mailedBlock('<p>Password:{PASSWORD}</p>', $values, $email);
			self::assertSame(0, (int) $sql->count('admin_log', '(*)', $where));

			foreach (array('<p>http://other.example/{SIGNUP_LINK}</p>' => 1, '<p><a href="http://other.example/{PASSWORD}">b</a></p>' => 2) as $typed => $count)
			{
				$this->mailedBlock($typed, $values, $email);
				$this->mailedBlock($typed, $values, $email);
				self::assertSame($count, (int) $sql->count('admin_log', '(*)', $where), $typed);
			}

			self::assertSame(1, (int) $sql->count('admin_log', '(*)', $where . " AND dblog_remarks = 'ID: 987654 SIGNUP_LINK'"));
		}
		finally
		{
			$sql->delete('admin_log', substr($where, 6));
		}
	}

	public function testAnExtendingClassMayBuildTheBlockOfAMailWithTheEmailAlone()
	{
		$method = new \e107\Reflection\ReflectionMethod('e107MailManager', 'makeEmailBlock');

		self::assertSame(1, $method->getNumberOfParameters());
	}

	/**
	 * @return array[] the text of a mail with a word in capitals, and what the mail shows
	 */
	public function mailsWithAWordInCapitals()
	{
		return array(
			'a link that reports its use' => array('<a href=&quot;https://site.example/{SIGNUP_LINK}&quot; PING=&quot;https://other.example/&quot;>b</a>', '{SIGNUP_LINK}'),
			'a base for links'            => array('<meta name=&quot;HYPERLINKBASE&quot; content=&quot;https://other.example/&quot;><a href=&quot;https://site.example/{SIGNUP_LINK}&quot;>b</a>', '{SIGNUP_LINK}'),
			'a mailbox in brackets'       => array('<p>&lt;MAILTO {PASSWORD}&gt;</p>', '{PASSWORD}'),
			'a mailbox in an address'     => array('<p>https://site.example/?MAILTO:b={PASSWORD}</p>', '?MAILTO:b= pw9pw9'),
		);
	}

	/**
	 * @dataProvider mailsWithAWordInCapitals
	 * @param string $typed
	 * @param string $shown
	 */
	public function testAWordInCapitalsIsReadTheSameWhateverTheLocale($typed, $shown)
	{
		list($expected) = $this->mailWithSignInValues($typed);
		$restore = $this->withLocale(LC_CTYPE, self::TURKISH_LOCALE);

		try
		{
			list($mail) = $this->mailWithSignInValues($typed);
		}
		finally
		{
			$restore();
		}

		self::assertStringContainsString($shown, $expected['email_body']);
		self::assertSame($expected['email_body'], $mail['email_body']);
	}

	public function testANameLeftInOneMailIsFilledInInTheNext()
	{
		list($mail) = $this->mailWithSignInValues('<p><a href=&quot;http://other.example/{PASSWORD}&quot;>b</a></p>');
		self::assertStringContainsString('{PASSWORD}', $mail['email_body']);

		list($mail) = $this->mailWithSignInValues('<p>{PASSWORD}</p>');
		self::assertSame('<p>pw9pw9</p>', $mail['email_body']);
	}

	/**
	 * @param string $body
	 * @param string $style
	 * @return array[] the mail as it is handed to the mailer, and the values of its recipient
	 */
	private function mailWithSignInValues($body, $style = 'blank')
	{
		$address = 'https://site.example/signup.php?activate.5.k3yk3y';
		$values = array(
			'USERNAME'        => 'Ann',
			'LOGINNAME'       => 'ann77',
			'PASSWORD'        => 'pw9pw9',
			'SIGNUP_LINK'     => 'k3yk3y',
			'ACTIVATION_URL'  => $address,
			'ACTIVATION_LINK' => '<a href="' . $address . '">' . $address . '</a>',
		);
		$restorePrefs = $this->withCorePrefs(array('multilanguage_domain' => array('French' => 'site-fr.example')));

		try
		{
			return array($this->mailedBlock($body, $values, array('mail_send_style' => $style, 'mail_body_parse' => 1)), $values);
		}
		finally
		{
			$restorePrefs();
		}
	}

	/**
	 * @return array what is typed, what is sent
	 */
	public function shortcodesInAMail()
	{
		$rows = array(
			'a code'                            => array('<p>{NAME}</p>', '<p>Ann</p>'),
			'a parameter'                       => array('{NAME=b&c}{NAME: b=c}{NAME|b}', 'AnnAnnAnn'),
			'a parameter with a reference'      => array('{NAME=&amp;quot;}{NAME=&#345;}', 'AnnAnn'),
			'a quote in a parameter'            => array('{NAME|O\'Neil}{NAME="b"}{NAME: b=c&d=What\'s e}', 'AnnAnnAnn'),
			'a value'                           => array('<b title=&quot;{NAME}&quot;>c</b>', '<b title=&quot;Ann&quot;>c</b>'),
			'an address'                        => array('<a href=&quot;http://e107.org/?b={NAME}&amp;c=d&quot;>e</a>', '<a href=&quot;http://e107.org/?b=Ann&amp;c=d&quot;>e</a>'),
			'behind another brace'              => array('{b {NAME}{{NAME}}', '{b Ann{Ann}'),
			'a comment'                         => array('<!--[if mso]><p>{NAME}</p><![endif]-->{NAME}', '<!--[if mso]><p>Ann</p><![endif]-->Ann'),
			'a style'                           => array('<style>p{color:red}</style>{NAME}', '<style>p{color:red}</style>Ann'),
			'a tag in a comment'                => array('<!-- {BOLD} -->', '<!-- <b>c</b> -->'),
			'a brace in a value in a comment'   => array('<!-- {BRACES} -->{BRACES}', '<!-- {NAME} -->{NAME}'),
			'a comment in a comment'            => array('<!-- {REMARK} --><p>{NAME}</p><!-- {NAME} -->', '<!-- {REMARK} --><p>Ann</p><!-- Ann -->'),
			'the other code beside it'          => array('<!-- {NAME} {REMARK} -->', '<!-- {NAME} {REMARK} -->'),
			'a comment in the text'             => array('<p>{REMARK}</p>', '<p><!-- d --></p>'),
			'an element in an element'          => array('<noscript>{NO_SCRIPT}{NAME}</noscript>', '<noscript>{NO_SCRIPT}{NAME}</noscript>'),
			'the same in capitals'              => array('<NOSCRIPT>{NO_SCRIPT}</NOSCRIPT>', '<NOSCRIPT>{NO_SCRIPT}</NOSCRIPT>'),
			'an element without an end'         => array('<noscript>b {REMARK}', '<noscript>b {REMARK}'),
			'around a comment'                  => array('{NAME|<!--x}--><b>c</b>', '{NAME|<!--x}--><b>c</b>'),
			'around a tag'                      => array('{NAME|<b>c}</b>', '{NAME|<b>c}</b>'),
			'from a value'                      => array('<b title=&quot;{NAME|&quot;>c}</b>', '<b title=&quot;{NAME|&quot;>c}</b>'),
			'around a brace'                    => array('{NAME|{b}', 'Ann'),
			'around a tag in a comment'         => array('<!-- {NAME|<b>c} --> {NAME}', '<!-- {NAME|<b>c} --> Ann'),
		);

		foreach (array('&quot;', '&#039;', '&#39;', '&#34;', '&#x22;', '&#X27;', '&apos;', '"', "'") as $quote)
		{
			$typed = '<b title=' . $quote . '{NAME|' . $quote . ' class=' . $quote . '}' . $quote . '>c</b>';
			$rows['around ' . $quote] = array($typed, $typed);
		}

		return $rows;
	}

	/**
	 * @dataProvider shortcodesInAMail
	 * @param string $typed
	 * @param string $sent
	 */
	public function testAShortcodeLeavesTheTagsAndCommentsOfAMailAsTyped($typed, $sent)
	{
		$values = array('NAME' => 'Ann', 'BOLD' => '<b>c</b>', 'BRACES' => '{NAME}', 'REMARK' => '<!-- d -->', 'NO_SCRIPT' => '<noscript>e</noscript>');
		$mail = $this->mailedBlock($typed, $values, array('mail_body_parse' => 1, 'mail_send_style' => 'blank'));

		self::assertSame($sent, $mail['email_body']);
	}

	public function testAShortcodeInAnIframeInCapitalsStaysAsTypedWhateverTheLocale()
	{
		$values = array('NAME' => 'Ann', 'END' => '</IFRAME>');
		$email = array('mail_body_parse' => 1, 'mail_send_style' => 'blank');
		$expected = $this->mailedBlock('<IFRAME>{END}</IFRAME>{NAME}', $values, $email);
		$restore = $this->withLocale(LC_CTYPE, self::TURKISH_LOCALE);

		try
		{
			$mail = $this->mailedBlock('<IFRAME>{END}</IFRAME>{NAME}', $values, $email);
		}
		finally
		{
			$restore();
		}

		self::assertSame('<IFRAME>{END}</IFRAME>Ann', $expected['email_body']);
		self::assertSame($expected['email_body'], $mail['email_body']);
	}

	/**
	 * @return array[]
	 */
	public function shortcodesInMarkup()
	{
		return array(
			'the end of a comment in a comment' => array('<!-- {DASHES}> {NAME} -->{NAME}', '<!-- {DASHES}> {NAME} -->Ann'),
			'its other end in a comment'        => array('<!-- {BANG} -->{NAME}', '<!-- {BANG} -->Ann'),
			'a comment that ends with a bang'   => array('<!-- {REMARK} --!>{REMARK}', '<!-- {REMARK} --!><!-- d -->'),
			'a comment without a text'          => array('<!-->{REMARK}<!--->{REMARK}', '<!--><!-- d --><!---><!-- d -->'),
			'a comment without an end'          => array('<!-- {REMARK}', '<!-- {REMARK}'),
			'the start of a comment in it'      => array('<noscript>{START}</noscript>{NAME}', '<noscript>{START}</noscript>Ann'),
			'another element in it'             => array('<noscript>{FRAME}</noscript>{NAME}', '<noscript>{FRAME}</noscript>Ann'),
			'its end in capitals in it'         => array('<noscript>{END}</noscript>{NAME}', '<noscript>{END}</noscript>Ann'),
			'a space at the end of a parameter' => array('{NAME|b }<!--}-->c', '{NAME|b }<!--}-->c'),
			'a quote in a value'                => array('<b title="{QUOTED}" class=\'{QUOTED}\'>{QUOTED}</b>', '<b title="c &#x22;d&#x22; e\'s" class=\'c "d" e&#x27;s\'>c "d" e\'s</b>'),
			'beside a value'                    => array('<b {NAME} title={NAME}>c</b>', '<b Ann title=Ann>c</b>'),
			'an element in a value'             => array('<b title="<!-- {NAME}">{NAME}</b>', '<b title="<!-- Ann">Ann</b>'),
			'around the end of a tag'            => array('<b {NAME|>c}</b>', '<b {NAME|>c}</b>'),
			'a style in a comment'              => array('<!--[if mso]>{SHEET}<p>{NAME}</p><![endif]-->', '<!--[if mso]><style>p{color:red}</style><p>Ann</p><![endif]-->'),
			'a style in the text'               => array('{SHEET}<p>{NAME}</p>', '<style>p{color:red}</style><p>Ann</p>'),
			'a style in a style'                => array('<style>{SHEET}</style>{NAME}', '<style>{SHEET}</style>Ann'),
			'a value of an element'             => array('<textarea title="{NAME}">b</textarea>', '<textarea title="Ann">b</textarea>'),
			'a tag that never ends'             => array('<b title="{NAME}<i>{NAME}</i>', '<b title="{NAME}<i>Ann</i>'),
			'a space in the end of an element'  => array('<style>a</style >{REMARK}{NAME}', '<style>a</style ><!-- d -->Ann'),
			'a comment in an element'           => array('<noscript><!-- {REMARK} -->{NAME}</noscript>', '<noscript><!-- {REMARK} -->{NAME}</noscript>'),
			'a quote in a stored value'         => array('<b title=&quot;{QUOTED}&quot; class=&#039;{STORED}&#039;>c</b>', '<b title=&quot;c &#x22;d&#x22; e&#x27;s&quot; class=&#039;f&#x27;s &quot;g&quot;&#039;>c</b>'),
			'a stored quote in stored quotes'   => array('<b title=&quot;{STORED}&quot;>c</b>', '<b title=&quot;f&#039;s &#x22;g&#x22;&quot;>c</b>'),
			'a word before another tag'         => array('5 <b {NAME: a=b c} <i>d</i>', '5 <b Ann <i>d</i>'),
		);
	}

	/**
	 * @dataProvider shortcodesInMarkup
	 * @param string $typed
	 * @param string $filled
	 */
	public function testShortcodesAreFilledInWhereTheyMoveNoMarkup($typed, $filled)
	{
		$values = array('NAME' => 'Ann', 'REMARK' => '<!-- d -->', 'QUOTED' => 'c "d" e\'s', 'DASHES' => 'b --', 'BANG' => 'b --!>', 'START' => '<!-- d', 'FRAME' => '<iframe>', 'END' => '</NOSCRIPT>', 'SHEET' => '<style>p{color:red}</style>', 'STORED' => 'f&#039;s &quot;g&quot;');

		self::assertSame($filled, $this->parseShortcodes($typed, $values));
	}

	public function testAMailThatCannotBeSearchedKeepsItsShortcodesAsTyped()
	{
		$limits = array('pcre.jit' => ini_get('pcre.jit'), 'pcre.backtrack_limit' => ini_get('pcre.backtrack_limit'));
		ini_set('pcre.jit', '0');
		ini_set('pcre.backtrack_limit', '1');

		try
		{
			$body = $this->parseShortcodes('<p>a</p><!-- b -->{NAME}', array('NAME' => 'Ann'));
			$tag = $this->invokeOnMailManager('parseShortcodesInTag', '<p title="{NAME}">', array('NAME' => 'Ann'));
		}
		finally
		{
			foreach (array_filter($limits, 'is_string') as $name => $value)
			{
				ini_set($name, $value);
			}
		}

		self::assertSame('<p>a</p><!-- b -->{NAME}', $body);
		self::assertSame('<p title="{NAME}">', $tag);
	}

	private function parseShortcodes($body, $values)
	{
		return $this->invokeOnMailManager('parseShortcodes', $body, $values);
	}

	private function invokeOnMailManager($name, $html, $values)
	{
		$method = new \e107\Reflection\ReflectionMethod('e107MailManager', $name);

		return $method->invoke(new e107MailManager(), $html, $values);
	}

	public function testEachMailOfAManagerHasItsOwnText()
	{
		$manager = new e107MailManager();
		$body = new \e107\Reflection\ReflectionProperty('e107MailManager', 'currentMailBody');
		$make = new ReflectionMethod('e107MailManager', 'makeEmailBlock');
		$make->setAccessible(true);

		foreach (array('<p>a</p>', '<p>b</p>', '') as $text)
		{
			$body->setValue($manager, $text);
			$mail = $make->invoke($manager, array('mail_send_style' => 'textonly', 'mail_recipient_id' => 0, 'mail_source_id' => 0, 'mail_target_id' => 0));

			self::assertSame($text, $mail['email_body']);
		}
	}

	/**
	 * @return array[] mailer options, email fields, and whether the mail is HTML
	 */
	public function waysToChooseTheFormOfAMail()
	{
		return array(
			'the mailer writes HTML'                          => array(array(), array(), true),
			'the mailer writes plain text'                    => array(array('send_html' => false), array(), false),
			'the mail asks for plain text'                    => array(array(), array('mail_overrides' => array('html' => false)), false),
			'the mail asks for HTML of a mailer that does not' => array(array('send_html' => false), array('mail_overrides' => array('html' => true)), true),
		);
	}

	/**
	 * @dataProvider waysToChooseTheFormOfAMail
	 * @param array $options
	 * @param array $email
	 * @param bool $html
	 */
	public function testOnlyAnHtmlMailWritesItsRecipientsDataAsText(array $options, array $email, $html)
	{
		$values = array('USERNAME' => "Bob O'Neill", 'PASSWORD' => 'R&D"9');
		$text = $html ? 'Bob O&#039;Neill R&amp;D&quot;9' : 'Bob O\'Neill R&D"9';

		$mail = $this->mailedBlock('|USERNAME| |PASSWORD|', $values, $email, $options);
		self::assertSame($text, $mail['email_body']);

		$mail = $this->mailedBlock('{USERNAME} {PASSWORD}', $values, $email + array('mail_send_style' => 'default', 'mail_body_parse' => 1), $options);
		self::assertSame($text, $mail['email_body']);
	}

	public function testAMailToAnAddressAloneIsHandedOverAsItIs()
	{
		$mail = $this->mailedBlock('<p>Hello |USERNAME|</p>', null);

		self::assertSame('<p>Hello |USERNAME|</p>', $mail['email_body']);
	}

	/**
	 * @param string $body
	 * @param array|null $values what the queue holds about the recipient, null for a recipient given as an address
	 * @param array $email
	 * @param array $options for the mailer
	 * @return array the mail as the mailer is handed it
	 */
	private function mailedBlock($body, $values, array $email = array(), array $options = array())
	{
		$sent = array();
		$manager = new e107MailManager();

		$mailer = new \e107\Reflection\ReflectionProperty('e107MailManager', 'mailer');
		$mailer->setValue($manager, $this->construct('e107Email', array($options), array('sendEmail' => function ($address, $name, $mail) use (&$sent)
		{
			$sent = $mail;

			return true;
		})));

		$manager->sendEmails('', $email + array(
			'mail_subject'    => 'Mail manager test',
			'mail_body'       => $body,
			'mail_send_style' => 'textonly',
		), ($values === null) ? 'mail-manager-test@example.invalid' : array(array(
			'mail_recipient_email' => 'mail-manager-test@example.invalid',
			'mail_recipient_name'  => 'Mail manager test',
			'mail_target_info'     => $values,
		)));

		return $sent;
	}

	/**
	 * @param array $other the email's sender, copies and other details
	 * @return array[] the saved email, as each reader of the queue returns it
	 */
	private function readBack(array $other)
	{
		$manager = new e107MailManager();
		$id = $manager->saveEmail(array_merge(array(
			'mail_create_app' => 'core',
			'mail_title'      => 'Mail manager test',
			'mail_subject'    => 'Mail manager test',
			'mail_body'       => 'Mail manager test body',
		), $other), true);
		$this->saved[] = (int) $id;

		$row = e107::getDb()->retrieve('mail_content', '*', 'mail_source_id = ' . (int) $id);

		return array(
			'retrieveEmail()' => $manager->retrieveEmail($id),
			'dbToBoth()'      => $manager->dbToBoth($row),
		);
	}

	/**
	 * @return array the newest email in the queue
	 */
	private function lastSavedEmail()
	{
		return e107::getDb()->retrieve('mail_content', '*', '1 ORDER BY mail_source_id DESC LIMIT 1');
	}

	/**
	 * @param bool|string $answer what the mailer's sendEmail() returns
	 * @return bool what sendEmails() answers for one recipient
	 */
	private function sendThrough($answer)
	{
		return $this->managerWhoseMailer(array('sendEmail' => $answer))
			->sendEmails('textonly', $this->email('textonly'), array($this->recipient('mail-manager-test@example.invalid')));
	}

	/**
	 * @param array $methods e107Email's methods to replace, as Codeception's Stub takes them
	 * @return e107MailManager
	 */
	private function managerWhoseMailer(array $methods)
	{
		$manager = new e107MailManager();

		$mailer = new \e107\Reflection\ReflectionProperty('e107MailManager', 'mailer');
		$mailer->setValue($manager, $this->make('e107Email', $methods));

		return $manager;
	}

	/**
	 * @param string $style
	 * @return array
	 */
	private function email($style)
	{
		return array(
			'mail_create_app' => 'core',
			'mail_title'      => 'Mail manager test',
			'mail_subject'    => 'Mail manager test',
			'mail_body'       => 'Mail manager test body',
			'mail_send_style' => $style,
		);
	}

	/**
	 * @param string $address
	 * @param int $member user_id, or 0 for somebody without an account
	 * @return array
	 */
	private function recipient($address, $member = 0)
	{
		return array(
			'mail_recipient_id'    => $member,
			'mail_recipient_email' => $address,
			'mail_recipient_name'  => 'Mail manager test',
			'mail_target_info'     => array('USERNAME' => 'Mail manager test'),
		);
	}
}
