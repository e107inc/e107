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

class Base64UrlTest extends \Test\Unit
{
	protected function _before()
	{
		require_once(e_HANDLER . 'Security/Base64Url.php');
	}

	/**
	 * RFC 4648 section 10, with the padding removed and the two characters that differ in the URL alphabet.
	 */
	public function testEncodeMatchesRfc4648()
	{
		$vectors = array(
			''          => '',
			'f'         => 'Zg',
			'fo'        => 'Zm8',
			'foo'       => 'Zm9v',
			'foob'      => 'Zm9vYg',
			'fooba'     => 'Zm9vYmE',
			'foobar'    => 'Zm9vYmFy',
			"\xfb\xff"  => '-_8',
			"\xfb\xef"  => '--8',
			"\xff\xff"  => '__8',
		);

		foreach($vectors as $raw => $text)
		{
			$raw = (string) $raw;

			$this->assertSame($text, Base64Url::encode($raw), 'encode ' . bin2hex($raw));
			$this->assertSame($raw, Base64Url::decode($text), 'decode ' . $text);
		}
	}

	public function testRoundTripOfEveryOctet()
	{
		$raw = '';

		for($octet = 0; $octet < 256; $octet++)
		{
			$raw .= chr($octet);
		}

		for($length = 0; $length <= 9; $length++)
		{
			$slice = substr($raw, 0, $length) . substr($raw, 256 - $length);

			$this->assertSame($slice, Base64Url::decode(Base64Url::encode($slice)), 'length ' . strlen($slice));
		}

		$this->assertSame($raw, Base64Url::decode(Base64Url::encode($raw)));
	}

	public function testTheEmptyStringDecodesToTheEmptyString()
	{
		$this->assertSame('', Base64Url::decode(''));
	}

	public function testDecodeRefusesTextOutsideTheStrictForm()
	{
		$this->assertFalse(Base64Url::decode('YWJj='), 'padding');
		$this->assertFalse(Base64Url::decode('YQ=='), 'padding on a short final group');
		$this->assertFalse(Base64Url::decode('YW Jj'), 'embedded space');
		$this->assertFalse(Base64Url::decode("YWJ\nj"), 'embedded newline');
		$this->assertFalse(Base64Url::decode(' YWJj'), 'leading space');
		$this->assertFalse(Base64Url::decode('YWJ+'), 'plus');
		$this->assertFalse(Base64Url::decode('YWJ/'), 'slash');
		$this->assertFalse(Base64Url::decode('Y'), 'impossible remainder');
		$this->assertFalse(Base64Url::decode('YWJja'), 'impossible remainder, longer');
		$this->assertFalse(Base64Url::decode("YWJj\0"), 'a NUL');
	}

	/**
	 * 'QQ' and 'QR' both carry the octet "A"; only the spelling that re-encodes to itself passes.
	 */
	public function testDecodeRefusesANonCanonicalFinalCharacter()
	{
		$this->assertSame('A', Base64Url::decode('QQ'));
		$this->assertFalse(Base64Url::decode('QR'), 'two characters');
		$this->assertSame('AB', Base64Url::decode('QUI'));
		$this->assertFalse(Base64Url::decode('QUJ'), 'three characters');
	}

	public function testEncodeRefusesAWronglyTypedArgument()
	{
		foreach(array(null, 12, 1.5, true, array('a')) as $argument)
		{
			try
			{
				Base64Url::encode($argument);
				$this->fail('encode() took ' . gettype($argument));
			}
			catch(InvalidArgumentException $expected)
			{
				$this->assertSame('Base64Url::encode() takes a string.', $expected->getMessage());
			}
		}
	}

	public function testDecodeRefusesAWronglyTypedArgument()
	{
		foreach(array(null, 12, 1.5, true, array('YQ')) as $argument)
		{
			try
			{
				Base64Url::decode($argument);
				$this->fail('decode() took ' . gettype($argument));
			}
			catch(InvalidArgumentException $expected)
			{
				$this->assertSame('Base64Url::decode() takes a string.', $expected->getMessage());
			}
		}
	}

	/**
	 * preg_match() answers false, not 0, when the PCRE engine gives up, and a caller can provoke that.
	 */
	public function testAPcreEngineFailureIsTreatedAsARejection()
	{
		require_once(__DIR__ . '/source_contract.php');

		$source = SourceContract::methodBody('e107\\Security\\Base64Url', 'decode');

		$this->assertSame(
			1,
			preg_match('~preg_match\([^)]*\)\s*!==\s*0~', $source),
			'a PCRE engine failure would be read as a clean alphabet'
		);
	}
}
