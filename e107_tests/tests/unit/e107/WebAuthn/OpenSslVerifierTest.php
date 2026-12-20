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
use phpseclib3\Crypt\EC\Formats\Signature\ASN1 as EcdsaSignature;
use phpseclib3\Math\BigInteger;
use Test\SoftwareAuthenticator;
use Test\WebAuthnVectors;

/**
 * Signatures from WebAuthn L3 §16.7 and §16.13 (ES256) and §16.10 (RS256), checked with the key each registered.
 */
class OpenSslVerifierTest extends \Test\Unit
{
	public function testVerifiesTheSpecificationsSignatures()
	{
		foreach(array('16.7', '16.10', '16.13') as $section)
		{
			list($key, $message, $signature) = self::signed($section);

			$this->assertTrue(OpenSslVerifier::canLoad($key), $section);
			$this->assertTrue(self::openSsl()->verify($key, $message, $signature), $section);
		}
	}

	public function testAcceptsAnEs256SignatureWithAHighS()
	{
		list($key, $message, $signature) = self::signed('16.7');
		$order = new BigInteger('ffffffff00000000ffffffffffffffffbce6faada7179e84f3b9cac2fc632551', 16);
		$components = EcdsaSignature::load($signature);
		$twin = EcdsaSignature::save($components['r'], $order->subtract($components['s']));

		$this->assertNotSame($signature, $twin);
		$this->assertTrue(self::openSsl()->verify($key, $message, $twin));
	}

	public function testRefusesASignatureOverOtherData()
	{
		foreach(array('16.7', '16.10') as $section)
		{
			list($key, $message, $signature) = self::signed($section);
			$changed = $message;
			$changed[32] = chr(ord($changed[32]) ^ 0x04);

			$this->assertFalse(self::openSsl()->verify($key, $changed, $signature), $section);
			$this->assertFalse(self::openSsl()->verify($key, $message . "\x00", $signature), $section . ' longer');
		}
	}

	public function testRefusesAnEs256SignatureThatIsNotOneDerEcdsaSigValue()
	{
		list($key, $message, $signature) = self::signed('16.7');
		$this->assertSame('30450220022100', bin2hex(substr($signature, 0, 4) . substr($signature, 36, 3)), 'r takes 32 bytes and s 33, so the variants below are right');
		$this->assertTrue(self::answering(1)->verify($key, $message, hex2bin('3006020101020101')), 'a well-shaped signature reaches the check');

		$r = (string) substr($signature, 4, 32);
		$sInteger = (string) substr($signature, 36);
		$s = (string) substr($signature, 39);
		$variants = array(
			'nested 20 KB'                 => str_repeat("\x30\x80", 10240),
			'empty'                        => '',
			'four bytes'                   => hex2bin('30020600'),
			'a byte appended'              => $signature . "\x00",
			'r with a needless zero'       => "\x30\x46\x02\x21\x00" . $r . $sInteger,
			'r negative'                   => "\x30\x45\x02\x20" . chr(ord($r[0]) | 0x80) . (string) substr($r, 1) . $sInteger,
			'a long-form length'           => "\x30\x81\x45" . substr($signature, 2),
			'a third INTEGER'              => hex2bin('3009020101020101020101'),
			'raw r and s'                  => $r . $s,
			'73 bytes'                     => "\x30\x47\x02\x21\x00" . $r . "\x02\x22\x00\x00" . $s,
			'a SET for the SEQUENCE'       => hex2bin('3106020101020101'),
			'an outer length one short'    => hex2bin('3005020101020101'),
			'r tagged as a BIT STRING'     => hex2bin('3006030101020101'),
			'something else where r is'    => hex2bin('3006050002020101'),
			'r then a lone INTEGER tag'    => hex2bin('3006020301020302'),
			's of no octets'               => hex2bin('30080204010203040200'),
			's of no octets, then a zero'  => hex2bin('3006020101020000'),
			'r of 34 octets'               => "\x30\x27\x02\x22\x00" . str_repeat("\xff", 33) . "\x02\x01\x01",
			's longer than what is left'   => hex2bin('3006020101020500'),
			's zero, as the last octet'    => hex2bin('3006020101020100'),
			's negative'                   => hex2bin('3006020101020180'),
			's with a needless zero'       => hex2bin('300702010102020001'),
		);

		foreach($variants as $name => $variant)
		{
			$this->assertFalse(self::openSsl()->verify($key, $message, $variant), $name);
			$this->assertFalse(self::answering(1)->verify($key, $message, $variant), $name . ', where the check answers 1');
		}
	}

	public function testRefusesAnRs256SignatureThatIsNotAsLongAsTheModulus()
	{
		list($key, $message, $signature) = self::signed('16.10');
		$this->assertTrue(self::answering(1)->verify($key, $message, str_repeat("\x01", strlen($signature))), 'a well-shaped signature reaches the check');

		$variants = array(
			'one byte short'  => (string) substr($signature, 0, -1),
			'a byte appended' => $signature . "\x00",
			'a leading zero'  => "\x00" . $signature,
		);

		foreach($variants as $name => $variant)
		{
			$this->assertFalse(self::openSsl()->verify($key, $message, $variant), $name);
			$this->assertFalse(self::answering(1)->verify($key, $message, $variant), $name . ', where the check answers 1');
		}
	}

	public function testVerifiesOnlyWhenTheCheckAnswersTheInteger1()
	{
		list($key, $message, $signature) = self::signed('16.7');

		foreach(array(-1, 0, false, true, 2, '1', null) as $answer)
		{
			$this->assertFalse(self::answering($answer)->verify($key, $message, $signature), var_export($answer, true));
		}

		foreach(array_filter(array('Exception', 'Error'), 'class_exists') as $class)
		{
			$throwing = new OpenSslVerifier(function() use ($class) { throw new $class('the check failed'); });
			$this->assertFalse($throwing->verify($key, $message, $signature), $class);
		}

		$this->assertTrue(self::answering(1)->verify($key, $message, $signature), 'the integer 1');
	}

	public function testCannotLoadAPointOffTheCurve()
	{
		$key = CoseKey::fromBytes(SoftwareAuthenticator::offCurveKey());

		$this->assertFalse(OpenSslVerifier::canLoad($key));
		$this->assertFalse(self::openSsl()->verify($key, 'message', hex2bin('3006020101020101')));
	}

	public function testLeavesOpenSslsErrorQueueEmpty()
	{
		list($es256, $es256Message, $es256Signature) = self::signed('16.7');
		list($rs256, $rs256Message, $rs256Signature) = self::signed('16.10');
		$offCurve = CoseKey::fromBytes(SoftwareAuthenticator::offCurveKey());
		$uses = array(
			'loading an ES256 key'             => function() use ($es256) { return OpenSslVerifier::canLoad($es256); },
			'loading an RS256 key'             => function() use ($rs256) { return OpenSslVerifier::canLoad($rs256); },
			'loading a point off the curve'    => function() use ($offCurve) { return !OpenSslVerifier::canLoad($offCurve); },
			'a valid ES256 signature'          => function() use ($es256, $es256Message, $es256Signature) { return self::openSsl()->verify($es256, $es256Message, $es256Signature); },
			'a valid RS256 signature'          => function() use ($rs256, $rs256Message, $rs256Signature) { return self::openSsl()->verify($rs256, $rs256Message, $rs256Signature); },
			'an ES256 signature refused'       => function() use ($es256, $es256Message, $es256Signature) { return !self::openSsl()->verify($es256, $es256Message . "\x00", $es256Signature); },
			'an RS256 signature refused'       => function() use ($rs256, $rs256Message, $rs256Signature) { return !self::openSsl()->verify($rs256, $rs256Message . "\x00", $rs256Signature); },
			'a point off the curve, to verify' => function() use ($offCurve) { return !self::openSsl()->verify($offCurve, 'message', hex2bin('3006020101020101')); },
		);

		while(openssl_error_string() !== false)
		{
		}

		foreach($uses as $name => $use)
		{
			$this->assertTrue($use(), $name . ' answered as expected');
			$this->assertFalse(openssl_error_string(), $name);
		}
	}

	/**
	 * A child disables one function of the extension at a time, which is how a host without it looks from inside.
	 */
	public function testRefusesEverythingWithoutTheExtensionsFunctions()
	{
		$this->assertSame(array(true, true), $this->answersOfAChildWithout(''), 'the child, with nothing disabled');

		foreach(array('openssl_verify', 'openssl_pkey_get_public', 'openssl_error_string') as $function)
		{
			$this->assertSame(array(false, false), $this->answersOfAChildWithout($function), $function);
		}
	}

	public function testRefusesAWronglyTypedArgument()
	{
		list($key) = self::signed('16.7');

		foreach(array(array(null, 'signature'), array('message', null), array(1, 'signature')) as $arguments)
		{
			try
			{
				self::openSsl()->verify($key, $arguments[0], $arguments[1]);
				$this->fail('took ' . var_export($arguments, true));
			}
			catch(InvalidArgumentException $expected)
			{
				$this->assertSame('A message and its signature are strings.', $expected->getMessage());
			}
		}
	}

	/**
	 * @param string $function a function to disable in the child, or '' for none
	 * @return array{0: mixed, 1: mixed} what canLoad() and verify() answered there for §16.7
	 */
	private function answersOfAChildWithout($function)
	{
		list($key, $message, $signature) = self::signed('16.7');
		$php = 'spl_autoload_register(function($class) {'
			. ' $file = ' . var_export(APP_PATH . '/e107_handlers/', true) . ' . strtr(substr($class, 5), "\\\\", "/") . ".php";'
			. ' if(strpos($class, "e107\\\\") === 0 && is_file($file)) { require $file; }'
			. ' });'
			. ' $key = e107\WebAuthn\CoseKey::fromBytes(hex2bin(' . var_export(bin2hex($key->getBytes()), true) . '));'
			. ' $verifier = new e107\WebAuthn\OpenSslVerifier("openssl_verify");'
			. ' echo "answers:", json_encode(array('
			. 'e107\WebAuthn\OpenSslVerifier::canLoad($key),'
			. ' $verifier->verify($key, hex2bin(' . var_export(bin2hex($message), true) . '), hex2bin(' . var_export(bin2hex($signature), true) . '))'
			. ')), "\n";';

		list($output, $status) = $this->runInCli($php, $function === '' ? '' : '-d disable_functions=' . $function);

		$this->assertSame(0, $status, implode("\n", $output));

		return self::reportedAfter($output, 'answers:', 'the child without ' . $function);
	}

	/**
	 * @return OpenSslVerifier
	 */
	private static function openSsl()
	{
		return new OpenSslVerifier('openssl_verify');
	}

	/**
	 * @param mixed $answer what the stand-in for openssl_verify() returns, whatever it is given
	 * @return OpenSslVerifier
	 */
	private static function answering($answer)
	{
		return new OpenSslVerifier(function() use ($answer) { return $answer; });
	}

	/**
	 * @param string $section
	 * @return array{0: CoseKey, 1: string, 2: string} the registered key, the signed data and the signature
	 */
	private static function signed($section)
	{
		$vector = WebAuthnVectors::spec($section);
		$attestation = CborDecoder::decode(hex2bin($vector['registration']['attestationObject']));
		$key = AuthenticatorData::fromBytes($attestation->get('authData')->getBytes())->getPublicKey();
		$message = hex2bin($vector['authentication']['authenticatorData']) . hash('sha256', hex2bin($vector['authentication']['clientDataJSON']), true);

		return array($key, $message, hex2bin($vector['authentication']['signature']));
	}
}
