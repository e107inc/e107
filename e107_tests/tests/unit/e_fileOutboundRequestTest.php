<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Outbound request policy for e_file, completing GHSA-92fr-7h4f-22pp /
 * CVE-2026-43936.
 *
 * The published fix validates the URL as typed and then hands it to cURL with
 * CURLOPT_FOLLOWLOCATION on, so libcurl re-issues the request at whatever the
 * server answers with. The validation is therefore one redirect deep. These
 * tests drive a real redirect chain against a real web server, so "every hop
 * is revalidated" is measured rather than asserted. The server is PHP's
 * built-in server started over the prepared tree.
 * {@see e_fileOutboundRequestTest::locateFixtureServer()}
 *
 * COVERAGE GAPS left behind by this file, deliberately and knowingly:
 *
 *  1. Every hop here is served by 127.0.0.1, which the real policy refuses.
 *     The chain tests therefore substitute the policy predicate for a
 *     recording double (@see E107P3RecordingFile) and measure *which URLs the
 *     production code hands to the predicate*. The predicate itself is tested
 *     separately and for real in testResolveOutboundTargetRejects*(). What is
 *     not covered end to end is a redirect from a genuinely public host to a
 *     private one; that needs a redirector service with a routable address in
 *     e107_tests/docker/compose.yml, which is out of scope for this package.
 *
 *  2. The DNS rebinding window itself, two lookups with the attacker owning
 *     the interval, is closed by the pin and is not reproduced here: that
 *     needs a controllable DNS server in the compose stack. What *is* covered
 *     is that the pin is honoured (testCurlConnectsToThePinnedAddress(),
 *     testStreamFallbackConnectsToThePinnedAddress(): a `.test` name with no
 *     DNS record anywhere can only be reached if it was) and that a peer the
 *     policy did not resolve is refused even when the pin is silently
 *     discarded (testCurlRefusesAPeerTheAddressPolicyDidNotResolve()).
 *
 *  3. e107_handlers/mail_validation_class.php still opens an unpolicied SMTP
 *     connection to a caller-supplied domain's MX. It is out of this package
 *     and untested here; see the advisory.
 */

class e_fileOutboundRequestTest extends \Test\Unit
{

	/** Fixture written into the served tree. */
	const HOP_FIXTURE = 'e107_tests_p3_hop.php';

	/** Emitted by the fixture only once it has stopped redirecting. */
	const FINAL_SENTINEL = 'P3_FINAL_SENTINEL';

	/** Emitted by the fixture in the body of each 302, alongside the Location. */
	const HOP_SENTINEL = 'P3_HOP_BODY';

	/** Highest hop count e_file is willing to follow. */
	const MAX_REDIRECTS = 5;

	/** A routable literal, so no test in this file needs working DNS. */
	const PUBLIC_IP = '93.184.216.34';

	/** A second loopback literal, so a cross-origin hop needs no DNS either. */
	const OTHER_HOST = '127.0.0.2';

	/** RFC 6761 reserves .test: nothing anywhere resolves this name. */
	const PINNED_HOST = 'p3-pin.test';

	/**
	 * A second name for the negative controls, because libcurl before 7.62
	 * keeps a process-wide DNS cache that CURLOPT_RESOLVE writes into. On PHP
	 * 5.6 (libcurl 7.52) the pinned fetch therefore resolves the name for the
	 * unpinned fetch that follows it, and the control passes for the wrong
	 * reason. A name of its own cannot be poisoned by the pin.
	 */
	const UNPINNED_HOST = 'p3-unpinned.test';

	/** The vhost certificate the harness generates. @see docker/Dockerfile */
	const CA_BUNDLE = '/etc/ssl/e107/web.crt';

	/** @var e_file */
	protected $fl;

	/** @var string file getRemoteFile() downloads into */
	private $downloadPath;

	/** @var string file the fixture appends to when asked to count its hits */
	private $hitPath;

	/** @var string|false authority the fixture answers on, or false for none */
	private static $authority;

	/** @var string|false host the harness's HTTPS vhost answers the fixture on, or false for none */
	private static $tlsHost = false;

	/** @var resource|null the `php -S` child, when this class had to start one */
	private static $server;

	protected function _before()
	{
		require_once(codecept_data_dir('e_fileOutboundRequestProbes.php'));

		$this->fl = new e_file();

		$this->downloadPath = e_TEMP . 'e107_tests_p3_download.txt';
		@unlink($this->downloadPath);

		$this->hitPath = e_TEMP . 'e107_tests_p3_hits.txt';
		$this->resetFixtureHits();

		$this->writeAppFile(self::HOP_FIXTURE, $this->fixtureSource());

		$this->locateFixtureServer();
	}

	protected function _after()
	{
		@unlink($this->downloadPath);
		@unlink($this->hitPath);
	}

	/**
	 * Start PHP's own server over the prepared tree, and find the harness's HTTPS vhost for the TLS cases, once per process.
	 *
	 * @return void
	 */
	private function locateFixtureServer()
	{
		if(self::$authority !== null)
		{
			return;
		}

		$params = unserialize(PARAMS_SERIALIZED);
		$host = empty($params['url']) ? '' : (string) parse_url($params['url'], PHP_URL_HOST);
		self::$tlsHost = ($host !== '' && is_file(self::CA_BUNDLE) && $this->fixtureAnswers($host, 'https')) ? $host : false;

		self::$authority = $this->startBuiltInServer();
	}

	/**
	 * @param string $authority host, with a port when it is not the default
	 * @param string $scheme
	 * @return bool whether the fixture is what answers there
	 */
	private function fixtureAnswers($authority, $scheme)
	{
		// The harness vhost is self signed, and this probe is not the test:
		// what it establishes is only that the fixture is being served.
		$context = stream_context_create(array(
			'http' => array('timeout' => 5),
			'ssl'  => array('verify_peer' => false, 'verify_peer_name' => false),
		));

		$url = $scheme . '://' . $authority . '/' . self::HOP_FIXTURE . '?hop=0&stop=0';

		return @file_get_contents($url, false, $context) === self::FINAL_SENTINEL;
	}

	/**
	 * @return string|false the authority the built-in server ended up on
	 */
	private function startBuiltInServer()
	{
		if(!function_exists('proc_open'))
		{
			return false;
		}

		$php = (defined('PHP_BINARY') && is_executable(PHP_BINARY)) ? PHP_BINARY : 'php';

		// Every address rather than 127.0.0.1: the cross-origin case reaches the
		// same server on a second loopback literal, and the address literal
		// case on ::1. [::] takes both families where the host has IPv6.
		foreach(array('[::]', '0.0.0.0') as $listen)
		{
			// Twice on each, every time on a fresh port: something else can take the
			// one freePort() found before the server binds it.
			for($attempt = 0; $attempt < 2; $attempt++)
			{
				$port = $this->freePort();
				if($port === false)
				{
					return false;
				}

				// exec, so the handle is the server itself and stopBuiltInServer()
				// stops it rather than the shell that started it.
				$command = 'exec ' . escapeshellarg($php) . ' -S ' . $listen . ':' . $port . ' -t ' . escapeshellarg(APP_PATH);
				$quiet   = array(
					0 => array('file', '/dev/null', 'r'),
					1 => array('file', '/dev/null', 'w'),
					2 => array('file', '/dev/null', 'w'),
				);

				$pipes  = array();
				$server = @proc_open($command, $quiet, $pipes);

				if(!is_resource($server))
				{
					return false;
				}

				self::$server = $server;
				register_shutdown_function(array(__CLASS__, 'stopBuiltInServer'));

				$authority = '127.0.0.1:' . $port;
				$outcome = \Test\Poll::until(function () use ($authority, $server)
				{
					if($this->fixtureAnswers($authority, 'http'))
					{
						return 'answering';
					}

					$status = proc_get_status($server);

					return $status['running'] ? false : 'exited';
				}, 30);

				if($outcome === 'answering')
				{
					return $authority;
				}

				self::stopBuiltInServer();
			}
		}

		return false;
	}

	/**
	 * @return int|false a port nothing was listening on a moment ago
	 */
	private function freePort()
	{
		$errno  = 0;
		$errstr = '';
		$probe  = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);

		if(!is_resource($probe))
		{
			return false;
		}

		$name = stream_socket_get_name($probe, false);
		fclose($probe);

		$port = (int) substr($name, strrpos($name, ':') + 1);

		return ($port > 0) ? $port : false;
	}

	/**
	 * @return void
	 */
	public static function stopBuiltInServer()
	{
		if(is_resource(self::$server))
		{
			proc_terminate(self::$server);
			proc_close(self::$server);
		}

		self::$server = null;
	}

	/**
	 * Guard for every case that drives the fixture over HTTP. A server that is
	 * there but serving something else is still a failure: that is the vacuous
	 * pass this file exists to prevent. Having no server at all is not, because
	 * the policy cases below it are the ones that carry the security assertions
	 * and they run either way.
	 *
	 * @return void
	 */
	private function requireFixtureServer()
	{
		if(self::$authority === false)
		{
			self::markTestSkipped(
				'PHP\'s own server could not be started over ' . APP_PATH . ' here, '
				. 'so the redirect chain cannot be driven.');
		}

		self::assertTrue($this->fixtureAnswers(self::$authority, 'http'),
			'The redirect fixture is not being served from ' . $this->fixtureUrl()
			. '. Every chain assertion below would be vacuous, so stop here.');
	}

	/**
	 * libcurl only started rejecting out-of-range option values around 7.62.
	 * Older builds, which is what PHP 5.6 ships against, accept every value
	 * this file can offer without complaint, so curl_setopt_array() cannot be
	 * made to fail and there is nothing to observe. The production behaviour is
	 * unchanged there; only the trigger is missing.
	 *
	 * @return void
	 */
	private function requireOptionValidatingLibcurl()
	{
		$probe = curl_init('http://127.0.0.1/');

		if(@curl_setopt($probe, CURLOPT_MAXREDIRS, -2))
		{
			$version = curl_version();
			self::markTestSkipped(
				'libcurl ' . $version['version'] . ' does not validate option values, so no option can be'
				. ' offered that it will refuse. Needs libcurl 7.62 or later.');
		}
	}

	/**
	 * libcurl opens the cookie file from the directory the process started in, which chdir() does not move on a thread-safe PHP.
	 *
	 * @param string $file as e_file names it, and absent
	 * @return void
	 */
	private function requireACookieFileLibcurlFinds($file)
	{
		$probe = curl_init();
		curl_setopt_array($probe, array(CURLOPT_COOKIEJAR => $file, CURLOPT_COOKIELIST => 'Set-Cookie: probe=1; domain=probe.invalid'));
		unset($probe);
		clearstatcache();

		$found = is_file($file);
		@unlink($file);

		if(!$found)
		{
			self::markTestSkipped(
				'libcurl does not find ' . $file . ' from the directory this process started in, so no request keeps a'
				. ' cookie here and there is nothing for the option to switch off.');
		}
	}

	/**
	 * @return void
	 */
	private function requireTlsFixture()
	{
		$this->requireFixtureServer();

		if(!self::$tlsHost)
		{
			self::markTestSkipped(
				'The TLS cases need the harness\'s own HTTPS vhost and its certificate at ' . self::CA_BUNDLE
				. '; PHP\'s built-in server speaks no TLS, so refusing a peer here would prove nothing.');
		}
	}

	/**
	 * A redirector that answers with a 3xx until the requested hop count is
	 * reached, then with a sentinel. It boots nothing: no class2.php, so no
	 * flood protection and no session, and a twenty hop chain costs nothing.
	 *
	 * Query parameters: hop, stop, code (default 302), host (send the next hop
	 * somewhere else), sleep (seconds each redirecting hop takes), echo (report
	 * the method, the body and the headers of the final request), setcookie
	 * (answer with a cookie, which echo then reports when it comes back).
	 *
	 * @return string
	 */
	private function fixtureSource()
	{
		$php = "<?php\n";
		$php .= "\$hop = isset(\$_GET['hop']) ? (int) \$_GET['hop'] : 0;\n";
		$php .= "\$stop = isset(\$_GET['stop']) ? (int) \$_GET['stop'] : 0;\n";
		$php .= "\$code = isset(\$_GET['code']) ? (int) \$_GET['code'] : 302;\n";
		$php .= "\$host = isset(\$_GET['host']) ? \$_GET['host'] : '';\n";
		$php .= "\$echo = isset(\$_GET['echo']);\n";
		$php .= "if(isset(\$_GET['log']))\n{\n";
		$php .= "\tfile_put_contents('" . $this->hitPath . "', 'x', FILE_APPEND | LOCK_EX);\n}\n";
		$php .= "if(isset(\$_GET['setcookie']))\n{\n\tsetcookie('p3', 'kept');\n}\n";
		$php .= "if(isset(\$_GET['loghost']))\n{\n";
		$php .= "\tfile_put_contents('" . $this->hitPath . "', isset(\$_SERVER['HTTP_HOST']) ? \$_SERVER['HTTP_HOST'] : '', FILE_APPEND | LOCK_EX);\n}\n";
		$php .= "if(\$hop < \$stop)\n{\n";
		$php .= "\tsleep(isset(\$_GET['sleep']) ? (int) \$_GET['sleep'] : 0);\n";
		$php .= "\t\$next = '/" . self::HOP_FIXTURE . "?hop=' . (\$hop + 1) . '&stop=' . \$stop;\n";
		$php .= "\t\$next .= (\$code !== 302) ? '&code=' . \$code : '';\n";
		$php .= "\t\$next .= (\$host !== '') ? '&host=' . rawurlencode(\$host) : '';\n";
		$php .= "\t\$next .= isset(\$_GET['sleep']) ? '&sleep=' . (int) \$_GET['sleep'] : '';\n";
		$php .= "\t\$next .= \$echo ? '&echo=1' : '';\n";
		$php .= "\t\$next .= isset(\$_GET['log']) ? '&log=1' : '';\n";
		$php .= "\t\$next = ((\$host !== '') ? 'http://' . \$host : '') . \$next;\n";
		$php .= "\theader('Location: ' . \$next, true, \$code);\n";
		$php .= "\techo '" . self::HOP_SENTINEL . "_' . \$hop;\n";
		$php .= "\texit;\n}\n";
		$php .= "if(isset(\$_GET['final']))\n{\n";
		$php .= "\thttp_response_code((int) \$_GET['final']);\n}\n";
		$php .= "if(isset(\$_GET['nobody']))\n{\n\texit;\n}\n";
		$php .= "echo '" . self::FINAL_SENTINEL . "';\n";
		$php .= "if(!\$echo)\n{\n\texit;\n}\n";
		// getallheaders() is an Apache thing until PHP 7.3, so the built-in
		// server needs the $_SERVER route or the header cases read vacuously.
		$php .= "\$headers = function_exists('getallheaders') ? getallheaders() : array();\n";
		$php .= "if(empty(\$headers))\n{\n";
		$php .= "\tforeach(\$_SERVER as \$key => \$value)\n\t{\n";
		$php .= "\t\tif(strpos(\$key, 'HTTP_') === 0)\n\t\t{\n";
		$php .= "\t\t\t\$headers[str_replace('_', '-', substr(\$key, 5))] = \$value;\n";
		$php .= "\t\t}\n\t}\n}\n";
		$php .= "\$headers = array_change_key_case(\$headers, CASE_LOWER);\n";
		$php .= "echo '|method=' . \$_SERVER['REQUEST_METHOD'];\n";
		$php .= "echo '|body=' . file_get_contents('php://input');\n";
		$php .= "echo '|authorization=' . (isset(\$headers['authorization']) ? \$headers['authorization'] : '');\n";
		$php .= "echo '|mark=' . (isset(\$headers['x-p3-mark']) ? \$headers['x-p3-mark'] : '');\n";
		$php .= "echo '|cookie=' . (isset(\$_COOKIE['p3']) ? \$_COOKIE['p3'] : '') . '|';\n";

		return $php;
	}

	/**
	 * @param int    $hop
	 * @param int    $stop
	 * @param string $scheme
	 * @param string $extra  further fixture parameters, leading '&' included
	 * @return string
	 */
	private function hopUrl($hop, $stop, $scheme = 'http', $extra = '')
	{
		return $this->fixtureUrl($scheme) . '?hop=' . $hop . '&stop=' . $stop . $extra;
	}

	/**
	 * @param string $scheme
	 * @return string the fixture's own URL, query excluded
	 */
	private function fixtureUrl($scheme = 'http')
	{
		// TLS is only ever the harness's vhost, which is on the default port.
		$authority = ($scheme === 'https') ? self::$tlsHost : self::$authority;

		return $scheme . '://' . $authority . '/' . self::HOP_FIXTURE;
	}

	/**
	 * @return string ':port'
	 */
	private function fixturePort()
	{
		return (string) substr(self::$authority, strpos(self::$authority, ':'));
	}

	/**
	 * Every URL the chain visits, in order, for a chain of $stop redirects.
	 *
	 * @param int $stop
	 * @return string[]
	 */
	private function hopChain($stop)
	{
		$chain = array();
		for($i = 0; $i <= $stop; $i++)
		{
			$chain[] = $this->hopUrl($i, $stop);
		}

		return $chain;
	}

	/**
	 * The option array cURL is actually driven with. Asserting on the array
	 * rather than on the handle is what catches the commonest regression in
	 * this area: someone flips a default back and nothing notices, because a
	 * cURL handle will not tell you what was set on it.
	 */
	public function testCurlOptionArrayCarriesTheHardenedDefaults()
	{
		$options = $this->fl->curlOptions('http://' . self::PUBLIC_IP . '/x.zip');

		// Positive control: a legitimate public URL still yields a usable
		// request, so nothing below can be satisfied by refusing everything.
		self::assertIsArray($options, 'A public HTTP URL must still be fetchable.');
		self::assertSame('http://' . self::PUBLIC_IP . '/x.zip', $options[CURLOPT_URL]);

		self::assertFalse($options[CURLOPT_FOLLOWLOCATION],
			'libcurl must not follow redirects on its own: it would do so without revalidating the target.');
		self::assertSame(self::MAX_REDIRECTS, $options[CURLOPT_MAXREDIRS],
			'The redirect chain must be capped.');
		self::assertSame(CURLPROTO_HTTP | CURLPROTO_HTTPS, $options[CURLOPT_PROTOCOLS]);
		self::assertSame(CURLPROTO_HTTP | CURLPROTO_HTTPS, $options[CURLOPT_REDIR_PROTOCOLS]);
	}

	/**
	 * Deltik's decision: verify the peer unconditionally, no preference and no
	 * new-installs-only carve out.
	 */
	public function testCurlOptionArrayVerifiesTheTlsPeer()
	{
		$options = $this->fl->curlOptions('https://' . self::PUBLIC_IP . '/x.zip');

		self::assertIsArray($options, 'A public HTTPS URL must still be fetchable.');
		self::assertTrue($options[CURLOPT_SSL_VERIFYPEER],
			'The certificate chain must be verified.');
		self::assertSame(2, $options[CURLOPT_SSL_VERIFYHOST],
			'The certificate must be verified to match the host.');
	}

	public function testCurlOptionArrayLeavesTheCookieFileOutWhenTheCallerRefusesCookies()
	{
		$url = 'http://' . self::PUBLIC_IP . '/x.zip';
		$kept = array();

		foreach(array(null, array(), array('timeout' => 3), array('cookies' => true)) as $options)
		{
			$kept = $this->fl->curlOptions($url, $options);

			self::assertSame(e_SYSTEM . 'cookies.txt', $kept[CURLOPT_COOKIEFILE],
				'A caller that says nothing about cookies must go on sending them.');
			self::assertSame(e_SYSTEM . 'cookies.txt', $kept[CURLOPT_COOKIEJAR],
				'A caller that says nothing about cookies must go on keeping them.');
		}

		$refused = $this->fl->curlOptions($url, array('cookies' => false));

		self::assertIsArray($refused);
		self::assertArrayNotHasKey(CURLOPT_COOKIEFILE, $refused, 'No cookie may be sent.');
		self::assertArrayNotHasKey(CURLOPT_COOKIEJAR, $refused, 'No cookie may be kept.');
		self::assertSame(array_diff_key($kept, array(CURLOPT_COOKIEFILE => true, CURLOPT_COOKIEJAR => true)), $refused,
			'Nothing else about the request may change.');
	}

	public function testAHandleThatRefusesCookiesDoesNotCreateTheCookieFile()
	{
		$file = e_SYSTEM . 'cookies.txt';
		$saved = is_file($file) ? file_get_contents($file) : null;
		@unlink($file);

		try
		{
			self::assertNotFalse($this->fl->initCurl('http://' . self::PUBLIC_IP . '/', array('cookies' => false)));
			clearstatcache();
			self::assertFalse(file_exists($file), 'A request without cookies must leave no cookie file behind.');

			self::assertNotFalse($this->fl->initCurl('http://' . self::PUBLIC_IP . '/'));
			clearstatcache();
			self::assertTrue(file_exists($file), 'Positive control: every other request still creates the file it shares.');
		}
		finally
		{
			@unlink($file);

			if($saved !== null)
			{
				file_put_contents($file, $saved);
			}
		}
	}

	public function testARequestThatRefusesCookiesNeitherKeepsNorSendsOne()
	{
		$this->requireFixtureServer();

		$file = e_SYSTEM . 'cookies.txt';
		$saved = is_file($file) ? file_get_contents($file) : null;
		@unlink($file);

		$fetch = function($parameters, $options = array())
		{
			$fl = new E107P3RecordingFile();

			return $fl->getRemoteContent($this->hopUrl(0, 0, 'http', $parameters), $options);
		};

		try
		{
			$this->requireACookieFileLibcurlFinds($file);

			$fetch('&setcookie=1', array('cookies' => false));
			self::assertStringContainsString('|cookie=|', $fetch('&echo=1'),
				'A request that refuses cookies must not keep the one the server set.');

			$fetch('&setcookie=1');
			self::assertStringContainsString('|cookie=kept|', $fetch('&echo=1'),
				'Positive control: every other request still keeps a cookie and sends it back.');

			self::assertStringContainsString('|cookie=|', $fetch('&echo=1', array('cookies' => false)),
				'A request that refuses cookies must not send one an earlier request kept.');
		}
		finally
		{
			@unlink($file);

			if($saved !== null)
			{
				file_put_contents($file, $saved);
			}
		}
	}

	/**
	 * initCurl() is public API and third-party plugins call it directly, so the
	 * policy has to live in the option builder rather than only in e_file's own
	 * callers. No core caller outside file_class.php remains.
	 */
	public function testCurlOptionsRefusesAnUnsafeAddress()
	{
		// Positive control first, so a blanket refusal cannot pass this test.
		self::assertIsArray($this->fl->curlOptions('http://' . self::PUBLIC_IP . '/'));

		self::assertFalse($this->fl->curlOptions('http://127.0.0.1/'));
		self::assertFalse($this->fl->curlOptions('http://169.254.169.254/latest/meta-data/'));
		self::assertFalse($this->fl->curlOptions('file:///etc/passwd'));
	}

	/**
	 * The address that passed the policy is the address libcurl must connect
	 * to. Without the pin the validating lookup and the connecting lookup are
	 * two different lookups and DNS rebinding still works.
	 */
	public function testCurlOptionsPinsTheValidatedAddresses()
	{
		$fl = new E107P3ResolverFile();
		$fl->addresses = array(self::PUBLIC_IP, '8.8.8.8');

		$options = $fl->curlOptions('http://p3-pin.test/x.zip');
		self::assertIsArray($options);
		self::assertSame(array('p3-pin.test:80:' . self::PUBLIC_IP . ',8.8.8.8'), $options[CURLOPT_RESOLVE]);

		$options = $fl->curlOptions('https://p3-pin.test/x.zip');
		self::assertSame(array('p3-pin.test:443:' . self::PUBLIC_IP . ',8.8.8.8'), $options[CURLOPT_RESOLVE],
			'The pin has to carry the port cURL will connect on.');

		$options = $fl->curlOptions('https://p3-pin.test:8443/x.zip');
		self::assertSame(array('p3-pin.test:8443:' . self::PUBLIC_IP . ',8.8.8.8'), $options[CURLOPT_RESOLVE]);

		$fl->addresses = array('2606:4700:4700::1111');
		$options = $fl->curlOptions('http://p3-pin.test/x.zip');
		self::assertSame(array('p3-pin.test:80:[2606:4700:4700::1111]'), $options[CURLOPT_RESOLVE],
			'IPv6 literals have to be bracketed inside a CURLOPT_RESOLVE entry.');
	}

	/**
	 * Comma separated addresses in one CURLOPT_RESOLVE entry arrived in
	 * libcurl 7.59.0. An older build silently discards an entry it cannot
	 * parse, which would leave the connection unpinned, so only the first
	 * address is offered there.
	 */
	public function testCurlOptionsPinsASingleAddressOnLegacyLibcurl()
	{
		$fl = new E107P3ResolverFile();
		$fl->addresses = array(self::PUBLIC_IP, '8.8.8.8');
		$fl->versionNumber = 0x073A00; // 7.58.0

		$options = $fl->curlOptions('http://p3-pin.test/x.zip');
		self::assertSame(array('p3-pin.test:80:' . self::PUBLIC_IP), $options[CURLOPT_RESOLVE]);
	}

	/**
	 * An address literal was never resolved, so there is nothing to pin and an
	 * entry would only be noise.
	 */
	public function testCurlOptionsDoesNotPinAnAddressLiteral()
	{
		$options = $this->fl->curlOptions('http://' . self::PUBLIC_IP . '/x.zip');
		self::assertArrayNotHasKey(CURLOPT_RESOLVE, $options);
	}

	/**
	 * A name whose RRset mixes a public address with a private one is the
	 * cheap form of rebinding: resolve twice, get a different answer. One bad
	 * record poisons the whole name.
	 */
	public function testResolveOutboundTargetRejectsAMixedRrset()
	{
		$fl = new E107P3ResolverFile();

		// Positive control: an all-public RRset resolves to a usable target.
		$fl->addresses = array(self::PUBLIC_IP, '8.8.8.8');
		$target = $fl->resolveOutboundTarget('http://p3-pin.test/');
		self::assertIsArray($target);
		self::assertSame(array(self::PUBLIC_IP, '8.8.8.8'), $target['addresses']);
		self::assertSame('p3-pin.test', $target['host']);
		self::assertSame(80, $target['port']);

		$fl->addresses = array(self::PUBLIC_IP, '127.0.0.1');
		self::assertFalse($fl->resolveOutboundTarget('http://p3-pin.test/'));

		$fl->addresses = array(self::PUBLIC_IP, '169.254.169.254');
		self::assertFalse($fl->resolveOutboundTarget('http://p3-pin.test/'));

		$fl->addresses = array();
		self::assertFalse($fl->resolveOutboundTarget('http://p3-pin.test/'),
			'A name with no A or AAAA record has nothing to pin to.');
	}

	/**
	 * PHP's own resolver and the operating system's do not always agree.
	 * dns_get_record() builds its own queries instead of calling
	 * getaddrinfo(), and on Windows it fails per host and per call, so a name
	 * cURL reaches without trouble was being refused as unsafe.
	 */
	public function testResolveHostnameFallsBackToTheSystemResolver()
	{
		$fl = new E107P3SplitResolverFile();

		// Positive control: the first resolver answers and the second is not consulted.
		$fl->dnsRecords = array(self::PUBLIC_IP);
		$fl->systemRecords = array('127.0.0.1');
		$target = $fl->resolveOutboundTarget('http://p3-split.test/');
		self::assertIsArray($target);
		self::assertSame(array(self::PUBLIC_IP), $target['addresses'],
			'The system resolver is a fallback, not a second source to merge in.');

		$fl->dnsRecords = array();
		$fl->systemRecords = array('8.8.8.8');
		$target = $fl->resolveOutboundTarget('http://p3-split.test/');
		self::assertIsArray($target);
		self::assertSame(array('8.8.8.8'), $target['addresses']);
	}


	/**
	 * The fallback answer is put to the same address test as any other, so a
	 * resolver that says 127.0.0.1 is refused exactly as before, and a name
	 * neither resolver can see stays refused.
	 */
	public function testTheSystemResolverAnswerFacesTheSameAddressTest()
	{
		$fl = new E107P3SplitResolverFile();
		$fl->dnsRecords = array();

		$fl->systemRecords = array('127.0.0.1');
		self::assertFalse($fl->resolveOutboundTarget('http://p3-split.test/'));

		$fl->systemRecords = array('169.254.169.254');
		self::assertFalse($fl->resolveOutboundTarget('http://p3-split.test/'));

		$fl->systemRecords = array(self::PUBLIC_IP, '10.0.0.1');
		self::assertFalse($fl->resolveOutboundTarget('http://p3-split.test/'),
			'One private answer still poisons the whole name.');

		$fl->systemRecords = array('not-an-address');
		self::assertFalse($fl->resolveOutboundTarget('http://p3-split.test/'));

		$fl->systemRecords = array();
		self::assertFalse($fl->resolveOutboundTarget('http://p3-split.test/'),
			'Neither resolver answering is still a refusal.');

		// Positive control, so the refusals above are the address test talking
		// and not a fallback that never ran.
		$fl->systemRecords = array(self::PUBLIC_IP);
		self::assertIsArray($fl->resolveOutboundTarget('http://p3-split.test/'));
	}


	/**
	 * The C library and some DNS resolvers answer a host that ends in a number
	 * with an address of their own reading, so neither is asked about one.
	 */
	public function testNeitherResolverIsAskedAboutAnAddressSpelling()
	{
		$fl = new E107P3SplitResolverFile();
		$fl->dnsRecords = array(self::PUBLIC_IP);
		$fl->systemRecords = array(self::PUBLIC_IP);

		self::assertFalse($fl->resolveOutboundTarget('http://16843009/'),
			'1.1.1.1 in decimal is an address literal, not a name.');
		self::assertFalse($fl->resolveOutboundTarget('http://1.1/'));
		self::assertFalse($fl->resolveOutboundTarget('http://0x01010101/'));
		self::assertFalse($fl->resolveOutboundTarget('http://2130706433/'));
		self::assertFalse($fl->resolveOutboundTarget('http://0177.0.0.1/'),
			'0177.0.0.1 is 127.0.0.1 in octal, whatever a resolver reads it as.');
		self::assertFalse($fl->resolveOutboundTarget('http://127.0.0.0x1/'));
		self::assertFalse($fl->resolveOutboundTarget('http://1.1.1.1./'));
		self::assertFalse($fl->resolveOutboundTarget('http://127.0.0.%31/'),
			'%31 decodes to 1.');
		self::assertFalse($fl->resolveOutboundTarget("http://\xEF\xBC\x91\xEF\xBC\x92\xEF\xBC\x97.\xEF\xBC\x90.\xEF\xBC\x90.\xEF\xBC\x91/"),
			'Fullwidth digits map to ASCII ones.');
		self::assertFalse($fl->resolveOutboundTarget("http://127\xE3\x80\x820\xE3\x80\x820\xE3\x80\x821/"),
			'An ideographic full stop maps to a dot.');

		self::assertSame(array(), $fl->addressesFor('16843009'));
		self::assertSame(array(), $fl->addressesFor('0x01010101'));

		self::assertIsArray($fl->resolveOutboundTarget('http://p3-split.test/'),
			'The same answer for a name is taken.');
		self::assertIsArray($fl->resolveOutboundTarget('http://0x0.test/'),
			'A name may start with 0x.');
	}


	/**
	 * The fallback runs the real system resolver, on the one name every host
	 * this suite runs on resolves without a name server: gethostbyname() would
	 * answer a failed lookup with the name it was handed, gethostbynamel()
	 * answers false.
	 */
	public function testTheSystemResolverHalfAnswersWithAddressesOnly()
	{
		$fl = new E107P3SplitResolverFile();
		$fl->dnsRecords = array();

		$addresses = $fl->addressesFor('localhost');

		self::assertNotSame(array(), $addresses,
			'localhost resolves through the system resolver wherever this suite runs.');
		self::assertFalse(in_array('localhost', $addresses, true),
			'A name is not an address.');

		foreach($addresses as $ip)
		{
			self::assertNotFalse(filter_var($ip, FILTER_VALIDATE_IP), $ip);
		}
	}


	/**
	 * The per-hop predicate has to refuse everything isUrlSafe() refuses,
	 * because it is what isUrlSafe() now answers from.
	 */
	public function testResolveOutboundTargetRejectsTheKnownEvasions()
	{
		// Positive controls, one per rejected shape below.
		self::assertIsArray($this->fl->resolveOutboundTarget('http://' . self::PUBLIC_IP . '/'));
		self::assertIsArray($this->fl->resolveOutboundTarget('https://' . self::PUBLIC_IP . '/'));
		self::assertIsArray($this->fl->resolveOutboundTarget('HTTP://' . self::PUBLIC_IP . '/'),
			'The scheme is case insensitive.');
		self::assertIsArray($this->fl->resolveOutboundTarget('http://127.0.0.1@' . self::PUBLIC_IP . '/'),
			'Userinfo that looks like a private address is not the host.');

		// Loopback and the unspecified address.
		self::assertFalse($this->fl->resolveOutboundTarget('http://127.0.0.1/'));
		self::assertFalse($this->fl->resolveOutboundTarget('http://127.1.2.3/'));
		self::assertFalse($this->fl->resolveOutboundTarget('http://0.0.0.0/'));
		self::assertFalse($this->fl->resolveOutboundTarget('http://[::1]/'));

		// Link local, including the cloud metadata endpoint.
		self::assertFalse($this->fl->resolveOutboundTarget('http://169.254.169.254/latest/meta-data/'));
		self::assertFalse($this->fl->resolveOutboundTarget('http://[fe80::1]/'));

		// RFC 1918 and IPv6 unique local.
		self::assertFalse($this->fl->resolveOutboundTarget('http://10.0.0.1/'));
		self::assertFalse($this->fl->resolveOutboundTarget('http://172.16.0.1/'));
		self::assertFalse($this->fl->resolveOutboundTarget('http://192.168.1.1/'));
		self::assertFalse($this->fl->resolveOutboundTarget('http://[fd00::1]/'));
		self::assertFalse($this->fl->resolveOutboundTarget('http://[::ffff:127.0.0.1]/'));

		// Decimal and octal spellings of 127.0.0.1.
		self::assertFalse($this->fl->resolveOutboundTarget('http://2130706433/'));
		self::assertFalse($this->fl->resolveOutboundTarget('http://0x7f000001/'));
		self::assertFalse($this->fl->resolveOutboundTarget('http://0177.0.0.1/'));

		// Userinfo hiding the real authority.
		self::assertFalse($this->fl->resolveOutboundTarget('http://' . self::PUBLIC_IP . '@127.0.0.1/'));
		self::assertFalse($this->fl->resolveOutboundTarget('http://user:pass@169.254.169.254/'));

		// Scheme confusion.
		self::assertFalse($this->fl->resolveOutboundTarget('file:///etc/passwd'));
		self::assertFalse($this->fl->resolveOutboundTarget('gopher://' . self::PUBLIC_IP . '/'));
		self::assertFalse($this->fl->resolveOutboundTarget('ftp://' . self::PUBLIC_IP . '/'));
		self::assertFalse($this->fl->resolveOutboundTarget('http:' . self::PUBLIC_IP));
		self::assertFalse($this->fl->resolveOutboundTarget('//' . self::PUBLIC_IP . '/'));
		self::assertFalse($this->fl->resolveOutboundTarget(''));
	}

	/**
	 * isUrlSafe() keeps its published meaning: it is the boolean face of the
	 * per-hop predicate, not a second implementation of it.
	 */
	public function testIsUrlSafeAnswersFromThePerHopPredicate()
	{
		self::assertTrue($this->fl->isUrlSafe('http://' . self::PUBLIC_IP . '/'));
		self::assertFalse($this->fl->isUrlSafe('http://127.0.0.1/'));
	}

	/**
	 * The vulnerability itself. A real three URL chain is served by the
	 * container's Apache; the recording double reports which URLs the fetch
	 * put to the policy. With CURLOPT_FOLLOWLOCATION on, only the first one
	 * ever is: libcurl walks the rest by itself.
	 */
	public function testGetRemoteContentValidatesEveryRedirectHop()
	{
		$this->requireFixtureServer();

		$fl = new E107P3RecordingFile();

		$body = $fl->getRemoteContent($this->hopUrl(0, 2));

		// Positive control: the walk still ends where libcurl's would have.
		self::assertSame(self::FINAL_SENTINEL, $body,
			'Following the chain by hand must still deliver the final body.');

		self::assertSame($this->hopChain(2), $fl->uniqueSeen(),
			'Every URL in the chain has to be put to the policy, not just the first.');
	}

	/**
	 * A hop the policy refuses stops the fetch. Paired with the positive
	 * control above it, so a fetch that refuses everything fails this test.
	 */
	public function testGetRemoteContentRefusesAHopThePolicyRejects()
	{
		$this->requireFixtureServer();

		$permissive = new E107P3RecordingFile();
		self::assertSame(self::FINAL_SENTINEL, $permissive->getRemoteContent($this->hopUrl(0, 2)),
			'Positive control: the same chain succeeds when the policy allows every hop.');

		$fl = new E107P3RecordingFile();
		$fl->allowHops = 2; // the third URL is refused

		$body = $fl->getRemoteContent($this->hopUrl(0, 2));

		self::assertFalse($body, 'A refused hop must abort the fetch.');
		self::assertStringContainsString('private/reserved IP', $fl->getErrorMessage());
		self::assertSame($this->hopChain(2), $fl->uniqueSeen());
	}

	/**
	 * An open ended chain is a denial of service against the site itself, and
	 * libcurl's own default for CURLOPT_MAXREDIRS is unlimited.
	 */
	public function testGetRemoteContentCapsTheRedirectChain()
	{
		$this->requireFixtureServer();

		$atCap = new E107P3RecordingFile();
		self::assertSame(self::FINAL_SENTINEL, $atCap->getRemoteContent($this->hopUrl(0, self::MAX_REDIRECTS)),
			'Positive control: a chain exactly at the cap still resolves.');

		$overCap = new E107P3RecordingFile();
		self::assertFalse($overCap->getRemoteContent($this->hopUrl(0, self::MAX_REDIRECTS + 1)),
			'One hop past the cap must be refused.');
		self::assertCount(self::MAX_REDIRECTS + 1, $overCap->uniqueSeen(),
			'The walk must stop at the cap rather than keep asking.');
	}

	/**
	 * A 404 or a 500 is not a transport error, so nothing below this ever set
	 * a reason and the caller logged an empty one (#6127).
	 */
	public function testAnErrorStatusOnTheFinalHopIsReported()
	{
		$this->requireFixtureServer();

		$ok = new E107P3RecordingFile();
		self::assertSame(self::FINAL_SENTINEL, $ok->getRemoteContent($this->hopUrl(0, 0)),
			'Positive control: the same address answers 200 with a body.');
		self::assertSame('', $ok->getErrorMessage(),
			'An answer a caller can use must report nothing.');

		$fl = new E107P3RecordingFile();
		$fl->getRemoteContent($this->hopUrl(0, 0, 'http', '&final=404'));

		self::assertStringContainsString('404', $fl->getErrorMessage(),
			'A non-2xx answer has to name its status.');
	}

	/**
	 * The other half of #6127: a 200 that carries nothing leaves the caller
	 * parsing an empty string with no idea why.
	 */
	public function testAnEmptyBodyIsReported()
	{
		$this->requireFixtureServer();

		$fl = new E107P3RecordingFile();

		self::assertSame('', $fl->getRemoteContent($this->hopUrl(0, 0, 'http', '&nobody=1')),
			'Positive control: the fixture has to answer 200 with nothing.');

		self::assertStringContainsString('Empty answer', $fl->getErrorMessage(),
			'A 200 with no body has to say so.');
	}

	/**
	 * getRemoteFile() is the download path (marketplace, theme and plugin
	 * installs) and shares initCurl(), so it shares the defect.
	 */
	public function testGetRemoteFileValidatesEveryRedirectHop()
	{
		$this->requireFixtureServer();

		// Positive control: the download still lands, and lands complete.
		$fl = $this->assertDownloadLands(2, 'A legitimate chain must still download.');

		self::assertSame($this->hopChain(2), $fl->uniqueSeen());
	}

	/**
	 * A refused hop must not leave the caller holding a file full of redirect
	 * bodies that it will then try to unzip.
	 */
	public function testGetRemoteFileRefusesAHopThePolicyRejects()
	{
		$this->requireFixtureServer();

		// Positive control: the same chain lands, and lands complete, when the
		// policy allows every hop.
		$this->assertDownloadLands(2, 'The chain must download when every hop is allowed.');

		$fl = new E107P3RecordingFile();
		$fl->allowHops = 2;

		self::assertFalse($fl->getRemoteFile($this->hopUrl(0, 2), basename($this->downloadPath), 'temp'));
		self::assertFileExists($this->downloadPath,
			'The download was opened before the walk began, so "refused" has to mean truncated rather than absent.');
		self::assertSame('', file_get_contents($this->downloadPath),
			'The bodies of the 3xx answers are not the download.');
	}

	/**
	 * An error page or an empty answer is not the file, so the installers that unzip it need a failure (#6538).
	 *
	 * @dataProvider unusableDownloads
	 * @param string $extra  fixture parameters that spoil the answer
	 * @param string $reason what the error message has to name
	 */
	public function testGetRemoteFileRefusesAnAnswerItCannotUse($extra, $reason)
	{
		$this->requireFixtureServer();

		$ok = $this->assertDownloadLands(0, 'Positive control: the same address downloads with a 200 and a body.');
		self::assertSame('', $ok->getErrorMessage(), 'A download that worked must report nothing.');

		$fl = new E107P3RecordingFile();

		self::assertFalse($fl->getRemoteFile($this->hopUrl(0, 0, 'http', $extra), basename($this->downloadPath), 'temp'),
			'An answer that is not the file has to fail the download.');
		self::assertStringContainsString($reason, $fl->getErrorMessage());
		self::assertFalse(is_file($this->downloadPath), 'What the server sent instead of the file must not be left on disk.');
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public function unusableDownloads()
	{
		return array(
			'status 404' => array('&final=404', 'HTTP 404'),
			'status 500' => array('&final=500', 'HTTP 500'),
			'empty 200'  => array('&nobody=1', 'Empty answer'),
		);
	}

	/**
	 * Downloads through a chain of $stop redirects and asserts the final body landed whole.
	 *
	 * @param int    $stop
	 * @param string $message
	 * @return E107P3RecordingFile the instance that downloaded, for what it saw
	 */
	private function assertDownloadLands($stop, $message)
	{
		$fl = new E107P3RecordingFile();

		self::assertTrue($fl->getRemoteFile($this->hopUrl(0, $stop), basename($this->downloadPath), 'temp'), $message);
		self::assertSame(self::FINAL_SENTINEL, file_get_contents($this->downloadPath), 'Only the body of the final hop belongs in the file.');

		return $fl;
	}

	/**
	 * initCurl() is public API and third-party plugins call it directly, so the
	 * refusal has to live in the option builder rather than only in e_file's
	 * own callers. It is also the only place the option array is ever applied.
	 */
	public function testInitCurlRefusesAnUnsafeAddress()
	{
		// Positive control: a public URL still yields a usable handle, so the
		// refusal below cannot be a blanket one.
		$cu = $this->fl->initCurl('http://' . self::PUBLIC_IP . '/');
		self::assertNotFalse($cu, 'A public HTTP URL must still yield a cURL handle.');

		self::assertFalse($this->fl->initCurl('http://127.0.0.1/'));
		self::assertStringContainsString('private/reserved IP', $this->fl->getErrorMessage());

		self::assertFalse($this->fl->initCurl('file:///etc/passwd'));
	}

	/**
	 * curl_setopt_array() applies the options in array order and stops at the
	 * first one libcurl refuses, returning false and ignoring the rest.
	 * CURLOPT_RESOLVE is ordered ahead of the proxy, the POST body and the
	 * custom headers, so a handle that half took the policy must not be handed
	 * out looking usable.
	 */
	public function testInitCurlFailsClosedWhenLibcurlRefusesAnOption()
	{
		$this->requireOptionValidatingLibcurl();

		// Positive control: without the refused option the same URL builds a handle.
		self::assertNotFalse($this->fl->initCurl('http://' . self::PUBLIC_IP . '/'));

		$fl = new E107P3RejectedOptionFile();

		self::assertFalse($fl->initCurl('http://' . self::PUBLIC_IP . '/'));
		self::assertStringContainsString('Could not apply the outbound request options', $fl->getErrorMessage());
	}

	/**
	 * The pin, observed rather than read out of an option array. p3-pin.test
	 * has no DNS record anywhere (RFC 6761 reserves .test), so the request can
	 * only arrive if CURLOPT_RESOLVE was accepted and honoured.
	 */
	public function testCurlConnectsToThePinnedAddress()
	{
		$this->requireFixtureServer();

		$fl = new E107P3PinnedFile();
		$fl->addresses = array('127.0.0.1');

		self::assertSame(self::FINAL_SENTINEL, $fl->getRemoteContent($this->pinnedUrl()));

		// Negative control: the same fetch with nothing to pin cannot even
		// resolve the name, which is what makes the assertion above evidence
		// that the pin did the work.
		$unpinned = new E107P3PinnedFile();
		$unpinned->addresses = array();
		$this->tester->expectOutboundRequest(self::UNPINNED_HOST);

		self::assertFalse($unpinned->getRemoteContent($this->pinnedUrl(self::UNPINNED_HOST)));

		$error = $unpinned->getErrorMessage();
		$unresolved = '/^Curl error: (' . CURLE_COULDNT_RESOLVE_HOST . ', |' . CURLE_OPERATION_TIMEDOUT . ', Resolving timed out)/';
		self::assertSame(1, preg_match($unresolved, $error),
			"The unpinned name must fail to resolve, either at once or by running out the timeout while resolving: $error");
	}

	/**
	 * libcurl discards a CURLOPT_RESOLVE entry it cannot parse, and ignores the
	 * option outright behind a proxy, in both cases without an error. The peer
	 * it actually reached is therefore read back and checked.
	 */
	public function testCurlRefusesAPeerTheAddressPolicyDidNotResolve()
	{
		$this->requireFixtureServer();

		// An address literal carries no CURLOPT_RESOLVE entry, so this is what
		// a silently discarded pin looks like from e107's side of libcurl.
		$fl = new E107P3PinnedFile();
		$fl->addresses = array('127.0.0.1');
		self::assertSame(self::FINAL_SENTINEL, $fl->getRemoteContent($this->hopUrl(0, 0)),
			'Positive control: the peer reached is one the policy resolved.');

		$decoyed = new E107P3PinnedFile();
		$decoyed->addresses = array(self::PUBLIC_IP);

		self::assertFalse($decoyed->getRemoteContent($this->hopUrl(0, 0)));
		self::assertStringContainsString('did not resolve', $decoyed->getErrorMessage());
	}

	/**
	 * The POST passthrough, and the method downgrade the walk owns now that
	 * CURLOPT_FOLLOWLOCATION is off.
	 */
	public function testCurlFollowCarriesAPostAndDowngradesItOnA302()
	{
		$this->requireFixtureServer();

		$fl = new E107P3RecordingFile();
		$echo = $fl->getRemoteContent($this->hopUrl(0, 0, 'http', '&echo=1'), array('post' => 'p3=posted'));
		self::assertStringContainsString('|method=POST', $echo, 'A POST has to reach the server as a POST.');
		self::assertStringContainsString('|body=p3=posted', $echo);

		$fl = new E107P3RecordingFile();
		$echo = $fl->getRemoteContent($this->hopUrl(0, 1, 'http', '&echo=1'), array('post' => 'p3=posted'));
		self::assertStringContainsString('|method=GET', $echo,
			'301, 302 and 303 fall back to GET, which is what CURLOPT_FOLLOWLOCATION did.');
		self::assertStringContainsString('|body=|', $echo, 'The body goes with the method.');

		$fl = new E107P3RecordingFile();
		$echo = $fl->getRemoteContent($this->hopUrl(0, 1, 'http', '&code=307&echo=1'), array('post' => 'p3=posted'));
		self::assertStringContainsString('|method=POST', $echo,
			'307 preserves the method, which is also what CURLOPT_FOLLOWLOCATION did.');
		self::assertStringContainsString('|body=p3=posted', $echo);
	}

	/**
	 * Owning the walk means owning the cross-hop rules libcurl used to apply.
	 * It has stripped a credential on a host change since 7.58.0, for
	 * CVE-2018-1000007.
	 */
	public function testCurlFollowDropsCredentialHeadersOnACrossOriginHop()
	{
		$this->requireFixtureServer();

		$headers = array('Authorization: Bearer p3-secret', 'X-P3-Mark: kept');

		// Positive control: same scheme, same host, same port, nothing dropped.
		$fl = new E107P3RecordingFile();
		$echo = $fl->getRemoteContent($this->hopUrl(0, 1, 'http', '&echo=1'), array('header' => $headers));
		self::assertStringContainsString('|authorization=Bearer p3-secret', $echo);
		self::assertStringContainsString('|mark=kept', $echo);

		$fl = new E107P3RecordingFile();
		$echo = $fl->getRemoteContent($this->hopUrl(0, 1, 'http', '&host=' . self::OTHER_HOST . $this->fixturePort() . '&echo=1'),
			array('header' => $headers));
		self::assertStringContainsString('|authorization=|', $echo,
			'A credential a caller supplied for one origin must not be replayed at another.');
		self::assertStringContainsString('|mark=kept', $echo,
			'Only the credential-bearing headers go.');
	}

	/**
	 * CURLOPT_FOLLOWLOCATION spent the caller's timeout on the whole transfer,
	 * redirects included. A hand-rolled walk that gives every hop the full
	 * timeout turns a slow chain into CURL_MAX_REDIRECTS + 1 times the wait.
	 */
	public function testTheRedirectWalkSpendsOneTimeBudgetOnTheWholeChain()
	{
		$this->requireFixtureServer();

		// Positive control: the same chain, with the budget to finish it.
		$roomy = new E107P3RecordingFile();
		self::assertSame(self::FINAL_SENTINEL,
			$roomy->getRemoteContent($this->hopUrl(0, 3, 'http', '&sleep=1'), array('timeout' => 30)));

		$fl = new E107P3RecordingFile();
		$started = microtime(true);
		$body = $fl->getRemoteContent($this->hopUrl(0, 3, 'http', '&sleep=1'), array('timeout' => 2));
		$elapsed = microtime(true) - $started;

		self::assertFalse($body, 'The walk must stop once the budget is spent.');
		self::assertStringContainsString('Ran out of time', $fl->getErrorMessage());
		self::assertLessThan(10, $elapsed, 'The budget is for the chain, not for each hop of it.');
	}

	/**
	 * The 'decode' option rewrites the URL, so it has to run before the policy:
	 * what is validated has to be what is fetched.
	 */
	public function testTheDecodeOptionRunsBeforeThePolicy()
	{
		$this->requireFixtureServer();

		$fl = new E107P3RecordingFile();
		$encoded = $this->fixtureUrl() . '%3Fhop%3D0%26stop%3D0';

		self::assertSame(self::FINAL_SENTINEL, $fl->getRemoteContent($encoded, array('decode' => true)),
			'Positive control: the decoded URL is the one that gets fetched.');
		self::assertSame(array($this->hopUrl(0, 0)), $fl->uniqueSeen(),
			'The policy has to be shown the URL that is fetched, not the one before decode rewrote it.');
	}

	/**
	 * End to end against the harness's own self signed vhost. This is also the
	 * backwards compatibility cost of the change, measured: a host whose
	 * certificate does not verify is now unreachable.
	 */
	public function testCurlRefusesAnUnverifiableTlsPeer()
	{
		$this->requireTlsFixture();

		$fl = new E107P3RecordingFile();

		// Positive control over plain HTTP: the same fixture, same policy.
		self::assertSame(self::FINAL_SENTINEL, $fl->getRemoteContent($this->hopUrl(0, 0)));

		$fl = new E107P3RecordingFile();
		self::assertFalse($fl->getRemoteContent($this->hopUrl(0, 0, 'https')),
			'A self signed certificate must not be accepted.');
		self::assertStringContainsString('Curl error: ' . CURLE_SSL_CACERT, $fl->getErrorMessage());
	}

	/**
	 * The other half of that cost, and the half with no proof otherwise:
	 * turning CURLOPT_SSL_VERIFYPEER on is worthless if it turns every HTTPS
	 * fetch off. CURLE_SSL_CACERT is also exactly what a missing CA bundle
	 * answers with, so the refusal above cannot tell the two apart on its own.
	 */
	public function testCurlAcceptsATlsPeerItCanVerify()
	{
		$this->requireTlsFixture();

		self::assertFileExists(self::CA_BUNDLE, 'The harness generates this at build time.');

		$body = "\$fl = new E107P3RecordingFile(); ";
		$body .= "\$r = \$fl->getRemoteContent('" . addslashes($this->hopUrl(0, 0, 'https')) . "'); ";
		$body .= $this->reportResult();

		$out = $this->runPhp($body, '-d curl.cainfo=' . self::CA_BUNDLE);

		self::assertSame(self::FINAL_SENTINEL, $this->resultOf($out),
			"A certificate that does verify, and a host the certificate is for, must still be fetchable.\n" . $out);
	}

	/**
	 * The stream fallback taken when cURL is absent had verify_peer and
	 * verify_peer_name explicitly false, which is worse than the default.
	 * curl_init() is disabled in a subprocess so the fallback is genuinely the
	 * code under test rather than something asserted about by inspection.
	 */
	public function testStreamFallbackVerifiesTheTlsPeer()
	{
		$this->requireTlsFixture();

		// Positive control: the fallback is reached and does fetch.
		self::assertSame(self::FINAL_SENTINEL, $this->fetchWithoutCurl($this->hopUrl(0, 0)));

		self::assertSame('false', $this->fetchWithoutCurl($this->hopUrl(0, 0, 'https')),
			'The stream fallback must refuse a certificate it cannot verify.');

		self::assertSame(self::FINAL_SENTINEL,
			$this->fetchWithoutCurl($this->hopUrl(0, 0, 'https'), '-d openssl.cafile=' . self::CA_BUNDLE),
			'... and must still fetch one it can.');
	}

	/**
	 * The same walk on the transport that has no libcurl behind it. Without
	 * this the policy is one hop deep wherever ext/curl is absent, which is
	 * ordinary shared hosting with curl_init in disable_functions.
	 */
	public function testStreamFallbackValidatesEveryRedirectHop()
	{
		$this->requireFixtureServer();

		$body = "\$fl = new E107P3RecordingFile(); ";
		$body .= "\$r = \$fl->getRemoteContent('" . addslashes($this->hopUrl(0, 2)) . "'); ";
		$body .= $this->reportResult();

		$out = $this->withoutCurl($body);

		self::assertSame(self::FINAL_SENTINEL, $this->resultOf($out),
			"Following the chain by hand must still deliver the final body.\n" . $out);
		self::assertSame($this->hopChain(2), $this->seenBy($out),
			"Every URL in the chain has to be put to the policy, not just the first.\n" . $out);
	}

	/**
	 * A hop the policy refuses stops the fetch here too.
	 */
	public function testStreamFallbackRefusesAHopThePolicyRejects()
	{
		$this->requireFixtureServer();

		$body = "\$fl = new E107P3RecordingFile(); \$fl->allowHops = 2; ";
		$body .= "\$r = \$fl->getRemoteContent('" . addslashes($this->hopUrl(0, 2)) . "'); ";
		$body .= $this->reportResult();

		$out = $this->withoutCurl($body);

		self::assertSame('false', $this->resultOf($out), "A refused hop must abort the fetch.\n" . $out);
		self::assertSame($this->hopChain(2), $this->seenBy($out), $out);
	}

	/**
	 * And the cap applies here too: PHP's http wrapper follows twenty by
	 * default.
	 */
	public function testStreamFallbackCapsTheRedirectChain()
	{
		$this->requireFixtureServer();

		$body = "\$fl = new E107P3RecordingFile(); ";
		$body .= "\$r = \$fl->getRemoteContent('" . addslashes($this->hopUrl(0, self::MAX_REDIRECTS + 1)) . "'); ";
		$body .= $this->reportResult();

		$out = $this->withoutCurl($body);

		self::assertSame('false', $this->resultOf($out), "One hop past the cap must be refused.\n" . $out);
		self::assertCount(self::MAX_REDIRECTS + 1, $this->seenBy($out),
			"The walk must stop at the cap rather than keep asking.\n" . $out);
	}

	/**
	 * CURLOPT_RESOLVE has no stream equivalent, so the validated address goes
	 * into the URL and the name goes into the Host header and the certificate
	 * check. p3-pin.test resolves nowhere, so arriving proves it happened.
	 */
	public function testStreamFallbackConnectsToThePinnedAddress()
	{
		$this->requireFixtureServer();

		$body = "\$fl = new E107P3PinnedFile(); \$fl->addresses = array('127.0.0.1'); ";
		$body .= "\$r = \$fl->getRemoteContent('" . addslashes($this->pinnedUrl()) . "'); ";
		$body .= $this->reportResult();

		self::assertSame(self::FINAL_SENTINEL, $this->resultOf($this->withoutCurl($body)));

		$body = "\$fl = new E107P3PinnedFile(); \$fl->addresses = array(); ";
		$body .= "\$r = \$fl->getRemoteContent('" . addslashes($this->pinnedUrl()) . "'); ";
		$body .= $this->reportResult();
		$this->tester->expectOutboundRequest(self::PINNED_HOST);

		self::assertSame('false', $this->resultOf($this->withoutCurl($body)),
			'Negative control: with nothing to pin the name cannot be resolved at all.');
	}

	/**
	 * The stream layer walked the whole getaddrinfo list before the pin, and
	 * ext/curl still walks it through CURLOPT_RESOLVE, so a name whose first
	 * address refuses the connection has to answer over the streams too.
	 * fe80::1 is dead wherever the suite runs: a link-local address carries no
	 * scope here, so nothing can connect to it.
	 */
	public function testStreamFallbackTriesEveryResolvedAddress()
	{
		$this->requireFixtureServer();

		$body = "\$fl = new E107P3PinnedFile(); \$fl->addresses = array('fe80::1', '127.0.0.1'); ";
		$body .= "\$r = \$fl->getRemoteContent('" . addslashes($this->pinnedUrl()) . "'); ";
		$body .= $this->reportResult();

		self::assertSame(self::FINAL_SENTINEL, $this->resultOf($this->withoutCurl($body)),
			'The first address the policy resolved must not be the whole answer.');

		$body = "\$fl = new E107P3PinnedFile(); \$fl->addresses = array('fe80::1'); ";
		$body .= "\$r = \$fl->getRemoteContent('" . addslashes($this->pinnedUrl()) . "'); ";
		$body .= $this->reportResult();

		self::assertSame('false', $this->resultOf($this->withoutCurl($body)),
			'Negative control: nothing can be reached at fe80::1, so the walk cannot be passing for another reason.');
	}

	/**
	 * The raw socket is what is left when neither ext/curl nor allow_url_fopen
	 * is there, and it took the same one address.
	 */
	public function testSocketFallbackTriesEveryResolvedAddress()
	{
		$this->requireFixtureServer();

		$body = "\$fl = new E107P3PinnedFile(); \$fl->addresses = array('fe80::1', '127.0.0.1'); ";
		$body .= "\$r = \$fl->getRemoteContent('" . addslashes($this->pinnedUrl()) . "'); ";
		$body .= $this->reportResult();

		self::assertSame(self::FINAL_SENTINEL, $this->resultOf($this->withoutCurl($body, '-d allow_url_fopen=0')),
			'The socket hop has to walk the addresses the policy resolved as well.');

		$body = "\$fl = new E107P3PinnedFile(); \$fl->addresses = array('fe80::1'); ";
		$body .= "\$r = \$fl->getRemoteContent('" . addslashes($this->pinnedUrl()) . "'); ";
		$body .= $this->reportResult();

		self::assertSame('false', $this->resultOf($this->withoutCurl($body, '-d allow_url_fopen=0')),
			'Negative control: nothing can be reached at fe80::1 over a socket either.');
	}

	/**
	 * A host that is already an address literal carries its own brackets, so
	 * the socket hop has to leave it alone rather than quote it a second time.
	 */
	public function testSocketFallbackLeavesAnAddressLiteralAlone()
	{
		$this->requireFixtureServer();

		if (!$this->fixtureAnswers('[::1]' . $this->fixturePort(), 'http'))
		{
			self::markTestSkipped('Nothing answers the fixture over IPv6 here, so a bracketed literal cannot be driven.');
		}

		$url = 'http://[::1]' . $this->fixturePort() . '/' . self::HOP_FIXTURE . '?hop=0&stop=0';

		$body = "\$fl = new E107P3PinnedFile(); \$fl->addresses = array('::1'); ";
		$body .= "\$r = \$fl->getRemoteContent('" . addslashes($url) . "'); ";
		$body .= $this->reportResult();

		self::assertSame(self::FINAL_SENTINEL, $this->resultOf($this->withoutCurl($body, '-d allow_url_fopen=0')),
			'A literal reached the socket as [[::1]] rather than [::1].');
	}

	/**
	 * The probe must not follow a Location: nothing would revalidate the target
	 * it lands on, and the option that stops it has to travel with this one
	 * request rather than sit in the default stream context.
	 */
	public function testIsValidUrlDoesNotFollowRedirects()
	{
		$this->requireFixtureServer();

		$fl = new E107P3RecordingFile();

		// Positive control: a URL that answers 200 is still reported valid.
		self::assertTrue((bool) $fl->isValidURL($this->hopUrl(0, 0, 'http', '&log=1')));
		self::assertSame(1, $this->fixtureHits());

		$this->resetFixtureHits();
		self::assertTrue((bool) $fl->isValidURL($this->hopUrl(0, 2, 'http', '&log=1')),
			'A 302 already counted as reachable, so the answer is unchanged.');
		self::assertSame(1, $this->fixtureHits(),
			'Only the URL the policy was shown may be requested.');

		// The default stream context has to be put back: leaving follow_location
		// off would quietly change every unrelated stream read on the request.
		$this->resetFixtureHits();
		@file_get_contents($this->hopUrl(0, 2, 'http', '&log=1'));
		self::assertSame(3, $this->fixtureHits(),
			'isValidURL() must leave the default stream context as it found it.');
	}

	/**
	 * The probe put the URL to the policy and then handed it as typed to
	 * fopen(), so the lookup that connected was a second lookup. p3-pin.test
	 * has no DNS record anywhere (RFC 6761), so an answer can only come back
	 * if the request was rewritten to an address the policy resolved.
	 */
	public function testIsValidUrlConnectsToThePinnedAddress()
	{
		$this->requireFixtureServer();

		$fl = new E107P3PinnedFile();
		$fl->addresses = array('127.0.0.1');

		$timeout = ini_get('default_socket_timeout');

		self::assertTrue($fl->isValidURL($this->pinnedUrl() . '&loghost=1'));
		self::assertSame(self::PINNED_HOST . $this->fixturePort(), $this->fixtureLog(),
			'The name has to arrive in the Host header, or the rewrite has changed which site answers.');
		self::assertSame($timeout, ini_get('default_socket_timeout'),
			'The probe must not leave its own socket timeout behind for the rest of the request.');

		$unpinned = new E107P3PinnedFile();
		$unpinned->addresses = array();
		$this->tester->expectOutboundRequest(self::UNPINNED_HOST);

		self::assertFalse($unpinned->isValidURL($this->pinnedUrl(self::UNPINNED_HOST)),
			'Negative control: with nothing to pin the name cannot be resolved at all.');

		self::assertFalse($this->fl->isValidURL('http://127.0.0.1' . $this->fixturePort() . '/'),
			'The address policy still governs the probe.');
	}

	/**
	 * The probe reports on the URL, not on one address of it, so it has to try
	 * the rest of the set before answering unreachable.
	 */
	public function testIsValidUrlTriesEveryResolvedAddress()
	{
		$this->requireFixtureServer();

		$fl = new E107P3PinnedFile();
		$fl->addresses = array('fe80::1', '127.0.0.1');

		self::assertTrue($fl->isValidURL($this->pinnedUrl()),
			'A dead first address must not be reported as an unreachable URL.');

		$dead = new E107P3PinnedFile();
		$dead->addresses = array('fe80::1');

		self::assertFalse($dead->isValidURL($this->pinnedUrl()),
			'Negative control: nothing can be reached at fe80::1, so the walk cannot be passing for another reason.');
	}


	/**
	 * @return int requests the fixture has answered since the last reset
	 */
	private function fixtureHits()
	{
		clearstatcache(true, $this->hitPath);

		return is_file($this->hitPath) ? (int) filesize($this->hitPath) : 0;
	}

	/**
	 * The `ssl` options are new here and the return value cannot show them, so
	 * this drives an https probe with and without the certificate's issuer.
	 */
	public function testIsValidUrlProbesOverTls()
	{
		$this->requireTlsFixture();

		$body = "\$fl = new E107P3PinnedFile(); \$fl->addresses = array('127.0.0.1'); ";
		$body .= "\$r = \$fl->isValidURL('" . addslashes($this->hopUrl(0, 0, 'https')) . "'); ";
		$body .= $this->reportResult();

		$reachable = \Test\Poll::until(function () use ($body)
		{
			return $this->resultOf($this->runPhp($body, '-d openssl.cafile=' . self::CA_BUNDLE)) === 'true';
		}, 10);

		self::assertTrue($reachable, 'A peer the probe can verify has to be reported reachable.');

		self::assertSame('false', $this->resultOf($this->runPhp($body)),
			'... and one it cannot verify must not be.');
	}


	/**
	 * @return string everything the fixture has appended since the last reset
	 */
	private function fixtureLog()
	{
		clearstatcache(true, $this->hitPath);

		return is_file($this->hitPath) ? (string) file_get_contents($this->hitPath) : '';
	}

	private function resetFixtureHits()
	{
		@unlink($this->hitPath);
	}

	/**
	 * @return string a URL on a name that resolves nowhere
	 */
	private function pinnedUrl($host = self::PINNED_HOST)
	{
		return 'http://' . $host . $this->fixturePort() . '/' . self::HOP_FIXTURE . '?hop=0&stop=0';
	}

	/**
	 * @return string PHP that reports $r and, when there is one, $fl's record
	 */
	private function reportResult()
	{
		$php = "echo \"\\nP3RESULT:\" . (is_string(\$r) ? \$r : var_export(\$r, true)) . ':END'; ";
		$php .= "if(isset(\$fl) && method_exists(\$fl, 'uniqueSeen')) ";
		$php .= "{ echo \"\\nP3SEEN:\" . implode(' ', \$fl->uniqueSeen()) . ':END'; } ";

		return $php;
	}

	/**
	 * @param string $url
	 * @param string $ini extra `php -d` arguments
	 * @return string what getRemoteContent() returned, var_export'd when it is
	 *                not a string
	 */
	private function fetchWithoutCurl($url, $ini = '')
	{
		$body = "define('e_REMOTE_FILE_ALLOW_PRIVATE', true); ";
		$body .= "\$r = e107::getFile()->getRemoteContent('" . addslashes($url) . "'); ";
		$body .= $this->reportResult();

		return $this->resultOf($this->withoutCurl($body, $ini));
	}

	/**
	 * @param string $body PHP to run once class2.php and the probes are loaded
	 * @param string $ini  extra `php -d` arguments
	 * @return string everything the subprocess wrote
	 */
	private function withoutCurl($body, $ini = '')
	{
		$out = $this->runPhp($body, '-d disable_functions=curl_init ' . $ini);

		self::assertStringContainsString('P3CURL:false:END', $out,
			"The subprocess still had cURL, so the stream fallback was never the code under test.\n" . $out);

		return $out;
	}

	/**
	 * @param string $body
	 * @param string $ini
	 * @return string
	 */
	private function runPhp($body, $ini = '')
	{
		$php  = "require_once('" . addslashes(codecept_data_dir('e_fileOutboundRequestProbes.php')) . "'); ";
		$php .= "echo \"\\nP3CURL:\" . var_export(function_exists('curl_init'), true) . ':END'; ";
		$php .= $body;
		$php .= "while(ob_get_level() > 0) { @ob_end_flush(); } ";

		list($output) = $this->runInBootedCli($php, $ini);

		return implode("\n", $output);
	}

	/**
	 * @param string $out
	 * @return string
	 */
	private function resultOf($out)
	{
		if(!preg_match('/P3RESULT:(.*?):END/s', $out, $match))
		{
			self::fail("The subprocess reported no result at all.\n" . $out);
		}

		return $match[1];
	}

	/**
	 * @param string $out
	 * @return string[] every URL the subprocess put to the policy
	 */
	private function seenBy($out)
	{
		if(!preg_match('/P3SEEN:(.*?):END/s', $out, $match))
		{
			self::fail("The subprocess reported no policy record at all.\n" . $out);
		}

		return ($match[1] === '') ? array() : explode(' ', $match[1]);
	}
}
