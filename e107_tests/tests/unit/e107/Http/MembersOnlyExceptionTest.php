<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\Http;

/**
 * What one line of the members-only exceptions opens on a site at the root of example.org.
 */
class MembersOnlyExceptionTest extends \Codeception\Test\Unit
{
	use \Test\CorePrefs;

	/** @var callable */
	private $restorePrefs;

	protected function _before()
	{
		$this->restorePrefs = $this->withCorePrefs(array(
			'siteurl'                 => 'http://example.org/',
			'trusted_hosts'           => 'trusted.example',
			'multilanguage_subdomain' => 'languages.example',
			'multilanguage_domain'    => array('French' => 'exemple.example'),
		));
	}

	protected function _after()
	{
		call_user_func($this->restorePrefs);
	}

	/**
	 * @dataProvider pagesALineOpens
	 * @param string $line
	 * @param string $kind
	 * @param string $path
	 * @param string $origin
	 */
	public function testALineOpensThePageItNames($line, $kind, $path, $origin = 'http://example.org')
	{
		$exception = new MembersOnlyException($line);

		self::assertTrue($exception->covers(new ServedPage($origin, $kind, $path)));
	}

	/**
	 * @return array[]
	 */
	public static function pagesALineOpens()
	{
		return array(
			'a script'                                    => array('contact.php', 'script', 'contact.php'),
			'a script after a slash'                      => array('/contact.php', 'script', 'contact.php'),
			'a script and the end of a line'              => array("contact.php\r", 'script', 'contact.php'),
			'a script in a plugin folder'                 => array('forum.php', 'script', 'e107_plugins/forum/forum.php'),
			'a plugin folder'                             => array('e107_plugins/forum/', 'script', 'e107_plugins/forum/forum_viewforum.php'),
			'the beginning of script names'               => array('forum_view', 'script', 'e107_plugins/forum/forum_viewtopic.php'),
			'a script by a full address'                  => array('https://example.org/contact.php', 'script', 'contact.php'),
			'a script by a full address with www.'        => array('http://www.example.org/contact.php', 'script', 'contact.php'),
			'a script by a known name without a scheme'   => array('example.org/contact.php', 'script', 'contact.php'),
			'a script by a name the settings do not have' => array('https://other.test/contact.php', 'script', 'contact.php', 'other.test'),
			'a name and its port'                         => array('https://other.test:8443/contact.php', 'script', 'contact.php', 'other.test:8443'),
			'a friendly address'                          => array('guide', 'address', 'guide'),
			'a friendly address and what is below it'     => array('guide', 'address', 'guide/chapter/1'),
			'a friendly address with an ending'           => array('guide', 'address', 'guide.html'),
			'a friendly address without its last slash'   => array('guide/', 'address', 'guide'),
			'a friendly address after index.php'          => array('index.php/guide', 'address', 'guide'),
			'a friendly address in percent-encoding'      => array('caf%C3%A9', 'address', "caf\xC3\xA9/menu"),
			'the beginning of a name up to a hyphen'      => array('guide/part-', 'address', 'guide/part-one'),
			'a page by its name'                          => array('privacy-policy', 'item', 'page/8/privacy-policy'),
			'a page by the beginning of its address'      => array('page/8', 'item', 'page/8/privacy-policy'),
			'a page by its address in capitals'           => array('Page/8/Privacy-Policy', 'item', 'page/8/privacy-policy'),
			'every page'                                  => array('page', 'item', 'page/8/privacy-policy'),
			'the front page by index.php'                 => array('index.php', 'front', ''),
			'the front page by /index.php'                => array('/index.php', 'front', ''),
			'the front page by a slash'                   => array('/', 'front', ''),
			'the front page by a full address'            => array('http://example.org/index.php', 'front', ''),
			'the return from a social sign-in by index.php' => array('index.php', 'front', 'system/xup/login'),
			'the return from a social sign-in by its address' => array('system/xup/login', 'front', 'system/xup/login'),
			'the return from a social sign-in by its folder' => array('/index.php/system/', 'front', 'system/xup/login'),
			'everything under a name of the site'         => array('docs.example.org', 'other', '', 'docs.example.org'),
			'everything under a name and its scheme'      => array('https://docs.example.org/', 'script', 'news.php', 'https://docs.example.org'),
			'everything under a name and its port'        => array('//docs.example.org:8443', 'script', 'news.php', 'http://docs.example.org:8443'),
			'everything under a name with www.'           => array('docs.example.org', 'script', 'news.php', 'http://www.docs.example.org'),
			'everything under a name on another port'     => array('http://example.org', 'other', '', 'http://example.org:8080'),
			'everything under a trusted name'             => array('trusted.example', 'address', 'news', 'trusted.example'),
			'everything under a language subdomain'       => array('french.languages.example', 'address', 'news', 'french.languages.example'),
			'everything under a language domain'          => array('exemple.example', 'address', 'news', 'exemple.example'),
		);
	}

	/**
	 * @dataProvider pagesALineLeavesClosed
	 * @param string $line
	 * @param string $kind
	 * @param string $path
	 * @param string $origin
	 */
	public function testALineLeavesEveryOtherPageClosed($line, $kind, $path, $origin = 'http://example.org')
	{
		$exception = new MembersOnlyException($line);

		self::assertFalse($exception->covers(new ServedPage($origin, $kind, $path)));
	}

	/**
	 * @return array[]
	 */
	public static function pagesALineLeavesClosed()
	{
		return array(
			'an empty line'                                   => array('', 'address', 'news'),
			'a word in the name of the site'                  => array('guide', 'script', 'news.php', 'guide.example.org'),
			'a script name further along a friendly address'  => array('contact.php', 'address', 'news/contact.php'),
			'the beginning of a word'                         => array('page/1', 'address', 'page/11'),
			'the beginning of a page number'                  => array('page/1', 'item', 'page/11/closed'),
			'half of a page name'                             => array('policy', 'item', 'page/8/privacy-policy'),
			'one letter in a friendly address'                => array('e', 'address', 'news'),
			'one letter in a page address'                    => array('e', 'item', 'page/8/privacy-policy'),
			'index.php and a page'                            => array('index.php', 'item', 'page/8/privacy-policy'),
			'index.php and a friendly address'                => array('index.php', 'address', 'news'),
			'index.php and the index.php of a plugin'         => array('index.php', 'script', 'e107_plugins/forum/index.php'),
			'index.php and a page no address names'           => array('index.php', 'other', ''),
			'a slash and a script'                            => array('/', 'script', 'news.php'),
			'a slash and a friendly address'                  => array('/', 'address', 'news'),
			'the ending .php and the front page'              => array('.php', 'front', ''),
			'index and the front page'                        => array('index', 'front', ''),
			'login and the return from a social sign-in'      => array('login', 'front', 'system/xup/login'),
			'a full address under another name'               => array('http://example.org/contact.php', 'script', 'contact.php', 'docs.example.org'),
			'a full address and a script further along'       => array('http://example.org/forum.php', 'script', 'e107_plugins/forum/forum.php'),
			'a full address and a page further along'         => array('http://example.org/privacy-policy', 'item', 'page/8/privacy-policy'),
			'a name of the site and a request under another'  => array('docs.example.org', 'script', 'news.php'),
			'a name the settings do not have'                 => array('https://other.test', 'script', 'news.php', 'other.test'),
			'a name the settings do not have, without scheme' => array('other.test', 'script', 'news.php', 'other.test'),
			'a site and a request with another scheme'        => array('http://example.org/', 'other', '', 'https://example.org'),
			'a site with www. and a request without'          => array('https://www.example.org/', 'other', '', 'https://example.org'),
			'a site without www. and a request with it'       => array('https://example.org/', 'other', '', 'https://www.example.org'),
			'a name with www. and a request without'          => array('www.example.org', 'other', '', 'https://example.org'),
			'a name with a port and a request without'        => array('example.org:8443', 'other', '', 'https://example.org'),
			'a name in capitals'                              => array('Example.org', 'other', '', 'https://example.org'),
			'a site in capitals'                              => array('HTTPS://EXAMPLE.ORG', 'other', '', 'https://example.org'),
			'a site and a request with another port'          => array('https://example.org:8443/', 'other', '', 'https://example.org'),
			'an address with a query'                         => array('page.php?id=8', 'script', 'page.php'),
			'an address with a fragment'                      => array('contact.php#form', 'script', 'contact.php'),
			'an address with a star'                          => array('news/*', 'address', 'news/1'),
		);
	}

	/**
	 * @dataProvider whatLinesOpen
	 * @param string $line
	 * @param string $host
	 * @param string $path
	 * @param bool $site
	 * @param bool $front
	 */
	public function testALineSaysWhatItOpens($line, $host, $path, $site, $front)
	{
		$exception = new MembersOnlyException($line);

		self::assertSame(array($host, $path, $site, $front), array($exception->getHost(), $exception->getPath(), $exception->opensSite(), $exception->opensFrontPage()));
	}

	/**
	 * @return array[]
	 */
	public static function whatLinesOpen()
	{
		return array(
			'a path'                          => array('/guide', '', 'guide', false, false),
			'a full address'                  => array('https://example.org/guide', 'example.org', 'guide', false, false),
			'a name'                          => array('https://docs.example.org/', 'docs.example.org', '', true, false),
			'the front page'                  => array('/', '', '', false, true),
			'the front page by index.php'     => array('index.php', '', '', false, true),
			'the front page under one name'   => array('https://example.org/index.php', 'example.org', '', false, true),
			'a name the settings do not have' => array('https://other.test/', 'other.test', '', false, false),
			'a query'                         => array('page.php?id=8', '', '', false, false),
		);
	}

	public function testTheConfiguredLinesAreReadAsTyped()
	{
		$restore = $this->withCorePrefs(array('membersonly_exceptions' => array("guide\r", '', "\r", 'o&#039;brien/news')));

		try
		{
			$texts = array_map(function(MembersOnlyException $exception)
			{
				return $exception->getText();
			}, MembersOnlyException::configured());
		}
		finally
		{
			$restore();
		}

		self::assertSame(array('guide', "o'brien/news"), $texts);
	}

	/**
	 * @dataProvider pathsInAFolder
	 * @param string $path
	 * @param string|null $below
	 */
	public function testAPathIsReadFromTheSitesFolder($path, $below)
	{
		self::assertSame($below, ServedPage::pathBelow($path, "/o'brien/"));
	}

	/**
	 * @return array[]
	 */
	public static function pathsInAFolder()
	{
		return array(
			'a page'                     => array("/o'brien/news/1", 'news/1'),
			'percent-encoding'           => array('/o%27brien/news/1', 'news/1'),
			'another letter case'        => array("/O'Brien/news/1", 'news/1'),
			'the folder'                 => array("/o'brien/", ''),
			'the folder without a slash' => array("/o'brien", ''),
			'another folder'             => array('/other/news/1', null),
			'a longer folder name'       => array("/o'briens/news/1", null),
		);
	}
}
