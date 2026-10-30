<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The site address redirect's debug lines print the destination as text, since it carries the request's address.
 */
class redirectDebugOutputTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\CorePrefs;

	const QUERY = 'q="><b>probe</b>';

	const ENCODED = 'q=&quot;&gt;&lt;b&gt;probe&lt;/b&gt;';

	/**
	 * @dataProvider siteAddressRedirects
	 * @param array $prefs core preferences the child boots with
	 * @param array $constants defined before the child boots
	 * @param array $env the request the child is given, as CGI variables
	 * @param string $line the debug line it prints
	 */
	public function testTheSiteAddressRedirectPrintsTheDestinationAsText(array $prefs, array $constants, array $env, $line)
	{
		$restoreStored = $this->keepStoredCorePrefs();
		$restoreLoaded = $this->withCorePrefs($prefs);
		e107::getConfig()->save(false, true, false);

		foreach($env as $name => $value)
		{
			putenv($name . '=' . $value);
		}

		try
		{
			list($output) = $this->runInBootedCliDefining($constants + array('e_DEBUG' => true), '');
		}
		finally
		{
			foreach($env as $name => $value)
			{
				putenv($name);
			}

			$restoreLoaded();
			$restoreStored();
		}

		$printed = implode("\n", $output);

		$this->assertStringContainsString($line, $printed);
		$this->assertStringNotContainsString('<b>probe</b>', $printed);
	}

	/**
	 * @return array the redirect to the bare domain on a site with language subdomains, and the redirect to the site's own address, whose query string the single entry point leaves as the request sent it
	 */
	public function siteAddressRedirects()
	{
		$site = array('redirectsiteurl' => 1, 'siteurl' => 'http://example.com/');

		return array(
			'from www, on a site with language subdomains (the sink, given its address)' => array(
				$site + array('multilanguage_subdomain' => 1),
				array('e_REQUEST_URL' => 'http://www.example.com/?' . self::QUERY),
				array(),
				'Redirecting to location: http://example.com/?' . self::ENCODED,
			),
			'from another host (the sinks, given the domain and subdomain)' => array(
				$site + array('multilanguage_subdomain' => 0),
				array('e_DOMAIN' => 'example.org<b>probe</b>', 'e_SUBDOMAIN' => 'fr<b>probe</b>', 'e_SINGLE_ENTRY' => true),
				array('QUERY_STRING' => self::QUERY),
				"Redirecting to: <a href='http://example.com?" . self::ENCODED . "'>",
			),
		);
	}
}
