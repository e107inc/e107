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
class e107MailManagerTest extends \Test\Unit
{
	/** @var int[] */
	private $saved = array();

	protected function _before()
	{
		require_once(e_HANDLER . 'mail_manager_class.php');
	}

	protected function _after()
	{
		foreach($this->saved as $id)
		{
			e107::getDb()->createQueryBuilder()->delete('mail_content')->where('mail_source_id', $id)->execute();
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

		$row = e107::getDb()->createQueryBuilder()->select('*')->from('mail_content')
			->where('mail_source_id', (int) $id)->fetchRow();

		return array(
			'retrieveEmail()' => $manager->retrieveEmail($id),
			'dbToBoth()'      => $manager->dbToBoth($row),
		);
	}

	/**
	 * @param bool|string $answer what the mailer's sendEmail() returns
	 * @return bool what sendEmails() answers for one recipient
	 */
	private function sendThrough($answer)
	{
		$manager = new e107MailManager();

		$mailer = new \e107\Reflection\ReflectionProperty('e107MailManager', 'mailer');
		$mailer->setValue($manager, $this->make('e107Email', array('sendEmail' => $answer)));

		$email = array(
			'mail_subject'    => 'Mail manager test',
			'mail_body'       => 'Mail manager test body',
			'mail_send_style' => 'textonly',
		);

		$recipient = array(
			'mail_recipient_email' => 'mail-manager-test@example.invalid',
			'mail_recipient_name'  => 'Mail manager test',
			'mail_target_info'     => array(),
		);

		return $manager->sendEmails('textonly', $email, array($recipient));
	}
}
