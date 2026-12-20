<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\WebAuthn;

use InvalidArgumentException;
use Test\SoftwareAuthenticator;
use Test\WebAuthnRefusal;
use Test\WebAuthnVectors;

class ClientDataTest extends \Test\Unit
{
	const CHALLENGE = 'AMMPt4UxxGTStncdq417YDwBFi8vpIa-pw8oOuVW4TA';

	/** @var RelyingParty */
	private $relyingParty;

	public function _before()
	{
		$this->relyingParty = WebAuthnVectors::specRelyingParty();
	}

	public function testReadsTheSpecificationsClientData()
	{
		foreach(array('16.3', '16.6', '16.7') as $section)
		{
			$vector = WebAuthnVectors::spec($section);

			foreach(array('registration' => 'webauthn.create', 'authentication' => 'webauthn.get') as $ceremony => $type)
			{
				$bytes = hex2bin($vector[$ceremony]['clientDataJSON']);
				$clientData = ClientData::fromBytes($bytes);
				$clientData->verify($type, WebAuthnVectors::specChallenge($section, $ceremony), $this->relyingParty);

				$this->assertSame(hash('sha256', $bytes, true), $clientData->getHash(), $section . ' ' . $ceremony);
			}
		}
	}

	public function testHashesTheBytesExactlyAsReceived()
	{
		$tight = self::json(array());
		$loose = str_replace(',', ', ', $tight);

		$this->assertSame(hash('sha256', $tight, true), ClientData::fromBytes($tight)->getHash());
		$this->assertSame(hash('sha256', $loose, true), ClientData::fromBytes($loose)->getHash());
		$this->assertNotSame(ClientData::fromBytes($tight)->getHash(), ClientData::fromBytes($loose)->getHash());
	}

	public function testRefusesWhatIsNotAJsonObject()
	{
		$texts = array('', 'null', '[]', '"text"', '1', '{', "\xef\xbb\xbf" . self::json(array()), str_replace('example', "ex\xffample", self::json(array())));

		foreach($texts as $text)
		{
			$this->assertSame('client-data', $this->refusalOf($text), bin2hex($text));
		}
	}

	public function testTreatsAMemberNameStartingWithNulLikeAnyOther()
	{
		$this->assertSame('client-data', $this->refusalOf(json_encode(array("\0" => 1))), 'nothing else');
		$this->assertSame('accepted', $this->refusalOf(self::json(array("\0" => 1, "\0x" => array('y' => 1)))), 'beside the members read');
	}

	public function testRefusesATypeChallengeOrOriginThatIsNotAString()
	{
		foreach(array('type', 'challenge', 'origin') as $member)
		{
			foreach(array(null, 1, true, array('x')) as $value)
			{
				$this->assertSame('client-data', $this->refusalOf(self::json(array($member => $value))), $member . ' ' . json_encode($value));
			}

			$this->assertSame('client-data', $this->refusalOf(self::json(array($member => null), true)), $member . ' absent');
		}
	}

	public function testAdmitsOneNestedObject()
	{
		$text = self::json(array('tokenBinding' => array('status' => 'present', 'id' => 'AAAA')));

		$this->assertSame('accepted', $this->refusalOf($text));
	}

	public function testRefusesNestingDeeperThanOneObject()
	{
		$text = self::json(array('tokenBinding' => array('status' => array('deeper' => 'still'))));

		$this->assertSame('client-data', $this->refusalOf($text));
	}

	public function testRefusesCrossOriginTrue()
	{
		$this->assertSame('cross-origin', $this->refusalOf(self::json(array('crossOrigin' => true))));

		foreach(array('registration', 'authentication') as $ceremony)
		{
			$vector = WebAuthnVectors::spec('16.4');

			$this->assertSame('cross-origin', $this->refusalOf(hex2bin($vector[$ceremony]['clientDataJSON'])), '16.4 ' . $ceremony);
		}
	}

	public function testRefusesACrossOriginThatIsNotABoolean()
	{
		foreach(array('false', 0, 'true', 1, null, array()) as $value)
		{
			$this->assertSame('cross-origin', $this->refusalOf(self::json(array('crossOrigin' => $value))), json_encode($value));
		}
	}

	public function testAcceptsCrossOriginFalseOrAbsent()
	{
		$this->assertSame('accepted', $this->refusalOf(self::json(array('crossOrigin' => false))));
		$this->assertSame('accepted', $this->refusalOf(self::json(array('crossOrigin' => null), true)));
	}

	public function testRefusesTopOrigin()
	{
		foreach(array('https://example.com', 'https://example.org', null) as $value)
		{
			$this->assertSame('top-origin', $this->refusalOf(self::json(array('topOrigin' => $value))), json_encode($value));
		}

		$this->assertSame('top-origin', $this->refusalOf(self::json(array('crossOrigin' => null, 'topOrigin' => 'https://example.com'), true)), 'without crossOrigin');
	}

	public function testVerifyRefusesTheOtherCeremonysType()
	{
		$clientData = ClientData::fromBytes(self::json(array()));

		$this->assertSame('client-data-type', WebAuthnRefusal::of(function() use ($clientData) {
			$clientData->verify('webauthn.get', self::CHALLENGE, $this->relyingParty);
		}));

		$this->assertSame('client-data-type', $this->verifyRefusal(array('type' => 'payment.get')));
	}

	public function testVerifyRefusesAnotherChallenge()
	{
		foreach(array('BMMPt4UxxGTStncdq417YDwBFi8vpIa-pw8oOuVW4TA', 'ammpt4uxxgtstncdq417ydwbfi8vpia-pw8oouvw4ta', 'AMMPt4UxxGTStncdq417YDwBFi8vpIa-pw8oOuVW4T', 'AMMPt4UxxGTStncdq417YDwBFi8vpIa-pw8oOuVW4TA=', '') as $challenge)
		{
			$this->assertSame('challenge', $this->verifyRefusal(array('challenge' => $challenge)), $challenge);
		}
	}

	public function testVerifyRefusesAnOriginTheRelyingPartyDoesNotHave()
	{
		foreach(array('https://evil.example', 'https://Example.org', 'https://example.org/', 'http://example.org', 'https://sub.example.org') as $origin)
		{
			$this->assertSame('origin', $this->verifyRefusal(array('origin' => $origin)), $origin);
		}
	}

	public function testVerifyAcceptsTheMatchingAnswer()
	{
		$this->assertSame('accepted', $this->verifyRefusal(array()));
	}

	public function testVerifyAcceptsAnIssuedChallengeOf16Bytes()
	{
		$this->assertSame('accepted', WebAuthnRefusal::of($this->issuing(str_repeat('A', 22))));
	}

	public function testRefusesWronglyTypedArguments()
	{
		$clientData = ClientData::fromBytes(self::json(array()));
		$calls = array(
			'bytes'     => function() { ClientData::fromBytes(null); },
			'type'      => function() use ($clientData) { $clientData->verify(null, self::CHALLENGE, $this->relyingParty); },
			'challenge' => function() use ($clientData) { $clientData->verify('webauthn.create', null, $this->relyingParty); },
			'empty'     => function() use ($clientData) { $clientData->verify('webauthn.create', '', $this->relyingParty); },
			'15 bytes'  => $this->issuing(str_repeat('A', 20)),
			'padded'    => $this->issuing(self::CHALLENGE . '='),
			'+ and /'   => $this->issuing(strtr(self::CHALLENGE, '-', '+')),
		);

		foreach($calls as $name => $call)
		{
			try
			{
				$call();
				$this->fail($name . ' was taken');
			}
			catch(InvalidArgumentException $expected)
			{
				$this->assertNotSame('', $expected->getMessage(), $name);
			}
		}
	}

	/**
	 * @param array $members to set over a valid registration's client data
	 * @param bool $removeNulls whether a null member is left out rather than sent as null
	 * @return string
	 */
	private static function json(array $members, $removeNulls = false)
	{
		$data = array('type' => 'webauthn.create', 'challenge' => self::CHALLENGE, 'origin' => WebAuthnVectors::SPEC_ORIGIN, 'crossOrigin' => false);

		return json_encode($removeNulls ? SoftwareAuthenticator::changed($data, $members) : array_merge($data, $members), JSON_UNESCAPED_SLASHES);
	}

	/**
	 * @param string $challenge
	 * @return callable verifies client data that carries $challenge against $challenge as the one issued
	 */
	private function issuing($challenge)
	{
		$clientData = ClientData::fromBytes(self::json(array('challenge' => $challenge)));

		return function() use ($clientData, $challenge) {
			$clientData->verify('webauthn.create', $challenge, $this->relyingParty);
		};
	}

	/**
	 * @param string $bytes
	 * @return string
	 */
	private function refusalOf($bytes)
	{
		return WebAuthnRefusal::of(function() use ($bytes) {
			ClientData::fromBytes($bytes);
		});
	}

	/**
	 * @param array $members
	 * @return string
	 */
	private function verifyRefusal(array $members)
	{
		$clientData = ClientData::fromBytes(self::json($members));

		return WebAuthnRefusal::of(function() use ($clientData) {
			$clientData->verify('webauthn.create', self::CHALLENGE, $this->relyingParty);
		});
	}
}
