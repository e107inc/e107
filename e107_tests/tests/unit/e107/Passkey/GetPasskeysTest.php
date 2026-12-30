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

use e107\Security\SealedToken;
use e107\User\AccountSessions;
use e107\User\SignInToken;
use Test\SoftwareAuthenticator;

class GetPasskeysTest extends \Test\Unit
{
	use \Test\MemberRows;
	use \Test\PasskeyFixtures;

	const MAILER = 'core/e107/singleton/e107Email';

	const JOINED = 1600000000;

	const SITE_URL = 'https://passkeys.example.org/e107/';

	const HOST = 'passkeys.example.org';

	/** @var int */
	private $member;

	/** @var array[] every mail sent, as array(address, name, mail) */
	private $sent = array();

	/** @var true|string what the mailer answers */
	private $mailerAnswers = true;

	/** @var callable[] run in _after(), last first */
	private $restore = array();

	protected function _before()
	{
		require_once(e_HANDLER.'mail.php');

		$this->havePasskeyTable();
		\Test\CoreTable::create(AccountSessions::TABLE);
		SealedToken::provision();

		$this->member = $this->haveMemberNamed('Wired Member', 'passkeys_wired', self::JOINED);
		$this->sent = array();
		$this->mailerAnswers = true;
		$this->restore = array();

		$mailer = \e107::getRegistry(self::MAILER);
		$this->restore[] = function () use ($mailer)
		{
			\e107::setRegistry(GetPasskeysTest::MAILER, $mailer);
		};
		\e107::setRegistry(self::MAILER, $this->make('e107Email', array('sendEmail' => function ($address, $name, $mail)
		{
			$this->sent[] = array($address, $name, $mail);

			return $this->mailerAnswers;
		})));

		$this->restore[] = self::withSuperglobal($_SERVER, 'HTTP_HOST', self::HOST);
		$this->restore[] = $this->withCorePrefs(array('passkeys' => '1', 'siteurl' => self::SITE_URL, 'sitename' => 'Wired Site'));
	}

	protected function _after()
	{
		foreach(array_reverse($this->restore) as $restore)
		{
			$restore();
		}

		\e107::getDb()->createQueryBuilder()->delete('admin_log')->where('dblog_eventcode', 'PASSKEY')->execute();
		\Test\CoreTable::drop(AccountSessions::TABLE);
		$this->dropPasskeyTable();
		$this->dropMemberRows();
	}

	public function testAnAddedPasskeyMailsTheAccountsAddressWithTheNameEscaped()
	{
		$passkeys = \e107::getPasskeys();
		$ceremony = $passkeys->beginRegistration($this->member, 'passkeys_wired', 'Wired Member', 'session key', '<i>Tom</i> & "key"');

		$passkeys->finishRegistration($ceremony->getTicket(), $this->answer($ceremony, 'https://'.self::HOST, new SoftwareAuthenticator(-7)), $this->member, 'session key');

		self::assertCount(1, $this->sent);
		self::assertSame('passkeys_wired@example.invalid', $this->sent[0][0]);
		self::assertSame(array('html' => true, 'template' => 'default'), array_intersect_key($this->sent[0][2], array('html' => 1, 'template' => 1)));
		self::assertSame('A passkey was added to your account', $this->sent[0][2]['subject'], 'the template puts the site name in front');
		self::assertStringStartsWith('<p>On ', $this->sent[0][2]['body']);
		self::assertStringContainsString(', a passkey named &lt;i&gt;Tom&lt;/i&gt; &amp; &quot;key&quot; was added to your account at Wired Site.</p>', $this->sent[0][2]['body']);
		self::assertStringNotContainsString('<i>Tom', $this->sent[0][2]['body']);
	}

	public function testARemovalEndsTheAccountsOtherSessionsAndKeepsTheCurrentOne()
	{
		$sessions = $this->sessions();
		$current = $this->signInAsBesideTwoSessionsOfTheMember($sessions, $this->member);
		$planted = $this->plantPasskey($this->member, self::JOINED);

		self::assertTrue(\e107::getPasskeys()->remove($this->member, (int) $planted['passkey_id']));

		self::assertSame(array($current), self::handles($sessions->sessionsOf($this->member)));
		self::assertCount(1, $this->sent);
		self::assertSame('passkeys_wired@example.invalid', $this->sent[0][0]);
		self::assertSame('A passkey was removed from your account', $this->sent[0][2]['subject']);
		self::assertStringStartsWith('<p>On ', $this->sent[0][2]['body']);
		self::assertStringContainsString(', a passkey named Planted was removed from your account at Wired Site.</p>', $this->sent[0][2]['body']);
		self::assertSame(array(), $this->adminLogEntries());
	}

	public function testRemovingEveryPasskeyMailsOnceThatAnAdministratorDidAndEndsEverySessionOfAnotherAccount()
	{
		$sessions = $this->sessions();
		$this->signInAsBesideTwoSessionsOfTheMember($sessions, $this->member + 1000);
		$this->plantPasskey($this->member, self::JOINED);
		$this->plantPasskey($this->member, self::JOINED, array('passkey_name' => 'Second'));

		self::assertCount(2, \e107::getPasskeys()->removeAllByAdmin($this->member));

		self::assertSame(array(), $sessions->sessionsOf($this->member));
		self::assertCount(1, $this->sent);
		self::assertSame('passkeys_wired@example.invalid', $this->sent[0][0]);
		self::assertSame('An administrator removed passkeys from your account', $this->sent[0][2]['subject']);
		self::assertStringStartsWith('<p>On ', $this->sent[0][2]['body']);
		self::assertStringEndsWith(", an administrator removed passkeys from your account at Wired Site.</p><p>If you did not ask for this, change your password and tell the site's administrators.</p>", $this->sent[0][2]['body']);
		self::assertStringNotContainsString('Second', $this->sent[0][2]['body']);
		self::assertSame(array(), $this->adminLogEntries());
	}

	public function testAnAdministratorRemovingTheirOwnPasskeysKeepsTheSessionTheyAreUsingAndEndsTheirOthers()
	{
		$sessions = $this->sessions();
		$current = $this->signInAsBesideTwoSessionsOfTheMember($sessions, $this->member);
		$this->plantPasskey($this->member, self::JOINED);

		self::assertCount(1, \e107::getPasskeys()->removeAllByAdmin($this->member));

		self::assertSame(array($current), self::handles($sessions->sessionsOf($this->member)));
	}

	public function testSwitchingOnMailsTheMemberAndEndsTheirOtherSessions()
	{
		$sessions = $this->sessions();
		$current = $this->signInAsBesideTwoSessionsOfTheMember($sessions, $this->member);
		$this->plantPasskey($this->member, self::JOINED, array('passkey_rp_id' => self::HOST));

		\e107::getPasskeys()->requireFor($this->member);

		self::assertSame(array($current), self::handles($sessions->sessionsOf($this->member)));
		self::assertCount(1, $this->sent);
		self::assertSame('passkeys_wired@example.invalid', $this->sent[0][0]);
		self::assertSame('Your account now always asks for a passkey', $this->sent[0][2]['subject']);
		self::assertStringStartsWith('<p>On ', $this->sent[0][2]['body']);
		self::assertStringEndsWith(", your account at Wired Site was set to always ask for a passkey. Your password alone no longer signs you in.</p><p>If this was not you, tell the site's administrators: they can remove the passkeys on your account so that your password signs you in again.</p>", $this->sent[0][2]['body']);
		self::assertSame(array(), $this->adminLogEntries());
	}

	public function testSwitchingOffMailsTheMemberAndEndsNoSession()
	{
		$sessions = $this->sessions();
		$this->signInAsBesideTwoSessionsOfTheMember($sessions, $this->member);
		$this->plantPasskey($this->member, self::JOINED, array('passkey_rp_id' => self::HOST, 'passkey_required' => 1));

		\e107::getPasskeys()->stopRequiringFor($this->member);

		self::assertCount(3, $sessions->sessionsOf($this->member));
		self::assertCount(1, $this->sent);
		self::assertSame('Your account no longer always asks for a passkey', $this->sent[0][2]['subject']);
		self::assertStringStartsWith('<p>On ', $this->sent[0][2]['body']);
		self::assertStringEndsWith(", your account at Wired Site was set to stop always asking for a passkey. Your password signs you in again.</p><p>If this was not you, change your password, review your passkeys and tell the site's administrators.</p>", $this->sent[0][2]['body']);
	}

	public function testASwitchWhoseMailIsRefusedStaysAsWrittenAndIsWrittenToTheAdminLog()
	{
		$this->mailerAnswers = 'SMTP Error: could not connect';
		$this->plantPasskey($this->member, self::JOINED, array('passkey_rp_id' => self::HOST));

		\e107::getPasskeys()->requireFor($this->member);

		self::assertTrue(\e107::getPasskeys()->isRequiredFor($this->member));

		\e107::getPasskeys()->stopRequiringFor($this->member);

		self::assertFalse(\e107::getPasskeys()->isRequiredFor($this->member));
		self::assertSame(array_fill(0, 2, array(
			'dblog_type'    => '2',
			'dblog_title'   => 'LAN_AL_PASSKEY_STEP_FAILED',
			'dblog_remarks' => 'ACCOUNT: '.$this->member.'[!br!]FAILED: mail',
		)), $this->adminLogEntries());
	}

	public function testAMailTheMailerRefusesIsWrittenToTheAdminLog()
	{
		$this->mailerAnswers = 'SMTP Error: could not connect';
		$planted = $this->plantPasskey($this->member, self::JOINED);

		self::assertTrue(\e107::getPasskeys()->remove($this->member, (int) $planted['passkey_id']));
		self::assertSame(array(array(
			'dblog_type'    => '2',
			'dblog_title'   => 'LAN_AL_PASSKEY_STEP_FAILED',
			'dblog_remarks' => 'ACCOUNT: '.$this->member.'[!br!]FAILED: mail',
		)), $this->adminLogEntries());
		self::assertArrayHasKey('LAN_AL_PASSKEY_STEP_FAILED', self::englishPhrases('admin/lan_log_messages.php'));
	}

	public function testOnlyThePreferenceSetToOneSwitchesItOn()
	{
		self::assertTrue(\e107::getPasskeys()->isAvailable());

		foreach(array(null, '0', '', array('1'), 'yes') as $value)
		{
			$restore = $this->withCorePrefs(array('passkeys' => $value));

			try
			{
				self::assertFalse(\e107::getPasskeys()->isAvailable(), var_export($value, true));
				self::assertSame(array(), \e107::getPasskeys()->getObstacles());
			}
			finally
			{
				$restore();
			}
		}
	}

	public function testAMissingTableIsAnObstacleThatIsLookedForOnce()
	{
		$this->dropPasskeyTable();

		self::assertSame(array(Passkeys::OBSTACLE_TABLE), \e107::getPasskeys()->getObstacles());

		$queries = \e107::getDb()->queryCount();
		$passkeys = \e107::getPasskeys();

		self::assertFalse($passkeys->isAvailable());
		self::assertSame(array(), $passkeys->getPasskeysOf($this->member));
		self::assertSame(0, $passkeys->forgetAccount($this->member));
		self::assertSame($queries, \e107::getDb()->queryCount());
	}

	public function testTheAddressIsTheSiteUrlsAlone()
	{
		$cases = array(
			array('https://passkeys.example.org/', 'passkeys.example.org', array()),
			array('https://passkeys.example.org/', 'PASSKEYS.Example.org:443', array()),
			array('https://passkeys.example.org/', 'passkeys.example.org:2096', array(Passkeys::OBSTACLE_OTHER_ADDRESS)),
			array('https://passkeys.example.org/', 'www.passkeys.example.org', array(Passkeys::OBSTACLE_OTHER_ADDRESS)),
			array('https://www.passkeys.example.org/', 'passkeys.example.org', array(Passkeys::OBSTACLE_OTHER_ADDRESS)),
			array('https://passkeys.example.org/', 'fr.passkeys.example.org', array(Passkeys::OBSTACLE_OTHER_ADDRESS)),
			array('https://passkeys.example.org:8443/e107/', 'passkeys.example.org:8443', array()),
			array('https://passkeys.example.org:8443/e107/', 'passkeys.example.org', array(Passkeys::OBSTACLE_OTHER_ADDRESS)),
			array('http://passkeys.example.org/', 'passkeys.example.org', array(Passkeys::OBSTACLE_ADDRESS)),
			array('', 'passkeys.example.org', array(Passkeys::OBSTACLE_ADDRESS)),
			array('https://user@passkeys.example.org/', 'passkeys.example.org', array(Passkeys::OBSTACLE_ADDRESS)),
			array('http://localhost:8080/', 'localhost:8080', array()),
		);

		foreach($cases as $case)
		{
			list($siteUrl, $host, $obstacles) = $case;
			$restore = $this->withCorePrefs(array('siteurl' => $siteUrl));

			try
			{
				$this->atHost($host, function () use ($obstacles, $siteUrl, $host)
				{
					$passkeys = \e107::getPasskeys();

					self::assertSame($obstacles, $passkeys->getObstacles(), $host.' at '.var_export($siteUrl, true));
					self::assertSame(array() === $obstacles, $passkeys->isAvailable(), $host.' at '.var_export($siteUrl, true));
				});
			}
			finally
			{
				$restore();
			}
		}
	}

	public function testAnAnswerMadeAtAnotherAddressIsRefused()
	{
		$cases = array(
			array('https://passkeys.example.org/', 'passkeys.example.org', 'passkeys.example.org:2096'),
			array('https://passkeys.example.org/', 'passkeys.example.org', 'www.passkeys.example.org'),
			array('https://www.passkeys.example.org/', 'www.passkeys.example.org', 'passkeys.example.org'),
		);

		foreach($cases as $case)
		{
			list($siteUrl, $host, $elsewhere) = $case;
			$restore = $this->withCorePrefs(array('siteurl' => $siteUrl));

			try
			{
				$ceremony = $this->atHost($host, function ()
				{
					return \e107::getPasskeys()->beginRegistration($this->member, 'passkeys_wired', 'Wired Member', 'session key', 'Phone');
				});
				$answer = $this->answer($ceremony, 'https://'.$elsewhere, new SoftwareAuthenticator(-7));

				foreach(array($elsewhere => 'unavailable', $host => 'response') as $replayedTo => $reason)
				{
					$this->atHost($replayedTo, function () use ($ceremony, $answer, $reason, $elsewhere, $replayedTo)
					{
						$this->assertRefused($reason, function () use ($ceremony, $answer)
						{
							\e107::getPasskeys()->finishRegistration($ceremony->getTicket(), $answer, $this->member, 'session key');
						}, 'an answer made at '.$elsewhere.', replayed to '.$replayedTo);
					});
				}
			}
			finally
			{
				$restore();
			}

			self::assertSame(array(), \e107::getPasskeys()->getPasskeysOf($this->member));
		}
	}

	public function testTheServiceKeepsToItsOwnDatabaseHandle()
	{
		$ids = array($this->member, $this->haveMemberNamed('Wired Second', 'passkeys_wired_second', self::JOINED), $this->haveMemberNamed('Wired Third', 'passkeys_wired_third', self::JOINED));
		$authenticator = new SoftwareAuthenticator(-7);
		$stored = null;
		$seen = array();
		$sql = \e107::getDb();
		\e107::getDb('passkey')->resetTableList();

		$sql->createQueryBuilder()->select('user_id')->from('user')->whereIn('user_id', $ids)->orderBy('user_id', 'ASC')->execute();

		while(is_array($row = $sql->fetch()))
		{
			$seen[] = (int) $row['user_id'];
			$passkeys = \e107::getPasskeys();

			self::assertTrue($passkeys->isAvailable());
			$passkeys->getPasskeysOf((int) $row['user_id']);
			$passkeys->forgetAccount($ids[2]);

			if($stored === null)
			{
				$stored = $this->enrol($passkeys, $this->member, $authenticator, 'Phone');
				$this->assertRefused('duplicate', function () use ($passkeys, $authenticator)
				{
					$this->enrol($passkeys, $this->member, $authenticator, 'Phone');
				});
			}
		}

		self::assertSame($ids, $seen, 'every row the loop asked for');
		self::assertSame((string) $stored->getId(), \e107::getDb()->createQueryBuilder()->select('passkey_id')->from('passkey')->where('passkey_credential_hash', hash('sha256', $authenticator->getCredentialId()))->fetchOne());
	}

	public function testATestMayRegisterAServiceInItsPlace()
	{
		$registered = new Passkeys(\e107::getDb(), \e107::getSealedToken('passkey'), false, function () { return array(); }, null, '', 'time', 'time');
		\e107::setRegistry('core/e107/passkeys', $registered);

		try
		{
			self::assertSame($registered, \e107::getPasskeys());
		}
		finally
		{
			\e107::setRegistry('core/e107/passkeys');
		}

		self::assertNotSame($registered, \e107::getPasskeys());
	}

	public function testAPhpThatCannotCheckSignaturesHasTheOpenSslObstacle()
	{
		self::assertNotContains(Passkeys::OBSTACLE_OPENSSL, $this->obstaclesInAChildWithout(''), 'the child, with nothing disabled');

		foreach(self::verifiersFunctions() as $function)
		{
			self::assertContains(Passkeys::OBSTACLE_OPENSSL, $this->obstaclesInAChildWithout($function), $function);
		}
	}

	public function testTheAlternateAuthenticationPluginIsAnObstacle()
	{
		$installed = \e107::getConfig()->get('plug_installed');
		$this->restore[] = $this->withCorePrefs(array('plug_installed' => array('alt_auth' => '2.4') + (is_array($installed) ? $installed : array())));

		self::assertSame(array(Passkeys::OBSTACLE_OTHER_SIGN_IN), \e107::getPasskeys()->getObstacles());
	}

	/**
	 * @return AccountSessions
	 */
	private function sessions()
	{
		return new AccountSessions(\e107::getDb(), 3600, '203.0.113.10', 'Wiring test');
	}

	/**
	 * Sign this request in as $userId, through a session begun for it, until the test ends.
	 *
	 * @param AccountSessions $sessions
	 * @param int $userId
	 * @return string the session's handle
	 */
	private function signInAs(AccountSessions $sessions, $userId)
	{
		$handle = $sessions->begin($userId);
		$this->restore[] = self::withSuperglobal($_SESSION, \e107::getPref('cookie_name'), (string) new SignInToken($userId, 'digest', $handle));

		return $handle;
	}

	/**
	 * {@see GetPasskeysTest::signInAs()} $userId, with two other sessions of the member's begun.
	 *
	 * @param AccountSessions $sessions
	 * @param int $userId
	 * @return string the handle of the session signed in with
	 */
	private function signInAsBesideTwoSessionsOfTheMember(AccountSessions $sessions, $userId)
	{
		$sessions->begin($this->member);
		$sessions->begin($this->member);

		return $this->signInAs($sessions, $userId);
	}

	/**
	 * @param string $function a function to disable in the child, or '' for none
	 * @return string[] what {@see Passkeys::getObstacles()} answered there
	 */
	private function obstaclesInAChildWithout($function)
	{
		return $this->answerOfABootedChildWithout($function, '$obstacles = e107::getPasskeys()->getObstacles(); echo "obstacles:", json_encode($obstacles), "\n";', 'obstacles:');
	}

	/**
	 * @param string $host
	 * @param callable $call
	 * @return mixed what the call returns, made with that Host header
	 */
	private function atHost($host, callable $call)
	{
		$restore = self::withSuperglobal($_SERVER, 'HTTP_HOST', $host);

		try
		{
			return $call();
		}
		finally
		{
			$restore();
		}
	}

	/**
	 * @return array[] the admin log's passkey entries, oldest first
	 */
	private function adminLogEntries()
	{
		return \e107::getDb()->createQueryBuilder()->select('dblog_type', 'dblog_title', 'dblog_remarks')->from('admin_log')->where('dblog_eventcode', 'PASSKEY')->orderBy('dblog_id', 'ASC')->fetchAll();
	}
}
