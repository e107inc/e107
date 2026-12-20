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

use e107\Security\Base64Url;
use e107\Security\Random;
use e107\WebAuthn\RelyingParty;
use Test\SoftwareAuthenticator;

class PasskeysTest extends \Test\Unit
{
	use \Test\MemberRows;
	use \Test\PasskeyFixtures;

	const NOW = 1766000000;

	const JOINED = 1600000000;

	const KEY = 'session-key-of-this-session';

	/** @var int */
	private $member;

	/** @var int */
	private $other;

	/** @var array[] every announcement made, as array(event, account id, Passkey or null) */
	private $announced = array();

	/** @var int how often a service from {@see PasskeysTest::passkeys()} asked for its obstacles */
	private $asked = 0;

	protected function _before()
	{
		$this->havePasskeyTable();

		$this->member = $this->haveMemberNamed('Passkey Member', 'passkeys_member', self::JOINED);
		$this->other = $this->haveMemberNamed('Passkey Other', 'passkeys_other', self::JOINED + 1);
		$this->announced = array();
		$this->asked = 0;
	}

	protected function _after()
	{
		$this->dropPasskeyTable();
		$this->dropMemberRows();
	}

	public function testAnEs256PasskeyIsEnrolledAndStored()
	{
		$authenticator = new SoftwareAuthenticator(-7);
		$passkey = $this->enrol($this->passkeys(), $this->member, $authenticator, 'My phone');
		$row = self::passkeyRow($passkey->getId());

		self::assertSame($this->member, $passkey->getUserId());
		self::assertSame('My phone', $passkey->getName());
		self::assertSame(self::NOW, $passkey->getCreated());
		self::assertSame(0, $passkey->getLastUsed());
		self::assertSame('example.org', $passkey->getRelyingPartyId());
		self::assertSame(array(
			'passkey_user_id'         => (string) $this->member,
			'passkey_user_join'       => (string) self::JOINED,
			'passkey_credential_hash' => hash('sha256', $authenticator->getCredentialId()),
			'passkey_credential_id'   => Base64Url::encode($authenticator->getCredentialId()),
			'passkey_public_key'      => Base64Url::encode($authenticator->getPublicKey()),
			'passkey_algorithm'       => '-7',
			'passkey_sign_count'      => '0',
			'passkey_backup_eligible' => '0',
			'passkey_rp_id'           => 'example.org',
			'passkey_transports'      => 'internal',
			'passkey_name'            => 'My phone',
			'passkey_created'         => (string) self::NOW,
			'passkey_last_used'       => '0',
			'passkey_required'        => '0',
		), array_diff_key($row, array_flip(array('passkey_id', 'passkey_user_handle'))));
	}

	public function testAnRs256PasskeyIsEnrolled()
	{
		$authenticator = new SoftwareAuthenticator(-257, array('backupEligible' => true, 'transports' => array('hybrid', 'internal')));
		$passkey = $this->enrol($this->passkeys(), $this->member, $authenticator, 'Laptop');
		$row = self::passkeyRow($passkey->getId());

		self::assertSame('-257', $row['passkey_algorithm']);
		self::assertSame('1', $row['passkey_backup_eligible']);
		self::assertSame('hybrid,internal', $row['passkey_transports']);
		self::assertSame(Base64Url::encode($authenticator->getPublicKey()), $row['passkey_public_key']);
	}

	public function testTheOptionsAskForAPasskeyThatVerifiesItsUser()
	{
		$options = $this->passkeys()->beginRegistration($this->member, 'passkeys_member', 'Passkey <Member>', self::KEY, 'Phone')->getOptions();

		self::assertSame(array('id' => 'example.org', 'name' => 'Example & Co'), $options['rp']);
		self::assertSame(array('passkeys_member', 'Passkey <Member>'), array($options['user']['name'], $options['user']['displayName']));
		self::assertSame(32, strlen(Base64Url::decode($options['user']['id'])));
		self::assertSame(32, strlen(Base64Url::decode($options['challenge'])));
		self::assertSame(array(array('type' => 'public-key', 'alg' => -7), array('type' => 'public-key', 'alg' => -257)), $options['pubKeyCredParams']);
		self::assertSame(array(), $options['excludeCredentials']);
		self::assertSame(array('residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'required'), $options['authenticatorSelection']);
		self::assertSame('none', $options['attestation']);
		self::assertSame('{"id":"example.org","name":"Example & Co"}', json_encode($options['rp'], JSON_UNESCAPED_SLASHES));
	}

	public function testTheBrowserGivesUpBeforeTheTicketExpires()
	{
		$ceremony = $this->passkeys()->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');
		$claims = \e107::getSealedToken('passkey')->open($ceremony->getTicket());

		self::assertSame(600, $claims['exp'] - $claims['iat']);
		self::assertSame(300000, $ceremony->getOptions()['timeout']);
	}

	public function testAnEmptySiteNameGivesWayToTheRelyingPartyId()
	{
		$options = $this->passkeys(true, array(), false, null, '')->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone')->getOptions();

		self::assertSame(array('id' => 'example.org', 'name' => 'example.org'), $options['rp']);
	}

	public function testEveryCeremonyHasItsOwnChallenge()
	{
		$passkeys = $this->passkeys();
		$first = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone')->getOptions();
		$second = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone')->getOptions();

		self::assertNotSame($first['challenge'], $second['challenge']);
	}

	public function testASecondPasskeyReusesTheHandleAndExcludesTheFirst()
	{
		$passkeys = $this->passkeys();
		$authenticator = new SoftwareAuthenticator(-7);
		$ceremony = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');
		$this->finish($passkeys, $ceremony, $this->member, $authenticator);

		$options = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone')->getOptions();
		$first = $ceremony->getOptions();

		self::assertSame($first['user']['id'], $options['user']['id']);
		self::assertSame(array(array(
			'type'       => 'public-key',
			'id'         => Base64Url::encode($authenticator->getCredentialId()),
			'transports' => array('internal'),
		)), $options['excludeCredentials']);
	}

	public function testTheExcludedPasskeysAreOnlyThoseOfThisAddress()
	{
		$this->plantPasskey($this->member, self::JOINED, array('passkey_rp_id' => 'other.example', 'passkey_transports' => ''));
		$here = $this->plantPasskey($this->member, self::JOINED, array('passkey_transports' => ''));

		$options = $this->passkeys()->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone')->getOptions();

		self::assertSame(array(array('type' => 'public-key', 'id' => $here['passkey_credential_id'])), $options['excludeCredentials']);
	}

	public function testARowWhoseKeyWasOverwrittenIsStillListedRenamedAndRemoved()
	{
		$passkeys = $this->passkeys();
		$authenticator = new SoftwareAuthenticator(-7);
		$stored = $this->enrol($passkeys, $this->member, $authenticator, 'Phone');
		\e107::getDb()->createQueryBuilder()->update('passkey')->set('passkey_public_key', '%% not a key %%')->where('passkey_id', $stored->getId())->execute();

		self::assertSame(array('Phone'), array_map(function (Passkey $passkey) { return $passkey->getName(); }, $passkeys->getPasskeysOf($this->member)));
		self::assertTrue($passkeys->rename($this->member, $stored->getId(), 'Old phone'));

		$options = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone')->getOptions();

		self::assertSame(array(Base64Url::encode($authenticator->getCredentialId())), array_map(function (array $excluded) { return $excluded['id']; }, $options['excludeCredentials']));
		self::assertTrue($passkeys->remove($this->member, $stored->getId()));
		self::assertSame(array(), $passkeys->getPasskeysOf($this->member));
	}

	public function testARowWhoseIdOrHandleWillNotDecodeIsLeftOutOfANewCeremony()
	{
		$this->plantPasskey($this->member, self::JOINED, array('passkey_credential_id' => '%% not an id %%', 'passkey_user_handle' => '%% not a handle %%'));
		$this->plantPasskey($this->member, self::JOINED, array('passkey_credential_id' => '', 'passkey_user_handle' => Base64Url::encode(Random::bytes(31))));
		$passkeys = $this->passkeys();
		$ceremony = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');
		$options = $ceremony->getOptions();

		self::assertSame(array(), $options['excludeCredentials']);
		self::assertSame(32, strlen(Base64Url::decode($options['user']['id'])));
		self::assertSame('Phone', $this->finish($passkeys, $ceremony, $this->member, new SoftwareAuthenticator(-7))->getName());
		self::assertCount(3, $passkeys->getPasskeysOf($this->member));
	}

	public function testAnotherAccountGetsAHandleOfItsOwn()
	{
		$passkeys = $this->passkeys();
		$this->enrol($passkeys, $this->member, new SoftwareAuthenticator(-7), 'Mine');

		$mine = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone')->getOptions();
		$theirs = $passkeys->beginRegistration($this->other, 'passkeys_other', 'Other', self::KEY, 'Phone')->getOptions();

		self::assertNotSame($mine['user']['id'], $theirs['user']['id']);
	}

	public function testTheStoredHandleIsTheOneTheBrowserWasGiven()
	{
		$passkeys = $this->passkeys();
		$ceremony = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');
		$passkey = $this->finish($passkeys, $ceremony, $this->member, new SoftwareAuthenticator(-7));
		$options = $ceremony->getOptions();

		self::assertSame($options['user']['id'], self::passkeyRow($passkey->getId())['passkey_user_handle']);
	}

	public function testATicketForAnotherCeremonyIsRefused()
	{
		$passkeys = $this->passkeys();
		$ceremony = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');
		$signIn = $this->reseal($ceremony, array('p' => 'signin'));

		$this->assertRefused('ticket', function () use ($passkeys, $signIn, $ceremony)
		{
			$this->finishWithTicket($passkeys, $signIn, $ceremony, $this->member, new SoftwareAuthenticator(-7));
		});
	}

	public function testAnotherAccountsTicketIsRefused()
	{
		$passkeys = $this->passkeys();
		$ceremony = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');

		$this->assertRefused('ticket', function () use ($passkeys, $ceremony)
		{
			$this->finish($passkeys, $ceremony, $this->other, new SoftwareAuthenticator(-7));
		});
		self::assertSame(array(), $passkeys->getPasskeysOf($this->other));
	}

	public function testAnotherSessionsTicketIsRefused()
	{
		$passkeys = $this->passkeys();
		$ceremony = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');
		$options = $ceremony->getOptions();
		$response = (new SoftwareAuthenticator(-7))->create('example.org', 'https://example.org', $options['challenge'], Base64Url::decode($options['user']['id']));

		$this->assertRefused('ticket', function () use ($passkeys, $ceremony, $response)
		{
			$passkeys->finishRegistration($ceremony->getTicket(), $response, $this->member, 'session-key-of-another-session');
		});
		self::assertSame(array(), $passkeys->getPasskeysOf($this->member));
	}

	public function testAnExpiredTicketIsRefused()
	{
		$passkeys = $this->passkeys();
		$ceremony = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');
		$expired = $this->reseal($ceremony, array(), -1);

		$this->assertRefused('ticket', function () use ($passkeys, $expired, $ceremony)
		{
			$this->finishWithTicket($passkeys, $expired, $ceremony, $this->member, new SoftwareAuthenticator(-7));
		});
	}

	public function testATamperedTicketIsRefused()
	{
		$passkeys = $this->passkeys();
		$ceremony = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');
		$ticket = $ceremony->getTicket();
		$tampered = substr($ticket, 0, -2).('A' === substr($ticket, -2, 1) ? 'B' : 'A').substr($ticket, -1);

		$this->assertRefused('ticket', function () use ($passkeys, $tampered, $ceremony)
		{
			$this->finishWithTicket($passkeys, $tampered, $ceremony, $this->member, new SoftwareAuthenticator(-7));
		});
	}

	public function testATicketWithoutAValidNameIsRefused()
	{
		$passkeys = $this->passkeys();
		$ceremony = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');

		$this->assertEachResealedTicketRefused($passkeys, $ceremony, 'n', array(null, '', ' Phone', "Ph\none", array('Phone'), 7));
		self::assertSame(array(), $passkeys->getPasskeysOf($this->member));
	}

	public function testATicketWithoutAValidHandleIsRefused()
	{
		$passkeys = $this->passkeys();
		$ceremony = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');

		$this->assertEachResealedTicketRefused($passkeys, $ceremony, 'h', array(null, Base64Url::encode(Random::bytes(31)), '%% not a handle %%', 32));
		self::assertSame(array(), $passkeys->getPasskeysOf($this->member));
	}

	public function testATicketWithoutTheAccountsJoinTimeIsRefused()
	{
		$passkeys = $this->passkeys();
		$ceremony = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');

		$this->assertEachResealedTicketRefused($passkeys, $ceremony, 'j', array(null, self::JOINED, (string) (self::JOINED + 1)));
		self::assertSame('Phone', $this->finish($passkeys, $ceremony, $this->member, new SoftwareAuthenticator(-7))->getName(), 'the join time it was begun with');
	}

	public function testATicketBegunForAnEarlierHolderOfTheIdIsRefused()
	{
		$passkeys = $this->passkeys();
		$ceremony = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');
		\e107::getDb()->createQueryBuilder()->update('user')->set('user_join', self::JOINED + 500)->where('user_id', $this->member)->execute();

		$this->assertRefused('ticket', function () use ($passkeys, $ceremony)
		{
			$this->finish($passkeys, $ceremony, $this->member, new SoftwareAuthenticator(-7));
		});
		self::assertSame(array(), $passkeys->getPasskeysOf($this->member));
	}

	public function testATicketIsSpentByItsFirstRedemption()
	{
		$passkeys = $this->passkeys();
		$ceremony = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');
		$this->finish($passkeys, $ceremony, $this->member, new SoftwareAuthenticator(-7));

		$this->assertRefused('ticket', function () use ($passkeys, $ceremony)
		{
			$this->finish($passkeys, $ceremony, $this->member, new SoftwareAuthenticator(-7));
		});
		self::assertCount(1, $passkeys->getPasskeysOf($this->member));
	}

	public function testARefusedAnswerStillSpendsTheTicket()
	{
		$passkeys = $this->passkeys();
		$ceremony = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');

		$this->assertRefused('response', function () use ($passkeys, $ceremony)
		{
			$passkeys->finishRegistration($ceremony->getTicket(), '{"not":"an answer"}', $this->member, self::KEY);
		});
		$this->assertRefused('ticket', function () use ($passkeys, $ceremony)
		{
			$this->finish($passkeys, $ceremony, $this->member, new SoftwareAuthenticator(-7));
		});
	}

	public function testTwoRedemptionsOfOneTicketBothLose()
	{
		$ceremony = $this->passkeys()->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');
		$claims = \e107::getSealedToken('passkey')->open($ceremony->getTicket());
		$passkeys = $this->passkeys(true, array(), false, null, 'Example & Co', new \Test\InterruptedConnection('tmp_ip', function () use ($claims)
		{
			\e107::getDb()->createQueryBuilder()->insert('tmp')->values(array('tmp_ip' => 'pk'.$claims['jti'], 'tmp_time' => $claims['exp'], 'tmp_info' => ''))->execute();
		}));

		$this->assertRefused('ticket', function () use ($passkeys, $ceremony)
		{
			$this->finish($passkeys, $ceremony, $this->member, new SoftwareAuthenticator(-7));
		}, 'the redemption that marked the ticket after another did');
		self::assertSame(2, self::markersOf($claims));
		self::assertSame((string) $claims['exp'], \e107::getDb()->createQueryBuilder()->select('tmp_time')->from('tmp')->where('tmp_ip', 'pk'.$claims['jti'])->fetchOne());
		self::assertSame(array(), $passkeys->getPasskeysOf($this->member));
	}

	public function testAReplayedTicketWritesNothing()
	{
		$passkeys = $this->passkeys();
		$ceremony = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');
		$claims = \e107::getSealedToken('passkey')->open($ceremony->getTicket());
		$answer = $this->answer($ceremony, 'https://example.org', new SoftwareAuthenticator(-7));
		$passkeys->finishRegistration($ceremony->getTicket(), $answer, $this->member, self::KEY);

		for($replay = 1; $replay <= 3; $replay++)
		{
			$this->assertRefused('ticket', function () use ($passkeys, $ceremony, $answer)
			{
				$passkeys->finishRegistration($ceremony->getTicket(), $answer, $this->member, self::KEY);
			}, 'replay '.$replay);
		}

		self::assertSame(1, self::markersOf($claims));
	}

	public function testTheCapCountsThePasskeysOfEveryAddress()
	{
		$passkeys = $this->passkeys();

		self::assertSame(10, Passkeys::MOST_PER_ACCOUNT);

		for($i = 1; $i < Passkeys::MOST_PER_ACCOUNT; $i++)
		{
			$this->plantPasskey($this->member, self::JOINED, array('passkey_rp_id' => 0 === $i % 2 ? 'example.org' : 'other.example'));
		}

		$this->plantPasskey($this->other, self::JOINED + 1);
		$this->plantPasskey($this->member, self::JOINED - 1);

		$ceremony = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');
		$this->plantPasskey($this->member, self::JOINED, array('passkey_rp_id' => 'other.example'));

		$this->assertRefused('cap', function () use ($passkeys, $ceremony)
		{
			$this->finish($passkeys, $ceremony, $this->member, new SoftwareAuthenticator(-7));
		}, 'a tenth passkey stored meanwhile at another address');
		$this->assertRefused('cap', function () use ($passkeys)
		{
			$passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');
		});
		self::assertCount(Passkeys::MOST_PER_ACCOUNT, $passkeys->getPasskeysOf($this->member));
	}

	public function testATenthPasskeyIsAccepted()
	{
		$passkeys = $this->passkeys();

		for($i = 1; $i < Passkeys::MOST_PER_ACCOUNT; $i++)
		{
			$this->plantPasskey($this->member, self::JOINED, array('passkey_rp_id' => 'other.example'));
		}

		$this->enrol($passkeys, $this->member, new SoftwareAuthenticator(-7), 'Tenth');

		self::assertCount(Passkeys::MOST_PER_ACCOUNT, $passkeys->getPasskeysOf($this->member));
	}

	public function testAPasskeyStoredOnTheSameAccountIsADuplicate()
	{
		$passkeys = $this->passkeys();
		$authenticator = new SoftwareAuthenticator(-7);
		$this->enrol($passkeys, $this->member, $authenticator, 'Phone');

		$this->assertRefused('duplicate', function () use ($passkeys, $authenticator)
		{
			$this->enrol($passkeys, $this->member, $authenticator, 'Phone again');
		});
		self::assertCount(1, $passkeys->getPasskeysOf($this->member));
		self::assertCount(1, $this->announced);
	}

	public function testAPasskeyStoredOnAnotherAccountIsADuplicate()
	{
		$passkeys = $this->passkeys();
		$authenticator = new SoftwareAuthenticator(-7);
		$this->enrol($passkeys, $this->member, $authenticator, 'Phone');

		$this->assertRefused('duplicate', function () use ($passkeys, $authenticator)
		{
			$this->enrol($passkeys, $this->other, $authenticator, 'Phone');
		});
		self::assertSame(array(), $passkeys->getPasskeysOf($this->other));
		self::assertSame('Phone', $passkeys->getPasskeysOf($this->member)[0]->getName());
	}

	public function testAnEmptyNameIsRefused()
	{
		$this->assertNameRefused('');
		$this->assertNameRefused(" \t ");
	}

	public function testANameOverAHundredCharactersIsRefused()
	{
		$this->assertNameRefused(str_repeat('é', 101));

		self::assertSame(str_repeat('é', 100), $this->enrol($this->passkeys(), $this->member, new SoftwareAuthenticator(-7), str_repeat('é', 100))->getName());
	}

	public function testANameWithAControlCharacterIsRefused()
	{
		$this->assertNameRefused("Phone\nTwo");
		$this->assertNameRefused("Phone\x7f");
		$this->assertNameRefused("Phone\xc2\x85");
	}

	public function testANameWithAPrivateUseSeparatorOrBidirectionalControlIsRefused()
	{
		foreach(array(0xE000, 0xF0000, 0x2028, 0x2029, 0x061C, 0x200E, 0x200F, 0x202A, 0x202B, 0x202C, 0x202D, 0x202E, 0x2066, 0x2067, 0x2068, 0x2069) as $codePoint)
		{
			$this->assertNameRefused('Phone'.self::character($codePoint).'One');
		}
	}

	public function testANameWithNothingVisibleIsRefused()
	{
		$this->assertNameRefused(self::character(0x200B));
		$this->assertNameRefused(self::character(0x3000).self::character(0x200D).self::character(0x200C));
	}

	public function testANameOfOnlyBlankFillersIsRefused()
	{
		foreach(array(0x115F, 0x1160, 0x3164, 0xFFA0, 0x2800) as $codePoint)
		{
			$this->assertNameRefused(self::character($codePoint));
		}

		$this->assertNameRefused(self::character(0x3164).' '.self::character(0x2800));
	}

	public function testABlankFillerBesideALetterIsAccepted()
	{
		$name = 'A'.self::character(0x3164).self::character(0x2800);

		self::assertSame($name, $this->enrol($this->passkeys(), $this->member, new SoftwareAuthenticator(-7), $name)->getName());
	}

	public function testANameOfOnlyAnUnassignedCodePointIsRefused()
	{
		$this->assertNameRefused(self::character(0x0378));
	}

	public function testAnUnassignedCodePointBesideALetterIsAccepted()
	{
		$name = 'A'.self::character(0x0378);

		self::assertSame($name, $this->enrol($this->passkeys(), $this->member, new SoftwareAuthenticator(-7), $name)->getName());
	}

	public function testANameWithJoinersIsAccepted()
	{
		$passkeys = $this->passkeys();
		$family = self::character(0x1F468).self::character(0x200D).self::character(0x1F469).self::character(0x200D).self::character(0x1F467);
		$persian = implode('', array_map(array(__CLASS__, 'character'), array(0x0645, 0x06CC, 0x200C, 0x062E, 0x0648, 0x0627, 0x0647, 0x0645)));

		self::assertSame($family, $this->enrol($passkeys, $this->member, new SoftwareAuthenticator(-7), $family)->getName());
		self::assertSame($persian, $this->enrol($passkeys, $this->member, new SoftwareAuthenticator(-7), $persian)->getName());
	}

	public function testANameThatIsNotUtf8IsRefused()
	{
		$this->assertNameRefused("Phone \xff");
	}

	public function testFinishStoresTheNameSealedAtBeginTrimmedAndAsTyped()
	{
		$typed = "<b>Tom's</b> [b]phone[/b] & \xf0\x9f\x94\x91";
		$passkeys = $this->passkeys();
		$ceremony = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, '  '.$typed."\t");

		self::assertSame($typed, \e107::getSealedToken('passkey')->open($ceremony->getTicket())['n']);

		$passkey = $this->finish($passkeys, $ceremony, $this->member, new SoftwareAuthenticator(-7));

		self::assertSame($typed, $passkey->getName());
		self::assertSame($typed, self::passkeyRow($passkey->getId())['passkey_name']);
	}

	public function testAnOversizedAnswerIsRefusedBeforeItIsRead()
	{
		$passkeys = $this->passkeys();
		$ceremony = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');
		$response = $this->answer($ceremony, 'https://example.org', new SoftwareAuthenticator(-7));

		$this->assertRefused('response', function () use ($passkeys, $ceremony, $response)
		{
			$passkeys->finishRegistration($ceremony->getTicket(), str_pad($response, 65537), $this->member, self::KEY);
		});

		$ceremony = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');
		$response = $this->answer($ceremony, 'https://example.org', new SoftwareAuthenticator(-7));

		self::assertSame('Phone', $passkeys->finishRegistration($ceremony->getTicket(), str_pad($response, 65536), $this->member, self::KEY)->getName());
	}

	public function testAnOversizedAnswerIsNotParsed()
	{
		$passkeys = $this->passkeys();
		$ceremony = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');
		json_decode('[]');

		$this->assertRefused('response', function () use ($passkeys, $ceremony)
		{
			$passkeys->finishRegistration($ceremony->getTicket(), str_repeat('[', 65537), $this->member, self::KEY);
		});
		self::assertSame(JSON_ERROR_NONE, json_last_error(), 'the answer was refused before it was parsed');
	}

	public function testAnAnswerFromAnotherOriginIsRefused()
	{
		$passkeys = $this->passkeys();
		$ceremony = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');
		$options = $ceremony->getOptions();
		$response = (new SoftwareAuthenticator(-7))->create('example.org', 'https://www.example.org', $options['challenge'], Base64Url::decode($options['user']['id']));

		$this->assertRefused('response', function () use ($passkeys, $ceremony, $response)
		{
			$passkeys->finishRegistration($ceremony->getTicket(), $response, $this->member, self::KEY);
		});
		self::assertSame(array(), $passkeys->getPasskeysOf($this->member));
	}

	public function testAnAccountThatDoesNotExistIsRefused()
	{
		$passkeys = $this->passkeys();
		$ceremony = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');
		\e107::getDb()->createQueryBuilder()->delete('user')->where('user_id', $this->member)->execute();

		$this->assertRefused('account', function () use ($passkeys)
		{
			$passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');
		});
		$this->assertRefused('account', function () use ($passkeys, $ceremony)
		{
			$this->finish($passkeys, $ceremony, $this->member, new SoftwareAuthenticator(-7));
		});
	}

	public function testEverythingInPlaceIsAvailable()
	{
		$passkeys = $this->passkeys();

		self::assertSame(array(), $passkeys->getObstacles());
		self::assertTrue($passkeys->isAvailable());
	}

	public function testTheSwitchIsSaidWhateverStandsInTheWay()
	{
		$passkeys = $this->passkeys(true, array(Passkeys::OBSTACLE_OPENSSL));

		self::assertTrue($passkeys->isSwitchedOn());
		self::assertFalse($passkeys->isAvailable());
	}

	public function testSwitchedOffAsksForNoObstacle()
	{
		self::assertFalse($this->passkeys(false, array(Passkeys::OBSTACLE_OPENSSL))->isAvailable());
		self::assertSame(0, $this->asked);
	}

	public function testTheObstaclesItIsToldOfAreAskedForOnce()
	{
		$passkeys = $this->passkeys(true, array(Passkeys::OBSTACLE_OTHER_SIGN_IN));

		self::assertFalse($passkeys->isAvailable());
		self::assertSame(array(Passkeys::OBSTACLE_OTHER_SIGN_IN), $passkeys->getObstacles());
		self::assertSame(array(Passkeys::OBSTACLE_OTHER_SIGN_IN), $passkeys->getObstacles());
		self::assertSame(1, $this->asked);
	}

	public function testSwitchedOffAsksTheDatabaseNothing()
	{
		$passkeys = $this->passkeys(false);
		\e107::getDb()->resetTableList();
		$queries = \e107::getDb()->queryCount();

		self::assertFalse($passkeys->isSwitchedOn());
		self::assertFalse($passkeys->isAvailable());
		self::assertSame($queries, \e107::getDb()->queryCount());
	}

	public function testSwitchedOffIsUnavailableWithNothingInTheWay()
	{
		$passkeys = $this->passkeys(false);

		self::assertSame(array(), $passkeys->getObstacles());
		$this->assertUnavailable($passkeys);
	}

	public function testEachObstacleMakesItUnavailable()
	{
		foreach(array(Passkeys::OBSTACLE_OTHER_ADDRESS, Passkeys::OBSTACLE_OPENSSL, Passkeys::OBSTACLE_OTHER_SIGN_IN) as $obstacle)
		{
			$passkeys = $this->passkeys(true, array($obstacle));

			self::assertSame(array($obstacle), $passkeys->getObstacles());
			$this->assertUnavailable($passkeys);
		}

		$passkeys = $this->passkeys(true, array(), null);

		self::assertSame(array(Passkeys::OBSTACLE_ADDRESS), $passkeys->getObstacles());
		$this->assertUnavailable($passkeys);
	}

	public function testSwitchedOffIsNotAvailableAtTheSiteUrlAndAsksForNoObstacle()
	{
		self::assertFalse($this->passkeys(false)->isAvailableAtSiteUrl());
		self::assertFalse($this->passkeys(false, array(Passkeys::OBSTACLE_OTHER_ADDRESS))->isAvailableAtSiteUrl());
		self::assertSame(0, $this->asked);
	}

	public function testNothingInTheWayIsAvailableAtTheSiteUrl()
	{
		self::assertTrue($this->passkeys()->isAvailableAtSiteUrl());
	}

	public function testARequestAtAnotherAddressAloneIsAvailableAtTheSiteUrl()
	{
		$passkeys = $this->passkeys(true, array(Passkeys::OBSTACLE_OTHER_ADDRESS));

		self::assertFalse($passkeys->isAvailable());
		self::assertTrue($passkeys->isAvailableAtSiteUrl());
	}

	public function testEveryOtherObstacleIsInTheWayAtTheSiteUrlAloneOrBesideAnotherAddress()
	{
		foreach(array('alone' => array(), 'beside another address' => array(Passkeys::OBSTACLE_OTHER_ADDRESS)) as $how => $besides)
		{
			foreach(array(Passkeys::OBSTACLE_OPENSSL, Passkeys::OBSTACLE_OTHER_SIGN_IN) as $obstacle)
			{
				self::assertFalse($this->passkeys(true, array_merge($besides, array($obstacle)))->isAvailableAtSiteUrl(), $obstacle.' '.$how);
			}

			self::assertFalse($this->passkeys(true, $besides, null)->isAvailableAtSiteUrl(), Passkeys::OBSTACLE_ADDRESS.' '.$how);
		}

		\Test\CoreTable::drop('passkey');

		self::assertFalse($this->passkeys()->isAvailableAtSiteUrl(), Passkeys::OBSTACLE_TABLE.' alone');
		self::assertFalse($this->passkeys(true, array(Passkeys::OBSTACLE_OTHER_ADDRESS))->isAvailableAtSiteUrl(), Passkeys::OBSTACLE_TABLE.' beside another address');
	}

	public function testTheObstaclesAreListedInOneOrder()
	{
		\Test\CoreTable::drop('passkey');

		self::assertSame(
			array(Passkeys::OBSTACLE_TABLE, Passkeys::OBSTACLE_ADDRESS, Passkeys::OBSTACLE_OTHER_ADDRESS, Passkeys::OBSTACLE_OPENSSL, Passkeys::OBSTACLE_OTHER_SIGN_IN),
			$this->passkeys(true, array(Passkeys::OBSTACLE_OTHER_SIGN_IN, Passkeys::OBSTACLE_OPENSSL, Passkeys::OBSTACLE_OTHER_ADDRESS), null)->getObstacles()
		);
	}

	public function testAPasskeyWithTheSitesRelyingPartyIdIsForThisSite()
	{
		$passkey = new Passkey(1, $this->member, 'Here', 100, 0, 'example.org');

		self::assertTrue($this->passkeys()->isForThisSite($passkey));
		self::assertTrue($this->passkeys(false, array(Passkeys::OBSTACLE_OTHER_ADDRESS, Passkeys::OBSTACLE_OPENSSL))->isForThisSite($passkey), 'whatever else stands in the way');
	}

	public function testAPasskeyWithAnotherRelyingPartyIdIsNotForThisSite()
	{
		self::assertFalse($this->passkeys()->isForThisSite(new Passkey(1, $this->member, 'There', 100, 0, 'other.example')));
		self::assertFalse($this->passkeys()->isForThisSite(new Passkey(1, $this->member, 'Parent', 100, 0, 'org')));
	}

	public function testNoPasskeyIsForASiteWhoseAddressCannotHaveThem()
	{
		$passkeys = $this->passkeys(true, array(), null);

		self::assertFalse($passkeys->isForThisSite(new Passkey(1, $this->member, 'Here', 100, 0, 'example.org')));
		self::assertFalse($passkeys->isForThisSite(new Passkey(1, $this->member, 'Nowhere', 100, 0, '')));
	}

	public function testUnavailableStillSeesAndRemovesWhatIsStored()
	{
		$stored = $this->plantPasskey($this->member, self::JOINED);
		$passkeys = $this->passkeys(false, array(Passkeys::OBSTACLE_OPENSSL), null);

		self::assertSame(array((int) $stored['passkey_id']), self::idsOf($passkeys->getPasskeysOf($this->member)));
		self::assertTrue($passkeys->rename($this->member, (int) $stored['passkey_id'], 'Renamed'));
		self::assertTrue($passkeys->remove($this->member, (int) $stored['passkey_id']));
		self::assertSame(array(), $passkeys->getPasskeysOf($this->member));

		$again = $this->plantPasskey($this->member, self::JOINED);

		self::assertSame(array($this->member), $passkeys->getAccountsWithPasskeys(array($this->member)));
		self::assertSame(array((int) $again['passkey_id']), self::idsOf($passkeys->removeAllByAdmin($this->member)));
		self::assertSame(array(), $passkeys->getPasskeysOf($this->member));
	}

	public function testAMissingTableIsAnObstacleAndNeverQueried()
	{
		$stored = $this->plantPasskey($this->member, self::JOINED);
		\Test\CoreTable::drop('passkey');
		$passkeys = $this->passkeys();

		self::assertSame(array(Passkeys::OBSTACLE_TABLE), $passkeys->getObstacles());

		$queries = \e107::getDb()->queryCount();

		self::assertSame(array(), $passkeys->getPasskeysOf($this->member));
		self::assertFalse($passkeys->rename($this->member, (int) $stored['passkey_id'], 'Renamed'));
		self::assertFalse($passkeys->remove($this->member, (int) $stored['passkey_id']));
		self::assertSame(array(), $passkeys->removeAllByAdmin($this->member));
		self::assertSame(array(), $passkeys->getAccountsWithPasskeys(array($this->member, $this->other)));
		self::assertSame(0, $passkeys->forgetAccount($this->member));
		self::assertFalse($passkeys->isRequiredFor($this->member));
		$passkeys->stopRequiringFor($this->member);
		self::assertSame(0, $passkeys->countAccountsRequiringPasskeys());
		$this->assertRefused('unavailable', function () use ($passkeys)
		{
			$passkeys->requireFor($this->member);
		});
		self::assertSame(array(Passkeys::OBSTACLE_TABLE), $passkeys->getObstacles());
		self::assertSame($queries, \e107::getDb()->queryCount(), 'nothing asked the database again');
		$this->assertUnavailable($passkeys);
		self::assertSame(array(), $this->announced);
	}

	public function testPasskeysOfShowsOnlyTheAccountsOwnOldestFirst()
	{
		$later = $this->plantPasskey($this->member, self::JOINED, array('passkey_created' => 300, 'passkey_name' => 'Later', 'passkey_rp_id' => 'other.example'));
		$earlier = $this->plantPasskey($this->member, self::JOINED, array('passkey_created' => 200, 'passkey_name' => 'Earlier', 'passkey_last_used' => 250));
		$this->plantPasskey($this->other, self::JOINED + 1, array('passkey_created' => 100));

		$listed = $this->passkeys()->getPasskeysOf($this->member);

		self::assertSame(
			array(
				array((int) $earlier['passkey_id'], $this->member, 'Earlier', 200, 250, 'example.org'),
				array((int) $later['passkey_id'], $this->member, 'Later', 300, 0, 'other.example'),
			),
			array_map(array(__CLASS__, 'described'), $listed)
		);
	}

	public function testARecycledIdDoesNotSeeTheEarlierAccountsPasskeys()
	{
		$earlier = $this->plantPasskey($this->member, self::JOINED);
		$passkeys = $this->passkeys();
		\e107::getDb()->createQueryBuilder()->update('user')->set('user_join', self::JOINED + 500)->where('user_id', $this->member)->execute();

		self::assertSame(array(), $passkeys->getPasskeysOf($this->member));
		self::assertFalse($passkeys->rename($this->member, (int) $earlier['passkey_id'], 'Mine now'));
		self::assertFalse($passkeys->remove($this->member, (int) $earlier['passkey_id']));
		self::assertSame(array(), $passkeys->getAccountsWithPasskeys(array($this->member)));
		self::assertSame(array(), $passkeys->removeAllByAdmin($this->member));
		self::assertSame($earlier, self::passkeyRow((int) $earlier['passkey_id']));
		self::assertSame(array(), $this->announced);

		$options = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone')->getOptions();

		self::assertNotSame($earlier['passkey_user_handle'], $options['user']['id']);
		self::assertSame(array(), $options['excludeCredentials']);
	}

	public function testRenameChangesTheNameOfTheAccountsOwnPasskey()
	{
		$stored = $this->plantPasskey($this->member, self::JOINED, array('passkey_name' => 'Old'));
		$passkeys = $this->passkeys();

		self::assertTrue($passkeys->rename($this->member, (int) $stored['passkey_id'], '  <i>New</i> '));
		self::assertSame('<i>New</i>', self::passkeyRow((int) $stored['passkey_id'])['passkey_name']);
		self::assertTrue($passkeys->rename($this->member, (int) $stored['passkey_id'], '<i>New</i>'), 'the same name again is no failure');
		self::assertSame(array(), $this->announced);
	}

	public function testRenameRefusesAnotherAccountsPasskey()
	{
		$theirs = $this->plantPasskey($this->other, self::JOINED + 1, array('passkey_name' => 'Theirs'));
		$passkeys = $this->passkeys();

		self::assertFalse($passkeys->rename($this->member, (int) $theirs['passkey_id'], 'Mine'));
		self::assertFalse($passkeys->rename($this->member, (int) $theirs['passkey_id'] + 1000, 'Mine'));
		self::assertSame('Theirs', self::passkeyRow((int) $theirs['passkey_id'])['passkey_name']);
	}

	public function testRenameRefusesABadName()
	{
		$stored = $this->plantPasskey($this->member, self::JOINED, array('passkey_name' => 'Old'));
		$passkeys = $this->passkeys();

		$this->assertRefused('name', function () use ($passkeys, $stored)
		{
			$passkeys->rename($this->member, (int) $stored['passkey_id'], "Ne\nw");
		}, 'a line break inside the name');
		$this->assertRefused('name', function () use ($passkeys, $stored)
		{
			$passkeys->rename($this->member, (int) $stored['passkey_id'], '   ');
		});
		self::assertSame('Old', self::passkeyRow((int) $stored['passkey_id'])['passkey_name']);
	}

	public function testRemoveDeletesTheAccountsOwnPasskeyAndAnnouncesItOnce()
	{
		$stored = $this->plantPasskey($this->member, self::JOINED, array('passkey_name' => 'Gone', 'passkey_created' => 123));
		$kept = $this->plantPasskey($this->member, self::JOINED);
		$passkeys = $this->passkeys();

		self::assertTrue($passkeys->remove($this->member, (int) $stored['passkey_id']));
		self::assertFalse($passkeys->remove($this->member, (int) $stored['passkey_id']), 'removing it again');
		self::assertNull(self::passkeyRow((int) $stored['passkey_id']));
		self::assertNotNull(self::passkeyRow((int) $kept['passkey_id']));
		self::assertSame(array(array('removed', $this->member, array((int) $stored['passkey_id'], $this->member, 'Gone', 123, 0, 'example.org'))), $this->announcements());
	}

	public function testRemoveRefusesAnotherAccountsPasskey()
	{
		$theirs = $this->plantPasskey($this->other, self::JOINED + 1);

		self::assertFalse($this->passkeys()->remove($this->member, (int) $theirs['passkey_id']));
		self::assertSame($theirs, self::passkeyRow((int) $theirs['passkey_id']));
		self::assertSame(array(), $this->announced);
	}

	public function testAFinishedRegistrationIsAnnouncedOnce()
	{
		$passkey = $this->enrol($this->passkeys(), $this->member, new SoftwareAuthenticator(-7), 'Phone');

		self::assertSame(array(array('added', $this->member, array($passkey->getId(), $this->member, 'Phone', self::NOW, 0, 'example.org'))), $this->announcements());
	}

	public function testForgetAccountRemovesEveryPasskeyOfTheIdAndAnnouncesNothing()
	{
		$this->plantPasskey($this->member, self::JOINED);
		$this->plantPasskey($this->member, self::JOINED - 1);
		$theirs = $this->plantPasskey($this->other, self::JOINED + 1);

		self::assertSame(2, $this->passkeys()->forgetAccount($this->member));
		self::assertSame(0, (int) \e107::getDb()->createQueryBuilder()->from('passkey')->where('passkey_user_id', $this->member)->count());
		self::assertSame($theirs, self::passkeyRow((int) $theirs['passkey_id']));
		self::assertSame(array(), $this->announced);
	}

	public function testForgetDeletedAccountsRemovesThePasskeysOfAccountsThatAreGone()
	{
		$live = $this->plantPasskey($this->member, self::JOINED);
		$theirs = $this->plantPasskey($this->other, self::JOINED + 1);
		$this->plantPasskey($this->member, self::JOINED - 1);
		$this->plantPasskey($this->other + 1000, self::JOINED);
		$passkeys = $this->passkeys();

		self::assertSame(2, $passkeys->forgetDeletedAccounts());
		self::assertSame(array((int) $live['passkey_id'], (int) $theirs['passkey_id']), array_map('intval', \e107::getDb()->createQueryBuilder()->select('passkey_id')->from('passkey')->orderBy('passkey_id', 'ASC')->fetchColumn()));
		self::assertSame(array(), $this->announced);

		\Test\CoreTable::drop('passkey');

		self::assertSame(0, $this->passkeys()->forgetDeletedAccounts());
	}

	public function testGetAccountsWithPasskeysNamesThoseOfTheListThatHoldOneInOneReadAfterOneLookForTheTable()
	{
		$none = $this->haveMemberNamed('Passkey None', 'passkeys_none', self::JOINED + 2);
		$unlisted = $this->haveMemberNamed('Passkey Unlisted', 'passkeys_unlisted', self::JOINED + 3);
		$this->plantPasskey($this->member, self::JOINED);
		$this->plantPasskey($this->member, self::JOINED, array('passkey_rp_id' => 'other.example'));
		$this->plantPasskey($this->other, self::JOINED + 1);
		$this->plantPasskey($unlisted, self::JOINED + 3);
		$passkeys = $this->examplePasskeysLookingAfresh(false, false, array(Passkeys::OBSTACLE_OPENSSL));
		$db = \e107::getDb('passkey');
		$queries = $db->queryCount();

		$named = $passkeys->getAccountsWithPasskeys(array($this->member, $none, $this->other, $this->member));
		sort($named);

		self::assertSame(array($this->member, $this->other), $named);
		self::assertSame($queries + 2, $db->queryCount(), 'the look for the table, then one read for the whole list');
		self::assertSame(array($unlisted), $passkeys->getAccountsWithPasskeys(array($unlisted)));
		self::assertSame($queries + 3, $db->queryCount(), 'the table is looked for once');
		self::assertSame(array(Passkeys::OBSTACLE_ADDRESS, Passkeys::OBSTACLE_OPENSSL), $passkeys->getObstacles());
	}

	public function testGetAccountsWithPasskeysNamesNoneWhenNoneHoldOneOrThereIsNoTable()
	{
		$passkeys = $this->examplePasskeysLookingAfresh(true);
		$db = \e107::getDb('passkey');
		$queries = $db->queryCount();

		self::assertSame(array(), $passkeys->getAccountsWithPasskeys(array()));
		self::assertSame($queries, $db->queryCount(), 'an empty list asks nothing');
		self::assertSame(array(), $passkeys->getAccountsWithPasskeys(array($this->member, $this->other)));
		self::assertSame($queries + 2, $db->queryCount(), 'the look for the table, then the read');

		\Test\CoreTable::drop('passkey');
		$passkeys = $this->examplePasskeysLookingAfresh(true);
		$queries = $db->queryCount();

		self::assertSame(array(), $passkeys->getAccountsWithPasskeys(array($this->member, $this->other)));
		self::assertSame($queries + 1, $db->queryCount(), 'without the table, the look for it alone');
	}

	public function testRemoveAllByAdminRemovesEveryPasskeyOfTheAccountAndAnnouncesOneRemovalByAnAdministrator()
	{
		$later = $this->plantPasskey($this->member, self::JOINED, array('passkey_name' => 'Later', 'passkey_created' => 300, 'passkey_rp_id' => 'other.example'));
		$earlier = $this->plantPasskey($this->member, self::JOINED, array('passkey_name' => 'Earlier', 'passkey_created' => 200, 'passkey_last_used' => 250));
		$theirs = $this->plantPasskey($this->other, self::JOINED + 1);
		$passkeys = $this->passkeys(false, array(Passkeys::OBSTACLE_OPENSSL), null);

		$removed = $passkeys->removeAllByAdmin($this->member);

		$expected = array(
			array((int) $earlier['passkey_id'], $this->member, 'Earlier', 200, 250, 'example.org'),
			array((int) $later['passkey_id'], $this->member, 'Later', 300, 0, 'other.example'),
		);
		self::assertSame($expected, array_map(array(__CLASS__, 'described'), $removed));
		self::assertSame(array(array('removed_by_admin', $this->member, null)), $this->announced);
		self::assertNull(self::passkeyRow((int) $earlier['passkey_id']));
		self::assertNull(self::passkeyRow((int) $later['passkey_id']));
		self::assertSame($theirs, self::passkeyRow((int) $theirs['passkey_id']));
		self::assertSame(array(), $passkeys->getAccountsWithPasskeys(array($this->member)));
	}

	public function testRemoveAllByAdminLeavesAPasskeyWhoseDeleteFailsAndTheAccountStillHoldsIt()
	{
		$failed = $this->plantPasskey($this->member, self::JOINED, array('passkey_name' => \Test\StuckPasskeyTrigger::PASSKEY_NAME, 'passkey_created' => 200));
		$removed = $this->plantPasskey($this->member, self::JOINED, array('passkey_created' => 300));
		$passkeys = $this->passkeys();
		$this->createTriggerOrSkip(\Test\StuckPasskeyTrigger::createStatement(MPREFIX.'passkey_stuck', MPREFIX.'passkey'));

		try
		{
			$answer = $passkeys->removeAllByAdmin($this->member);
		}
		finally
		{
			\e107::getDb()->execute(\Test\StuckPasskeyTrigger::dropStatement(MPREFIX.'passkey_stuck'));
		}

		self::assertSame(array((int) $removed['passkey_id']), self::idsOf($answer));
		self::assertSame($failed, self::passkeyRow((int) $failed['passkey_id']));
		self::assertSame(array($this->member), $passkeys->getAccountsWithPasskeys(array($this->member)));
		self::assertSame(array(array('removed_by_admin', $this->member, null)), $this->announced);
	}

	public function testRemoveAllByAdminLeavesAPasskeyAddedWhileItRuns()
	{
		$read = $this->plantPasskey($this->member, self::JOINED);
		$added = null;
		$passkeys = $this->passkeys(true, array(), false, null, 'Example & Co', new \Test\InterruptedConnection('ORDER BY', function () use (&$added)
		{
			$added = $this->plantPasskey($this->member, self::JOINED, array('passkey_name' => 'Added meanwhile'));
		}));

		self::assertSame(array((int) $read['passkey_id']), self::idsOf($passkeys->removeAllByAdmin($this->member)));
		self::assertSame($added, self::passkeyRow((int) $added['passkey_id']));
		self::assertSame(array($this->member), $passkeys->getAccountsWithPasskeys(array($this->member)));
	}

	public function testRemoveAllByAdminOfAnAccountWithoutPasskeysRemovesAndAnnouncesNothing()
	{
		$theirs = $this->plantPasskey($this->other, self::JOINED + 1);

		self::assertSame(array(), $this->passkeys()->removeAllByAdmin($this->member));
		self::assertSame(array(), $this->passkeys()->removeAllByAdmin($this->other + 1000));
		self::assertSame($theirs, self::passkeyRow((int) $theirs['passkey_id']));
		self::assertSame(array(), $this->announced);
	}

	public function testAnAccountAsksForAPasskeyWhenAnyOfItsRowsSaysSo()
	{
		$this->plantPasskey($this->member, self::JOINED);
		$this->plantPasskey($this->member, self::JOINED, array('passkey_rp_id' => 'other.example', 'passkey_required' => 1));
		$this->plantPasskey($this->other, self::JOINED + 1);
		$passkeys = $this->passkeys();

		self::assertTrue($passkeys->isRequiredFor($this->member));
		self::assertFalse($passkeys->isRequiredFor($this->other));
		self::assertFalse($passkeys->isRequiredFor($this->other + 1000), 'an account without rows');
	}

	public function testARowStoredUnderAnotherJoinTimeDoesNotAsk()
	{
		$this->plantPasskey($this->member, self::JOINED - 1, array('passkey_required' => 1));

		self::assertFalse($this->passkeys()->isRequiredFor($this->member));
	}

	public function testWhetherAnAccountAsksIsOneRead()
	{
		$this->plantPasskey($this->member, self::JOINED, array('passkey_required' => 1));
		$passkeys = $this->examplePasskeysLookingAfresh(true);
		$db = \e107::getDb('passkey');
		$queries = $db->queryCount();

		self::assertTrue($passkeys->isRequiredFor($this->member));
		self::assertSame($queries + 1, $db->queryCount(), 'one read, and no look for the table');
		self::assertFalse($passkeys->isRequiredFor($this->other));
		self::assertSame($queries + 2, $db->queryCount());
	}

	public function testAMissingTableAsksForNothingAndIsNotReadOnceLookedFor()
	{
		\Test\CoreTable::drop('passkey');
		$passkeys = $this->examplePasskeysLookingAfresh(true);
		$db = \e107::getDb('passkey');
		$queries = $db->queryCount();

		self::assertFalse($passkeys->isRequiredFor($this->member));
		self::assertSame($queries + 1, $db->queryCount(), 'the read the database answers without the table');
		self::assertSame(array(Passkeys::OBSTACLE_TABLE), $passkeys->getObstacles());

		$queries = $db->queryCount();

		self::assertFalse($passkeys->isRequiredFor($this->member));
		self::assertSame($queries, $db->queryCount(), 'nothing once the table is known to be missing');
	}

	public function testATableWithoutTheColumnAsksForNothingAndStillStoresPasskeys()
	{
		$stored = $this->plantPasskey($this->member, self::JOINED);
		\Test\CoreTable::dropColumns('passkey', array('passkey_required'));
		$passkeys = $this->passkeys();

		self::assertFalse($passkeys->isRequiredFor($this->member));
		$this->assertRefused('unavailable', function () use ($passkeys)
		{
			$passkeys->requireFor($this->member);
		});
		$passkeys->stopRequiringFor($this->member);
		self::assertSame(0, $passkeys->countAccountsRequiringPasskeys());

		$added = $this->enrol($passkeys, $this->member, new SoftwareAuthenticator(-7), 'Phone');

		self::assertNotNull(self::passkeyRow($added->getId()));
		self::assertTrue($passkeys->remove($this->member, (int) $stored['passkey_id']));
		self::assertSame(array('added', 'removed'), array_column($this->announced, 0));
	}

	public function testARowThatCannotBeReadIsRefusedAsStorageUnlessTheServersErrorNumberIsOfTheUpdate()
	{
		foreach(array(
			array(0, '', 'storage'),
			array(2006, "Unknown column 'passkey_required' in 'where clause'", 'storage'),
			array(1205, "Table 'e107_passkey' doesn't exist", 'storage'),
			array(1146, 'Lock wait timeout exceeded; try restarting transaction', false),
			array(1054, 'Lock wait timeout exceeded; try restarting transaction', false),
		) as $case)
		{
			list($number, $text, $answer) = $case;
			$passkeys = $this->passkeys(true, array(), false, null, 'Example & Co', $this->construct(\e_db_pdo::class, array(), array('execute' => false, 'getLastErrorNumber' => $number, 'getLastErrorText' => $text)));
			$ask = function () use ($passkeys) { return $passkeys->isRequiredFor($this->member); };

			if(false === $answer)
			{
				self::assertFalse($ask(), $number.' '.$text);
			}
			else
			{
				$this->assertRefused($answer, $ask, $number.' '.$text);
			}
		}
	}

	public function testRequireForWritesEveryRowOfTheAccountAndAnnouncesOnce()
	{
		$here = $this->plantPasskey($this->member, self::JOINED);
		$elsewhere = $this->plantPasskey($this->member, self::JOINED, array('passkey_rp_id' => 'other.example'));
		$earlier = $this->plantPasskey($this->member, self::JOINED - 1);
		$theirs = $this->plantPasskey($this->other, self::JOINED + 1);
		$required = null;
		$passkeys = $this->passkeys(true, array(), false, function ($event, $accountId, $passkey = null) use (&$required, &$passkeys)
		{
			$this->announced[] = array($event, $accountId, $passkey);
			$required = $passkeys->isRequiredFor($accountId);
		});

		$passkeys->requireFor($this->member);

		self::assertSame(array('1', '1'), array(self::passkeyRow((int) $here['passkey_id'])['passkey_required'], self::passkeyRow((int) $elsewhere['passkey_id'])['passkey_required']));
		self::assertSame($earlier, self::passkeyRow((int) $earlier['passkey_id']));
		self::assertSame($theirs, self::passkeyRow((int) $theirs['passkey_id']));
		self::assertSame(array(array('required', $this->member, null)), $this->announced);
		self::assertTrue($required, 'the setting is written before it is announced');
	}

	public function testRequireForAnAccountThatAlreadyAsksWritesAndAnnouncesNothing()
	{
		$this->plantPasskey($this->member, self::JOINED, array('passkey_required' => 1));
		$passkeys = $this->passkeys();
		self::assertTrue($passkeys->isAvailable());
		$db = \e107::getDb();
		$queries = $db->queryCount();

		$passkeys->requireFor($this->member);

		self::assertSame($queries + 2, $db->queryCount(), 'the account and its rows read, nothing written');
		self::assertSame(array(), $this->announced);
	}

	public function testRequireForNeedsAPasskeyMadeForTheSitesAddress()
	{
		$passkeys = $this->passkeys();

		$this->assertRefused('required', function () use ($passkeys)
		{
			$passkeys->requireFor($this->member);
		}, 'no passkey');

		$elsewhere = $this->plantPasskey($this->member, self::JOINED, array('passkey_rp_id' => 'other.example'));
		$earlier = $this->plantPasskey($this->member, self::JOINED - 1);

		$this->assertRefused('required', function () use ($passkeys)
		{
			$passkeys->requireFor($this->member);
		}, 'passkeys for another address and of another join time');
		self::assertSame($elsewhere, self::passkeyRow((int) $elsewhere['passkey_id']));
		self::assertSame($earlier, self::passkeyRow((int) $earlier['passkey_id']));
		self::assertSame(array(), $this->announced);
	}

	public function testRequireForIsRefusedWhenThePasskeyForTheSitesAddressIsGoneByTheTimeItWrites()
	{
		foreach(array(false, true) as $elsewhere)
		{
			$here = $this->plantPasskey($this->member, self::JOINED);
			$other = $elsewhere ? $this->plantPasskey($this->member, self::JOINED, array('passkey_rp_id' => 'other.example')) : null;
			$passkeys = $this->passkeysInterruptedAfterReading('ORDER BY', function () use ($here)
			{
				self::assertTrue($this->passkeys(true, array(), false, function () {})->remove($this->member, (int) $here['passkey_id']));
			});

			$this->assertRefused('required', function () use ($passkeys)
			{
				$passkeys->requireFor($this->member);
			}, var_export($elsewhere, true));

			self::assertNull(self::passkeyRow((int) $here['passkey_id']));
			self::assertSame($other, $elsewhere ? self::passkeyRow((int) $other['passkey_id']) : null);
			self::assertFalse($this->passkeys()->isRequiredFor($this->member));
			self::assertSame(array(), $this->announced);
		}
	}

	public function testRequireForAnnouncesNothingWhenAnotherRequestSwitchedItOnFirst()
	{
		$this->plantPasskey($this->member, self::JOINED);
		$passkeys = $this->passkeysInterruptedAfterReading('ORDER BY', function ()
		{
			$this->passkeys(true, array(), false, function () {})->requireFor($this->member);
		});

		$passkeys->requireFor($this->member);

		self::assertTrue($this->passkeys()->isRequiredFor($this->member));
		self::assertSame(array(), $this->announced);
	}

	public function testTheLastPasskeyForTheSitesAddressIsKeptWhenTheOtherIsRemovedOrTheSettingSwitchedOnMeanwhile()
	{
		$here = $this->plantPasskey($this->member, self::JOINED, array('passkey_required' => 1));
		$alsoHere = $this->plantPasskey($this->member, self::JOINED, array('passkey_required' => 1));
		$remove = function (Passkeys $passkeys) use ($here)
		{
			$this->assertRefused('required', function () use ($passkeys, $here)
			{
				$passkeys->remove($this->member, (int) $here['passkey_id']);
			});
			self::assertNotNull(self::passkeyRow((int) $here['passkey_id']));
			self::assertSame(array(), $this->announced);
		};

		$remove($this->passkeysInterruptedAfterReading('`passkey_id` =', function () use ($alsoHere)
		{
			self::assertTrue($this->passkeys(true, array(), false, function () {})->remove($this->member, (int) $alsoHere['passkey_id']));
		}));

		$this->passkeys(true, array(), false, function () {})->stopRequiringFor($this->member);

		$remove($this->passkeysInterruptedAfterReading('`passkey_id` =', function ()
		{
			$this->passkeys(true, array(), false, function () {})->requireFor($this->member);
		}));
	}

	public function testAPasskeyIsAddedWithTheSettingAsItStandsWhenItIsStored()
	{
		foreach(array(false, true) as $on)
		{
			$quiet = $this->passkeys(true, array(), false, function () {});
			$this->plantPasskey($this->member, self::JOINED);
			$quiet->requireFor($this->member);

			if($on)
			{
				$quiet->stopRequiringFor($this->member);
			}

			$ceremony = $quiet->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');
			$passkeys = $this->passkeysInterruptedAfterReading('ORDER BY', function () use ($quiet, $on)
			{
				$on ? $quiet->requireFor($this->member) : $quiet->stopRequiringFor($this->member);
			});

			$added = $this->finish($passkeys, $ceremony, $this->member, new SoftwareAuthenticator(-7));

			self::assertSame($on ? '1' : '0', self::passkeyRow($added->getId())['passkey_required']);
			self::assertSame($on, $quiet->isRequiredFor($this->member));
		}
	}

	public function testRequireForIsRefusedWhilePasskeysCannotBeUsedHere()
	{
		$stored = $this->plantPasskey($this->member, self::JOINED);

		foreach(array(array(false, array()), array(true, array(Passkeys::OBSTACLE_OTHER_ADDRESS)), array(true, array(Passkeys::OBSTACLE_OPENSSL))) as $case)
		{
			$passkeys = $this->passkeys($case[0], $case[1]);

			$this->assertRefused('unavailable', function () use ($passkeys)
			{
				$passkeys->requireFor($this->member);
			}, var_export($case, true));
		}

		self::assertSame($stored, self::passkeyRow((int) $stored['passkey_id']));
		self::assertSame(array(), $this->announced);
	}

	public function testRequireForAnAccountThatDoesNotExistIsRefused()
	{
		$passkeys = $this->passkeys();

		$this->assertRefused('account', function () use ($passkeys)
		{
			$passkeys->requireFor($this->other + 1000);
		});
	}

	public function testASettingThatCannotBeWrittenIsRefusedAndNotAnnounced()
	{
		$stored = $this->plantPasskey($this->member, self::JOINED);
		$asking = $this->plantPasskey($this->other, self::JOINED + 1, array('passkey_required' => 1));
		$passkeys = $this->passkeys();
		$this->createTriggerOrSkip('CREATE TRIGGER `'.MPREFIX.'passkey_unwritable` BEFORE UPDATE ON `'.MPREFIX."passkey` FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'unwritable'; END");

		try
		{
			$this->assertRefused('storage', function () use ($passkeys)
			{
				$passkeys->requireFor($this->member);
			});
			$this->assertRefused('storage', function () use ($passkeys)
			{
				$passkeys->stopRequiringFor($this->other);
			});
		}
		finally
		{
			\e107::getDb()->execute(\Test\StuckPasskeyTrigger::dropStatement(MPREFIX.'passkey_unwritable'));
		}

		self::assertSame($stored, self::passkeyRow((int) $stored['passkey_id']));
		self::assertSame($asking, self::passkeyRow((int) $asking['passkey_id']));
		self::assertSame(array(), $this->announced);
	}

	public function testStopRequiringForClearsEveryRowOfTheAccountAndAnnouncesOnce()
	{
		$here = $this->plantPasskey($this->member, self::JOINED, array('passkey_required' => 1));
		$elsewhere = $this->plantPasskey($this->member, self::JOINED, array('passkey_rp_id' => 'other.example', 'passkey_required' => 1));
		$earlier = $this->plantPasskey($this->member, self::JOINED - 1, array('passkey_required' => 1));
		$theirs = $this->plantPasskey($this->other, self::JOINED + 1, array('passkey_required' => 1));
		$passkeys = $this->passkeys(false, array(Passkeys::OBSTACLE_OPENSSL), null);

		$passkeys->stopRequiringFor($this->member);

		self::assertSame(array('0', '0'), array(self::passkeyRow((int) $here['passkey_id'])['passkey_required'], self::passkeyRow((int) $elsewhere['passkey_id'])['passkey_required']));
		self::assertSame($earlier, self::passkeyRow((int) $earlier['passkey_id']));
		self::assertSame($theirs, self::passkeyRow((int) $theirs['passkey_id']));
		self::assertFalse($passkeys->isRequiredFor($this->member));
		self::assertSame(array(array('not_required', $this->member, null)), $this->announced);
	}

	public function testStopRequiringForAnAccountThatDoesNotAskAnnouncesNothing()
	{
		$this->plantPasskey($this->member, self::JOINED);
		$passkeys = $this->passkeys();

		$passkeys->stopRequiringFor($this->member);
		$passkeys->stopRequiringFor($this->other + 1000);

		self::assertSame(array(), $this->announced);
	}

	public function testTheLastPasskeyForTheSitesAddressIsKeptWhileTheAccountAsks()
	{
		$here = $this->plantPasskey($this->member, self::JOINED, array('passkey_required' => 1));
		$alsoHere = $this->plantPasskey($this->member, self::JOINED, array('passkey_required' => 1));
		$elsewhere = $this->plantPasskey($this->member, self::JOINED, array('passkey_rp_id' => 'other.example', 'passkey_required' => 1));
		$passkeys = $this->passkeys();

		self::assertTrue($passkeys->remove($this->member, (int) $alsoHere['passkey_id']));
		$this->assertRefused('required', function () use ($passkeys, $here)
		{
			$passkeys->remove($this->member, (int) $here['passkey_id']);
		});
		self::assertTrue($passkeys->remove($this->member, (int) $elsewhere['passkey_id']), 'a passkey for another address');
		self::assertSame($here, self::passkeyRow((int) $here['passkey_id']));
		self::assertSame(array('removed', 'removed'), array_column($this->announced, 0));

		$passkeys->stopRequiringFor($this->member);

		self::assertTrue($passkeys->remove($this->member, (int) $here['passkey_id']));
	}

	public function testThePasskeysOfASiteWhoseAddressCannotHaveThemAreRemovedWhileTheAccountAsks()
	{
		$stored = $this->plantPasskey($this->member, self::JOINED, array('passkey_required' => 1));

		self::assertTrue($this->passkeys(false, array(), null)->remove($this->member, (int) $stored['passkey_id']));
		self::assertFalse($this->passkeys()->isRequiredFor($this->member));
	}

	public function testAPasskeyAddedWhileTheAccountAsksAsksToo()
	{
		$this->plantPasskey($this->member, self::JOINED, array('passkey_required' => 1));
		$passkeys = $this->passkeys();

		$added = $this->enrol($passkeys, $this->member, new SoftwareAuthenticator(-7), 'Phone');
		$another = $this->enrol($passkeys, $this->other, new SoftwareAuthenticator(-7), 'Phone');

		self::assertSame('1', self::passkeyRow($added->getId())['passkey_required']);
		self::assertSame('0', self::passkeyRow($another->getId())['passkey_required']);
		self::assertSame(array('added', 'added'), array_column($this->announced, 0));
	}

	public function testAnAdministratorsRemovalAndTheAccountsDeletionEachEndTheSetting()
	{
		$this->plantPasskey($this->member, self::JOINED, array('passkey_required' => 1));
		$this->plantPasskey($this->other, self::JOINED + 1, array('passkey_required' => 1));
		$passkeys = $this->passkeys();

		self::assertCount(1, $passkeys->removeAllByAdmin($this->member));
		self::assertSame(1, $passkeys->forgetAccount($this->other));

		self::assertFalse($passkeys->isRequiredFor($this->member));
		self::assertFalse($passkeys->isRequiredFor($this->other));
		self::assertSame(array(array('removed_by_admin', $this->member, null)), $this->announced);
	}

	public function testCountAccountsRequiringPasskeysCountsEachAccountThatAsksOnce()
	{
		$third = $this->haveMemberNamed('Passkey Third', 'passkeys_third', self::JOINED + 2);
		$this->plantPasskey($this->member, self::JOINED, array('passkey_required' => 1));
		$this->plantPasskey($this->member, self::JOINED, array('passkey_required' => 1, 'passkey_rp_id' => 'other.example'));
		$this->plantPasskey($this->other, self::JOINED + 1);
		$this->plantPasskey($third, self::JOINED + 1, array('passkey_required' => 1));
		$passkeys = $this->passkeys(false, array(Passkeys::OBSTACLE_OPENSSL), null);

		self::assertSame(1, $passkeys->countAccountsRequiringPasskeys());

		\Test\CoreTable::drop('passkey');

		self::assertSame(0, $this->passkeys()->countAccountsRequiringPasskeys());
	}

	public function testTheDatabaseUpdateAddsTheColumnToATableThatLacksIt()
	{
		require_once(e_HANDLER.'db_verify_class.php');

		\Test\CoreTable::dropColumns('passkey', array('passkey_required'));
		$stored = $this->plantPasskey($this->member, self::JOINED);

		$dbv = new \db_verify();
		$dbv->clearCache();
		$dbv->__construct();
		$dbv->compare('core');
		$dbv->compileResults();

		self::assertSame(array('passkey_required' => array('insert')), $dbv->fixList['core']['passkey']);

		$dbv->runFix(array('core' => array('passkey' => $dbv->fixList['core']['passkey'])));

		self::assertSame($stored + array('passkey_required' => '0'), self::passkeyRow((int) $stored['passkey_id']));
		self::assertFalse($this->passkeys()->isRequiredFor($this->member));
	}

	public function testAnAnnouncementThatThrowsUndoesNothing()
	{
		$failures = array(new \RuntimeException('mail is down'));

		if(class_exists('Error'))
		{
			$failures[] = new \Error('mail is broken');
		}

		foreach($failures as $failure)
		{
			$passkeys = $this->passkeys(true, array(), new RelyingParty('example.org', array('https://example.org')), function () use ($failure)
			{
				throw $failure;
			});

			$passkey = $this->enrol($passkeys, $this->member, new SoftwareAuthenticator(-7), 'Phone');

			self::assertNotNull(self::passkeyRow($passkey->getId()));
			self::assertTrue($passkeys->remove($this->member, $passkey->getId()));
			self::assertNull(self::passkeyRow($passkey->getId()));

			$stored = $this->plantPasskey($this->member, self::JOINED);

			$passkeys->requireFor($this->member);
			self::assertTrue($passkeys->isRequiredFor($this->member));
			$passkeys->stopRequiringFor($this->member);
			self::assertFalse($passkeys->isRequiredFor($this->member));

			self::assertCount(1, $passkeys->removeAllByAdmin($this->member));
			self::assertNull(self::passkeyRow((int) $stored['passkey_id']));
		}
	}

	public function testTheSignInOptionsAskForAnyPasskeyOfTheSiteThatVerifiesItsUser()
	{
		$ceremony = $this->passkeys()->beginSignIn();
		$options = $ceremony->getOptions();
		$claims = \e107::getSealedToken('passkey')->open($ceremony->getTicket());

		self::assertSame(array('rpId', 'challenge', 'timeout', 'allowCredentials', 'userVerification'), array_keys($options));
		self::assertSame('example.org', $options['rpId']);
		self::assertSame(32, strlen(Base64Url::decode($options['challenge'])));
		self::assertSame(300000, $options['timeout']);
		self::assertSame('[]', json_encode($options['allowCredentials']));
		self::assertSame('required', $options['userVerification']);
		self::assertSame(array('signin', $options['challenge'], 600), array($claims['p'], $claims['c'], $claims['exp'] - $claims['iat']));
	}

	public function testEverySignInHasItsOwnChallenge()
	{
		$passkeys = $this->passkeys();

		self::assertNotSame($passkeys->beginSignIn()->getOptions()['challenge'], $passkeys->beginSignIn()->getOptions()['challenge']);
	}

	public function testAnEs256PasskeySignsInTheAccountItIsStoredFor()
	{
		$authenticator = new SoftwareAuthenticator(-7);
		$passkey = $this->enrol($this->passkeys(), $this->member, $authenticator, 'Phone');

		self::assertSame(self::described($passkey), self::described($this->signIn($this->passkeys(), $authenticator)));
	}

	public function testAnRs256PasskeySignsInTheAccountItIsStoredFor()
	{
		$authenticator = new SoftwareAuthenticator(-257);
		$passkey = $this->enrol($this->passkeys(), $this->other, $authenticator, 'Laptop');

		self::assertSame(self::described($passkey), self::described($this->signIn($this->passkeys(), $authenticator)));
	}

	public function testAnAnswerCarryingAnotherMembersHandleIsRefused()
	{
		$authenticator = new SoftwareAuthenticator(-7);
		$this->enrol($this->passkeys(), $this->member, $authenticator, 'Phone');
		$othersHandle = Base64Url::decode(self::passkeyRow($this->enrol($this->passkeys(), $this->other, new SoftwareAuthenticator(-7), 'Phone')->getId())['passkey_user_handle']);

		$this->assertSignInRefused($this->passkeys(), $authenticator, 'response', array('userHandle' => $othersHandle));
		$this->assertSignInRefused($this->passkeys(), $authenticator, 'response', array('userHandle' => null), 'https://example.org', 'no handle at all');
	}

	public function testAPasskeyNobodyStoredIsRefused()
	{
		$authenticator = new SoftwareAuthenticator(-7);
		$authenticator->create('example.org', 'https://example.org', Base64Url::encode(Random::bytes(32)), Random::bytes(32));

		$this->assertSignInRefused($this->passkeys(), $authenticator, 'response');
	}

	public function testAPasskeyStoredForAnotherAddressIsRefused()
	{
		$authenticator = new SoftwareAuthenticator(-7);
		$passkey = $this->enrol($this->passkeys(), $this->member, $authenticator, 'Phone');
		\e107::getDb()->createQueryBuilder()->update('passkey')->set('passkey_rp_id', 'www.example.org')->where('passkey_id', $passkey->getId())->execute();

		$this->assertSignInRefused($this->passkeys(), $authenticator, 'response');
	}

	public function testTwoStoredIdsThatDifferOnlyInLetterCaseAreToldApart()
	{
		$authenticator = new SoftwareAuthenticator(-7);
		$id = Base64Url::encode($authenticator->getCredentialId());
		$letter = strcspn($id, 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ');
		self::assertLessThan(strlen($id) - 1, $letter, 'the fixture ID has a letter before its last character');
		$twin = substr_replace($id, ctype_upper($id[$letter]) ? strtolower($id[$letter]) : strtoupper($id[$letter]), $letter, 1);
		self::assertSame(16, strlen(Base64Url::decode($twin)));
		$this->plantPasskey($this->other, self::JOINED + 1, array('passkey_credential_hash' => hash('sha256', Base64Url::decode($twin)), 'passkey_credential_id' => $twin));
		$passkey = $this->enrol($this->passkeys(), $this->member, $authenticator, 'Phone');

		self::assertSame(self::described($passkey), self::described($this->signIn($this->passkeys(), $authenticator)));
	}

	public function testAnAnswerFromAnotherOriginIsRefusedAtSignIn()
	{
		$authenticator = new SoftwareAuthenticator(-7);
		$this->enrol($this->passkeys(), $this->member, $authenticator, 'Phone');

		$this->assertSignInRefused($this->passkeys(), $authenticator, 'response', array(), 'https://www.example.org');
		$this->assertSignInRefused($this->passkeys(), $authenticator, 'response', array(), 'https://example.org:8443');
	}

	public function testATamperedSignatureIsRefused()
	{
		$authenticator = new SoftwareAuthenticator(-7);
		$this->enrol($this->passkeys(), $this->member, $authenticator, 'Phone');

		$this->assertSignInRefused($this->passkeys(), $authenticator, 'response', array('signature' => Random::bytes(70)));
	}

	public function testAnAnswerThatDoesNotParseIsRefused()
	{
		$passkeys = $this->passkeys();

		foreach(array('', 'null', '{"not":"an answer"}', '[') as $response)
		{
			$ceremony = $passkeys->beginSignIn();

			$this->assertRefused('response', function () use ($passkeys, $ceremony, $response)
			{
				$passkeys->verifySignIn($ceremony->getTicket(), $response);
			}, var_export($response, true));
		}
	}

	public function testAnOversizedSignInAnswerIsRefusedBeforeItIsParsed()
	{
		$authenticator = new SoftwareAuthenticator(-7);
		$this->enrol($this->passkeys(), $this->member, $authenticator, 'Phone');
		$passkeys = $this->passkeys();
		$ceremony = $passkeys->beginSignIn();
		$response = self::answerToSignIn($ceremony, $authenticator);
		json_decode('[]');

		$this->assertRefused('response', function () use ($passkeys, $ceremony, $response)
		{
			$passkeys->verifySignIn($ceremony->getTicket(), str_pad($response, 65537));
		});
		self::assertSame(JSON_ERROR_NONE, json_last_error(), 'the answer was refused before it was parsed');
		self::assertSame($this->member, $passkeys->verifySignIn($ceremony->getTicket(), str_pad($response, 65536))->getUserId());
	}

	public function testATicketThatDoesNotOpenForASignInIsRefused()
	{
		$authenticator = new SoftwareAuthenticator(-7);
		$this->enrol($this->passkeys(), $this->member, $authenticator, 'Phone');
		$passkeys = $this->passkeys();
		$ceremony = $passkeys->beginSignIn();
		$ticket = $ceremony->getTicket();
		$tickets = array(
			'expired'      => $this->reseal($ceremony, array(), -1),
			'for adding'   => $this->reseal($ceremony, array('p' => 'register')),
			'tampered'     => substr($ticket, 0, -2).('A' === substr($ticket, -2, 1) ? 'B' : 'A').substr($ticket, -1),
			'no challenge' => $this->reseal($ceremony, array('c' => null)),
			'empty'        => '',
		);

		foreach($tickets as $fault => $refused)
		{
			$this->assertRefused('ticket', function () use ($passkeys, $refused, $ceremony, $authenticator)
			{
				$passkeys->verifySignIn($refused, self::answerToSignIn($ceremony, $authenticator));
			}, $fault);
		}

		self::assertSame($this->member, $passkeys->verifySignIn($ticket, self::answerToSignIn($ceremony, $authenticator))->getUserId());
	}

	public function testASignInTicketDoesNotFinishAddingAPasskey()
	{
		$passkeys = $this->passkeys();
		$adding = $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');
		$signIn = $passkeys->beginSignIn();

		$this->assertRefused('ticket', function () use ($passkeys, $signIn, $adding)
		{
			$this->finishWithTicket($passkeys, $signIn->getTicket(), $adding, $this->member, new SoftwareAuthenticator(-7));
		});
	}

	public function testTheSamePostSentTwiceIsRefusedTheSecondTimeForASyncedPasskey()
	{
		$authenticator = new SoftwareAuthenticator(-7, array('backupEligible' => true, 'backedUp' => true));
		$this->enrol($this->passkeys(), $this->member, $authenticator, 'Phone');
		$passkeys = $this->passkeys();
		$ceremony = $passkeys->beginSignIn();
		$response = self::answerToSignIn($ceremony, $authenticator);

		self::assertSame($this->member, $passkeys->verifySignIn($ceremony->getTicket(), $response)->getUserId());
		$this->assertRefused('ticket', function () use ($passkeys, $ceremony, $response)
		{
			$passkeys->verifySignIn($ceremony->getTicket(), $response);
		});
	}

	public function testARefusedSignInStillSpendsTheTicket()
	{
		$authenticator = new SoftwareAuthenticator(-7);
		$this->enrol($this->passkeys(), $this->member, $authenticator, 'Phone');
		$passkeys = $this->passkeys();
		$ceremony = $passkeys->beginSignIn();

		$this->assertRefused('response', function () use ($passkeys, $ceremony, $authenticator)
		{
			$passkeys->verifySignIn($ceremony->getTicket(), self::answerToSignIn($ceremony, $authenticator, array('signature' => 'x')));
		});
		$this->assertRefused('ticket', function () use ($passkeys, $ceremony, $authenticator)
		{
			$passkeys->verifySignIn($ceremony->getTicket(), self::answerToSignIn($ceremony, $authenticator));
		});
	}

	public function testACountedPasskeyClaimsEachNewCount()
	{
		$authenticator = new SoftwareAuthenticator(-7, array('signCount' => 5));
		$passkey = $this->enrol($this->passkeys(), $this->member, $authenticator, 'Key');

		$this->signIn($this->passkeys(), $authenticator);
		self::assertSame('6', self::passkeyRow($passkey->getId())['passkey_sign_count']);
		$this->signIn($this->passkeys(), $authenticator);
		self::assertSame('7', self::passkeyRow($passkey->getId())['passkey_sign_count']);
	}

	public function testACountThatDoesNotAdvanceIsRefusedForAPasskeyThatIsNotSynced()
	{
		$authenticator = new SoftwareAuthenticator(-7, array('signCount' => 5));
		$passkey = $this->enrol($this->passkeys(), $this->member, $authenticator, 'Key');

		$this->assertSignInRefused($this->passkeys(), $authenticator, 'response', array('signCount' => 5));
		$this->assertSignInRefused($this->passkeys(), $authenticator, 'response', array('signCount' => 4));
		$this->assertSignInRefused($this->passkeys(), $authenticator, 'response', array('signCount' => 0));
		self::assertSame('5', self::passkeyRow($passkey->getId())['passkey_sign_count']);
	}

	public function testOfTwoAnswersVerifiedAgainstTheSameCountOnlyOneSignsIn()
	{
		$authenticator = new SoftwareAuthenticator(-7, array('signCount' => 5));
		$passkey = $this->enrol($this->passkeys(), $this->member, $authenticator, 'Key');
		$first = $this->passkeys();
		$firstCeremony = $first->beginSignIn();
		$firstResponse = self::answerToSignIn($firstCeremony, $authenticator);
		$firstSignedIn = null;
		$second = $this->passkeys(true, array(), false, null, 'Example & Co', new \Test\InterruptedConnection('passkey_credential_hash', function () use ($first, $firstCeremony, $firstResponse, &$firstSignedIn)
		{
			$firstSignedIn = $first->verifySignIn($firstCeremony->getTicket(), $firstResponse);
		}));
		$secondCeremony = $second->beginSignIn();
		$secondResponse = self::answerToSignIn($secondCeremony, $authenticator);

		$this->assertRefused('response', function () use ($second, $secondCeremony, $secondResponse)
		{
			$second->verifySignIn($secondCeremony->getTicket(), $secondResponse);
		}, 'the answer read the count the other then claimed');
		self::assertInstanceOf('e107\Passkey\Passkey', $firstSignedIn, 'the other answer ran in between');
		self::assertSame($passkey->getId(), $firstSignedIn->getId());
		self::assertSame('6', self::passkeyRow($passkey->getId())['passkey_sign_count']);
	}

	public function testAPasskeyWithoutACounterSignsInTwiceInARow()
	{
		$authenticator = new SoftwareAuthenticator(-7);
		$passkey = $this->enrol($this->passkeys(), $this->member, $authenticator, 'Key');

		self::assertSame($passkey->getId(), $this->signIn($this->passkeys(), $authenticator)->getId());
		self::assertSame($passkey->getId(), $this->signIn($this->passkeys(), $authenticator)->getId());
		self::assertSame('0', self::passkeyRow($passkey->getId())['passkey_sign_count']);
	}

	public function testASyncedPasskeysCountIsNeitherCheckedNorClaimed()
	{
		$authenticator = new SoftwareAuthenticator(-7, array('signCount' => 5, 'backupEligible' => true));
		$passkey = $this->enrol($this->passkeys(), $this->member, $authenticator, 'Key');

		self::assertSame($passkey->getId(), $this->signIn($this->passkeys(), $authenticator, array('signCount' => 3))->getId());
		self::assertSame($passkey->getId(), $this->signIn($this->passkeys(), $authenticator)->getId());
		self::assertSame('5', self::passkeyRow($passkey->getId())['passkey_sign_count']);
	}

	public function testAPasskeyOfAnAccountThatJoinedLaterUnderTheSameIdIsRefused()
	{
		$authenticator = new SoftwareAuthenticator(-7);
		$this->enrol($this->passkeys(), $this->member, $authenticator, 'Phone');
		\e107::getDb()->createQueryBuilder()->update('user')->set('user_join', self::JOINED + 500)->where('user_id', $this->member)->execute();

		$this->assertSignInRefused($this->passkeys(), $authenticator, 'account');
	}

	public function testAPasskeyOfAnAccountThatIsGoneIsRefused()
	{
		$authenticator = new SoftwareAuthenticator(-7);
		$this->enrol($this->passkeys(), $this->member, $authenticator, 'Phone');
		\e107::getDb()->createQueryBuilder()->delete('user')->where('user_id', $this->member)->execute();

		$this->assertSignInRefused($this->passkeys(), $authenticator, 'account');
	}

	public function testAnAccountWithNoJoinTimeIsSignedInByItsIdAlone()
	{
		\e107::getDb()->createQueryBuilder()->update('user')->set('user_join', 0)->where('user_id', $this->member)->execute();
		$authenticator = new SoftwareAuthenticator(-7);
		$this->enrol($this->passkeys(), $this->member, $authenticator, 'Phone');

		self::assertSame($this->member, $this->signIn($this->passkeys(), $authenticator)->getUserId());
	}

	public function testAStoredPasskeyThatCannotBeReadIsRefused()
	{
		$corruptions = array(
			'storage'  => array(
				array('passkey_user_handle' => ''),
				array('passkey_user_handle' => '%% not a handle %%'),
				array('passkey_public_key' => ''),
				array('passkey_public_key' => '%% not a key %%'),
				array('passkey_algorithm' => -8),
				array('passkey_backup_eligible' => 2),
			),
			'response' => array(
				array('passkey_public_key' => Base64Url::encode('not a COSE key')),
				array('passkey_algorithm' => -257),
				array('passkey_backup_eligible' => 1),
			),
		);

		foreach($corruptions as $reason => $changes)
		{
			foreach($changes as $columns)
			{
				$authenticator = new SoftwareAuthenticator(-7);
				$passkey = $this->enrol($this->passkeys(), $this->member, $authenticator, 'Phone');
				\e107::getDb()->createQueryBuilder()->update('passkey')->values($columns)->where('passkey_id', $passkey->getId())->execute();

				$this->assertSignInRefused($this->passkeys(), $authenticator, $reason, array(), 'https://example.org', var_export($columns, true));
				$this->passkeys()->forgetAccount($this->member);
			}
		}
	}

	public function testRecordUseStoresTheTimeOfThatPasskeyAlone()
	{
		$authenticator = new SoftwareAuthenticator(-7);
		$used = $this->enrol($this->passkeys(), $this->member, $authenticator, 'Phone');
		$unused = $this->enrol($this->passkeys(), $this->member, new SoftwareAuthenticator(-7), 'Laptop');
		$passkeys = $this->passkeys();

		$passkeys->recordUse($this->signIn($passkeys, $authenticator));

		self::assertSame(array(self::NOW, 0), array_map(function (Passkey $passkey)
		{
			return $passkey->getLastUsed();
		}, $passkeys->getPasskeysOf($this->member)));
		self::assertSame(array($used->getId(), $unused->getId()), array_map(function (Passkey $passkey)
		{
			return $passkey->getId();
		}, $passkeys->getPasskeysOf($this->member)));
	}

	public function testOnlyARefusedTicketIsATicketFault()
	{
		foreach(array('unavailable', 'account', 'ticket', 'name', 'cap', 'response', 'duplicate', 'storage', 'required') as $reason)
		{
			self::assertSame('ticket' === $reason, (new Refusal($reason))->isTicketFault(), $reason);
		}
	}

	public function testAWronglyTypedArgumentIsRefused()
	{
		$passkeys = $this->passkeys();
		$calls = array(
			function () use ($passkeys) { $passkeys->getPasskeysOf((string) $this->member); },
			function () use ($passkeys) { $passkeys->getPasskeysOf(0); },
			function () use ($passkeys) { $passkeys->beginRegistration($this->member, null, 'Member', self::KEY, 'Phone'); },
			function () use ($passkeys) { $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', '', 'Phone'); },
			function () use ($passkeys) { $passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, array('Phone')); },
			function () use ($passkeys) { $passkeys->finishRegistration(array(), '{}', $this->member, self::KEY); },
			function () use ($passkeys) { $passkeys->finishRegistration('ticket', array('{}'), $this->member, self::KEY); },
			function () use ($passkeys) { $passkeys->verifySignIn(array(), '{}'); },
			function () use ($passkeys) { $passkeys->verifySignIn('ticket', null); },
			function () use ($passkeys) { $passkeys->rename($this->member, '1', 'Phone'); },
			function () use ($passkeys) { $passkeys->remove($this->member, 1.0); },
			function () use ($passkeys) { $passkeys->forgetAccount(-1); },
			function () use ($passkeys) { $passkeys->removeAllByAdmin((string) $this->member); },
			function () use ($passkeys) { $passkeys->removeAllByAdmin(0); },
			function () use ($passkeys) { $passkeys->getAccountsWithPasskeys(array($this->member, (string) $this->other)); },
			function () use ($passkeys) { $passkeys->getAccountsWithPasskeys(array(0)); },
			function () use ($passkeys) { $passkeys->getAccountsWithPasskeys($this->member); },
			function () use ($passkeys) { $passkeys->isRequiredFor((string) $this->member); },
			function () use ($passkeys) { $passkeys->requireFor(0); },
			function () use ($passkeys) { $passkeys->stopRequiringFor(1.0); },
			function () { $this->passkeys(1); },
			function () { $this->passkeys(true, array(Passkeys::OBSTACLE_TABLE))->getObstacles(); },
			function () { $this->passkeys(false, array(null))->getObstacles(); },
			function () { (new Passkeys(\e107::getDb(), \e107::getSealedToken('passkey'), true, function () { return Passkeys::OBSTACLE_OPENSSL; }, null, 'Example', 'time', 'time'))->getObstacles(); },
			function () { new Passkeys(\e107::getDb(), \e107::getSealedToken('passkey'), true, 'time', 'example.org', 'Example', 'time', 'time'); },
			function () { new Refusal('because'); },
		);

		self::assertEachRefusedAsAnInvalidArgument($calls);
	}

	/**
	 * @param string $read what the SQL of the read holds
	 * @param callable $interruption run once, straight after the first such read
	 * @return Passkeys
	 */
	private function passkeysInterruptedAfterReading($read, callable $interruption)
	{
		return $this->passkeys(true, array(), false, null, 'Example & Co', new \Test\InterruptedConnection($read, $interruption));
	}

	/**
	 * @param bool $switchedOn
	 * @param string[] $obstacles told when first asked for, which counts in $asked
	 * @param RelyingParty|null|false $relyingParty false for example.org's
	 * @param callable|null $announce null to record each announcement
	 * @param string $siteName
	 * @param \e107\Database\ConnectionInterface|null $db null for the default connection
	 * @return Passkeys
	 */
	private function passkeys($switchedOn = true, array $obstacles = array(), $relyingParty = false, $announce = null, $siteName = 'Example & Co', $db = null)
	{
		return new Passkeys(
			null === $db ? \e107::getDb() : $db,
			\e107::getSealedToken('passkey'),
			$switchedOn,
			function () use ($obstacles)
			{
				$this->asked++;

				return $obstacles;
			},
			false === $relyingParty ? new RelyingParty('example.org', array('https://example.org')) : $relyingParty,
			$siteName,
			function ()
			{
				return PasskeysTest::NOW;
			},
			null !== $announce ? $announce : function ($event, $accountId, $passkey = null)
			{
				$this->announced[] = array($event, $accountId, $passkey);
			}
		);
	}

	/**
	 * @param array<string, mixed> $claims a ticket's
	 * @return int how many times the ticket is marked spent
	 */
	private static function markersOf(array $claims)
	{
		return (int) \e107::getDb()->createQueryBuilder()->from('tmp')->where('tmp_ip', 'pk'.$claims['jti'])->count();
	}

	/**
	 * {@see PasskeyFixtures::examplePasskeys()} on a passkey handle that has forgotten which tables it saw, as on a request's first use of it.
	 *
	 * @param bool $available
	 * @param bool $switchedOn
	 * @param string[] $told
	 * @return Passkeys
	 */
	private function examplePasskeysLookingAfresh($available, $switchedOn = true, array $told = array())
	{
		\e107::getDb('passkey')->resetTableList();

		return $this->examplePasskeys($available, $switchedOn, $told);
	}

	/**
	 * @param Passkey[] $passkeys
	 * @return int[] their ids, in their order
	 */
	private static function idsOf(array $passkeys)
	{
		return array_map(function (Passkey $passkey)
		{
			return $passkey->getId();
		}, $passkeys);
	}

	/**
	 * @param Passkeys $passkeys
	 * @param Ceremony $ceremony
	 * @param int $userId the account that finishes it
	 * @param SoftwareAuthenticator $authenticator
	 * @return Passkey
	 */
	private function finish(Passkeys $passkeys, Ceremony $ceremony, $userId, SoftwareAuthenticator $authenticator)
	{
		return $this->finishWithTicket($passkeys, $ceremony->getTicket(), $ceremony, $userId, $authenticator);
	}

	/**
	 * @param Passkeys $passkeys
	 * @param string $ticket
	 * @param Ceremony $ceremony whose options the authenticator answers
	 * @param int $userId
	 * @param SoftwareAuthenticator $authenticator
	 * @return Passkey
	 */
	private function finishWithTicket(Passkeys $passkeys, $ticket, Ceremony $ceremony, $userId, SoftwareAuthenticator $authenticator)
	{
		return $this->finishWithAnswer($passkeys, $ticket, $ceremony, $userId, self::KEY, $authenticator);
	}

	/**
	 * @param Passkeys $passkeys
	 * @param SoftwareAuthenticator $authenticator
	 * @param array $tamper as {@see SoftwareAuthenticator::get()} takes it
	 * @param string $origin where the browser says it was
	 * @return Passkey
	 */
	private function signIn(Passkeys $passkeys, SoftwareAuthenticator $authenticator, array $tamper = array(), $origin = 'https://example.org')
	{
		$ceremony = $passkeys->beginSignIn();

		return $passkeys->verifySignIn($ceremony->getTicket(), self::answerToSignIn($ceremony, $authenticator, $tamper, $origin));
	}

	/**
	 * @param Passkeys $passkeys
	 * @param SoftwareAuthenticator $authenticator
	 * @param string $reason
	 * @param array $tamper
	 * @param string $origin
	 * @param string $message
	 * @return void
	 */
	private function assertSignInRefused(Passkeys $passkeys, SoftwareAuthenticator $authenticator, $reason, array $tamper = array(), $origin = 'https://example.org', $message = '')
	{
		$this->assertRefused($reason, function () use ($passkeys, $authenticator, $tamper, $origin)
		{
			$this->signIn($passkeys, $authenticator, $tamper, $origin);
		}, $message);
	}

	/**
	 * @param string $name
	 * @return void
	 */
	private function assertNameRefused($name)
	{
		$passkeys = $this->passkeys();
		self::assertTrue($passkeys->isAvailable());
		$queries = \e107::getDb()->queryCount();

		$this->assertRefused('name', function () use ($passkeys, $name)
		{
			$passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, $name);
		}, var_export($name, true));
		self::assertSame($queries, \e107::getDb()->queryCount(), 'refused before anything was read');
	}

	/**
	 * @param Passkeys $passkeys
	 * @return void
	 */
	private function assertUnavailable(Passkeys $passkeys)
	{
		self::assertFalse($passkeys->isAvailable());

		$this->assertRefused('unavailable', function () use ($passkeys)
		{
			$passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, 'Phone');
		});

		$this->assertRefused('unavailable', function () use ($passkeys)
		{
			$passkeys->beginRegistration($this->member, 'passkeys_member', 'Member', self::KEY, '');
		}, 'a refused name');

		$this->assertRefused('unavailable', function () use ($passkeys)
		{
			$passkeys->finishRegistration('a ticket', '{}', $this->member, self::KEY);
		});

		$this->assertRefused('unavailable', function () use ($passkeys)
		{
			$passkeys->beginSignIn();
		});

		$this->assertRefused('unavailable', function () use ($passkeys)
		{
			$passkeys->verifySignIn('a ticket', '{}');
		});
	}

	/**
	 * @param Ceremony $ceremony
	 * @param array<string, mixed> $changes claims to seal in place of the ceremony ticket's own; null takes one out
	 * @param int $lifetime
	 * @return string a ticket for the same ceremony
	 */
	private function reseal(Ceremony $ceremony, array $changes, $lifetime = 600)
	{
		$claims = array_diff_key(\e107::getSealedToken('passkey')->open($ceremony->getTicket()), array_flip(array('iss', 'iat', 'nbf', 'exp', 'jti')));

		return \e107::getSealedToken('passkey')->seal(array_filter($changes + $claims, function ($claim)
		{
			return $claim !== null;
		}), $lifetime);
	}

	/**
	 * @param Passkeys $passkeys
	 * @param Ceremony $ceremony
	 * @param string $claim
	 * @param array $values each sealed in its turn in place of the ticket's own, null to leave the claim out
	 * @return void
	 */
	private function assertEachResealedTicketRefused(Passkeys $passkeys, Ceremony $ceremony, $claim, array $values)
	{
		foreach($values as $value)
		{
			$ticket = $this->reseal($ceremony, array($claim => $value));

			$this->assertRefused('ticket', function () use ($passkeys, $ticket, $ceremony)
			{
				$this->finishWithTicket($passkeys, $ticket, $ceremony, $this->member, new SoftwareAuthenticator(-7));
			}, $claim.' '.var_export($value, true));
		}
	}

	/**
	 * @param int $codePoint
	 * @return string the character in UTF-8
	 */
	private static function character($codePoint)
	{
		return mb_convert_encoding(pack('N', $codePoint), 'UTF-8', 'UTF-32BE');
	}

	/**
	 * @param Passkey $passkey
	 * @return array what its getters read, in their order
	 */
	private static function described(Passkey $passkey)
	{
		return array($passkey->getId(), $passkey->getUserId(), $passkey->getName(), $passkey->getCreated(), $passkey->getLastUsed(), $passkey->getRelyingPartyId());
	}

	/**
	 * @return array[] each announcement with the Passkey as its getters read
	 */
	private function announcements()
	{
		return array_map(function (array $announcement)
		{
			return array($announcement[0], $announcement[1], self::described($announcement[2]));
		}, $this->announced);
	}
}
