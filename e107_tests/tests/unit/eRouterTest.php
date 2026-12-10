<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

class eRouterTest extends \Test\Unit
{
	const RULES_ENDING_IN_AN_ASTERISK = "array('config' => array('format' => 'path'), 'rules' => array("
		. "'item/<id:[\\d]+>/*' => array('view/item'), "
		. "'only/<id:[\\d]+>/*' => array('view/only', 'allowVars' => array('colour')), "
		. "'none/<id:[\\d]+>/*' => array('view/none', 'allowVars' => false), "
		. "'fixed/<id:[\\d]+>/*' => array('view/fixed', 'defaultParams' => array('colour' => 'green')), "
		. "'page/<id:[\\d]+>/*' => array('view/page', 'urlSuffix' => '.html'), "
		. "'nulled/<id:[\\d]+>/*' => array('view/nulled', 'defaultParams' => array('colour' => null)), "
		. "'opt(/<page:[\\d]+>)?/*' => array('view/opt'), "
		. "'kind/<kind:[a-z]+>/*' => array('show/<kind>'), "
		. "'plain/<id:[\\d]+>' => array('view/plain')))";

	const REPORTED = 'eRouterTest reports ';

	const RULE_THAT_IS_THE_ASTERISK_ALONE = "array('config' => array('format' => 'path'), 'rules' => array('*' => array('view/any')))";


	/** @var string[] files this test wrote under the override folder, newest last */
	private $written = array();

	protected function _after()
	{
		foreach(array_reverse($this->written) as $file)
		{
			unlink($file);
			$dir = dirname($file);
			if(count(scandir($dir)) === 2)
			{
				rmdir($dir);
			}
		}
		$this->written = array();
	}

	/**
	 * news is a core URL module and also a bundled plugin folder, so the pass that
	 * drops overrides belonging to uninstalled plugins used to drop this one too.
	 */
	public function testAdminReadModulesKeepsAnOverrideForACoreModuleThatIsAlsoAPluginFolder()
	{
		$this->writeOverrideConfig('news', 'sef');

		$modules = eRouter::adminReadModules();

		self::assertContains('news', $modules['core']);
		self::assertContains('news', $modules['override']);

		$locations = eRouter::adminBuildLocations($modules);
		self::assertContains('override/sef', $locations['news']);
		self::assertNotContains('core/sef', $locations['news']);
	}

	public function testAdminReadModulesStillDropsAnOverrideForAnUninstalledPlugin()
	{
		$plugin = $this->anUninstalledPluginFolder();
		$this->writeOverrideConfig($plugin, 'sef');

		$modules = eRouter::adminReadModules();

		self::assertNotContains($plugin, $modules['plugin']);
		self::assertNotContains($plugin, $modules['override']);
	}

	public function testAdminReadModulesReadsOnlyTheRequestedType()
	{
		$modules = eRouter::adminReadModules('core');

		self::assertNotEmpty($modules['core']);
		self::assertSame(array(), $modules['plugin']);
		self::assertSame(array(), $modules['override']);
	}

	/**
	 * user.php reads its query string positionally as from.records.order, so a
	 * member-list URL that carries only the offset used to leave the record
	 * count at zero and the listing came back as LIMIT 0. It also hands the
	 * paging bar one URL carrying a token, so the token has to come back intact.
	 */
	public function testLegacyMemberListUrlCarriesEveryPagingComponent()
	{
		require_once e_CORE . 'url/user/url.php';
		$config = new core_user_url();

		self::assertSame('user.php?40.20.DESC', $config->create(array('profile', 'list'), array('page' => 40)));
		self::assertSame('user.php?40.5.ASC', $config->create(array('profile', 'list'), array('page' => 40, 'records' => 5, 'order' => 'ASC')));

		self::assertSame('user.php?--FROM--.20.DESC', $config->create(array('profile', 'list'), array('page' => '--FROM--')));
		self::assertSame('user.php', $config->create(array('profile', 'list'), array()));
	}

	/**
	 * A top replier whose account has gone carries a null id and a null name.
	 */
	public function testAProfileUrlForNobodyFallsBackToTheMemberList()
	{
		require_once e_CORE . 'url/user/url.php';
		$config = new core_user_url();

		$deleted = array('user_id' => null, 'user_name' => null, 'user_forums' => 9, 'percentage' => 9);

		self::assertSame('user.php', $config->create(array('profile', 'view'), $deleted));
		self::assertSame('user.php', $config->create(array('profile', 'edit'), $deleted));
		self::assertSame('user.php?id.7', $config->create(array('profile', 'view'), array('user_id' => 7, 'user_name' => 'replier')));
	}

	/**
	 * The SEF rule reaches user.php through the same positional query, built by
	 * {@see e_parse::simpleParse()} from the request parameters the rule allows.
	 */
	public function testSefMemberListRuleBuildsEveryPagingComponent()
	{
		require_once e_CORE . 'url/user/rewrite_url.php';
		$config = new core_user_rewrite_url();
		$rules = $config->config();
		$template = $rules['rules']['list']['legacyQuery'];
		$tp = e107::getParser();

		self::assertSame('40.5.ASC', $tp->simpleParse($template, new e_vars(array('page' => 40, 'records' => 5, 'order' => 'ASC')), '0'));
		self::assertSame('0.0.0', $tp->simpleParse($template, new e_vars(array()), '0'));
	}

	/**
	 * @param string $module
	 * @param string $profile
	 * @param string $config the PHP expression config() returns
	 * @param string $methods further methods of the config class, as PHP source
	 * @return void
	 */
	private function writeOverrideConfig($module, $profile, $config = 'array()', $methods = '')
	{
		$dir = e_CORE . 'override/url/' . $module;
		if(!is_dir($dir))
		{
			mkdir($dir, 0775, true);
		}

		$file = $dir . '/' . $profile . '_url.php';
		$class = eDispatcher::getConfigClassName($module, 'override/' . $profile);
		file_put_contents($file, "<?php\nclass {$class} extends eUrlConfig\n{\n\tpublic function config()\n\t{\n\t\treturn {$config};\n\t}\n{$methods}}\n");
		$this->written[] = $file;
	}

	/**
	 * @return string a bundled plugin folder that needs installing and is not installed
	 */
	private function anUninstalledPluginFolder()
	{
		foreach(e107::getFile()->get_dirs(e_PLUGIN) as $plugin)
		{
			if(is_readable(e_PLUGIN . $plugin . '/plugin.xml') && !e107::isInstalled($plugin))
			{
				return $plugin;
			}
		}

		self::markTestSkipped('every bundled plugin is installed');
	}

	/**
	 * @dataProvider addressesUnderARuleEndingInAnAsterisk
	 * @param string $address
	 */
	public function testARuleEndingInAnAsteriskRoutesAnAddressThatStopsAtItsMatchOrGoesOnPastIt($address)
	{
		$this->writeOverrideConfig('news', 'append', self::RULES_ENDING_IN_AN_ASTERISK);

		list($routed, $request) = $this->routeWith(array('news' => 'override/append'), array('route' => $address), function() {});

		self::assertTrue($routed);
		self::assertSame('news/view/item', $request->getRoute());
		self::assertSame(array('id' => '5'), $request->getRequestParams());
	}

	/**
	 * @return array
	 */
	public function addressesUnderARuleEndingInAnAsterisk()
	{
		return array(
			'stops at the match' => array('news/item/5'),
			'goes on with a name and a value' => array('news/item/5/colour/red'),
			'goes on with a name alone' => array('news/item/5/colour'),
			'goes on with two names and two values' => array('news/item/5/colour/red/size/big'),
		);
	}

	/**
	 * @dataProvider addressesThatGoOnPastARuleEndingInAnAsterisk
	 * @param string $address
	 * @param array $spare what the rest of the address adds to $_GET
	 * @param array $query what the query string had already put there
	 * @param array $params what the rule itself gives the request
	 * @param array $already what the request held before it was routed
	 */
	public function testTheRestOfAnAddressIsReadIntoGetAsAQueryStringWouldCarryItAndReplacesNothing($address, array $spare, array $query = array(), array $params = array('id' => '5'), array $already = array())
	{
		$this->writeOverrideConfig('news', 'append', self::RULES_ENDING_IN_AN_ASTERISK);
		$get = null;

		list($routed, $request) = $this->routeWith(array('news' => 'override/append'), $query, function(eRequest $request) use ($address, $already)
		{
			$request->setPathInfo($address);
			$request->setRequestParams($already);
		}, function() use (&$get)
		{
			$get = $_GET;
		});

		self::assertTrue($routed);
		self::assertSame($already + $params, $request->getRequestParams());
		self::assertSame($query + $spare, $get);
	}

	/**
	 * @return array
	 */
	public function addressesThatGoOnPastARuleEndingInAnAsterisk()
	{
		$token = array('e-token' => 'the-visitors-own');

		return array(
			'one pair' => array('news/item/5/colour/red', array('colour' => 'red')),
			'two pairs' => array('news/item/5/colour/red/size/big', array('colour' => 'red', 'size' => 'big')),
			'a value decoded once' => array('news/item/5/colour/a%20b%26c%3Dd%2Be/code/%2525', array('colour' => 'a b&c=d+e', 'code' => '%25')),
			'a value outside Latin' => array('news/item/5/colour/%D1%81%D0%B8%D0%BD%D0%B8%D0%B9', array('colour' => "\xD1\x81\xD0\xB8\xD0\xBD\xD0\xB8\xD0\xB9")),
			'the pairs come before the suffix' => array('news/page/5/colour/red.html', array('colour' => 'red')),
			'a name with no value is dropped' => array('news/item/5/colour/red/size', array('colour' => 'red')),
			'an empty value is dropped' => array('news/item/5/colour//size/big', array('size' => 'big')),
			'the first of a repeated name is kept' => array('news/item/5/colour/red/colour/blue', array('colour' => 'red')),
			'the rule\'s own parameter is kept' => array('news/item/5/id/abc', array()),
			'a parameter the pattern left unmatched is still the rule\'s' => array('news/opt/page/abc', array(), array(), array()),
			'a name the rule\'s route is built from' => array('news/kind/big/kind/small', array(), array(), array()),
			'a default of null is kept' => array('news/nulled/5/colour/red', array(), array(), array('colour' => null, 'id' => '5')),
			'a parameter the request already holds is kept' => array('news/item/5/colour/red', array(), array(), array('id' => '5'), array('colour' => 'blue')),
			'a default parameter is kept' => array('news/fixed/5/colour/red/size/big', array('size' => 'big'), array(), array('colour' => 'green', 'id' => '5')),
			'the query string wins' => array('news/item/5/colour/red/size/big', array('size' => 'big'), array('colour' => 'blue')),
			'the form token is never read from the address' => array('news/item/5/e-token/x', array()),
			'nor is it replaced' => array('news/item/5/e-token/x', array(), $token),
			'the router\'s own name is never read from the address' => array('news/item/5/route/news', array()),
			'array syntax with a key' => array('news/item/5/x%5Ba%5D/b', array()),
			'array syntax without a key' => array('news/item/5/x%5B%5D/b', array()),
			'a name repeated with array syntax' => array('news/item/5/x/1/x%5Ba%5D/b', array('x' => '1')),
			'a name that starts with an underscore' => array('news/item/5/_x/b', array()),
			'a name that starts with a digit' => array('news/item/5/1x/b', array()),
			'a name with a dot' => array('news/item/5/a.b/c', array()),
			'a name with a hyphen' => array('news/item/5/sort-by/date', array()),
			'a name with a NUL byte' => array('news/item/5/a%00b/c', array()),
			'an empty name is skipped with its value' => array('news/item/5//b/colour/red', array('colour' => 'red')),
			'a rest that does not start at a segment' => array('news/item/5abc/x', array()),
			'a list allows only its names' => array('news/only/5/colour/red/size/big', array('colour' => 'red')),
			'false allows none' => array('news/none/5/colour/red', array()),
			'nothing after the match' => array('news/item/5', array()),
		);
	}

	public function testAnAddressThatGoesOnPastARuleWithoutAnAsteriskStillDoesNotMatchIt()
	{
		$this->writeOverrideConfig('news', 'append', self::RULES_ENDING_IN_AN_ASTERISK);

		list(, $request, $get) = $this->routeWith(array('news' => 'override/append'), array(), function(eRequest $request)
		{
			$request->setPathInfo('news/plain/5/colour/red');
		});

		self::assertNotSame('news/view/plain', $request->getRoute());
		self::assertSame(array(), $get);
	}

	public function testARuleThatIsTheAsteriskAloneReadsTheWholeAddressBack()
	{
		$this->writeOverrideConfig('news', 'bare', self::RULE_THAT_IS_THE_ASTERISK_ALONE);

		list($routed, $request, $get) = $this->routeWith(array('news' => 'override/bare'), array(), function(eRequest $request)
		{
			$request->setPathInfo('news/colour/red/size/big');
		});

		self::assertTrue($routed);
		self::assertSame('news/view/any', $request->getRoute());
		self::assertSame(array(), $request->getRequestParams());
		self::assertSame(array('colour' => 'red', 'size' => 'big'), $get);
	}

	/**
	 * @dataProvider linksBuiltFromARuleEndingInAnAsterisk
	 * @param string $profile
	 * @param string $config
	 * @param string $route
	 * @param array $sent
	 * @param string $address what the link ends in
	 */
	public function testALinkBuiltFromARuleEndingInAnAsteriskIsReadBackWholeOnTheSameRouter($profile, $config, $route, array $sent, $address)
	{
		$this->writeOverrideConfig('news', $profile, $config);

		list($routed, $request, $get, $link) = $this->routeWith(array('news' => 'override/' . $profile), array(), function(eRequest $request, eRouter $router) use ($route, $sent)
		{
			$link = $router->assemble($route, $sent, array('amp' => '&'));
			list($path, $query) = explode('?', $link);
			parse_str($query, $_GET);
			$request->setPathInfo((string) substr($path, strlen($request->getBasePath())));

			return $link;
		});

		self::assertStringEndsWith($address, $link);
		self::assertTrue($routed);
		self::assertSame($route, $request->getRoute());
		ksort($sent);
		ksort($get);
		self::assertSame($sent, $get);
	}

	/**
	 * @return array
	 */
	public function linksBuiltFromARuleEndingInAnAsterisk()
	{
		$spare = array('colour' => 'a b&c=d%e+f', 'size' => "\xD1\x81\xD0\xB8\xD0\xBD\xD0\xB8\xD0\xB9", 'path' => 'a/b', 'sort-by' => 'date');
		$pairs = 'colour/a%20b%26c%3Dd%25e%2Bf/size/%D1%81%D0%B8%D0%BD%D0%B8%D0%B9';

		return array(
			'a parameter of its own and a suffix' => array('append', self::RULES_ENDING_IN_AN_ASTERISK, 'news/view/page', array('id' => '5') + $spare, 'news/page/5/' . $pairs . '.html?path=a%2Fb&sort-by=date'),
			'the asterisk alone' => array('bare', self::RULE_THAT_IS_THE_ASTERISK_ALONE, 'news/view/any', $spare, 'news/' . $pairs . '?path=a%2Fb&sort-by=date'),
		);
	}

	/**
	 * @dataProvider rulesThatAllowNoSpareParameter
	 * @param string $profile
	 * @param string $config
	 * @param string $route
	 * @param array $sent
	 * @param string $link what the link built from $sent ends in
	 * @param string $address
	 * @param array $get
	 */
	public function testARuleThatAllowsNoSpareParameterPutsNoneInItsAddressAndReadsNoneBack($profile, $config, $route, array $sent, $link, $address, array $get)
	{
		$this->writeOverrideConfig('news', $profile, $config);

		list(, , $read, $built) = $this->routeWith(array('news' => 'override/' . $profile), array(), function(eRequest $request, eRouter $router) use ($route, $sent, $address)
		{
			$request->setPathInfo($address);

			return $router->assemble($route, $sent, array('amp' => '&'));
		});

		self::assertStringEndsWith($link, $built);
		self::assertSame($get, $read);
	}

	/**
	 * @return array
	 */
	public function rulesThatAllowNoSpareParameter()
	{
		$module = "array('config' => array('format' => 'path', 'allowVars' => false), 'rules' => array('list/*' => array('view/list')))";

		return array(
			'the rule says so' => array('append', self::RULES_ENDING_IN_AN_ASTERISK, 'news/view/none', array('id' => 5, 'colour' => 'red'), '/news/none/5', 'news/none/5/colour/red', array('id' => '5')),
			'the module says so for a rule with no parameter of its own' => array('closed', $module, 'news/view/list', array('colour' => 'red'), '/news/list?colour=red', 'news/list/colour/red', array()),
		);
	}

	public function testAControllerTakesAValueFromTheRestOfAnAddressOnlyThroughItsFilter()
	{
		$this->writeOverrideConfig('news', 'append', self::RULES_ENDING_IN_AN_ASTERISK);

		list(, $request) = $this->routeWith(array('news' => 'override/append'), array(), function(eRequest $request)
		{
			$request->setPathInfo('news/item/5/colour/red/size/big/shape/round');
		}, function(eRequest $request)
		{
			require_once(__DIR__ . '/fixtures/SpareParameterControllerFixture.php');
			new SpareParameterControllerFixture($request, new eResponse());
		});

		self::assertSame(array('id' => '5', 'colour' => 'red'), $request->getRequestParams());
	}

	/**
	 * @dataProvider addressesUnderALegacyRuleEndingInAnAsterisk
	 * @param string $address
	 * @param array $params
	 * @param array $get
	 * @param string $legacyQuery what the legacy script reads as e_QUERY
	 * @param string $query the query string of the request
	 */
	public function testTheRestOfAnAddressReachesALegacyScriptOnlyAsAQueryStringValueWould($address, array $params, array $get, $legacyQuery, $query = '')
	{
		self::assertSame(array($params, $get, $legacyQuery, false), $this->routeInAChild($address, $query));
	}

	/**
	 * @return array
	 */
	public function addressesUnderALegacyRuleEndingInAnAsterisk()
	{
		$tag = array('tag' => 'php');

		return array(
			'the rule\'s own parameter fills the template' => array('news/extend/5/id/abc', array('id' => '5'), array('id' => '5'), 'extend.5'),
			'an allowed name fills the template stripped' => array('news/tag/php/page/1%26e-token%3Dx', $tag, array('page' => '1e-tokenx') + $tag, 'tag=php&page=1e-tokenx'),
			'a name the rule does not list fills nothing' => array('news/tag/php/size/1%26e-token%3Dx', $tag, $tag + array('page' => '0'), 'tag=php&page=0'),
			'a rule that lists no name fills nothing' => array('news/any/php/page/1%26e-token%3Dx', $tag, array('page' => '0') + $tag, 'tag=php&page=0'),
			'a marker is taken out of the address before it is read' => array('news/extend/5/col[en]our/red', array('id' => '5'), array('colour' => 'red', 'id' => '5'), 'extend.5', '[en]'),
			'a marker taken out of the address leaves a name that is still refused' => array('news/extend/5/e-to[en]ken/abc', array('id' => '5'), array('id' => '5'), 'extend.5', '[en]'),
			'a pair under a name the query string holds is dropped before its value is judged' => array('news/extend/5/colour/%3Cscript%3E', array('id' => '5'), array('colour' => 'blue', 'id' => '5'), 'extend.5', 'colour=blue'),
			'a callback copying one parameter into another is given none' => array('news/title/intro/id/5%26e-token%3Dx', array('name' => 'intro'), array('id' => '5&e-token=x', 'name' => 'intro'), 'extend.intro'),
		);
	}

	/**
	 * @dataProvider newsAddressesWhoseValueFillsTheLegacyQuery
	 * @param string $profile
	 * @param string $address
	 * @param array $get
	 * @param string $legacyQuery
	 */
	public function testAValueInANewsAddressReachesGetWholeAndAddsNoKeyOfItsOwn($profile, $address, array $get, $legacyQuery)
	{
		list(, $routedGet, $routedQuery) = $this->routeInAChild($address, '', $profile);

		self::assertSame(array($get, $legacyQuery), array($routedGet, $routedQuery));
	}

	public function testACharacterTheSiteReadsAsAQuerySeparatorStaysInsideANewsAddressValue()
	{
		list(, $get, $legacyQuery) = $this->routeInAChild('news/Tag/' . rawurlencode('a;b'), '', 'core/sef_full', '-d ' . escapeshellarg('arg_separator.input=&;'));

		self::assertSame(array(array('tag' => 'a;b', 'page' => '0'), 'tag=a%3Bb&page=0'), array($get, $legacyQuery));
	}

	/**
	 * @return array
	 */
	public function newsAddressesWhoseValueFillsTheLegacyQuery()
	{
		$value = rawurlencode('a&b=c');

		return array(
			'a tag under the full friendly profile' => array('core/sef_full', 'news/Tag/' . $value, array('tag' => 'a&b=c', 'page' => '0'), 'tag=a%26b%3Dc&page=0'),
			'a tag under the friendly profile' => array('core/sef', 'news/Tag/' . $value, array('tag' => 'a&b=c', 'page' => '0'), 'tag=a%26b%3Dc&page=0'),
			'a tag under the profile without ids' => array('core/sef_noid', 'news/tag/' . $value, array('tag' => 'a&b=c'), 'tag=a%26b%3Dc'),
			'an author under the profile without ids' => array('core/sef_noid', 'news/author/' . $value, array('author' => 'a&b=c', 'page' => '0'), 'author=a%26b%3Dc&page=0'),
		);
	}

	public function testALegacyModuleAControllerForwardsToKeepsTheRequestsOwnFormTokenInGet()
	{
		$php = self::newsRoutedBy('core/sef_full')
			. '$router = new eRouter(); $router->loadConfig(true); eRouter::clearCache(); '
			. '$_GET = array("e-token" => "carried", "q" => "visitor"); '
			. '$request = new eRequest(); $request->setRoute("news/list/tag")->setRequestParams(array("tag" => "x", "e-token" => "from the route")); '
			. 'eFront::instance()->setRequest($request)->setRouter($router); $router->checkLegacy($request); '
			. 'echo "\n' . self::REPORTED . '", json_encode($_GET), "\n";';
		list($output) = $this->runInBootedCliDefining(array('e_SINGLE_ENTRY' => true), $php, self::BUFFERED);

		self::assertSame(array('e-token' => 'carried', 'tag' => 'x', 'page' => '0'), self::reportedAfter($output, self::REPORTED, 'the child forwarding to news'));
	}

	/**
	 * @dataProvider valuesTheRequestFilterRefuses
	 * @param string $value
	 */
	public function testAValueTheRequestFilterRefusesInAQueryStringIsRefusedInTheRestOfAnAddress($value)
	{
		self::assertSame(array(400), $this->routeInAChild('news/extend/5/colour/' . rawurlencode($value)));
	}

	/**
	 * @return array
	 */
	public function valuesTheRequestFilterRefuses()
	{
		return array(
			'as a value of $_GET and in the query string' => array('<script>'),
			'as a value of $_GET alone' => array(base64_encode('<script>')),
		);
	}

	public function testOrdinaryTextTheRequestFilterAdmitsIsReadBack()
	{
		list($params, $get, $query) = $this->routeInAChild('news/extend/5/city/' . rawurlencode('Kansas City') . '/name/' . rawurlencode("O'Brien"));

		self::assertSame(array('id' => '5'), $params);
		self::assertSame(array('city' => 'Kansas City', 'name' => "O'Brien", 'id' => '5'), $get);
		self::assertSame('extend.5', $query);
	}

	/**
	 * @dataProvider restsOfAnAddressTheRulesPageReads
	 * @param string $rest
	 * @param array $get
	 */
	public function testThePageBehindARuleEndingInAnAsteriskIsGivenTheRestOfItsAddressInGet($rest, array $get)
	{
		$php = $this->legacyRulesInAChild() . "eRouter::clearCache(); register_shutdown_function(array('eRouter', 'clearCache')); "
			. 'require_once(' . var_export(APP_PATH . '/index.php', true) . ');';
		list($output) = $this->runInBootedCliDefining(array('e_SINGLE_ENTRY' => true), $php, self::BUFFERED, array('REQUEST_URI' => '/news/act/' . $rest, 'QUERY_STRING' => ''));

		self::assertSame(array(true, $get), self::reportedAfter($output, self::REPORTED, 'the child for /news/act/' . $rest));
	}

	/**
	 * @return array
	 */
	public function restsOfAnAddressTheRulesPageReads()
	{
		return array(
			'a spare parameter' => array('colour/red', array('colour' => 'red')),
			'the name of the form token' => array('e-token/x', array()),
		);
	}

	/**
	 * Routes $address through legacy rules in a child that boots as index.php does on a request for it, so that the router is what defines e_QUERY.
	 *
	 * @param string $address
	 * @param string $query the query string of the request
	 * @param string|null $newsProfile the core news URL profile to route by, such as core/sef_full; null for this test's own legacy rules
	 * @param string $ini extra php command-line arguments for the child
	 * @return array the request's parameters, $_GET, e_QUERY and the status answered when routing ran to its end, the status alone when it did not
	 */
	private function routeInAChild($address, $query = '', $newsProfile = null, $ini = '')
	{
		$php = '$routed = array(); '
			. 'register_shutdown_function(function() use (&$routed) { echo "\n' . self::REPORTED . '", json_encode(array_merge($routed, array(http_response_code()))), "\n"; }); '
			. 'parse_str($_SERVER["QUERY_STRING"], $_GET); '
			. ($newsProfile === null ? $this->legacyRulesInAChild() : self::newsRoutedBy($newsProfile))
			. '$router = new eRouter(); $router->loadConfig(true); eRouter::clearCache(); '
			. '$request = new eRequest(); $router->route($request); $request->populateRequestParams(); '
			. '$routed = array($request->getRequestParams(), $_GET, e_QUERY);';
		list($output) = $this->runInBootedCliDefining(array('e_SINGLE_ENTRY' => true), $php, trim(self::BUFFERED . ' ' . $ini), array('REQUEST_URI' => '/' . $address . '?' . $query, 'QUERY_STRING' => $query));

		return self::reportedAfter($output, self::REPORTED, 'the child for /' . $address);
	}

	/**
	 * Writes the legacy rules the children route by, and the page one of them includes, which reports whether its visitor is signed in and what $_GET holds.
	 *
	 * @return string the PHP that makes a child route news addresses by them
	 */
	private function legacyRulesInAChild()
	{
		$rules = "'extend/<id:[\\d]+>/*' => array('view/item', 'legacyQuery' => 'extend.{id}'), "
			. "'tag/<tag:[\\w]+>/*' => array('list/tag', 'allowVars' => array('page'), 'legacyQuery' => 'tag={tag}&page={page}'), "
			. "'any/<tag:[\\w]+>/*' => array('list/any', 'legacyQuery' => 'tag={tag}&page={page}'), "
			. "'title/<name:[\\w]+>/*' => array('view/title', 'legacyQuery' => 'extend.{name}', 'parseCallback' => 'nameFromId'), "
			. "'act/*' => array('view/act', 'legacy' => '{e_CORE}override/url/news/legacy_page.php')";
		$callback = "\tpublic function nameFromId(eRequest \$request)\n\t{\n\t\tif(\$request->isRequestParam('id')) \$request->setRequestParam('name', \$request->getRequestParam('id'));\n\t}\n";
		$this->writeOverrideConfig('news', 'legacy', "array('config' => array('format' => 'path', 'legacy' => '{e_BASE}news.php'), 'rules' => array({$rules}))", $callback);

		$page = e_CORE . 'override/url/news/legacy_page.php';
		file_put_contents($page, "<?php\necho \"\\n" . self::REPORTED . "\", json_encode(array(USER, \$_GET)), \"\\n\";\n");
		$this->written[] = $page;

		return self::newsRoutedBy('override/legacy');
	}

	/**
	 * @param string $profile a news URL profile, such as core/sef_full
	 * @return string the PHP that makes a child route news addresses by it
	 */
	private static function newsRoutedBy($profile)
	{
		return "e107::getConfig()->set('url_config', array('news' => " . var_export($profile, true) . ") + (array) e107::getPref('url_config')); ";
	}

	/**
	 * Routes a request under $urlConfig and hands back what reached $_GET, with the request's own parameters copied in as index.php copies them.
	 *
	 * @param array $urlConfig module => config location
	 * @param array $query what $_GET holds when routing starts
	 * @param callable $prepare given the request and the router before routing
	 * @param callable|null $dispatch given the request once it is routed, before its parameters are copied into $_GET
	 * @return array whether it routed, the request, $_GET afterwards, and what $prepare returned
	 */
	private function routeWith(array $urlConfig, array $query, $prepare, $dispatch = null)
	{
		$restoreUrlConfig = $this->withUrlConfig($urlConfig);
		$before = $_GET;
		$legacy = eFront::isLegacy();
		$_GET = $query;

		try
		{
			$request = new eRequest();
			$router = e107::getUrl()->front()->getRouter();
			$prepared = $prepare($request, $router);
			$routed = $router->route($request);
			if($dispatch !== null)
			{
				$dispatch($request);
			}
			$request->populateRequestParams();
			$get = $_GET;
		}
		finally
		{
			$_GET = $before;
			eFront::isLegacy($legacy);
			$restoreUrlConfig();
		}

		return array($routed, $request, $get, $prepared);
	}

	/**
	 * {@see eUrlRule::setData()} filters a rule definition through
	 * get_class_vars(), so a key the class has no property for is dropped
	 * without a word. Three core rules declared 'defaultVars' for years and the
	 * defaults never applied. Rule definitions only: the module-level config
	 * block reaches a rule through a different path, and #6028 covers that.
	 */
	public function testEveryCoreUrlRuleDeclaresOnlyKeysTheRuleObjectReads()
	{
		$known = array();
		$reflection = new ReflectionClass('eUrlRule');

		foreach($reflection->getProperties() as $property)
		{
			$known[] = $property->getName();
		}

		$inspected = 0;
		$unread = array();

		foreach(glob(e_CORE . 'url/*/*.php') as $file)
		{
			$module = basename(dirname($file));
			$class = 'core_' . $module . '_' . basename($file, '.php');

			require_once $file;
			self::assertTrue(class_exists($class), $file . ' declares ' . $class);

			$config = new $class();
			$definition = $config->config();

			foreach(varset($definition['rules'], array()) as $pattern => $rule)
			{
				$inspected++;

				if(!is_array($rule))
				{
					continue;
				}

				foreach(array_keys($rule) as $key)
				{
					if(is_int($key) || in_array($key, $known, true))
					{
						continue;
					}

					$unread[] = $module . '/' . basename($file) . " rule '" . $pattern . "' declares '" . $key . "'";
				}
			}
		}

		self::assertGreaterThan(10, $inspected, 'no core URL rules were inspected');
		self::assertSame(array(), $unread);
	}

	/**
	 * The front end compiles the URL config by one relative path and the admin area deletes it by another, as on a site; with opcache.enable_file_override, OPcache answers loadConfig()'s is_readable() for a script it holds.
	 */
	public function testClearCacheLeavesOpcacheNoCopyOfTheUrlConfig()
	{
		if(!function_exists('opcache_invalidate'))
		{
			self::markTestSkipped('OPcache is not loaded, so no compiled copy can outlive the file');
		}

		$dir = sys_get_temp_dir() . '/e107_url_' . uniqid('', true) . '/';
		mkdir($dir . 'url', 0777, true);
		mkdir($dir . 'admin');

		$php = "define('e107_INIT', true); define('e_CACHE_URL', '../url/'); ";
		$php .= "require '" . addslashes(e_HANDLER . 'core_functions.php') . "'; ";
		$php .= "require '" . addslashes(e_HANDLER . 'e107_class.php') . "'; ";
		$php .= "require '" . addslashes(e_HANDLER . 'application.php') . "'; ";
		$php .= "chdir('" . addslashes($dir) . "'); file_put_contents('url/config.php', '<?php return array();'); include './url/config.php'; ";
		$php .= "if(!opcache_is_script_cached('" . addslashes($dir) . "url/config.php')) { echo 'OPcache did not compile the config'; exit(1); } ";
		$php .= "chdir('admin'); eRouter::clearCache(); chdir('..'); var_export(is_readable('./url/config.php'));";

		try
		{
			list($output, $status) = $this->runInCli($php, '-d opcache.enable_cli=1 -d opcache.enable_file_override=1 -d opcache.validate_timestamps=0 -d opcache.file_update_protection=0');
		}
		finally
		{
			@unlink($dir . 'url/config.php');
			rmdir($dir . 'url');
			rmdir($dir . 'admin');
			rmdir($dir);
		}

		self::assertSame(0, $status, implode("\n", $output));
		self::assertSame(array('false'), $output, 'once clearCache() has deleted the URL config, nothing reports it readable, so the next request rebuilds it');
	}

	/**
	 * @dataProvider routeParametersThatAreLists
	 * @param array $parameter what PHP makes of a query such as route[]=x
	 * @param string $mainModule
	 * @param int $redirectOnError the "redirect on error" preference
	 */
	public function testARouteParameterThatIsAListIsRoutedToTheNotFoundRoute(array $parameter, $mainModule, $redirectOnError)
	{
		$restoreUrlConfig = $this->withUrlConfig(array('news' => 'core/sef'));
		$restorePrefs = $this->withCorePrefs(array('url_main_module' => $mainModule, 'url_error_redirect' => $redirectOnError));
		$redirection = e107::getRedirect();
		$redirects = array();
		e107::setRegistry('core/e107/singleton/redirection', $this->make('redirection', array(
			'redirect' => function ($url, $replace = true, $status = null) use (&$redirects)
			{
				$redirects[] = array($url, $status);
			},
		)));
		$query = $_GET;
		$legacy = eFront::isLegacy();
		$_GET = array('route' => $parameter, 'kept' => 'yes');
		eFront::isLegacy('news.php');

		try
		{
			$router = new eRouter();
			$request = new eRequest();
			$routed = $router->route($request);
			$left = $_GET;
			$legacyLeft = eFront::isLegacy();

			$_GET = array('route' => $parameter);
			$checked = new eRequest();
			$found = $router->route($checked, true);
		}
		finally
		{
			$_GET = $query;
			eFront::isLegacy($legacy);
			e107::setRegistry('core/e107/singleton/redirection', $redirection);
			$restorePrefs();
			$restoreUrlConfig();
		}

		self::assertSame($mainModule, $router->getMainModule());
		self::assertTrue($routed);
		self::assertTrue($request->routed);
		self::assertSame($router->notFoundRoute, $request->getRoute());
		self::assertSame(array($router->notFoundRoute), $request->getRouteHistory());
		self::assertSame(array('kept' => 'yes'), $left);
		self::assertSame('', $legacyLeft);
		self::assertFalse($found);
		self::assertTrue($checked->routed);
		self::assertSame(array(), $checked->getRouteHistory());
		self::assertCount($redirectOnError, $redirects);

		foreach($redirects as $redirect)
		{
			self::assertStringContainsString('system/error/404', $redirect[0]);
			self::assertStringContainsString('type=routeError', $redirect[0]);
			self::assertSame(404, $redirect[1]);
		}
	}

	/**
	 * @return array
	 */
	public function routeParametersThatAreLists()
	{
		return array(
			'route[]=x' => array(array('x'), '', 0),
			'route[]=' => array(array(''), '', 0),
			'route[a][b]=x' => array(array('a' => array('b' => 'x')), '', 0),
			'route[]=x on a site whose main module is news' => array(array('x'), 'news', 0),
			'route[]=x with the redirect on error preference on' => array(array('x'), '', 1),
		);
	}

}
