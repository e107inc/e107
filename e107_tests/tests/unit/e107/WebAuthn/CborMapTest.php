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

class CborMapTest extends \Test\Unit
{
	public function testKeysKeepTheirTypeAndOrder()
	{
		$map = new CborMap(array(array(3, 'x'), array('3', 'y'), array(-1, null)));

		$this->assertSame(array(3, '3', -1), $map->keys());
		$this->assertSame(3, $map->count());
		$this->assertSame('x', $map->get(3));
		$this->assertSame('y', $map->get('3'));
		$this->assertTrue($map->has(-1));
		$this->assertNull($map->get(-1));
		$this->assertFalse($map->has(4));
		$this->assertFalse($map->has('-1'));
		$this->assertNull($map->get(4));
	}

	public function testAnEmptyMap()
	{
		$map = new CborMap(array());

		$this->assertSame(array(), $map->keys());
		$this->assertSame(0, $map->count());
	}

	public function testRefusesAKeyThatIsNeitherAnIntegerNorText()
	{
		$keys = array(new CborByteString('a'), true, false, null, array(), 1.5, new CborMap(array()));

		foreach($keys as $key)
		{
			try
			{
				new CborMap(array(array($key, 1)));
				$this->fail('took a key of type ' . gettype($key));
			}
			catch(VerificationException $refused)
			{
				$this->assertSame('cbor-map-key', $refused->getReason());
			}
		}
	}

	public function testRefusesADuplicateKey()
	{
		foreach(array(1, 'a', '') as $key)
		{
			try
			{
				new CborMap(array(array($key, 1), array('other', 2), array($key, 3)));
				$this->fail('took ' . var_export($key, true) . ' twice');
			}
			catch(VerificationException $refused)
			{
				$this->assertSame('cbor-duplicate-key', $refused->getReason());
			}
		}
	}

	public function testRefusesSomethingOtherThanPairs()
	{
		foreach(array(array(1), array(array(1)), array(array(1, 2, 3)), array('x'), array(array(1 => 'a', 2 => 'b'))) as $pairs)
		{
			try
			{
				new CborMap($pairs);
				$this->fail('took ' . var_export($pairs, true));
			}
			catch(InvalidArgumentException $expected)
			{
				$this->assertSame('A CBOR map is built from key and value pairs.', $expected->getMessage());
			}
		}
	}

	public function testLookupRefusesAWronglyTypedKey()
	{
		$map = new CborMap(array(array(1, 'a')));

		foreach(array(1.0, null, true, array(1)) as $key)
		{
			foreach(array('has', 'get') as $method)
			{
				try
				{
					$map->$method($key);
					$this->fail($method . '() took ' . gettype($key));
				}
				catch(InvalidArgumentException $expected)
				{
					$this->assertSame('A CBOR map key is an integer or a string.', $expected->getMessage());
				}
			}
		}
	}
}
