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
 * The clientDataJSON a browser wraps around a ceremony.
 *
 * @internal
 */
final class ClientData
{
	/** @var string */
	private $hash;

	/** @var string */
	private $type;

	/** @var string */
	private $challenge;

	/** @var string */
	private $origin;

	/**
	 * @param string $hash
	 * @param string $type
	 * @param string $challenge
	 * @param string $origin
	 */
	private function __construct($hash, $type, $challenge, $origin)
	{
		$this->hash = $hash;
		$this->type = $type;
		$this->challenge = $challenge;
		$this->origin = $origin;
	}

	/**
	 * @param string $bytes clientDataJSON exactly as the browser sent it
	 * @return ClientData
	 * @throws VerificationException 'client-data', 'cross-origin' or 'top-origin'
	 */
	public static function fromBytes($bytes)
	{
		if(!is_string($bytes))
		{
			throw new InvalidArgumentException('Client data is read from a string.');
		}

		$data = json_decode($bytes, true, 3);

		foreach(array('type', 'challenge', 'origin') as $member)
		{
			if(!isset($data[$member]) || !is_string($data[$member]))
			{
				throw new VerificationException('client-data');
			}
		}

		if(array_key_exists('crossOrigin', $data) && $data['crossOrigin'] !== false)
		{
			throw new VerificationException('cross-origin');
		}

		if(array_key_exists('topOrigin', $data))
		{
			throw new VerificationException('top-origin');
		}

		return new self(hash('sha256', $bytes, true), $data['type'], $data['challenge'], $data['origin']);
	}

	/**
	 * @param string $type 'webauthn.create' or 'webauthn.get'
	 * @param string $challenge the base64url text the site issued, of at least 16 bytes
	 * @param RelyingParty $relyingParty
	 * @throws VerificationException 'client-data-type', 'challenge' or 'origin'
	 */
	public function verify($type, $challenge, RelyingParty $relyingParty)
	{
		$issued = is_string($challenge) ? Base64Url::decode($challenge) : false;

		if(!is_string($type) || $issued === false || strlen($issued) < 16)
		{
			throw new InvalidArgumentException('The ceremony type is a string, and the challenge strict base64url of at least 16 bytes.');
		}

		if($this->type !== $type)
		{
			throw new VerificationException('client-data-type');
		}

		if(!hash_equals($challenge, $this->challenge))
		{
			throw new VerificationException('challenge');
		}

		if(!$relyingParty->hasOrigin($this->origin))
		{
			throw new VerificationException('origin');
		}
	}

	/**
	 * @return string SHA-256 of the bytes exactly as received, raw
	 */
	public function getHash()
	{
		return $this->hash;
	}
}
