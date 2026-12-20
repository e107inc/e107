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
 * Strict CBOR (RFC 8949) for untrusted input: integers, byte and text strings, arrays, maps, false, true and null.
 *
 * Text comes back as a string, a byte string as a {@see CborByteString}, an array as a list and a map as a {@see CborMap}.
 * Refused: indefinite lengths, tags, floats, undefined, other simple values, integers outside the signed 32-bit range,
 * anything that reads past the end, containers more than four deep or with more than 64 entries, input over 64 KiB,
 * map keys other than integers and text, duplicate keys and text that is not UTF-8. Canonical encoding is not demanded.
 *
 * @internal
 */
final class CborDecoder
{
	const MAX_INPUT_LENGTH = 65536;

	const MAX_DEPTH = 4;

	const MAX_ENTRIES = 64;

	/** @var string */
	private $data;

	/** @var int */
	private $length;

	/** @var int */
	private $offset;

	/**
	 * @param string $data
	 * @param int $offset
	 */
	private function __construct($data, $offset)
	{
		$this->data = $data;
		$this->length = strlen($data);
		$this->offset = $offset;
	}

	/**
	 * One item that takes up the whole of $data.
	 *
	 * @param string $data
	 * @return int|string|bool|null|list<mixed>|CborByteString|CborMap
	 * @throws VerificationException
	 */
	public static function decode($data)
	{
		$decoder = self::open($data, 0);
		$item = $decoder->readItem(1);

		if($decoder->offset !== $decoder->length)
		{
			throw new VerificationException('cbor-trailing-bytes');
		}

		return $item;
	}

	/**
	 * One item that starts at $offset and may have more data after it.
	 *
	 * @param string $data
	 * @param int $offset
	 * @return array{0: int|string|bool|null|list<mixed>|CborByteString|CborMap, 1: int} the item and the offset just past it
	 * @throws VerificationException
	 */
	public static function decodeAt($data, $offset)
	{
		$decoder = self::open($data, $offset);
		$item = $decoder->readItem(1);

		return array($item, $decoder->offset);
	}

	/**
	 * @param string $data
	 * @param int $offset
	 * @return CborDecoder
	 */
	private static function open($data, $offset)
	{
		if(!is_string($data))
		{
			throw new InvalidArgumentException('CBOR is decoded from a string.');
		}

		if(!is_int($offset) || $offset < 0 || $offset > strlen($data))
		{
			throw new InvalidArgumentException('The offset lies outside the data.');
		}

		if(strlen($data) > self::MAX_INPUT_LENGTH)
		{
			throw new VerificationException('cbor-input-size');
		}

		return new self($data, $offset);
	}

	/**
	 * @param int $depth of the item, the outermost being 1
	 * @return int|string|bool|null|list<mixed>|CborByteString|CborMap
	 */
	private function readItem($depth)
	{
		$initial = ord($this->take(1));
		$major = $initial >> 5;
		$info = $initial & 0x1f;

		if($info === 31)
		{
			throw new VerificationException('cbor-indefinite-length');
		}

		if($info > 27)
		{
			throw new VerificationException('cbor-malformed');
		}

		switch($major)
		{
			case 0:
				return $this->readInteger($info);
			case 1:
				return -1 - $this->readInteger($info);
			case 2:
				return new CborByteString($this->take($this->readLength($info)));
			case 3:
				return $this->readText($info);
			case 4:
				return $this->readArray($info, $depth);
			case 5:
				return $this->readMap($info, $depth);
			case 6:
				throw new VerificationException('cbor-tag');
			default:
				return $this->readSimple($info);
		}
	}

	/**
	 * @param int $info
	 * @return int
	 */
	private function readInteger($info)
	{
		$value = $this->readArgument($info);

		if($value === false)
		{
			throw new VerificationException('cbor-integer-range');
		}

		return $value;
	}

	/**
	 * @param int $info
	 * @return int
	 */
	private function readLength($info)
	{
		$length = $this->readArgument($info);

		if($length === false)
		{
			throw new VerificationException('cbor-truncated');
		}

		return $length;
	}

	/**
	 * @param int $info
	 * @return string
	 */
	private function readText($info)
	{
		$text = $this->take($this->readLength($info));

		if(preg_match('//u', $text) !== 1)
		{
			throw new VerificationException('cbor-utf8');
		}

		return $text;
	}

	/**
	 * @param int $info
	 * @param int $depth
	 * @return list<mixed>
	 */
	private function readArray($info, $depth)
	{
		$count = $this->openContainer($info, $depth);
		$items = array();

		for($index = 0; $index < $count; $index++)
		{
			$items[] = $this->readItem($depth + 1);
		}

		return $items;
	}

	/**
	 * @param int $info
	 * @param int $depth
	 * @return CborMap
	 */
	private function readMap($info, $depth)
	{
		$count = $this->openContainer($info, $depth);
		$pairs = array();

		for($index = 0; $index < $count; $index++)
		{
			$key = $this->readItem($depth + 1);
			$pairs[] = array($key, $this->readItem($depth + 1));
		}

		return new CborMap($pairs);
	}

	/**
	 * @param int $info
	 * @param int $depth
	 * @return int
	 */
	private function openContainer($info, $depth)
	{
		if($depth > self::MAX_DEPTH)
		{
			throw new VerificationException('cbor-depth');
		}

		$count = $this->readArgument($info);

		if($count === false || $count > self::MAX_ENTRIES)
		{
			throw new VerificationException('cbor-container-size');
		}

		return $count;
	}

	/**
	 * @param int $info
	 * @return bool|null
	 */
	private function readSimple($info)
	{
		switch($info)
		{
			case 20:
				return false;
			case 21:
				return true;
			case 22:
				return null;
			case 23:
				throw new VerificationException('cbor-undefined');
			case 25:
			case 26:
			case 27:
				throw new VerificationException('cbor-float');
			default:
				throw new VerificationException('cbor-simple-value');
		}
	}

	/**
	 * The argument of an initial byte, read the same way on 32-bit and 64-bit PHP.
	 *
	 * @param int $info the low five bits, 0 to 27
	 * @return int|false false when it exceeds 2147483647
	 */
	private function readArgument($info)
	{
		if($info < 24)
		{
			return $info;
		}

		$significant = ltrim($this->take(1 << ($info - 24)), "\0");
		$width = strlen($significant);

		if($width > 4 || ($width === 4 && ord($significant[0]) > 0x7f))
		{
			return false;
		}

		$value = 0;

		for($index = 0; $index < $width; $index++)
		{
			$value = ($value << 8) | ord($significant[$index]);
		}

		return $value;
	}

	/**
	 * @param int $count
	 * @return string
	 */
	private function take($count)
	{
		if($count > $this->length - $this->offset)
		{
			throw new VerificationException('cbor-truncated');
		}

		if($count === 0)
		{
			return '';
		}

		$bytes = (string) substr($this->data, $this->offset, $count);
		$this->offset += $count;

		return $bytes;
	}
}
