<?php


	class e_library_managerTest extends \Codeception\Test\Unit
	{
		use \Test\BootedCli;
		use \Test\CorePrefs;

		/**
		 * Library manager whose file handler refuses every network read, so any
		 * accidental remote fetch during a unit run fails loudly instead of
		 * silently reaching the Internet.
		 *
		 * @var e_library_manager
		 */
		protected $lib;

		/** @var core_library */
		protected $corelib;

		/** @var string[] all core library machine names */
		protected $libraries = array();

		/** @var string[] the CDN-hosted subset (machine names starting "cdn.") */
		protected $cdnLibraries = array();

		protected function _before()
		{
			$blockingFile = $this->make('e_file', array(
				'getRemoteContent' => function($address)
				{
					throw new RuntimeException(
						"Unit tests must not fetch from the Internet. Blocked remote read of: $address. " .
						"CDN version detection is exercised offline against vendored header fixtures; " .
						"see testCdnFileReportsHardcodedVersion and testRefreshCdnFixtures."
					);
				},
			));

			try
			{
				$this->lib = $this->make('e_library_manager', array('fileHandler' => $blockingFile));
				$this->corelib = $this->make('core_library');
			}
			catch(Exception $e)
			{
				$this->fail($e->getMessage());
			}

			$coreLibraries = $this->corelib->config();

			$this->assertNotEmpty($coreLibraries);

			$this->libraries = array_keys($coreLibraries);
			$this->cdnLibraries = array_values(array_filter($this->libraries, function($name)
			{
				return strpos($name, 'cdn.') === 0;
			}));
		}

		/**
		 * Make sure the default lookup contains no callbacks.
		 */
		public function testDetectionCallbacks()
		{

			foreach($this->libraries as $name)
			{
				$this->lib->detect($name);
			}

			$lookups = $this->lib->getCallbackLog();

			foreach($lookups as $name)
			{
				$this->fail("'version' key is missing in core_library:config() -- " . $name);
			}


		}

		/**
		 * The hard-coded version of every library must match the version detected
		 * from the actual bundled file. CDN entries carry no local file of their
		 * own, so they are checked against their bundled local sibling (the same
		 * library at the "cdn."-stripped machine name), which ships in the repo.
		 * Reading local files keeps this offline while still catching drift
		 * between a CDN pin and the copy e107 actually ships.
		 */
		function testDetectionVersionConsistency()
		{

			foreach($this->libraries as $name)
			{
				$coded = $this->lib->detect($name);

				$localName = strpos($name, 'cdn.') === 0 ? (string) substr($name, strlen('cdn.')) : $name;
				$detected = $this->lib->detect($localName, true);

				$this->assertNotEmpty($coded['version'], "No coded version in core_library:config() -- $name");
				$this->assertNotEmpty($detected['version'], "No version detectable from the bundled file -- $localName");

				$this->assertSame($coded['version'], $detected['version'],
					"Version mismatch between '$name' (hard-coded {$coded['version']}) and the bundled " .
					"library '$localName' (file reports {$detected['version']}). Reconcile the pin in " .
					"core_library::config() with the copy under e107_web/lib/."
				);
			}


		}

		/**
		 * Every CDN library's declared version must appear in its resolved URL, so
		 * a version bump that forgets to move the pinned path (or vice versa) is
		 * caught. Pure string check, no I/O.
		 */
		public function testCdnUrlContainsVersion()
		{
			$this->assertNotEmpty($this->cdnLibraries, 'No cdn.* libraries found in core_library::config().');

			$config = $this->corelib->config();

			foreach($this->cdnLibraries as $name)
			{
				$version = $config[$name]['version'];
				$url = $this->lib->getPath($name);

				$this->assertNotFalse(strpos($url, $version),
					"CDN library '$name' pins version $version but that version does not appear in its " .
					"resolved URL ($url). The library_path/path and the version have drifted apart."
				);
			}
		}

		/**
		 * The hard-coded version of every CDN library must match what that CDN
		 * file reports about itself, exercising each entry's own version_arguments
		 * pattern. This is the check the test was originally written for, run
		 * offline: the CDN file's header is vendored as a fixture under
		 * tests/_data/library_headers/ and served through a stub file handler, so
		 * no network read happens. Regenerate the fixtures with
		 * testRefreshCdnFixtures whenever a CDN pin changes.
		 */
		public function testCdnFileReportsHardcodedVersion()
		{
			$config = $this->corelib->config();
			$fixtures = array();

			foreach($this->cdnLibraries as $name)
			{
				$fixturePath = $this->fixtureDir() . $name;
				$this->assertFileExists($fixturePath,
					"Missing CDN header fixture for '$name'. Run testRefreshCdnFixtures to snapshot it " .
					"(see the method's skip message for the command)."
				);
				$url = $this->fileUrl($config[$name], $config[$name]['version_arguments']['file']);
				$fixtures[$url] = file_get_contents($fixturePath);
			}

			$servingFile = $this->make('e_file', array(
				'getRemoteContent' => function($address) use ($fixtures)
				{
					if(!array_key_exists($address, $fixtures))
					{
						throw new RuntimeException(
							"No header fixture for $address. A CDN library was added or its pin moved; " .
							"run testRefreshCdnFixtures to snapshot it."
						);
					}
					return $fixtures[$address];
				},
			));

			$cdnLib = $this->make('e_library_manager', array('fileHandler' => $servingFile));

			foreach($this->cdnLibraries as $name)
			{
				$coded = $config[$name]['version'];
				$detected = $cdnLib->detect($name, true);

				$this->assertNotEmpty($detected['version'],
					"The CDN file for '$name' reported no version. Its version_arguments pattern may no " .
					"longer match the file, or the fixture is stale (run testRefreshCdnFixtures)."
				);
				$this->assertSame($coded, $detected['version'],
					"'$name' is pinned to $coded but its CDN file reports {$detected['version']}. Either " .
					"the pin is stale or the header fixture needs refreshing (run testRefreshCdnFixtures)."
				);
			}
		}

		public function testTheCdnjsProviderServesEveryCoreCdnLibraryFromCdnjs()
		{
			$libraries = $this->librariesWithCdnjsChosen();

			foreach($this->cdnLibraries as $name)
			{
				foreach($this->fileUrls($libraries[$name]) as $url)
				{
					self::assertSame(1, preg_match('#^https://cdnjs\.cloudflare\.com/ajax/libs/[\w.-]+/'.preg_quote($libraries[$name]['version'], '#').'/(?!dist/)#', $url),
						"'$name' with cdnjs chosen loads $url; cdnjs serves an npm package's build without its dist/ folder"
					);
				}
			}
		}

		/**
		 * @dataProvider librariesMovedToCdnjs
		 * @param string $name
		 * @param string[] $addresses
		 */
		public function testTheCdnjsProviderLoadsEachMovedLibraryFromAnAddressCdnjsServes($name, $addresses)
		{
			$libraries = $this->librariesWithCdnjsChosen();

			self::assertSame($addresses, $this->fileUrls($libraries[$name]));
		}

		/**
		 * @return array[] each library the cdnjs provider moves, with the addresses cdnjs answered 200 for on 2026-12-12
		 */
		public function librariesMovedToCdnjs()
		{
			return array(
				'jQuery Once' => array('cdn.jquery.once', array(
					'https://cdnjs.cloudflare.com/ajax/libs/jquery-once/2.2.3/jquery.once.min.js',
				)),
				'Bootstrap 4' => array('cdn.bootstrap4', array(
					'https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/4.3.1/js/bootstrap.bundle.min.js',
					'https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/4.3.1/css/bootstrap.min.css',
				)),
				'Bootstrap 5' => array('cdn.bootstrap5', array(
					'https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.2.3/js/bootstrap.bundle.min.js',
					'https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.2.3/css/bootstrap.min.css',
				)),
				'x-editable'  => array('cdn.bootstrap.editable', array(
					'https://cdnjs.cloudflare.com/ajax/libs/x-editable/1.5.1/bootstrap-editable/js/bootstrap-editable.min.js',
					'https://cdnjs.cloudflare.com/ajax/libs/x-editable/1.5.1/bootstrap-editable/css/bootstrap-editable.css',
				)),
			);
		}

		public function testTheCdnjsProviderLeavesBootstrapAPluginRePointsAndMovesAFileListItGives()
		{
			$libraries = $this->librariesWithCdnjsFixture('e107_tests_cdnjs_repoint');

			self::assertSame(array(
				'https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js',
				'https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css',
			), $this->fileUrls($libraries['cdn.bootstrap5']), "core's definition a plugin re-points keeps the files that address serves");
			self::assertSame(array(
				'https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/4.3.1/js/bootstrap.min.js',
				'https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/4.3.1/css/bootstrap.min.css',
			), $this->fileUrls($libraries['cdn.bootstrap4']), "a plain list of files on core's address moves with the rest");
		}

		public function testTheCdnjsProviderLeavesBootstrapOnAPathAPluginGivesIt()
		{
			$core = $this->corelib->config();

			$libraries = $this->librariesWithCdnjsFixture('e107_tests_cdnjs_path');

			self::assertSame(array(
				$core['cdn.bootstrap5']['library_path'].'/dist/js/bootstrap.bundle.min.js',
				$core['cdn.bootstrap5']['library_path'].'/dist/css/bootstrap.min.css',
			), $this->fileUrls($libraries['cdn.bootstrap5']));
		}

		public function testTheCdnjsProviderMovesACopyOfBootstrapThatGivesNoVersionToCoresVersion()
		{
			$libraries = $this->librariesWithCdnjsFixture('e107_tests_cdnjs_versionless');
			$moved = $this->librariesMovedToCdnjs();

			self::assertSame($moved['Bootstrap 4'][1], $this->fileUrls($libraries['cdn.bootstrap4']));
			self::assertSame($moved['Bootstrap 5'][1], $this->fileUrls($libraries['cdn.bootstrap5']));
		}

		public function testTheCdnjsProviderMovesTheFilesOfAVariantAPluginGivesBootstrap()
		{
			$libraries = $this->librariesWithCdnjsFixture('e107_tests_cdnjs_variant');
			$bootstrap = $libraries['cdn.bootstrap5'];

			self::assertSame(array(
				'https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.2.3/js/bootstrap.bundle.js',
				'https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.2.3/css/bootstrap.css',
			), $this->fileUrls(array('files' => $bootstrap['variants']['dev']['files']) + $bootstrap));
		}

		public function testTheCdnjsProviderGivesAPluginsCopyOfXEditableTheStylesheetCdnjsHas()
		{
			$libraries = $this->librariesWithCdnjsFixture('e107_tests_cdnjs_editable');

			self::assertSame(array(
				'https://cdnjs.cloudflare.com/ajax/libs/x-editable/1.5.1/bootstrap-editable/js/bootstrap-editable.min.js',
				'https://cdnjs.cloudflare.com/ajax/libs/x-editable/1.5.1/bootstrap-editable/css/bootstrap-editable.css',
			), $this->fileUrls($libraries['cdn.bootstrap.editable']));
		}

		public function testTheCdnjsProviderLeavesAnXEditableWithoutAnUnminifiedVariantItsOwnStylesheet()
		{
			$core = $this->corelib->config();

			$libraries = $this->librariesWithCdnjsFixture('e107_tests_cdnjs_editable_bare');

			self::assertSame(array_keys($core['cdn.bootstrap.editable']['files']['css']), array_keys($libraries['cdn.bootstrap.editable']['files']['css']));
		}

		public function testCoreLibraryPresence()
		{
			$coreLibraries = $this->corelib->config();

			foreach($coreLibraries as $id => $item)
			{
				$path = $this->lib->getPath($id);

				if(strpos($path, 'http') === 0)
				{
					// CDN libraries: presence is verified offline against the
					// vendored header fixtures (testCdnFileReportsHardcodedVersion)
					// and refreshed by testRefreshCdnFixtures, never by hitting the
					// network from a unit test.
					continue;
				}

				if(empty($item['files']))
				{
					continue;
				}

				foreach($item['files'] as $v)
				{
					foreach($v as $file => $info)
					{
						$this->assertStringNotContainsString('//', $path);
						$this->assertFileExists($path . $file);
					}
				}
			}
		}

		public function testAdminAreaLoadsCoreCopyOfALibraryAThemePointsAtItsOwnSubfolder()
		{
			$coreLibraries = $this->corelib->config();

			$library = $this->loadWithLibraryPath('bootstrap5', '{THEME}vendor/bootstrap', true);

			$this->assertTrue($library['installed'], 'The admin area reported core Bootstrap 5 missing: '.var_export($library, true));
			$this->assertSame($coreLibraries['bootstrap5']['library_path'], $library['library_path']);
			$this->assertGreaterThan(0, $library['loaded']);
		}

		public function testFrontEndReportsALibraryMissingFromTheThemesSubfolderAsNotFound()
		{
			$library = $this->loadWithLibraryPath('bootstrap5', '{THEME}vendor/bootstrap', false);

			$this->assertFalse($library['installed']);
			$this->assertSame('{THEME}vendor/bootstrap', $library['library_path']);
			$this->assertSame('Not Found!', $library['error']);
		}

		/**
		 * Loads $name in a booted child after pointing its library_path at $path, as a site theme's config_alter() would.
		 *
		 * @param string $name
		 * @param string $path
		 * @param bool $adminArea
		 * @return array installed, library_path, error and loaded, as the child's load() returned them
		 */
		private function loadWithLibraryPath($name, $path, $adminArea)
		{
			$cacheId = var_export('Library_'.($adminArea ? 'AdminArea' : 'UserArea').'_'.$name, true);

			$php = "\$manager = e107::getLibrary(); ".
				"\$info = &\$manager->info(".var_export($name, true)."); ".
				"\$info['library_path'] = ".var_export($path, true)."; ".
				"e107::getCache()->clear(".$cacheId.", true); ".
				"\$library = \$manager->load(".var_export($name, true)."); ".
				"e107::getCache()->clear(".$cacheId.", true); ".
				"echo PHP_EOL.'LIBRARY:'.json_encode(array('installed' => \$library['installed'], 'library_path' => \$library['library_path'], ".
				"'error' => isset(\$library['error']) ? \$library['error'] : null, 'loaded' => \$library['loaded'])).PHP_EOL;";

			list($output) = $this->runInBootedCliDefining($adminArea ? array('e_ADMIN_AREA' => true) : array(), $php);

			return self::reportedAfter($output, 'LIBRARY:', 'the child loading '.$name);
		}

		/**
		 * Regenerates the vendored CDN header fixtures from the live CDNs. This is
		 * the one place allowed to touch the Internet, and it is skipped unless
		 * explicitly requested, so an ordinary unit run stays fully offline. Run
		 * it after changing any CDN pin:
		 *
		 *   E107_REFRESH_LIBRARY_FIXTURES=1 vendor/bin/codecept run unit \
		 *       e_library_managerTest:testRefreshCdnFixtures
		 *
		 * A dead pin (fetch failure) fails the refresh loudly, which is how CDN
		 * presence is policed now that the unit suite no longer probes URLs.
		 */
		public function testRefreshCdnFixtures()
		{
			if(!getenv('E107_REFRESH_LIBRARY_FIXTURES'))
			{
				$this->markTestSkipped(
					'Set E107_REFRESH_LIBRARY_FIXTURES=1 to regenerate the CDN header fixtures from the live CDNs.'
				);
			}

			$realFile = e107::getFile();
			$config = $this->corelib->config();

			foreach($this->cdnLibraries as $name)
			{
				$url = $this->fileUrl($config[$name], $config[$name]['version_arguments']['file']);
				$content = $realFile->getRemoteContent($url);

				$this->assertNotEmpty($content, "Failed to fetch $url for '$name' (dead CDN pin?).");

				file_put_contents($this->fixtureDir() . $name, substr($content, 0, 4096));
				codecept_debug("Refreshed CDN header fixture: $name <- $url");
			}
		}

		/**
		 * @param array $prefs more core preferences to set while it builds
		 * @return array[] every registered library, as {@see e_library_manager::info()} builds it with cdnjs chosen
		 */
		private function librariesWithCdnjsChosen(array $prefs = array())
		{
			$lib = $this->lib;

			return $this->withCdnjsChosen(function () use ($lib)
			{
				return $lib->info(null, true);
			}, $prefs);
		}

		/**
		 * @param string $plugin a fixture plugin under tests/_data/cdnjs/, put in place and enabled while the libraries build
		 * @return array[] every registered library, as {@see e_library_manager::info()} builds it with cdnjs chosen
		 */
		private function librariesWithCdnjsFixture($plugin)
		{
			$this->getModule('\Helper\Unit')->writeAppFile('e107_plugins/'.$plugin.'/e_library.php', file_get_contents(codecept_data_dir().'cdnjs/'.$plugin.'/e_library.php'));
			$list = (array) e107::pref('core', 'e_library_list');
			$list[$plugin] = $plugin;

			return $this->librariesWithCdnjsChosen(array('e_library_list' => $list));
		}

		/**
		 * @param callable $run
		 * @param array $prefs more core preferences to set while it runs
		 * @return mixed what $run returns, run with cdnjs chosen as the CDN provider
		 */
		private function withCdnjsChosen(callable $run, array $prefs = array())
		{
			$restore = $this->withCorePrefs(array('e_jslib_cdn_provider' => 'cdnjs') + $prefs);

			try
			{
				return $run();
			}
			finally
			{
				$restore();
			}
		}

		/**
		 * @param array $library
		 * @return string[] the URL each of its files loads from, in the order it lists them
		 */
		private function fileUrls($library)
		{
			$urls = array();

			foreach($library['files'] as $files)
			{
				foreach(array_keys($files) as $file)
				{
					$urls[] = $this->fileUrl($library, $file);
				}
			}

			return $urls;
		}

		/**
		 * The URL a library's file loads from, resolved exactly as {@see e_library_manager::getVersion()} builds it.
		 * @param array $library one core_library::config() entry
		 * @param string $file a key of its files, or its version_arguments file
		 * @return string
		 */
		private function fileUrl($library, $file)
		{
			$libraryPath = e107::getParser()->replaceConstants($library['library_path']);
			$libraryPath = ($library['path'] !== '' ? rtrim($libraryPath, '/') . '/' . $library['path'] : $libraryPath);
			$libraryPath = rtrim($libraryPath, '/');

			return $libraryPath . '/' . $file;
		}

		/**
		 * @return string trailing-slash directory holding the CDN header fixtures
		 */
		private function fixtureDir()
		{
			return codecept_data_dir('library_headers/');
		}

	}
