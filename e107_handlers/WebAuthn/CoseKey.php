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

/**
 * A credential public key in COSE (RFC 9052, RFC 9053, RFC 8230), in one of exactly two shapes.
 *
 * ES256: kty 2, alg -7, crv 1, x and y of 32 bytes each, both below the field prime of P-256.
 * RS256: kty 3, alg -257, n an odd number of 2048 to 4096 bits with no leading zero byte, e exactly 65537 as 01 00 01.
 * Any other label, private key member, algorithm or value is refused.
 *
 * @internal
 */
final class CoseKey
{
	/** @var string */
	private $bytes;

	/** @var int */
	private $algorithm;

	/** @var array<string, string> */
	private $components;

	/**
	 * @param string $bytes
	 * @param int $algorithm
	 * @param array<string, string> $components
	 */
	private function __construct($bytes, $algorithm, array $components)
	{
		$this->bytes = $bytes;
		$this->algorithm = $algorithm;
		$this->components = $components;
	}

	/**
	 * A key stored as {@see CoseKey::getBytes()} gave it, which must take up the whole string.
	 *
	 * @param string $bytes
	 * @return CoseKey
	 * @throws VerificationException
	 */
	public static function fromBytes($bytes)
	{
		return self::fromCbor(CborDecoder::decode($bytes), $bytes);
	}

	/**
	 * @param mixed $item what {@see CborDecoder} read
	 * @param string $bytes the encoding it was read from, kept as the key's bytes
	 * @return CoseKey
	 * @throws VerificationException 'cose-key', 'cose-algorithm', 'cose-key-type', 'cose-private-key', 'cose-labels',
	 *                               'cose-curve', 'cose-coordinates', 'cose-modulus' or 'cose-exponent'
	 */
	public static function fromCbor($item, $bytes)
	{
		if(!is_string($bytes) || $bytes === '')
		{
			throw new InvalidArgumentException('A COSE key keeps the non-empty bytes it was read from.');
		}

		if(!$item instanceof CborMap)
		{
			throw new VerificationException('cose-key');
		}

		$algorithm = $item->get(3);

		if($algorithm !== -7 && $algorithm !== -257)
		{
			throw new VerificationException('cose-algorithm');
		}

		if($item->get(1) !== ($algorithm === -7 ? 2 : 3))
		{
			throw new VerificationException('cose-key-type');
		}

		if($algorithm === -7)
		{
			return new self($bytes, $algorithm, self::ellipticCurve($item));
		}

		return new self($bytes, $algorithm, self::rsa($item));
	}

	/**
	 * @return int -7 or -257
	 */
	public function getAlgorithm()
	{
		return $this->algorithm;
	}

	/**
	 * @return string the encoding the key was read from
	 */
	public function getBytes()
	{
		return $this->bytes;
	}

	/**
	 * @return array<string, string> 'x' and 'y' for ES256, 'n' and 'e' for RS256, each as raw big-endian bytes
	 */
	public function getComponents()
	{
		return $this->components;
	}

	/**
	 * @param CborMap $key
	 * @return array<string, string>
	 */
	private static function ellipticCurve(CborMap $key)
	{
		self::refuseLabels($key, array(-4), 'cose-private-key');
		self::requireExactLabels($key, array(1, 3, -1, -2, -3));

		if($key->get(-1) !== 1)
		{
			throw new VerificationException('cose-curve');
		}

		$x = $key->get(-2);
		$y = $key->get(-3);

		if(!self::isFieldElement($x) || !self::isFieldElement($y))
		{
			throw new VerificationException('cose-coordinates');
		}

		return array('x' => $x->getBytes(), 'y' => $y->getBytes());
	}

	/**
	 * @param mixed $coordinate
	 * @return bool whether it is a byte string of 32 bytes below the field prime of P-256
	 */
	private static function isFieldElement($coordinate)
	{
		return $coordinate instanceof CborByteString && strlen($coordinate->getBytes()) === 32
			&& strcmp($coordinate->getBytes(), hex2bin('ffffffff00000001000000000000000000000000ffffffffffffffffffffffff')) < 0;
	}

	/**
	 * @param CborMap $key
	 * @return array<string, string>
	 */
	private static function rsa(CborMap $key)
	{
		self::refuseLabels($key, array(-3, -4, -5, -6, -7, -8, -9, -10, -11, -12), 'cose-private-key');
		self::requireExactLabels($key, array(1, 3, -1, -2));

		$n = $key->get(-1);

		if(!$n instanceof CborByteString || !self::isModulus($n->getBytes()))
		{
			throw new VerificationException('cose-modulus');
		}

		$e = $key->get(-2);

		if(!$e instanceof CborByteString || $e->getBytes() !== "\x01\x00\x01")
		{
			throw new VerificationException('cose-exponent');
		}

		return array('n' => $n->getBytes(), 'e' => $e->getBytes());
	}

	/**
	 * @param string $modulus
	 * @return bool whether it is an odd number of 2048 to 4096 bits, written in 256 to 512 bytes with no leading zero
	 */
	private static function isModulus($modulus)
	{
		$length = strlen($modulus);

		return $length >= 256 && $length <= 512 && ord($modulus[0]) >= ($length === 256 ? 0x80 : 0x01) && ord($modulus[$length - 1]) % 2 === 1;
	}

	/**
	 * @param CborMap $key
	 * @param list<int> $labels
	 * @param string $reason
	 */
	private static function refuseLabels(CborMap $key, array $labels, $reason)
	{
		foreach($labels as $label)
		{
			if($key->has($label))
			{
				throw new VerificationException($reason);
			}
		}
	}

	/**
	 * @param CborMap $key
	 * @param list<int> $labels
	 */
	private static function requireExactLabels(CborMap $key, array $labels)
	{
		$present = $key->keys();
		sort($present);
		sort($labels);

		if($present !== $labels)
		{
			throw new VerificationException('cose-labels');
		}
	}
}
