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

class RegistrationTest extends \Test\Unit
{
	const RP_ID = WebAuthnVectors::SPEC_RP_ID;

	const ORIGIN = WebAuthnVectors::SPEC_ORIGIN;

	const CHALLENGE = 'oxd7dBSOxLE0Vb1uLMYn0w8y2Zvc2Hhsj-L5wpHakmk';

	public function testOffersEs256ThenRs256()
	{
		$this->assertSame(array(-7, -257), Registration::ALGORITHMS);
	}

	public function testAcceptsTheSpecificationsRegistrations()
	{
		foreach(array('16.3' => -7, '16.7' => -7, '16.10' => -257, '16.13' => -7, '16.14' => -7) as $section => $algorithm)
		{
			$vector = WebAuthnVectors::spec($section);
			$credential = Registration::fromJson(WebAuthnVectors::specRegistration($section))
				->verify(WebAuthnVectors::specRelyingParty(), WebAuthnVectors::specChallenge($section, 'registration'));

			$this->assertSame($vector['registration']['credential_id'], bin2hex($credential->getId()), $section);
			$this->assertSame($algorithm, $credential->getAlgorithm(), $section);
			$this->assertSame(0, $credential->getSignCount(), $section);
			$this->assertTrue($credential->isBackupEligible(), $section);
			$this->assertSame(array(), $credential->getTransports(), $section);
			$this->assertNotFalse(strpos(hex2bin($vector['registration']['attestationObject']), $credential->getPublicKey()), $section);
		}
	}

	public function testAcceptsChromesRegistrations()
	{
		$expected = array(
			'es256'                                => array(-7, false),
			'rs256'                                => array(-257, false),
			'es256-backup-eligible-backed-up'      => array(-7, true),
			'es256-backup-eligible-then-backed-up' => array(-7, true),
		);

		foreach($expected as $name => $expect)
		{
			$capture = WebAuthnVectors::chrome($name);
			$response = $capture->registration->response;
			$credential = Registration::fromJson(json_encode($response))
				->verify(WebAuthnVectors::chromeRelyingParty($capture), $capture->registration->challenge);

			$this->assertSame($response->id, SoftwareAuthenticator::base64url($credential->getId()), $name);
			$this->assertSame($expect[0], $credential->getAlgorithm(), $name);
			$this->assertSame($response->response->publicKeyAlgorithm, $credential->getAlgorithm(), $name);
			$this->assertSame(1, $credential->getSignCount(), $name);
			$this->assertSame($expect[1], $credential->isBackupEligible(), $name);
			$this->assertSame(array('internal'), $credential->getTransports(), $name);
			$this->assertSame(SoftwareAuthenticator::fromBase64url($response->response->publicKey), self::subjectPublicKeyInfo($credential), $name);
		}
	}

	public function testRoundTripsBothAlgorithms()
	{
		foreach(array(-7, -257) as $algorithm)
		{
			$authenticator = new SoftwareAuthenticator($algorithm, array('backupEligible' => true, 'backedUp' => true, 'signCount' => 41, 'transports' => array('hybrid', 'internal')));
			$credential = Registration::fromJson($authenticator->create(self::RP_ID, self::ORIGIN, self::CHALLENGE, 'handle'))
				->verify(WebAuthnVectors::specRelyingParty(), self::CHALLENGE);

			$this->assertSame($authenticator->getCredentialId(), $credential->getId(), $algorithm);
			$this->assertSame($authenticator->getPublicKey(), $credential->getPublicKey(), $algorithm);
			$this->assertSame($algorithm, $credential->getAlgorithm(), $algorithm);
			$this->assertSame(41, $credential->getSignCount(), $algorithm);
			$this->assertTrue($credential->isBackupEligible(), $algorithm);
			$this->assertSame(array('hybrid', 'internal'), $credential->getTransports(), $algorithm);
		}
	}

	public function testRefusesTheOtherCeremonysType()
	{
		$this->assertSame('accepted', self::refusal());
		$this->assertSame('client-data-type', self::refusal(array('clientData' => array('type' => 'webauthn.get'))));
	}

	public function testRefusesAnotherChallenge()
	{
		$this->assertSame('challenge', self::refusal(array(), array(), 'pxd7dBSOxLE0Vb1uLMYn0w8y2Zvc2Hhsj-L5wpHakmk'));
		$this->assertSame('challenge', self::refusal(array('clientData' => array('challenge' => 'pxd7dBSOxLE0Vb1uLMYn0w8y2Zvc2Hhsj-L5wpHakmk'))));
	}

	public function testRefusesAnotherOrigin()
	{
		foreach(array('https://evil.example', 'https://example.org:8443', 'http://example.org', 'https://sub.example.org') as $origin)
		{
			$this->assertSame('origin', self::refusal(array('clientData' => array('origin' => $origin))), $origin);
		}
	}

	public function testRefusesAnotherRpIdHash()
	{
		$this->assertSame('rp-id-hash', self::refusal(array('rpId' => 'evil.example')));
		$this->assertSame('rp-id-hash', self::refusal(array('rpId' => 'sub.example.org')));
	}

	public function testRefusesWithoutUserPresence()
	{
		$this->assertSame('user-presence', self::refusal(array('flags' => SoftwareAuthenticator::UV | SoftwareAuthenticator::AT)));
	}

	public function testRefusesWithoutUserVerification()
	{
		$this->assertSame('user-verification', self::refusal(array(), array('userVerified' => false)));
		$this->assertSame('user-verification', WebAuthnRefusal::of(function() {
			Registration::fromJson(WebAuthnVectors::specRegistration('16.2'))->verify(WebAuthnVectors::specRelyingParty(), WebAuthnVectors::specChallenge('16.2', 'registration'));
		}), 'WebAuthn L3 §16.2, made without user verification');
	}

	public function testRefusesBackedUpWithoutBackupEligible()
	{
		$this->assertSame('backup-state', self::refusal(array(), array('backedUp' => true)));
	}

	public function testRefusesAnAnswerWithoutAttestedCredentialData()
	{
		$bare = hash('sha256', self::RP_ID, true) . chr(SoftwareAuthenticator::UP | SoftwareAuthenticator::UV) . "\0\0\0\0";

		$this->assertSame('attested-data', self::refusal(array('authenticatorData' => $bare)));
	}

	public function testRefusesAnIdOtherThanTheOneInTheAuthenticatorData()
	{
		$this->assertSame('credential-id-mismatch', self::refusal(array('json' => function($answer) {
			$answer->id = 'b3RoZXI';
		})));
	}

	public function testRefusesAPointOffTheCurve()
	{
		$this->assertSame('public-key', self::refusal(array('credentialPublicKey' => SoftwareAuthenticator::offCurveKey())));
	}

	public function testRefusesAnAlgorithmCoreDoesNotOffer()
	{
		$capture = WebAuthnVectors::chrome('eddsa');

		$this->assertSame('cose-algorithm', WebAuthnRefusal::of(function() use ($capture) {
			Registration::fromJson(json_encode($capture->registration->response))->verify(WebAuthnVectors::chromeRelyingParty($capture), $capture->registration->challenge);
		}), "Chrome's EdDSA");

		foreach(array('16.8' => 'ES384', '16.11' => 'Ed25519') as $section => $name)
		{
			$this->assertSame('cose-algorithm', WebAuthnRefusal::of(function() use ($section) {
				Registration::fromJson(WebAuthnVectors::specRegistration($section))->verify(WebAuthnVectors::specRelyingParty(), WebAuthnVectors::specChallenge($section, 'registration'));
			}), $name);
		}
	}

	public function testRefusesAMalformedAttestationObject()
	{
		$fmt = '63666d74' . '646e6f6e65';
		$attStmt = '6761747453746d74' . 'a0';
		$cases = array(
			'not a map'        => '80',
			'fmt not text'     => 'a3' . '63666d7401' . $attStmt . '68617574684461746141' . '00',
			'attStmt an array' => 'a3' . $fmt . '6761747453746d7480' . '6861757468446174614100',
			'authData text'    => 'a3' . $fmt . $attStmt . '68617574684461746161' . '00',
			'no authData'      => 'a2' . $fmt . $attStmt,
		);

		foreach($cases as $name => $hex)
		{
			$this->assertSame('attestation-object', self::refusal(array('json' => function($answer) use ($hex) {
				$answer->response->attestationObject = SoftwareAuthenticator::base64url(hex2bin($hex));
			})), $name);
		}
	}

	public function testAcceptsAnyWellFormedAttestationStatement()
	{
		$statement = 'a2' . '63616c67' . '26' . '63736967' . '4401020304';

		$this->assertSame('accepted', self::refusal(array('fmt' => 'packed', 'attStmt' => hex2bin($statement))));
		$this->assertSame('accepted', self::refusal(array('fmt' => 'made-up', 'attStmt' => hex2bin('a0'))));
	}

	public function testKeepsOnlyTheKnownTransports()
	{
		$authenticator = new SoftwareAuthenticator(-7, array('transports' => array('usb', 'smoke-signal', 'nfc')));
		$credential = Registration::fromJson($authenticator->create(self::RP_ID, self::ORIGIN, self::CHALLENGE, 'handle'))->verify(WebAuthnVectors::specRelyingParty(), self::CHALLENGE);

		$this->assertSame(array('usb', 'nfc'), $credential->getTransports());
		$this->assertSame('transports', self::refusal(array(), array('transports' => array('usb', 1))));
	}

	public function testRefusesACrossOriginOrEmbeddedCeremony()
	{
		foreach(array('16.4', '16.5') as $section)
		{
			$this->assertSame('cross-origin', WebAuthnRefusal::of(function() use ($section) {
				Registration::fromJson(WebAuthnVectors::specRegistration($section))->verify(WebAuthnVectors::specRelyingParty(), WebAuthnVectors::specChallenge($section, 'registration'));
			}), $section);
		}

		$this->assertSame('top-origin', self::refusal(array('clientData' => array('topOrigin' => 'https://example.com'))));
	}

	public function testLoadsTheKeyOnlyAfterEveryOtherCheck()
	{
		$this->assertSame('challenge', self::refusal(array('credentialPublicKey' => SoftwareAuthenticator::offCurveKey()), array(), 'pxd7dBSOxLE0Vb1uLMYn0w8y2Zvc2Hhsj-L5wpHakmk'));
		$this->assertSame('credential-id-mismatch', self::refusal(array('credentialPublicKey' => SoftwareAuthenticator::offCurveKey(), 'json' => function($answer) {
			$answer->id = 'b3RoZXI';
		})));
	}

	public function testRefusesWronglyTypedArguments()
	{
		$registration = Registration::fromJson((new SoftwareAuthenticator())->create(self::RP_ID, self::ORIGIN, self::CHALLENGE, 'handle'));
		$short = Registration::fromJson((new SoftwareAuthenticator())->create(self::RP_ID, self::ORIGIN, str_repeat('A', 20), 'handle'));
		$calls = array(
			'JSON'              => function() { Registration::fromJson(null); },
			'empty challenge'   => function() use ($registration) { $registration->verify(WebAuthnVectors::specRelyingParty(), ''); },
			'null challenge'    => function() use ($registration) { $registration->verify(WebAuthnVectors::specRelyingParty(), null); },
			'15-byte challenge' => function() use ($short) { $short->verify(WebAuthnVectors::specRelyingParty(), str_repeat('A', 20)); },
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
	 * @param array $tamper
	 * @param array $options
	 * @param string $challenge
	 * @return string
	 */
	private static function refusal(array $tamper = array(), array $options = array(), $challenge = self::CHALLENGE)
	{
		$json = (new SoftwareAuthenticator(-7, $options))->create(self::RP_ID, self::ORIGIN, self::CHALLENGE, 'handle', $tamper);

		return WebAuthnRefusal::of(function() use ($json, $challenge) {
			Registration::fromJson($json)->verify(WebAuthnVectors::specRelyingParty(), $challenge);
		});
	}

	/**
	 * @param Credential $credential
	 * @return string the DER a browser's getPublicKey() gives, built here from the COSE components
	 */
	private static function subjectPublicKeyInfo(Credential $credential)
	{
		$components = CoseKey::fromBytes($credential->getPublicKey())->getComponents();

		if($credential->getAlgorithm() === -7)
		{
			return hex2bin('3059301306072a8648ce3d020106082a8648ce3d03010703420004') . $components['x'] . $components['y'];
		}

		$n = "\x00" . $components['n'];
		$sequence = "\x02\x82" . pack('n', strlen($n)) . $n . "\x02\x03" . $components['e'];
		$rsaPublicKey = "\x30\x82" . pack('n', strlen($sequence)) . $sequence;
		$bitString = "\x03\x82" . pack('n', strlen($rsaPublicKey) + 1) . "\x00" . $rsaPublicKey;
		$algorithm = hex2bin('300d06092a864886f70d0101010500');
		$body = $algorithm . $bitString;

		return "\x30\x82" . pack('n', strlen($body)) . $body;
	}
}
