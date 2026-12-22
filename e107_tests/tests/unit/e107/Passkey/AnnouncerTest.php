<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\Passkey;

use e107\User\AccountSessions;
use e107\User\SignInToken;

class AnnouncerTest extends \Test\Unit
{
	use \Test\MemberRows;
	use \Test\PasskeyFixtures;

	const PHRASES = array(
		'added_subject'            => 'Added',
		'added_body'               => 'Added [x] on [y] at [z].',
		'removed_subject'          => 'Removed',
		'removed_body'             => 'Removed [x] on [y] at [z].',
		'not_you'                  => 'Not you? <a href="#">Tell us</a>.',
		'removed_by_admin_subject' => 'Removed by an administrator',
		'removed_by_admin_body'    => 'An administrator removed [x]passkeys on [y] at [z].',
		'removed_by_admin_closing' => 'Did not ask? <a href="#">Tell us</a>.',
		'required_subject'         => 'Always asks',
		'required_body'            => 'Always asks[x] on [y] at [z].',
		'required_closing'         => 'Not you? Ask an <b>administrator</b>.',
		'not_required_subject'     => 'No longer always asks',
		'not_required_body'        => 'No longer always asks[x] on [y] at [z].',
	);

	/** @var int */
	private $member;

	/** @var int */
	private $other;

	/** @var array[] every mail sent, as array(address, name, mail) */
	private $sent = array();

	/** @var array[] every failure reported, as array(account id, part) */
	private $reported = array();

	/** @var \e107\Database\ConnectionInterface the one an announcer reads the account from */
	private $db;

	protected function _before()
	{
		\Test\CoreTable::create(AccountSessions::TABLE);

		$this->member = $this->haveMemberNamed('Announced Member', 'passkeys_announced');
		$this->other = $this->haveMemberNamed('Announced Other', 'passkeys_announced_other');
		$this->sent = array();
		$this->reported = array();
		$this->db = \e107::getDb();
	}

	protected function _after()
	{
		\Test\CoreTable::drop(AccountSessions::TABLE);
		$this->dropMemberRows();
	}

	public function testAnAddedPasskeyMailsTheAccountsAddressWithTheNameEscaped()
	{
		$this->announcer(new SignInToken($this->member, 'digest'))->__invoke('added', $this->member, $this->passkey("<b>Tom's</b> & key"));

		self::assertSame(array(array(
			'passkeys_announced@example.invalid',
			'Announced Member',
			array(
				'subject'  => 'Added',
				'html'     => true,
				'priority' => 1,
				'template' => 'default',
				'body'     => '<p>Added &lt;b&gt;Tom&#039;s&lt;/b&gt; &amp; key on Example &amp; &lt;Co&gt; at 20 December 2026 &lt;noon&gt;.</p><p>Not you? <a href="#">Tell us</a>.</p>',
			),
		)), $this->sent);
		self::assertSame(array(), $this->reported);
	}

	public function testARemovalIsMailedWithItsOwnPhrases()
	{
		$this->announcer(new SignInToken($this->member, 'digest'))->__invoke('removed', $this->member, $this->passkey('Phone'));

		self::assertSame('Removed', $this->sent[0][2]['subject']);
		self::assertSame('<p>Removed Phone on Example &amp; &lt;Co&gt; at 20 December 2026 &lt;noon&gt;.</p><p>Not you? <a href="#">Tell us</a>.</p>', $this->sent[0][2]['body']);
	}

	public function testAnAdministratorsRemovalIsMailedWithItsOwnPhrasesAndNoName()
	{
		$this->announcer(new SignInToken($this->other, 'digest'))->__invoke('removed_by_admin', $this->member);

		self::assertCount(1, $this->sent);
		self::assertSame('Removed by an administrator', $this->sent[0][2]['subject']);
		self::assertSame('<p>An administrator removed passkeys on Example &amp; &lt;Co&gt; at 20 December 2026 &lt;noon&gt;.</p><p>Did not ask? <a href="#">Tell us</a>.</p>', $this->sent[0][2]['body']);
		self::assertSame(array(), $this->reported);
	}

	public function testSwitchingOnIsMailedWithItsOwnPhrasesAndEndsTheAccountsOtherSessions()
	{
		$sessions = $this->sessions();
		$current = $sessions->begin($this->member);
		$sessions->begin($this->member);
		$theirs = $sessions->begin($this->other);

		$this->announcer(new SignInToken($this->member, 'digest', $current))->__invoke('required', $this->member);

		self::assertSame(array($current), $this->handlesOf($this->member));
		self::assertSame(array($theirs), $this->handlesOf($this->other));
		self::assertCount(1, $this->sent);
		self::assertSame('Always asks', $this->sent[0][2]['subject']);
		self::assertSame('<p>Always asks on Example &amp; &lt;Co&gt; at 20 December 2026 &lt;noon&gt;.</p><p>Not you? Ask an <b>administrator</b>.</p>', $this->sent[0][2]['body']);
		self::assertSame(array(), $this->reported);
	}

	public function testSwitchingOffIsMailedWithItsOwnPhrasesAndEndsNoSession()
	{
		$sessions = $this->sessions();
		$current = $sessions->begin($this->member);
		$elsewhere = $sessions->begin($this->member);

		$this->announcer(new SignInToken($this->member, 'digest', $current))->__invoke('not_required', $this->member);

		$expected = array($current, $elsewhere);
		$kept = $this->handlesOf($this->member);
		sort($expected);
		sort($kept);

		self::assertSame($expected, $kept);
		self::assertCount(1, $this->sent);
		self::assertSame('No longer always asks', $this->sent[0][2]['subject']);
		self::assertSame('<p>No longer always asks on Example &amp; &lt;Co&gt; at 20 December 2026 &lt;noon&gt;.</p><p>Not you? <a href="#">Tell us</a>.</p>', $this->sent[0][2]['body']);
	}

	public function testARemovalEndsTheAccountsOtherSessionsAndKeepsTheCurrentOne()
	{
		$sessions = $this->sessions();
		$current = $sessions->begin($this->member);
		$sessions->begin($this->member);
		$sessions->begin($this->member);
		$theirs = $sessions->begin($this->other);

		$this->announcer(new SignInToken($this->member, 'digest', $current))->__invoke('removed', $this->member, $this->passkey('Phone'));

		self::assertSame(array($current), $this->handlesOf($this->member));
		self::assertSame(array($theirs), $this->handlesOf($this->other));
		self::assertCount(1, $this->sent);
		self::assertSame(array(), $this->reported);
	}

	public function testAFailureToEndSessionsIsReportedPassedOnAndStillMailed()
	{
		$sessions = $this->make(AccountSessions::class, array('endOthers' => function ()
		{
			throw new \RuntimeException('the session table is locked');
		}));

		try
		{
			$this->announcerWith(new SignInToken($this->member, 'digest'), $sessions, function ()
			{
				return true;
			})->__invoke('removed', $this->member, $this->passkey('Phone'));
			self::fail('what ending the sessions threw was not passed on');
		}
		catch(\RuntimeException $passedOn)
		{
			self::assertSame('the session table is locked', $passedOn->getMessage());
		}

		self::assertSame(array(array($this->member, 'sessions')), $this->reported);
		self::assertCount(1, $this->sent, 'the mail goes all the same');
	}

	public function testASessionLeftAliveIsReported()
	{
		$sessions = $this->sessionsWith(array('endOthers' => function ()
		{
			return array();
		}));
		$current = $sessions->begin($this->member);
		$sessions->begin($this->member);

		$this->announcerWith(new SignInToken($this->member, 'digest', $current), $sessions, function ()
		{
			return true;
		})->__invoke('removed', $this->member, $this->passkey('Phone'));

		self::assertSame(array(array($this->member, 'sessions')), $this->reported);
		self::assertCount(1, $this->sent);
	}

	public function testOnlyTheKeptSessionLeftAliveIsNoFailure()
	{
		$sessions = $this->sessions();
		$current = $sessions->begin($this->member);

		$this->announcer(new SignInToken($this->member, 'digest', $current))->__invoke('removed', $this->member, $this->passkey('Phone'));

		self::assertSame(array($current), $this->handlesOf($this->member));
		self::assertSame(array(), $this->reported);
	}

	public function testAMailTheMailerRefusesIsReported()
	{
		$this->announcerWith(new SignInToken($this->member, 'digest'), $this->sessions(), function ()
		{
			return 'SMTP Error: could not connect';
		})->__invoke('added', $this->member, $this->passkey('Phone'));

		self::assertSame(array(array($this->member, 'mail')), $this->reported);
	}

	public function testAMailThatThrowsIsReportedAndPassedOn()
	{
		$announcer = $this->announcerWith(new SignInToken($this->member, 'digest'), $this->sessions(), function ()
		{
			throw new \RuntimeException('the mailer broke');
		});

		try
		{
			$announcer->__invoke('added', $this->member, $this->passkey('Phone'));
			self::fail('what the mailer threw was not passed on');
		}
		catch(\RuntimeException $passedOn)
		{
			self::assertSame('the mailer broke', $passedOn->getMessage());
		}

		self::assertSame(array(array($this->member, 'mail')), $this->reported);
	}

	public function testARemovalFromAnotherAccountsSessionEndsThemAll()
	{
		$sessions = $this->sessions();
		$sessions->begin($this->member);
		$sessions->begin($this->member);
		$acting = $sessions->begin($this->other);

		$this->announcer(new SignInToken($this->other, 'digest', $acting))->__invoke('removed', $this->member, $this->passkey('Phone'));

		self::assertSame(array(), $this->handlesOf($this->member));
		self::assertSame(array($acting), $this->handlesOf($this->other));

		$sessions->begin($this->member);
		$this->announcer(new SignInToken($this->other, 'digest', $acting))->__invoke('removed_by_admin', $this->member);

		self::assertSame(array(), $this->handlesOf($this->member));
		self::assertSame(array($acting), $this->handlesOf($this->other));
	}

	public function testAnAdditionEndsNoSession()
	{
		$sessions = $this->sessions();
		$current = $sessions->begin($this->member);
		$elsewhere = $sessions->begin($this->member);

		$this->announcer(new SignInToken($this->member, 'digest', $current))->__invoke('added', $this->member, $this->passkey('Phone'));

		$expected = array($current, $elsewhere);
		$kept = $this->handlesOf($this->member);
		sort($expected);
		sort($kept);

		self::assertSame($expected, $kept);
	}

	public function testNothingIsMailedToAnAccountWithoutAnAddress()
	{
		\e107::getDb()->createQueryBuilder()->update('user')->set('user_email', '')->where('user_id', $this->member)->execute();

		$this->announcer(new SignInToken(0, ''))->__invoke('added', $this->member, $this->passkey('Phone'));
		$this->announcer(new SignInToken(0, ''))->__invoke('added', $this->member + 1000, $this->passkey('Phone'));

		self::assertSame(array(), $this->sent);
		self::assertSame(array(), $this->reported);
	}

	public function testAFailedReadOfTheAccountsAddressIsReported()
	{
		$this->db = $this->construct(\e_db_pdo::class, array(), array('execute' => false));

		$this->announcer(new SignInToken($this->member, 'digest'))->__invoke('added', $this->member, $this->passkey('Phone'));

		self::assertSame(array(), $this->sent);
		self::assertSame(array(array($this->member, 'mail')), $this->reported);
	}

	public function testAWronglyTypedArgumentIsRefused()
	{
		$phrases = self::PHRASES;
		unset($phrases['not_you']);

		self::assertEachRefusedAsAnInvalidArgument(array(
			function () use ($phrases) { new Announcer(\e107::getDb(), 'strlen', $this->sessions(), new SignInToken(0, ''), $phrases, 'Site', 'time', 'strlen'); },
			function () { new Announcer(\e107::getDb(), 'strlen', $this->sessions(), new SignInToken(0, ''), self::PHRASES, null, 'time', 'strlen'); },
			function () { $this->announcer(new SignInToken(0, ''))->__invoke('renamed', $this->member, $this->passkey('Phone')); },
			function () { $this->announcer(new SignInToken(0, ''))->__invoke('added', (string) $this->member, $this->passkey('Phone')); },
			function () { $this->announcer(new SignInToken(0, ''))->__invoke('added', $this->member); },
			function () { $this->announcer(new SignInToken(0, ''))->__invoke('removed', $this->member, 'Phone'); },
			function () { $this->announcer(new SignInToken(0, ''))->__invoke('removed_by_admin', $this->member, $this->passkey('Phone')); },
			function () { $this->announcer(new SignInToken(0, ''))->__invoke('required', $this->member, $this->passkey('Phone')); },
			function () { $this->announcer(new SignInToken(0, ''))->__invoke('not_required', $this->member, $this->passkey('Phone')); },
			function () { $this->announcer(new SignInToken(0, ''))->__invoke(array('added'), $this->member, $this->passkey('Phone')); },
		));
		self::assertSame(array(), $this->sent);
	}

	/**
	 * @param SignInToken $current
	 * @return Announcer
	 */
	private function announcer(SignInToken $current)
	{
		return $this->announcerWith($current, $this->sessions(), function ()
		{
			return true;
		});
	}

	/**
	 * @param SignInToken $current
	 * @param AccountSessions $sessions
	 * @param callable $answer what the mailer answers once it has recorded a mail
	 * @return Announcer
	 */
	private function announcerWith(SignInToken $current, AccountSessions $sessions, callable $answer)
	{
		return new Announcer(
			$this->db,
			function ($address, $name, array $mail) use ($answer)
			{
				$this->sent[] = array($address, $name, $mail);

				return $answer();
			},
			$sessions,
			$current,
			self::PHRASES,
			'Example & <Co>',
			function ()
			{
				return '20 December 2026 <noon>';
			},
			function ($accountId, $part)
			{
				$this->reported[] = array($accountId, $part);
			}
		);
	}

	/**
	 * @return AccountSessions
	 */
	private function sessions()
	{
		return $this->sessionsWith(array());
	}

	/**
	 * @param array $methods replaced, as {@see \Codeception\Test\Unit::construct()} takes them
	 * @return AccountSessions
	 */
	private function sessionsWith(array $methods)
	{
		return $this->construct(AccountSessions::class, array(\e107::getDb(), 3600, '203.0.113.9', 'Announcer test'), $methods);
	}

	/**
	 * @param string $name
	 * @return Passkey
	 */
	private function passkey($name)
	{
		return new Passkey(7, $this->member, $name, 1766000000, 0, 'example.org');
	}

	/**
	 * @param int $accountId
	 * @return string[]
	 */
	private function handlesOf($accountId)
	{
		return self::handles($this->sessions()->sessionsOf($accountId));
	}
}
