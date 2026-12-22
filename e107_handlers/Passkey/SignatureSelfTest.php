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
use e107\WebAuthn\Assertion;
use e107\WebAuthn\Credential;
use e107\WebAuthn\RelyingParty;
use e107\WebAuthn\VerificationException;

/**
 * Whether this PHP can check passkey signatures, found by checking two sign-ins whose verdict is known.
 *
 * @internal {@see \e107::getPasskeys()} asks it whether {@see Passkeys::OBSTACLE_OPENSSL} stands in the way.
 */
final class SignatureSelfTest
{
	/**
	 * WebAuthn L3 §16.7's ES256 sign-in and a Chrome virtual authenticator's RS256 one, with the key each registered, in Base64url; the ES256 user handle is the self-test's own.
	 */
	const ANSWERS = array(
		'es256' => array(
			'rp_id'              => 'example.org',
			'origin'             => 'https://example.org',
			'credential_id'      => 'yab1s0YtAoc_6gxWhiI0-Z8IFygITlEbt3YCAaiQVKU',
			'public_key'         => 'pQECAyYgASFYIBzyfyXaWRIIpCOcLjJPEE9YVSVHmint7t2DD0jneurlIlggWeS32mwBBuIGzjkMk6uYoVpew4h-V_DMK-zoA7kgxCM',
			'algorithm'          => -7,
			'backup_eligible'    => true,
			'user_handle'        => 'ZTEwNw',
			'challenge'          => 'sRBvpGpXvvF4FRHAVX3ImKA0E9Xw8X0kRjDBlMfhrbU',
			'client_data_json'   => 'eyJ0eXBlIjoid2ViYXV0aG4uZ2V0IiwiY2hhbGxlbmdlIjoic1JCdnBHcFh2dkY0RlJIQVZYM0ltS0EwRTlYdzhYMGtSakRCbE1maHJiVSIsIm9yaWdpbiI6Imh0dHBzOi8vZXhhbXBsZS5vcmciLCJjcm9zc09yaWdpbiI6ZmFsc2UsImV4dHJhRGF0YSI6ImNsaWVudERhdGFKU09OIG1heSBiZSBleHRlbmRlZCB3aXRoIGFkZGl0aW9uYWwgZmllbGRzIGluIHRoZSBmdXR1cmUsIHN1Y2ggYXMgdGhpczogQVpNd3lNeEliRDgtdWd1Rk5wNnI4USJ9',
			'authenticator_data' => 'v6vDdDKViwYzYNOtZGHJxHNa5_jt1GWSpeDwFFKy5LUNAAAAAA',
			'signature'          => 'MEUCIGlJadPuko3m8C7yOpxkTX13mRZFFzSpS0MlQvSYoevpAiEAiwgZyCQhipcVLNCZxVv7FHeynZAKSaZAGDFPm_zNoWM',
		),
		'rs256' => array(
			'rp_id'              => 'sb1.web.test',
			'origin'             => 'https://sb1.web.test',
			'credential_id'      => 'AovzsdgMekcDCCUPWSCpxSDQaV72ERihixjPUgf3HjU',
			'public_key'         => 'pAEDAzkBACBZAQC25JE9sAgwpJI7pj-zqXLIcRfy-n4CSNPPugvuEYKGkHShn11w3tgrcrYoh1MguFOk9U20Aen2ekOyEMeqcQ1y74ax3gdfOtBtqv8wosFVKYmp6Q9xVsVF8lJYVG1iUruWku5ZfC-bVkbjy38xFoDLn_-7g9446sZj8-99zB0x4DoyQ5GVXJTti1DqMFSRwHNc211vNoSiWYrm9oKSiSN11PFjCmmQdg9AZV5t0qcW64ajUY2G6ZXd1RQ0ChBZKMPlJILRy9_zL7_L89kdnBPiq93SKk6szTqYxJytkiCKjGvpTYquhvExwyFKCp5ktDfxYxhNVJEfq0ln4fCXCnCvIUMBAAE',
			'algorithm'          => -257,
			'backup_eligible'    => false,
			'user_handle'        => 'L2jQ1vOk0S-7Dfx7mo_L-VEfryfF5M_tagFkx2nkF7w',
			'challenge'          => 'kF8sCw2y0q5B35GkDvGWnNHrEDlj9KOmpojB6uSwSkE',
			'client_data_json'   => 'eyJ0eXBlIjoid2ViYXV0aG4uZ2V0IiwiY2hhbGxlbmdlIjoia0Y4c0N3MnkwcTVCMzVHa0R2R1duTkhyRURsajlLT21wb2pCNnVTd1NrRSIsIm9yaWdpbiI6Imh0dHBzOi8vc2IxLndlYi50ZXN0IiwiY3Jvc3NPcmlnaW4iOmZhbHNlfQ',
			'authenticator_data' => 'd4BGw9edpyX3yE_Xh2Egx0bcI3QeYQKST8yt812I3k8FAAAAAg',
			'signature'          => 'koeptGEDDGWsRXpBD8Lo4ZjMWeHpJI2meMckw09RprbLNWsBpD6dRKQWA-XQxWuQHkaWIqGjFn8YgstkVKP_yuRuuTgGdrAGMLJM7-5TW54n1Fel9L2JPC_BbUU3A9a8VnBT-6a331owKbnQWY2WFaKT-QwKd6hxHO1uiwIlArZ00BtfP8N7lSWuoAmKTia8sViA8RuOXODBXIeA2MFm9F6rRERZcljjh9p0bZD44uT5sV5eNmS0XY-cYBDtLNDPbJI4RIuTxtKqMuMdl0qRShVOOTKzG3vsNs7G58nOZL0QYi9mGNGpKZ0htsileiSs39-6tKWNlUS6b7QP3zfR_g',
		),
	);

	/** @var bool|null */
	private static $passes;

	/**
	 * @return bool whether each answer verifies and is refused once a byte of its signature is changed; worked out once a request
	 */
	public static function passes()
	{
		if(self::$passes === null)
		{
			self::$passes = self::run();
		}

		return self::$passes;
	}

	/**
	 * @return bool
	 */
	private static function run()
	{
		try
		{
			foreach(self::ANSWERS as $answer)
			{
				$signature = Base64Url::decode($answer['signature']);
				$changed = substr($signature, 0, -1).chr(ord(substr($signature, -1)) ^ 0x01);

				if(!self::verifies($answer, $signature) || self::verifies($answer, $changed))
				{
					return false;
				}
			}
		}
		catch(\Exception $e)
		{
			return false;
		}
		catch(\Throwable $e)
		{
			return false;
		}

		return true;
	}

	/**
	 * @param array $answer one of {@see SignatureSelfTest::ANSWERS}
	 * @param string $signature
	 * @return bool
	 */
	private static function verifies(array $answer, $signature)
	{
		$json = json_encode(array(
			'id'       => $answer['credential_id'],
			'rawId'    => $answer['credential_id'],
			'type'     => 'public-key',
			'response' => array(
				'clientDataJSON'    => $answer['client_data_json'],
				'authenticatorData' => $answer['authenticator_data'],
				'signature'         => Base64Url::encode($signature),
				'userHandle'        => $answer['user_handle'],
			),
		));

		try
		{
			Assertion::fromJson($json)->verify(
				new RelyingParty($answer['rp_id'], array($answer['origin'])),
				$answer['challenge'],
				new Credential(Base64Url::decode($answer['credential_id']), Base64Url::decode($answer['public_key']), $answer['algorithm'], 0, $answer['backup_eligible']),
				Base64Url::decode($answer['user_handle'])
			);
		}
		catch(VerificationException $refused)
		{
			return false;
		}

		return true;
	}
}
