<?php
	/**
	 * e107 website system
	 *
	 * Copyright (C) 2008-2018 e107 Inc (e107.org)
	 * Released under the terms and conditions of the
	 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
	 *
	 */


	class e107pluginTest extends \Codeception\Test\Unit
	{

		/** @var e107plugin */
		protected $ep;

		/** @var array<string,mixed>|null the search preferences' handler lists before this test changed them */
		private $searchHandlerState = null;

		/** @var array<string,bool> plugin folder => whether it was installed before this test installed it */
		private $pluginState = array();

		/** @var array<string,mixed> url_* core preferences before this test seeded them */
		private $urlPrefState = array();

		/** @var string[] comment types this test wrote comments for */
		private $fixtureCommentTypes = array();

		protected function _before()
		{
			try
			{
				$this->ep = $this->make('e107plugin');
			}
			catch (Exception $e)
			{
				$this->assertTrue(false, "Couldn't e107_plugin object");
			}

		}

		/**
		 * Seed url_* core preferences, undone by {@see e107pluginTest::_after()}.
		 *
		 * @param array $values pref name => value to seed
		 * @return void
		 */
		private function seedUrlPrefs(array $values)
		{
			$config = e107::getConfig();

			foreach($values as $pref => $value)
			{
				if(!array_key_exists($pref, $this->urlPrefState))
				{
					$this->urlPrefState[$pref] = $config->get($pref);
				}

				$config->set($pref, $value);
			}
		}

		/**
		 * Install a plugin for the length of one test, from a known state, given back by {@see e107pluginTest::_after()} pass or fail.
		 *
		 * @param string $plugin plugin folder name
		 * @return mixed whatever {@see e107plugin::install_plugin_xml()} returned
		 */
		private function havePluginInstalled($plugin)
		{
			if(!array_key_exists($plugin, $this->pluginState))
			{
				$this->pluginState[$plugin] = $this->pluginIsInstalled($plugin);
			}

			if($this->pluginIsInstalled($plugin))
			{
				e107::getPlugin()->install_plugin_xml($plugin, 'uninstall', array('delete_tables' => true, 'delete_xfields' => true));
			}

			return e107::getPlugin()->install_plugin_xml($plugin, 'install');
		}

		/**
		 * @param string $plugin plugin folder name
		 * @return bool whether the plugin table flags it installed
		 */
		private function pluginIsInstalled($plugin)
		{
			return (bool) e107::getDb()->retrieve('plugin', 'plugin_installflag', "plugin_path = '".e107::getParser()->toDB($plugin)."'");
		}

		/**
		 * @param string $plugin plugin folder name
		 * @return bool whether a user_extended column the plugin added is still there
		 */
		private function pluginLeftExtendedFields($plugin)
		{
			foreach((array) e107::getDb()->fields('user_extended') as $column)
			{
				if(strpos($column, 'user_plugin_'.$plugin.'_') === 0)
				{
					return true;
				}
			}

			return false;
		}

		/**
		 * Put back every plugin's installed state, then what this test seeded, pass or fail.
		 */
		protected function _after()
		{
			foreach($this->pluginState as $plugin => $wasInstalled)
			{
				$isInstalled = $this->pluginIsInstalled($plugin);

				if($wasInstalled && !$isInstalled)
				{
					e107::getPlugin()->install_plugin_xml($plugin, 'install');
				}
				elseif(!$wasInstalled && ($isInstalled || $this->pluginLeftExtendedFields($plugin)))
				{
					e107::getPlugin()->install_plugin_xml($plugin, 'uninstall', array('delete_tables' => true, 'delete_xfields' => true));
				}
			}

			$this->pluginState = array();

			foreach($this->urlPrefState as $pref => $value)
			{
				e107::getConfig()->set($pref, $value);
			}

			$this->urlPrefState = array();

			foreach($this->fixtureCommentTypes as $type)
			{
				e107::getDb()->delete('comments', "comment_type = '" . $type . "'");
			}

			$this->fixtureCommentTypes = array();

			$this->restoreSearchHandlers();
		}


		public function testGetPluginRecord()
		{
			$obj = $this->ep;
			$result = $obj::getPluginRecord('banner');

		//	print_r($result);

			$this->assertEquals("LAN_PLUGIN_BANNER_NAME", $result['plugin_name']);


		}

		public function testManageCommentsRemovesOnlyTheGivenCommentTypes()
		{
			$types = array('e107_tests_cmt_a', 'e107_tests_cmt_b', 'e107_tests_cmt_kept');
			$this->haveCommentsOfTypes($types);

			e107::getPlugin()->manage_comments('remove', array('e107_tests_cmt_a', 'e107_tests_cmt_b'));

			$this->assertSame(array('e107_tests_cmt_kept'), $this->remainingCommentTypes($types));
		}

		/**
		 * An empty list names no comment type, so it must not reach the query as a delete without a condition.
		 */
		public function testManageCommentsRefusesAnEmptyList()
		{
			$types = array('e107_tests_cmt_kept');
			$this->haveCommentsOfTypes($types);
			$total = (int) e107::getDb()->count('comments');

			$this->assertFalse(e107::getPlugin()->manage_comments('remove', array()));
			$this->assertFalse(e107::getPlugin()->manage_comments('remove', array('')));
			$this->assertSame($total, (int) e107::getDb()->count('comments'));
			$this->assertSame($types, $this->remainingCommentTypes($types));
		}

		/**
		 * @param string[] $types one comment is written for each, and removed again when the test ends
		 * @return void
		 */
		private function haveCommentsOfTypes(array $types)
		{
			foreach($types as $type)
			{
				$written = e107::getDb()->insert('comments', array(
					'comment_item_id'     => 1,
					'comment_subject'     => 'Fixture',
					'comment_author_id'   => 1,
					'comment_author_name' => 'fixture',
					'comment_datestamp'   => time(),
					'comment_comment'     => 'Fixture comment',
					'comment_blocked'     => 0,
					'comment_ip'          => '127.0.0.1',
					'comment_type'        => $type,
					'comment_lock'        => 0,
					'comment_share'       => 0,
				));

				$this->assertNotEmpty($written, 'The fixture comment of type ' . $type . ' was not written.');
			}

			$this->fixtureCommentTypes = array_merge($this->fixtureCommentTypes, $types);
		}

		/**
		 * @param string[] $types
		 * @return string[] those of $types that still have a comment
		 */
		private function remainingCommentTypes(array $types)
		{
			$remaining = array();

			foreach($types as $type)
			{
				if(e107::getDb()->count('comments', '(*)', "WHERE comment_type = '" . $type . "'"))
				{
					$remaining[] = $type;
				}
			}

			return $remaining;
		}

		public function testRebuildUrlConfig()
		{
			$chosenConfig = array('news' => 'core/sef');
			$staleAliases = array('zz' => array('gone' => 'no-such-module'));

			$this->seedUrlPrefs(array(
				'url_config'    => $chosenConfig,
				'url_modules'   => array(),
				'url_locations' => array(),
				'url_aliases'   => $staleAliases,
			));

			$modules = eRouter::adminReadModules();
			$config = eRouter::adminBuildConfig($chosenConfig, $modules);

			$expected = array(
				'url_modules'   => $modules,
				'url_config'    => $config,
				'url_locations' => eRouter::adminBuildLocations($modules),
				'url_aliases'   => eRouter::adminSyncAliases($staleAliases, $config),
			);

			$this->assertNotEquals($chosenConfig, $expected['url_config']);
			$this->assertNotEquals($staleAliases, $expected['url_aliases']);

			$this->ep->rebuildUrlConfig();

			foreach($expected as $pref => $value)
			{
				$this->assertEquals($value, e107::getConfig()->get($pref), $pref . ' was not persisted');
			}

			$written = e107::getConfig()->get('url_config');
			$this->assertEquals($chosenConfig['news'], $written['news'], 'a readable custom location must survive the rebuild');
		}


		public function testXmlExtendedFields()
		{
			// $ret = $this->ep->parse_plugin_xml('_blank');
			//	var_export($this->ep->plug_vars);

			$this->ep->plugFolder = 'test';

			$extendedVars = array (
		    'field' =>   array (
			      0 =>   array (
			        '@attributes' => array ('name' => 'custom', 'type' => 'EUF_TEXTAREA',    'default' => '0',   'active' => 'true',),
			        '@value' => '',
			      ),
			      1 =>  array (
			        '@attributes' => array ('name' => 'custom2', 'type' => 'EUF_ADDON', 'data' => 'str', 'default' => '0', 'active' => 'true', 'system' => 'false', 'text' => 'My Label' ),
			        '@value' => '',
			      ),

			      2 =>  array (
			        '@attributes' => array ('name' => 'custom3', 'type' => 'EUF_ADDON', 'data' => 'str', 'default' => 'hello', 'active' => 'true', 'system' => 'true', 'text' => 'Another Label' ),
			        '@value' => '',
			      ),
		     )
			);

			$expected = array ( 
				0 => array (  
					'name' => 'plugin_test_custom',  
					'attrib' =>array ( 'name' => 'custom', 'type' => 'EUF_TEXTAREA', 'default' => '0', 'active' => 'true', 'deprecate' => NULL, 'system' => true,  ),  
					'source' => 'plugin_test',
				),
				1 => array (  
					'name' => 'plugin_test_custom2',  
					'attrib' =>array ( 'name' => 'custom2', 'type' => 'EUF_ADDON', 'data' => 'str', 'default' => '0', 'active' => 'true', 'system' => false, 'text' => 'My Label', 'deprecate' => NULL,  ),  
					'source' => 'plugin_test',
				),
				2 => array (  
					'name' => 'plugin_test_custom3',  
					'attrib' =>array ( 'name' => 'custom3', 'type' => 'EUF_ADDON', 'data' => 'str', 'default' => 'hello', 'active' => 'true', 'system' => true, 'text' => 'Another Label', 'deprecate' => NULL,  ),  
					'source' => 'plugin_test',
				), 
			); 

			$result = $this->ep->XmlExtendedFields('test', $extendedVars);

			$this->assertEquals($expected, $result);

		//	var_export($result);


		}

		public function testUninstallKeepsAddonExtendedFieldsUnlessAskedToDelete()
		{
			$this->havePluginInstalled('_blank');
			$this->assertSame(array(true, true), $this->extendedFieldStorage('plugin__blank_field1'));

			e107::getPlugin()->install_plugin_xml('_blank', 'uninstall', array('delete_tables' => true));
			$this->assertSame(array(true, true), $this->extendedFieldStorage('plugin__blank_field1'), "An uninstall that keeps extended fields removed one declared in e_user.php");

			e107::getPlugin()->install_plugin_xml('_blank', 'install');
			e107::getPlugin()->install_plugin_xml('_blank', 'uninstall', array('delete_tables' => true, 'delete_xfields' => true));
			$this->assertSame(array(false, false), $this->extendedFieldStorage('plugin__blank_field1'), "An uninstall asked to delete extended fields kept one declared in e_user.php");
		}

		public function testAKeptAddonExtendedFieldIsOfferedToMembersOnlyWhileItsPluginIsInstalled()
		{
			e107::getUserExt();
			$this->havePluginInstalled('_blank');
			$this->assertSame(EUF_ADDON, e107::getUserExt()->getFieldType('user_plugin__blank_field3'), "The install request does not know the field it has just added");

			e107::getPlugin()->install_plugin_xml('_blank', 'uninstall', array('delete_tables' => true));
			$this->assertFalse((new e107_user_extended())->getFieldType('user_plugin__blank_field3'), "A kept field of an uninstalled plugin is still offered to members");

			e107::getPlugin()->install_plugin_xml('_blank', 'install');
			$this->assertSame(EUF_ADDON, (new e107_user_extended())->getFieldType('user_plugin__blank_field3'));
		}

		public function testAKeptRequiredAddonExtendedFieldIsNotDemandedOnceItsPluginIsUninstalled()
		{
			$this->havePluginInstalled('_blank');
			$member = $this->memberMissingOnly('plugin__blank_field3');
			$this->assertTrue(force_userupdate($member), "A required field of an installed plugin is not demanded, so this test proves nothing");

			e107::getPlugin()->install_plugin_xml('_blank', 'uninstall', array('delete_tables' => true));
			$this->assertFalse(force_userupdate($member), "Members are sent to fill in a field no form offers them");
		}

		/**
		 * @param string $missing extended field name, without the user_ column prefix
		 * @return array a member whose every other required field, extended or not, holds a value
		 */
		private function memberMissingOnly($missing)
		{
			$member = array('user_email' => 'member@example.com', 'user_realname' => 'Member', 'user_signature' => 'Member', 'user_image' => 'member.png', 'user_timezone' => 'UTC', 'user_class' => '3');

			foreach((array) e107::getDb()->retrieve('user_extended_struct', 'user_extended_struct_name', 'user_extended_struct_required = 1', true) as $row)
			{
				if($row['user_extended_struct_name'] !== $missing)
				{
					$member['user_'.$row['user_extended_struct_name']] = 'filled';
				}
			}

			return $member;
		}

		/**
		 * @param string $name extended field name, without the user_ column prefix
		 * @return bool[] whether the field's definition exists, then whether its user_extended column does
		 */
		private function extendedFieldStorage($name)
		{
			return array(
				(bool) e107::getUserExt()->user_extended_field_exist($name),
				in_array('user_'.$name, (array) e107::getDb()->fields('user_extended'), true),
			);
		}

		public function testXmlSiteLinks()
		{
			$plugVars = array (
				  '@attributes' =>
				  array (
				    'name' => 'Multiple Languages',
				    'lan' => '',
				    'version' => '1.0.3',
				    'date' => '2015-06-04',
				    'compatibility' => '2.0',
				    'installRequired' => 'true',
				  ),
				  'author' =>
				  array (
				    '@attributes' =>
				    array (
				      'name' => 'cameron',
				      'url' => 'http://e107.org',
				    ),
				    '@value' => '',
				  ),
				  'summary' =>
				  array (
				    '@attributes' =>
				    array (
				      'lan' => '',
				    ),
				    '@value' => 'Multi-Language tools for e107',
				  ),
				  'description' =>
				  array (
				    '@attributes' =>
				    array (
				      'lan' => '',
				    ),
				    '@value' => 'Multi-Language tools for e107',
				  ),
				  'keywords' =>
				  array (
				    'word' =>
				    array (
				      0 => 'multilanguage',
				      1 => 'sync',
				    ),
				  ),
				  'category' => 'manage',
				  'copyright' => '',
				  'adminLinks' =>
				  array (
				    'link' =>
				    array (
				      0 =>
				      array (
				        '@attributes' =>
				        array (
				          'url' => 'admin_config.php',
				          'description' => '',
				          'icon' => 'images/multilan_32.png',
				          'iconSmall' => 'images/multilan_16.png',
				          'icon128' => 'images/multilan_128.png',
				          'primary' => 'true',
				        ),
				        '@value' => 'LAN_CONFIGURE',
				      ),
				    ),
				  ),
				  'siteLinks' =>
				  array (
				    'link' =>
				    array (
				      0 =>
				      array (
				        '@attributes' =>
				        array (
				          'url' => '#',
				          'function' => 'language',
				          'icon' => '',
				          'description' => 'Choose Language',
				          'perm' => 'admin',
				        ),
				        '@value' => 'LAN_MULTILAN_NAVICON',
				      ),
				    ),
				  ),
				  'userClasses' =>
				  array (
				    'class' =>
				    array (
				      0 =>
				      array (
				        '@attributes' =>
				        array (
				          'name' => 'TRANSLATE_ME',
				          'description' => 'Items requiring translation and the team members who do it.',
				        ),
				        '@value' => '',
				      ),
				      1 =>
				      array (
				        '@attributes' =>
				        array (
				          'name' => 'REVIEW_ME',
				          'description' => 'Items that have been auto-translated and require reivew and the team members who do it.',
				        ),
				        '@value' => '',
				      ),
				    ),
				  ),
				  'folder' => 'multilan',
				  'files' =>
				  array (
				    3 => 'admin_config.php',
				    4 => 'bing.class.php',
				    5 => 'e_admin.php',
				    6 => 'e_footer.php',
				    7 => 'e_help.php',
				    8 => 'e_meta.php',
				    9 => 'e_module.php',
				    10 => 'e_shortcode.php',
				    11 => 'e_sitelink.php',
				    12 => 'images',
				    13 => 'multilan.css',
				    14 => 'multilan.zip',
				    15 => 'plugin.xml',
				    16 => 'README.md',
				    17 => 'test.php',
				  ),
				  'administration' =>
				  array (
				    'icon' => 'images/multilan_32.png',
				    'caption' => '',
				    'iconSmall' => 'images/multilan_16.png',
				    'configFile' => 'admin_config.php',
				  ),
				);

			$status = $this->ep->XmlSiteLinks('install', $plugVars);

			$this->assertTrue($status, "Site link insertion failed");

			$actual = e107::getDb()->retrieve('links', '*', "link_owner = 'multilan' ");

			$expected = array (
			  'link_id' => '12',
			  'link_name' => 'LAN_MULTILAN_NAVICON',
			  'link_url' => '#',
			  'link_description' => '',
			  'link_button' => '',
			  'link_category' => '1',
			  'link_order' => '11',
			  'link_parent' => '0',
			  'link_open' => '0',
			  'link_class' => '254',
			  'link_function' => 'multilan::language',
			  'link_sefurl' => '',
			  'link_owner' => 'multilan',
			);

			$unimportant_keys = ['link_id', 'link_order'];
			foreach ($unimportant_keys as $unimportant_key)
			{
				unset($expected[$unimportant_key]);
				unset($actual[$unimportant_key]);
			}

			// Filter out cruft from MYSQL_BOTH database output
			foreach ($actual as $key => $value)
			{
				if (is_int($key)) unset($actual[$key]);
			}

			$this->assertEquals($expected,$actual);

			$status = $this->ep->XmlSiteLinks('uninstall',$plugVars);

			$this->assertTrue($status);

			$tmp = e107::getDb()->retrieve('links', '*', "link_owner = 'multilan' ");

			$actual = (empty($tmp)) ? true : false;

			$this->assertTrue($actual, "Link still exists after supposed removal");


		}

		public function testInstallingAPluginRegistersItsSearchArea()
		{
			$this->searchConfig()->removePref('plug_handlers/chatbox_menu')->save(false, true, false);

			$this->havePluginInstalled('chatbox_menu');

			$stored = $this->storedSearchPrefs();
			$this->assertTrue(isset($stored['plug_handlers']['chatbox_menu']), 'The plugin installer left the chatbox search area unregistered');
		}

		public function testManageSearchRegistersAnAreaOnceAndAReinstallKeepsItsClass()
		{
			$this->searchConfig()->removePref('plug_handlers/chatbox_menu')->save(false, true, false);

			e107::getPlugin()->manage_search('install', 'chatbox_menu');

			$stored = $this->storedSearchPrefs();
			$this->assertTrue(isset($stored['plug_handlers']['chatbox_menu']), 'Installing the chatbox left its search area unregistered');
			$this->assertSame(0, (int) $stored['plug_handlers']['chatbox_menu']['class']);

			$this->searchConfig()->setPref('plug_handlers/chatbox_menu', array('class' => 255) + $stored['plug_handlers']['chatbox_menu'])->save(false, true, false);

			foreach(array('uninstall', 'install', 'upgrade', 'refresh') as $action)
			{
				e107::getPlugin()->manage_search($action, 'chatbox_menu');
			}

			$this->assertSame(255, (int) $this->storedSearchPrefs()['plug_handlers']['chatbox_menu']['class'], 'Reinstalling the chatbox reopened a search area its administrator had closed');
		}

		/**
		 * The search configuration, its handler lists remembered first for {@see e107pluginTest::restoreSearchHandlers()}.
		 *
		 * @return e_pref
		 */
		private function searchConfig()
		{
			$config = e107::getConfig('search');

			if($this->searchHandlerState === null)
			{
				$this->searchHandlerState = array_intersect_key($config->getPref(), array_flip(array('plug_handlers', 'comments_handlers')));
			}

			return $config;
		}

		/**
		 * @return void
		 */
		private function restoreSearchHandlers()
		{
			if($this->searchHandlerState === null)
			{
				return;
			}

			$config = e107::getConfig('search');

			foreach(array('plug_handlers', 'comments_handlers') as $key)
			{
				if(array_key_exists($key, $this->searchHandlerState))
				{
					$config->setPref($key, $this->searchHandlerState[$key]);
				}
				else
				{
					$config->removePref($key);
				}
			}

			$config->save(false, true, false);
			$this->searchHandlerState = null;
		}

		/**
		 * @return array the search preferences as the database holds them
		 */
		private function storedSearchPrefs()
		{
			return e107::unserialize(e107::getDb()->retrieve('core', 'e107_value', "e107_name = 'search_prefs'"));
		}
	}
