<?php
namespace Test;

use e107\Security\Random;
use LogicException;
use phpseclib3\Crypt\EC;
use phpseclib3\Crypt\RSA;
use stdClass;

/**
 * A platform passkey authenticator in software, answering create() and get() in the JSON of PublicKeyCredential.toJSON().
 *
 * Its keys and signatures are made with the vendored phpseclib and its CBOR by {@see CborEncoder}, so nothing is shared
 * with the verifier or the decoder under test. get() always signs what it sends, whatever was tampered with.
 *
 * Tamper switches, as keys of the $tamper array create() and get() take:
 *  - 'clientData': clientDataJSON members to set, where null removes one
 *  - 'clientDataJSON': bytes to send as clientDataJSON instead
 *  - 'rpId': the RP ID to hash into the authenticator data
 *  - 'flags': the flags byte to send
 *  - 'signCount': the counter to send, without changing the authenticator's own
 *  - 'credentialPublicKey': COSE bytes to send in place of the key (create() only)
 *  - 'extensions': CBOR bytes to append as extension data; the ED flag is set
 *  - 'trailing': bytes to append to the authenticator data
 *  - 'authenticatorData': bytes to send as the whole authenticator data instead
 *  - 'fmt' and 'attStmt': the attestation format and the CBOR bytes of its statement (create() only)
 *  - 'signature': bytes to send as the signature (get() only)
 *  - 'userHandle': the user handle to send, null to leave it out (get() only)
 *  - 'json': a callable given the answer as a stdClass, to change it before it is encoded
 */
final class SoftwareAuthenticator
{
	const UP = 0x01;

	const UV = 0x04;

	const BE = 0x08;

	const BS = 0x10;

	const AT = 0x40;

	const ED = 0x80;

	const ES256_KEYS = 4;

	/** @var array<int, EC\PrivateKey> */
	private static $es256Keys = array();

	/** @var int */
	private static $es256Devices = 0;

	/** @var int */
	private $algorithm;

	/** @var EC\PrivateKey|RSA\PrivateKey */
	private $privateKey;

	/** @var string */
	private $publicKey;

	/** @var string */
	private $credentialId;

	/** @var int */
	private $flags;

	/** @var int */
	private $signCount;

	/** @var list<string> */
	private $transports;

	/** @var string|null */
	private $userHandle;

	/**
	 * @param int $algorithm -7 for ES256 or -257 for RS256
	 * @param array $options 'userVerified' (true), 'backupEligible' (false), 'backedUp' (false), 'transports'
	 *                       (array('internal')) and 'signCount' (0; a count above 0 rises by one at each get(), and 0 stays 0)
	 */
	public function __construct($algorithm = -7, array $options = array())
	{
		$options += array(
			'userVerified'   => true,
			'backupEligible' => false,
			'backedUp'       => false,
			'transports'     => array('internal'),
			'signCount'      => 0,
		);

		$this->algorithm = $algorithm;
		$this->credentialId = Random::bytes(16);
		$this->flags = self::UP
			| ($options['userVerified'] ? self::UV : 0)
			| ($options['backupEligible'] ? self::BE : 0)
			| ($options['backedUp'] ? self::BS : 0);
		$this->signCount = $options['signCount'];
		$this->transports = $options['transports'];

		if($algorithm === -7)
		{
			$this->privateKey = self::nextEs256Key();
			$point = $this->privateKey->getPublicKey()->getEncodedCoordinates();
			$this->publicKey = CborEncoder::map(self::es256Labels((string) substr($point, 1, 32), (string) substr($point, 33, 32)));

			return;
		}

		if($algorithm !== -257)
		{
			throw new LogicException('The software authenticator makes ES256 (-7) or RS256 (-257) keys.');
		}

		$this->privateKey = RSA::createKey(2048);
		$raw = $this->privateKey->getPublicKey()->toString('Raw');
		$this->publicKey = CborEncoder::map(self::rs256Labels($raw['n']->toBytes(), $raw['e']->toBytes()));
	}

	/**
	 * @return EC\PrivateKey one of {@see SoftwareAuthenticator::ES256_KEYS} keys in turn: as many devices made in a row have different keys
	 */
	private static function nextEs256Key()
	{
		$turn = self::$es256Devices++ % self::ES256_KEYS;

		if(!isset(self::$es256Keys[$turn]))
		{
			self::$es256Keys[$turn] = EC::createKey('secp256r1');
		}

		return self::$es256Keys[$turn];
	}

	/**
	 * @return string the raw credential ID
	 */
	public function getCredentialId()
	{
		return $this->credentialId;
	}

	/**
	 * @return string the COSE key bytes it registers
	 */
	public function getPublicKey()
	{
		return $this->publicKey;
	}

	/**
	 * @param string $rpId
	 * @param string $origin
	 * @param string $challenge base64url text, as the site issued it
	 * @param string $userHandle raw, remembered for get()
	 * @param array $tamper
	 * @return string RegistrationResponseJSON
	 */
	public function create($rpId, $origin, $challenge, $userHandle, array $tamper = array())
	{
		$this->userHandle = $userHandle;
		$tamper += array('credentialPublicKey' => $this->publicKey, 'fmt' => 'none', 'attStmt' => CborEncoder::map(array()));

		$clientData = self::clientData('webauthn.create', $challenge, $origin, $tamper);
		$attested = str_repeat("\0", 16) . pack('n', strlen($this->credentialId)) . $this->credentialId . $tamper['credentialPublicKey'];
		$authenticatorData = $this->authenticatorData($rpId, self::AT, $attested, $tamper);

		$attestationObject = CborEncoder::map(array(
			'fmt'      => CborEncoder::text($tamper['fmt']),
			'attStmt'  => $tamper['attStmt'],
			'authData' => CborEncoder::bytes($authenticatorData),
		));

		$response = new stdClass();
		$response->clientDataJSON = self::base64url($clientData);
		$response->attestationObject = self::base64url($attestationObject);
		$response->transports = $this->transports;

		return $this->answer($response, $tamper);
	}

	/**
	 * @param string $rpId
	 * @param string $origin
	 * @param string $challenge base64url text, as the site issued it
	 * @param array $tamper
	 * @return string AuthenticationResponseJSON
	 */
	public function get($rpId, $origin, $challenge, array $tamper = array())
	{
		if($this->userHandle === null)
		{
			throw new LogicException('get() answers for a credential that create() made.');
		}

		if($this->signCount > 0)
		{
			$this->signCount++;
		}

		$tamper += array('userHandle' => $this->userHandle);

		$clientData = self::clientData('webauthn.get', $challenge, $origin, $tamper);
		$authenticatorData = $this->authenticatorData($rpId, 0, '', $tamper);
		$signature = $this->sign($authenticatorData . hash('sha256', $clientData, true));

		$response = new stdClass();
		$response->clientDataJSON = self::base64url($clientData);
		$response->authenticatorData = self::base64url($authenticatorData);
		$response->signature = self::base64url(array_key_exists('signature', $tamper) ? $tamper['signature'] : $signature);

		if($tamper['userHandle'] !== null)
		{
			$response->userHandle = self::base64url($tamper['userHandle']);
		}

		return $this->answer($response, $tamper);
	}

	/**
	 * @param string $raw
	 * @return string unpadded base64url, by its own route rather than the code under test
	 */
	public static function base64url($raw)
	{
		return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
	}

	/**
	 * @param string $text unpadded base64url
	 * @return string the raw bytes, by its own route rather than the code under test
	 */
	public static function fromBase64url($text)
	{
		return base64_decode(strtr($text, '-_', '+/'));
	}

	/**
	 * The rule the 'clientData' tamper switch follows, for tests that build members by hand.
	 *
	 * @param array $members
	 * @param array $changes members to set over them, where null removes one
	 * @return array
	 */
	public static function changed(array $members, array $changes)
	{
		foreach($changes as $name => $value)
		{
			$members[$name] = $value;

			if($value === null)
			{
				unset($members[$name]);
			}
		}

		return $members;
	}

	/**
	 * @return string the COSE bytes of an ES256 key at the base point of P-256 with y one less, which is off the curve
	 */
	public static function offCurveKey()
	{
		return CborEncoder::map(self::es256Labels(
			hex2bin('6b17d1f2e12c4247f8bce6e563a440f277037d812deb33a0f4a13945d898c296'),
			hex2bin('4fe342e2fe1a7f9b8ee7eb4a7c0f9e162bce33576b315ececbb6406837bf51f4')
		));
	}

	/**
	 * @param string $x
	 * @param string $y
	 * @return array<int, string> label => encoded value of an ES256 key, for {@see CborEncoder::map()}
	 */
	public static function es256Labels($x, $y)
	{
		return array(
			1  => CborEncoder::integer(2),
			3  => CborEncoder::integer(-7),
			-1 => CborEncoder::integer(1),
			-2 => CborEncoder::bytes($x),
			-3 => CborEncoder::bytes($y),
		);
	}

	/**
	 * @param string $n
	 * @param string $e
	 * @return array<int, string> label => encoded value of an RS256 key, for {@see CborEncoder::map()}
	 */
	public static function rs256Labels($n, $e)
	{
		return array(
			1  => CborEncoder::integer(3),
			3  => CborEncoder::integer(-257),
			-1 => CborEncoder::bytes($n),
			-2 => CborEncoder::bytes($e),
		);
	}

	/**
	 * @param string $message
	 * @return string
	 */
	private function sign($message)
	{
		if($this->algorithm === -7)
		{
			return $this->privateKey->withHash('sha256')->withSignatureFormat('ASN1')->sign($message);
		}

		return $this->privateKey->withPadding(RSA::SIGNATURE_PKCS1)->withHash('sha256')->sign($message);
	}

	/**
	 * @param string $type
	 * @param string $challenge
	 * @param string $origin
	 * @param array $tamper
	 * @return string
	 */
	private static function clientData($type, $challenge, $origin, array $tamper)
	{
		if(isset($tamper['clientDataJSON']))
		{
			return $tamper['clientDataJSON'];
		}

		$members = array('type' => $type, 'challenge' => $challenge, 'origin' => $origin, 'crossOrigin' => false);

		if(isset($tamper['clientData']))
		{
			$members = self::changed($members, $tamper['clientData']);
		}

		return json_encode($members, JSON_UNESCAPED_SLASHES);
	}

	/**
	 * @param string $rpId
	 * @param int $ceremonyFlags
	 * @param string $attested
	 * @param array $tamper
	 * @return string
	 */
	private function authenticatorData($rpId, $ceremonyFlags, $attested, array $tamper)
	{
		if(isset($tamper['authenticatorData']))
		{
			return $tamper['authenticatorData'];
		}

		$tamper += array('rpId' => $rpId, 'signCount' => $this->signCount, 'extensions' => '', 'trailing' => '');
		$flags = $this->flags | $ceremonyFlags | ($tamper['extensions'] === '' ? 0 : self::ED);

		if(isset($tamper['flags']))
		{
			$flags = $tamper['flags'];
		}

		return hash('sha256', $tamper['rpId'], true) . chr($flags) . pack('N', $tamper['signCount'])
			. $attested . $tamper['extensions'] . $tamper['trailing'];
	}

	/**
	 * @param stdClass $response
	 * @param array $tamper
	 * @return string
	 */
	private function answer(stdClass $response, array $tamper)
	{
		$answer = new stdClass();
		$answer->id = self::base64url($this->credentialId);
		$answer->rawId = $answer->id;
		$answer->type = 'public-key';
		$answer->response = $response;
		$answer->authenticatorAttachment = 'platform';
		$answer->clientExtensionResults = new stdClass();

		if(isset($tamper['json']))
		{
			call_user_func($tamper['json'], $answer);
		}

		return json_encode($answer, JSON_UNESCAPED_SLASHES);
	}
}
