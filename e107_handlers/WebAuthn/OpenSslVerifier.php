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

use Exception;
use InvalidArgumentException;

/**
 * ES256 and RS256 checked by PHP's OpenSSL extension and nothing else; without the extension every answer is false.
 *
 * A signature reaches OpenSSL only in the shape its algorithm allows, and only openssl_verify() returning 1 verifies.
 * An ES256 signature with a high S is accepted, as authenticators send them.
 * OpenSSL's error queue is left empty after each key and each check, whatever their outcome.
 *
 * @internal
 */
final class OpenSslVerifier
{
	/**
	 * @var callable|string
	 */
	private $openSslVerify;

	/**
	 * @param callable|string $openSslVerify 'openssl_verify', or in a test a stand-in taking its arguments and answering as it does
	 */
	public function __construct($openSslVerify)
	{
		$this->openSslVerify = $openSslVerify;
	}

	/**
	 * Whether OpenSSL takes the key, which for ES256 means that the point lies on P-256.
	 *
	 * @param CoseKey $key
	 * @return bool
	 */
	public static function canLoad(CoseKey $key)
	{
		return self::load($key) !== false;
	}

	/**
	 * @param CoseKey $key
	 * @param string $message
	 * @param string $signature one DER Ecdsa-Sig-Value for ES256, PKCS #1 v1.5 as long as the modulus for RS256
	 * @return bool
	 */
	public function verify(CoseKey $key, $message, $signature)
	{
		if(!is_string($message) || !is_string($signature))
		{
			throw new InvalidArgumentException('A message and its signature are strings.');
		}

		if(!self::isShaped($key, $signature))
		{
			return false;
		}

		$publicKey = self::load($key);

		if($publicKey === false)
		{
			return false;
		}

		try
		{
			$verified = call_user_func($this->openSslVerify, $message, $signature, $publicKey, OPENSSL_ALGO_SHA256) === 1;
		}
		catch(Exception $e)
		{
			$verified = false;
		}
		catch(\Throwable $t)
		{
			$verified = false;
		}

		self::clearErrors();

		return $verified;
	}

	/**
	 * @param CoseKey $key
	 * @param string $signature
	 * @return bool
	 */
	private static function isShaped(CoseKey $key, $signature)
	{
		if($key->getAlgorithm() === -257)
		{
			$components = $key->getComponents();

			return strlen($signature) === strlen($components['n']);
		}

		$length = strlen($signature);

		if($length < 8 || $length > 72 || $signature[0] !== "\x30" || ord($signature[1]) !== $length - 2)
		{
			return false;
		}

		$r = self::integerLength($signature, 2);
		$s = self::integerLength($signature, 4 + $r);

		return $r !== 0 && $s !== 0 && 6 + $r + $s === $length;
	}

	/**
	 * @param string $der
	 * @param int $offset where the INTEGER's tag should be
	 * @return int the length of its content, or 0 unless it is a positive, minimally encoded INTEGER of 1 to 33 octets
	 */
	private static function integerLength($der, $offset)
	{
		if($offset + 3 > strlen($der) || $der[$offset] !== "\x02")
		{
			return 0;
		}

		$length = ord($der[$offset + 1]);

		if($length < 1 || $length > 33 || $offset + 2 + $length > strlen($der))
		{
			return 0;
		}

		$first = ord($der[$offset + 2]);

		if($first >= 0x80 || ($first === 0 && ($length === 1 || ord($der[$offset + 3]) < 0x80)))
		{
			return 0;
		}

		return $length;
	}

	/**
	 * @param CoseKey $key
	 * @return resource|\OpenSSLAsymmetricKey|false
	 */
	private static function load(CoseKey $key)
	{
		if(!function_exists('openssl_pkey_get_public') || !function_exists('openssl_verify') || !function_exists('openssl_error_string'))
		{
			return false;
		}

		$pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(self::subjectPublicKeyInfo($key)), 64, "\n") . "-----END PUBLIC KEY-----\n";

		try
		{
			$publicKey = openssl_pkey_get_public($pem);
		}
		catch(Exception $e)
		{
			$publicKey = false;
		}
		catch(\Throwable $t)
		{
			$publicKey = false;
		}

		self::clearErrors();

		return $publicKey;
	}

	private static function clearErrors()
	{
		while(openssl_error_string() !== false)
		{
		}
	}

	/**
	 * @param CoseKey $key
	 * @return string the SubjectPublicKeyInfo in DER
	 */
	private static function subjectPublicKeyInfo(CoseKey $key)
	{
		$components = $key->getComponents();

		if($key->getAlgorithm() === -7)
		{
			return hex2bin('3059301306072a8648ce3d020106082a8648ce3d03010703420004') . $components['x'] . $components['y'];
		}

		$rsaPublicKey = self::der(0x30, self::integer($components['n']) . self::integer($components['e']));

		return self::der(0x30, hex2bin('300d06092a864886f70d0101010500') . self::der(0x03, "\x00" . $rsaPublicKey));
	}

	/**
	 * @param string $magnitude big-endian, with no leading zero byte
	 * @return string the DER INTEGER for it as a positive number
	 */
	private static function integer($magnitude)
	{
		return self::der(0x02, (ord($magnitude[0]) >= 0x80 ? "\x00" : '') . $magnitude);
	}

	/**
	 * @param int $tag
	 * @param string $content
	 * @return string the element, its length in the shortest form DER allows
	 */
	private static function der($tag, $content)
	{
		$length = strlen($content);

		if($length < 0x80)
		{
			return chr($tag) . chr($length) . $content;
		}

		$octets = ltrim(pack('N', $length), "\x00");

		return chr($tag) . chr(0x80 | strlen($octets)) . $octets . $content;
	}
}
