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

/**
 * A browser's answer to navigator.credentials.create(), checked as WebAuthn L3 §7.1 says, attestation aside.
 *
 * The attestation statement is never interpreted: any well-formed fmt and attStmt are accepted.
 */
final class Registration
{
	/**
	 * The COSE algorithms core offers, most preferred first: ES256, then RS256.
	 */
	const ALGORITHMS = array(-7, -257);

	/** @var string */
	private $credentialId;

	/** @var ClientData */
	private $clientData;

	/** @var AuthenticatorData */
	private $authenticatorData;

	/** @var list<string> */
	private $transports;

	/**
	 * @param string $credentialId
	 * @param ClientData $clientData
	 * @param AuthenticatorData $authenticatorData
	 * @param list<string> $transports
	 */
	private function __construct($credentialId, ClientData $clientData, AuthenticatorData $authenticatorData, array $transports)
	{
		$this->credentialId = $credentialId;
		$this->clientData = $clientData;
		$this->authenticatorData = $authenticatorData;
		$this->transports = $transports;
	}

	/**
	 * @param string $json the RegistrationResponseJSON, as core's script posts it
	 * @return Registration
	 * @throws VerificationException when the answer is malformed
	 */
	public static function fromJson($json)
	{
		$credential = CredentialJson::fromText($json);
		$clientData = ClientData::fromBytes($credential->getBytes('clientDataJSON'));
		$attestation = CborDecoder::decode($credential->getBytes('attestationObject'));

		if(
			!$attestation instanceof CborMap
			|| !is_string($attestation->get('fmt'))
			|| !$attestation->get('attStmt') instanceof CborMap
			|| !$attestation->get('authData') instanceof CborByteString
		)
		{
			throw new VerificationException('attestation-object');
		}

		$authenticatorData = AuthenticatorData::fromBytes($attestation->get('authData')->getBytes());

		return new self($credential->getId(), $clientData, $authenticatorData, $credential->getTransports());
	}

	/**
	 * @param RelyingParty $relyingParty
	 * @param string $challenge the base64url text the site issued for this ceremony, of at least 16 bytes
	 * @return Credential the passkey to store
	 * @throws VerificationException when the answer does not hold
	 */
	public function verify(RelyingParty $relyingParty, $challenge)
	{
		$this->clientData->verify('webauthn.create', $challenge, $relyingParty);
		$this->authenticatorData->verify($relyingParty);

		if(!$this->authenticatorData->hasAttestedCredentialData())
		{
			throw new VerificationException('attested-data');
		}

		if($this->authenticatorData->getCredentialId() !== $this->credentialId)
		{
			throw new VerificationException('credential-id-mismatch');
		}

		$key = $this->authenticatorData->getPublicKey();

		if(!OpenSslVerifier::canLoad($key))
		{
			throw new VerificationException('public-key');
		}

		return new Credential(
			$this->credentialId,
			$key->getBytes(),
			$key->getAlgorithm(),
			$this->authenticatorData->getSignCount(),
			$this->authenticatorData->isBackupEligible(),
			$this->transports
		);
	}
}
