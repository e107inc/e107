<?php


class redirectionTest extends \Test\Unit
{

	/** @var redirection */
	protected $rd;

	protected function _before()
	{

		try
		{
			$this->rd = $this->make('redirection');
		}

		catch(Exception $e)
		{
			$this->fail($e->getMessage());
		}

	}

	public function testRedirectHost()
	{

		// List of test cases with various server setups and expected outcomes
		$testCases = [

			// Case 1: Redirect from HTTP to HTTPS

		/*	1 => [
				'server'   => [
					'HTTP_HOST'    => 'example.com',
					'SERVER_PORT'  => 80,
					'PHP_SELF'     => '/index.php',
					'QUERY_STRING' => 'foo=bar'
				],
				'prefUrl'  => 'https://example.com',
				'adminDir' => '/e107_admin', // Simulating admin area constant
				'expected' => 'https://example.com/index.php?foo=bar'
			],*/

			// Case 2: Redirect due to port mismatch (non-standard port)

			2 => [
				'server'   => [
					'HTTP_HOST'    => 'example.com',
					'SERVER_PORT'  => 80,
					'PHP_SELF'     => '',
					'QUERY_STRING' => ''
				],
				'prefUrl'  => 'https://example.com/',
				'adminDir' => '/e107_admin', // Simulating admin area constant
				'expected' => 'https://example.com'
			],

			// Case 3: Remove "www." subdomain
			3 => [
				'server'   => [
					'HTTP_HOST'    => 'www.example.com',
					'SERVER_PORT'  => 443,
					'PHP_SELF'     => '/',
					'QUERY_STRING' => ''
				],
				'prefUrl'  => 'https://example.com',
				'adminDir' => '/e107_admin', // Simulating admin area constant
				'expected' => 'https://example.com'
			],

			// Case 4: Add "www." subdomain

			4 => [
				'server'   => [
					'HTTP_HOST'    => 'example.com',
					'SERVER_PORT'  => 443,
					'PHP_SELF'     => '',
					'QUERY_STRING' => ''
				],
				'prefUrl'  => 'https://www.example.com',
				'adminDir' => '/e107_admin', // Simulating admin area constant
				'expected' => 'https://www.example.com'
			],

			// Case 5: No redirect needed (everything matches)
			5 => [
				'server'   => [
					'HTTP_HOST'    => 'example.com',
					'SERVER_PORT'  => 443,
					'PHP_SELF'     => '/home',
					'QUERY_STRING' => ''
				],
				'prefUrl'  => 'https://example.com',
				'adminDir' => '/e107_admin', // Simulating admin area constant
				'expected' => false // No redirect
			],

			// Case 6: No redirect in admin area
			6 => [
				'server'       => [
					'HTTP_HOST'    => 'example.com',
					'SERVER_PORT'  => 443,
					'PHP_SELF'     => '/e107_admin/dashboard',
					'QUERY_STRING' => ''
				],
				'prefUrl'      => 'https://example.com',
				'adminDir' => '/e107_admin', // Simulating admin area constant
				'expected'     => false // No redirect because it's an admin area
			]
		];

		foreach($testCases as $index => $testCase)
		{
			$redirectUrl = $this->rd->host($testCase['server'], $testCase['prefUrl'], $testCase['adminDir']);

			self::assertSame(
				$testCase['expected'],
				$redirectUrl,
				"Failed test case #{$index}. Expected: " . var_export($testCase['expected'], true) . " but got: " . var_export($redirectUrl, true)
			);
		}


	}

	public function testRedirectStaticDomain()
	{

		$result = $this->rd->redirectStaticDomain();
		$this->assertEmpty($result);

		$this->rd->domain = 'static1.e107.org';
		$this->rd->staticDomains = ['https://static1.e107.org', 'https://static2.e107.org'];

		$this->rd->self = 'https://static1.e107.org/blogs';
		$this->rd->siteurl = 'https://e107.org/';

		$result = $this->rd->redirectStaticDomain();

		$this->assertSame("https://e107.org/blogs", $result);

	}


	public function testIsCapturable()
	{
		$capturable = array(
			'/news.php?extend.1',
			'/index.php',
			'/',
			'/blog/my-post-title/', // SEF, no extension
			'/page/system/2',
		);

		foreach($capturable as $url)
		{
			self::assertTrue($this->rd->isCapturable($url), "Expected capturable: $url");
		}

		$notCapturable = array(
			'/e107_media/x/thumb.jpg',
			'/theme/style.css',
			'/js/bootstrap.bundle.min.js',
			'/css/bootstrap.css.map', // the #5218 source-map case
			'/fonts/icon.woff2',
			'/files/manual.pdf',
		);

		foreach($notCapturable as $url)
		{
			self::assertFalse($this->rd->isCapturable($url), "Expected NOT capturable: $url");
		}
	}

	/**
	 * Signing in must not replay an address that acts: its e-token arrived with the link, from wherever the link was.
	 */
	public function testIsCapturableRefusesATokenMarkedAddress()
	{
		$serverBackup = $_SERVER;

		try
		{
			unset($_SERVER['HTTP_SEC_FETCH_DEST']);
			$_SERVER['QUERY_STRING'] = 'mode=installed&action=install&path=gsitemap&e-token=abc123';

			$install = '/e107_admin/plugin.php?mode=installed&action=install&path=gsitemap';

			foreach(array(
				'&e-token=abc123'                     => 'plain',
				'%26e-token=abc123'                   => 'separator spelled %26',
				'&amp;e-token=abc123'                 => 'an entity the redirect unwraps',
				'&amp;e-tok%7B%7Den=abc123'           => 'braces e107 strips',
				'&amp;e-tokajax_used=1en=abc123'      => 'a marker e107 strips',
				'&e%2Dtoken=abc123'                   => 'an encoded name',
				'&e%%7B%7D2Dtoken=abc123'             => 'a name e107 decodes, strips and decodes again',
				'&e-tokajax_used=1en=abc123'          => 'a name e107 joins by deleting ajax_used=1',
			) as $tail => $label)
			{
				self::assertFalse($this->rd->isCapturable($install . $tail), $label);
			}

			self::assertFalse($this->rd->isCapturable('/e107_admin/plugin.php?%5Ben%5De-token=abc123%26mode=installed'), 'behind a language marker');
			self::assertFalse($this->rd->isCapturable('/e107_admin/plugin.php/:99999/?mode=installed&action=install&path=gsitemap'), 'an address parse_url() cannot read');
			self::assertFalse($this->rd->isCapturable('/forum/markread/5%26e%2Dtoken=abc123'), 'a token in the path');

			$_SERVER['QUERY_STRING'] = 'mode=installed&action=list';
			self::assertTrue($this->rd->isCapturable('/e107_admin/plugin.php?mode=installed&action=list'), 'the same page without a token remains capturable');
		}
		finally
		{
			$_SERVER = $serverBackup;
		}
	}

	/**
	 * A logout link now carries an e-token, so the query string it arrives on is
	 * no longer the bare word the exception list held.
	 */
	public function testIsCapturableRefusesATokenisedLogout()
	{
		$rd = $this->make('redirection', array('query_exceptions' => array('logout')));
		$serverBackup = $_SERVER;

		try
		{
			unset($_SERVER['HTTP_SEC_FETCH_DEST']);

			$_SERVER['QUERY_STRING'] = 'logout';
			self::assertFalse($rd->isCapturable('/index.php?logout'), 'a bare logout must not be capturable');

			$_SERVER['QUERY_STRING'] = 'logout&e-token=abc123';
			self::assertFalse($rd->isCapturable('/index.php?logout&e-token=abc123'), 'a tokenised logout must not be capturable either');

			$_SERVER['QUERY_STRING'] = 'logoutlist';
			self::assertTrue($rd->isCapturable('/index.php?logoutlist'), 'a query that merely begins with the word is not the exception');
		}
		finally
		{
			$_SERVER = $serverBackup;
		}
	}

	public function testIsCapturableRejectsEmbeddedRequests()
	{
		// A page rendered inside an <iframe> or modal (e.g. the menu manager's
		// ?configure= layout view) must never be remembered as a post-login
		// destination, or the user is returned to the bare embedded view with no
		// way to navigate. Two independent guards cover this: the browser's
		// Sec-Fetch-Dest Fetch Metadata header, and e107's own iframe/dialog
		// request markers (for clients that send no Fetch Metadata).
		$page = '/e107_admin/menus.php';
		$serverBackup = $_SERVER;

		try
		{
			// Baseline: a plain top-level GET of an admin page is capturable.
			unset($_SERVER['HTTP_SEC_FETCH_DEST']);
			self::assertTrue($this->rd->isCapturable($page), 'a plain admin page view should be capturable');

			// A top-level document navigation stays capturable...
			$_SERVER['HTTP_SEC_FETCH_DEST'] = 'document';
			self::assertTrue($this->rd->isCapturable($page), 'Sec-Fetch-Dest: document is a top-level navigation');

			// ...but an iframe / frame / fetch / asset sub-request never is.
			foreach(array('iframe', 'frame', 'empty', 'image', 'script', 'object', 'embed') as $dest)
			{
				$_SERVER['HTTP_SEC_FETCH_DEST'] = $dest;
				self::assertFalse($this->rd->isCapturable($page), "Sec-Fetch-Dest: $dest must not be capturable");
			}
			unset($_SERVER['HTTP_SEC_FETCH_DEST']);

			// Belt for clients that send no Fetch Metadata: the request markers
			// e107 uses to enter iframe / dialog rendering are refused by URL alone.
			self::assertFalse($this->rd->isCapturable('/e107_admin/menus.php?configure=3_column'), 'the menu-manager iframe view (?configure=) must not be capturable');
			self::assertFalse($this->rd->isCapturable('/e107_admin/theme.php?mode=main&iframe=1&action=info'), 'an ?iframe=1 admin view must not be capturable');
			self::assertFalse($this->rd->isCapturable('/e107_admin/cpage.php?mode=dialog&action=preview&id=3'), 'an ?mode=dialog dialog view must not be capturable');
			self::assertFalse($this->rd->isCapturable('/e107_admin/image.php?action=dialog&iframe=1'), 'an ?action=dialog dialog view must not be capturable');

			// A normal admin page with an unrelated query is still capturable.
			self::assertTrue($this->rd->isCapturable('/e107_admin/users.php?mode=main&action=list'), 'a normal admin query must remain capturable');
		}
		finally
		{
			$_SERVER = $serverBackup;
		}
	}

	public function testLoginDestinationTokenSkipsAssets()
	{
		// Regression for issue #5218: a missing asset must never be remembered as a destination.
		self::assertSame('', $this->rd->getLoginDestinationToken('/e107_plugins/estate/media/prop/thm/14-1-0-349.jpeg'));
		self::assertSame('', $this->rd->getLoginDestinationToken('/themes/bootstrap.bundle.min.js.map'));

		// A real page is remembered.
		self::assertNotSame('', $this->rd->getLoginDestinationToken('/news.php?extend.1'));
	}

	public function testLoginDestinationRoundTrip()
	{
		$token = $this->rd->getLoginDestinationToken('/news.php?extend.1');
		self::assertNotSame('', $token);
		self::assertSame('/news.php?extend.1', $this->rd->verifyDestination($token));
	}

	public function testVerifyDestinationRejectsTamperAndGarbage()
	{
		$token = $this->rd->getLoginDestinationToken('/news.php?extend.1');
		self::assertNotSame('', $token);

		$tampered = substr($token, 0, -4) . 'AAAA';
		self::assertFalse($this->rd->verifyDestination($tampered));
		self::assertFalse($this->rd->verifyDestination('not-a-token'));
		self::assertFalse($this->rd->verifyDestination(''));
	}

	public function testVerifyDestinationRejectsExpired()
	{
		// Seal directly with a negative TTL to force an already-expired token.
		$expired = e107::getSealedToken(redirection::LOGIN_DEST_PURPOSE)->seal(array('dest' => '/news.php'), -100);
		self::assertFalse($this->rd->verifyDestination($expired));
	}

	public function testVerifyDestinationEnforcesSameOrigin()
	{
		$offsite = array(
			'https://evil.example/phish',
			'//evil.example/phish',
			'/\\evil.example/phish',
			'\\\\evil.example/phish',
			'javascript:alert(1)',
			'not/rooted/relative',
		);

		foreach($offsite as $dest)
		{
			$token = e107::getSealedToken(redirection::LOGIN_DEST_PURPOSE)->seal(array('dest' => $dest), 600);
			self::assertFalse($this->rd->verifyDestination($token), "Should reject off-site: $dest");
		}

		// Same-origin relative and absolute are accepted.
		$relToken = e107::getSealedToken(redirection::LOGIN_DEST_PURPOSE)->seal(array('dest' => '/profile.php'), 600);
		self::assertSame('/profile.php', $this->rd->verifyDestination($relToken));

		$abs = SITEURL . 'news.php';
		$absToken = e107::getSealedToken(redirection::LOGIN_DEST_PURPOSE)->seal(array('dest' => $abs), 600);
		self::assertSame($abs, $this->rd->verifyDestination($absToken));
	}

	public function testVerifyDestinationAllowsTrustedHost()
	{
		// A destination on a host configured in the `trusted_hosts` pref (e107inc/e107#5639)
		// is accepted, while an unrelated third-party host is still rejected.
		$restore = $this->withCorePrefs(array('trusted_hosts' => array('staging.example.test')));

		try
		{
			$good = 'https://staging.example.test/members/area?x=1';
			$goodToken = e107::getSealedToken(redirection::LOGIN_DEST_PURPOSE)->seal(array('dest' => $good), 600);
			self::assertSame($good, $this->rd->verifyDestination($goodToken), 'a configured trusted host should be accepted');

			$badToken = e107::getSealedToken(redirection::LOGIN_DEST_PURPOSE)->seal(array('dest' => 'https://not-trusted.example.test/x'), 600);
			self::assertFalse($this->rd->verifyDestination($badToken), 'an untrusted third-party host must be rejected');
		}
		finally
		{
			$restore();
		}
	}

	/**
	 * The predicate redirection::go() now applies to every destination it is
	 * handed. It has to be weaker than verifyDestinationUrl(): most of what the
	 * tree passes go() is relative to the document rather than to the root, and
	 * none of that can leave the site.
	 */
	public function testLeavesThisSiteAllowsEverythingRelative()
	{
		$onSite = array(
			'/news.php?extend.1',
			'news.php?extend.1',
			'e107_plugins/forum/forum.php?f=rules',
			'./e107_plugins/download/download.php?view.1',
			'../index.php',
			'?route=system/xup/login',
			'#anchor',
			SITEURL,
			SITEURL.'news.php',
			SITEURLBASE.'/news.php',
		);

		foreach($onSite as $url)
		{
			self::assertFalse($this->rd->leavesThisSite($url), "Should not count as off site: $url");
		}
	}

	public function testLeavesThisSiteCatchesEveryOffsiteSpelling()
	{
		$offSite = array(
			'https://evil.example/phish',
			'HTTP://evil.example/phish',
			'//evil.example/phish',
			'/\\evil.example/phish',
			'\\\\evil.example/phish',
			'https:/\\evil.example/phish',
			'javascript:alert(1)',
			'data:text/html;base64,PHNjcmlwdD4=',
		);

		foreach($offSite as $url)
		{
			self::assertTrue($this->rd->leavesThisSite($url), "Should count as off site: $url");
		}
	}

	public function testLeavesThisSiteReadsASchemeInAsciiWhateverTheLocale()
	{
		$previous = setlocale(LC_CTYPE, 0);

		if (setlocale(LC_CTYPE, 'tr_TR.UTF-8', 'tr_TR.utf8') === false)
		{
			self::markTestSkipped('No Turkish locale is installed.');
		}

		try
		{
			foreach(array('JAVASCRIPT:alert(1)', 'MAILTO:someone@evil.example') as $url)
			{
				self::assertTrue($this->rd->leavesThisSite($url), "Should count as off site under a Turkish locale: $url");
			}
		}
		finally
		{
			setlocale(LC_CTYPE, $previous);
		}
	}

	/**
	 * A URL parser deletes every ASCII tab, LF and CR from its input and trims
	 * leading C0 controls and space before it looks for a scheme or an authority,
	 * so a predicate that reads character 0 of the raw string is walked by one
	 * keystroke. PHP's header() rejects only LF and CR, so the tab and the space
	 * reach the client.
	 */
	public function testLeavesThisSiteCatchesTheCharactersAUrlParserDeletes()
	{
		$offSite = array(
			"/\t/evil.example/phish",
			"\t//evil.example/phish",
			"\thttps://evil.example/phish",
			"ht\ttps://evil.example/phish",
			' //evil.example/phish',
			' https://evil.example/phish',
			"/\n/evil.example/phish",
			"\r\nhttps://evil.example/phish",
			"\x01//evil.example/phish",
			" java\tscript:alert(1)",
		);

		foreach($offSite as $url)
		{
			self::assertTrue($this->rd->leavesThisSite($url),
				'Should count as off site: '.var_export($url, true));
		}
	}

	/**
	 * The same family through the stricter predicate. A destination a visitor
	 * named has no reason to carry a character a URL parser deletes, so these are
	 * refused outright rather than normalised and followed.
	 */
	public function testVerifyDestinationUrlRefusesTheCharactersAUrlParserDeletes()
	{
		$refused = array(
			"/\t/evil.example/phish",
			" /\t/evil.example",
			"/\n/evil.example/phish",
			"\t/news.php",
			' /news.php',
			"/news.php\r\nSet-Cookie: x=1",
		);

		foreach($refused as $dest)
		{
			self::assertFalse($this->rd->verifyDestinationUrl($dest),
				'Should be refused: '.var_export($dest, true));
		}
	}

	/**
	 * A destination sealed before the capture check existed is checked again when it is redeemed.
	 */
	public function testARedeemedDestinationIsCheckedAgain()
	{
		$_POST[redirection::LOGIN_DEST_FIELD] = e107::getSealedToken(redirection::LOGIN_DEST_PURPOSE)
			->seal(array('dest' => '/e107_admin/plugin.php?mode=installed&action=install&path=gsitemap&e-token=abc123'), 60);

		try
		{
			self::assertFalse($this->rd->getLoginDestination(true));
		}
		finally
		{
			unset($_POST[redirection::LOGIN_DEST_FIELD]);
		}
	}

	/**
	 * Shape of the API rather than a regression: in the unit environment
	 * SITEURLBASE carries a path ("https://localhost/e107"), so the prefix test
	 * this replaced already refused a host that merely starts with the site's.
	 * The root-shaped case, where the prefix test did accept it, is measured in
	 * acceptance where SITEURLBASE has no path.
	 *
	 * @see \RedirectGoOffsiteCest::verifyDestinationUrlComparesTheHostNotThePrefix()
	 */
	public function testLeavesThisSiteComparesTheHostNotThePrefix()
	{
		$siteHost = parse_url(SITEURLBASE, PHP_URL_HOST);
		self::assertNotEmpty($siteHost);

		self::assertTrue($this->rd->leavesThisSite('https://'.$siteHost.'.evil.example/phish'));
		self::assertFalse($this->rd->verifyDestinationUrl('https://'.$siteHost.'.evil.example/phish'));
	}

	public function testGetLoginDestinationFromPostField()
	{
		$token = $this->rd->getLoginDestinationToken('/restricted-page');
		self::assertNotSame('', $token);

		$_POST[redirection::LOGIN_DEST_FIELD] = $token;
		self::assertSame('/restricted-page', $this->rd->getLoginDestination());

		// With no token present, there is no destination.
		unset($_POST[redirection::LOGIN_DEST_FIELD], $_COOKIE[redirection::LOGIN_DEST_COOKIE]);
		self::assertFalse($this->rd->getLoginDestination());
	}

	/**
	 * Discussion #6005: a destination captured from an administrator bounce is handed
	 * back to an administrator and to nobody else. Without this, the next person to
	 * log in on that browser inherits it and lands on the admin login form while
	 * being logged in perfectly well.
	 */
	public function testAdminOnlyDestinationIsRefusedForANonAdmin()
	{
		$token = $this->rd->getLoginDestinationToken('/e107_admin/users.php', redirection::LOGIN_DEST_TTL, true);
		self::assertNotSame('', $token);

		$_POST[redirection::LOGIN_DEST_FIELD] = $token;

		self::assertFalse($this->rd->getLoginDestination(false));
		self::assertSame('/e107_admin/users.php', $this->rd->getLoginDestination(true));

		unset($_POST[redirection::LOGIN_DEST_FIELD]);
	}

	public function testTheAdminFormCarriesOnlyAPageOfTheAdminArea()
	{
		$_COOKIE[redirection::LOGIN_DEST_COOKIE] = $this->rd->getLoginDestinationToken('/page.php?12');
		self::assertSame('', $this->rd->getStoredDestinationToken(true));
		self::assertNotSame('', $this->rd->getStoredDestinationToken());

		$_COOKIE[redirection::LOGIN_DEST_COOKIE] = $this->rd->getLoginDestinationToken('/e107_admin/prefs.php', redirection::LOGIN_DEST_TTL, true);
		self::assertSame($_COOKIE[redirection::LOGIN_DEST_COOKIE], $this->rd->getStoredDestinationToken(true));

		unset($_COOKIE[redirection::LOGIN_DEST_COOKIE]);
	}

	public function testOrdinaryDestinationIsRefusedToNobody()
	{
		$token = $this->rd->getLoginDestinationToken('/news.php?extend.1');
		self::assertNotSame('', $token);

		$_POST[redirection::LOGIN_DEST_FIELD] = $token;
		self::assertSame('/news.php?extend.1', $this->rd->getLoginDestination(false));

		unset($_POST[redirection::LOGIN_DEST_FIELD]);
	}

	/**
	 * The per-request token cache is keyed by URL, so the marking has to be part of
	 * that key or the same admin page asked for twice comes back unmarked.
	 */
	public function testTheAdminMarkingSurvivesTheTokenCache()
	{
		$plain  = $this->rd->getLoginDestinationToken('/e107_admin/users.php');
		$marked = $this->rd->getLoginDestinationToken('/e107_admin/users.php', redirection::LOGIN_DEST_TTL, true);

		$_POST[redirection::LOGIN_DEST_FIELD] = $plain;
		self::assertSame('/e107_admin/users.php', $this->rd->getLoginDestination(false));

		$_POST[redirection::LOGIN_DEST_FIELD] = $marked;
		self::assertFalse($this->rd->getLoginDestination(false));

		unset($_POST[redirection::LOGIN_DEST_FIELD]);
	}

	/**
	 * issue #5698: on a members-only site, registration set to "Disabled"
	 * (user_reg=0) with no social login provider sends a guest to a login.php
	 * that turns them straight back, looping until the browser aborts. The
	 * redirect must fall back to the members-only splash (a dead end) in that
	 * case only; "Login Only" (user_reg=2) and a custom login page are untouched.
	 *
	 * @throws Exception
	 */
	public function testMembersOnlyRedirectUrlBreaksLoopWhenLoginUnreachable()
	{
		// The loop guard only applies to the stock login page with social login off.
		self::assertSame(SITEURL.'login.php', e_LOGIN, 'test env must use the stock login page');
		self::assertFalse(e107::getUserProvider()->isSocialLoginEnabled(), 'test env must have social login off');

		$cfg = e107::getConfig();
		$restore = $this->withCorePrefs(array('user_reg' => 0, 'membersonly_redirect' => ''));

		try
		{
			// Disabled + default (non-splash) redirect: break the loop -> splash.
			self::assertSame(e_HTTP.'membersonly.php', $this->rd->getMembersOnlyRedirectUrl(),
				'user_reg=0 (Disabled) must fall back to the members-only splash');

			// Login Only: members can still log in, so the login page is used.
			$cfg->setPref('user_reg', 2);
			self::assertSame(e_LOGIN, $this->rd->getMembersOnlyRedirectUrl(),
				'user_reg=2 (Login Only) must still go to the login page');

			// Register & Login: login page as well.
			$cfg->setPref('user_reg', 1);
			self::assertSame(e_LOGIN, $this->rd->getMembersOnlyRedirectUrl(),
				'user_reg=1 (Register & Login) must go to the login page');

			// An explicit splash redirect is honoured regardless of user_reg.
			$cfg->setPref('user_reg', 1)->setPref('membersonly_redirect', 'splash');
			self::assertSame(e_HTTP.'membersonly.php', $this->rd->getMembersOnlyRedirectUrl(),
				'an explicit splash redirect must always use the splash');
		}
		finally
		{
			$restore();
		}
	}

	/**
	 * The address a visitor returns to after signing in is the session's copy, checked as it is used, because a cookie of the same name can be written by a neighbouring host.
	 */
	public function testThePreviousUrlIsTheSessionsCopyAndSafeToLandOn()
	{
		$restore = $this->withNothingRemembered('_previousUrl');

		try
		{
			$_COOKIE[e_COOKIE.'__previousUrl'] = '/news.php?extend.1';
			self::assertFalse($this->rd->getPreviousUrl(), 'a cookie');

			$this->rd->setCookie('_previousUrl', '/news.php?extend.1&e-token=abc123', 300);
			self::assertFalse($this->rd->getPreviousUrl(), 'a token-marked address in the session');

			$this->rd->setCookie('_previousUrl', '/news.php?extend.1&amp;e-token=abc123', 300);
			self::assertFalse($this->rd->getPreviousUrl(), 'an address spelled to hide its token');

			$this->rd->setCookie('_previousUrl', '/news.php?extend.1', 300);
			self::assertSame('/news.php?extend.1', $this->rd->getPreviousUrl());

			$this->rd->setPreviousUrl('/page.php?id=3', false, true);
			self::assertSame('/page.php?id=3', $this->rd->getPreviousUrl(), 'an address also written to a cookie');
		}
		finally
		{
			$restore();
		}
	}

	/**
	 * A members-only site returns a signed-in visitor to the address it remembered, so that address is held to the same rule as the previous URL.
	 */
	public function testTheMembersOnlyReturnIsTheSessionsCopyAndSafeToLandOn()
	{
		$landed = array();
		$rd = $this->make('redirection', array(
			'redirect' => function($url) use (&$landed) { $landed[] = $url; },
		));
		$restorePrefs = $this->withCorePrefs(array('membersonly_enabled' => 1));
		$restore = $this->withNothingRemembered('_afterlogin');

		try
		{
			$_COOKIE[e_COOKIE.'__afterlogin'] = '/news.php?extend.1';
			$rd->checkMembersOnly();
			self::assertSame(array(), $landed, 'a cookie');

			$rd->setCookie('_afterlogin', '/news.php?extend.1&e-token=abc123', 300);
			$rd->checkMembersOnly();
			self::assertSame(array(), $landed, 'a token-marked address in the session');

			$rd->setCookie('_afterlogin', '/news.php?extend.1', 300);
			$rd->checkMembersOnly();
			self::assertSame(array('/news.php?extend.1'), $landed);
		}
		finally
		{
			$restore();
			$restorePrefs();
		}
	}

	/**
	 * A sign-in address that e107_config.php sets may be one that index.php serves.
	 *
	 * @dataProvider requestsForASignInPageServedByIndexPhp
	 * @param string $signIn
	 * @param string $asked
	 * @param string $query
	 * @param bool $open
	 */
	public function testAMembersOnlySiteOpensASignInPageServedByIndexPhpAtItsOwnAddressOnly($signIn, $asked, $query, $open)
	{
		$constants = array('USER' => false, 'USERID' => 0, 'e_SINGLE_ENTRY' => true, 'e_LOGIN' => 'http://'.$signIn);
		$php = "e_sealed_token::provision(); parse_str('".$query."', \$_GET); e107::getConfig()->set('membersonly_enabled', 1); fwrite(STDERR, '@@asked@@'); "
			."e107::getRedirect()->checkMembersOnly(); fwrite(STDERR, '@@open@@');";

		list($output) = $this->runInBootedCliDefining($constants, $php, '-d output_buffering=On', array('REQUEST_URI' => $asked));
		preg_match_all('/@@(asked|open)@@/', implode("\n", $output), $marks);

		self::assertSame($open ? array('asked', 'open') : array('asked'), $marks[1], implode("\n", $output));
	}

	/**
	 * @return array[]
	 */
	public static function requestsForASignInPageServedByIndexPhp()
	{
		return array(
			'a friendly address'               => array('/enter/', '/enter/', '', true),
			'a friendly address with a query'  => array('/enter/', '/enter/?from=news', 'from=news', true),
			'an address like that of a script' => array('/enter.php', '/enter.php', '', true),
			'the front page'                   => array('/', '/', '', true),
			'another page for its route'       => array('/enter/', '/enter/', 'route=search', false),
			'a space that cleaning drops'      => array('/enter/', '/en ter/', '', false),
			'a tab that cleaning drops'        => array('/enter/', "/en\tter/", '', false),
		);
	}

	/**
	 * The router takes the front of an address off by its length, so an exception found there would open the page named behind it.
	 *
	 * @dataProvider requestsForAnExceptionServedByIndexPhp
	 * @param int $friendly whether addresses leave index.php out
	 * @param string $asked
	 * @param bool $open
	 */
	public function testAMembersOnlySiteOpensAnExceptionServedByIndexPhpAtAnAddressTheRouterReadsWhole($friendly, $asked, $open)
	{
		$php = "e_sealed_token::provision(); e107::getConfig()->set('membersonly_enabled', 1)->set('membersonly_exceptions', array('guide', 'faqs', 'index.php'))"
			."->set('e_url_list', array('faqs' => 'faqs'))->set('url_disable_pathinfo', ".$friendly."); fwrite(STDERR, '@@asked@@'); e107::getRedirect()->checkMembersOnly(); fwrite(STDERR, '@@open@@');";

		list($output) = $this->runInBootedCliDefining(array('USER' => false, 'USERID' => 0, 'e_SINGLE_ENTRY' => true), $php, '-d output_buffering=On', array('REQUEST_URI' => $asked));
		preg_match_all('/@@(asked|open)@@/', implode("\n", $output), $marks);

		self::assertSame($open ? array('asked', 'open') : array('asked'), $marks[1], implode("\n", $output));
	}

	/**
	 * @return array[]
	 */
	public static function requestsForAnExceptionServedByIndexPhp()
	{
		return array(
			'a friendly address'                       => array(1, '/guide', true),
			'an address behind index.php'              => array(0, '/index.php/guide', true),
			'an address behind INDEX.PHP'              => array(0, '/INDEX.PHP/guide', true),
			'index.php itself'                         => array(0, '/index.php', true),
			'a plugin page beside index.php'           => array(0, '/faqs/tag/anything', true),
			'an exception in place of index.php'       => array(0, '/guide-textnews', false),
			'a plugin\'s name in place of index.php'   => array(0, '/faqs-textsnews', false),
			'an exception shorter than index.php'      => array(0, '/guide', false),
		);
	}

	/**
	 * @dataProvider queriesBehindAnException
	 * @param string $asked
	 * @param bool $open
	 */
	public function testAMembersOnlyExceptionReadsTheQueryBehindAnAddressOfIndexPhp($asked, $open)
	{
		$php = "e_sealed_token::provision(); e107::getConfig()->set('membersonly_enabled', 1)->set('membersonly_exceptions', array('faqs/first', 'index.php'))"
			."->set('e_url_list', array('faqs' => 'faqs'))->set('url_disable_pathinfo', 1); fwrite(STDERR, '@@asked@@'); e107::getRedirect()->checkMembersOnly(); fwrite(STDERR, '@@open@@');";

		list($output) = $this->runInBootedCliDefining(array('USER' => false, 'USERID' => 0, 'e_SINGLE_ENTRY' => true), $php, '-d output_buffering=On', array('REQUEST_URI' => $asked));
		preg_match_all('/@@(asked|open)@@/', implode("\n", $output), $marks);

		self::assertSame($open ? array('asked', 'open') : array('asked'), $marks[1], implode("\n", $output));
	}

	/**
	 * @return array[]
	 */
	public static function queriesBehindAnException()
	{
		return array(
			'a category'                           => array('/faqs/first', true),
			'a category whose name takes the query' => array('/faqs/first/?p=2', false),
			'a category and another in its query'  => array('/faqs/first?&cat=second', false),
			'a category and another in its path'   => array('/faqs/first/&cat=second', false),
			'a category and an item in its query'  => array('/faqs/first?id=2', false),
			'the front page'                       => array('/', true),
			'the front page and a tracking name'   => array('/?utm_source=letter', true),
			'the front page and a page number'     => array('/?11', false),
			'index.php and a page number'          => array('/index.php?id=11', false),
		);
	}

	/**
	 * @dataProvider namesASiteIsAskedUnder
	 * @param string $exception
	 * @param bool $open
	 */
	public function testAMembersOnlyExceptionOpensAScriptByItsPathAndNotByTheNameOfTheSite($exception, $open)
	{
		$php = "e_sealed_token::provision(); \$_SERVER['HTTP_HOST'] = 'guide.example.org'; \$_SERVER['PHP_SELF'] = e_HTTP.'news.php'; "
			."e107::getConfig()->set('membersonly_enabled', 1)->set('membersonly_exceptions', array('".$exception."')); fwrite(STDERR, '@@asked@@'); e107::getRedirect()->checkMembersOnly(); fwrite(STDERR, '@@open@@');";

		list($output) = $this->runInBootedCliDefining(array('USER' => false, 'USERID' => 0, 'e_SELF' => 'http://guide.example.org/news.php', 'e_PAGE' => 'news.php'), $php, '-d output_buffering=On');
		preg_match_all('/@@(asked|open)@@/', implode("\n", $output), $marks);

		self::assertSame($open ? array('asked', 'open') : array('asked'), $marks[1], implode("\n", $output));
	}

	/**
	 * @return array[]
	 */
	public static function namesASiteIsAskedUnder()
	{
		return array(
			'the script'                         => array('news.php', true),
			'the script by its full address'     => array('https://guide.example.org/news.php', true),
			'a word in the name'                 => array('guide', false),
			'a name the settings do not have'    => array('guide.example.org', false),
			'the script by another full address' => array('https://example.org/news.php', false),
		);
	}

	/**
	 * Clears the session's copy of a remembered address for one test; call what it returns in a finally block.
	 *
	 * @param string $name a name stored with {@see redirection::setCookie()}
	 * @return callable puts $_COOKIE back as it was found and clears the session's copy again
	 */
	private function withNothingRemembered($name)
	{
		$session = e107::getSession();
		$cookies = $_COOKIE;
		$session->clear($name)->clear($name.'_expire');

		return static function () use ($session, $cookies, $name)
		{
			$_COOKIE = $cookies;
			$session->clear($name)->clear($name.'_expire');
		};
	}

	public function testStripSecretsKeepsNoQueryOfAPageThatMailedLinksOpen()
	{
		$stripped = array(
			'/fpw.php?Ab12'                               => '/fpw.php',
			'fpw.php?Ab12'                                => 'fpw.php',
			'/sub/signup.php?activate.5.Ab12'             => '/sub/signup.php',
			'/unsubscribe.php?id=Ab12&x=1'                => '/unsubscribe.php',
			'https://example.org/usersettings.php?del=Ab' => 'https://example.org/usersettings.php',
			'/fpw.php/x?Ab12'                             => '/fpw.php/x',
			'/fpw.php&Ab12'                               => '/fpw.php',
			'/pm?show.5&e-token=abc'                      => '/pm?show.5',
			'/news.php?from=/fpw.php'                     => '/news.php?from=/fpw.php',
			'/myfpw.php?item.5'                           => '/myfpw.php?item.5',
		);

		foreach($stripped as $url => $expected)
		{
			self::assertSame($expected, $this->rd->stripSecrets($url));
		}
	}

	public function testStripSecretsKnowsAPageInCapitalsWhateverTheLocale()
	{
		$restore = $this->withLocale(LC_CTYPE, self::TURKISH_LOCALE);

		try
		{
			$stripped = array($this->rd->stripSecrets('/SIGNUP.PHP?Ab12'), $this->rd->stripSecrets('/UNSUBSCRIBE.PHP?Ab12'), $this->rd->stripSecrets('/USERSETTINGS.PHP?Ab12'));
		}
		finally
		{
			$restore();
		}

		self::assertSame(array('/SIGNUP.PHP', '/UNSUBSCRIBE.PHP', '/USERSETTINGS.PHP'), $stripped);
	}

	public function testStripTokenKeepsTheRestOfTheAddress()
	{
		$stripped = array(
			'/pm?del.12.inbox&e-token=abc'                   => '/pm?del.12.inbox',
			'/pm?del.12.inbox&amp;e-token=abc'               => '/pm?del.12.inbox',
			'/plugin.php?mode=a&e-token=abc&path=pm'         => '/plugin.php?mode=a&path=pm',
			'/plugin.php?e-token=abc&amp;mode=a'             => '/plugin.php?mode=a',
			'/plugin.php?mode=a&amp;path=pm&amp;e-token=abc' => '/plugin.php?mode=a&amp;path=pm',
			'/admin.php?e-token=abc'                         => '/admin.php',
			'/admin.php?[debug=basic!]e-token=abc'           => '/admin.php',
			'https://example.org/a?b=c?d&e-token=abc'        => 'https://example.org/a?b=c?d',
			'/language.php&amp;sub=verify&amp;e-token=abc'   => '/language.php&amp;sub=verify',
			'/language.php&e-token=abc'                      => '/language.php',
		);

		foreach($stripped as $url => $expected)
		{
			self::assertSame($expected, $this->rd->stripSecrets($url));
		}
	}

	public function testStripTokenFindsTheTokenHoweverItIsEncoded()
	{
		$fields = array(
			'e%2Dtoken=T', '%65-token%5B%5D=T', 'e-token[a]=T', '+e-token=T', 'x%26e-token=T', 'x=1%26e-token%3DT', '%2565-token=T', 'e%252Dtoken=T',
			'e-%7Btoken=T', '{e-token}=T', 'e-token%00=T', '%2Be-token=T', 'back=%2Fa.php%3Fb%3D1%26e-token%3DT', 'news^5^/x?e-token=T^3',
		);

		foreach($fields as $field)
		{
			self::assertSame('/a.php?x=1', $this->rd->stripSecrets('/a.php?x=1&'.$field), $field);
		}
	}

	public function testStripTokenLeavesAnAddressWithoutOneAsItIs()
	{
		foreach(array('/news.php', '/news.php?', '/news.php?item.5', '/a.php?amp;b=2', '/search.php?q=e-token&t=0', '/a.php?x=%26amp%3By', '/a.php?page-token=5&x=1', '/a&b') as $url)
		{
			self::assertSame($url, $this->rd->stripSecrets($url));
		}
	}
}
