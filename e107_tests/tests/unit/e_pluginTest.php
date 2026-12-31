<?php
	/**
	 * e107 website system
	 *
	 * Copyright (C) 2008-2018 e107 Inc (e107.org)
	 * Released under the terms and conditions of the
	 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
	 *
	 */


	class e_pluginTest extends \Test\Unit
	{

		/** @var e_plugin */
		private $ep;

		/** @var string[] plugins this test installed, to be given back in _after() */
		private $installedPlugins = array();

		protected function _before()
		{
			// require_once(e_HANDLER."e_marketplace.php");

			try
			{
				$this->ep = $this->make('e_plugin');
				$this->ep->__construct();
			}
			catch (Exception $e)
			{
				static::fail("Couldn't load e_plugin object: $e");
			}
		}

		/**
		 * Install a plugin for the length of one test.
		 *
		 * e107Test::testUrl() builds its assertions by walking every route in
		 * e107::getAddonConfig('e_url'), so a plugin installed and left behind
		 * silently changes how much that test covers. Recording the install
		 * here, rather than pairing it with an uninstall at the end of the test
		 * body, gives the plugin back when the test fails part way through too.
		 *
		 * @param string $plugin plugin folder name
		 * @return void
		 */
		private function havePluginInstalled($plugin)
		{
			// plugin_installflag, not e107::isInstalled(). Tests elsewhere write
			// plug_installed directly to make a plugin look installed without
			// installing one, so the preference answers for those fixtures as
			// well, and this test would give back something it never took.
			$wasInstalled = (bool) e107::getDb()->createQueryBuilder()
				->select('plugin_installflag')->from('plugin')
				->where('plugin_path', $plugin)->fetchOne();

			e107::getPlugin()->install($plugin);

			if(!$wasInstalled)
			{
				$this->installedPlugins[] = $plugin;
			}
		}

		protected function _after()
		{
			foreach($this->installedPlugins as $plugin)
			{
				e107::getPlugin()->uninstall($plugin);
			}

			$this->installedPlugins = array();
		}

		public function testGetInstalledWysiwygEditors()
		{
			if(e107::isInstalled('tinymce4'))
			{
				$expected = array('tinymce4'=>'TinyMce4');
				$result = $this->ep->getInstalledWysiwygEditors();

				$this->assertSame($expected,$result);
			}


		}
		/**
		 * Creates a dummy plugin entry to make sure such plugins are ignored
		 */
		public function testIgnoringOfInvalidPlugin()
		{
			$this->writeAppFile('e107_plugins/temptest/plugin.php', "\n");

			$detected = $this->ep->clearCache()->getDetected();

			$this->assertNotContains('temptest', $detected);
		}

		public function testClearCache()
		{

			$detected = $this->ep->clearCache()->getDetected();
			$num = e107::getDb()->count('plugin','(*)');
			$det = count($detected);
			$this->assertEquals($num,$det);

			// Simulate an orphaned plugin entry.
			$insert = array(
			 'plugin_name'          => "testClearCache",
			 'plugin_version'       => 1,
			 'plugin_path'          => 'missing_path',
			 'plugin_installflag'   => 1,
			 'plugin_addons'        => '',
			 'plugin_category'      => 'tools'
			);

			e107::getDb()->insert('plugin', $insert);


			$detected = $this->ep->clearCache()->getDetected();
			$num = e107::getDb()->count('plugin','(*)');
			$det = count($detected);
			$this->assertEquals($num,$det);

		}

		public function testOnlyTheScanSomebodyStartsForgetsAnInstalledPluginWhoseFolderIsGone()
		{
			$restore = $this->withCorePrefs(array('plug_installed' => array('missing_path_5550' => '1.0') + (array) e107::getConfig()->get('plug_installed')));

			try
			{
				e107::getConfig()->saveWithoutLog(false, true, false);

				$this->openAdminPage('e107_admin/plugin.php', '');
				self::assertArrayHasKey('missing_path_5550', (array) self::storedPrefsArray('SitePrefs')['plug_installed']);

				$this->openAdminPage('e107_admin/db.php', 'mode=plugin_scan');
				self::assertArrayNotHasKey('missing_path_5550', (array) self::storedPrefsArray('SitePrefs')['plug_installed']);
				self::assertArrayHasKey('user', (array) self::storedPrefsArray('SitePrefs')['plug_installed']);
			}
			finally
			{
				$restore();
			}
		}

		public function testAForgottenPluginCountsAsNotInstalledAtOnce()
		{
			$restore = $this->withCorePrefs(array('plug_installed' => array('missing_path_5550' => '1.0') + (array) e107::getConfig()->get('plug_installed')));

			try
			{
				self::assertTrue(e107::isInstalled('missing_path_5550'));
				$this->ep->forgetInstallsWithoutAFolder();
				self::assertFalse(e107::isInstalled('missing_path_5550'));
			}
			finally
			{
				$restore();
			}
		}

		public function testAnInstalledPluginThatCannotBeParsedIsNotForgotten()
		{
			$this->writeAppFile('e107_plugins/temptest/plugin.php', "\n");
			$restore = $this->withCorePrefs(array('plug_installed' => array('temptest' => '1.0') + (array) e107::getConfig()->get('plug_installed')));

			try
			{
				$this->ep->clearCache()->forgetInstallsWithoutAFolder();

				self::assertNotContains('temptest', $this->ep->getDetected());
				self::assertTrue(e107::isInstalled('temptest'));
			}
			finally
			{
				$restore();
			}
		}

		public function testNothingIsForgottenWhenNoInstalledPluginIsThere()
		{
			$restore = $this->withCorePrefs(array('plug_installed' => array('missing_path_5550' => '1.0', 'missing_path_5619' => '1.0')));

			try
			{
				$this->ep->forgetInstallsWithoutAFolder();

				self::assertTrue(e107::isInstalled('missing_path_5550'));
			}
			finally
			{
				$restore();
			}
		}

		public function testBuildAddonPrefList()
		{
			$this->havePluginInstalled('gallery');

            $newUrls = array('gallery'=>0, 'news'=>'news', 'rss_menu'=>0);

            e107::getConfig()->setData('e_url_list', $newUrls)->save(false,false,false);
			e107::getConfig()->setData('wysiwyg_list', array())->save(false,false,false);

			$urlsBefore = e107::pref('core', 'e_url_list');
			$userBefore = e107::pref('core', 'e_user_list');
			$wysiwygBefore = e107::pref('core', 'wysiwyg_list',array());

		//	print_r($wysiwygBefore);

			$this->ep->clearCache()->buildAddonPrefLists();

			$urlsAfter = e107::pref('core', 'e_url_list');
			$userAfter = e107::pref('core', 'e_user_list');
			$wysiwygAfter = e107::pref('core', 'wysiwyg_list');

		//	 print_r($wysiwygAfter);

			$this->assertEquals($urlsBefore['gallery'],$urlsAfter['gallery']);
			$this->assertEquals($userBefore['user'],$userAfter['user']);
			$this->assertNotSame($wysiwygBefore,$wysiwygAfter);

		}


		public function testGetInstallRequired()
		{
			$this->ep->load('user');

			$result = $this->ep->clearCache()->getInstallRequired();

			$this->assertFalse($result);

		}

		public function testIsInstallRequiredReadsTheRootAttribute()
		{
			$this->assertTrue(e_plugin::isInstallRequired(array('@attributes' => array('name' => 'Fixture', 'installRequired' => 'true'))));
			$this->assertFalse(e_plugin::isInstallRequired(array('@attributes' => array('name' => 'Fixture', 'installRequired' => 'false'))));
			$this->assertFalse(e_plugin::isInstallRequired(array('@attributes' => array('name' => 'Fixture'))));
			$this->assertFalse(e_plugin::isInstallRequired(array()));
		}

		public function testSetInstalled()
		{
			$this->ep->setInstalled('some-plugin', '1.3');

			$arr = $this->ep->getInstalled();

			$this->assertArrayHasKey('some-plugin', $arr);

			// print_r($arr);

		}


		public function testIsInstalled()
		{
			$result = $this->ep->clearCache()->load('user')->isInstalled();

			$this->assertTrue($result);
		}

		public function testGetDetected()
		{
			$result = $this->ep->clearCache()->getDetected();

			$hasBanner = in_array("banner", $result);

			$this->assertTrue($hasBanner);

			$hasUser = in_array("user", $result);

			$this->assertTrue($hasUser);
		}

		public function testIsDetectedTakesOnlyAFolderNameAsItIs()
		{
			$this->ep->clearCache();

			$this->assertTrue($this->ep->isDetected('gallery'));

			foreach(array('aaa_no_such_folder', 'Gallery', 'gallery/', '', '0', 0, true, null, array('gallery')) as $folder)
			{
				$this->assertFalse($this->ep->isDetected($folder), var_export($folder, true));
			}
		}

		public function testGetIcon()
		{
			$result = $this->ep->clearCache()->load('gallery')->getIcon(32);
			$expected = "<img src='./e107_plugins/gallery/images/gallery_32.png' alt=\"Gallery\"  class='icon S32'  />";
			self::assertSame($expected, $result);

			$result = $this->ep->clearCache()->load('gallery')->getIcon(32, 'path');
			$expected = '{e_PLUGIN}gallery/images/gallery_32.png';
			self::assertSame($expected, $result);
		}

		public function testGetInstalled()
		{
			$result = $this->ep->clearCache()->getInstalled();

			$this->assertNotEmpty($result['user']);

		}

		public function testGetFields()
		{
			e107::getPlugin()->uninstall('forum');
			$result = $this->ep->clearCache()->load('forum')->getFields(true);

		//	print_r($result);

			$this->assertEquals('LAN_PLUGIN_FORUM_NAME', $result['plugin_name']);
			$this->assertNotEmpty($result['plugin_id'], "plugin_id was empty" );
			$this->assertNotEmpty($result['plugin_path'], "plugin_path was empty" );
			$this->assertEmpty($result['plugin_installflag'], "plugin_installflag was true when it should be false");

			e107::getDb()->truncate('user_extended_struct');// reset.
		}

		/**
		 * Test check for global lan file.
		 */
		public function testHasLanGlobal()
		{
			$result = $this->ep->clearCache()->load('chatbox_menu')->hasLanGlobal();

			$this->assertEquals('chatbox_menu', $result);

			$result = $this->ep->clearCache()->load('alt_auth')->hasLanGlobal();

			$this->assertFalse($result);
		}

		public function testGetMeta()
		{
			$result = $this->ep->clearCache()->load('news')->getMeta();

			$this->assertEquals('news', $result['folder']);
			$this->assertEquals('menu', $result['category']);
		}

		public function testIsValidAddonMarkup()
        {
            $content = '<?php    

            ';
            $result = $this->ep->isValidAddonMarkup($content);
            $this->assertTrue($result);


            $content = ' <?php    ';
            $result = $this->ep->isValidAddonMarkup($content);
            $this->assertFalse($result);

            $content = ' ?>
            ';
            $result = $this->ep->isValidAddonMarkup($content);
            $this->assertFalse($result);

            $content = '<?php
            ?>';
            $result = $this->ep->isValidAddonMarkup($content);
            $this->assertTrue($result);

        }
	}
