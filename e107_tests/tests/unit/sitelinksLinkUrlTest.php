<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * e107::url() answers false for an e_url key the registry does not hold, and a
 * sitelink that names one still carries the URL it was saved with. The six call
 * sites reach that answer through {@see sitelinks::sefUrl()}.
 */
class sitelinksLinkUrlTest extends \Test\Unit
{
	use \Test\SitelinkRows;

	/**
	 * @var array every diagnostic the last quietly() raised
	 */
	private $diagnostics = array();

	/**
	 * A row of the shape plugin installation writes: a stored URL, plus the
	 * plugin and e_url key to prefer over it. Nothing registers 'myplugin'.
	 *
	 * @return array
	 */
	private static function pluginRow()
	{
		return self::linkRow(array(
			'link_name'   => 'My plugin file',
			'link_url'    => '{e_PLUGIN}myplugin/myfile.php',
			'link_owner'  => 'myplugin',
			'link_sefurl' => 'index',
		));
	}

	/**
	 * A heading: the sitelink with no URL at all that admins use as a divider.
	 *
	 * @return array
	 */
	private static function headingRow()
	{
		$row = self::pluginRow();

		$row['link_name']   = 'A heading';
		$row['link_url']    = '';
		$row['link_owner']  = '';
		$row['link_sefurl'] = '';

		return $row;
	}

	/**
	 * @param string $markup
	 * @return string the href the markup carries
	 */
	private static function href($markup)
	{
		self::assertSame(1, preg_match("/href='([^']*)'/", $markup, $matches),
			"the link has to be rendered with an href:\n".$markup);

		return $matches[1];
	}

	/**
	 * @param string $sef the route to register for myplugin/index
	 * @return array what {@see sitelinksLinkUrlTest::restoreRoutes()} puts back
	 */
	private static function registerRoute($sef)
	{
		$restore = array(e107::getRegistry('core/e107/addons/e_url'), e107::getPref('e_url_list'));

		e107::setRegistry('core/e107/addons/e_url', array('myplugin' => array('index' => array('sef' => $sef))));
		e107::getConfig()->set('e_url_list', array('myplugin' => 1));

		return $restore;
	}

	/**
	 * @param array $restore as returned by {@see sitelinksLinkUrlTest::registerRoute()}
	 * @return void
	 */
	private static function restoreRoutes($restore)
	{
		e107::setRegistry('core/e107/addons/e_url', $restore[0]);
		e107::getConfig()->set('e_url_list', $restore[1]);
	}

	/**
	 * Runs a renderer with the suite's error handler stood down, so what it
	 * raises is collected in {@see sitelinksLinkUrlTest::$diagnostics} instead
	 * of ending the test on the first one.
	 *
	 * @param callable $renderer
	 * @return mixed whatever the renderer returned
	 */
	private function quietly($renderer)
	{
		$this->diagnostics = array();
		$diagnostics = &$this->diagnostics;

		set_error_handler(function ($severity, $message) use (&$diagnostics)
		{
			$diagnostics[] = $message;

			return true;
		});

		try
		{
			return call_user_func($renderer);
		}
		finally
		{
			restore_error_handler();
		}
	}

	/**
	 * The suite's docroot raises cache diagnostics of its own, so only the
	 * offset reads under test can be asserted on.
	 *
	 * @return array
	 */
	private function offsetDiagnostics()
	{
		return array_values(preg_grep('/offset/i', $this->diagnostics));
	}

	public function testAnUnresolvedSefRouteKeepsTheStoredUrlInTheSitelinkHref()
	{
		$markup = self::makeLink(self::pluginRow());

		self::assertStringEndsWith('e107_plugins/myplugin/myfile.php', self::href($markup),
			"an e_url key the registry does not hold must not cost the link its stored URL:\n".$markup);
	}

	/**
	 * The half of the contract a fallback is most likely to break.
	 */
	public function testAResolvedSefRouteStillOutranksTheStoredUrl()
	{
		$restore = self::registerRoute('my/route');

		try
		{
			$markup = self::makeLink(self::pluginRow());
		}
		finally
		{
			self::restoreRoutes($restore);
		}

		self::assertStringEndsWith('my/route', self::href($markup),
			"a registered route still decides the href:\n".$markup);
		self::assertStringNotContainsString('myfile.php', $markup,
			"and the stored URL is only a fallback:\n".$markup);
	}

	public function testAnUnresolvedSefRouteStillMatchesTheActiveLink()
	{
		self::assertNotSame('', e_REQUEST_HTTP,
			'precondition: an empty request path matches an unresolved route by accident');

		$row = self::pluginRow();
		$old = e107::getRegistry('core/e107/navigation/active');

		e107::setRegistry('core/e107/navigation/active', 'myplugin/myfile.php');

		try
		{
			$active = e107::getNav()->isActive($row);
		}
		finally
		{
			e107::setRegistry('core/e107/navigation/active', $old);
		}

		self::assertTrue($active, 'the active check has to follow the URL the link will render');
	}

	public function testAnUnresolvedSefRouteKeepsTheStoredUrlInTheNavigationShortcode()
	{
		self::assertStringEndsWith('e107_plugins/myplugin/myfile.php', self::navigationUrl(self::pluginRow()),
			'the navigation shortcode has the same stored URL to fall back on');
	}

	public function testAHeadingRendersWithoutADiagnosticAndKeepsItsHref()
	{
		$row = self::headingRow();

		$markup = $this->quietly(function () use ($row)
		{
			return self::makeLink($row);
		});

		self::assertSame(array(), $this->offsetDiagnostics(),
			'reading the first character of an empty URL is a diagnostic on every supported PHP');
		self::assertSame(e_HTTP, self::href($markup),
			"a heading has pointed at the site root for as long as there have been headings:\n".$markup);
	}

	public function testTheNavigationShortcodeReadsAHeadingWithoutADiagnostic()
	{
		$row = self::headingRow();

		$this->quietly(function () use ($row)
		{
			return self::navigationUrl($row);
		});

		self::assertSame(array(), $this->offsetDiagnostics(),
			'reading the first character of an empty URL is a diagnostic on every supported PHP');
	}

	public function testAShortcodeInALinkAddressFillsInAsTextInTheNavigationShortcode()
	{
		$url = self::navigationUrl(self::linkRow(array('link_url' => 'http://example.com/{GLYPH=fa-star}')));

		self::assertFalse(strpbrk($url, "<>'\""), $url);
		self::assertStringStartsWith('http://example.com/&lt;i ', $url, 'the shortcode still fills in');
	}

	public function testAShortcodeInALinkAddressFillsInAsTextInTheLegacyRenderer()
	{
		$row = self::linkRow(array('link_url' => 'http://example.com/{GLYPH=fa-star}'));
		$markup = self::makeLink($row);
		$href = self::href($markup);

		self::assertStringStartsWith('http://example.com/&lt;i ', $href, 'the shortcode still fills in');
		self::assertStringEndsWith('&lt;/i&gt;', $href, 'the whole address stays inside the href: '.$markup);
		self::assertStringNotContainsString('<i ', $markup);
	}

	public function testALinkAddressHoldingAShortcodeKeepsTheEntitiesAlreadyInIt()
	{
		$row = self::linkRow(array('link_url' => 'http://example.com/?a=1&amp;b=2{GLYPH=fa-star}'));

		self::assertStringStartsWith('http://example.com/?a=1&amp;b=2&lt;i ', self::navigationUrl($row));
		self::assertStringStartsWith('http://example.com/?a=1&amp;b=2&lt;i ', self::href(self::makeLink($row)));
	}

	public function testAShortcodeInALinkAddressCannotPrintItsParametersElsewhere()
	{
		$sc = e107::getScBatch('navigation');
		$class = $sc->navClass;
		$row = self::linkRow(array('link_url' => 'http://example.com/{NAVIGATION: type=main&amp;class=x%27%20autofocus%20onfocus%3Dalert(1)%20x%3D%27}'));

		foreach(array('navigation shortcode' => 'navigationUrl', 'legacy renderer' => 'makeLink') as $renderer => $render)
		{
			try
			{
				$sc->navClass = $class;
				self::$render($row);
				$printed = $sc->navClass;
			}
			finally
			{
				$sc->navClass = $class;
			}

			self::assertNotSame($class, $printed, $renderer.': the navigation it names has to be rendered, or the row proves nothing');
			self::assertFalse(strpbrk($printed, "<>'\""), $renderer.': '.$printed);
		}
	}

	/**
	 * @param array $row a sitelink
	 * @return string what {NAV_LINK_URL} prints for it
	 */
	private static function navigationUrl(array $row)
	{
		$sc = e107::getScBatch('navigation');
		$sc->setVars($row);

		return (string) $sc->sc_nav_link_url();
	}

	public function testTheResolverAnswersAnEmptyStringWhenTheRouteIsUnknown()
	{
		self::assertSame('', sitelinks::sefUrl(self::pluginRow()),
			'e107::url() answers false for a key the registry does not hold, and every call site tests the answer with !empty()');
	}

	public function testTheResolverAnswersTheUrlWhenTheRouteResolves()
	{
		$restore = self::registerRoute('my/route');

		try
		{
			$sefUrl = sitelinks::sefUrl(self::pluginRow());
		}
		finally
		{
			self::restoreRoutes($restore);
		}

		self::assertSame(e_HTTP.'my/route', $sefUrl,
			'a registered route is the URL the six call sites are asking the resolver for');
	}

	public function testTheResolverAnswersAnEmptyStringForARowWithNoRoute()
	{
		self::assertSame('', sitelinks::sefUrl(self::headingRow()), 'a heading names no route to resolve');
	}

	public function testTheResolverReadsARowThatPredatesTheSefColumnsWithoutADiagnostic()
	{
		$row = self::headingRow();

		unset($row['link_owner'], $row['link_sefurl']);

		$sefUrl = $this->quietly(function () use ($row)
		{
			return sitelinks::sefUrl($row);
		});

		self::assertSame('', $sefUrl, 'a links row saved before these columns existed names no route either');
		self::assertSame(array(), $this->offsetDiagnostics(),
			'and the resolver has to reach for the two keys without assuming the row carries them');
	}

	public function testTheResolverAnswersAStringForALegacyCoreOwner()
	{
		$row = self::pluginRow();

		$row['link_owner']  = 'search';
		$row['link_sefurl'] = 'index';

		self::assertIsString(sitelinks::sefUrl($row),
			'e107::url() hands its third argument straight to eRouter::assemble() as $options for a legacy core owner, and array_merge() will not take null');
	}

	public function testTheResolverPassesItsOptionsToTheUrlBuilder()
	{
		$restore = self::registerRoute('my/route');

		try
		{
			$raw = sitelinks::sefUrl(self::pluginRow(), array('mode' => 'raw'));
		}
		finally
		{
			self::restoreRoutes($restore);
		}

		self::assertSame('my/route', $raw,
			"the admin list's read mode is the one caller whose options have to reach e107::url()");
	}
}
