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
use Test\CborEncoder;
use Test\SoftwareAuthenticator;
use Test\WebAuthnRefusal;

/**
 * Keys are built label by label with the test-side encoder, so that each test changes one label.
 */
class CoseKeyTest extends \Test\Unit
{
	public function testReadsAnEs256Key()
	{
		$bytes = self::es256();
		$key = CoseKey::fromBytes($bytes);

		$this->assertSame(-7, $key->getAlgorithm());
		$this->assertSame($bytes, $key->getBytes());
		$this->assertSame(array('x' => str_repeat("\x11", 32), 'y' => str_repeat("\x22", 32)), $key->getComponents());
	}

	public function testReadsAnRs256Key()
	{
		$moduli = array(
			'2048 bits'              => self::modulus("\x80", 256),
			'2049 bits in 257 bytes' => self::modulus("\x01", 257),
			'3482 bits in 436 bytes' => self::modulus("\x03", 436),
			'4096 bits'              => self::modulus("\xff", 512),
		);

		foreach($moduli as $name => $modulus)
		{
			$key = CoseKey::fromBytes(self::rs256(array(-1 => CborEncoder::bytes($modulus))));

			$this->assertSame(-257, $key->getAlgorithm(), $name);
			$this->assertSame(array('n' => $modulus, 'e' => "\x01\x00\x01"), $key->getComponents(), $name);
		}
	}

	public function testTakesTheLabelsInAnyOrder()
	{
		$this->assertSame(-7, CoseKey::fromBytes(CborEncoder::map(array_reverse(self::es256Labels(), true)))->getAlgorithm());
	}

	public function testRefusesSomethingOtherThanAMap()
	{
		foreach(array('80', '01', '4101', '60', 'f6') as $hex)
		{
			$this->assertSame('cose-key', self::refusalOf(hex2bin($hex)), $hex);
		}
	}

	public function testRefusesAnAlgorithmCoreDoesNotOffer()
	{
		$cases = array(
			'EdDSA'          => '27',
			'ES384'          => '3822',
			'ES512'          => '3823',
			'PS256'          => '3824',
			'RS1'            => '39fffe',
			'-7 as text'     => '622d37',
			'-7 as bytes'    => '4126',
			'positive 7'     => '07',
		);

		foreach($cases as $name => $algorithm)
		{
			$this->assertSame('cose-algorithm', self::refusalOf(self::es256(array(3 => hex2bin($algorithm)))), $name);
		}

		$this->assertSame('cose-algorithm', self::refusalOf(self::es256(array(3 => null))), 'absent');
		$this->assertSame('cose-algorithm', self::refusalOf(hex2bin('a4010103272006215820' . str_repeat('11', 32))), 'an Ed25519 key');
	}

	public function testRefusesAKeyTypeThatDoesNotMatchTheAlgorithm()
	{
		$this->assertSame('cose-key-type', self::refusalOf(self::es256(array(1 => CborEncoder::integer(3)))), 'RSA type, ES256');
		$this->assertSame('cose-key-type', self::refusalOf(self::es256(array(1 => CborEncoder::integer(1)))), 'OKP type, ES256');
		$this->assertSame('cose-key-type', self::refusalOf(self::es256(array(1 => CborEncoder::text('E')))), 'text type');
		$this->assertSame('cose-key-type', self::refusalOf(self::es256(array(1 => null))), 'absent');
		$this->assertSame('cose-key-type', self::refusalOf(self::rs256(array(1 => CborEncoder::integer(2)))), 'EC2 type, RS256');
	}

	public function testRefusesAPrivateKey()
	{
		$this->assertSame('cose-private-key', self::refusalOf(self::es256(array(-4 => CborEncoder::bytes(str_repeat("\x33", 32))))), 'd on ES256');

		foreach(array(-3, -4, -5, -6, -7, -8, -9, -10, -11, -12) as $label)
		{
			$this->assertSame('cose-private-key', self::refusalOf(self::rs256(array($label => CborEncoder::bytes(str_repeat("\x33", 128))))), $label . ' on RS256');
		}
	}

	public function testRefusesAnyOtherLabelSet()
	{
		$this->assertSame('cose-labels', self::refusalOf(self::es256(array(2 => CborEncoder::bytes('kid')))), 'kid');
		$this->assertSame('cose-labels', self::refusalOf(self::es256(array(4 => hex2bin('8101')))), 'key_ops');
		$this->assertSame('cose-labels', self::refusalOf(self::es256(array(-3 => null))), 'no y');
		$this->assertSame('cose-labels', self::refusalOf(self::es256(array(-1 => null))), 'no curve');
		$this->assertSame('cose-labels', self::refusalOf(self::es256(array('x' => CborEncoder::integer(1)))), 'a text label');
		$this->assertSame('cose-labels', self::refusalOf(self::rs256(array(-13 => CborEncoder::integer(1)))), 'an unknown RSA label');
		$this->assertSame('cose-labels', self::refusalOf(self::rs256(array(-2 => null))), 'no exponent');
	}

	public function testRefusesACurveOtherThanP256()
	{
		$curves = array(
			'P-384'    => CborEncoder::integer(2),
			'P-521'    => CborEncoder::integer(3),
			'Ed25519'  => CborEncoder::integer(6),
			'text'     => CborEncoder::text('1'),
			'negative' => CborEncoder::integer(-1),
		);

		foreach($curves as $name => $curve)
		{
			$this->assertSame('cose-curve', self::refusalOf(self::es256(array(-1 => $curve))), $name);
		}
	}

	public function testRefusesCoordinatesThatAreNot32ByteStrings()
	{
		$cases = array(
			'31-byte x' => array(-2 => CborEncoder::bytes(str_repeat("\x11", 31))),
			'33-byte x' => array(-2 => CborEncoder::bytes("\x00" . str_repeat("\x11", 32))),
			'empty y'   => array(-3 => CborEncoder::bytes('')),
			'text y'    => array(-3 => CborEncoder::text(str_repeat('"', 32))),
			'integer x' => array(-2 => CborEncoder::integer(1)),
		);

		foreach($cases as $name => $change)
		{
			$this->assertSame('cose-coordinates', self::refusalOf(self::es256($change)), $name);
		}
	}

	public function testRefusesACoordinateNotBelowTheFieldPrime()
	{
		$prime = hex2bin('ffffffff00000001000000000000000000000000ffffffffffffffffffffffff');
		$cases = array(
			'x is p'                         => array(-2 => CborEncoder::bytes($prime)),
			'y is p'                         => array(-3 => CborEncoder::bytes($prime)),
			'y is all ones'                  => array(-3 => CborEncoder::bytes(str_repeat("\xff", 32))),
			'the point with x 5, x as 5 + p' => array(
				-2 => CborEncoder::bytes(hex2bin('ffffffff00000001000000000000000000000001000000000000000000000004')),
				-3 => CborEncoder::bytes(hex2bin('459243b9aa581806fe913bce99817ade11ca503c64d9a3c533415c083248fbcc')),
			),
		);

		foreach($cases as $name => $change)
		{
			$this->assertSame('cose-coordinates', self::refusalOf(self::es256($change)), $name);
		}

		$below = hex2bin('ffffffff00000001000000000000000000000000fffffffffffffffffffffffe');

		$this->assertSame('accepted', self::refusalOf(self::es256(array(-2 => CborEncoder::bytes($below), -3 => CborEncoder::bytes($below)))), 'p - 1');
	}

	public function testRefusesAModulusOutside2048To4096Bits()
	{
		$cases = array(
			'255 bytes'              => self::modulus("\xc3", 255),
			'513 bytes'              => self::modulus("\xc3", 513),
			'a leading zero byte'    => "\x00" . self::modulus("\xc3", 256),
			'1024 bits'              => self::modulus("\xc3", 128),
			'2041 bits in 256 bytes' => self::modulus("\x01", 256),
			'2047 bits in 256 bytes' => self::modulus("\x7f", 256),
		);

		foreach($cases as $name => $modulus)
		{
			$this->assertSame('cose-modulus', self::refusalOf(self::rs256(array(-1 => CborEncoder::bytes($modulus)))), $name);
		}

		$this->assertSame('cose-modulus', self::refusalOf(self::rs256(array(-1 => CborEncoder::integer(1)))), 'an integer');
	}

	public function testRefusesAnEvenModulus()
	{
		foreach(array(256, 512) as $length)
		{
			$even = (string) substr(self::modulus("\xc3", $length), 0, -1) . "\x5a";

			$this->assertSame('cose-modulus', self::refusalOf(self::rs256(array(-1 => CborEncoder::bytes($even)))), $length . ' bytes');
		}
	}

	public function testRefusesAnExponentOtherThan65537()
	{
		$cases = array('3' => '4103', '65537 with a leading zero' => '4400010001', '65539' => '43010003', 'integer 65537' => '1a00010001', 'text' => '63010001');

		foreach($cases as $name => $exponent)
		{
			$this->assertSame('cose-exponent', self::refusalOf(self::rs256(array(-2 => hex2bin($exponent)))), $name);
		}
	}

	public function testFromBytesRefusesAnythingAfterTheKey()
	{
		$this->assertSame('cbor-trailing-bytes', self::refusalOf(self::es256() . "\x00"));
	}

	public function testRefusesAWronglyTypedArgument()
	{
		foreach(array('', null) as $bytes)
		{
			try
			{
				CoseKey::fromCbor(new CborMap(array()), $bytes);
				$this->fail('took ' . var_export($bytes, true));
			}
			catch(InvalidArgumentException $expected)
			{
				$this->assertSame('A COSE key keeps the non-empty bytes it was read from.', $expected->getMessage());
			}
		}
	}

	/**
	 * @return array<int, string> label => encoded value, for a well-formed ES256 key
	 */
	private static function es256Labels()
	{
		return SoftwareAuthenticator::es256Labels(str_repeat("\x11", 32), str_repeat("\x22", 32));
	}

	/**
	 * @param array<int|string, string|null> $change label => encoded value to set, null to remove
	 * @return string
	 */
	private static function es256(array $change = array())
	{
		return CborEncoder::map(SoftwareAuthenticator::changed(self::es256Labels(), $change));
	}

	/**
	 * @param array<int|string, string|null> $change
	 * @return string
	 */
	private static function rs256(array $change = array())
	{
		$labels = SoftwareAuthenticator::rs256Labels(self::modulus("\xc3", 256), "\x01\x00\x01");

		return CborEncoder::map(SoftwareAuthenticator::changed($labels, $change));
	}

	/**
	 * @param string $top its first byte
	 * @param int $length
	 * @return string an odd modulus of $length bytes
	 */
	private static function modulus($top, $length)
	{
		return $top . str_repeat("\x5a", $length - 2) . "\x5b";
	}

	/**
	 * @param string $bytes
	 * @return string
	 */
	private static function refusalOf($bytes)
	{
		return WebAuthnRefusal::of(function() use ($bytes) {
			CoseKey::fromBytes($bytes);
		});
	}
}
