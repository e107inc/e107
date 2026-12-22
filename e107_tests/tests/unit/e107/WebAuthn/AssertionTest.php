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

class AssertionTest extends \Test\Unit
{
	const RP_ID = WebAuthnVectors::SPEC_RP_ID;

	const ORIGIN = WebAuthnVectors::SPEC_ORIGIN;

	const CREATED = 'oxd7dBSOxLE0Vb1uLMYn0w8y2Zvc2Hhsj-L5wpHakmk';

	const CHALLENGE = 'Z3VD0TDlyJxD0z4hpH5jUc5NQZOp1E2DUi8n2Ax04XU';

	const USER_HANDLE = "\x8e\x01\x5c\xa7user-handle";

	public function testAcceptsChromesAssertions()
	{
		foreach(array('es256', 'rs256', 'es256-backup-eligible-backed-up', 'es256-backup-eligible-then-backed-up') as $name)
		{
			$capture = WebAuthnVectors::chrome($name);
			$relyingParty = WebAuthnVectors::chromeRelyingParty($capture);
			$credential = Registration::fromJson(json_encode($capture->registration->response))->verify($relyingParty, $capture->registration->challenge);

			foreach($capture->authentications as $number => $authentication)
			{
				$assertion = Assertion::fromJson(json_encode($authentication->response));
				$signCount = $assertion->verify($relyingParty, $authentication->challenge, $credential, SoftwareAuthenticator::fromBase64url($capture->userHandle));

				$this->assertSame($credential->getId(), $assertion->getCredentialId(), $name . ' ' . $number);
				$this->assertSame($credential->getSignCount() + 1, $signCount, $name . ' ' . $number);

				$credential = self::withSignCount($credential, $signCount);
			}
		}
	}

	public function testAcceptsABackupStateThatChangedSinceRegistration()
	{
		$capture = WebAuthnVectors::chrome('es256-backup-eligible-then-backed-up');
		$relyingParty = WebAuthnVectors::chromeRelyingParty($capture);
		$credential = Registration::fromJson(json_encode($capture->registration->response))->verify($relyingParty, $capture->registration->challenge);
		$flags = array();

		foreach($capture->authentications as $authentication)
		{
			$flags[] = ord((string) substr(SoftwareAuthenticator::fromBase64url($authentication->response->response->authenticatorData), 32, 1));
			$signCount = Assertion::fromJson(json_encode($authentication->response))
				->verify($relyingParty, $authentication->challenge, $credential, SoftwareAuthenticator::fromBase64url($capture->userHandle));
			$credential = self::withSignCount($credential, $signCount);
		}

		$this->assertSame(array(0x0d, 0x0d, 0x1d), $flags, 'BS was set by the third sign-in only');
		$this->assertTrue($credential->isBackupEligible());
	}

	public function testAcceptsTheSpecificationsAssertions()
	{
		foreach(array('16.7', '16.13') as $section)
		{
			$credential = Registration::fromJson(WebAuthnVectors::specRegistration($section))
				->verify(WebAuthnVectors::specRelyingParty(), WebAuthnVectors::specChallenge($section, 'registration'));
			$assertion = Assertion::fromJson(WebAuthnVectors::specAssertion($section, self::USER_HANDLE));

			$this->assertSame(0, $assertion->verify(WebAuthnVectors::specRelyingParty(), WebAuthnVectors::specChallenge($section, 'authentication'), $credential, self::USER_HANDLE), $section);
		}
	}

	public function testAcceptsTheSpecificationsAssertionWithA1023ByteCredentialId()
	{
		$vector = WebAuthnVectors::spec('16.6');
		$attestation = CborDecoder::decode(hex2bin($vector['registration']['attestationObject']));
		$registered = AuthenticatorData::fromBytes($attestation->get('authData')->getBytes());
		$credential = new Credential($registered->getCredentialId(), $registered->getPublicKey()->getBytes(), -7, 0, true);
		$assertion = Assertion::fromJson(WebAuthnVectors::specAssertion('16.6', self::USER_HANDLE));

		$this->assertSame(1023, strlen($assertion->getCredentialId()));
		$this->assertSame(0, $assertion->verify(WebAuthnVectors::specRelyingParty(), WebAuthnVectors::specChallenge('16.6', 'authentication'), $credential, self::USER_HANDLE));
	}

	public function testRoundTripsBothAlgorithms()
	{
		foreach(array(-7, -257) as $algorithm)
		{
			list($authenticator, $credential) = self::registered(array('signCount' => 1), $algorithm);
			$first = $authenticator->get(self::RP_ID, self::ORIGIN, self::CHALLENGE);
			$second = $authenticator->get(self::RP_ID, self::ORIGIN, self::CHALLENGE);

			$this->assertSame(2, Assertion::fromJson($first)->verify(WebAuthnVectors::specRelyingParty(), self::CHALLENGE, $credential, self::USER_HANDLE), $algorithm . ' first');
			$this->assertSame(3, Assertion::fromJson($second)->verify(WebAuthnVectors::specRelyingParty(), self::CHALLENGE, self::withSignCount($credential, 2), self::USER_HANDLE), $algorithm . ' second');
		}
	}

	public function testRefusesACredentialOtherThanTheOneItNames()
	{
		list($authenticator, $credential) = self::registered();
		$other = new Credential('other', $credential->getPublicKey(), -7, 0, false);

		$this->assertSame('credential-mismatch', self::refusalOf($authenticator->get(self::RP_ID, self::ORIGIN, self::CHALLENGE), $other));
	}

	public function testRefusesTheOtherCeremonysType()
	{
		$this->assertSame('accepted', self::refusal());
		$this->assertSame('client-data-type', self::refusal(array('clientData' => array('type' => 'webauthn.create'))));
	}

	public function testRefusesAnotherChallenge()
	{
		$this->assertSame('challenge', self::refusal(array('clientData' => array('challenge' => self::CREATED))), 'the registration challenge');
		$this->assertSame('challenge', self::refusal(array('clientData' => array('challenge' => 'z3VD0TDlyJxD0z4hpH5jUc5NQZOp1E2DUi8n2Ax04XU'))), 'one letter in another case');
	}

	public function testRefusesAnotherOrigin()
	{
		foreach(array('https://evil.example', 'https://example.org:8443', 'http://example.org', 'https://sub.example.org', 'https://EXAMPLE.org') as $origin)
		{
			$this->assertSame('origin', self::refusal(array('clientData' => array('origin' => $origin))), $origin);
		}
	}

	public function testRefusesAnotherRpIdHash()
	{
		$this->assertSame('rp-id-hash', self::refusal(array('rpId' => 'evil.example')));
		$this->assertSame('rp-id-hash', self::refusal(array('rpId' => 'org')));
	}

	public function testRefusesWithoutUserPresence()
	{
		$this->assertSame('user-presence', self::refusal(array('flags' => SoftwareAuthenticator::UV)));
	}

	public function testRefusesWithoutUserVerification()
	{
		$this->assertSame('user-verification', self::refusal(array('flags' => SoftwareAuthenticator::UP)));
	}

	public function testRefusesAttestedCredentialData()
	{
		list($authenticator, $credential) = self::registered();
		$id = $authenticator->getCredentialId();
		$attested = hash('sha256', self::RP_ID, true) . chr(SoftwareAuthenticator::UP | SoftwareAuthenticator::UV | SoftwareAuthenticator::AT) . "\0\0\0\0"
			. str_repeat("\0", 16) . pack('n', strlen($id)) . $id . $authenticator->getPublicKey();
		$json = $authenticator->get(self::RP_ID, self::ORIGIN, self::CHALLENGE, array('authenticatorData' => $attested));

		$this->assertSame('attested-data', self::refusalOf($json, $credential));
	}

	public function testRefusesBackedUpWithoutBackupEligible()
	{
		$this->assertSame('backup-state', self::refusal(array('flags' => SoftwareAuthenticator::UP | SoftwareAuthenticator::UV | SoftwareAuthenticator::BS)));
	}

	public function testRefusesABackupEligibilityOtherThanTheStoredOne()
	{
		$this->assertSame('backup-eligibility', self::refusal(array('flags' => SoftwareAuthenticator::UP | SoftwareAuthenticator::UV | SoftwareAuthenticator::BE)));
		$this->assertSame('backup-eligibility', self::refusal(array('flags' => SoftwareAuthenticator::UP | SoftwareAuthenticator::UV), array('backupEligible' => true)));
	}

	public function testRefusesAnAbsentOrDifferentUserHandle()
	{
		$handles = array('absent' => null, 'empty' => '', 'another' => 'another-user', 'a prefix' => substr(self::USER_HANDLE, 0, -1), 'longer' => self::USER_HANDLE . "\0");

		foreach($handles as $name => $handle)
		{
			$this->assertSame('user-handle', self::refusal(array('userHandle' => $handle)), $name);
		}
	}

	public function testRefusesAStoredKeyThatCannotBeRead()
	{
		list($authenticator, $credential) = self::registered();
		$garbled = new Credential($credential->getId(), 'garbage', -7, 0, false);
		$mislabelled = new Credential($credential->getId(), $credential->getPublicKey(), -257, 0, false);

		$this->assertSame('stored-key', self::refusalOf($authenticator->get(self::RP_ID, self::ORIGIN, self::CHALLENGE), $garbled));
		$this->assertSame('stored-key', self::refusalOf($authenticator->get(self::RP_ID, self::ORIGIN, self::CHALLENGE), $mislabelled));
	}

	public function testRefusesABadSignature()
	{
		list($authenticator, $credential) = self::registered();
		$elsewhere = json_decode($authenticator->get(self::RP_ID, self::ORIGIN, self::CREATED));
		$stranger = new SoftwareAuthenticator();
		$stranger->create(self::RP_ID, self::ORIGIN, self::CREATED, self::USER_HANDLE);
		$forged = json_decode($stranger->get(self::RP_ID, self::ORIGIN, self::CHALLENGE));

		$signatures = array(
			'one made for another challenge' => SoftwareAuthenticator::fromBase64url($elsewhere->response->signature),
			"another key's"                  => SoftwareAuthenticator::fromBase64url($forged->response->signature),
			'empty'                          => '',
			'not DER'                        => str_repeat("\x30", 70),
		);

		foreach($signatures as $name => $signature)
		{
			$json = $authenticator->get(self::RP_ID, self::ORIGIN, self::CHALLENGE, array('signature' => $signature));

			$this->assertSame('signature', self::refusalOf($json, $credential), $name);
		}
	}

	public function testRefusesADeeplyNestedSignatureWithinAMegabyte()
	{
		list($authenticator, $credential) = self::registered();
		$json = $authenticator->get(self::RP_ID, self::ORIGIN, self::CHALLENGE, array('signature' => str_repeat("\x30\x80", 10240)));

		if(function_exists('memory_reset_peak_usage'))
		{
			memory_reset_peak_usage();
		}

		$before = memory_get_peak_usage();

		$this->assertSame('signature', self::refusalOf($json, $credential));
		$this->assertLessThan(1048576, memory_get_peak_usage() - $before);
	}

	public function testRefusesASignCountThatDoesNotAdvance()
	{
		foreach(array('the same' => 5, 'lower' => 4, 'zero' => 0) as $name => $sent)
		{
			$this->assertSame('sign-count', self::refusal(array('signCount' => $sent), array('signCount' => 5)), $name);
		}
	}

	public function testAcceptsASignCountThatAdvancesOrStaysAtZero()
	{
		list($authenticator, $credential) = self::registered(array('signCount' => 5));

		$this->assertSame(6, Assertion::fromJson($authenticator->get(self::RP_ID, self::ORIGIN, self::CHALLENGE))->verify(WebAuthnVectors::specRelyingParty(), self::CHALLENGE, $credential, self::USER_HANDLE));
		$this->assertSame(4294967295, Assertion::fromJson($authenticator->get(self::RP_ID, self::ORIGIN, self::CHALLENGE, array('signCount' => 4294967295)))->verify(WebAuthnVectors::specRelyingParty(), self::CHALLENGE, $credential, self::USER_HANDLE));

		list($authenticator, $credential) = self::registered();

		$this->assertSame(0, Assertion::fromJson($authenticator->get(self::RP_ID, self::ORIGIN, self::CHALLENGE))->verify(WebAuthnVectors::specRelyingParty(), self::CHALLENGE, $credential, self::USER_HANDLE));
		$this->assertSame(1, Assertion::fromJson($authenticator->get(self::RP_ID, self::ORIGIN, self::CHALLENGE, array('signCount' => 1)))->verify(WebAuthnVectors::specRelyingParty(), self::CHALLENGE, $credential, self::USER_HANDLE));
	}

	public function testIgnoresTheSignCountOfABackupEligiblePasskey()
	{
		list($authenticator, $credential) = self::registered(array('signCount' => 5, 'backupEligible' => true, 'backedUp' => true));

		foreach(array(5, 3, 0) as $sent)
		{
			$json = $authenticator->get(self::RP_ID, self::ORIGIN, self::CHALLENGE, array('signCount' => $sent));

			$this->assertSame($sent, Assertion::fromJson($json)->verify(WebAuthnVectors::specRelyingParty(), self::CHALLENGE, $credential, self::USER_HANDLE), 'sent ' . $sent);
		}
	}

	public function testRefusesACrossOriginCeremony()
	{
		$this->assertSame('cross-origin', WebAuthnRefusal::of(function() {
			Assertion::fromJson(WebAuthnVectors::specAssertion('16.4', self::USER_HANDLE));
		}));
		$this->assertSame('top-origin', self::refusal(array('clientData' => array('topOrigin' => 'https://example.com'))));
	}

	public function testChecksTheSignatureAfterEveryOtherRuleButTheSignCount()
	{
		$bad = array('signature' => str_repeat("\x30", 70));

		$this->assertSame('origin', self::refusal($bad + array('clientData' => array('origin' => 'https://evil.example'))));
		$this->assertSame('user-verification', self::refusal($bad + array('flags' => SoftwareAuthenticator::UP)));
		$this->assertSame('user-handle', self::refusal($bad + array('userHandle' => 'another-user')));
		$this->assertSame('signature', self::refusal($bad + array('signCount' => 1), array('signCount' => 5)), 'a forged answer never reads as a cloned key');

		list($authenticator, $credential) = self::registered();
		$other = new Credential('other', $credential->getPublicKey(), -7, 0, false);
		$json = $authenticator->get(self::RP_ID, self::ORIGIN, self::CHALLENGE, $bad + array('clientData' => array('origin' => 'https://evil.example')));

		$this->assertSame('credential-mismatch', self::refusalOf($json, $other));
	}

	public function testRefusesAMalformedAnswer()
	{
		$this->assertSame('response-member', self::refusal(array('json' => function($answer) {
			unset($answer->response->signature);
		})));
		$this->assertSame('authenticator-data-length', self::refusal(array('authenticatorData' => 'short')));
	}

	public function testRefusesWronglyTypedArguments()
	{
		list($authenticator, $credential) = self::registered();
		$assertion = Assertion::fromJson($authenticator->get(self::RP_ID, self::ORIGIN, self::CHALLENGE));
		$short = Assertion::fromJson($authenticator->get(self::RP_ID, self::ORIGIN, str_repeat('A', 20)));
		$calls = array(
			'JSON'              => function() { Assertion::fromJson(null); },
			'empty challenge'   => function() use ($assertion, $credential) { $assertion->verify(WebAuthnVectors::specRelyingParty(), '', $credential, self::USER_HANDLE); },
			'null challenge'    => function() use ($assertion, $credential) { $assertion->verify(WebAuthnVectors::specRelyingParty(), null, $credential, self::USER_HANDLE); },
			'15-byte challenge' => function() use ($short, $credential) { $short->verify(WebAuthnVectors::specRelyingParty(), str_repeat('A', 20), $credential, self::USER_HANDLE); },
			'empty user handle' => function() use ($assertion, $credential) { $assertion->verify(WebAuthnVectors::specRelyingParty(), self::CHALLENGE, $credential, ''); },
			'null user handle'  => function() use ($assertion, $credential) { $assertion->verify(WebAuthnVectors::specRelyingParty(), self::CHALLENGE, $credential, null); },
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
	 * @param Credential $credential
	 * @param int|float $signCount
	 * @return Credential the same passkey with a new stored count
	 */
	private static function withSignCount(Credential $credential, $signCount)
	{
		return new Credential($credential->getId(), $credential->getPublicKey(), $credential->getAlgorithm(), $signCount, $credential->isBackupEligible(), $credential->getTransports());
	}

	/**
	 * @param array $options
	 * @param int $algorithm
	 * @return array{0: SoftwareAuthenticator, 1: Credential}
	 */
	private static function registered(array $options = array(), $algorithm = -7)
	{
		$authenticator = new SoftwareAuthenticator($algorithm, $options);
		$credential = Registration::fromJson($authenticator->create(self::RP_ID, self::ORIGIN, self::CREATED, self::USER_HANDLE))->verify(WebAuthnVectors::specRelyingParty(), self::CREATED);

		return array($authenticator, $credential);
	}

	/**
	 * @param array $tamper for the get() answer
	 * @param array $options for the authenticator
	 * @return string
	 */
	private static function refusal(array $tamper = array(), array $options = array())
	{
		list($authenticator, $credential) = self::registered($options);

		return self::refusalOf($authenticator->get(self::RP_ID, self::ORIGIN, self::CHALLENGE, $tamper), $credential);
	}

	/**
	 * @param string $json
	 * @param Credential $credential
	 * @return string
	 */
	private static function refusalOf($json, Credential $credential)
	{
		return WebAuthnRefusal::of(function() use ($json, $credential) {
			Assertion::fromJson($json)->verify(WebAuthnVectors::specRelyingParty(), self::CHALLENGE, $credential, self::USER_HANDLE);
		});
	}
}
