<?php
namespace Helper;

// here you can define custom actions
// all public methods declared in helper class will be available in $I

class Acceptance extends E107Base
{
	/**
	 * Copy of db_verify's storage engine aliases, so a table this helper creates
	 * uses the same engine e107 would have chosen for it.
	 *
	 * Duplicated rather than read from the handler because the acceptance suite
	 * runs outside the application and cannot boot it. helperAcceptanceTest
	 * compares this against the handler's own map, so the two cannot drift.
	 *
	 * @see db_verify::$storageEnginePreferenceMap
	 */
	const STORAGE_ENGINE_PREFERENCE = [
		'MyISAM' => ['InnoDB', 'Aria', 'Maria', 'MyISAM'],
		'Aria'   => ['Aria', 'Maria', 'MyISAM'],
		'InnoDB' => ['InnoDB', 'XtraDB'],
		'XtraDB' => ['XtraDB', 'InnoDB'],
	];

	/**
	 * Mirrors db_verify::$fulltextStorageEngineFallback.
	 *
	 * @var string[]
	 */
	const FULLTEXT_ENGINE_FALLBACK = ['Aria', 'Maria', 'MyISAM'];

	/** Dropped into the docroot for as long as a plugin install is needed. */
	const PLUGIN_PROBE_FILE = 'e107_tests_plugin_install_probe.php';

	/**
	 * The site every acceptance Cest inherits, as 0000a_UnattendedInstallCest
	 * leaves it. A Cest that installs again should hand back the same site, so
	 * these are the defaults haveFreshInstall() installs with.
	 */
	const INSTALL_ADMIN_DISPLAY = 'admin';
	const INSTALL_ADMIN_EMAIL   = 'admin@admin.com';
	const INSTALL_SITENAME      = 'UnattendedInstallTest';
	const INSTALL_SITETHEME     = 'bootstrap5';
	const INSTALL_SITE_PATH     = '000000test';

	/** The address at e107.org that no installer page and no core update page may name. */
	const STATISTICS_ADDRESS = 'e107.org/e-install';

	/** @var bool */
	private $pluginProbeWritten = false;

	/** @var array plugin folders this suite has already installed */
	private $pluginsInstalled = [];

	/** @var bool whether this run has stood a site up yet */
	private $siteInstalled = false;

	/**
	 * Show the run's probe secret on every request, so a fixture in the docroot
	 * answers this suite and nobody else, and start with e107's counters clear.
	 *
     * @param \Codeception\TestInterface $test
     */
    public function _before(\Codeception\TestInterface $test)
	{
		parent::_before($test);
		$this->getModule('PhpBrowser')->haveHttpHeader(ProbeGuard::HEADER, ProbeGuard::secret());
		$this->haveInstalledSite();
		$this->resetFloodProtection();
	}

	/**
	 * Stand a site up once per run when the run was not handed one, so a Cest can be named on its own.
	 *
	 * The suite runner hands every Cest a sandbox cloned from an installed site, so
	 * this installs only for a run the runner did not prepare. Both install Cests
	 * drop the tables again in their own _before, so they still begin from the
	 * empty database they are written against.
	 *
	 * @return bool whether this call was the one that installed
	 */
	public function haveInstalledSite()
	{
		if ($this->siteInstalled)
		{
			return false;
		}

		$this->siteInstalled = true;

		if ($this->hasInstalledSite())
		{
			return false;
		}

		$this->haveFreshInstall();

		return true;
	}

	/** @return bool whether the app the suite points at is already installed */
	private function hasInstalledSite()
	{
		return file_exists(self::APP_PATH_E107_CONFIG) && $this->databaseHoldsSite();
	}

	/**
	 * Whether the suite's database holds an installed site's preferences.
	 *
	 * Asked of the database rather than of the application, because a request is
	 * what this answer decides the worth of. The table is missing on an empty
	 * database, which is a question and not a fault, so the query is allowed to
	 * fail.
	 *
	 * @return bool
	 */
	private function databaseHoldsSite()
	{
		try
		{
			$found = $this->getDbModule()->_getDbh()
				->query('SELECT 1 FROM `'.self::E107_MYSQL_PREFIX."core` WHERE `e107_name` = 'SitePrefs'")
				->fetchColumn();
		}
		catch (\PDOException $e)
		{
			return false;
		}

		return !empty($found);
	}

	/**
	 * Send a plain (non-AJAX) POST request, preserving the browser session.
	 *
	 * InnerBrowser::sendAjaxPostRequest() sets the X-Requested-With header,
	 * which makes e107 define e_AJAX_REQUEST and route admin-ui dispatch to
	 * *Ajax* action methods. Tests posting to ordinary admin form routes
	 * need an unmarked POST instead.
	 *
	 * @param string $uri
	 * @param array $params
	 * @param array $files entries as PHP presents them in $_FILES, e.g.
	 *   ['file_userfile' => [['tmp_name' => '/tmp/x', 'name' => 'x.pdf', 'type' => 'application/pdf']]].
	 *   A non-empty list makes the request multipart/form-data.
	 * @return void
	 */
	public function sendPostRequest($uri, array $params = [], array $files = [])
	{
		$this->getModule('PhpBrowser')->_request('POST', $uri, $params, $files);
	}

	/**
	 * Post a comment form's fields to comment.php the way the page's script does, over AJAX.
	 *
	 * @param array $fields what the form sends: comment, subject, table, itemid, e-token, and any other field it holds
	 * @return void
	 */
	public function sendCommentByScript(array $fields)
	{
		$this->getModule('PhpBrowser')->sendAjaxPostRequest('/comment.php?ajax_used=1&mode=submit', $fields);
	}

	/**
	 * Send a multipart POST carrying uploaded files.
	 *
	 * attachFile() needs a rendered file input to hang off, and e107 renders
	 * several of them only when a preference says so, so a test about what the
	 * upload handler does with a file would first have to rewrite the site's
	 * configuration to make the field appear. The field is not what is under
	 * test; the bytes PHP puts in $_FILES are.
	 *
	 * @param string $uri
	 * @param array $params ordinary form fields
	 * @param array $files as $_FILES would hold them, keyed by input name, each
	 *                     entry an array of name/type/error/size/tmp_name
	 * @return void
	 */
	public function sendPostRequestWithFiles($uri, array $params = [], array $files = [])
	{
		$this->getModule('PhpBrowser')->_request('POST', $uri, $params, $files);
	}

	/**
	 * POST a form to $target as a browser would write it, with no cookies, and return where the site sends the browser next.
	 *
	 * PhpBrowser percent-encodes characters such as [ and ] in a query, which a browser sends as they are.
	 *
	 * @param string $target path and query below the site's address, sent exactly as given
	 * @param array $params form fields
	 * @param array $headers more request headers, name => value
	 * @return string the path and query of the Location below the site's address, or '' when the answer has none
	 */
	public function grabLandingAfterRawPost($target, array $params, array $headers = [])
	{
		$site = parse_url((string) $this->getModule('PhpBrowser')->_getConfig('url'));
		$host = $site['host'].(isset($site['port']) ? ':'.$site['port'] : '');
		$base = $this->siteBasePath();
		$socket = fsockopen($site['host'], isset($site['port']) ? $site['port'] : 80, $errno, $errstr, 10);
		\PHPUnit\Framework\Assert::assertNotFalse($socket, $errstr);

		$body = http_build_query($params);
		$request = "POST ".$base.$target." HTTP/1.1\r\nHost: ".$host."\r\nConnection: close\r\n"
			."Content-Type: application/x-www-form-urlencoded\r\nContent-Length: ".strlen($body)."\r\n";
		foreach($headers as $name => $value)
		{
			$request .= $name.": ".$value."\r\n";
		}
		fwrite($socket, $request."\r\n".$body);
		$response = stream_get_contents($socket);
		fclose($socket);

		$head = (string) substr($response, 0, (int) strpos($response, "\r\n\r\n"));

		if(!preg_match('/^Location:[ \t]*(.*?)\r?$/mi', $head, $match))
		{
			return '';
		}

		$location = parse_url($match[1]);
		$landing = (isset($location['path']) ? $location['path'] : '').(isset($location['query']) ? '?'.$location['query'] : '');

		return (string) substr($landing, strlen($base));
	}

	/**
	 * Empty the cookie jar.
	 *
	 * e_core_session::hasAmbientAuthority() asks whether a request carried any
	 * cookie at all, so a test about a cookieless request has to clear all of
	 * them. Naming them is not an option: e107's session cookie is not
	 * PHPSESSID, it is named by the cookie_name preference, which the installer
	 * derives per site. Codeception offers resetCookie() by name and nothing
	 * that empties the jar, so reach for it on the BrowserKit client.
	 *
	 * @return void
	 */
	public function resetAllCookies()
	{
		$this->getModule('PhpBrowser')->client->getCookieJar()->clear();
	}

	/**
	 * Send the Sec-Fetch-* headers a browser puts on one kind of request, in place of any the last request sent.
	 *
	 * @param string|null $site Sec-Fetch-Site, or null to send none of them
	 * @param string $mode Sec-Fetch-Mode
	 * @param string $dest Sec-Fetch-Dest
	 * @return void
	 */
	public function haveFetchMetadata($site = null, $mode = 'navigate', $dest = 'document')
	{
		$browser = $this->getModule('PhpBrowser');

		foreach(['Site', 'Mode', 'Dest', 'User'] as $name)
		{
			$browser->deleteHeader('Sec-Fetch-' . $name);
		}

		if($site === null)
		{
			return;
		}

		$browser->haveHttpHeader('Sec-Fetch-Site', $site);
		$browser->haveHttpHeader('Sec-Fetch-Mode', $mode);
		$browser->haveHttpHeader('Sec-Fetch-Dest', $dest);
	}

	/**
	 * Assert the last response did not issue a Location redirect to a URL
	 * containing $needle.
	 *
	 * Codeception 5's PhpBrowser exposes no seeHttpHeader, so read the Location
	 * header straight off the BrowserKit client. Pair with
	 * $I->stopFollowingRedirects() so the redirect response is captured here
	 * rather than chased to the (possibly off-site) target.
	 *
	 * @param string $needle
	 * @return void
	 */
	public function seeNoRedirectTo($needle)
	{
		$response = $this->getModule('PhpBrowser')->client->getInternalResponse();
		$location = (string) $response->getHeader('Location');
		\PHPUnit\Framework\Assert::assertStringNotContainsString(
			$needle, $location, "Response must not redirect to: $needle");
	}

	/**
	 * The status code of the last response.
	 *
	 * PhpBrowser offers seeResponseCodeIs() and nothing that hands the code
	 * back, so a test that has to compare two responses to each other rather
	 * than to a literal has nowhere to read it from. Pair with
	 * $I->stopFollowingRedirects(), or the code returned is the one at the end
	 * of the redirect chain.
	 *
	 * @return int
	 */
	public function grabResponseCode()
	{
		return $this->getModule('PhpBrowser')->client->getInternalResponse()->getStatusCode();
	}

	/**
	 * The bytes of the last response, exactly as they arrived.
	 *
	 * grabPageSource() goes through the page's own accessor, which is fine for
	 * a document and wrong for anything else: a test about an image, a
	 * downloaded file or a truncated error page needs the octets rather than a
	 * view of them.
	 *
	 * @return string
	 */
	public function grabResponseBody()
	{
		return (string) $this->getModule('PhpBrowser')->client->getInternalResponse()->getContent();
	}

	/**
	 * {@see Acceptance::grabResponseBody()} without the values every render of a page draws afresh: asset cache-busters, e-token values and footer_default.php's browser-cache marker.
	 *
	 * The marker also hashes the visitor's class list, so it is only safe to drop
	 * between pages fetched by the same kind of visitor, such as a guest with no
	 * cookie each time.
	 *
	 * @return string
	 */
	public function grabComparableResponseBody()
	{
		return preg_replace(
			array('#\?\d{6,}#', '#(name="e-token" (?:value|content)=")[^"]*#', '#<!-- [0-9a-f]{32} -->#'),
			array('', '$1', ''),
			$this->grabResponseBody()
		);
	}

	/**
	 * A response header, or '' when the response did not carry one.
	 *
	 * Codeception 5's PhpBrowser has no header accessor of any kind, so a test
	 * about a security header has nowhere to read one from.
	 *
	 * @param string $name header name, case-insensitive
	 * @return string
	 */
	public function grabHttpHeader($name)
	{
		$response = $this->getModule('PhpBrowser')->client->getInternalResponse();

		return (string) $response->getHeader($name);
	}

	/**
	 * Assert the last response carried $name, and that its value is exactly
	 * $value when one is given.
	 *
	 * Exact rather than a substring test: every call site in the security suite
	 * passes a complete header value, and a substring test would let
	 * "attachment; filename=secret.txt.html" satisfy an assertion written for
	 * "attachment; filename=secret.txt".
	 *
	 * @param string      $name
	 * @param string|null $value
	 * @return void
	 */
	public function seeHttpHeader($name, $value = null)
	{
		$actual = $this->grabHttpHeader($name);

		\PHPUnit\Framework\Assert::assertNotSame('', $actual,
			"Response is missing the $name header.");

		if ($value !== null)
		{
			\PHPUnit\Framework\Assert::assertSame($value, $actual,
				"Response header $name is \"$actual\", expected \"$value\".");
		}
	}

	/**
	 * Assert the last response issued a Location redirect to a URL containing
	 * $needle. The positive counterpart of {@see seeNoRedirectTo()}, so a test
	 * that refuses an off-site destination can pair the refusal with a control
	 * proving the on-site destination still works.
	 *
	 * @param string $needle
	 * @return void
	 */
	public function seeRedirectTo($needle)
	{
		$response = $this->getModule('PhpBrowser')->client->getInternalResponse();
		$location = (string) $response->getHeader('Location');
		\PHPUnit\Framework\Assert::assertStringContainsString(
			$needle, $location, "Response must redirect to: $needle");
	}

	/**
	 * Assert the last response issued a Location redirect to the site's home page and nowhere below it.
	 *
	 * @return void
	 */
	public function seeRedirectToTheHomePage()
	{
		$this->seeHttpHeader('Location', rtrim((string) $this->getModule('PhpBrowser')->_getConfig('url'), '/').'/');
	}

	/**
	 * @return string the path the suite's site is served from, such as "/e107", or '' at the docroot
	 */
	private function siteBasePath()
	{
		$base = parse_url((string) $this->getModule('PhpBrowser')->_getConfig('url'), PHP_URL_PATH);
		$dir = is_string($base) ? trim($base, '/') : '';

		return $dir === '' ? '' : '/'.$dir;
	}

	/**
	 * The paths an application cookie can be sitting on in the jar.
	 *
	 * e107 scopes its cookies to e_HTTP, the app's base path: "/" on a docroot
	 * install and "/e107/" on one that lives in a subdirectory. Codeception
	 * defaults every cookie lookup to "/", and Symfony's jar matches a stored
	 * cookie only when the path being asked for starts with the path it was
	 * stored under, so "/" never finds a cookie set on "/e107/". CI installs
	 * into a subdirectory and a developer's stack usually does not, which is
	 * how an assertion of this shape passes at home and cannot pass in CI.
	 *
	 * @return array Longest first, so the app path is offered before "/".
	 */
	private function siteCookiePaths()
	{
		$path = $this->siteBasePath();

		$paths = [];

		if ($path !== '')
		{
			// With and without the trailing slash, because e_HTTP and the suite
			// URL need not normalise it the same way.
			$paths[] = $path.'/';
			$paths[] = $path;
		}

		$paths[] = '/';

		return array_values(array_unique($paths));
	}

	/**
	 * Assert a cookie the application set is in the jar.
	 *
	 * Looks on the app's own base path. A lookup there also matches a cookie
	 * stored on "/", so this is the right question on either install shape.
	 *
	 * @param string $name
	 * @return void
	 */
	public function seeSiteCookie($name)
	{
		$paths = $this->siteCookiePaths();
		$this->getModule('PhpBrowser')->seeCookie($name, ['path' => $paths[0]]);
	}

	/**
	 * Assert the browser is on $uri under the app's base path, the address {@see \Codeception\Lib\InnerBrowser::amOnPage()} opens for $uri on either install shape.
	 *
	 * @param string $uri a path from the site root, such as "/page.php"
	 * @return void
	 */
	public function seeCurrentSiteUrlEquals($uri)
	{
		$this->getModule('PhpBrowser')->seeCurrentUrlEquals($this->siteBasePath().$uri);
	}

	/**
	 * Assert a cookie the application would have set is not in the jar.
	 *
	 * @param string $name
	 * @return void
	 */
	public function dontSeeSiteCookie($name)
	{
		$paths = $this->siteCookiePaths();
		$this->getModule('PhpBrowser')->dontSeeCookie($name, ['path' => $paths[0]]);
	}

	/**
	 * Expire a cookie the application set, wherever it was set.
	 *
	 * Unlike a lookup, expiry needs the exact path the jar filed the cookie
	 * under, so offer every candidate.
	 *
	 * @param string $name
	 * @return void
	 */
	public function resetSiteCookie($name)
	{
		$browser = $this->getModule('PhpBrowser');

		foreach ($this->siteCookiePaths() as $path)
		{
			$browser->resetCookie($name, ['path' => $path]);
		}
	}

	/**
	 * Clear the installer's resume cookie at the path it was actually set on.
	 *
	 * @return void
	 */
	public function resetInstallStateCookie()
	{
		$this->resetSiteCookie('e107install_state');
	}

	/**
	 * Empty the site's content cache, as an administrator's cache purge does.
	 *
	 * @return void
	 */
	public function purgeContentCache()
	{
		\Test\ContentCache::purge($this->contentCacheDirectory());
	}

	/**
	 * Date every entry in the site's content cache back, as though each had been written $seconds ago.
	 *
	 * @param int $seconds
	 * @return void
	 */
	public function backdateContentCache($seconds)
	{
		\Test\ContentCache::backdate($this->contentCacheDirectory(), $seconds);
	}

	/**
	 * @return string
	 */
	private function contentCacheDirectory()
	{
		return APP_PATH.'/e107_system/'.self::INSTALL_SITE_PATH.'/cache/content/';
	}

	/**
	 * Assert a table is absent from the schema.
	 *
	 * Codeception's Db module asserts about rows, so seeNumRecords(0, $table)
	 * is the closest it offers and it passes just as readily on an empty table
	 * that is still there. Proving an uninstall dropped something needs a
	 * question about the schema instead.
	 *
	 * @param string $table fully prefixed table name
	 * @return void
	 */
	public function dontSeeTableInDatabase($table)
	{
		$dbh = $this->getModule('\Helper\SiteDb')->_getDbh();

		$statement = $dbh->prepare('SHOW TABLES LIKE ?');
		$statement->execute([$table]);

		\PHPUnit\Framework\Assert::assertFalse(
			$statement->fetchColumn(), "Table `$table` still exists.");
	}

	/**
	 * Give the site the upload list install.php writes; the end of the test takes it back.
	 *
	 * @param string[] $extra extensions the main administrator may upload besides the installer's
	 * @return void
	 */
	public function haveInstallerFileTypes(array $extra = [])
	{
		$main = array_merge(['zip,gz,rar,jpg,jpeg,png,gif,webp,xml,pdf,ppt,pptx,mov,mp4,mp3,doc,docx,xls,xlsm,mp3,mp4,wav,ogg,webm,mid,midi,torrent,txt,dmg,msi'], $extra);

		$this->writeAppFile('e107_system/'.self::INSTALL_SITE_PATH.'/filetypes.xml', '<?xml version="1.0" encoding="utf-8"?>
<e107Filetypes>
	<class name="member" type="zip,gz,jpg,jpeg,png,gif,webp,xml,pdf" maxupload="2M" />
	<class name="admin" type="zip,gz,jpg,jpeg,png,gif,webp,xml,pdf" maxupload="10M" />
	<class name="main" type="'.implode(',', $main).'" maxupload="50M" />
</e107Filetypes>');
	}

	/**
	 * Create a bundled plugin's tables from its own <plugin>_sql.php.
	 *
	 * A fresh install only creates the core schema, so a test needing a plugin
	 * table would otherwise have to drive the whole plugin manager. Reading the
	 * plugin's shipped SQL keeps the schema honest without that detour.
	 * Existing tables are left alone.
	 *
	 * Tables alone do not make a plugin reachable. Reach for
	 * {@see havePluginInstalled()} instead whenever the page under test is one
	 * the plugin serves.
	 *
	 * @param string $plugin plugin folder name, e.g. 'download'
	 * @param string $prefix table prefix used by the site under test
	 * @return void
	 */
	public function havePluginTables($plugin, $prefix = 'e107_')
	{
		$sqlFile = APP_PATH."/e107_plugins/$plugin/{$plugin}_sql.php";
		if (!is_readable($sqlFile))
		{
			throw new \RuntimeException("No SQL file for plugin \"$plugin\" at $sqlFile");
		}

		$tables = self::parseCreateTableStatements(file_get_contents($sqlFile));

		if (!$tables)
		{
			throw new \RuntimeException("No CREATE TABLE statements found in $sqlFile");
		}

		self::createTables($this->getModule('\Helper\SiteDb')->_getDbh(), $tables, $prefix);
	}

	/**
	 * Create tables with the engine and character set e107 would give them; existing tables are left alone.
	 *
	 * @param \PDO   $dbh
	 * @param array  $tables from {@see Acceptance::parseCreateTableStatements()}
	 * @param string $prefix table prefix used by the site under test
	 * @return string[] the names, without the prefix, of the tables this created
	 */
	public static function createTables(\PDO $dbh, array $tables, $prefix = 'e107_')
	{
		$available = self::availableStorageEngines($dbh);
		$limits    = self::serverIndexLimits($dbh);
		$exists    = $dbh->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
		$created   = array();

		foreach ($tables as $table)
		{
			$name = $prefix.$table['name'];
			$exists->execute(array($name));
			$existed = (int) $exists->fetchColumn() > 0;
			$exists->closeCursor();
			$needsFulltext = (bool) preg_match('/\bFULLTEXT\b/i', $table['body']);

			$engine = self::intendedStorageEngine(
				$table['engine'], $available, $needsFulltext, $limits['innodbFulltext']);

			if ($engine === false)
			{
				throw new \RuntimeException(
					"No storage engine on this server can stand in for {$table['engine']}, wanted by `$name`");
			}

			// The database default is utf8mb4 (install.php sets it), so a table
			// created without an explicit character set inherits four bytes per
			// character. On a server that caps an index at 767 bytes that is
			// how `download`, whose unique key is over a varchar(255), came
			// back as error 1071. State the character set the same way the
			// plugin manager now does.
			$charset = self::intendedCharset($table['body'], $engine, $limits);

			$dbh->exec("CREATE TABLE IF NOT EXISTS `$name` ({$table['body']}) "
				."ENGINE=$engine DEFAULT CHARSET=$charset");

			if (!$existed)
			{
				$created[] = $table['name'];
			}
		}

		return $created;
	}

	/**
	 * What this server can do with indexes, probed rather than assumed.
	 *
	 * Mirrors db_verify::innodbSupportsFulltext() and maxIndexKeyBytes(), which
	 * read the same two facts from the server version and innodb_large_prefix.
	 *
	 * @param \PDO $dbh
	 * @return array{innodbFulltext:bool, innodbBytes:int, otherBytes:int}
	 */
	private static function serverIndexLimits(\PDO $dbh)
	{
		$version = (string) $dbh->query('SELECT VERSION()')->fetchColumn();
		$number  = preg_match('/^(\d+\.\d+(?:\.\d+)?)/', $version, $m) ? $m[1] : '';
		$maria   = stripos($version, 'mariadb') !== false;

		$fulltext = true;
		if ($number !== '')
		{
			$fulltext = $maria
				? version_compare($number, '10.0.5', '>=')
				: version_compare($number, '5.6', '>=');
		}

		$largePrefix = $dbh->query("SHOW VARIABLES LIKE 'innodb_large_prefix'")->fetch(\PDO::FETCH_ASSOC);

		$innodbBytes = 3072;
		if (!empty($largePrefix) && strtoupper($largePrefix['Value']) === 'OFF' && $number !== ''
			&& ($maria ? version_compare($number, '10.3', '<') : version_compare($number, '8.0', '<')))
		{
			$innodbBytes = 767;
		}

		return array(
			'innodbFulltext' => $fulltext,
			'innodbBytes'    => $innodbBytes,
			'otherBytes'     => 1000,
		);
	}

	/**
	 * Pick the character set the plugin manager would give this table.
	 *
	 * Mirrors db_verify::getIntendedCharset() with the requirements derived from
	 * the table body: utf8mb4 unless the widest index over character columns
	 * would pass the server's key limit, in which case three-byte utf8.
	 *
	 * @param string $body   the table body, fields and indexes
	 * @param string $engine the engine already settled on
	 * @param array  $limits from serverIndexLimits()
	 * @return string
	 */
	private static function intendedCharset($body, $engine, array $limits)
	{
		$engine = strtolower($engine);
		$limit  = ($engine === 'innodb' || $engine === 'xtradb')
			? $limits['innodbBytes']
			: $limits['otherBytes'];

		$widths = array();
		if (preg_match_all('/`?(\w+)`?\s+(?:var)?char\((\d+)\)/i', $body, $cm, PREG_SET_ORDER))
		{
			foreach ($cm as $c)
			{
				$widths[strtolower($c[1])] = (int) $c[2];
			}
		}

		$widest = 0;
		preg_match_all(
			'/(PRIMARY\s+KEY|UNIQUE\s+KEY|UNIQUE|KEY|INDEX)\s+`?\w*`?\s*\(([^)]+)\)/i',
			$body, $im, PREG_SET_ORDER);

		foreach ($im as $index)
		{
			$chars = 0;
			foreach (explode(',', $index[2]) as $column)
			{
				$column = strtolower(trim($column, " `\t\n"));
				if (isset($widths[$column]))
				{
					$chars += $widths[$column];
				}
			}
			$widest = max($widest, $chars);
		}

		if ($widest === 0 || ($widest * 4) <= $limit)
		{
			return 'utf8mb4';
		}

		return (($widest * 3) <= $limit) ? 'utf8' : 'utf8mb4';
	}

	/**
	 * Install a bundled plugin the way the plugin manager installs it.
	 *
	 * Prefer this to havePluginTables() whenever the page under test belongs to
	 * the plugin. Tables are not what a plugin's front end asks for: it opens
	 * with e107::isInstalled(), which is a single lookup of the plug_installed
	 * core preference, and havePluginTables() never writes that. A request to a
	 * plugin nobody installed is therefore turned away because the plugin is
	 * absent, which is indistinguishable from the authorisation refusal a
	 * security test believes it has just proved.
	 *
	 * Driven through the application's own installer rather than written by
	 * hand. install_plugin_xml() sets plugin_installflag, the plug_installed
	 * preference, the tables, admin and site links, user classes, extended
	 * fields, plugin preferences and search indexes, and an imitation of that
	 * would drift the first time the plugin manager changed.
	 *
	 * Costs one request and browses to the probe, so call it before navigating
	 * to the page under test rather than after. Repeat calls are free.
	 *
	 * @param string $plugin plugin folder name, e.g. 'poll'
	 * @return void
	 */
	public function havePluginInstalled($plugin)
	{
		if (!empty($this->pluginsInstalled[$plugin]))
		{
			return;
		}

		$this->runPluginProbe('install', $plugin);
		$this->pluginsInstalled[$plugin] = true;
	}

	/**
	 * Uninstall a plugin and drop its tables, leaving the state a fresh install
	 * leaves. Safe to call for a plugin that was never installed.
	 *
	 * Call it before deleting a fixture plugin's directory: the probe rebuilds
	 * the detected-plugin list, and a folder that has gone loses its table row.
	 *
	 * @param string $plugin plugin folder name
	 * @return void
	 */
	public function dropPluginInstall($plugin)
	{
		$this->runPluginProbe('uninstall', $plugin);
		unset($this->pluginsInstalled[$plugin]);
	}

	/**
	 * Remove the probe from the docroot. Call from a Cest's _after().
	 *
	 * @return void
	 */
	public function dropPluginProbe()
	{
		if (!$this->pluginProbeWritten)
		{
			return;
		}

		$this->deleteAppFile(self::PLUGIN_PROBE_FILE);
		$this->pluginProbeWritten = false;
	}

	/**
	 * @param string $act install|uninstall
	 * @param string $plugin plugin folder name
	 * @return string probe output
	 */
	private function runPluginProbe($act, $plugin)
	{
		if (!$this->pluginProbeWritten || AppFileRegistry::wasReaped(self::PLUGIN_PROBE_FILE))
		{
			$this->writeAppFile(self::PLUGIN_PROBE_FILE, self::pluginProbeSource());
			$this->pluginProbeWritten = true;
		}

		return $this->getModule('\Helper\Probe')->_probe(self::PLUGIN_PROBE_FILE, 'act='.$act.'&plugin='.urlencode($plugin));
	}

	/**
	 * @return string
	 */
	private static function pluginProbeSource()
	{
		return <<<'PHP'
<?php
// Fixture for Helper\Acceptance::havePluginInstalled(). Removed in dropPluginProbe().
$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');

$act = isset($_GET['act']) ? $_GET['act'] : '';
$folder = isset($_GET['plugin']) ? preg_replace('/[^\w-]/', '', $_GET['plugin']) : '';

if($folder === '' || !is_readable(e_PLUGIN.$folder.'/plugin.xml'))
{
	echo 'no plugin.xml for "'.$folder."\"\n";
	exit;
}

/**
 * What e107::isInstalled() will answer on the next request.
 *
 * Not e107::isInstalled() itself. That reads plug_installed through a path, and
 * e_model memoises every path it resolves without invalidating the memo when an
 * ancestor key is rewritten. install_plugin_xml() rewrites the whole of
 * plug_installed, so one call before an uninstall makes every call after it in
 * the same request go on answering true.
 *
 * @param string $folder
 * @return bool
 */
function e107_test_plugin_installed($folder)
{
	$installed = e107::getConfig('core')->get('plug_installed');

	return is_array($installed) && isset($installed[$folder]);
}

// A stale detected-plugin cache prunes the new plugin's row as an orphan.
e107::getPlug()->clearCache();

$plugin = e107::getPlugin();

// install_plugin_xml() resolves a folder to a plugin_id through the plugin
// table, and update_plugins_table() is what puts a folder in it.
if(!e107::getDb()->createQueryBuilder()->from('plugin')->where('plugin_path', $folder)->count())
{
	$plugin->update_plugins_table('update');
}

$changed = false;

switch($act)
{
	case 'install':
		if(!e107_test_plugin_installed($folder))
		{
			$plugin->install_plugin_xml($folder, 'install');
			$changed = true;
		}
		break;

	case 'uninstall':
		if(e107_test_plugin_installed($folder))
		{
			$plugin->install_plugin_xml($folder, 'uninstall', array('delete_tables' => true));
			$changed = true;
		}
		break;

	default:
		echo "unknown action\n";
		exit;
}

if($changed)
{
	// Belt and braces. Both of these have been commented in and out of
	// install_plugin_xml() over the years, and repeating one it already did
	// costs this request nothing.
	e107::getPlug()->clearCache()->buildAddonPrefLists();

	foreach(glob(e_CACHE_CONTENT.'S_Config_*.cache.php') ?: array() as $file)
	{
		@unlink($file);
	}
}

$installed = e107_test_plugin_installed($folder);

if($installed === ($act === 'install'))
{
	echo "PROBE_OK ".$folder." installed=".($installed ? 1 : 0)."\n";
}
else
{
	echo 'could not '.$act.' "'.$folder."\"\n";
}
PHP;
	}

	/**
	 * Every engine the server reports, unfiltered.
	 *
	 * db_verify::getAvailableStorageEngines() takes every row of SHOW ENGINES
	 * without looking at the support column, so this does too. Filtering here
	 * would make the helper pick a different engine from the one e107 picks.
	 *
	 * @param \PDO $dbh
	 * @return array
	 */
	private static function availableStorageEngines(\PDO $dbh)
	{
		$engines = array();

		foreach ($dbh->query('SHOW ENGINES') as $row)
		{
			$engines[] = $row['Engine'];
		}

		return $engines;
	}

	/**
	 * Resolve a declared engine the way e107 resolves it at install time.
	 *
	 * A schema saying MyISAM does not get MyISAM. db_verify treats the declared
	 * engine as a request and satisfies it with the first entry of
	 * STORAGE_ENGINE_PREFERENCE the server actually has, so on any current MySQL
	 * or MariaDB the bundled MyISAM schemas are installed as InnoDB. Creating
	 * the test's copy as MyISAM would give it no transactions and different
	 * FULLTEXT behaviour from the table the plugin manager builds.
	 *
	 * Mirrors {@see db_verify::getIntendedStorageEngine()}; helperAcceptanceTest
	 * asserts the two preference maps stay identical.
	 *
	 * @param string $declared      engine named in the plugin's SQL
	 * @param array  $available     engines the server reports
	 * @param bool   $needsFulltext true when the table declares a FULLTEXT index
	 * @param bool   $innodbFulltext whether this server's InnoDB can carry one
	 * @return string|false
	 */
	public static function intendedStorageEngine($declared, array $available, $needsFulltext = false, $innodbFulltext = true)
	{
		if (strtoupper($declared) === 'MYISAM')
		{
			$declared = 'MyISAM';
		}
		elseif (strtoupper($declared) === 'INNODB')
		{
			$declared = 'InnoDB';
		}

		if (!array_key_exists($declared, self::STORAGE_ENGINE_PREFERENCE))
		{
			return in_array($declared, $available) ? $declared : false;
		}

		$fit = array_values(array_intersect(self::STORAGE_ENGINE_PREFERENCE[$declared], $available));

		if (!$fit)
		{
			return false;
		}

		if ($needsFulltext)
		{
			foreach ($fit as $candidate)
			{
				if (self::engineCarriesFulltext($candidate, $innodbFulltext))
				{
					return $candidate;
				}
			}

			foreach (array_intersect(self::FULLTEXT_ENGINE_FALLBACK, $available) as $candidate)
			{
				if (self::engineCarriesFulltext($candidate, $innodbFulltext))
				{
					return $candidate;
				}
			}
		}

		return $fit[0];
	}

	/**
	 * Mirrors db_verify::engineSupportsFulltext().
	 *
	 * @param string $engine
	 * @param bool   $innodbFulltext whether this server's InnoDB can carry one
	 * @return bool
	 */
	private static function engineCarriesFulltext($engine, $innodbFulltext)
	{
		$engine = strtolower($engine);

		if ($engine === 'innodb' || $engine === 'xtradb')
		{
			return (bool) $innodbFulltext;
		}

		return in_array($engine, array('myisam', 'aria', 'maria'), true);
	}

	/**
	 * Pull every CREATE TABLE out of a plugin's shipped SQL.
	 *
	 * Statements look like: CREATE TABLE <name> ( ... ) ENGINE=... [options];
	 * The tail has to run to the semicolon rather than stop at the engine name,
	 * because forum, hero, linkwords and pm all carry table options after it
	 * (AUTO_INCREMENT, DEFAULT CHARSET). Anchoring at the engine let the lazy
	 * body run on to the next statement that did end there: forum returned a
	 * single match spanning all four of its tables, and the other three matched
	 * nothing, so havePluginTables() threw for them.
	 *
	 * The engine is captured rather than assumed. hero ships InnoDB, and forcing
	 * MyISAM would have given the table under test different semantics from the
	 * one the plugin installs.
	 *
	 * @param string $sql contents of a <plugin>_sql.php
	 * @return array list of ['name' => string, 'body' => string, 'engine' => string]
	 */
	public static function parseCreateTableStatements($sql)
	{
		$found = preg_match_all(
			'/CREATE\s+TABLE\s+`?(\w+)`?\s*\((.*?)\)\s*(?:ENGINE|TYPE)\s*=\s*(\w+)[^;]*;/is',
			$sql, $matches, PREG_SET_ORDER);

		if (!$found)
		{
			return array();
		}

		$tables = array();

		foreach ($matches as $match)
		{
			$tables[] = array('name' => $match[1], 'body' => $match[2], 'engine' => $match[3]);
		}

		return $tables;
	}

	/**
	 * Drop every table the app owns, leaving an empty database.
	 *
	 * @return void
	 */
	public function dropAllAppTables()
	{
		$dbh = $this->getDbModule()->_getDbh();

		$dbh->exec('SET FOREIGN_KEY_CHECKS=0;');

		$tables = $dbh->query("SHOW FULL TABLES WHERE TABLE_TYPE LIKE '%TABLE'")
			->fetchAll(\PDO::FETCH_COLUMN);

		foreach ($tables as $table)
		{
			$dbh->exec('DROP TABLE `'.$table.'`');
		}

		$dbh->exec('SET FOREIGN_KEY_CHECKS=1;');
	}

	/**
	 * Write a v2.4 array-format e107_config.php pointing at the test database.
	 *
	 * @return void
	 */
	public function haveE107ArrayConfig()
	{
		$db = $this->getDbModule();

		$this->writeE107ConfigToTestEnvironment("<?php\nreturn ".var_export([
			'database' => [
				'server'   => $db->_getDbHostname(),
				'user'     => $db->_getDbUsername(),
				'password' => $db->_getDbPassword(),
				'db'       => $db->_getDbName(),
				'prefix'   => self::E107_MYSQL_PREFIX,
				'charset'  => 'utf8mb4',
			],
			'paths' => [
				'admin'     => 'e107_admin/',
				'files'     => 'e107_files/',
				'images'    => 'e107_images/',
				'themes'    => 'e107_themes/',
				'plugins'   => 'e107_plugins/',
				'handlers'  => 'e107_handlers/',
				'languages' => 'e107_languages/',
				'help'      => 'e107_docs/help/',
				'media'     => 'e107_media/',
				'system'    => 'e107_system/',
			],
			'other' => [
				'site_path' => self::INSTALL_SITE_PATH,
			],
		], true).";\n");
	}

	/**
	 * Browse to install.php's unattended route with the credentials the config
	 * written by haveE107ArrayConfig() carries.
	 *
	 * @param array $overrides query parameters to change
	 * @return array the parameters the installer was given
	 */
	public function visitUnattendedInstall(array $overrides = [])
	{
		$db = $this->getDbModule();

		$params = array_merge([
			'create_tables'  => 1,
			'username'       => $db->_getDbUsername(),
			'password'       => $db->_getDbPassword(),
			'admin_user'     => AdminLogin::ADMIN_USER,
			'admin_password' => AdminLogin::ADMIN_PASS,
			'admin_display'  => self::INSTALL_ADMIN_DISPLAY,
			'admin_email'    => self::INSTALL_ADMIN_EMAIL,
			'sitename'       => self::INSTALL_SITENAME,
			'theme'          => self::INSTALL_SITETHEME,
			'language'       => 'English',
			'gen'            => 1,
			'plugins'        => 1,
		], $overrides);

		$this->getBrowserModule()->amOnPage('/install.php?'.http_build_query($params));

		return $params;
	}

	/**
	 * @param string $name a core preference that holds a string
	 * @param string $value what the installed site has to have stored for it
	 * @return void
	 */
	public function seeCorePrefInDatabase($name, $value)
	{
		$stored = (string) $this->getDbModule()->grabFromDatabase(self::E107_MYSQL_PREFIX.'core', 'e107_value', ['e107_name' => 'SitePrefs']);

		$this->assertTrue(strpos($stored, "'".$name."' => '".$value."'") !== false, 'The core preference '.$name.' has to be stored as '.$value.'.');
	}

	/**
	 * Drop every table and install e107 again over the empty database.
	 *
	 * For a test whose subject is what an install produces. Everything a Cest
	 * before it wrote is gone afterwards, so a Cest calling this owes the suite
	 * a call at the end of its last test as well.
	 *
	 * @param array $overrides install.php query parameters to change
	 * @return array the parameters the installer was given
	 */
	public function haveFreshInstall(array $overrides = [])
	{
		$this->unlinkE107ConfigFromTestEnvironment();
		$this->dropAllAppTables();

		// e_pref keeps a copy of the preferences under e_SYSTEM and reads it in
		// preference to the table, so a site rebuilt underneath one is served
		// the preferences of the site that was there before.
		$this->deployer->removeAppPaths(['e107_system/'.self::INSTALL_SITE_PATH]);

		$this->haveE107ArrayConfig();

		$params = $this->visitUnattendedInstall($overrides);

		$this->getDbModule()->seeInDatabase(self::E107_MYSQL_PREFIX.'core',
			['e107_name' => 'SitePrefs']);

		$this->forgetInstalledPlugins();

		return $params;
	}

	/**
	 * Drop what this run remembers about which plugins are installed.
	 *
	 * A plugin's installed flag lives in the database, so a site installed again
	 * underneath the suite carries none of them, while the helpers still hold the
	 * memo that saves them the work of installing one twice. ForumFixture then
	 * skipped the install it was asked for and every forum test after the site
	 * was rebuilt died on a missing e107_forum table.
	 *
	 * @return void
	 */
	private function forgetInstalledPlugins()
	{
		$this->pluginsInstalled = [];

		if ($this->hasModule('\Helper\ForumFixture'))
		{
			$this->getModule('\Helper\ForumFixture')->forgetForumPlugin();
		}
	}

	/**
	 * Point the app at a database that was handed over already holding the site, as each sandbox's clone of the installed site is; any other run installs the app itself.
	 */
	protected function writeLocalE107Config()
	{
		if (!$this->getDbModule()->_getConfig('populate') && $this->databaseHoldsSite())
		{
			$this->haveE107ArrayConfig();
		}
	}

	public function unlinkE107ConfigFromTestEnvironment()
	{
		$this->deployer->unlinkAppFile("e107_config.php");
	}

	public function writeE107ConfigToTestEnvironment($contents)
	{
		$this->deployer->writeAppFile("e107_config.php", $contents);
	}
}
