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
use Test\WebAuthnRefusal;
use Test\WebAuthnVectors;

class AuthenticatorDataTest extends \Test\Unit
{
	/**
	 * The credential public key of WebAuthn L3 §16.2.
	 */
	const COSE_ES256 = 'a5010203262001215820afefa16f97ca9b2d23eb86ccb64098d20db90856062eb249c33a9b672f26df61225820930a56b87a2fca66334b03458abf879717c12cc68ed73290af2e2664796b9220';

	const UP_UV = 0x05;

	public function testReadsTheSpecificationsAuthenticatorData()
	{
		$vector = WebAuthnVectors::spec('16.7');
		$registration = self::specRegistrationData('16.7');
		$assertion = hex2bin($vector['authentication']['authenticatorData']);

		$created = AuthenticatorData::fromBytes($registration);
		$asserted = AuthenticatorData::fromBytes($assertion);

		$this->assertSame($registration, $created->getBytes());
		$this->assertTrue($created->hasAttestedCredentialData());
		$this->assertTrue($created->isBackupEligible());
		$this->assertSame(0, $created->getSignCount());
		$this->assertSame($vector['registration']['credential_id'], bin2hex($created->getCredentialId()));
		$this->assertSame(-7, $created->getPublicKey()->getAlgorithm());
		$this->assertSame((string) substr($registration, 55 + 32), $created->getPublicKey()->getBytes());

		$this->assertSame($assertion, $asserted->getBytes());
		$this->assertFalse($asserted->hasAttestedCredentialData());
		$this->assertNull($asserted->getCredentialId());
		$this->assertNull($asserted->getPublicKey());

		$created->verify(WebAuthnVectors::specRelyingParty());
		$asserted->verify(WebAuthnVectors::specRelyingParty());
	}

	public function testReadsA1023ByteCredentialId()
	{
		$vector = WebAuthnVectors::spec('16.6');
		$data = AuthenticatorData::fromBytes(self::specRegistrationData('16.6'));

		$this->assertSame(1023, strlen($data->getCredentialId()));
		$this->assertSame($vector['registration']['credential_id'], bin2hex($data->getCredentialId()));
	}

	public function testReadsTheSignCountAsAnUnsigned32BitNumber()
	{
		$counts = array('00000000' => 0, '00000100' => 256, '01020304' => 16909060, '7fffffff' => 2147483647);
		$counts['80000000'] = PHP_INT_SIZE === 8 ? 2147483648 : 2147483648.0;
		$counts['ffffffff'] = PHP_INT_SIZE === 8 ? 4294967295 : 4294967295.0;

		foreach($counts as $hex => $count)
		{
			$this->assertSame($count, AuthenticatorData::fromBytes(self::header(self::UP_UV, $hex))->getSignCount(), $hex);
		}
	}

	public function testRefusesDataShorterThanTheFixedPart()
	{
		$this->assertSame('authenticator-data-length', self::refusalOf(''));
		$this->assertSame('authenticator-data-length', self::refusalOf(substr(self::header(self::UP_UV), 0, 36)));
	}

	public function testRefusesAttestedDataThatIsCutShort()
	{
		$header = self::header(0x45);
		$id = str_repeat("\x07", 16);

		$this->assertSame('authenticator-data-length', self::refusalOf($header . str_repeat("\0", 17)), 'no room for the ID length');
		$this->assertSame('authenticator-data-length', self::refusalOf($header . str_repeat("\0", 16) . "\x00\x10" . substr($id, 1)), 'ID cut short');
		$this->assertSame('authenticator-data-length', self::refusalOf($header . str_repeat("\0", 16) . "\x00\x10" . $id), 'no key');
		$this->assertSame('cbor-truncated', self::refusalOf(self::attested($id, (string) substr(hex2bin(self::COSE_ES256), 0, -1))), 'key cut short');
	}

	public function testRefusesBackedUpWithoutBackupEligible()
	{
		$this->assertSame('backup-state', self::refusalOf(self::header(0x15)));
		$this->assertSame('accepted', self::refusalOf(self::header(0x1d)));
		$this->assertSame('accepted', self::refusalOf(self::header(0x0d)));
	}

	public function testRefusesACredentialIdLengthOutside1To1023()
	{
		$key = hex2bin(self::COSE_ES256);

		$this->assertSame('credential-id-length', self::refusalOf(self::header(0x45) . str_repeat("\0", 16) . "\x00\x00" . $key), 'zero');
		$this->assertSame('credential-id-length', self::refusalOf(self::attested(str_repeat('a', 1024), $key)), '1024');
		$this->assertSame('credential-id-length', self::refusalOf(self::header(0x45) . str_repeat("\0", 16) . "\xff\xff" . $key), '65535');
		$this->assertSame('accepted', self::refusalOf(self::attested(str_repeat('a', 1023), $key)), '1023');
		$this->assertSame('accepted', self::refusalOf(self::attested('a', $key)), '1');
	}

	public function testDecodesTheKeyInPlaceAndKeepsItsExactBytes()
	{
		$nonCanonical = hex2bin('a5' . '1801' . '02' . '03' . '26' . '20' . '01' . '21' . '5820' . str_repeat('11', 32) . '22' . '5820' . str_repeat('22', 32));
		$extensions = hex2bin('a1' . '6b' . bin2hex('credProtect') . '02');

		$data = AuthenticatorData::fromBytes(self::attested('id', $nonCanonical, 0xc5) . $extensions);

		$this->assertSame($nonCanonical, $data->getPublicKey()->getBytes());
		$this->assertSame(array('x' => str_repeat("\x11", 32), 'y' => str_repeat("\x22", 32)), $data->getPublicKey()->getComponents());
		$this->assertSame('id', $data->getCredentialId());
	}

	public function testRefusesExtensionsThatAreNotOneMapEndingTheData()
	{
		$map = hex2bin('a1' . '6b' . bin2hex('credProtect') . '02');

		$this->assertSame('accepted', self::refusalOf(self::header(0x85) . $map));
		$this->assertSame('extensions', self::refusalOf(self::header(0x85)), 'flagged but absent');
		$this->assertSame('extensions', self::refusalOf(self::header(0x85) . $map . "\x00"), 'more after the map');
		$this->assertSame('extensions', self::refusalOf(self::header(0x85) . "\x01"), 'not a map');
		$this->assertSame('extensions', self::refusalOf(self::header(0x85) . "\x80"), 'an array');
		$this->assertSame('extensions', self::refusalOf(self::attested('id', hex2bin(self::COSE_ES256), 0xc5) . $map . $map), 'two maps after a key');
	}

	public function testRefusesBytesLeftOver()
	{
		$this->assertSame('authenticator-data-trailing-bytes', self::refusalOf(self::header(self::UP_UV) . "\x00"));
		$this->assertSame('authenticator-data-trailing-bytes', self::refusalOf(self::header(self::UP_UV) . hex2bin('a0')), 'extensions without ED');
		$this->assertSame('authenticator-data-trailing-bytes', self::refusalOf(self::attested('id', hex2bin(self::COSE_ES256)) . "\x00"), 'after the key');
		$this->assertSame('authenticator-data-trailing-bytes', self::refusalOf(self::header(self::UP_UV) . str_repeat("\0", 16) . "\x00\x02id" . hex2bin(self::COSE_ES256)), 'attested data without AT');
	}

	public function testRefusesAKeyCoreCannotUse()
	{
		$this->assertSame('cose-algorithm', self::refusalOf(self::specRegistrationData('16.11')), 'Ed25519');
		$this->assertSame('cose-algorithm', self::refusalOf(self::specRegistrationData('16.8')), 'ES384');
		$this->assertSame('cose-key', self::refusalOf(self::attested('id', "\x01")), 'an integer');
	}

	public function testVerifyRefusesAnotherRpIdHash()
	{
		$data = AuthenticatorData::fromBytes(self::header(self::UP_UV));

		foreach(array('example.com', 'Example.org', 'www.example.org', 'example.org.') as $rpId)
		{
			$this->assertSame('rp-id-hash', WebAuthnRefusal::of(function() use ($data, $rpId) {
				$data->verify(new RelyingParty($rpId, array(WebAuthnVectors::SPEC_ORIGIN)));
			}), $rpId);
		}
	}

	public function testVerifyRefusesWithoutUserPresence()
	{
		$this->assertSame('user-presence', self::verifyRefusal(0x04));
		$this->assertSame('user-presence', self::verifyRefusal(0x00));
	}

	public function testVerifyRefusesWithoutUserVerification()
	{
		$this->assertSame('user-verification', self::verifyRefusal(0x01));
		$this->assertSame('user-verification', self::verifyRefusal(0x1b));
		$this->assertSame('accepted', self::verifyRefusal(0x05));
	}

	public function testIgnoresTheFlagsItHasNoUseFor()
	{
		$this->assertSame('accepted', self::verifyRefusal(0x27));
	}

	public function testRefusesAWronglyTypedArgument()
	{
		$this->expectException(InvalidArgumentException::class);

		AuthenticatorData::fromBytes(null);
	}

	/**
	 * @param int $flags
	 * @param string $countHex
	 * @return string rpIdHash for the specification's RP ID, the flags and the count
	 */
	private static function header($flags, $countHex = '00000000')
	{
		return hash('sha256', WebAuthnVectors::SPEC_RP_ID, true) . chr($flags) . hex2bin($countHex);
	}

	/**
	 * @param string $credentialId
	 * @param string $key
	 * @param int $flags
	 * @return string
	 */
	private static function attested($credentialId, $key, $flags = 0x45)
	{
		return self::header($flags) . str_repeat("\0", 16) . pack('n', strlen($credentialId)) . $credentialId . $key;
	}

	/**
	 * @param string $section
	 * @return string the authData inside the vector's attestation object
	 */
	private static function specRegistrationData($section)
	{
		$vector = WebAuthnVectors::spec($section);

		return CborDecoder::decode(hex2bin($vector['registration']['attestationObject']))->get('authData')->getBytes();
	}

	/**
	 * @param string $bytes
	 * @return string
	 */
	private static function refusalOf($bytes)
	{
		return WebAuthnRefusal::of(function() use ($bytes) {
			AuthenticatorData::fromBytes($bytes);
		});
	}

	/**
	 * @param int $flags
	 * @return string
	 */
	private static function verifyRefusal($flags)
	{
		$data = AuthenticatorData::fromBytes(self::header($flags));

		return WebAuthnRefusal::of(function() use ($data) {
			$data->verify(WebAuthnVectors::specRelyingParty());
		});
	}
}
