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

class RelyingPartyTest extends \Test\Unit
{
	public function testHoldsItsId()
	{
		$this->assertSame('example.org', (new RelyingParty('example.org', array('https://example.org')))->getId());
	}

	public function testAnOriginMustMatchExactly()
	{
		$relyingParty = new RelyingParty('example.org', array('https://example.org'));

		$this->assertTrue($relyingParty->hasOrigin('https://example.org'));

		$near = array(
			'https://Example.org',
			'HTTPS://example.org',
			'https://example.org/',
			'https://example.org:443',
			'http://example.org',
			'https://www.example.org',
			'https://example.org.evil.test',
			' https://example.org',
			'',
		);

		foreach($near as $origin)
		{
			$this->assertFalse($relyingParty->hasOrigin($origin), $origin);
		}
	}

	public function testAcceptsEachOfItsOrigins()
	{
		$relyingParty = new RelyingParty('example.org', array('https://example.org', 'https://www.example.org:8443'));

		$this->assertTrue($relyingParty->hasOrigin('https://example.org'));
		$this->assertTrue($relyingParty->hasOrigin('https://www.example.org:8443'));
		$this->assertFalse($relyingParty->hasOrigin('https://www.example.org'));
	}

	public function testRefusesWronglyTypedArguments()
	{
		$calls = array(
			'empty ID'      => function() { new RelyingParty('', array('https://example.org')); },
			'null ID'       => function() { new RelyingParty(null, array('https://example.org')); },
			'no origins'    => function() { new RelyingParty('example.org', array()); },
			'empty origin'  => function() { new RelyingParty('example.org', array('')); },
			'number origin' => function() { new RelyingParty('example.org', array(443)); },
			'null asked'    => function() { (new RelyingParty('example.org', array('https://example.org')))->hasOrigin(null); },
		);

		foreach($calls as $name => $call)
		{
			try
			{
				$call();
				$this->fail($name . ' was taken');
			}
			catch(InvalidArgumentException $expected)
			{
				$this->assertNotSame('', $expected->getMessage(), $name);
			}
		}
	}
}
