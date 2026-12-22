<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Checks returning OpenID assertions with the vendored LightOpenID, OpenID adapter and Steam adapter against identity pages served over HTTP, on both of LightOpenID's transports.
 */
class HybridauthOpenIDTest extends \Codeception\Test\Unit
{
	const FIXTURE = 'e107_tests_openid_fixture.php';

	const SENTINEL = 'E107_TESTS_OPENID_FIXTURE';

	const CALLBACK = 'http://e107.test/callback';

	const STEAM_ENDPOINT = 'https://steamcommunity.com/openid/login';

	const STEAM_IDENTITY = 'https://steamcommunity.com/openid/id/76561198000000042';

	/** @var string|false|null where the fixture is served, false for nowhere */
	private static $authority;

	/** @var resource|null the child serving {@see HybridauthOpenIDTest::tlsServerSource()} */
	private static $tlsServer;

	/** @var string|false|null where that child listens, false when it could not be started */
	private static $tlsAuthority;

	/** @var array[] $_SERVER, $_GET, $_POST and $_REQUEST as the test found them */
	private $globals;

	protected function _before()
	{
		require_once(__DIR__ . '/fixtures/LightOpenIDTransportFixture.php');

		$this->globals = array($_SERVER, $_GET, $_POST, $_REQUEST);

		$this->getModule('\Helper\Unit')->writeAppFile(self::FIXTURE, $this->fixtureSource());

		if(self::$authority === null)
		{
			self::$authority = \Test\FixtureServer::authority(function ($authority)
			{
				return @file_get_contents('http://' . $authority . '/' . self::FIXTURE . '?p=probe') === self::SENTINEL;
			});
		}

		if(self::$authority === false)
		{
			$this->markTestSkipped('PHP\'s own server could not be started over ' . APP_PATH . ' here.');
		}
	}

	protected function _after()
	{
		list($_SERVER, $_GET, $_POST, $_REQUEST) = $this->globals;
	}

	/**
	 * @return string[][]
	 */
	public function transports()
	{
		return array(
			'curl'    => array('request_curl'),
			'streams' => array('request_streams'),
		);
	}

	/**
	 * @dataProvider transports
	 * @param string $transport
	 */
	public function testAnIdentityThatStaysWhereItIsSignsIn($transport)
	{
		$this->assertSame($this->url('own-identity'), $this->signsIn($transport, $this->assertion($this->url('own-identity'), $this->url('op'))),
			'The fixture has to sign its own identity in, or every refusal in this class proves nothing');
	}

	/**
	 * @dataProvider transports
	 * @param string $transport
	 */
	public function testADelegatedIdentitySignsIn($transport)
	{
		$assertion = $this->assertion($this->url('delegating-identity'), $this->url('op'), $this->url('local-alice'));

		$this->assertSame($this->url('delegating-identity'), $this->signsIn($transport, $assertion));
	}

	/**
	 * @dataProvider transports
	 * @param string $transport
	 */
	public function testAnIdentityWrittenTwoWaysSignsInAsAsserted($transport)
	{
		$claimedId = 'http://' . self::$authority . '/./' . self::FIXTURE . '?p=own-identity';

		$this->assertSame($claimedId, $this->signsIn($transport, $this->assertion($claimedId, $this->url('op'))),
			'An address curl writes another way, without being redirected, is the same identity');
	}

	/**
	 * @dataProvider transports
	 * @param string $transport
	 */
	public function testARedirectToAnotherIdentityDoesNotLendItsHeaders($transport)
	{
		$this->assertFalse($this->signsIn($transport, $this->assertion($this->url('redirect-to-victim-naming-xrds'), $this->url('op'))),
			'The headers of a redirect must not choose the server for the identity it redirects to');
	}

	/**
	 * @dataProvider transports
	 * @param string $transport
	 */
	public function testARelativeRedirectDoesNotLendItsHeaders($transport)
	{
		$this->assertFalse($this->signsIn($transport, $this->assertion($this->url('relative-redirect-naming-xrds'), $this->url('op'))),
			'The headers of a redirect must not choose the server for the response it redirects to');
	}

	/**
	 * @dataProvider transports
	 * @param string $transport
	 */
	public function testAnIdentityWhoseHeadRequestRedirectsIsNotSignedInAsTheTarget($transport)
	{
		$this->assertFalse($this->signsIn($transport, $this->assertion($this->url('head-redirects-to-victim'), $this->url('op'))),
			'A server chosen from one response must not vouch for the identity another response redirected to');
	}

	/**
	 * @dataProvider transports
	 * @param string $transport
	 */
	public function testAnIdentityThatRedirectsIsNotSignedInAsTheTarget($transport)
	{
		$this->assertFalse($this->signsIn($transport, $this->assertion($this->url('redirect-to-own-identity'), $this->url('op'))),
			'An assertion for one identity must not sign in the identity it redirects to, even where the same server vouches for both');
	}

	/**
	 * @dataProvider transports
	 * @param string $transport
	 */
	public function testAnAssertionFromAnEndpointDiscoveryDidNotFindIsRefused($transport)
	{
		$this->assertFalse($this->signsIn($transport, $this->assertion($this->url('own-identity'), $this->url('elsewhere'))),
			'An assertion naming an endpoint other than the discovered one must be refused');
	}

	/**
	 * @dataProvider transports
	 * @param string $transport
	 */
	public function testAnAssertionForAnotherLocalIdentityIsRefused($transport)
	{
		$assertion = $this->assertion($this->url('delegating-identity'), $this->url('op'), $this->url('local-mallory'));

		$this->assertFalse($this->signsIn($transport, $assertion),
			'The server vouching for one of its own identities must not sign in a claimed identifier that delegates to another');
	}

	/**
	 * @dataProvider transports
	 * @param string $transport
	 */
	public function testAnAssertionThatDoesNotSignItsClaimedIdentifierIsRefused($transport)
	{
		$assertion = $this->assertion($this->url('own-identity'), $this->url('op'));
		$assertion['openid_signed'] = 'op_endpoint,identity,return_to,assoc_handle';

		$this->assertFalse($this->signsIn($transport, $assertion), 'A claimed identifier the server did not sign was not vouched for');
	}

	public function testCurlDoesNotBelieveAServerWhoseCertificateNoOneVouchesFor()
	{
		$authority = $this->tlsAuthority();

		$this->assertFalse($this->signsIn('request_curl', $this->assertion('https://' . $authority . '/identity', 'https://' . $authority . '/op')));
	}

	public function testCurlStillReachesThatServerWhenTheCheckIsTurnedOff()
	{
		$authority = $this->tlsAuthority();

		$this->assertSame('https://' . $authority . '/identity',
			$this->signsIn('request_curl', $this->assertion('https://' . $authority . '/identity', 'https://' . $authority . '/op'), false),
			'The TLS fixture has to be reachable, or the refusal above proves nothing');
	}

	/**
	 * A control: PHP's streams verify certificates by default, so this holds on the unfixed code too. PHP reports the refusal as a warning, as it does on a live site.
	 */
	public function testStreamsDoNotBelieveAServerWhoseCertificateNoOneVouchesFor()
	{
		$authority = $this->tlsAuthority();

		$this->assertFalse(@$this->signsIn('request_streams', $this->assertion('https://' . $authority . '/identity', 'https://' . $authority . '/op')));
	}

	public function testTheOpenIDProviderSignsInWhomItsOwnServerVouchesFor()
	{
		$this->assertSame($this->url('own-identity'), $this->signsInThroughTheProvider($this->url('delegating-identity')),
			'The provider has to accept its own server, or the refusals below prove nothing');
	}

	public function testTheOpenIDProviderRefusesWhomAnotherServerVouchesFor()
	{
		$this->assertFalse($this->signsInThroughTheProvider($this->url('victim')));
	}

	public function testTheOpenIDProviderRefusesEveryoneWhenItsOwnServerCannotBeFound()
	{
		$this->assertFalse($this->signsInThroughTheProvider($this->url('probe')));
	}

	public function testSteamAsksSteamAboutAnIdentityItMayVouchFor()
	{
		$client = $this->steamClientFor($this->assertion(self::STEAM_IDENTITY, self::STEAM_ENDPOINT), $steam);

		try
		{
			$steam->authenticateFinish();
		}
		catch(\Hybridauth\Thirdparty\OpenID\ErrorException $e)
		{
		}

		$this->assertSame(array('HEAD ' . self::STEAM_IDENTITY), $client->requests,
			'Steam has to ask about its own identities, or the refusals below prove nothing');
	}

	public function testSteamFetchesNothingForAnIdentityThatIsNotSteams()
	{
		$this->assertSteamRefuses($this->assertion($this->url('own-identity'), self::STEAM_ENDPOINT));
	}

	public function testSteamFetchesNothingForAnEndpointThatIsNotSteams()
	{
		$this->assertSteamRefuses($this->assertion(self::STEAM_IDENTITY, $this->url('op')));
	}

	public function testSteamFetchesNothingForAnIdentityItDoesNotClaim()
	{
		$this->assertSteamRefuses($this->assertion(self::STEAM_IDENTITY, self::STEAM_ENDPOINT, 'https://steamcommunity.com/openid/id/76561198000000043'));
	}

	public function testSteamFetchesNothingForAnIdentityWithMoreAfterIt()
	{
		$this->assertSteamRefuses($this->assertion(self::STEAM_IDENTITY . "\n", self::STEAM_ENDPOINT));
	}

	/**
	 * @param string $page
	 * @return string the fixture page's address
	 */
	private function url($page)
	{
		return 'http://' . self::$authority . '/' . self::FIXTURE . '?p=' . $page;
	}

	/**
	 * @param string      $claimedId
	 * @param string      $endpoint
	 * @param string|null $identity the server's own identifier for the visitor, the claimed identifier when null
	 * @return array<string, string> a returning OpenID 2.0 assertion as PHP puts it in $_GET, signature included and invalid
	 */
	private function assertion($claimedId, $endpoint, $identity = null)
	{
		return array(
			'openid_ns'           => 'http://specs.openid.net/auth/2.0',
			'openid_mode'         => 'id_res',
			'openid_op_endpoint'  => $endpoint,
			'openid_claimed_id'   => $claimedId,
			'openid_identity'     => $identity === null ? $claimedId : $identity,
			'openid_return_to'    => self::CALLBACK,
			'openid_assoc_handle' => 'e107tests',
			'openid_signed'       => 'op_endpoint,claimed_id,identity,return_to,assoc_handle',
			'openid_sig'          => 'e107tests',
		);
	}

	/**
	 * Makes this request the callback's, carrying $query.
	 *
	 * @param array<string, string> $query
	 * @return void
	 */
	private function arrive(array $query)
	{
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['REQUEST_URI'] = (string) parse_url(self::CALLBACK, PHP_URL_PATH);
		$_GET = $_REQUEST = $query;
		$_POST = array();
	}

	/**
	 * @param string    $transport
	 * @param array     $assertion
	 * @param bool|null $verifyPeer LightOpenID's verify_peer, left as Hybridauth leaves it when null
	 * @return string|false the identity LightOpenID signs in, or false when it refuses the assertion
	 */
	private function signsIn($transport, array $assertion, $verifyPeer = null)
	{
		$this->arrive($assertion);

		$client = new LightOpenIDTransportFixture(self::CALLBACK);
		$client->transport = $transport;
		$client->verify_peer = $verifyPeer;

		try
		{
			return $client->validate() ? $client->identity : false;
		}
		catch(\Hybridauth\Thirdparty\OpenID\ErrorException $e)
		{
			return false;
		}
	}

	/**
	 * @param array                        $assertion
	 * @param \Hybridauth\Provider\Steam|null $steam set to the adapter, its client replaced by one that records and fetches nothing
	 * @return LightOpenIDTransportFixture the adapter's client
	 */
	private function steamClientFor(array $assertion, &$steam)
	{
		$this->arrive($assertion);

		$steam = new \Hybridauth\Provider\Steam(array('callback' => self::CALLBACK));

		return $this->giveClient($steam, null);
	}

	/**
	 * @param \Hybridauth\Adapter\OpenID $adapter
	 * @param string|null $transport {@see LightOpenIDTransportFixture::$transport}
	 * @return LightOpenIDTransportFixture the client the adapter now has
	 */
	private function giveClient($adapter, $transport)
	{
		$client = new LightOpenIDTransportFixture((string) parse_url(self::CALLBACK, PHP_URL_HOST));
		$client->transport = $transport;

		$property = new ReflectionProperty($adapter, 'openIdClient');
		$property->setAccessible(true);
		$property->setValue($adapter, $client);

		return $client;
	}

	/**
	 * Brings a visitor back to the OpenID provider with the fixture's server vouching for the fixture's own identity.
	 *
	 * @param string $identifier the provider's openid_identifier
	 * @return string|false the identity it signs in, or false when it refuses
	 */
	private function signsInThroughTheProvider($identifier)
	{
		$this->arrive($this->assertion($this->url('own-identity'), $this->url('op')));

		$provider = new \Hybridauth\Provider\OpenID(array('callback' => self::CALLBACK, 'openid_identifier' => $identifier));
		$provider->disconnect();
		$client = $this->giveClient($provider, 'request_curl');
		$client->returnUrl = self::CALLBACK;

		try
		{
			$provider->authenticate();

			return $provider->getUserProfile()->identifier;
		}
		catch(\Hybridauth\Exception\UnexpectedApiResponseException $e)
		{
			return false;
		}
		catch(\Hybridauth\Thirdparty\OpenID\ErrorException $e)
		{
			return false;
		}
		finally
		{
			$provider->disconnect();
		}
	}

	/**
	 * @param array $assertion
	 * @return void
	 */
	private function assertSteamRefuses(array $assertion)
	{
		$client = $this->steamClientFor($assertion, $steam);

		$refused = false;
		try
		{
			$steam->authenticateFinish();
		}
		catch(\Hybridauth\Exception\UnexpectedApiResponseException $e)
		{
			$refused = true;
		}
		catch(\Hybridauth\Thirdparty\OpenID\ErrorException $e)
		{
		}

		$this->assertTrue($refused, 'Steam must refuse an assertion it did not make');
		$this->assertSame(array(), $client->requests, 'Nothing may be fetched for an assertion Steam did not make');
	}

	/**
	 * Starts, once per process, a server for one identity and its OpenID server over TLS, under a certificate it signed itself.
	 *
	 * @return string its authority
	 */
	private function tlsAuthority()
	{
		if(self::$tlsAuthority === null)
		{
			self::$tlsAuthority = self::startTlsServer();
		}

		if(self::$tlsAuthority === false)
		{
			$this->markTestSkipped('A TLS server could not be started here.');
		}

		return self::$tlsAuthority;
	}

	/**
	 * @return string|false
	 */
	private static function startTlsServer()
	{
		if(!function_exists('openssl_pkey_new') || !function_exists('proc_open'))
		{
			return false;
		}

		$key = openssl_pkey_new(array('private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA));
		$csr = $key ? openssl_csr_new(array('commonName' => '127.0.0.1'), $key) : false;
		$certificate = $csr ? openssl_csr_sign($csr, null, $key, 1) : false;

		if(!$certificate || !openssl_x509_export($certificate, $certificatePem) || !openssl_pkey_export($key, $keyPem))
		{
			return false;
		}

		$pem = realpath(e_TEMP) . '/e107_tests_openid_tls.pem';
		file_put_contents($pem, $certificatePem . $keyPem);

		$php = (defined('PHP_BINARY') && is_executable(PHP_BINARY)) ? PHP_BINARY : 'php';
		$command = 'exec ' . escapeshellarg($php) . ' -r ' . escapeshellarg(self::tlsServerSource()) . ' ' . escapeshellarg($pem);

		$pipes = array();
		self::$tlsServer = proc_open($command, array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('file', '/dev/null', 'w')), $pipes);

		if(!is_resource(self::$tlsServer))
		{
			return false;
		}

		register_shutdown_function(function ()
		{
			proc_terminate(self::$tlsServer);
		});

		$ready = fgets($pipes[1]);

		return preg_match('/^listening (\d+)$/', trim((string) $ready), $match) ? '127.0.0.1:' . $match[1] : false;
	}

	/**
	 * @return string PHP for `php -r`, given the certificate and key file: answers for /identity with an XRDS naming /op, and for /op that the assertion is valid
	 */
	private static function tlsServerSource()
	{
		return <<<'PHP'
$context = stream_context_create(array('ssl' => array('local_cert' => $argv[1])));
$server = stream_socket_server('ssl://127.0.0.1:0', $errno, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
if(!$server) { echo "failed\n"; exit(1); }
$name = stream_socket_get_name($server, false);
$port = substr($name, strrpos($name, ':') + 1);
echo 'listening ', $port, "\n";
fclose(STDOUT);
while(true)
{
	$client = @stream_socket_accept($server, 60);
	if(!$client) { continue; }
	$head = '';
	while(($line = fgets($client)) !== false && $line !== "\r\n") { $head .= $line; }
	if(preg_match('/^content-length:\s*(\d+)/mi', $head, $length) && $length[1] > 0) { fread($client, (int) $length[1]); }
	if(strpos($head, ' /op') !== false)
	{
		$type = 'text/plain';
		$body = "ns:http://specs.openid.net/auth/2.0\nis_valid:true\n";
	}
	else
	{
		$type = 'application/xrds+xml';
		$body = '<?xml version="1.0" encoding="UTF-8"?><xrds:XRDS xmlns:xrds="xri://$xrds" xmlns="xri://$xrd*($v*2.0)"><XRD><Service priority="0">'
			. '<Type>http://specs.openid.net/auth/2.0/signon</Type><URI>https://127.0.0.1:' . $port . '/op</URI></Service></XRD></xrds:XRDS>';
	}
	$send = strncmp($head, 'HEAD ', 5) === 0 ? '' : $body;
	@fwrite($client, "HTTP/1.1 200 OK\r\nContent-Type: " . $type . "\r\nContent-Length: " . strlen($body) . "\r\nConnection: close\r\n\r\n" . $send);
	@fclose($client);
}
PHP;
	}

	/**
	 * @return string
	 */
	private function fixtureSource()
	{
		return strtr(<<<'PHP'
<?php
$base = 'http://' . $_SERVER['HTTP_HOST'] . '/' . {{FIXTURE}};
$head = $_SERVER['REQUEST_METHOD'] === 'HEAD';
$xrds = function ($server, $localId = null)
{
	header('Content-Type: application/xrds+xml');
	echo '<?xml version="1.0" encoding="UTF-8"?>'
		. '<xrds:XRDS xmlns:xrds="xri://$xrds" xmlns="xri://$xrd*($v*2.0)"><XRD><Service priority="0">'
		. '<Type>http://specs.openid.net/auth/2.0/signon</Type><URI>' . $server . '</URI>'
		. ($localId === null ? '' : '<LocalID>' . $localId . '</LocalID>')
		. '</Service></XRD></xrds:XRDS>';
};

switch(isset($_GET['p']) ? $_GET['p'] : '')
{
	case 'probe':
		echo {{SENTINEL}};
		break;

	case 'op':
		echo "ns:http://specs.openid.net/auth/2.0\nis_valid:true\n";
		break;

	case 'own-identity':
		$xrds($base . '?p=op');
		break;

	case 'delegating-identity':
		$xrds($base . '?p=op', $base . '?p=local-alice');
		break;

	case 'victim':
		$xrds($base . '?p=victim-op');
		break;

	case 'victim-op':
		echo "ns:http://specs.openid.net/auth/2.0\nis_valid:false\n";
		break;

	case 'redirect-to-victim-naming-xrds':
		if($head)
		{
			header('Content-Type: text/html');
			break;
		}
		header('X-XRDS-Location: ' . $base . '?p=own-identity');
		header('Location: ' . $base . '?p=victim', true, 302);
		break;

	case 'relative-redirect-naming-xrds':
		if($head)
		{
			header('Content-Type: text/html');
			break;
		}
		header('X-XRDS-Location: ' . $base . '?p=own-identity');
		header('Location: ' . {{FIXTURE}} . '?p=victim', true, 302);
		break;

	case 'head-redirects-to-victim':
		if($head)
		{
			header('Location: ' . $base . '?p=victim', true, 302);
			break;
		}
		$xrds($base . '?p=op');
		break;

	case 'redirect-to-own-identity':
		header('Location: ' . $base . '?p=own-identity', true, 302);
		break;
}
PHP
		, array('{{FIXTURE}}' => var_export(self::FIXTURE, true), '{{SENTINEL}}' => var_export(self::SENTINEL, true)));
	}
}
