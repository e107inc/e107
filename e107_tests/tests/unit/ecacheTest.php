<?php


class ecacheTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;

	/** @var ecache */
	protected $cache;

	protected function _before()
	{

		try
		{
			$this->cache = $this->make('ecache');
		}
		catch(Exception $e)
		{
			$this->assertTrue(false, $e->getMessage());
		}

		$file = codecept_data_dir('ecache/content/S_Config_test.cache.php_');
		$dest = e_CACHE_CONTENT."S_Config_test.cache.php";

		if(!file_exists($dest) && !copy($file,$dest))
		{
			$this->assertTrue(false, "Couldn't copy cache file from ".$file);
		}

		$file = codecept_data_dir('ecache/content/S_Update_core.cache.php_');
		$dest = e_CACHE_CONTENT."S_Update_core.cache.php";

		if(!file_exists($dest) && !copy($file, $dest))
		{
			$this->assertTrue(false, "Couldn't copy cache file from ".$file);
		}

		$file = codecept_data_dir('ecache/db/online.php_');
		$dest = e_CACHE_DB."online.php";

		if(!file_exists($dest) && !copy($file, $dest))
		{
			$this->assertTrue(false, "Couldn't copy cache file from ".$file);
		}

		$file = codecept_data_dir('ecache/content/C_wmessage_0800fc577294c34e0b28ad2839435945.cache.php_');
		$dest = e_CACHE_CONTENT."C_wmessage_0800fc577294c34e0b28ad2839435945.cache.php";

		if(!file_exists($dest) && !copy($file, $dest))
		{
			$this->assertTrue(false, "Couldn't copy cache file from ".$file);
		}


	}

	public function testRetrieve()
	{
		$tests = array(
			0   => array(
				'name'      => 'Config_test',
				'system'    => true,
				'expected'  => "array (
					'most_members_online' => 4,
					'most_guests_online' => 4,
					'most_online_datestamp' => 1534279911,
				)",
			),
			1   => array(
				'name'      => 'Update_core',
				'system'    => true,
				'expected'  => '{
						"status": "not needed"
				}',
			),
			2   => array(
				'name'      => 'wmessage',
				'system'    => false,
				'expected'  => '<!--tablestyle:style=defaultid=wm--><div>GetStarted</div>',
			),
		);

		$this->cache->setMD5('0800fc577294c34e0b28ad2839435945', false); // the hash the wmessage fixture is filed under

		$clean = ["\t", "\n", "\r", " "];

		foreach($tests as $var)
		{

			$result = $this->cache->retrieve($var['name'], false, true, $var['system']);
			$result = str_replace($clean, '', $result);
			$expected = str_replace($clean, '', $var['expected']);
			$this->assertSame($expected, $result);
		}

		$errorStatus = $this->cache->getLastError();
		$this->assertEmpty($errorStatus, "An error occurred during cache: ".$errorStatus);

	}
	public function testClear()
	{
		$cacheName = 'testClearCache';
		$this->cache->set($cacheName, "something", true);
		$file = $this->cache->getLastFile();

		// check it has been created.
		$exists = file_exists($file);
		$this->assertTrue($exists);

		// check it has been deleted.
		$this->cache->clear($cacheName);
		$exists = file_exists($file);
		$this->assertFalse($exists);


	}

	/**
	 * Clearing the image cache removes a thumbnail in every encoding the thumbnailer writes, under either cache layout's naming.
	 */
	public function testClearAllImageRemovesEveryThumbnailEncoding()
	{
		$names = array('thumb_ecachetest_0x0.png.cache.bin');

		foreach(array('gif', 'jpg', 'jpeg', 'png', 'webp') as $ext)
		{
			$names[] = 'ecachetest_0x0.'.$ext;
		}

		try
		{
			foreach($names as $name)
			{
				$this->assertNotFalse(file_put_contents(e_CACHE_IMAGE.$name, 'x'));
			}

			$this->cache->clearAll('image');

			foreach($names as $name)
			{
				$this->assertFalse(is_file(e_CACHE_IMAGE.$name), $name.' survived clearing the image cache.');
			}
		}
		finally
		{
			foreach($names as $name)
			{
				@unlink(e_CACHE_IMAGE.$name);
			}
		}
	}

	public function testClearAllSourceDeletesWhatTheSourceCacheWroteAndNothingElse()
	{
		$template = self::unseenTemplate();

		$survivor = e_CACHE.'e107_tests_source_clear_survivor.php';
		file_put_contents($survivor, "<?php\nreturn 1;\n");

		try
		{
			$before = $this->cacheFiles();
			e107::predefineLegacyLans($template);
			$written = array_values(array_diff($this->cacheFiles(), $before));

			$this->assertCount(1, $written, 'scanning a template the cache had not seen writes one entry');
			$this->assertNotSame(realpath(e_CACHE), realpath(dirname($written[0])), 'the entry is kept in a folder of its own, not among the files in the cache root');

			$this->cache->clearAll('source');
			clearstatcache();

			$this->assertFileNotExists($written[0]);
			$this->assertFileExists($survivor, 'a file in the cache root is not the source cache\'s to delete');
		}
		finally
		{
			@unlink($survivor);
			@unlink($template);
		}
	}

	/**
	 * With validate_timestamps off, as on many production sites, OPcache serves its compiled copy of an included file until it is told to forget it.
	 */
	public function testClearAllSourceLeavesOpcacheNoCopyOfAnEntry()
	{
		if(!function_exists('opcache_invalidate'))
		{
			$this->markTestSkipped('OPcache is not loaded, so no compiled copy can outlive the file');
		}

		$after = <<<'PHP'
$entry = include $written[0];
$cached = opcache_is_script_cached(realpath($written[0]));
e107::getCache()->clearAll('source');
$answer = array('written' => count($written), 'read' => is_array($entry), 'cached' => $cached, 'again' => @include $written[0]);
PHP;

		$answer = $this->scanInChild('', $after, '-d opcache.enable_cli=1 -d opcache.validate_timestamps=0 -d opcache.file_update_protection=0');

		$this->assertSame(1, $answer['written'], 'the scan wrote one entry');
		$this->assertTrue($answer['read'] && $answer['cached'], 'OPcache compiled the entry when it was read');
		$this->assertFalse($answer['again'], 'once the clear has deleted the entry, reading it finds nothing');
	}

	public function testClearAllSourceKeepsNothingTheRequestWorksOutAfterIt()
	{
		$before = <<<'PHP'
register_shutdown_function(function () { chdir('/'); });
e107::getCache()->clearAll('source');
PHP;
		$written = array();

		try
		{
			$written = $this->scanInChild($before, '$answer = array_map(\'realpath\', $written);');

			$this->assertCount(1, $written, 'the request worked out one entry after the clear');
			$this->assertFileNotExists($written[0], 'the entry is gone once the request has ended, under a server that changes the working directory first');
		}
		finally
		{
			foreach($written as $file)
			{
				@unlink($file);
			}
		}
	}

	/**
	 * Runs $before, a scan of a template the source cache has not seen, then $after in a booted child, and returns the $answer that $after sets; the scan leaves the entries it wrote in $written.
	 *
	 * @param string $before
	 * @param string $after
	 * @param string $ini
	 * @return mixed
	 */
	private function scanInChild($before, $after, $ini = '')
	{
		$template = self::unseenTemplate();

		$scan = <<<'PHP'
$folder = e107::getInstance()->get_override_rel('CACHE_SOURCE');
$listed = (array) glob($folder.'*.php');
e107::predefineLegacyLans($template);
$written = array_values(array_diff((array) glob($folder.'*.php'), $listed));
PHP;
		$report = 'echo "\nSOURCE-CACHE:".json_encode($answer)."\n";';

		try
		{
			list($output, $status) = $this->runInBootedCli($before."\n\$template = ".var_export($template, true).";\n".$scan."\n".$after."\n".$report, $ini);
		}
		finally
		{
			@unlink($template);
		}

		$this->assertSame(0, $status, "the child exited ".$status.":\n".implode("\n", $output));

		return self::reportedAfter($output, 'SOURCE-CACHE:', 'the child that scanned a template');
	}

	/**
	 * A template file the source cache has not seen yet; the caller deletes it.
	 *
	 * @return string
	 */
	private static function unseenTemplate()
	{
		$template = tempnam(sys_get_temp_dir(), 'e107src');
		file_put_contents($template, "<?php\n\$SOURCE_CLEAR_TEMPLATE = '';\n");

		return $template;
	}

	/**
	 * @return string[] every PHP file in the cache root and the folders directly under it
	 */
	private function cacheFiles()
	{
		clearstatcache();

		return array_merge(glob(e_CACHE.'*.php'), glob(e_CACHE.'*/*.php'));
	}

	public function testSetAndRetrieve()
	{
		$tests = array(
			0   => array(
				'data'      => 'This is my cached data',
				'braw'      => false,
				'system'    => true
			),
			1   => array(
				'data'      => 'This is my cached data 1',
				'braw'      => false,
				'system'    => false
			),
			2   => array(
				'data'      => 'This is my cached data 2',
				'braw'      => true,
				'system'    => false
			),
			3   => array(
				'data'      => 'This is my cached data 3',
				'braw'      => true,
				'system'    => true
			),

		);

		foreach($tests as $index => $var)
		{
			$tag = "custom_".$index;
			$this->cache->set($tag, $var['data'], true, $var['braw'], $var['system']);
			$result = $this->cache->retrieve($tag, false, true, $var['system']);
			$this->assertSame($var['data'],$result);
		}


	}

	public function testSetLeavesOnlyTheEntryBehind()
	{
		$this->cache->set('atomic_leftovers', str_repeat('x', 4096), true);
		$file = $this->cache->getLastFile();

		$this->assertFileExists($file);
		$this->assertSame(array(), glob(e_CACHE_CONTENT . 'e107*'), 'the temporary file the write went through was renamed away, not left beside the entry');
		$this->assertSame('0755', substr(sprintf('%o', fileperms($file)), -4), 'cache files keep the mode they have always had');

		@unlink($file);
	}

	public function testAnEntryClearedUnderneathTheReaderIsASilentMiss()
	{
		$this->cache->set('atomic_vanish', 'gone soon', true);
		$file = $this->cache->getLastFile();
		unlink($file);

		$this->assertFalse($this->cache->retrieve('atomic_vanish', false, true));
		$this->assertStringContainsString('not found', $this->cache->getLastError());
	}

	public function testAnExpiredEntryIsRemovedQuietly()
	{
		$this->cache->set('atomic_expired', 'stale', true);
		$file = $this->cache->getLastFile();
		touch($file, time() - 3600);
		clearstatcache();

		$this->assertFalse($this->cache->retrieve('atomic_expired', 1, true));
		$this->assertFileNotExists($file);
	}

	/**
	 * An entry is keyed on the userclass list and nothing per-visitor, so a fragment
	 * holding one visitor's CSRF token is served to the next, whose own post is then
	 * refused. comment.php caches exactly such a fragment. No CLI request mints a
	 * token, so the write has to be measured in a process that holds one.
	 */
	public function testAnEntryCarryingTheSessionTokenIsNotWritten()
	{
		$probe = <<<'PHP'
define('e_TOKEN', 'e107t0ken0123456789abcdef0123456');

$cache = e107::getCache();
$files = array(
	'content' => $cache->cache_fname('etoken_carrier'),
	'control' => $cache->cache_fname('etoken_control'),
	'system'  => $cache->cache_fname('etoken_system', true),
);

$cache->set('etoken_carrier', '<a href="index.php?logout&e-token='.e_TOKEN.'">Logout</a>', true);
$cache->set('etoken_control', '<a href="index.php?logout">Logout</a>', true);
$cache->set_sys('etoken_system', 'token '.e_TOKEN, true);

$answer = array(
	'content' => $cache->retrieve('etoken_carrier', false, true),
	'control' => $cache->retrieve('etoken_control', false, true),
	'system'  => $cache->retrieve_sys('etoken_system', false, true),
	'files'   => array_map('is_file', $files),
);

foreach($files as $file)
{
	@unlink($file);
}

echo '@@'.json_encode($answer).'@@';
PHP;

		list($output, $status) = $this->runInBootedCli($probe);

		$printed = implode("\n", $output);
		$matches = array();

		$this->assertSame(0, $status, "the probe exited ".$status.":\n".$printed);
		$this->assertSame(1, preg_match('/@@(.*)@@/s', $printed, $matches), "the probe printed no answer:\n".$printed);

		$answer = json_decode($matches[1], true);

		$this->assertFalse($answer['content'], 'a content entry holding the token must not be readable back');
		$this->assertFalse($answer['files']['content'], 'nor may the file exist');
		$this->assertFalse($answer['system'], 'set_sys() writes through the same method and is refused too');
		$this->assertFalse($answer['files']['system'], 'nor may that file exist');
		$this->assertSame('<a href="index.php?logout">Logout</a>', $answer['control'],
			'an entry with no token in it is still cached');
	}

	/**
	 * Four copies of _data/ecache/hammer.php race {@see ecache::set()},
	 * {@see ecache::retrieve()} and {@see ecache::delete()} on one entry for
	 * a second each. Runs for a fixed time; asserts nothing about speed.
	 */
	public function testConcurrentSetRetrieveAndClearNeverTearOrWarn()
	{
		$dir = sys_get_temp_dir() . '/e107_ecache_hammer_' . uniqid('', true) . '/';
		mkdir($dir, 0777, true);

		$hammer   = codecept_data_dir('ecache/hammer.php');
		$children = array();

		for($seed = 1; $seed <= 4; $seed++)
		{
			$command = implode(' ', array_map('escapeshellarg', array(
				PHP_BINARY,
				'-d', 'display_errors=stderr',
				'-d', 'error_reporting=' . (E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED),
				'-d', 'log_errors=0',
				'-d', 'html_errors=0',
				'-d', 'xdebug.mode=off',
				$hammer,
				realpath(e_HANDLER),
				$dir,
				'1.0',
				'hammer_tag',
				'98304',
				(string) $seed,
			)));

			$descriptors = array(
				0 => array('pipe', 'r'),
				1 => array('file', $dir . 'out.' . $seed, 'w'),
				2 => array('file', $dir . 'err.' . $seed, 'w'),
			);
			$pipes = array();
			$proc  = proc_open($command, $descriptors, $pipes);
			$this->assertIsResource($proc, 'could not start hammer child ' . $seed);
			fclose($pipes[0]);
			$children[$seed] = $proc;
		}

		$reports = array();
		foreach($children as $seed => $proc)
		{
			$exit   = proc_close($proc);
			$stdout = trim((string) file_get_contents($dir . 'out.' . $seed));
			$stderr = trim((string) file_get_contents($dir . 'err.' . $seed));
			$reports[] = "child $seed: exit=$exit $stdout" . ($stderr !== '' ? "\n  stderr: $stderr" : '');

			$this->assertSame(0, $exit, "hammer child $seed exited $exit\n$stderr");
			$this->assertSame('', $stderr, "hammer child $seed wrote a diagnostic:\n$stderr");
			$this->assertRegExp('/^iterations=(\d+) torn=(\d+) misses=\d+$/', $stdout, "hammer child $seed reported nothing usable: $stdout");

			preg_match('/^iterations=(\d+) torn=(\d+)/', $stdout, $m);
			$this->assertGreaterThan(0, (int) $m[1], "hammer child $seed did no work");
			$this->assertSame(0, (int) $m[2], "hammer child $seed read a torn cache file {$m[2]} times\n" . implode("\n", $reports));
		}

		$leftovers = array_diff(scandir($dir), array('.', '..', 'C_hammer_tag.cache.php'));
		$leftovers = preg_grep('/^(out|err)\.\d+$/', $leftovers, PREG_GREP_INVERT);
		$this->assertSame(array(), array_values($leftovers), 'a temporary file survived the run');

		foreach(scandir($dir) as $entry)
		{
			if($entry !== '.' && $entry !== '..')
			{
				@unlink($dir . $entry);
			}
		}
		@rmdir($dir);
	}

}
