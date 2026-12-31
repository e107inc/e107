<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

/**
 * What a cache entry is filed under, read for two web paths, two addresses and two releases of one site.
 */
class e107WebPathCacheKeyTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\ScratchFiles;

	protected function _after()
	{
		$this->removeScratch();
	}

	/**
	 * @dataProvider cachedEntries
	 * @param string $entry a key of what {@see e107WebPathCacheKeyTest::keysFor()} returns
	 */
	public function testTwoWebPathsGetTwoEntries($entry)
	{
		$root = $this->keysFor('/');
		$again = $this->keysFor('/');
		$other = $this->keysFor('/zq9mk/');

		self::assertSame($root[$entry], $again[$entry], "$entry is filed under another name for the same web path");
		self::assertNotSame($root[$entry], $other[$entry], "$entry is filed under one name for the web paths / and /zq9mk/");
	}

	/**
	 * @dataProvider contentEntriesOfTwoAddresses
	 * @param string $entry a key of what {@see e107WebPathCacheKeyTest::keysFor()} returns
	 * @param string $address another address of the site, up to its host and port
	 */
	public function testTwoAddressesOfOneSiteGetTwoEntries($entry, $address)
	{
		$first = $this->keysFor('/', '2.3.14', '2.3.14', 'http://example.org');
		$again = $this->keysFor('/', '2.3.14', '2.3.14', 'http://example.org');
		$other = $this->keysFor('/', '2.3.14', '2.3.14', $address);

		self::assertSame($first[$entry], $again[$entry], "$entry is filed under another name for the same address");
		self::assertNotSame($first[$entry], $other[$entry], "$entry is filed under one name for http://example.org and $address");
	}

	/**
	 * @return array[] what {@see e107WebPathCacheKeyTest::testTwoAddressesOfOneSiteGetTwoEntries()} takes
	 */
	public function contentEntriesOfTwoAddresses()
	{
		$sets = array();

		foreach(array('setMD5', 'page', 'text', 'nq') as $entry)
		{
			foreach(array('http://www.example.org', 'https://example.org', 'http://example.org:8080') as $address)
			{
				$sets[$entry.' and '.$address] = array($entry, $address);
			}
		}

		return $sets;
	}

	/**
	 * @dataProvider cachedEntries
	 * @param string $entry a key of what {@see e107WebPathCacheKeyTest::keysFor()} returns
	 */
	public function testTwoStoredVersionsGetTwoEntries($entry)
	{
		$before = $this->keysFor('/', '2.3.14', '2.3.15');
		$after = $this->keysFor('/', '2.3.15', '2.3.15');

		self::assertNotSame($before[$entry], $after[$entry], "$entry is filed under one name for two stored versions");
	}

	/**
	 * @dataProvider cachedEntries
	 * @param string $entry a key of what {@see e107WebPathCacheKeyTest::keysFor()} returns
	 */
	public function testNewFilesGetNewEntriesBeforeTheirVersionIsStored($entry)
	{
		$before = $this->keysFor('/', '2.3.14', '2.3.14');
		$after = $this->keysFor('/', '2.3.14', '2.3.15');

		self::assertNotSame($before[$entry], $after[$entry], "$entry is filed under one name for the files of two releases");
	}

	/**
	 * @dataProvider cachedEntries
	 * @param string $entry a key of what {@see e107WebPathCacheKeyTest::keysFor()} returns
	 */
	public function testAMissingOrCutOffVersionFileRaisesNothing($entry)
	{
		$missing = $this->keysFor('/', '2.3.14', null);
		$cutOff = $this->keysFor('/', '2.3.14', '2.3.15";'."\n".'$e107info["e107_');

		self::assertNotEmpty($missing[$entry]);
		self::assertNotEmpty($cutOff[$entry]);
	}

	/**
	 * @return array[] what {@see e107WebPathCacheKeyTest::testTwoWebPathsGetTwoEntries()} takes
	 */
	public function cachedEntries()
	{
		return array(
			'a page entry after setMD5(null)'       => array('setMD5'),
			'a page entry'                          => array('page'),
			'a page entry after setMD5() with text' => array('text'),
			'an nq_ entry'                          => array('nq'),
			'the combined CSS and JS file'          => array('combined'),
			'the script that combines the libraries' => array('jslib'),
		);
	}

	/**
	 * @param string $webPath what e_HTTP holds
	 * @param string $stored the version the site has stored
	 * @param string|null $files the version in the admin folder's ver.php; null for a folder without one
	 * @param string|null $address what SITEURLBASE holds; null leaves it undefined
	 * @return string[] the name each kind of entry is filed under, with everything else the same
	 */
	private function keysFor($webPath, $stored = '2.3.14', $files = '2.3.14', $address = null)
	{
		$root = rtrim(APP_PATH, '/\\');
		$admin = $this->makeScratchDir('cachekey');

		if($files !== null)
		{
			$this->writeScratchFile($admin.'ver.php', '<?php $e107info["e107_version"] = "'.$files.'";');
		}

		$php = "define('e107_INIT', true); "
			."define('e_HTTP', ".var_export($webPath, true)."); "
			.($address === null ? '' : "define('SITEURLBASE', ".var_export($address, true)."); ")
			."define('e_BASE', './'); "
			."define('e_ADMIN', ".var_export($admin, true)."); "
			."define('e_VERSION', ".var_export($stored, true)."); "
			."define('e_LANGUAGE', 'English'); "
			."define('THEME', ".var_export($root.'/e107_themes/bootstrap5/', true)."); "
			."define('USERCLASS_LIST', '253,251,0'); "
			."define('e_QUERY', 'item.1'); "
			."define('e_JS', ".var_export($webPath.'e107_web/js/', true)."); "
			."define('E107_DEBUG_LEVEL', 0); "
			."define('ADMIN', false); "
			."define('e_CACHE_CONTENT', ''); "
			."require ".var_export($root.'/e107_handlers/core_functions.php', true)."; "
			."require ".var_export($root.'/e107_handlers/Cache/Release.php', true)."; "
			."require ".var_export($root.'/e107_handlers/cache_handler.php', true)."; "
			."require ".var_export($root.'/e107_handlers/js_manager.php', true)."; "
			."require ".var_export($root.'/e107_handlers/jslib_handler.php', true)."; "
			."class e107 { public static \$js; public static function getJs() { return self::\$js; } public static function getPref(\$name, \$default = null) { return \$default; } } "
			."\$set = new ecache(); "
			."\$page = new ecache(); "
			."\$text = new ecache(); "
			."\$nq = new ecache(); "
			."\$fileId = new ReflectionMethod('e_jsmanager', 'getCacheFileId'); "
			."\$fileId->setAccessible(true); "
			."\$js = new ReflectionClass('e_jsmanager'); "
			."e107::\$js = \$js->newInstanceWithoutConstructor(); "
			."\$jslib = new e_jslib(); "
			."echo json_encode(array("
			."'setMD5' => \$set->setMD5(null)->getMD5(), "
			."'page' => \$page->cache_fname('news.php'), "
			."'text' => \$text->setMD5('English253,251,0')->cache_fname('nfpCache_default'), "
			."'nq' => \$nq->cache_fname('nq_news'), "
			."'combined' => \$fileId->invoke(e107::\$js, array(array('path' => '{e_WEB}css/e107.css', 'media' => 'all'))), "
			."'jslib' => \$jslib->renderHeader('front', true)"
			.")), \"\\n\";";

		list($lines, $status) = $this->runInCli($php, '-d display_errors=1 -d log_errors=0 -d error_reporting='.(E_ALL & ~E_DEPRECATED));

		self::assertSame(0, $status, "the probe exited with status $status:\n".implode("\n", $lines));
		self::assertCount(1, $lines, "the probe raised a diagnostic:\n".implode("\n", $lines));

		return json_decode($lines[0], true);
	}
}
