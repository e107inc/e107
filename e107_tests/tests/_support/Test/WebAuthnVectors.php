<?php
namespace Test;

use e107\WebAuthn\RelyingParty;
use stdClass;

/**
 * WebAuthn answers nobody here encoded: WebAuthn L3 §16 test vectors, and Chrome virtual authenticator captures.
 */
final class WebAuthnVectors
{
	const SPEC_RP_ID = 'example.org';

	const SPEC_ORIGIN = 'https://example.org';

	/**
	 * @return RelyingParty the site the specification's vectors were made for
	 */
	public static function specRelyingParty()
	{
		return new RelyingParty(self::SPEC_RP_ID, array(self::SPEC_ORIGIN));
	}

	/**
	 * @param string $section such as '16.7'
	 * @return array the vector, every octet string in hex
	 */
	public static function spec($section)
	{
		$vectors = include(codecept_data_dir() . 'webauthn/spec_vectors.php');

		return $vectors[$section];
	}

	/**
	 * @param string $section
	 * @param string $ceremony 'registration' or 'authentication'
	 * @return string the challenge as the site would have issued it, in base64url
	 */
	public static function specChallenge($section, $ceremony)
	{
		$vector = self::spec($section);

		return SoftwareAuthenticator::base64url(hex2bin($vector[$ceremony]['challenge']));
	}

	/**
	 * @param string $section
	 * @return string RegistrationResponseJSON built around the vector's own bytes
	 */
	public static function specRegistration($section)
	{
		$vector = self::spec($section);
		$response = new stdClass();
		$response->clientDataJSON = self::member($vector['registration']['clientDataJSON']);
		$response->attestationObject = self::member($vector['registration']['attestationObject']);

		return self::credential($vector['registration']['credential_id'], $response);
	}

	/**
	 * @param string $section
	 * @param string $userHandle raw; the vectors have none, and it is not signed
	 * @return string AuthenticationResponseJSON built around the vector's own bytes
	 */
	public static function specAssertion($section, $userHandle)
	{
		$vector = self::spec($section);
		$response = new stdClass();
		$response->clientDataJSON = self::member($vector['authentication']['clientDataJSON']);
		$response->authenticatorData = self::member($vector['authentication']['authenticatorData']);
		$response->signature = self::member($vector['authentication']['signature']);
		$response->userHandle = SoftwareAuthenticator::base64url($userHandle);

		return self::credential($vector['registration']['credential_id'], $response);
	}

	/**
	 * @param string $name such as 'es256' or 'es256-backup-eligible-backed-up'
	 * @return stdClass rpId, origin, userHandle, registration and authentications, as captured
	 */
	public static function chrome($name)
	{
		return json_decode(file_get_contents(codecept_data_dir() . 'webauthn/chrome-' . $name . '.json'));
	}

	/**
	 * @param stdClass $capture what {@see WebAuthnVectors::chrome()} gave
	 * @return RelyingParty the site Chrome answered
	 */
	public static function chromeRelyingParty(stdClass $capture)
	{
		return new RelyingParty($capture->rpId, array($capture->origin));
	}

	/**
	 * @param string $hex
	 * @return string
	 */
	private static function member($hex)
	{
		return SoftwareAuthenticator::base64url(hex2bin($hex));
	}

	/**
	 * @param string $credentialIdHex
	 * @param stdClass $response
	 * @return string
	 */
	private static function credential($credentialIdHex, stdClass $response)
	{
		$credential = new stdClass();
		$credential->id = self::member($credentialIdHex);
		$credential->rawId = $credential->id;
		$credential->type = 'public-key';
		$credential->response = $response;

		return json_encode($credential, JSON_UNESCAPED_SLASHES);
	}
}
