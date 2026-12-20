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

class CborByteStringTest extends \Test\Unit
{
	public function testHoldsItsBytes()
	{
		$this->assertSame("\x00\xff", (new CborByteString("\x00\xff"))->getBytes());
		$this->assertSame('', (new CborByteString(''))->getBytes());
	}

	public function testRefusesAWronglyTypedArgument()
	{
		foreach(array(null, 1, array(), true) as $bytes)
		{
			try
			{
				new CborByteString($bytes);
				$this->fail('took ' . gettype($bytes));
			}
			catch(InvalidArgumentException $expected)
			{
				$this->assertSame('A CBOR byte string holds a string.', $expected->getMessage());
			}
		}
	}
}
