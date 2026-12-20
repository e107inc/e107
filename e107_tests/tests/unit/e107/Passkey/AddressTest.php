<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\Passkey;

class AddressTest extends \Test\Unit
{
	use \Test\PasskeyFixtures;

	public function testAnHttpsSiteUrlIsItsOwnRelyingPartyAndOrigin()
	{
		$party = Address::relyingParty('https://example.org/');

		self::assertSame('example.org', $party->getId());
		self::assertTrue($party->hasOrigin('https://example.org'));
		self::assertFalse($party->hasOrigin('http://example.org'));
		self::assertFalse($party->hasOrigin('https://example.org:443'));
	}

	public function testThePathIsIgnored()
	{
		$party = Address::relyingParty('https://example.org/e107/site/');

		self::assertSame('example.org', $party->getId());
		self::assertTrue($party->hasOrigin('https://example.org'));
		self::assertTrue(Address::isRequestAt('example.org', 'https://example.org/e107/site/'));
		self::assertSame('example.org', Address::relyingParty('https://example.org')->getId(), 'no path at all');
	}

	public function testTheDefaultPortIsDroppedAndAnotherKept()
	{
		$default = Address::relyingParty('https://example.org:443/');
		$other = Address::relyingParty('https://example.org:8443/');

		self::assertTrue($default->hasOrigin('https://example.org'));
		self::assertSame('example.org', $other->getId());
		self::assertTrue($other->hasOrigin('https://example.org:8443'));
		self::assertFalse($other->hasOrigin('https://example.org'));
	}

	public function testAnUpperCaseSiteUrlIsLowerCased()
	{
		$party = Address::relyingParty('HTTPS://WWW.Example.ORG:8443/Site/');

		self::assertSame('example.org', $party->getId());
		self::assertTrue($party->hasOrigin('https://www.example.org:8443'));
	}

	public function testOneLeadingWwwLeavesTheIdWhenADotRemains()
	{
		$twin = Address::relyingParty('https://www.example.org/');

		self::assertSame('example.org', $twin->getId());
		self::assertTrue($twin->hasOrigin('https://www.example.org'));
		self::assertFalse($twin->hasOrigin('https://example.org'), 'the bare twin is another origin');
		self::assertSame('www.example.org', Address::relyingParty('https://www.www.example.org/')->getId());
		self::assertSame('wwwexample.org', Address::relyingParty('https://wwwexample.org/')->getId());
		self::assertSame('shop.www.example.org', Address::relyingParty('https://shop.www.example.org/')->getId());
		self::assertSame('www.intranet', Address::relyingParty('https://www.intranet/')->getId(), 'a single label is a public suffix to a browser');
	}

	public function testAnHttpSiteUrlIsRefused()
	{
		self::assertNull(Address::relyingParty('http://example.org/'));
		self::assertNull(Address::relyingParty('http://www.example.org:8080/'));
		self::assertFalse(Address::isRequestAt('example.org', 'http://example.org/'));
	}

	public function testLocalhostTakesTheSiteUrlsSchemeAndPort()
	{
		$plain = Address::relyingParty('http://localhost:8080/e107/');
		$secure = Address::relyingParty('https://LocalHost/');

		self::assertSame('localhost', $plain->getId());
		self::assertTrue($plain->hasOrigin('http://localhost:8080'));
		self::assertFalse($plain->hasOrigin('https://localhost:8080'));
		self::assertTrue(Address::isRequestAt('localhost:8080', 'http://localhost:8080/e107/'));
		self::assertFalse(Address::isRequestAt('localhost', 'http://localhost:8080/e107/'));
		self::assertTrue(Address::relyingParty('http://localhost:80/')->hasOrigin('http://localhost'));
		self::assertSame('localhost', $secure->getId());
		self::assertTrue($secure->hasOrigin('https://localhost'));
		self::assertFalse($secure->hasOrigin('http://localhost'));
	}

	public function testLocalhostTakesNoSchemeButHttpAndHttps()
	{
		foreach(array('ftp://localhost/', 'javascript://localhost/', 'data://localhost/') as $siteUrl)
		{
			self::assertNull(Address::relyingParty($siteUrl), $siteUrl);
		}
	}

	public function testIpLiteralsAreRefused()
	{
		foreach(array('192.0.2.1', '192.0.2.1:443', '127.0.0.1', '0x7f.0x1', '[2001:db8::1]', '[::1]:8443') as $host)
		{
			self::assertNull(Address::relyingParty('https://'.$host.'/'), $host);
		}
	}

	public function testAHostWithoutADotIsRefused()
	{
		foreach(array('intranet', 'intranet:8443', 'localhost.', 'local-host') as $host)
		{
			self::assertNull(Address::relyingParty('https://'.$host.'/'), $host);
		}
	}

	public function testAnEmptyOrMalformedSiteUrlIsRefused()
	{
		$malformed = array(
			'', '/', 'example.org', '//example.org/', 'https:/example.org/', 'https://', 'https://:443/', 'https://.example.org/',
			'https://example..org/', 'https://example.org./', 'https://example.org:/', 'https://example.org:0/',
			'https://example.org:65536/', 'https://example.org:08443/', 'https://exa mple.org/', 'https://user@example.org/',
			'https://user:secret@example.org/', 'https://example.org/?lang=en', 'https://example.org/#top', "https://example.org/\n",
			' https://example.org/', "https://ex\xc3\xa4mple.org/", 'https://'.str_repeat('a', 250).'.org/',
		);

		foreach($malformed as $siteUrl)
		{
			self::assertNull(Address::relyingParty($siteUrl), var_export($siteUrl, true));
			self::assertFalse(Address::isRequestAt('example.org', $siteUrl), var_export($siteUrl, true));
		}

		self::assertSame('example.org', Address::relyingParty('https://example.org:65535/')->getId());
	}

	public function testARequestIsAtTheSiteUrlsHostAndPortAlone()
	{
		self::assertTrue(Address::isRequestAt('example.org', 'https://example.org/'));
		self::assertTrue(Address::isRequestAt('Example.ORG:443', 'https://example.org/'), 'the scheme\'s default port and case');
		self::assertTrue(Address::isRequestAt('example.org:8443', 'https://example.org:8443/'));

		$elsewhere = array(
			'example.org:2096'     => 'https://example.org/',
			'example.org:80'       => 'https://example.org/',
			'example.org'          => 'https://example.org:8443/',
			'example.org:443'      => 'https://example.org:8443/',
			'www.example.org'      => 'https://example.org/',
			'shop.example.org'     => 'https://example.org/',
			'org'                  => 'https://example.org/',
			'example.org.'         => 'https://example.org/',
			''                     => 'https://example.org/',
		);

		foreach($elsewhere as $host => $siteUrl)
		{
			self::assertFalse(Address::isRequestAt((string) $host, $siteUrl), $host.' at '.$siteUrl);
		}

		self::assertFalse(Address::isRequestAt('example.org', 'https://www.example.org/'), 'the bare twin of a www Site URL');
	}

	public function testAWronglyTypedArgumentIsRefused()
	{
		self::assertEachRefusedAsAnInvalidArgument(array(
			function () { Address::relyingParty(null); },
			function () { Address::relyingParty(array('https://example.org/')); },
			function () { Address::isRequestAt(null, 'https://example.org/'); },
			function () { Address::isRequestAt('example.org', null); },
		));
	}
}
