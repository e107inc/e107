<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\Security;

use InvalidArgumentException;

/**
 * Base64url without padding (RFC 4648 section 5), decoded strictly.
 */
final class Base64Url
{
	/**
	 * @param string $raw
	 * @return string
	 * @throws InvalidArgumentException when $raw is not a string
	 */
	public static function encode($raw)
	{
		if(!is_string($raw))
		{
			throw new InvalidArgumentException('Base64Url::encode() takes a string.');
		}

		return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
	}

	/**
	 * Refuses whitespace, padding, any character outside the alphabet and any spelling that does not re-encode to itself.
	 *
	 * @param string $text
	 * @return string|false the raw octets, '' for '', false for text outside the strict form
	 * @throws InvalidArgumentException when $text is not a string
	 */
	public static function decode($text)
	{
		if(!is_string($text))
		{
			throw new InvalidArgumentException('Base64Url::decode() takes a string.');
		}

		if(preg_match('/[^A-Za-z0-9\-_]/', $text) !== 0)
		{
			return false;
		}

		$remainder = strlen($text) % 4;

		if($remainder === 1)
		{
			return false;
		}

		$padded = $remainder === 0 ? $text : $text . str_repeat('=', 4 - $remainder);
		$raw = base64_decode(strtr($padded, '-_', '+/'), true);

		if($raw === false || self::encode($raw) !== $text)
		{
			return false;
		}

		return $raw;
	}
}
