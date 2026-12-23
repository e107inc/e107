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
	use \Test\Locales;

	const TURKISH_LOCALE = array('tr_TR.UTF-8', 'tr_TR.utf8');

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
			e107::getDb()->delete('mail_content', 'mail_source_id = ' . (int) $id);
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
