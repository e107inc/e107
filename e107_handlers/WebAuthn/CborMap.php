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
 * A CBOR map keyed by integers and text, where the integer 1 and the text "1" are two different keys.
 *
 * @internal
 */
final class CborMap
{
	/** @var array<string, int|string> */
	private $keys = array();

	/** @var array<string, mixed> */
	private $values = array();

	/**
	 * @param list<array{0: mixed, 1: mixed}> $pairs each key with its value, in the order they were encoded
	 * @throws VerificationException 'cbor-map-key' for a key that is neither an integer nor text, 'cbor-duplicate-key'
	 */
	public function __construct(array $pairs)
	{
		foreach($pairs as $pair)
		{
			if(!is_array($pair) || count($pair) !== 2 || !array_key_exists(0, $pair) || !array_key_exists(1, $pair))
			{
				throw new InvalidArgumentException('A CBOR map is built from key and value pairs.');
			}

			if(!is_int($pair[0]) && !is_string($pair[0]))
			{
				throw new VerificationException('cbor-map-key');
			}

			$index = self::indexOf($pair[0]);

			if(array_key_exists($index, $this->keys))
			{
				throw new VerificationException('cbor-duplicate-key');
			}

			$this->keys[$index] = $pair[0];
			$this->values[$index] = $pair[1];
		}
	}

	/**
	 * @param int|string $key
	 * @return bool
	 */
	public function has($key)
	{
		return array_key_exists(self::indexOf($key), $this->keys);
	}

	/**
	 * @param int|string $key
	 * @return mixed null when absent, so ask {@see CborMap::has()} where a null value matters
	 */
	public function get($key)
	{
		$index = self::indexOf($key);

		return array_key_exists($index, $this->values) ? $this->values[$index] : null;
	}

	/**
	 * @return list<int|string> in the order they were encoded
	 */
	public function keys()
	{
		return array_values($this->keys);
	}

	/**
	 * @return int
	 */
	public function count()
	{
		return count($this->keys);
	}

	/**
	 * @param int|string $key
	 * @return string
	 */
	private static function indexOf($key)
	{
		if(is_int($key))
		{
			return 'i' . $key;
		}

		if(is_string($key))
		{
			return 't' . $key;
		}

		throw new InvalidArgumentException('A CBOR map key is an integer or a string.');
	}
}
