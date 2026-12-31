<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

use e107\Reflection\ReflectionMethod;
use e107\Reflection\ReflectionProperty;

class e_urlTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\CorePrefs;

	/**
	 * Admin > Database > Preferences editor can delete url_config and url_aliases,
	 * and index.php runs e_url before anything else, so a missing preference used
	 * to take the front end down with array_keys() on null.
	 *
	 * Worth knowing when reaching for an acceptance test instead:
	 * {@see e_url::matchesFor()} guards the isLegacy() call with three
	 * short-circuiting conditions, so '/index.php' never reaches it and '/'
	 * reaches it only as the front page's address.
	 */
	public function testIsLegacyTreatsMissingLegacyPreferencesAsNoLegacyMappings()
	{
		$restore = $this->withCorePrefs(array('url_config' => null, 'url_aliases' => null));

		try
		{
			$isLegacy = new ReflectionMethod('e_url', 'isLegacy');
			self::assertFalse($isLegacy->invoke(new e_url(), 'news/list'));
		}
		finally
		{
			$restore();
		}
	}

	public function testIsLegacyStillRecognisesALegacyRequest()
	{
		$restore = $this->withCorePrefs(array('url_config' => array('news' => 'core/sef')));

		try
		{
			$isLegacy = new ReflectionMethod('e_url', 'isLegacy');
			self::assertTrue($isLegacy->invoke(new e_url(), 'news/list'));
		}
		finally
		{
			$restore();
		}
	}

	/**
	 * @dataProvider requestsUnderAWebPath
	 * @param string $webPath what e_HTTP holds
	 * @param string $requestUri what the server sets REQUEST_URI to; its part after the first "?" is the QUERY_STRING
	 * @param string $expected the path the routes are matched against
	 */
	public function testARouteIsMatchedAgainstTheRequestLessOnlyTheLeadingWebPath($webPath, $requestUri, $expected)
	{
		$marker = 'E_URL_REQUEST=';
		$parts = explode('?', $requestUri, 2);
		putenv('REQUEST_URI='.$requestUri);
		putenv('QUERY_STRING='.(isset($parts[1]) ? $parts[1] : ''));

		try
		{
			list($output) = $this->runInBootedCliDefining(array('e_HTTP' => $webPath),
				"echo \"\\n".$marker."\", json_encode((new e107\\Reflection\\ReflectionProperty('e_url', '_request'))->getValue(new e_url())), \"\\n\";",
				self::buffered());
		}
		finally
		{
			putenv('REQUEST_URI');
			putenv('QUERY_STRING');
		}

		self::assertSame($expected, self::reportedAfter($output, $marker, "the child for $requestUri under $webPath"));
	}

	/**
	 * @return array[] what {@see e_urlTest::testARouteIsMatchedAgainstTheRequestLessOnlyTheLeadingWebPath()} takes
	 */
	public function requestsUnderAWebPath()
	{
		return array(
			'the root, a route'                 => array('/', '/feed/news/rss/', 'feed/news/rss/'),
			'the root, the front page'          => array('/', '/', ''),
			'a folder, a route'                 => array('/sub/', '/sub/feed/news/rss/', 'feed/news/rss/'),
			'a folder, the front page'          => array('/sub/', '/sub/', ''),
			'a folder named again in the path'  => array('/sub/', '/sub/feed/sub/rss/', 'feed/sub/rss/'),
			'a folder named again in the query' => array('/sub/', '/sub/feed/news/rss/?from=/sub/', 'feed/news/rss/?from=/sub/'),
		);
	}

	/**
	 * A plugin's sitelink is routed by its e_url config rather than by the URL
	 * the installer stored, so a redirect naming a file that is not on disk
	 * ends at the site 404 and says so to nobody but a main admin.
	 */
	public function testEveryBundledUrlConfigRedirectsToAFileThatIsOnDisk()
	{
		$read = array();
		$missing = array();

		foreach(e107::getPlug()->getCorePluginList() as $plugin)
		{
			$addon = e_PLUGIN.$plugin.'/e_url.php';
			$class = $plugin.'_url';

			if(!is_readable($addon))
			{
				continue;
			}

			include_once($addon);

			if(!class_exists($class))
			{
				$missing[] = $plugin.'/e_url.php declares no '.$class;
				continue;
			}

			$config = call_user_func(array(new $class, 'config'));

			foreach((array) $config as $key => $route)
			{
				if(empty($route['regex']))
				{
					continue;
				}

				$target = empty($route['redirect']) ? null : $this->redirectTarget($route['redirect']);

				if($target === null)
				{
					continue;
				}

				$read[] = $plugin.' ['.$key.']';

				if(!is_file($target) || !e_file::isSitePhpFile($target, e_ROOT))
				{
					$missing[] = $plugin.' ['.$key.'] '.$route['redirect'].' => '.$target;
				}
			}
		}

		sort($missing);

		self::assertContains('_blank [index]', $read, 'The route this test was written for was not read, '
			. 'so a green result here would mean nothing.');
		self::assertSame(array(), $missing, 'These bundled e_url entries do not resolve to a PHP file in the site, '
			. 'so e_url::run() drops through to the site 404 for the routes they own.');
	}

	/**
	 * A controllers/ folder registers its plugin as a URL module on the folder
	 * alone, so {@see e_url::run()} hands the request to the old router rather
	 * than matching the plugin's own e_url.php rules, and a module with no index
	 * controller to dispatch redirects the visitor to admin.php. The other half
	 * of that registration, a url/url.php, is not walked here because reading
	 * its path defines e_CURRENT_PLUGIN for the rest of the process.
	 */
	public function testEveryBundledControllersFolderCanDispatchAnIndexController()
	{
		$dispatcher = new eDispatcher();
		$read = array();
		$undispatchable = array();

		foreach(e107::getPlug()->getDetected() as $plugin)
		{
			if(!is_dir(eDispatcher::getDispatchLocationPath('plugin', $plugin)))
			{
				continue;
			}

			$read[] = $plugin;

			if(!$dispatcher->isDispatchableModule($plugin, 'index', 'plugin'))
			{
				$undispatchable[] = $plugin;
			}
		}

		self::assertContains('gallery', $read, 'No bundled controllers/ folder was read, '
			. 'so a green result here would mean nothing.');
		self::assertSame(array(), $undispatchable, 'These bundled plugins register as URL modules '
			. 'on their controllers/ folder, which shadows their e_url.php rules, and then hold no '
			. 'index controller to dispatch, so the front end redirects to admin.php.');
	}

	/**
	 * @param string $redirect an e_url config 'redirect' value
	 * @return string|null what {@see e_url::run()} passes to file_exists() for an
	 *                     empty capture, or null when a backreference picks the file
	 */
	private function redirectTarget($redirect)
	{
		$parts = explode('?', e107::getParser()->replaceConstants($redirect), 2);
		$path = preg_replace('/\$\d+$/', '', $parts[0]);

		return strpos($path, '$') === false ? $path : null;
	}

	/**
	 * A route rewrites the address after class2.php has judged its e-token, so it may pass a token on only if the request carried it.
	 */
	public function testARouteHandsOverOnlyTheTokenTheRequestCarried()
	{
		self::assertSame(array('a' => '1'), $this->routedGet('probe/a=1', array()), 'no token');
		self::assertSame(array('e-token' => 'carried', 'a' => '1'), $this->routedGet('probe/a=1&e-token=carried', array('e-token' => 'carried')), 'the carried token');
		self::assertSame(array(), $this->routedGet('probe/a=1&e-token=routed', array()), 'a token only the route has');
		self::assertSame(array('e-token' => 'carried'), $this->routedGet('probe/a=1&e-token=routed', array('e-token' => 'carried')), 'a token other than the carried one');
		self::assertSame(array(), $this->routedGet('probe/a=1&amp;e-token=routed', array()), 'a token the page reads behind &amp;');
		self::assertSame(array('e-token' => 'carried'), $this->routedGet('probe/a=1&e-token=routed&amp;e-token=carried', array('e-token' => 'carried')), 'a token only parse_str() reads, ahead of the carried one');
	}

	/**
	 * Contact, RSS and the forum index route to a page with no query string, which must reach the page without a warning.
	 */
	public function testARouteWhoseTargetHasNoQueryStringRaisesNoWarning()
	{
		self::assertSame(array(), $this->routedGet('probe/', array(), '{e_PLUGIN}routeprobe/absent.php'));
	}

	/**
	 * With no address, the front page is the request {@see e_url::run()} routes, and a route includes no file outside the site, whatever the front page holds ahead of the route.
	 */
	public function testARouteIncludesNoFileOutsideTheSiteThatTheFrontPageNames()
	{
		$ahead = sys_get_temp_dir().'/e107_url_ahead_'.getmypid().'/';
		mkdir($ahead.'routeprobe', 0755, true);
		file_put_contents($ahead.'routeprobe/page.php', '');

		try
		{
			$routed = $this->route('', array(), array('probe' => array('regex' => 'probe/(\d+)', 'redirect' => 'routeprobe/page.php?id=$1')),
				array('frontpage' => array('all' => $ahead.'probe/1')));
		}
		finally
		{
			unlink($ahead.'routeprobe/page.php');
			rmdir($ahead.'routeprobe');
			rmdir($ahead);
		}

		self::assertNull($routed['include'], 'The route included a file outside the site that the front page named.');
		self::assertSame(array(), $routed['raised'], 'Routing the front page raised these.');
	}

	/**
	 * @return array $_GET after {@see e_url::run()} has routed $request to $redirect, a page that is not on disk, from $carried, failing the test on any error raised on the way
	 */
	private function routedGet($request, array $carried, $redirect = '{e_PLUGIN}routeprobe/absent.php?$1')
	{
		$routed = $this->route($request, $carried, array('probe' => array('regex' => '^probe/(.*)', 'redirect' => $redirect)));

		self::assertSame(array(), $routed['raised'], 'Routing '.$request.' to '.$redirect.' raised these.');

		return $routed['get'];
	}

	public function testAnAddressWithAQueryStringReachesTheRouteForItsPath()
	{
		$routed = $this->route('probe?foo=1', array('foo' => '1'), array(
			'path' => array('regex' => '^probe\/?$', 'redirect' => APP_PATH.'/page.php'),
		));

		self::assertSame(array('routed' => true, 'include' => APP_PATH.'/page.php', 'query' => 'foo=1', 'get' => array('foo' => '1'), 'raised' => array()), $routed);
	}

	/**
	 * The request arrives as {@see e107::set_urls()} leaves e_REQUEST_URI.
	 *
	 * @dataProvider routesThatHandTheRequestsQueryOn
	 * @param string $beforeQuery the address less the site's web path, up to and including the "?" of its query string
	 * @param string $regex the route's pattern
	 * @param string $redirectQuery what the route's redirect appends to the page's path
	 */
	public function testTheRequestsQueryReachesThePageWithItsBracketsEncoded($beforeQuery, $regex, $redirectQuery)
	{
		$routes = array('probe' => array('regex' => $regex, 'redirect' => APP_PATH.'/page.php'.$redirectQuery));
		$get = array('q' => '{e_SYSTEM}<b>');
		$encoded = 'q=%7Be_SYSTEM%7D%3Cb%3E';
		$request = e107::encodeRequestUrl($beforeQuery.'q='.$get['q']);
		$matched = $this->route($request, $get, $routes, array(), array('matchRoute'));
		$routed = $this->route($request, $get, $routes);

		self::assertSame($encoded, $matched['routed']['query']);
		self::assertSame(array('routed' => true, 'include' => APP_PATH.'/page.php', 'query' => $encoded, 'get' => $get, 'raised' => array()), $routed);
	}

	/**
	 * @return array[] what {@see e_urlTest::testTheRequestsQueryReachesThePageWithItsBracketsEncoded()} takes
	 */
	public function routesThatHandTheRequestsQueryOn()
	{
		return array(
			'a route for the path alone'          => array('probe?', '^probe\/?$', ''),
			'a route that captures the query too' => array('probe/?', '^probe\/?(.*)$', '$1'),
		);
	}

	/**
	 * @dataProvider callsThatRoute
	 * @param string[] $calls
	 */
	public function testARetriedRouteHandsThePageItsOwnQueryAndTheRequestsInEQuery(array $calls)
	{
		$routed = $this->route('probe?news.2', array('news_2' => ''), array(
			'path' => array('regex' => '^probe\/?$', 'redirect' => APP_PATH.'/page.php?from=route'),
		), array(), $calls);

		self::assertSame(array('routed' => true, 'include' => APP_PATH.'/page.php', 'query' => 'from=route&news.2', 'get' => array('news_2' => '', 'from' => 'route'), 'raised' => array()), $routed);
	}

	/**
	 * class2.php asks {@see e_url::matchRoute()} before index.php runs the route, which must route as it would have alone.
	 */
	public function callsThatRoute()
	{
		return array(
			'run alone'                     => array(array('run')),
			'run once matchRoute has asked' => array(array('matchRoute', 'run')),
		);
	}

	public function testARouteWhosePatternReadsTheQueryStringStillWins()
	{
		$routed = $this->route('probe?id=2', array('id' => '2'), array(
			'path'  => array('regex' => '^probe\/?$', 'redirect' => APP_PATH.'/page.php'),
			'query' => array('regex' => '^probe\?id=(\d+)$', 'redirect' => APP_PATH.'/news.php?item=$1'),
		));

		self::assertSame(array('routed' => true, 'include' => APP_PATH.'/news.php', 'query' => 'item=2', 'get' => array('id' => '2', 'item' => '2'), 'raised' => array()), $routed);
	}

	public function testAMatchTheTokenGuardRefusesIsNotRetriedAgainstThePath()
	{
		$routed = $this->route('probe?id=2', array('id' => '2'), array(
			'path'  => array('regex' => '^probe\/?$', 'redirect' => APP_PATH.'/page.php'),
			'query' => array('regex' => '^probe\?id=(\d+)$', 'redirect' => APP_PATH.'/news.php?item=$1&e-token=routed'),
		));

		self::assertSame(array('routed' => false, 'include' => null, 'query' => null, 'get' => array('id' => '2'), 'raised' => array()), $routed);
	}

	public function testAMatchWhosePageIsMissingIsNotRetriedAgainstThePath()
	{
		$routed = $this->route('probe?id=2', array('id' => '2'), array(
			'path'  => array('regex' => '^probe\/?$', 'redirect' => APP_PATH.'/page.php'),
			'query' => array('regex' => '^probe\?id=(\d+)$', 'redirect' => '{e_PLUGIN}routeprobe/absent.php?item=$1'),
		));

		self::assertSame(array('routed' => false, 'include' => null, 'query' => null, 'get' => array('id' => '2', 'item' => '2'), 'raised' => array()), $routed);
	}

	public function testTheFrontPagesOwnQueryStringIsNotRetriedAgainstItsPath()
	{
		$routed = $this->route('', array(), array(
			'path' => array('regex' => '^probe\/?$', 'redirect' => APP_PATH.'/page.php'),
		), array('frontpage' => array('all' => 'probe?cat=1')));

		self::assertSame(array('routed' => false, 'include' => null, 'query' => null, 'get' => array(), 'raised' => array()), $routed);
	}

	public function testAnAddressWithNoPathOrTheIndexPathIsNotRetried()
	{
		$routes = array(
			'home'  => array('regex' => '^$', 'redirect' => APP_PATH.'/page.php'),
			'index' => array('regex' => '^index\.php$', 'redirect' => APP_PATH.'/page.php'),
		);

		foreach(array('?foo=1', 'index.php?foo=1') as $request)
		{
			self::assertSame(array('routed' => false, 'include' => null, 'query' => null, 'get' => array('foo' => '1'), 'raised' => array()), $this->route($request, array('foo' => '1'), $routes), $request);
		}
	}

	public function testALegacyAddressIsLeftToTheLegacyRouterWithOrWithoutAQueryString()
	{
		foreach(array('probe' => array(), 'probe?foo=1' => array('foo' => '1')) as $request => $get)
		{
			$routed = $this->route($request, $get, array(
				'path' => array('regex' => '^probe\/?$', 'redirect' => APP_PATH.'/page.php'),
			), array('url_config' => array('probe' => 'core/sef')));

			self::assertSame(array('routed' => false, 'include' => null, 'query' => null, 'get' => $get, 'raised' => array()), $routed, $request);
		}
	}

	public function testAnAddressNoRouteMatchesIsLeftToTheLegacyRouter()
	{
		$routed = $this->route('elsewhere?foo=1', array('foo' => '1'), array(
			'path' => array('regex' => '^probe\/?$', 'redirect' => APP_PATH.'/page.php'),
		));

		self::assertSame(array('routed' => false, 'include' => null, 'query' => null, 'get' => array('foo' => '1'), 'raised' => array()), $routed);
	}

	public function testTheRetryStillRefusesATokenTheRequestDidNotCarry()
	{
		$routed = $this->route('probe?foo=1', array('foo' => '1'), array(
			'path' => array('regex' => '^probe\/?$', 'redirect' => APP_PATH.'/page.php?e-token=routed'),
		));

		self::assertSame(array('routed' => false, 'include' => null, 'query' => null, 'get' => array('foo' => '1'), 'raised' => array()), $routed);
	}

	public function testTheRetryRefusesATokenOnlyTheAddressCarries()
	{
		$routes = array(
			'path' => array('regex' => '^probe\/?$', 'redirect' => APP_PATH.'/page.php'),
		);

		foreach(array('probe?e-token=forged' => array(), 'probe?a=1&amp;e-token=forged' => array('a' => '1', 'amp;e-token' => 'forged')) as $request => $get)
		{
			self::assertSame(array('routed' => false, 'include' => null, 'query' => null, 'get' => $get, 'raised' => array()), $this->route($request, $get, $routes), $request);
		}
	}

	/**
	 * class2.php asks which route a request takes before it counts the visit, so the answer may not route the request.
	 */
	public function testMatchRouteNamesTheRouteTheRetryFindsWithoutRoutingTheRequest()
	{
		$matched = $this->route('probe?news.2', array('news_2' => ''), array(
			'path' => array('alias' => 'probe', 'regex' => '^{alias}\/?$', 'redirect' => APP_PATH.'/page.php?from=route', 'noOnline' => true),
		), array(), array('matchRoute'));

		self::assertSame(array(
			'routed'  => array(
				'plug'   => 'routeprobe',
				'key'    => 'path',
				'config' => array('alias' => 'probe', 'regex' => '^probe\/?$', 'redirect' => APP_PATH.'/page.php?from=route', 'noOnline' => true),
				'file'   => APP_PATH.'/page.php',
				'query'  => 'from=route&news.2',
				'get'    => array('from' => 'route'),
			),
			'include' => null,
			'query'   => null,
			'get'     => array('news_2' => ''),
			'raised'  => array(),
		), $matched);
	}

	/**
	 * The child is a main admin, who sees run()'s SEF Debug Info for a missing page; class2.php's question must print nothing.
	 */
	public function testMatchRouteNamesNoRouteWhosePageIsMissingAndPrintsNothing()
	{
		$routes = array(
			'path' => array('regex' => '^probe\/?$', 'redirect' => '{e_PLUGIN}routeprobe/absent.php'),
		);

		$matched = $this->route('probe', array(), $routes, array(), array('matchRoute'), $printedByMatchRoute);
		$this->route('probe', array(), $routes, array(), array('run'), $printedByRun);

		self::assertSame(array('routed' => null, 'include' => null, 'query' => null, 'get' => array(), 'raised' => array()), $matched);
		self::assertSame('', $printedByMatchRoute);
		self::assertStringContainsString('SEF Debug Info', $printedByRun);
	}

	/**
	 * Calls {@see e_url::run()}, or the methods named, in a booted single-entry child, which may define the constants a route that sets its page defines.
	 *
	 * @param string $request the address less the site's web path, as the router reads it
	 * @param array<string, string> $get the request's own query string, as $_GET holds it
	 * @param array<string, array<string, string|bool>> $routes route key => regex, redirect and any other key, all of one enabled plugin
	 * @param array<string, mixed> $prefs core preferences over the defaults here, which enable that plugin and map nothing to the legacy router
	 * @param string[] $calls the e_url methods called in turn on one instance
	 * @param string|null $printed set to what the calls printed
	 * @return array<string, mixed> what the last call returned, the page set, e_QUERY, $_GET afterwards and every error raised on the way
	 */
	private function route($request, array $get, array $routes, array $prefs = array(), array $calls = array('run'), &$printed = null)
	{
		$prefs += array('url_config' => array(), 'url_aliases' => array(), 'e_url_alias' => array(), 'e_url_list' => array('routeprobe' => 1));
		$marker = 'E_URL_ROUTED=';

		$php = "foreach(".var_export($prefs, true)." as \$pref => \$value) { e107::getConfig()->set(\$pref, \$value); } ";
		$php .= "\$url = new e_url(); ";
		$php .= "(new e107\\Reflection\\ReflectionProperty('e_url', '_request'))->setValue(\$url, ".var_export($request, true)."); ";
		$php .= "(new e107\\Reflection\\ReflectionProperty('e_url', '_config'))->setValue(\$url, array('routeprobe' => ".var_export($routes, true).")); ";
		$php .= "\$_GET = ".var_export($get, true)."; ";
		$php .= "\$raised = array(); ";
		$php .= "set_error_handler(function (\$severity, \$message) use (&\$raised) { \$raised[] = \$message; return true; }); ";
		$php .= "ob_start(); ";
		$php .= "foreach(".var_export($calls, true)." as \$call) { \$routed = \$url->\$call(); } ";
		$php .= "\$printed = ob_get_clean(); ";
		$php .= "restore_error_handler(); ";
		$php .= "echo \"\\n".$marker."\", json_encode(array('routed' => \$routed, 'include' => \$url->getInclude(), 'query' => defined('e_QUERY') ? e_QUERY : null, 'get' => \$_GET, 'raised' => \$raised, 'printed' => \$printed)), \"\\n\"; ";

		list($output) = $this->runInBootedCliDefining(array('e_SINGLE_ENTRY' => true), $php, self::buffered());

		$reported = self::reportedAfter($output, $marker, 'the child routing '.$request);
		$printed = $reported['printed'];
		unset($reported['printed']);

		return $reported;
	}
}
