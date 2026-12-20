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
use Test\SoftwareAuthenticator;
use Test\WebAuthnRefusal;

class CredentialJsonTest extends \Test\Unit
{
	public function testReadsTheMembersItIsAskedFor()
	{
		$credential = CredentialJson::fromText(self::json());

		$this->assertSame("\x01\x02\x03", $credential->getId());
		$this->assertSame('{"type":"webauthn.get"}', $credential->getBytes('clientDataJSON'));
		$this->assertSame('', $credential->getBytes('empty'));
		$this->assertSame("\xfb\xff", $credential->getOptionalBytes('userHandle'));
		$this->assertSame('', $credential->getOptionalBytes('absent'));
		$this->assertSame('', $credential->getOptionalBytes('nothing'));
		$this->assertSame(array('usb', 'carrier-pigeon'), $credential->getTransports());
		$this->assertSame(array(), CredentialJson::fromText(self::json(array('transports' => null), true))->getTransports());
	}

	public function testReadsIdAndIgnoresRawId()
	{
		$this->assertSame("\x01\x02\x03", CredentialJson::fromText(self::json(array(), false, array('rawId' => 'BAUG')))->getId());
	}

	public function testRefusesWhatIsNotAJsonObject()
	{
		$deep = '{"type":"public-key","id":"AQID","response":{"a":{"b":{"c":{"d":{"e":{"f":{"g":1}}}}}}}}';

		foreach(array('', 'null', '[]', '"public-key"', '{', "\xef\xbb\xbf" . self::json(), $deep) as $text)
		{
			$this->assertSame('response-json', self::refusalOf($text), $text);
		}

		$this->assertSame('accepted', self::refusalOf(str_replace('{"g":1}', '1', $deep)), 'eight deep');
	}

	public function testTreatsAMemberNameStartingWithNulLikeAnyOther()
	{
		$this->assertSame('credential-type', self::refusalOf(json_encode(array("\0" => 1))), 'nothing else');
		$this->assertSame('accepted', self::refusalOf(self::json(array("\0" => 1), false, array("\0" => 1))), 'beside the members read');
	}

	public function testRefusesACredentialTypeOtherThanPublicKey()
	{
		foreach(array('Public-Key', 'public-key ', '', 1, null) as $type)
		{
			$this->assertSame('credential-type', self::refusalOf(self::json(array(), false, array('type' => $type))), var_export($type, true));
		}
	}

	public function testRefusesAnIdThatIsNotStrictBase64UrlOf1To1023Bytes()
	{
		$ids = array(null, 1, '', 'AQ+D', 'AQI=', 'AQIDB', 'AQ ID', SoftwareAuthenticator::base64url(str_repeat('a', 1024)));

		foreach($ids as $id)
		{
			$this->assertSame('credential-id', self::refusalOf(self::json(array(), false, array('id' => $id))), var_export($id, true));
		}

		$this->assertSame('accepted', self::refusalOf(self::json(array(), false, array('id' => SoftwareAuthenticator::base64url(str_repeat('a', 1023))))), '1023 bytes');
	}

	public function testRefusesAResponseThatIsNotAnObject()
	{
		foreach(array(null, array(), array('clientDataJSON'), 'response', 1) as $response)
		{
			$this->assertSame('response-member', self::refusalOf(self::json(array(), false, array('response' => $response))), var_export($response, true));
		}
	}

	public function testRefusesAMemberThatIsAbsentOrNotStrictBase64Url()
	{
		$credential = CredentialJson::fromText(self::json(array('padded' => 'AQ==', 'number' => 1, 'plus' => 'a+b', 'nothing' => null)));

		foreach(array('absent', 'padded', 'number', 'plus', 'nothing') as $member)
		{
			$this->assertSame('response-member', WebAuthnRefusal::of(function() use ($credential, $member) {
				$credential->getBytes($member);
			}), $member);
		}

		foreach(array('padded', 'number', 'plus') as $member)
		{
			$this->assertSame('response-member', WebAuthnRefusal::of(function() use ($credential, $member) {
				$credential->getOptionalBytes($member);
			}), 'optional ' . $member);
		}
	}

	public function testRefusesTransportsThatAreNotAListOfStrings()
	{
		foreach(array('usb', array('usb', 1), array(null), array('a' => 'usb'), 1) as $transports)
		{
			$credential = CredentialJson::fromText(self::json(array('transports' => $transports)));

			$this->assertSame('transports', WebAuthnRefusal::of(function() use ($credential) {
				$credential->getTransports();
			}), json_encode($transports));
		}
	}

	public function testRefusesWronglyTypedArguments()
	{
		$credential = CredentialJson::fromText(self::json());
		$calls = array(
			'text'     => function() { CredentialJson::fromText(null); },
			'member'   => function() use ($credential) { $credential->getBytes(null); },
			'optional' => function() use ($credential) { $credential->getOptionalBytes(1); },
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

	/**
	 * @param array $response members to set in response
	 * @param bool $removeNulls whether a null member of response is left out
	 * @param array $outer members to set around it
	 * @return string
	 */
	private static function json(array $response = array(), $removeNulls = false, array $outer = array())
	{
		$defaults = array(
			'clientDataJSON' => SoftwareAuthenticator::base64url('{"type":"webauthn.get"}'),
			'empty'          => '',
			'userHandle'     => '-_8',
			'nothing'        => null,
			'transports'     => array('usb', 'carrier-pigeon'),
		);
		$response = $removeNulls ? SoftwareAuthenticator::changed($defaults, $response) : array_merge($defaults, $response);

		$credential = array_merge(array('id' => 'AQID', 'rawId' => 'AQID', 'type' => 'public-key', 'response' => $response), $outer);

		return json_encode($credential, JSON_UNESCAPED_SLASHES);
	}

	/**
	 * @param string $text
	 * @return string
	 */
	private static function refusalOf($text)
	{
		return WebAuthnRefusal::of(function() use ($text) {
			CredentialJson::fromText($text);
		});
	}
}
