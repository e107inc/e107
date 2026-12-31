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
 * Authenticator data (WebAuthn L3 §6.1): rpIdHash, flags, sign count, then attested credential data and extensions.
 *
 * @internal
 */
final class AuthenticatorData
{
	const USER_PRESENT = 0x01;

	const USER_VERIFIED = 0x04;

	const BACKUP_ELIGIBLE = 0x08;

	const BACKED_UP = 0x10;

	const ATTESTED_DATA = 0x40;

	const EXTENSION_DATA = 0x80;

	/** @var string */
	private $bytes;

	/** @var int */
	private $flags;

	/** @var int|float */
	private $signCount;

	/** @var string|null */
	private $credentialId;

	/** @var CoseKey|null */
	private $publicKey;

	/**
	 * @param string $bytes
	 * @param int $flags
	 * @param int|float $signCount
	 * @param string|null $credentialId
	 * @param CoseKey|null $publicKey
	 */
	private function __construct($bytes, $flags, $signCount, $credentialId, $publicKey)
	{
		$this->bytes = $bytes;
		$this->flags = $flags;
		$this->signCount = $signCount;
		$this->credentialId = $credentialId;
		$this->publicKey = $publicKey;
	}

	/**
	 * @param string $bytes
	 * @return AuthenticatorData
	 * @throws VerificationException 'authenticator-data-length', 'backup-state', 'credential-id-length', 'extensions',
	 *                               'authenticator-data-trailing-bytes', or a CBOR or COSE refusal
	 */
	public static function fromBytes($bytes)
	{
		if(!is_string($bytes))
		{
			throw new InvalidArgumentException('Authenticator data is read from a string.');
		}

		$length = strlen($bytes);

		if($length < 37)
		{
			throw new VerificationException('authenticator-data-length');
		}

		$flags = ord($bytes[32]);

		if(($flags & self::BACKED_UP) && !($flags & self::BACKUP_ELIGIBLE))
		{
			throw new VerificationException('backup-state');
		}

		$signCount = ord($bytes[33]) * 16777216 + ((ord($bytes[34]) << 16) | (ord($bytes[35]) << 8) | ord($bytes[36]));
		$offset = 37;
		$credentialId = null;
		$publicKey = null;

		if($flags & self::ATTESTED_DATA)
		{
			if($length < 55)
			{
				throw new VerificationException('authenticator-data-length');
			}

			$idLength = (ord($bytes[53]) << 8) | ord($bytes[54]);

			if($idLength < 1 || $idLength > Credential::MAX_ID_LENGTH)
			{
				throw new VerificationException('credential-id-length');
			}

			if($length <= 55 + $idLength)
			{
				throw new VerificationException('authenticator-data-length');
			}

			$credentialId = (string) substr($bytes, 55, $idLength);
			$offset = 55 + $idLength;

			list($key, $end) = CborDecoder::decodeAt($bytes, $offset);
			$publicKey = CoseKey::fromCbor($key, (string) substr($bytes, $offset, $end - $offset));
			$offset = $end;
		}

		if($flags & self::EXTENSION_DATA)
		{
			if($offset === $length)
			{
				throw new VerificationException('extensions');
			}

			list($extensions, $end) = CborDecoder::decodeAt($bytes, $offset);

			if(!$extensions instanceof CborMap || $end !== $length)
			{
				throw new VerificationException('extensions');
			}

			$offset = $end;
		}

		if($offset !== $length)
		{
			throw new VerificationException('authenticator-data-trailing-bytes');
		}

		return new self($bytes, $flags, $signCount, $credentialId, $publicKey);
	}

	/**
	 * The checks registration and assertion share: rpIdHash, then user presence, then user verification.
	 *
	 * @param RelyingParty $relyingParty
	 * @throws VerificationException 'rp-id-hash', 'user-presence' or 'user-verification'
	 */
	public function verify(RelyingParty $relyingParty)
	{
		if(!hash_equals(hash('sha256', $relyingParty->getId(), true), substr($this->bytes, 0, 32)))
		{
			throw new VerificationException('rp-id-hash');
		}

		if(!($this->flags & self::USER_PRESENT))
		{
			throw new VerificationException('user-presence');
		}

		if(!($this->flags & self::USER_VERIFIED))
		{
			throw new VerificationException('user-verification');
		}
	}

	/**
	 * @return string the bytes exactly as received, which an assertion signature covers
	 */
	public function getBytes()
	{
		return $this->bytes;
	}

	/**
	 * @return int|float a float only above PHP_INT_MAX, on 32-bit PHP
	 */
	public function getSignCount()
	{
		return $this->signCount;
	}

	/**
	 * @return bool
	 */
	public function isBackupEligible()
	{
		return ($this->flags & self::BACKUP_ELIGIBLE) !== 0;
	}

	/**
	 * @return bool
	 */
	public function hasAttestedCredentialData()
	{
		return ($this->flags & self::ATTESTED_DATA) !== 0;
	}

	/**
	 * @return string|null the raw credential ID, null without attested credential data
	 */
	public function getCredentialId()
	{
		return $this->credentialId;
	}

	/**
	 * @return CoseKey|null null without attested credential data
	 */
	public function getPublicKey()
	{
		return $this->publicKey;
	}
}
