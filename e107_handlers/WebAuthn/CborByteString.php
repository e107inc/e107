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
 * A CBOR byte string, which {@see CborDecoder} keeps apart from a text string.
 *
 * @internal
 */
final class CborByteString
{
	/** @var string */
	private $bytes;

	/**
	 * @param string $bytes
	 */
	public function __construct($bytes)
	{
		if(!is_string($bytes))
		{
			throw new InvalidArgumentException('A CBOR byte string holds a string.');
		}

		$this->bytes = $bytes;
	}

	/**
	 * @return string
	 */
	public function getBytes()
	{
		return $this->bytes;
	}
}
