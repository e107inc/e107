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

/**
 * A browser's answer to navigator.credentials.get(), checked as WebAuthn L3 §7.2 says.
 */
final class Assertion
{
	/** @var string */
	private $credentialId;

	/** @var ClientData */
	private $clientData;

	/** @var AuthenticatorData */
	private $authenticatorData;

	/** @var string */
	private $signature;

	/** @var string */
	private $userHandle;

	/**
	 * @param string $credentialId
	 * @param ClientData $clientData
	 * @param AuthenticatorData $authenticatorData
	 * @param string $signature
	 * @param string $userHandle
	 */
	private function __construct($credentialId, ClientData $clientData, AuthenticatorData $authenticatorData, $signature, $userHandle)
	{
		$this->credentialId = $credentialId;
		$this->clientData = $clientData;
		$this->authenticatorData = $authenticatorData;
		$this->signature = $signature;
		$this->userHandle = $userHandle;
	}

	/**
	 * @param string $json the AuthenticationResponseJSON, as core's script posts it
	 * @return Assertion
	 * @throws VerificationException when the answer is malformed
	 */
	public static function fromJson($json)
	{
		$credential = CredentialJson::fromText($json);

		return new self(
			$credential->getId(),
			ClientData::fromBytes($credential->getBytes('clientDataJSON')),
			AuthenticatorData::fromBytes($credential->getBytes('authenticatorData')),
			$credential->getBytes('signature'),
			$credential->getOptionalBytes('userHandle')
		);
	}

	/**
	 * Look the stored passkey up by this, and by the RP ID.
	 *
	 * @return string the raw credential ID
	 */
	public function getCredentialId()
	{
		return $this->credentialId;
	}

	/**
	 * The sign count is enforced only for a passkey that is not backup-eligible.
	 *
	 * @param RelyingParty $relyingParty
	 * @param string $challenge the base64url text the site issued for this ceremony, of at least 16 bytes
	 * @param Credential $credential the stored passkey whose ID is {@see Assertion::getCredentialId()}
	 * @param string $userHandle the raw user handle stored with it
	 * @return int|float the sign count the authenticator sent, to store in place of the old one
	 * @throws VerificationException when the answer does not hold
	 */
	public function verify(RelyingParty $relyingParty, $challenge, Credential $credential, $userHandle)
	{
		if(!is_string($userHandle) || $userHandle === '')
		{
			throw new InvalidArgumentException('The stored user handle is a non-empty string.');
		}

		if($credential->getId() !== $this->credentialId)
		{
			throw new VerificationException('credential-mismatch');
		}

		$this->clientData->verify('webauthn.get', $challenge, $relyingParty);
		$this->authenticatorData->verify($relyingParty);

		if($this->authenticatorData->hasAttestedCredentialData())
		{
			throw new VerificationException('attested-data');
		}

		if($this->authenticatorData->isBackupEligible() !== $credential->isBackupEligible())
		{
			throw new VerificationException('backup-eligibility');
		}

		if(!hash_equals($userHandle, $this->userHandle))
		{
			throw new VerificationException('user-handle');
		}

		$key = self::storedKey($credential);

		if(!(new OpenSslVerifier('openssl_verify'))->verify($key, $this->authenticatorData->getBytes() . $this->clientData->getHash(), $this->signature))
		{
			throw new VerificationException('signature');
		}

		$signCount = $this->authenticatorData->getSignCount();

		if(!$credential->isBackupEligible() && !self::advances($credential->getSignCount(), $signCount))
		{
			throw new VerificationException('sign-count');
		}

		return $signCount;
	}

	/**
	 * @param Credential $credential
	 * @return CoseKey
	 */
	private static function storedKey(Credential $credential)
	{
		try
		{
			$key = CoseKey::fromBytes($credential->getPublicKey());
		}
		catch(VerificationException $unreadable)
		{
			throw new VerificationException('stored-key');
		}

		if($key->getAlgorithm() !== $credential->getAlgorithm())
		{
			throw new VerificationException('stored-key');
		}

		return $key;
	}

	/**
	 * @param int|float $stored
	 * @param int|float $sent
	 * @return bool
	 */
	private static function advances($stored, $sent)
	{
		return ($stored === 0 && $sent === 0) || $sent > $stored;
	}
}
