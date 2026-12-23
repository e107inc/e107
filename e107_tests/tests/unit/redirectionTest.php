<?php


class redirectionTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\CorePrefs;
	use \Test\Locales;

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

	/**
	 * A logout link now carries an e-token, so the query string it arrives on is
	 * no longer the bare word the exception list held.
	 */
	public function testSetPreviousUrlRefusesATokenisedLogout()
	{
		$stored = array();
		$recorder = function($name, $value) use (&$stored) { $stored[$name] = $value; };

		$rd = $this->make('redirection', array(
			'query_exceptions' => array('logout'),
			'setCookie' => $recorder,
		));

		$serverBackup = $_SERVER;

		try
		{
			$_SERVER['QUERY_STRING'] = 'logout';
			$rd->setPreviousUrl();
			self::assertSame(array(), $stored, 'a bare logout must not be stored as the previous URL');

			$_SERVER['QUERY_STRING'] = 'logout&e-token=abc123';
			$rd->setPreviousUrl();
			self::assertSame(array(), $stored, 'a tokenised logout must not be stored either');

			$_SERVER['QUERY_STRING'] = 'logoutlist';
			$rd->setPreviousUrl();
			self::assertArrayHasKey('_previousUrl', $stored, 'a query that merely begins with the word is not the exception');
		}
		finally
		{
			$_SERVER = $serverBackup;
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
		$constants = array('USER' => false, 'USERID' => 0, 'e_SINGLE_ENTRY' => true, 'e_LOGIN' => 'http://localhost'.$signIn);
		$php = "parse_str('".$query."', \$_GET); e107::getConfig()->set('membersonly_enabled', 1); fwrite(STDERR, '@@asked@@'); "
			."e107::getRedirect()->checkMembersOnly(); fwrite(STDERR, '@@open@@');";
		putenv('REQUEST_URI='.$asked);

		try
		{
			list($output) = $this->runInBootedCliDefining($constants, $php, self::buffered());
		}
		finally
		{
			putenv('REQUEST_URI');
		}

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
		$php = "e107::getConfig()->set('membersonly_enabled', 1)->set('membersonly_exceptions', array('guide', 'faqs', 'index.php'))"
			."->set('e_url_list', array('faqs' => 'faqs'))->set('url_disable_pathinfo', ".$friendly."); fwrite(STDERR, '@@asked@@'); e107::getRedirect()->checkMembersOnly(); fwrite(STDERR, '@@open@@');";

		putenv('REQUEST_URI='.$asked);

		try
		{
			list($output) = $this->runInBootedCliDefining(array('USER' => false, 'USERID' => 0, 'e_SINGLE_ENTRY' => true), $php, self::buffered());
		}
		finally
		{
			putenv('REQUEST_URI');
		}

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
		$php = "e107::getConfig()->set('membersonly_enabled', 1)->set('membersonly_exceptions', array('faqs/first', 'index.php'))"
			."->set('e_url_list', array('faqs' => 'faqs'))->set('url_disable_pathinfo', 1); fwrite(STDERR, '@@asked@@'); e107::getRedirect()->checkMembersOnly(); fwrite(STDERR, '@@open@@');";

		putenv('REQUEST_URI='.$asked);

		try
		{
			list($output) = $this->runInBootedCliDefining(array('USER' => false, 'USERID' => 0, 'e_SINGLE_ENTRY' => true), $php, self::buffered());
		}
		finally
		{
			putenv('REQUEST_URI');
		}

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
		$php = "\$_SERVER['HTTP_HOST'] = 'guide.example.org'; \$_SERVER['PHP_SELF'] = e_HTTP.'news.php'; "
			."e107::getConfig()->set('membersonly_enabled', 1)->set('membersonly_exceptions', array('".$exception."')); fwrite(STDERR, '@@asked@@'); e107::getRedirect()->checkMembersOnly(); fwrite(STDERR, '@@open@@');";

		list($output) = $this->runInBootedCliDefining(array('USER' => false, 'USERID' => 0, 'e_SELF' => 'http://guide.example.org/news.php', 'e_PAGE' => 'news.php'), $php, self::buffered());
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
		$restore = $this->withTurkishLocale(LC_CTYPE);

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
