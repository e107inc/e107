<?php
	/**
	 * e107 website system
	 *
	 * Copyright (C) 2008-2018 e107 Inc (e107.org)
	 * Released under the terms and conditions of the
	 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
	 *
	 */


	class e_sessionTest extends \Codeception\Test\Unit
	{
		use \Test\BootedCli;

		/** @var e_session  */
		private $sess;

		protected function _before()
		{
			try
			{
				$this->sess = $this->make('e_session');
			}
			catch (Exception $e)
			{
				$this->assertTrue(false, "Couldn't load e_session object");
			}

		}

		/**
		 * GHSA-72q5-94gw-prww. Nearly every site has never written this
		 * preference, so what it reads as when unset is what nearly every site
		 * runs. It resolves through a named constant rather than a literal so the
		 * recommendation can move in a later release without an operator acting.
		 */
		public function testTokenCheckModeDefaultsToTheRecommendation()
		{
			$this::assertNull(e107::getConfig()->get('csrf_enforce'));
			$this::assertSame(e_session::CSRF_CHECK_RECOMMENDED, e_session::tokenCheckMode());
		}

		/**
		 * The recommended mode has to accept a token, because an upgrade cannot
		 * ask the operator's browser what it supports and a Fetch Metadata-only
		 * mode refuses every POST from a browser too old to send the header. If
		 * this ever fails, the default is locking those visitors out of the site.
		 */
		public function testTheRecommendedModeLocksNobodyOut()
		{
			$this::assertTrue(e_session::modeUsesToken(e_session::CSRF_CHECK_RECOMMENDED));
		}

		/**
		 * Run a closure against a given request environment.
		 *
		 * tokenCheckMode() reads $_SERVER, because whether a browser can send
		 * Sec-Fetch-Site at all is a property of the connection rather than of the
		 * preference. The CLI runner's own $_SERVER is neither HTTPS nor loopback.
		 *
		 * @param array    $server
		 * @param callable $fn
		 * @return void
		 */
		private function withRequest(array $server, $fn)
		{
			$previous = $_SERVER;
			$_SERVER = $server;

			try
			{
				$fn();
			}
			finally
			{
				$_SERVER = $previous;
			}
		}

		/**
		 * A mode that reads only the browser is unsatisfiable where the browser
		 * will never be asked.
		 *
		 * Sec-Fetch-Site is appended only to a potentially trustworthy origin, so
		 * on a site served over plain HTTP no browser ever sends it. A mode that
		 * asks for nothing else would refuse every write for good, and because
		 * such a mode publishes no token there would be nothing to fall back on.
		 * Verified against a real Chrome, which sends no Sec-Fetch-* header at all
		 * over plain HTTP to a named host.
		 *
		 * The recommendation on this branch still reads a token, so nothing here
		 * changes what an ordinary site does. It matters for an operator who chose
		 * mode 4 or 5 outright, who must not be able to lock themselves out.
		 */
		public function testABrowserOnlyModeSoftensWhereTheBrowserCannotAnswer()
		{
			$config = e107::getConfig();
			$insecure = array('HTTP_HOST' => 'example.org');

			foreach(array(e_session::CSRF_CHECK_SAME_SITE, e_session::CSRF_CHECK_SAME_ORIGIN) as $mode)
			{
				$config->set('csrf_enforce', $mode);

				$this->withRequest($insecure, function() use ($mode) {
					$this::assertSame(e_session::CSRF_CHECK_TOKEN_OR_SAME_SITE, e_session::tokenCheckMode(),
						'mode ' . $mode . ' must soften where Sec-Fetch-Site can never arrive');

					// The point of softening to the hybrid rather than to nothing:
					// a token is now both asked for and published, so the injector
					// hands one to the very documents that will be asked for it.
					$this::assertTrue(e_session::modeUsesToken(), 'the softened mode has to publish a token');
				});

				// Nothing is softened where the header can actually arrive.
				$this->withRequest(array('HTTPS' => 'on'), function() use ($mode) {
					$this::assertSame($mode, e_session::tokenCheckMode(),
						'mode ' . $mode . ' must be left alone on a trustworthy origin');
				});
			}

			// A mode that already reads a token is satisfiable anywhere, and Off
			// asks for nothing, so neither is rewritten.
			foreach(array(
				e_session::TOKEN_CHECK_OFF,
				e_session::TOKEN_CHECK_LOG,
				e_session::TOKEN_CHECK_ENFORCE,
				e_session::CSRF_CHECK_TOKEN_OR_SAME_SITE,
			) as $mode)
			{
				$config->set('csrf_enforce', $mode);

				$this->withRequest($insecure, function() use ($mode) {
					$this::assertSame($mode, e_session::tokenCheckMode(),
						'mode ' . $mode . ' has nothing to soften');
				});
			}

			$config->remove('csrf_enforce');
		}

		/**
		 * What counts as an origin a browser would send Fetch Metadata to.
		 *
		 * Deliberately reads the request and nothing else. A preference saying the
		 * site is HTTPS describes how it is meant to be reached, not how this
		 * request arrived, and believing it about a request that truly came over
		 * HTTP would preserve the lockout this exists to prevent.
		 */
		public function testFetchMetadataReachesUsReadsTheRequestAlone()
		{
			$reaches = function(array $server) {
				return e_session::fetchMetadataReachesUs($server);
			};

			// Plain HTTP to a named host is the case that started all this.
			$this::assertFalse($reaches(array('HTTP_HOST' => 'example.org')));
			$this::assertFalse($reaches(array()));
			$this::assertFalse($reaches(array('HTTPS' => 'off', 'HTTP_HOST' => 'example.org')));

			// Straightforwardly secure.
			$this::assertTrue($reaches(array('HTTPS' => 'on')));
			$this::assertTrue($reaches(array('HTTPS' => '1')));
			$this::assertTrue($reaches(array('SERVER_PORT' => 443)));
			$this::assertTrue($reaches(array('SERVER_PORT' => '443')));

			// Secure Contexts counts loopback as potentially trustworthy, so a
			// site developed at http://localhost does receive the header.
			foreach(array('localhost', 'localhost:8080', '127.0.0.1', '127.0.0.1:8080', '127.1.2.3', '[::1]', '[::1]:8080', '::1') as $host)
			{
				$this::assertTrue($reaches(array('HTTP_HOST' => $host)), $host . ' is loopback');
			}

			foreach(array('notlocalhost', 'localhost.example.org', '128.0.0.1', 'example.org:80') as $host)
			{
				$this::assertFalse($reaches(array('HTTP_HOST' => $host)), $host . ' is not loopback');
			}

			// A TLS terminating proxy. The first entry is the client's own.
			$this::assertTrue($reaches(array('HTTP_HOST' => 'example.org', 'HTTP_X_FORWARDED_PROTO' => 'https')));
			$this::assertTrue($reaches(array('HTTP_HOST' => 'example.org', 'HTTP_X_FORWARDED_PROTO' => 'HTTPS')));
			$this::assertTrue($reaches(array('HTTP_HOST' => 'example.org', 'HTTP_X_FORWARDED_PROTO' => 'https, http')));
			$this::assertFalse($reaches(array('HTTP_HOST' => 'example.org', 'HTTP_X_FORWARDED_PROTO' => 'http, https')));
			$this::assertTrue($reaches(array('HTTP_HOST' => 'example.org', 'HTTP_X_FORWARDED_SSL' => 'on')));
			$this::assertTrue($reaches(array('HTTP_HOST' => 'example.org', 'HTTP_FRONT_END_HTTPS' => 'on')));

			// The rescue: a proxy that forwards none of the above still gives
			// itself away, because the browser sending Fetch Metadata is proof
			// that the browser considered this origin trustworthy.
			$this::assertTrue($reaches(array('HTTP_HOST' => 'example.org', 'HTTP_SEC_FETCH_SITE' => 'same-origin')));
			$this::assertTrue($reaches(array('HTTP_HOST' => 'example.org', 'HTTP_SEC_FETCH_SITE' => 'cross-site')));
			$this::assertTrue($reaches(array('HTTP_HOST' => 'example.org', 'HTTP_SEC_FETCH_DEST' => 'document')));
			$this::assertTrue($reaches(array('HTTP_HOST' => 'example.org', 'HTTP_SEC_FETCH_MODE' => 'navigate')));

			// A header that merely looks similar is not the rescue.
			$this::assertFalse($reaches(array('HTTP_HOST' => 'example.org', 'HTTP_SEC_WEBSOCKET_KEY' => 'x')));
		}

		/**
		 * A value out of range is a typo, a bad migration, or a preference written
		 * by a newer release than this one. None is a reason to guess, and the
		 * nearest number could be Off.
		 */
		public function testAnUnusableStoredValueFallsBackToTheRecommendation()
		{
			$config = e107::getConfig();

			foreach(array(99, -1, 6, 'banana', '', null) as $stored)
			{
				$config->set('csrf_enforce', $stored);

				$this::assertSame(e_session::CSRF_CHECK_RECOMMENDED, e_session::tokenCheckMode(),
					'stored value ' . var_export($stored, true) . ' should fall back');
			}

			// A numeric string is what a form post delivers, so it has to resolve.
			$config->set('csrf_enforce', '1');
			$this::assertSame(e_session::TOKEN_CHECK_LOG, e_session::tokenCheckMode());

			$config->remove('csrf_enforce');
		}

		/**
		 * Which proof each mode asks for. The numbers are a menu rather than a
		 * ladder, so this is stated outright rather than inferred by comparison.
		 */
		public function testEachModeAsksForTheProofItNames()
		{
			$token = array(
				e_session::TOKEN_CHECK_LOG,
				e_session::TOKEN_CHECK_ENFORCE,
				e_session::CSRF_CHECK_TOKEN_OR_SAME_SITE,
			);

			$fetch = array(
				e_session::CSRF_CHECK_TOKEN_OR_SAME_SITE,
				e_session::CSRF_CHECK_SAME_SITE,
				e_session::CSRF_CHECK_SAME_ORIGIN,
			);

			foreach(range(0, 5) as $mode)
			{
				$this::assertSame(in_array($mode, $token, true), e_session::modeUsesToken($mode),
					'mode ' . $mode . ' token expectation');
				$this::assertSame(in_array($mode, $fetch, true), e_session::modeUsesFetchMetadata($mode),
					'mode ' . $mode . ' Fetch Metadata expectation');
			}

			$this::assertFalse(e_session::modeUsesToken(e_session::TOKEN_CHECK_OFF));
			$this::assertFalse(e_session::modeUsesFetchMetadata(e_session::TOKEN_CHECK_OFF));
		}

		/**
		 * Sec-Fetch-Site is the whole of the browser-side proof, so what counts as
		 * vouching is worth pinning down value by value.
		 *
		 * 'same-site' covers a sibling host under the same registrable domain,
		 * which a language-per-subdomain site needs, but taken at face value it
		 * would also vouch for a user-content host or one that has been taken
		 * over. It is honoured only for a host this site is configured to serve.
		 */
		public function testOnlyTheBrowserSayingThisSiteCounts()
		{
			$server = $_SERVER;

			$_SERVER['HTTP_HOST'] = 'example.org';

			$vouches = function($site, $mode, $origin = null, $referer = null)
			{
				unset($_SERVER['HTTP_SEC_FETCH_SITE'], $_SERVER['HTTP_ORIGIN'], $_SERVER['HTTP_REFERER']);

				if($referer !== null)
				{
					$_SERVER['HTTP_REFERER'] = $referer;
				}

				if($site !== null)
				{
					$_SERVER['HTTP_SEC_FETCH_SITE'] = $site;
				}

				if($origin !== null)
				{
					$_SERVER['HTTP_ORIGIN'] = $origin;
				}

				$method = new \e107\Reflection\ReflectionMethod('e_core_session', 'fetchMetadataVouches');

				return $method->invoke(null, $mode);
			};

			// A browser that says nothing is not a browser that vouches.
			$this::assertFalse($vouches(null, e_session::CSRF_CHECK_SAME_SITE));
			$this::assertFalse($vouches('', e_session::CSRF_CHECK_SAME_SITE));

			foreach(array('cross-site', 'none', 'nonsense') as $site)
			{
				$this::assertFalse($vouches($site, e_session::CSRF_CHECK_SAME_SITE), $site . ' must not vouch');
				$this::assertFalse($vouches($site, e_session::CSRF_CHECK_SAME_ORIGIN), $site . ' must not vouch');
			}

			// Our own origin vouches in every mode that reads the header, and the
			// comparison is case and whitespace insensitive.
			$this::assertTrue($vouches('same-origin', e_session::CSRF_CHECK_SAME_SITE));
			$this::assertTrue($vouches('same-origin', e_session::CSRF_CHECK_SAME_ORIGIN));
			$this::assertTrue($vouches(' Same-Origin ', e_session::CSRF_CHECK_SAME_ORIGIN));

			// A sibling host is the difference between the two Fetch Metadata modes.
			$this::assertTrue($vouches('same-site', e_session::CSRF_CHECK_SAME_SITE, 'http://example.org'));
			$this::assertFalse($vouches('same-site', e_session::CSRF_CHECK_SAME_ORIGIN, 'http://example.org'));

			// A sibling we do not serve is exactly the case the Origin check exists
			// for: the browser is telling the truth, and the truth is not enough.
			$this::assertFalse($vouches('same-site', e_session::CSRF_CHECK_SAME_SITE, 'https://uploads.example.org'));
			$this::assertFalse($vouches('same-site', e_session::CSRF_CHECK_SAME_SITE, 'null'));

			// A navigation carries no Origin, so it is placed by its Referer, and one that sends neither is not placed.
			$this::assertFalse($vouches('same-site', e_session::CSRF_CHECK_SAME_SITE), 'neither Origin nor Referer');
			$this::assertFalse($vouches('same-site', e_session::CSRF_CHECK_SAME_SITE, null, 'https://uploads.example.org/page'));
			$this::assertTrue($vouches('same-site', e_session::CSRF_CHECK_SAME_SITE, null, 'http://example.org/news.php'));
			$this::assertFalse($vouches('same-site', e_session::CSRF_CHECK_SAME_SITE, 'https://uploads.example.org', 'http://example.org/'), 'Origin is asked before Referer');

			// The site language is served from the bare domain and from www, beside the language subdomains.
			$config = e107::getConfig();
			$subdomained = $config->get('multilanguage_subdomain');
			$config->set('multilanguage_subdomain', 'example.org');
			$_SERVER['HTTP_HOST'] = 'fr.example.org';

			try
			{
				$this::assertTrue($vouches('same-site', e_session::CSRF_CHECK_SAME_SITE, null, 'https://www.example.org/'));
				$this::assertTrue($vouches('same-site', e_session::CSRF_CHECK_SAME_SITE, null, 'https://example.org/'));
			}
			finally
			{
				$config->set('multilanguage_subdomain', $subdomained);
			}

			$_SERVER = $server;
		}

		/**
		 * The token fallback serves browsers that cannot answer. One that answers,
		 * and names another site, is not one of them.
		 */
		public function testFetchMetadataDisavowsOnlyWhenTheBrowserActuallySaidSo()
		{
			$server = $_SERVER;
			$_SERVER['HTTP_HOST'] = 'example.org';

			$disavows = function($site, $mode, $origin = null)
			{
				unset($_SERVER['HTTP_SEC_FETCH_SITE'], $_SERVER['HTTP_ORIGIN']);

				if($site !== null)
				{
					$_SERVER['HTTP_SEC_FETCH_SITE'] = $site;
				}

				if($origin !== null)
				{
					$_SERVER['HTTP_ORIGIN'] = $origin;
				}

				$method = new \e107\Reflection\ReflectionMethod('e_core_session', 'fetchMetadataDisavows');

				return $method->invoke(null, $mode);
			};

			$mode = e_session::CSRF_CHECK_TOKEN_OR_SAME_SITE;

			// Silence, in either shape. The token fallback is for exactly this.
			$this::assertFalse($disavows(null, $mode));
			$this::assertFalse($disavows('', $mode));

			// 'none' is a user typing an address or opening a bookmark, which is
			// the opposite of forgery.
			$this::assertFalse($disavows('none', $mode));
			$this::assertFalse($disavows(' None ', $mode));

			// The browser naming another site is the case this exists for.
			$this::assertTrue($disavows('cross-site', $mode));
			$this::assertTrue($disavows('nonsense', $mode));

			// Anything the mode would have vouched for is not a denial.
			$this::assertFalse($disavows('same-origin', $mode));
			$this::assertFalse($disavows('same-site', $mode, 'http://example.org'));

			// A sibling host this site does not serve is a denial, which is what
			// keeps a token from rescuing a cookie-tossing neighbour.
			$this::assertTrue($disavows('same-site', $mode, 'https://uploads.example.org'));

			// A mode that reads nothing but a token was chosen deliberately and
			// is left alone, header or no header.
			$this::assertFalse($disavows('cross-site', e_session::TOKEN_CHECK_ENFORCE));
			$this::assertFalse($disavows('cross-site', e_session::TOKEN_CHECK_OFF));

			$_SERVER = $server;
		}

		/**
		 * Off lets a request without a token through and refuses one whose token is wrong.
		 */
		public function testOffRefusesOnlyAWrongToken()
		{
			$mode = e_session::TOKEN_CHECK_OFF;
			$crossSite = array('cross-site', 'navigate', 'document', '?1');

			$this::assertTrue($this->attest($mode, 'POST', null, $crossSite), 'a POST with no token');
			$this::assertTrue($this->attest($mode, 'POST', '', $crossSite), 'a POST with an empty token');
			$this::assertTrue($this->attest($mode, 'POST', '', $crossSite, array('GET' => array('e-token' => e107::getSession()->getFormToken()))),
				'an empty body token beside a valid one in the query, as a Media Manager upload sends');
			$this::assertTrue($this->attest($mode, 'GET', e107::getSession()->getFormToken(), $crossSite), 'a valid token on a GET');
			$this::assertTrue($this->attest($mode, 'POST', e107::getSession()->getFormToken(), $crossSite), 'a valid token on a POST');

			$this::assertFalse($this->attest($mode, 'GET', 'not-the-token', $crossSite), 'a GET from another site');
			$this::assertFalse($this->attest($mode, 'POST', 'not-the-token', $crossSite), 'a POST from another site');
			$this::assertFalse($this->attest($mode, 'GET', 'not-the-token', array()), 'a GET with no Fetch Metadata');
			$this::assertFalse($this->attest($mode, 'POST', 'not-the-token', array()), 'a POST with no Fetch Metadata');
			$this::assertFalse($this->attest($mode, 'POST', '', $crossSite, array('SERVER' => array('HTTP_X_E_TOKEN' => 'not-the-token'))),
				'an empty body token beside a wrong header');
			$this::assertFalse($this->attest($mode, 'POST', '', $crossSite, array('GET' => array('e-token' => 'not-the-token'))),
				'an empty body token beside a wrong one in the query');
			$this::assertFalse($this->attest($mode, 'GET', 'not-the-token', array('same-origin', 'navigate', 'document', '?1')), 'a stale token on the visitor\'s own navigation');
		}

		/**
		 * A same-origin image is placed at this origin by whoever wrote the markup, so only the visitor's own navigation may overrule a token.
		 */
		public function testAWrongTokenIsExcusedOnlyOnTheVisitorsOwnNavigation()
		{
			$image = array('same-origin', 'no-cors', 'image');
			$navigation = array('same-origin', 'navigate', 'document', '?1');
			$mode = e_session::CSRF_CHECK_TOKEN_OR_SAME_SITE;

			$this::assertFalse($this->attest($mode, 'GET', 'not-the-token', $image), 'an image');
			$this::assertFalse($this->attest($mode, 'GET', 'not-the-token', array('same-origin', 'navigate', 'iframe')), 'a frame');
			$this::assertFalse($this->attest($mode, 'GET', 'not-the-token', array('same-origin', 'no-cors', 'style')), 'a stylesheet');
			$this::assertFalse($this->attest($mode, 'GET', 'not-the-token', array('same-origin', 'cors', 'empty')), 'a script request');
			$this::assertFalse($this->attest($mode, 'POST', 'not-the-token', array('same-origin', 'cors', 'empty')), 'a script POST');
			$this::assertFalse($this->attest($mode, 'GET', 'not-the-token', $navigation, array('SERVER' => array('HTTP_SEC_PURPOSE' => 'prefetch;prerender'))), 'a prerender');
			$this::assertFalse($this->attest($mode, 'GET', 'not-the-token', array('cross-site', 'navigate', 'document', '?1')), 'another site');
			$this::assertFalse($this->attest($mode, 'GET', 'not-the-token', array('none', 'navigate', 'document', '?1')), 'the address bar');
			$this::assertFalse($this->attest($mode, 'GET', 'not-the-token', array()), 'silence');

			// A page cached with a stale token, followed by the visitor.
			$this::assertTrue($this->attest($mode, 'GET', 'not-the-token', $navigation), 'a followed link');
			$this::assertTrue($this->attest($mode, 'POST', 'not-the-token', $navigation), 'a submitted form');
			$this::assertTrue($this->attest($mode, 'GET', 'not-the-token', array('same-origin', 'navigate', 'document')), 'no Sec-Fetch-User');

			$this::assertTrue($this->attest($mode, 'GET', e107::getSession()->getFormToken(), $image), 'a valid token never needed the browser');
		}

		/**
		 * The browser-only modes read no token, so a token-marked GET from an image must not be enough there either.
		 */
		public function testATokenMarkedGetInABrowserOnlyModeRefusesASubresource()
		{
			foreach(array(e_session::CSRF_CHECK_SAME_SITE, e_session::CSRF_CHECK_SAME_ORIGIN) as $mode)
			{
				$this::assertFalse($this->attest($mode, 'GET', 'anything', array('same-origin', 'no-cors', 'image')), $mode.': an image');
				$this::assertFalse($this->attest($mode, 'GET', 'anything', array('same-origin', 'no-cors', 'empty')), $mode.': a no-cors fetch');
				$this::assertFalse($this->attest($mode, 'GET', 'anything', array('same-origin', 'cors', 'empty'), array('SERVER' => array('HTTP_SEC_PURPOSE' => 'prefetch'))), $mode.': a prefetch');
				$this::assertFalse($this->attest($mode, 'GET', 'anything', array('same-site', 'navigate', 'iframe')), $mode.': a frame of another host');
				$this::assertFalse($this->attest($mode, 'GET', 'anything', array('cross-site', 'cors', 'empty')), $mode.': another site\'s script');
				$this::assertFalse($this->attest($mode, 'GET', 'anything', array()), $mode.': silence');

				$this::assertTrue($this->attest($mode, 'GET', 'anything', array('same-origin', 'navigate', 'document', '?1')), $mode.': a followed link');
				$this::assertTrue($this->attest($mode, 'GET', 'anything', array('same-origin', 'cors', 'empty')), $mode.': the dashboard\'s own XMLHttpRequest');
				$this::assertTrue($this->attest($mode, 'GET', 'anything', array('same-origin', 'navigate', 'iframe')), $mode.': the marketplace modal');
			}
		}

		public function testAMissingTokenIsLoggedWithoutTheOneInTheReferer()
		{
			$referer = array('HTTP_REFERER' => 'https://example.org/e107_admin/plugin.php?mode=installed&e-token=TokenOfTheReferer');

			$this::assertTrue($this->attest(e_session::TOKEN_CHECK_LOG, 'POST', null, array(), array('SERVER' => $referer)));

			$entry = e107::getLog()->getLastLog();
			$this::assertSame('CSRF_01', $entry['dblog_eventcode']);
			$this::assertStringContainsString('plugin.php?mode=installed', $entry['dblog_remarks']);
			$this::assertStringNotContainsString('TokenOfTheReferer', $entry['dblog_remarks']);
		}

		/**
		 * @return array the name of the mode's e_session constant, the Sec-Fetch-Site and Origin headers (null sends none), whether a valid token comes along, and the answer
		 */
		public function requestsThatMayComeFromAnotherSiteProvider()
		{
			$either = 'CSRF_CHECK_TOKEN_OR_SAME_SITE';
			$token = 'TOKEN_CHECK_ENFORCE';
			$sameSite = 'CSRF_CHECK_SAME_SITE';
			$sameOrigin = 'CSRF_CHECK_SAME_ORIGIN';
			$here = 'https://example.org';
			$elsewhere = 'https://elsewhere.example';

			return array(
				'another site'                                    => array($either, 'cross-site', $elsewhere, false, true),
				'another site, with a valid token'                => array($either, 'cross-site', $elsewhere, true, true),
				'another site, token-only mode'                   => array($token, 'cross-site', $elsewhere, false, true),
				'another site, same-site mode'                    => array($sameSite, 'cross-site', $elsewhere, false, true),
				'another site, same-origin mode'                  => array($sameOrigin, 'cross-site', $elsewhere, false, true),
				'a sibling host this site does not serve'         => array($either, 'same-site', 'https://users.example.org', false, true),
				'a sibling host this site serves'                 => array($either, 'same-site', $here, false, false),
				'a sibling host this site serves, same-origin mode' => array($sameOrigin, 'same-site', $here, false, true),
				'this site'                                       => array($either, 'same-origin', $here, false, false),
				'the address bar'                                 => array($either, 'none', null, false, false),
				'plain HTTP, another origin'                      => array($either, null, $elsewhere, false, true),
				'plain HTTP, an origin the page withheld'         => array($either, null, 'null', false, true),
				'plain HTTP, withheld origin and a valid token'   => array($either, null, 'null', true, false),
				'plain HTTP, another origin and a valid token'    => array($either, null, $elsewhere, true, false),
				'plain HTTP, this origin'                         => array($either, null, $here, false, false),
				'a script that says nothing'                      => array($either, null, null, false, false),
				'log-only mode'                                   => array('TOKEN_CHECK_LOG', 'cross-site', $elsewhere, false, false),
				'check off'                                       => array('TOKEN_CHECK_OFF', 'cross-site', $elsewhere, false, false),
			);
		}

		/**
		 * @dataProvider requestsThatMayComeFromAnotherSiteProvider
		 */
		public function testSentByAnotherSite($mode, $site, $origin, $withToken, $expected)
		{
			$session = e107::getSession();
			$post = $_POST;
			$previous = e_session::setTokenCheckMode(constant('e_session::'.$mode));
			$server = array('HTTP_HOST' => 'example.org', 'HTTPS' => 'on', 'REQUEST_METHOD' => 'POST', 'HTTP_SEC_FETCH_SITE' => $site, 'HTTP_ORIGIN' => $origin);
			$_POST = $withToken ? array('e-token' => $session->getFormToken()) : array();

			try
			{
				$this->withRequest(array_filter($server), function() use ($session, $expected)
				{
					$this::assertSame($expected, $session->sentByAnotherSite());
				});
			}
			finally
			{
				$_POST = $post;
				e_session::setTokenCheckMode($previous);
			}
		}

		/**
		 * @param int $mode
		 * @param string $method
		 * @param string|null $token sent as e-token in the query string, or in the body of a POST; null sends none
		 * @param array $fetch Sec-Fetch-Site, -Mode, -Dest and -User, as many as the browser sends
		 * @param array $more fields added to the request, by superglobal: array('GET' => array(), 'POST' => array(), 'SERVER' => array())
		 * @return bool what {@see e_core_session::attest()} decided
		 */
		private function attest($mode, $method, $token, array $fetch, array $more = array())
		{
			$saved = array($_SERVER, $_GET, $_POST, $_COOKIE);

			foreach(array_keys($_SERVER) as $key)
			{
				if(strpos($key, 'HTTP_SEC_') === 0 || $key === 'HTTP_X_E_TOKEN' || $key === 'HTTP_ORIGIN')
				{
					unset($_SERVER[$key]);
				}
			}

			unset($_GET['e-token'], $_POST['e-token'], $_POST['e_token']);

			foreach(array_combine(array_slice(array('SITE', 'MODE', 'DEST', 'USER'), 0, count($fetch)), $fetch) as $name => $value)
			{
				$_SERVER['HTTP_SEC_FETCH_'.$name] = $value;
			}

			$_SERVER['REQUEST_METHOD'] = $method;
			$_COOKIE['e_sessionTest_ambient'] = '1';

			if($token !== null && $method === 'POST')
			{
				$_POST['e-token'] = $token;
			}
			elseif($token !== null)
			{
				$_GET['e-token'] = $token;
			}

			$more += array('GET' => array(), 'POST' => array(), 'SERVER' => array());
			$_GET = $more['GET'] + $_GET;
			$_POST = $more['POST'] + $_POST;
			$_SERVER = $more['SERVER'] + $_SERVER;

			try
			{
				$attest = new \e107\Reflection\ReflectionMethod('e_core_session', 'attest');

				return $attest->invoke(e107::getSession(), $mode);
			}
			finally
			{
				list($_SERVER, $_GET, $_POST, $_COOKIE) = $saved;
			}
		}

		/**
		 * The runtime override is the designated seam for a test, and for a
		 * bootstrap that knows better than the stored preference.
		 */
		public function testSetTokenCheckModeOverridesThePreference()
		{
			$previous = e_session::setTokenCheckMode(e_session::TOKEN_CHECK_LOG);

			try
			{
				$this::assertSame(e_session::TOKEN_CHECK_LOG, e_session::tokenCheckMode());

				e_session::setTokenCheckMode(e_session::TOKEN_CHECK_OFF);
				$this::assertSame(e_session::TOKEN_CHECK_OFF, e_session::tokenCheckMode());

				// null hands control back to the preference, which is unset here
				e_session::setTokenCheckMode(null);
				$this::assertSame(e_session::CSRF_CHECK_RECOMMENDED, e_session::tokenCheckMode());
			}
			catch(Exception $e)
			{
				e_session::setTokenCheckMode($previous);
				throw $e;
			}

			e_session::setTokenCheckMode($previous);
		}

		/**
		 * setTokenCheckMode() hands back what it displaced, so a caller can put
		 * the previous value back without knowing what it was.
		 */
		public function testSetTokenCheckModeReturnsThePreviousOverride()
		{
			$this::assertNull(e_session::setTokenCheckMode(e_session::TOKEN_CHECK_LOG));
			$this::assertSame(e_session::TOKEN_CHECK_LOG, e_session::setTokenCheckMode(null));
			$this::assertNull(e_session::setTokenCheckMode(null));
		}

		public function testSetOption()
		{
			$opt = array(
				'lifetime'	 => 3600 ,
				'path'		 => '/',
				'domain'	 => 'test.com',
				'secure'	 => false,
				'httponly'	 => true,
				'_dummy'    => 'not here'
			);

			$this->sess->setOptions($opt);

			$newOpt = $this->sess->getOptions();

			unset($opt['_dummy']);

			$this->assertEquals($opt,$newOpt);


		}

		/**
		 * PHP sends its own session cookie with an expiry past the year 9999, and setcookie() refuses one.
		 */
		public function testASessionLastingPastTheYear9999GetsANewIdAtSignIn()
		{
			$root = rtrim(APP_PATH, '/\\');

			$php = "define('e107_INIT', true); define('e_DOMAIN', 'example.com'); define('e_SUBDOMAIN', false); "
				."define('e_HANDLER', ".var_export($root.'/e107_handlers/', true)."); "
				."require ".var_export($root.'/e107_handlers/core_functions.php', true)."; "
				."require ".var_export($root.'/e107_handlers/e107_class.php', true)."; "
				."require_once ".var_export($root.'/e107_handlers/session_handler.php', true)."; "
				."session_set_cookie_params(999999999999); "
				."session_start(); "
				."\$before = session_id(); "
				."(new e_session())->regenerateId(); "
				."\$renewed = session_id() !== \$before; "
				."session_destroy(); "
				."echo json_encode(\$renewed), \"\\n\";";

			list($lines, $status) = $this->runInCli($php, '-d display_errors=1 -d log_errors=0 -d error_reporting='.(E_ALL & ~E_DEPRECATED));

			$this->assertSame(array(array('true'), 0), array($lines, $status), implode("\n", $lines));
		}

		public function testClear()
		{
			$this->sess->set('clear/one', 'Test 1');
			$this->sess->set('clear/two', 'Test 2');
			$this->sess->set('clear/three', 'Test 3');

			$this->sess->clear('clear/two');

			$expected = array (
			  'one' => 'Test 1',
			  'three' => 'Test 3',
			);

			$result = $this->sess->get('clear');
			$this->assertSame($expected, $result);

		}

		public function testSetGet()
		{
			$expected = '123456';

			$this->sess->set('whatever', $expected);

			$result = $this->sess->get('whatever');

			$this->assertEquals($expected, $result);


			// Multi-dimensional array support.
			$newsess = e107::getSession('newtest');

			$newsess->set('customer', array('firstname'=>'Fred'));
			$newsess->set('customer/lastname', 'Smith');

			$expected = array (
			  'firstname' => 'Fred',
			  'lastname' => 'Smith',
			);

			$result = $newsess->get('customer');
			$this->assertSame($expected, $result);

		}
	}
