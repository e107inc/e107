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
 * The positive cases and most refusals are RFC 8949 Appendix A's own encodings.
 */
class CborDecoderTest extends \Test\Unit
{
	public function testDecodesTheRfc8949ExamplesItSupports()
	{
		$examples = array(
			array('00', 0),
			array('01', 1),
			array('0a', 10),
			array('17', 23),
			array('1818', 24),
			array('1819', 25),
			array('1864', 100),
			array('1903e8', 1000),
			array('1a000f4240', 1000000),
			array('20', -1),
			array('29', -10),
			array('3863', -100),
			array('3903e7', -1000),
			array('f4', false),
			array('f5', true),
			array('f6', null),
			array('40', array('bytes' => '')),
			array('4401020304', array('bytes' => '01020304')),
			array('60', ''),
			array('6161', 'a'),
			array('6449455446', 'IETF'),
			array('62225c', "\"\\"),
			array('62c3bc', "\xc3\xbc"),
			array('63e6b0b4', "\xe6\xb0\xb4"),
			array('64f0908591', "\xf0\x90\x85\x91"),
			array('80', array()),
			array('83010203', array(1, 2, 3)),
			array('8301820203820405', array(1, array(2, 3), array(4, 5))),
			array('98190102030405060708090a0b0c0d0e0f101112131415161718181819', range(1, 25)),
			array('a0', array('map' => array())),
			array('a201020304', array('map' => array(array(1, 2), array(3, 4)))),
			array('a26161016162820203', array('map' => array(array('a', 1), array('b', array(2, 3))))),
			array('826161a161626163', array('a', array('map' => array(array('b', 'c'))))),
			array('a56161614161626142616361436164614461656145', array('map' => array(
				array('a', 'A'), array('b', 'B'), array('c', 'C'), array('d', 'D'), array('e', 'E'),
			))),
		);

		foreach($examples as $example)
		{
			$this->assertSame($example[1], self::plain(CborDecoder::decode(hex2bin($example[0]))), $example[0]);
		}
	}

	public function testByteStringsAndTextStringsStayApart()
	{
		$bytes = CborDecoder::decode(hex2bin('4161'));
		$text = CborDecoder::decode(hex2bin('6161'));

		$this->assertInstanceOf('e107\WebAuthn\CborByteString', $bytes);
		$this->assertSame('a', $bytes->getBytes());
		$this->assertSame('a', $text);
	}

	public function testDoesNotDemandCanonicalEncoding()
	{
		$this->assertSame(0, CborDecoder::decode(hex2bin('1800')));
		$this->assertSame(1, CborDecoder::decode(hex2bin('190001')));
		$this->assertSame(1, CborDecoder::decode(hex2bin('1a00000001')));
		$this->assertSame(1, CborDecoder::decode(hex2bin('1b0000000000000001')));
		$this->assertSame(-1, CborDecoder::decode(hex2bin('3b0000000000000000')));
		$this->assertSame(array('bytes' => ''), self::plain(CborDecoder::decode(hex2bin('5800'))));
		$this->assertSame('a', CborDecoder::decode(hex2bin('780161')));
		$this->assertSame(array(), CborDecoder::decode(hex2bin('9800')));
		$this->assertSame(
			array('map' => array(array(3, 4), array(1, 2))),
			self::plain(CborDecoder::decode(hex2bin('a203040102'))),
			'keys out of order'
		);
	}

	public function testIntegersAtTheEdgesOfTheSigned32BitRange()
	{
		$this->assertSame(2147483647, CborDecoder::decode(hex2bin('1a7fffffff')));
		$this->assertSame(2147483647, CborDecoder::decode(hex2bin('1b000000007fffffff')));
		$this->assertSame(-2147483647 - 1, CborDecoder::decode(hex2bin('3a7fffffff')));
	}

	public function testRefusesIntegersOutsideTheSigned32BitRange()
	{
		foreach(array('1a80000000', '1b0000000080000000', '1b000000e8d4a51000', '1bffffffffffffffff', '3a80000000', '3bffffffffffffffff') as $hex)
		{
			$this->assertRefused('cbor-integer-range', hex2bin($hex), $hex);
		}
	}

	public function testRefusesIndefiniteLengths()
	{
		foreach(array('5f42010243030405ff', '7f657374726561646d696e67ff', '9fff', '9f018202039f0405ffff', 'bf61610161629f0203ffff', '83019f0203ff820405', 'ff') as $hex)
		{
			$this->assertRefused('cbor-indefinite-length', hex2bin($hex), $hex);
		}
	}

	public function testRefusesTags()
	{
		foreach(array('c074323031332d30332d32315432303a30343a30305a', 'c11a514b67b0', 'd74401020304', 'c249010000000000000000', '81c11a514b67b0') as $hex)
		{
			$this->assertRefused('cbor-tag', hex2bin($hex), $hex);
		}
	}

	public function testRefusesFloats()
	{
		foreach(array('f90000', 'f93c00', 'f97e00', 'fa47c35000', 'fa7f800000', 'fb3ff199999999999a', 'a101f93c00') as $hex)
		{
			$this->assertRefused('cbor-float', hex2bin($hex), $hex);
		}
	}

	public function testRefusesUndefined()
	{
		$this->assertRefused('cbor-undefined', hex2bin('f7'));
		$this->assertRefused('cbor-undefined', hex2bin('8201f7'), 'inside an array');
	}

	public function testRefusesUnassignedSimpleValues()
	{
		foreach(array('e0', 'f0', 'f3', 'f818', 'f8ff') as $hex)
		{
			$this->assertRefused('cbor-simple-value', hex2bin($hex), $hex);
		}
	}

	public function testRefusesReservedAdditionalInformation()
	{
		foreach(array('1c', '3d', '5e', '7c', '9d', 'be', 'dc', 'fe') as $hex)
		{
			$this->assertRefused('cbor-malformed', hex2bin($hex), $hex);
		}
	}

	public function testRefusesAnythingThatReadsPastTheEnd()
	{
		foreach(array('', '18', '1901', '1a000f42', '1b000000000000', '4401', '6261', '5affffffff', '5b0000000100000000', '830102', '8a01', 'a101', 'a2010203') as $hex)
		{
			$this->assertRefused('cbor-truncated', hex2bin($hex), $hex === '' ? 'empty' : $hex);
		}
	}

	public function testRefusesNestingDeeperThanFour()
	{
		$this->assertSame(array(array(array(array(1)))), CborDecoder::decode(hex2bin('8181818101')));
		$this->assertSame(4, self::depthOf(CborDecoder::decode(hex2bin('a101a101a101a10101'))));

		$this->assertRefused('cbor-depth', hex2bin('818181818101'), 'five arrays');
		$this->assertRefused('cbor-depth', hex2bin('a101a101a101a101a10101'), 'five maps');
		$this->assertRefused('cbor-depth', hex2bin('a1018181a101a0'), 'mixed');
	}

	public function testRefusesMoreThan64EntriesInAContainer()
	{
		$this->assertCount(64, CborDecoder::decode(hex2bin('9840' . str_repeat('00', 64))));
		$this->assertSame(64, CborDecoder::decode(hex2bin('b840' . self::integerPairs(64)))->count());

		$this->assertRefused('cbor-container-size', hex2bin('9841' . str_repeat('00', 65)), '65 items');
		$this->assertRefused('cbor-container-size', hex2bin('b841' . self::integerPairs(65)), '65 pairs');
		$this->assertRefused('cbor-container-size', hex2bin('9bffffffffffffffff'), 'a count past the integer range');
	}

	public function testRefusesInputOver64KiB()
	{
		$fits = hex2bin('59fffd') . str_repeat("\x01", 65533);
		$over = hex2bin('59fffe') . str_repeat("\x01", 65534);

		$this->assertSame(65536, strlen($fits));
		$this->assertSame(65533, strlen(CborDecoder::decode($fits)->getBytes()));

		$this->assertRefused('cbor-input-size', $over);

		try
		{
			CborDecoder::decodeAt($over . "\x00", 65537);
			$this->fail('decodeAt() read past the size limit');
		}
		catch(VerificationException $refused)
		{
			$this->assertSame('cbor-input-size', $refused->getReason());
		}
	}

	public function testRefusesMapKeysOtherThanIntegersAndText()
	{
		foreach(array('a14101f6', 'a18101f6', 'a1a0f6', 'a1f501', 'a1f601') as $hex)
		{
			$this->assertRefused('cbor-map-key', hex2bin($hex), $hex);
		}
	}

	public function testRefusesDuplicateMapKeys()
	{
		$this->assertRefused('cbor-duplicate-key', hex2bin('a201020103'), 'integer');
		$this->assertRefused('cbor-duplicate-key', hex2bin('a2616101616102'), 'text');
		$this->assertRefused('cbor-duplicate-key', hex2bin('a20102180103'), 'the same integer spelt two ways');
	}

	public function testAnIntegerKeyAndATextKeyWithTheSameDigitsAreDifferentKeys()
	{
		$map = CborDecoder::decode(hex2bin('a20102613103'));

		$this->assertSame(2, $map->get(1));
		$this->assertSame(3, $map->get('1'));
		$this->assertSame(array(1, '1'), $map->keys());
	}

	public function testRefusesTextThatIsNotUtf8()
	{
		foreach(array('62c328', '63eda080', '62c0af', '64f4908080', '61ff') as $hex)
		{
			$this->assertRefused('cbor-utf8', hex2bin($hex), $hex);
		}

		$this->assertSame(array('bytes' => 'c328'), self::plain(CborDecoder::decode(hex2bin('42c328'))), 'a byte string may hold anything');
	}

	public function testDecodeRefusesTrailingBytes()
	{
		$this->assertRefused('cbor-trailing-bytes', hex2bin('0000'));
		$this->assertRefused('cbor-trailing-bytes', hex2bin('8001'));
		$this->assertRefused('cbor-trailing-bytes', hex2bin('a0f6'));
	}

	public function testDecodeAtReadsOneItemAndSaysWhereItEnded()
	{
		$data = "\xff\xff" . hex2bin('a201020304') . "\x00\x01";

		list($map, $end) = CborDecoder::decodeAt($data, 2);

		$this->assertSame(array('map' => array(array(1, 2), array(3, 4))), self::plain($map));
		$this->assertSame(7, $end);

		list($next, $end) = CborDecoder::decodeAt($data, $end);

		$this->assertSame(0, $next);
		$this->assertSame(8, $end);
	}

	public function testDecodeAtStillRefusesWhatDecodeRefuses()
	{
		try
		{
			CborDecoder::decodeAt("\x00" . hex2bin('4401'), 1);
			$this->fail('a truncated item was accepted');
		}
		catch(VerificationException $refused)
		{
			$this->assertSame('cbor-truncated', $refused->getReason());
		}

		try
		{
			CborDecoder::decodeAt("\x00", 1);
			$this->fail('an offset at the end was read as an item');
		}
		catch(VerificationException $refused)
		{
			$this->assertSame('cbor-truncated', $refused->getReason());
		}
	}

	public function testRefusesAWronglyTypedArgument()
	{
		foreach(array(null, 0, array(), 1.5) as $data)
		{
			try
			{
				CborDecoder::decode($data);
				$this->fail('decode() took ' . gettype($data));
			}
			catch(InvalidArgumentException $expected)
			{
				$this->assertSame('CBOR is decoded from a string.', $expected->getMessage());
			}
		}

		foreach(array(-1, 2, '0', 1.0, null) as $offset)
		{
			try
			{
				CborDecoder::decodeAt("\x00", $offset);
				$this->fail('decodeAt() took offset ' . var_export($offset, true));
			}
			catch(InvalidArgumentException $expected)
			{
				$this->assertSame('The offset lies outside the data.', $expected->getMessage());
			}
		}
	}

	/**
	 * @param string $reason
	 * @param string $data
	 * @param string $message
	 */
	private function assertRefused($reason, $data, $message = '')
	{
		try
		{
			$item = CborDecoder::decode($data);
		}
		catch(VerificationException $refused)
		{
			$this->assertSame($reason, $refused->getReason(), $message);

			return;
		}

		$this->fail('accepted ' . $message . ' as ' . var_export(self::plain($item), true));
	}

	/**
	 * @param mixed $item
	 * @return mixed the item with byte strings and maps spelt as arrays, for assertSame()
	 */
	private static function plain($item)
	{
		if($item instanceof CborByteString)
		{
			return array('bytes' => bin2hex($item->getBytes()));
		}

		if($item instanceof CborMap)
		{
			$pairs = array();

			foreach($item->keys() as $key)
			{
				$pairs[] = array($key, self::plain($item->get($key)));
			}

			return array('map' => $pairs);
		}

		if(is_array($item))
		{
			$plain = array();

			foreach($item as $element)
			{
				$plain[] = self::plain($element);
			}

			return $plain;
		}

		return $item;
	}

	/**
	 * @param mixed $item
	 * @return int
	 */
	private static function depthOf($item)
	{
		if($item instanceof CborMap)
		{
			$deepest = 0;

			foreach($item->keys() as $key)
			{
				$deepest = max($deepest, self::depthOf($item->get($key)));
			}

			return $deepest + 1;
		}

		return 0;
	}

	/**
	 * @param int $count
	 * @return string hex of that many integer keys, 0 upwards, each mapped to 0
	 */
	private static function integerPairs($count)
	{
		$hex = '';

		for($key = 0; $key < $count; $key++)
		{
			$hex .= ($key < 24 ? sprintf('%02x', $key) : sprintf('18%02x', $key)) . '00';
		}

		return $hex;
	}
}
