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

use e107\Security\Base64Url;
use InvalidArgumentException;

/**
 * The outer RegistrationResponseJSON or AuthenticationResponseJSON (WebAuthn L3 §5.1), binary members in base64url.
 *
 * Only type, id and response are read; rawId, authenticatorAttachment and clientExtensionResults are ignored.
 *
 * @internal
 */
final class CredentialJson
{
	/** @var string */
	private $id;

	/** @var array<string, mixed> */
	private $response;

	/**
	 * @param string $id
	 * @param array<string, mixed> $response
	 */
	private function __construct($id, array $response)
	{
		$this->id = $id;
		$this->response = $response;
	}

	/**
	 * @param string $json
	 * @return CredentialJson
	 * @throws VerificationException 'response-json', 'credential-type', 'credential-id' or 'response-member'
	 */
	public static function fromText($json)
	{
		if(!is_string($json))
		{
			throw new InvalidArgumentException('A credential is read from JSON text.');
		}

		$credential = json_decode($json, true, 8);

		if(!is_array($credential) || self::isList($credential))
		{
			throw new VerificationException('response-json');
		}

		if(!isset($credential['type']) || $credential['type'] !== 'public-key')
		{
			throw new VerificationException('credential-type');
		}

		$id = isset($credential['id']) && is_string($credential['id']) ? Base64Url::decode($credential['id']) : false;

		if($id === false || $id === '' || strlen($id) > Credential::MAX_ID_LENGTH)
		{
			throw new VerificationException('credential-id');
		}

		if(!isset($credential['response']) || !is_array($credential['response']) || self::isList($credential['response']))
		{
			throw new VerificationException('response-member');
		}

		return new self($id, $credential['response']);
	}

	/**
	 * @return string the raw credential ID
	 */
	public function getId()
	{
		return $this->id;
	}

	/**
	 * @param string $member a member of response, such as 'clientDataJSON'
	 * @return string its bytes
	 * @throws VerificationException 'response-member' when it is absent or not strict base64url
	 */
	public function getBytes($member)
	{
		if(!is_string($member))
		{
			throw new InvalidArgumentException('A response member is named by a string.');
		}

		$text = isset($this->response[$member]) ? $this->response[$member] : null;
		$bytes = is_string($text) ? Base64Url::decode($text) : false;

		if($bytes === false)
		{
			throw new VerificationException('response-member');
		}

		return $bytes;
	}

	/**
	 * @param string $member
	 * @return string its bytes, or '' when it is absent or null
	 * @throws VerificationException 'response-member' when it is present but not strict base64url
	 */
	public function getOptionalBytes($member)
	{
		if(!is_string($member))
		{
			throw new InvalidArgumentException('A response member is named by a string.');
		}

		return isset($this->response[$member]) ? $this->getBytes($member) : '';
	}

	/**
	 * @return list<string> response.transports, or none when it is absent
	 * @throws VerificationException 'transports' when it is not a list of strings
	 */
	public function getTransports()
	{
		if(!array_key_exists('transports', $this->response))
		{
			return array();
		}

		$transports = $this->response['transports'];

		if(!self::isList($transports))
		{
			throw new VerificationException('transports');
		}

		foreach($transports as $transport)
		{
			if(!is_string($transport))
			{
				throw new VerificationException('transports');
			}
		}

		return $transports;
	}

	/**
	 * @param mixed $value what json_decode() gave, objects as arrays
	 * @return bool whether it decoded from a JSON array; {} and an object whose member names run "0", "1" and so on, in order, decode the same
	 */
	private static function isList($value)
	{
		return is_array($value) && array_values($value) === $value;
	}
}
