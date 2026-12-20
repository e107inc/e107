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

class CredentialTest extends \Test\Unit
{
	public function testHoldsWhatItWasGiven()
	{
		$credential = new Credential("\x01\x02", 'cose', -257, 7, true, array('usb', 'nfc'));

		$this->assertSame("\x01\x02", $credential->getId());
		$this->assertSame('cose', $credential->getPublicKey());
		$this->assertSame(-257, $credential->getAlgorithm());
		$this->assertSame(7, $credential->getSignCount());
		$this->assertTrue($credential->isBackupEligible());
		$this->assertSame(array('usb', 'nfc'), $credential->getTransports());
		$this->assertSame(array(), (new Credential('a', 'cose', -7, 0, false))->getTransports());
	}

	public function testKeepsOnlyKnownTransportsEachOnce()
	{
		$credential = new Credential('a', 'cose', -7, 0, false, array('usb', 'carrier-pigeon', 'internal', 'usb', 'USB', 'hybrid', 'smart-card', 'ble', 'nfc', 'cable'));

		$this->assertSame(array('usb', 'internal', 'hybrid', 'smart-card', 'ble', 'nfc'), $credential->getTransports());
	}

	public function testTakesTheWholeUnsignedRangeOfASignCount()
	{
		$this->assertSame(0, (new Credential('a', 'cose', -7, 0, false))->getSignCount());
		$this->assertSame(PHP_INT_SIZE === 8 ? 4294967295 : 4294967295.0, (new Credential('a', 'cose', -7, PHP_INT_SIZE === 8 ? 4294967295 : 4294967295.0, false))->getSignCount());
	}

	public function testTakesAnIdOf1To1023Bytes()
	{
		$this->assertSame(1023, strlen((new Credential(str_repeat('a', 1023), 'cose', -7, 0, false))->getId()));
	}

	public function testRefusesWronglyTypedArguments()
	{
		$beyond = PHP_INT_SIZE === 8 ? 4294967296 : 4294967296.0;
		$arguments = array(
			'empty ID'          => array('', 'cose', -7, 0, false, array()),
			'1024-byte ID'      => array(str_repeat('a', 1024), 'cose', -7, 0, false, array()),
			'null ID'           => array(null, 'cose', -7, 0, false, array()),
			'empty key'         => array('a', '', -7, 0, false, array()),
			'null key'          => array('a', null, -7, 0, false, array()),
			'EdDSA'             => array('a', 'cose', -8, 0, false, array()),
			'ES384'             => array('a', 'cose', -35, 0, false, array()),
			'algorithm as text' => array('a', 'cose', '-7', 0, false, array()),
			'negative count'    => array('a', 'cose', -7, -1, false, array()),
			'count past 32 bits' => array('a', 'cose', -7, $beyond, false, array()),
			'count as text'     => array('a', 'cose', -7, '1', false, array()),
			'count as a float'  => array('a', 'cose', -7, 1.0, false, array()),
			'fractional count'  => array('a', 'cose', -7, 4294967294.5, false, array()),
			'eligibility as 1'  => array('a', 'cose', -7, 0, 1, array()),
			'transport number'  => array('a', 'cose', -7, 0, false, array(1)),
			'transport null'    => array('a', 'cose', -7, 0, false, array(null)),
		);

		foreach($arguments as $name => $argument)
		{
			try
			{
				new Credential($argument[0], $argument[1], $argument[2], $argument[3], $argument[4], $argument[5]);
				$this->fail($name . ' was taken');
			}
			catch(InvalidArgumentException $expected)
			{
				$this->assertNotSame('', $expected->getMessage(), $name);
			}
		}
	}
}
