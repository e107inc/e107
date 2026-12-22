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

use e107\Security\Base64Url;
use e107\WebAuthn\Credential;
use e107\WebAuthn\Registration;
use e107\WebAuthn\RelyingParty;
use Test\WebAuthnVectors;

class SignatureSelfTestTest extends \Test\Unit
{
	use \Test\PasskeyFixtures;

	public function testTheAnswersAreTheFixturesOwn()
	{
		$answers = SignatureSelfTest::ANSWERS;
		$vector = WebAuthnVectors::spec('16.7');
		$specification = new RelyingParty('example.org', array('https://example.org'));
		$capture = WebAuthnVectors::chrome('rs256');
		$chrome = new RelyingParty($capture->rpId, array($capture->origin));
		$signIn = $capture->authentications[0]->response->response;

		self::assertSame(array('es256', 'rs256'), array_keys($answers));
		self::assertSame(self::described('example.org', 'https://example.org', Registration::fromJson(WebAuthnVectors::specRegistration('16.7'))->verify($specification, WebAuthnVectors::specChallenge('16.7', 'registration'))) + array(
			'user_handle'        => $answers['es256']['user_handle'],
			'challenge'          => WebAuthnVectors::specChallenge('16.7', 'authentication'),
			'client_data_json'   => Base64Url::encode(hex2bin($vector['authentication']['clientDataJSON'])),
			'authenticator_data' => Base64Url::encode(hex2bin($vector['authentication']['authenticatorData'])),
			'signature'          => Base64Url::encode(hex2bin($vector['authentication']['signature'])),
		), $answers['es256']);
		self::assertSame(self::described($capture->rpId, $capture->origin, Registration::fromJson(json_encode($capture->registration->response))->verify($chrome, $capture->registration->challenge)) + array(
			'user_handle'        => $capture->userHandle,
			'challenge'          => $capture->authentications[0]->challenge,
			'client_data_json'   => $signIn->clientDataJSON,
			'authenticator_data' => $signIn->authenticatorData,
			'signature'          => $signIn->signature,
		), $answers['rs256']);
	}

	public function testThisPhpCanCheckSignatures()
	{
		self::assertTrue(SignatureSelfTest::passes());
	}

	public function testAPhpWithoutTheVerifiersFunctionsCannot()
	{
		self::assertTrue($this->passesInAChild('', ''), 'the child, with nothing disabled');

		foreach(self::verifiersFunctions() as $function)
		{
			self::assertFalse($this->passesInAChild($function, ''), $function);
		}
	}

	public function testAVerifierThatAcceptsEverySignatureFails()
	{
		if(PHP_VERSION_ID < 80000)
		{
			self::markTestSkipped('Before PHP 8.0 a disabled function keeps its name, so the child cannot define its own openssl_verify().');
		}

		self::assertFalse($this->passesInAChild('openssl_verify', 'function openssl_verify() { return 1; }'));
	}

	/**
	 * @param string $rpId
	 * @param string $origin
	 * @param Credential $credential
	 * @return array the members of an answer that come from the site and the passkey
	 */
	private static function described($rpId, $origin, Credential $credential)
	{
		return array(
			'rp_id'           => $rpId,
			'origin'          => $origin,
			'credential_id'   => Base64Url::encode($credential->getId()),
			'public_key'      => Base64Url::encode($credential->getPublicKey()),
			'algorithm'       => $credential->getAlgorithm(),
			'backup_eligible' => $credential->isBackupEligible(),
		);
	}

	/**
	 * @param string $function a function to disable in the child, or '' for none
	 * @param string $first PHP the child runs before it asks
	 * @return mixed what {@see SignatureSelfTest::passes()} answered there
	 */
	private function passesInAChild($function, $first)
	{
		return $this->answerOfABootedChildWithout($function, $first.' $passes = e107\Passkey\SignatureSelfTest::passes(); echo "passes:", json_encode($passes), "\n";', 'passes:');
	}
}
