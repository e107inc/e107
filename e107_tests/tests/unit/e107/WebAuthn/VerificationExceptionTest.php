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

class VerificationExceptionTest extends \Test\Unit
{
	public function testCarriesTheReasonAndNothingElse()
	{
		$refused = new VerificationException('origin');

		$this->assertInstanceOf('Exception', $refused);
		$this->assertSame('origin', $refused->getReason());
		$this->assertSame('origin', $refused->getMessage());
		$this->assertSame(0, $refused->getCode());
		$this->assertNull($refused->getPrevious());
	}

	public function testRefusesAReasonThatIsNotANonEmptyString()
	{
		foreach(array('', null, 1, array('origin')) as $reason)
		{
			try
			{
				new VerificationException($reason);
				$this->fail('took ' . var_export($reason, true));
			}
			catch(InvalidArgumentException $expected)
			{
				$this->assertSame('A refusal is named by a non-empty token.', $expected->getMessage());
			}
		}
	}
}
