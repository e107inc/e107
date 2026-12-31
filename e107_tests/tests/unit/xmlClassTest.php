<?php
	/**
	 * Created by PhpStorm.
	 * User: Wiz
	 * Date: 11/15/2018
	 * Time: 12:01 PM
	 */


	class xmlClassTest extends \Test\Unit
	{
		use \Test\AdminLogRows;

		const SECRET = '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';

		const RAW_XML = '<?xml version="1.0" encoding="UTF-8"?>
				<feed xmlns:yt="http://www.youtube.com/xml/schemas/2015" xmlns:media="http://search.yahoo.com/mrss/" xmlns="http://www.w3.org/2005/Atom">
				 <link rel="self" href="http://www.youtube.com/feeds/videos.xml?channel_id=UC7vv3cBq14FRXajteZt6FEg"/>
				 <id>yt:channel:UC7vv3cBq14FRXajteZt6FEg</id>
				 <yt:channelId>UC7vv3cBq14FRXajteZt6FEg</yt:channelId>
				 <title>egucom2014</title>
				 <link rel="alternate" href="https://www.youtube.com/channel/UC7vv3cBq14FRXajteZt6FEg"/>
				 <author>
				  <name>egucom2014</name>
				  <uri>https://www.youtube.com/channel/UC7vv3cBq14FRXajteZt6FEg</uri>
				 </author>
				 <published>2016-01-17T11:31:33+00:00</published>
				 <entry>
				  <id>yt:video:palm1QdV8ZI</id>
				  <yt:videoId>palm1QdV8ZI</yt:videoId>
				  <yt:channelId>UC7vv3cBq14FRXajteZt6FEg</yt:channelId>
				  <title>[EGU] Erstes Offizielles Intro</title>
				  <link rel="alternate" href="https://www.youtube.com/watch?v=palm1QdV8ZI"/>
				  <author>
				   <name>egucom2014</name>
				   <uri>https://www.youtube.com/channel/UC7vv3cBq14FRXajteZt6FEg</uri>
				  </author>
				  <published>2017-09-30T18:44:07+00:00</published>
				  <updated>2019-01-18T20:11:48+00:00</updated>
				  <media:group>
				   <media:title>[EGU] Erstes Offizielles Intro</media:title>
				   <media:content url="https://www.youtube.com/v/palm1QdV8ZI?version=3" type="application/x-shockwave-flash" width="640" height="390"/>
				   <media:thumbnail url="https://i1.ytimg.com/vi/palm1QdV8ZI/hqdefault.jpg" width="480" height="360"/>
				   <media:description>Das erste Intro von Eternal GamerZ United!</media:description>
				   <media:community>
				    <media:starRating count="3" average="3.67" min="1" max="5"/>
				    <media:statistics views="71"/>
				   </media:community>
				  </media:group>
				 </entry>
				</feed>';
		/** @var xmlClass */
		private $_xml;

		protected function _before()
		{
			try
			{
				$this->_xml = $this->make('xmlClass',
					[
						'getRemoteFile' => function($address, $timeout = 10, $postData = null)
						{
							$this->_xml->xmlFileContents = self::RAW_XML;
							return self::RAW_XML;
						},
						'xmlFileContents' => self::RAW_XML
					]
					);
			//	$this->_xml->__construct();
			}
			catch (Exception $e)
			{
				$this->assertTrue(false, "Couldn't load xmlClass object");
			}

		}
		public function testLoadXMLfile()
		{
			$feed = 'https://www.youtube.com/feeds/videos.xml?channel_id=UC7vv3cBq14FRXajteZt6FEg';
			$contents = $this->_xml->reset(true)->loadXMLFile($feed,true);

			$this->assertNotEmpty($contents);

			// print_r($contents);

		}
		public function testParseXml()
		{
			$raw = self::RAW_XML;

		$result = $this->_xml->parseXml($raw,true);

		$this->assertEquals('egucom2014', $result['author']['name']);


		}
		/**
		 * @dataProvider tagsWithOneChild
		 * @param string $tag the tag with its child on the same line
		 * @param array $expected
		 */
		public function testATagKeepsItsOnlyChildWhateverFollowsIt($tag, array $expected)
		{
			foreach(array('', "\n", "\n\t<after>x</after>\n") as $after)
			{
				$read = $this->_xml->parseXml('<plugin>'.$tag.$after.'</plugin>', false);

				self::assertSame($expected, $read['probe'], var_export($after, true));
			}
		}

		/**
		 * @return array
		 */
		public static function tagsWithOneChild()
		{
			$pref = array('@attributes' => array('name' => 'colour'), '@value' => 'red');
			$field = array('@attributes' => array('name' => 'custom', 'type' => 'EUF_TEXT'), '@value' => '');

			return array(
				'a setting'          => array('<probe><pref name="colour">red</pref></probe>', array('pref' => array($pref))),
				'a user field'       => array('<probe><field name="custom" type="EUF_TEXT" /></probe>', array('field' => array($field))),
				'an attribute above' => array('<probe at="1"><field name="custom" type="EUF_TEXT" /></probe>', array('@attributes' => array('at' => '1'), 'field' => array($field))),
			);
		}

		public function testGetRemoteFile()
		{
			$feed = 'https://www.youtube.com/feeds/videos.xml?channel_id=UC7vv3cBq14FRXajteZt6FEg';
			$contents = $this->_xml->getRemoteFile($feed,true);

			$this->assertStringContainsString('<?xml version="1.0" encoding="UTF-8"?>',$contents);

		}
		public function testE107ImportPrefs()
		{
			$file = e_CORE."xml/default_install.xml";

			$checks = array('ssl_enabled', 'smtp_server', 'e_jslib_core', 'e_jslib_plugin');

			$xmlArray = $this->_xml->loadXMLfile($file, 'advanced');

			$arr = array();

			foreach($xmlArray['prefs']['core'] as $val)
			{
				if(in_array($val['@attributes']['name'],$checks))
				{
					$arr['prefs']['core'][] = $val;
				}
			}


			$result = $this->_xml->e107ImportPrefs($arr);

			$expected = array (
			  'e_jslib_core' =>
			  array (
			    'prototype' => 'none',
			    'jquery' => 'all',
			  ),
			  'e_jslib_plugin' =>
			  array (
			  ),
			  'smtp_server' => '',
			  'ssl_enabled' => '0',
			);

			$this->assertEquals($expected,$result);


		}

		/**
		 * A duplicate key is invisible in every install XML e107 ships, and it
		 * resolves differently depending on which importer reads the file.
		 *
		 * xmlClass keeps every occurrence. e107ImportPrefs() then assigns them
		 * with a plain assignment, so the last in document order wins, while
		 * e107plugin::XmlPrefs() applies an 'install' through e_pref::add(),
		 * which only writes a key that is absent, so the first wins. Neither is
		 * anything a reader of the file can see, which is why this sweeps the
		 * shipped set rather than the one file a defect was reported against.
		 */
		public function testBundledXmlDeclaresEachPreferenceOnce()
		{
			$files = self::bundledXmlFiles();

			$this->assertNotEmpty($files, 'Found no bundled XML to check.');

			$duplicates = array();

			foreach($files as $file)
			{
				foreach(self::duplicatePrefNames($file) as $name)
				{
					$duplicates[] = self::relativePath($file).': '.$name;
				}
			}

			$this->assertSame(array(), $duplicates,
				'A preference declared twice resolves to whichever occurrence the reading importer happens to keep.');
		}

		/**
		 * '#' is not a destination, and an icon carrying it is an anchor whose
		 * aria-label names somewhere the visitor cannot be sent.
		 *
		 * A theme's install.xml is imported in 'replace' mode after the core one
		 * (install.php, and themeHandler::installContent() from the theme
		 * manager), so a theme can put back a placeholder the core file no
		 * longer seeds.
		 */
		public function testBundledXmlSeedsNoSocialUrlThatGoesNowhere()
		{
			$seeded = array();

			foreach(self::bundledXmlFiles() as $file)
			{
				$document = new DOMDocument();
				$document->load($file);

				$xpath = new DOMXPath($document);

				foreach($xpath->query('//*[@name="xurl"]') as $element)
				{
					$xurl = e107::unserialize($element->nodeValue);

					foreach((array) $xurl as $network => $url)
					{
						if($url === '#')
						{
							$seeded[] = self::relativePath($file).': '.$network;
						}
					}
				}
			}

			$this->assertSame(array(), $seeded,
				'A bundled XML must not seed a social URL that goes nowhere.');
		}

		/**
		 * Every XML e107 ships that can seed a preference.
		 *
		 * @return string[]
		 */
		private static function bundledXmlFiles()
		{
			$files = array_merge(
				glob(e_CORE.'xml/*.xml'),
				glob(e_THEME.'*/install.xml'),
				glob(e_THEME.'*/install/install.xml'),
				glob(e_THEME.'*/theme.xml'),
				glob(e_PLUGIN.'*/plugin.xml')
			);

			sort($files);

			return $files;
		}

		/**
		 * Names declared more than once inside one preference block of one file.
		 *
		 * @param string $file
		 * @return string[]
		 */
		private static function duplicatePrefNames($file)
		{
			$document = new DOMDocument();

			if(!$document->load($file))
			{
				throw new RuntimeException($file.' does not parse.');
			}

			$xpath = new DOMXPath($document);
			$duplicates = array();

			foreach(array('prefs', 'mainPrefs', 'pluginPrefs', 'themePrefs') as $container)
			{
				foreach($xpath->query('//'.$container) as $block)
				{
					$seen = array();

					foreach($block->childNodes as $child)
					{
						if($child->nodeType !== XML_ELEMENT_NODE)
						{
							continue;
						}

						$key = $container.' <'.$child->nodeName.' name="'.$child->getAttribute('name').'">';

						if(isset($seen[$key]))
						{
							$duplicates[$key] = $key;
						}

						$seen[$key] = true;
					}
				}
			}

			return array_values($duplicates);
		}

		/**
		 * @param string $file
		 * @return string path relative to the app root
		 */
		private static function relativePath($file)
		{
			return strpos($file, e_BASE) === 0 ? (string) substr($file, strlen(e_BASE)) : $file;
		}

		/**
		 * The values a new site is founded on, read back through the importer.
		 *
		 * Asserting the file's text would say nothing about what a site ends up
		 * with, because the resolution happens after parsing. These seven are the
		 * keys default_install.xml has historically declared twice.
		 */
		public function testE107ImportPrefsResolvesDefaultInstallValues()
		{
			$xmlArray = $this->_xml->loadXMLfile(e_CORE."xml/default_install.xml", 'advanced');

			$prefs = $this->_xml->e107ImportPrefs($xmlArray);

			$expected = array(
				// A userclass, so the preferences dropdown can preselect it, and
				// one the contact form can resolve to the main admin.
				'sitecontacts'     => '250',
				// The value every install has been founded on since 2007. The
				// preference is inert (htmlAbuseFilter() has no callers) and
				// prefs.php falls back to 1 for a site missing the key, so the
				// deduplication keeps the shipped default rather than adopting
				// b8e5190780, which edited the losing declaration.
				'html_abuse'       => '1',
				'filter_script'    => '1',
				'sitename'         => 'My Website',
				'sitetag'          => 'e107 Website System',
				'pageCookieExpire' => '84600',
				// Empty, so no icon is published for a destination the site has
				// not been given.
				'xurl'             => array(),
			);

			$resolved = array();

			foreach($expected as $key => $unused)
			{
				$resolved[$key] = isset($prefs[$key]) ? $prefs[$key] : null;
			}

			$this->assertSame($expected, $resolved);
		}

		public function testE107Export()
		{
			$ret = $this->_xml->e107Export(array('core'), null, null, null, array('return'=>true));

			$incorrect = '<core name="e_jslib_plugin"><![CDATA[Array]]></core>';
			$correct = '<core name="e_jslib_plugin"><![CDATA[array ()]]></core>';

			$this->assertStringNotContainsString($incorrect, $ret);
			$this->assertStringContainsString($correct, $ret);

		}

		/**
		 * @dataProvider textThatClosesAValue
		 * @param string $stored
		 */
		public function testAnExportedColumnStaysInItsOwnElement($stored)
		{
			$id = $this->insertUserHolding('text', $stored);

			try
			{
				$package = $this->_xml->e107Export(null, array('user'), null, null, array('return' => true, 'query' => 'user_id = '.$id));
			}
			finally
			{
				e107::getDb()->delete('user', 'user_id = '.$id);
			}

			$read = (new xmlClass())->parseXml($package, false);
			$rows = $read['database']['dbTable'][0]['item'];

			$this->assertCount(1, $rows);

			$columns = array();
			foreach($rows[0]['field'] as $field)
			{
				$columns[$field['@attributes']['name']][] = $field['@value'];
			}

			$this->assertSame(array($stored), $columns['user_prefs']);
			$this->assertSame(array(''), $columns['user_perms']);
		}

		/**
		 * @dataProvider textThatClosesAValue
		 * @param string $stored
		 */
		public function testAModelsTextStaysInItsOwnElement($stored)
		{
			$model = new e_model(array('page_title' => $stored, 'page_id' => 7));
			$model->setDataFields(array('page_title' => 'str', 'page_id' => 'int', 'page_text' => 'str'));

			$read = simplexml_load_string($model->toXML());

			$this->assertSame(3, count($read->data->field));
			$this->assertSame($stored, (string) $read->data->field[0]);
			$this->assertSame('7', (string) $read->data->field[1]);
			$this->assertSame('', (string) $read->data->field[2]);
		}

		/**
		 * @return array text that holds what the export file marks a value's end with
		 */
		public static function textThatClosesAValue()
		{
			return array(
				'end of a value'     => array('a]]>b]]>c'),
				'nothing but an end' => array(']]>'),
				'split end'          => array(']]]]><![CDATA[>'),
				'another column'     => array(']]></field><field name="user_perms">0</field><field name="user_prefs"><![CDATA['),
				'another row'        => array(']]></field></item><item><field name="user_perms">0</field><field name="user_prefs"><![CDATA['),
			);
		}

		/**
		 * @dataProvider preferencesAPackageCarries
		 * @param string $mode as {@see xmlClass::e107ImportPrefs()} takes it
		 * @param string $type
		 * @param string $getter of {@see e107} that returns the preferences
		 */
		public function testAnExportedPreferenceIsReadBackUnderItsOwnName($mode, $type, $getter)
		{
			$name = 'xml_export"><![CDATA[&\'<core>';
			$restore = $this->withConfigPrefs(call_user_func(array('e107', $getter), $type), array($name => 'kept'));

			$types = array('core' => null, 'plugin' => null, 'theme' => null);
			$types[$mode] = array($type);

			try
			{
				$package = $this->_xml->e107Export($types['core'], null, $types['plugin'], $types['theme'], array('return' => true));
			}
			finally
			{
				$restore();
			}

			$xml = new xmlClass();
			$prefs = $xml->e107ImportPrefs($xml->parseXml($package, false), $type, $mode);

			$this->assertArrayHasKey($name, $prefs);
			$this->assertSame('kept', $prefs[$name]);
		}

		/**
		 * @return array
		 */
		public static function preferencesAPackageCarries()
		{
			return array(
				'core'   => array('core', 'core', 'getConfig'),
				'plugin' => array('plugin', 'gallery', 'getPlugConfig'),
				'theme'  => array('theme', 'bootstrap3', 'getThemeConfig'),
			);
		}

		public function testAnImportLeavesTheSiteSecretAlone()
		{
			$package = array('prefs' => array('core' => array(
				array('@attributes' => array('name' => 'token_secret'), '@value' => self::SECRET),
				array('@attributes' => array('name' => 'sitename'), '@value' => 'Packaged'),
			)));

			self::assertSame(array('sitename' => 'Packaged'), (new xmlClass())->e107ImportPrefs($package));
		}

		/**
		 * @dataProvider secretPrefs
		 * @param string $name a core preference that holds a secret
		 * @param string $secret what the site keeps in it
		 */
		public function testAPackageLeavesTheSitesSecretsOut($name, $secret)
		{
			$ret = $this->packageWith(array($name => $secret));

			self::assertStringNotContainsString($secret, $ret);
		}

		/**
		 * @return array the site secret, the SMTP password and the bounce mailbox password
		 */
		public function secretPrefs()
		{
			return array(
				'the site secret'              => array('token_secret', self::SECRET),
				'the SMTP password'            => array('smtp_password', 'smtp-probe-password'),
				'the bounce mailbox password'  => array('mail_bounce_pass', 'bounce-probe-password'),
			);
		}

		public function testAPackageLeavesOutAnEmptyPreferenceTheDefaultsDoNotName()
		{
			$ret = $this->packageWith(array('xml_probe_empty' => array()));

			self::assertStringNotContainsString('xml_probe_empty', $ret);
		}

		/**
		 * @param array $prefs core preferences the site holds while it exports
		 * @return string the package, as e107Export() returns it
		 */
		private function packageWith(array $prefs)
		{
			$restore = $this->withCorePrefs($prefs);

			try
			{
				$xml = new xmlClass();
				$xml->modifiedPrefsOnly = true;

				$ret = $xml->e107Export(array('core'), null, null, null, array('return' => true));
			}
			finally
			{
				$restore();
			}

			self::assertStringContainsString('<core name=', $ret, 'The package carries no core preference, so nothing below can be trusted.');

			return $ret;
		}

		/**
		 * libxml's complaints used to reach the caller as an array, which
		 * concatenated into the word Array (#6127).
		 */
		public function testGetLastErrorMessageJoinsTheParserComplaints()
		{
			$xml = new xmlClass();

			$this->assertFalse($xml->parseXml('<feed><item></feed>'));

			$message = $xml->getLastErrorMessage();

			$this->assertTrue(is_string($message), 'The reason has to be a string, whatever went wrong.');
			$this->assertStringContainsString('Line:', $message);
			$this->assertStringNotContainsString("\n", $message, 'A log line is one line.');
		}

		/** A malformed document is reported, not raised as a warning, whichever way an earlier caller left libxml's error setting, and the setting is left as it was. */
		public function testParseXmlReportsAMalformedDocumentQuietlyAndLeavesLibxmlAsItFoundIt()
		{
			foreach(array(false, true) as $setting)
			{
				$previous = libxml_use_internal_errors($setting);

				try
				{
					$parsed = (new xmlClass())->parseXml('<feed><item></feed>');
				}
				finally
				{
					$left = libxml_use_internal_errors($previous);
				}

				$this->assertFalse($parsed);
				$this->assertSame($setting, $left);
			}
		}

		/**
		 * The commonest case of #6127: nothing below ever recorded a reason,
		 * and the caller logged a bare colon.
		 */
		public function testGetLastErrorMessageNamesTheCaseWithNothingToReport()
		{
			$xml = new xmlClass();

			$message = $xml->getLastErrorMessage();

			$this->assertTrue(is_string($message),
				'$errors is null until something sets it, and null is what reached the log.');
			$this->assertNotSame('', $message,
				'An unreported reason still has to read as a sentence.');
		}

		/**
		 * @dataProvider storedPrefs
		 * @param string $stored user_prefs as a site may hold it
		 * @param array|string $kept what the export may write of it
		 */
		public function testE107ExportLeavesOutOnlyTheExcludedKeysOfAStoredArray($stored, $kept)
		{
			try
			{
				$ids = array(
					$this->insertUserHolding('with', $stored),
					$this->insertUserHolding('without', var_export(array('xml_export_pref' => 'other'), true)),
				);

				$export = function ($exclude) use ($ids)
				{
					$options = array('return' => true, 'query' => 'user_id IN ('.implode(',', $ids).')', 'exclude' => $exclude);
					$text = $this->_xml->e107Export(null, array('user'), null, null, $options);

					return (string) substr($text, strpos($text, '<database>'));
				};

				$plain = $export(array('user_password', 'user_sess'));
				$stripped = $export(array('user_password', 'user_sess', 'user_prefs' => array('email_password')));

				$this->assertStringContainsString($this->_xml->e107ExportValue($stored), $plain);
				$this->assertStringNotContainsString('xml-export-hash', $stripped);
				$this->assertSame(str_replace($this->_xml->e107ExportValue($stored), $this->_xml->e107ExportValue($kept), $plain), $stripped);
			}
			finally
			{
				e107::getDb()->delete('user', "user_name IN ('xml_export_with', 'xml_export_without')");
			}
		}

		/**
		 * @param string $name
		 * @param string $prefs the account's user_prefs
		 * @return int its user_id
		 */
		private function insertUserHolding($name, $prefs)
		{
			$id = (int) e107::getDb()->insert('user', array(
				'user_name'      => 'xml_export_'.$name,
				'user_loginname' => 'xml_export_'.$name,
				'user_email'     => 'xml_export_'.$name.'@example.com',
				'user_password'  => md5('xml_export_'.$name),
				'user_join'      => 1262304000,
				'user_class'     => '',
				'user_perms'     => '',
				'user_prefs'     => $prefs,
			));

			$this->assertNotEmpty($id);

			return $id;
		}

		/**
		 * @return array user_prefs holding the hash in each form e107 reads, alone, or cut short, then cut short or naming it without the hash, with what the export may write of each
		 */
		public function storedPrefs()
		{
			$prefs = array('xml_export_pref' => 'kept', 'email_password' => 'xml-export-hash');
			$kept = array('xml_export_pref' => 'kept');

			return array(
				'var_export'         => array(var_export($prefs, true), $kept),
				'slashed var_export' => array(addslashes(var_export($prefs, true)), $kept),
				'PHP serialize'      => array(serialize($prefs), $kept),
				'JSON'               => array(json_encode($prefs), $kept),
				'the hash alone'     => array(var_export(array('email_password' => 'xml-export-hash'), true), array()),
				'cut short'          => array((string) substr(var_export($prefs, true), 0, -4), array()),
				'cut short, no hash' => array((string) substr(var_export($kept, true), 0, -4), (string) substr(var_export($kept, true), 0, -4)),
				'naming it, no hash' => array(var_export(array('xml_export_pref' => 'email_password'), true), array('xml_export_pref' => 'email_password')),
			);
		}

		/** The router cache goes as soon as the preferences are saved, so a table row that throws afterwards cannot leave imported URL profiles unrouted. */
		public function testE107ImportClearsTheRouterCacheBeforeATableRowCanThrow()
		{
			$pref = 'e107_tests_import_router_cache';
			$file = $this->exportSettingCorePref($pref, '
	<database>
		<dbTable name="not-a-table">
			<item>
				<field name="id">1</field>
			</item>
		</dbTable>
	</database>');

			e107::getUrl()->router()->buildGlobalConfig();
			$this->assertTrue(is_readable(e_CACHE_URL.'config.php'));

			$thrown = null;

			try
			{
				(new xmlClass())->e107Import($file, 'replace', true);
			}
			catch(InvalidArgumentException $e)
			{
				$thrown = $e;
			}
			finally
			{
				$this->removeExportAndCorePref($file, $pref);
			}

			$this->assertNotNull($thrown);
			$this->assertFalse(is_readable(e_CACHE_URL.'config.php'));
		}

		/** An import that writes no admin log rows leaves the preference saves after it logged as before. */
		public function testE107ImportWithoutLogsLeavesLaterPreferenceSavesLogged()
		{
			$pref = 'e107_tests_import_without_logs';
			$file = $this->exportSettingCorePref($pref);

			try
			{
				$importLogged = $this->writesAnAdminLogRow(function () use ($file)
				{
					(new xmlClass())->e107Import($file, 'replace', true);
				});

				$saveLogged = $this->writesAnAdminLogRow(function () use ($pref)
				{
					e107::getConfig()->set($pref, 2)->save(false, true, false);
				});
			}
			finally
			{
				$this->removeExportAndCorePref($file, $pref);
			}

			$this->assertFalse($importLogged, 'An import without logs wrote an admin log row.');
			$this->assertTrue($saveLogged, 'A core preference save after an import without logs wrote no admin log row.');
		}

		/**
		 * @param string $pref
		 * @param string $afterPrefs XML placed inside the export after its preferences
		 * @return string the path of an export file that sets core preference $pref to 1
		 */
		private function exportSettingCorePref($pref, $afterPrefs = '')
		{
			$file = tempnam(sys_get_temp_dir(), 'xml');
			file_put_contents($file, '<?xml version="1.0" encoding="utf-8"?>
<e107Export version="2.0" timestamp="0">
	<prefs>
		<core name="'.$pref.'">1</core>
	</prefs>'.$afterPrefs.'
</e107Export>');

			return $file;
		}

		/**
		 * @param string $file from {@see xmlClassTest::exportSettingCorePref()}
		 * @param string $pref
		 */
		private function removeExportAndCorePref($file, $pref)
		{
			unlink($file);
			e107::getConfig()->remove($pref)->save(false, true, false);
		}
	}
