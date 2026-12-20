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
 * A passkey as the site stores it: what {@see Registration::verify()} returns and {@see Assertion::verify()} checks against.
 */
final class Credential
{
	const MAX_ID_LENGTH = 1023;

	/** @var string */
	private $id;

	/** @var string */
	private $publicKey;

	/** @var int */
	private $algorithm;

	/** @var int|float */
	private $signCount;

	/** @var bool */
	private $backupEligible;

	/** @var list<string> */
	private $transports;

	/**
	 * @param string $id the raw credential ID, 1 to 1023 bytes
	 * @param string $publicKey the COSE key bytes, as {@see Credential::getPublicKey()} gave them
	 * @param int $algorithm one of {@see Registration::ALGORITHMS}
	 * @param int|float $signCount 0 to 4294967295; a whole float only where that exceeds PHP_INT_MAX, on 32-bit PHP
	 * @param bool $backupEligible
	 * @param list<string> $transports tokens other than usb, nfc, ble, smart-card, hybrid and internal are dropped
	 */
	public function __construct($id, $publicKey, $algorithm, $signCount, $backupEligible, array $transports = array())
	{
		if(!is_string($id) || $id === '' || strlen($id) > self::MAX_ID_LENGTH)
		{
			throw new InvalidArgumentException('A credential ID is 1 to 1023 bytes.');
		}

		if(!is_string($publicKey) || $publicKey === '')
		{
			throw new InvalidArgumentException('A public key is a non-empty string.');
		}

		if(!in_array($algorithm, Registration::ALGORITHMS, true))
		{
			throw new InvalidArgumentException('The algorithm is one of Registration::ALGORITHMS.');
		}

		if(!self::isSignCount($signCount))
		{
			throw new InvalidArgumentException('A sign count is a whole number from 0 to 4294967295.');
		}

		if(!is_bool($backupEligible))
		{
			throw new InvalidArgumentException('Backup eligibility is a boolean.');
		}

		$this->id = $id;
		$this->publicKey = $publicKey;
		$this->algorithm = $algorithm;
		$this->signCount = $signCount;
		$this->backupEligible = $backupEligible;
		$this->transports = self::knownTransports($transports);
	}

	/**
	 * @return string the raw credential ID
	 */
	public function getId()
	{
		return $this->id;
	}

	/**
	 * @return string the COSE key bytes
	 */
	public function getPublicKey()
	{
		return $this->publicKey;
	}

	/**
	 * @return int -7 for ES256 or -257 for RS256
	 */
	public function getAlgorithm()
	{
		return $this->algorithm;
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
		return $this->backupEligible;
	}

	/**
	 * @return list<string> the known transport tokens, each once, in the order given
	 */
	public function getTransports()
	{
		return $this->transports;
	}

	/**
	 * @param mixed $value
	 * @return bool
	 */
	private static function isSignCount($value)
	{
		if(is_int($value))
		{
			return $value >= 0 && $value <= 4294967295;
		}

		return is_float($value) && $value > PHP_INT_MAX && $value <= 4294967295 && floor($value) === $value;
	}

	/**
	 * @param array $transports
	 * @return list<string>
	 */
	private static function knownTransports(array $transports)
	{
		$known = array();

		foreach($transports as $transport)
		{
			if(!is_string($transport))
			{
				throw new InvalidArgumentException('A transport is a string.');
			}

			if(in_array($transport, array('usb', 'nfc', 'ble', 'smart-card', 'hybrid', 'internal'), true) && !in_array($transport, $known, true))
			{
				$known[] = $transport;
			}
		}

		return $known;
	}
}
