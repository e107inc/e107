<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * An unsubscribe link is signed over every one of its fields under a key of its own, so that only a link this site sent, unchanged, is honoured.
 */
class mailUnsubscribeSignatureTest extends \Test\Unit
{
	const NAME = 'unsubscribesigned';

	/** @var callable */
	private $restore;

	/** @var int */
	private $userId = 0;

	protected function _before()
	{
		require_once(e_HANDLER . 'mail.php');

		$this->restore = $this->withCorePrefs(array('token_secret' => str_repeat('0123456789abcdef', 8)));
	}

	protected function _after()
	{
		call_user_func($this->restore);

		if($this->userId > 0)
		{
			e107::getDb()->createQueryBuilder()->delete('user')->where('user_id', $this->userId)->execute();
		}
	}

	/**
	 * The signature is HKDF-SHA256 over token_secret, under a label no other signature uses, pinned by a known answer.
	 */
	public function testTheSignatureIsKeyedFromTheSitesTokenSecret()
	{
		self::assertSame('10908495fd58a1fcb66b1a8b722f3678', $this->signature(self::link()));
	}

	public function testTheFieldsMayBeGivenInAnyOrder()
	{
		self::assertSame($this->signature(self::link()), $this->signature(array_reverse(self::link(), true)));
	}

	/**
	 * @return array one link each that differs from {@see mailUnsubscribeSignatureTest::link()} in one way
	 */
	public function changedLinks()
	{
		$link = self::link();
		$withoutClass = $link;
		unset($withoutClass['userclass']);

		return array(
			'another date'      => array(array('date' => '1600000001') + $link),
			'another email'     => array(array('email' => 'other@example.test') + $link),
			'another id'        => array(array('id' => '8') + $link),
			'another plugin'    => array(array('plugin' => 'newsletter') + $link),
			'another class'     => array(array('userclass' => '2') + $link),
			'a field added'     => array($link + array('extra' => '1')),
			'a field left out'  => array($withoutClass),
		);
	}

	/**
	 * @dataProvider changedLinks
	 * @param array $changed
	 */
	public function testAChangedLinkHasAnotherSignature(array $changed)
	{
		self::assertNotSame($this->signature(self::link()), $this->signature($changed));
	}

	public function testALinkWithAFieldThatIsNotASingleValueHasNoSignature()
	{
		self::assertFalse($this->signature(array('email' => array('value' => 'member@example.test', 'type' => 1)) + self::link()));
	}

	/**
	 * A notification sent to a class gives each member a link signed over its own fields, that class included.
	 */
	public function testANotificationsUnsubscribeLinkIsSigned()
	{
		$this->userId = (int) e107::getDb()->createQueryBuilder()->insert('user')->insertGetId(\Test\Rows::user(array(
			'user_name'      => self::NAME,
			'user_loginname' => self::NAME,
			'user_email'     => self::NAME . '@example.test',
			'user_join'      => 1600000000,
			'user_class'     => '3',
		)));
		self::assertGreaterThan(0, $this->userId);

		$printed = $this->outputOfBootedCli(<<<'PHP'
$notify = e107::getNotify();
$notify->notify_prefs['event']['unsubscribesigned'] = array('class' => '3', 'include' => '', 'legacy' => '0');
$notify->send('unsubscribesigned', 'Signed', 'Signed');
preg_match_all('#unsubscribe\.php\?id=([A-Za-z0-9+/=]+)#', print_r(e107::getMessage()->getAll('default', true), true), $found);
foreach(array_unique($found[1]) as $id)
{
	parse_str(base64_decode($id), $link);
	$signature = isset($link['sig']) ? $link['sig'] : '';
	unset($link['sig']);
	echo 'LINK ', $link['id'], ' ', $link['userclass'], ' ', ($signature === e107::getEmail()->unsubscribeSignature($link) ? 'signed' : 'unsigned'), "\n";
}
PHP
			, '', array('e_DEBUG_NOTIFY' => true));

		self::assertStringContainsString('LINK ' . $this->userId . ' 3 signed', $printed, "the member's link must be signed for the class it was sent to:\n" . $printed);
	}

	/**
	 * A site that logs into its POP3 server before sending by SMTP does so whenever it builds a mailer; checking a link must not.
	 */
	public function testCheckingALinkNeverConnectsToTheMailServer()
	{
		$seed = "e107::getConfig()->set('mailer', 'smtp')->set('smtp_server', '127.0.0.1')->set('smtp_options', 'pop3auth'); ";
		$seed .= "\$_GET['id'] = " . var_export(base64_encode(http_build_query(self::link(), '', '&')), true) . "; ";

		$page = $this->renderInBootedCli('unsubscribe.php', $seed);

		self::assertStringContainsString('Sign in to manage your subscriptions', $page, "the unsigned link must reach the sign-in page:\n" . $page);
		self::assertStringNotContainsString('POP3', $page, 'checking the link connected to the mail server');
	}

	/**
	 * @return array a member's link to leave class 3, as a notification gives it, field name => value
	 */
	private static function link()
	{
		return array('date' => '1600000000', 'email' => 'member@example.test', 'id' => '7', 'plugin' => 'user', 'userclass' => '3');
	}

	/**
	 * @param array $link
	 * @return string|false
	 */
	private function signature(array $link)
	{
		$mail = new e107Email();

		return $mail->unsubscribeSignature($link);
	}
}
