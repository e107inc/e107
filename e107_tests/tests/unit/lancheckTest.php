<?php
	/**
	 * Created by PhpStorm.
	 * User: Wiz
	 * Date: 1/30/2019
	 * Time: 12:17 PM
	 */

	use e107\Reflection\ReflectionMethod;

	class lancheckTest extends \Test\Unit
	{
		const SCRATCH_PLUGIN = 'temptest6109';

		/** @var lancheck */
		protected $lan;

		/** @var string Scratch language file for the write_lanfile() tests. */
		protected $target;

		/** @var string What the confirmation screen rendered on the last write. */
		protected $rendered;

		/** @var string Scratch language pack directory for the findLocale() tests. */
		protected $scratchLang;

		protected function _before()
		{
			require_once(e_ADMIN."lancheck.php");

			try
			{
				$this->lan = $this->make('lancheck');
			}
			catch (Exception $e)
			{
				$this->fail("Couldn't load lancheck object");
			}

			// write_lanfile() ends in `global $ns; $ns->tablerender(...)`, and the
			// unit bootstrap loads class2.php inside a method, so $ns never reaches
			// the global scope.
			global $ns;
			$ns = e107::getRender();

			$this->target = e_LANGUAGEDIR.'e107_tests_lancheck_target.php';
		}

		protected function _after()
		{
			unset($_SESSION['lancheck']);
			unset($_SESSION['lancheck-edit-file'], $_POST['newlang'], $_POST['newdef']);
			unset($_GET['sub'], $_GET['lan'], $_GET['file'], $_GET['type']);
			e107::getMessage()->reset();

			if($this->target && is_file($this->target))
			{
				unlink($this->target);
			}

			if($this->scratchLang && is_dir($this->scratchLang))
			{
				foreach(glob($this->scratchLang.'*') as $file)
				{
					unlink($file);
				}

				rmdir($this->scratchLang);
				$this->scratchLang = null;
			}
		}

		/**
		 * Drive write_lanfile() over the scratch file and hand back what it wrote.
		 *
		 * @param array $newdef  values for the hidden newdef[] field (constant names)
		 * @param array $newlang values for the newlang[] textareas (translations)
		 * @return string the generated language file
		 */
		protected function writeLanFile($newdef, $newlang)
		{
			file_put_contents($this->target, "<?php\n");

			$_SESSION['lancheck-edit-file'] = $this->target;
			$_POST['newdef']                = $newdef;
			$_POST['newlang']               = $newlang;

			ob_start();
			$this->lan->write_lanfile('English');
			$this->rendered = ob_get_clean();

			return file_get_contents($this->target);
		}

		/**
		 * Include the generated file in a clean subprocess and report what it did.
		 *
		 * A syntax check alone proves nothing here: an injected payload is valid
		 * PHP. This runs the file and reports the constant's value plus anything
		 * the file echoed on its own account.
		 *
		 * @param string $constant the constant the file is expected to define
		 * @return array {stdout: string, exit: int}
		 */
		protected function includeGenerated($constant)
		{
			$disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));

			if(in_array('exec', $disabled, true))
			{
				$this->markTestSkipped('exec() is disabled here, so the generated file cannot be executed.');
			}

			$php = 'error_reporting(0);'
				.'include '.var_export($this->target, true).';'
				.'echo "[VALUE]".(defined('.var_export($constant, true).') ? constant('.var_export($constant, true).') : "[UNDEFINED]");';

			$output = array();
			$status = 0;
			exec('php -r '.escapeshellarg($php).' 2>&1', $output, $status);

			return array('stdout' => implode("\n", $output), 'exit' => $status);
		}

		/** @return int 0 when the generated file is syntactically valid PHP */
		protected function lintGenerated()
		{
			$output = array();
			$status = 0;
			exec('php -l '.escapeshellarg($this->target).' 2>&1', $output, $status);

			return $status;
		}


		public function testFill_phrases_array()
		{

			$strings =
				'define("LAN1", "Főadminisztrátor");'."\n".
				'define("LAN2", "Hői");'."\n".
				'define("LAN3", "Rendszerinformáció");'."\n".
				'define("LAN4", "Felhasználó");'."\n".
				'define("LAN5", "Regisztrált felhasználó");';

			$expected = array (
				'orig' =>
					array (
						'LAN1' => 'Főadminisztrátor',
						'LAN2' => 'Hői',
						'LAN3' => 'Rendszerinformáció',
						'LAN4' => 'Felhasználó',
						'LAN5' => 'Regisztrált felhasználó',
					),
			);

			$actual = $this->lan->fill_phrases_array($strings, 'orig');
			$this->assertEquals($expected, $actual, 'fill_phrases_array() failed.');

		}

		public function testFill_phrases_array_const()
		{
			$strings =
				'const LAN1 = "Főadminisztrátor";'."\n".
				'const CORE_LC = "es";'."\n".
				"const LAN2 = 'Hői';";

			$expected = array(
				'orig' => array(
					'LAN1'    => 'Főadminisztrátor',
					'CORE_LC' => 'es',
					'LAN2'    => 'Hői',
				),
			);

			$actual = $this->lan->fill_phrases_array($strings, 'orig');
			$this->assertEquals($expected, $actual, 'fill_phrases_array() failed on const syntax.');
		}

		public function testFill_phrases_array_returnArray()
		{
			$strings =
				'return array('."\n".
				"\t'LAN1' => 'Főadminisztrátor',"."\n".
				"\t'LAN2' => 'Hői',"."\n".
				');';

			$expected = array(
				'orig' => array(
					'LAN1' => 'Főadminisztrátor',
					'LAN2' => 'Hői',
				),
			);

			$actual = $this->lan->fill_phrases_array($strings, 'orig');
			$this->assertEquals($expected, $actual, 'fill_phrases_array() failed on return-array syntax.');
		}

		public function testFill_phrases_array_shortArray()
		{
			$strings =
				'return ['."\n".
				"\t'LAN1' => \"It's escaped\","."\n".
				"\t'LAN2' => 'A \\'quoted\\' value',"."\n".
				'];';

			$expected = array(
				'orig' => array(
					'LAN1' => "It's escaped",
					'LAN2' => "A 'quoted' value",
				),
			);

			$actual = $this->lan->fill_phrases_array($strings, 'orig');
			$this->assertEquals($expected, $actual, 'fill_phrases_array() failed on short-array syntax with escapes.');
		}

		public function testFill_phrases_array_ignoresComments()
		{
			// define()s inside comments must NOT be picked up (the old regex needed a
			// pre-pass to strip /* */ blocks; the tokenizer ignores them natively).
			$strings =
				'/* define("LAN_COMMENTED", "ignore me"); */'."\n".
				'// define("LAN_LINE", "ignore me too");'."\n".
				'define("LAN1", "kept");';

			$expected = array(
				'orig' => array(
					'LAN1' => 'kept',
				),
			);

			$actual = $this->lan->fill_phrases_array($strings, 'orig');
			$this->assertEquals($expected, $actual, 'fill_phrases_array() must ignore commented-out statements.');
		}

		public function testFill_phrases_array_registersEmptyType()
		{
			// A modern file with no recognised phrases must still register the type
			// key (as an empty array) so it is not misreported as "File missing!".
			$strings = '$foo = 1; // nothing to harvest here';

			$expected = array(
				'orig' => array(),
			);

			$actual = $this->lan->fill_phrases_array($strings, 'orig');
			$this->assertEquals($expected, $actual, 'fill_phrases_array() must register the type for phrase-less files.');
		}

		public function testFill_phrases_arrayReadsWhatTheLanguageLoaderDefines()
		{
			$strings =
				"setlocale(LC_ALL, 'nl_NL.UTF-8', 'nl_NL.utf8', 'dutch');\n".
				"return [\n".
				"\t'LAN_dl_1' => 'Downloads',\n".
				"\t'LAN_PATH' => 'Upload to '.e_PLUGIN.'menus.php',\n".
				"\t'SHOW_HELP' => true,\n".
				"\t'LAN_ALIAS' => LAN_dl_1,\n".
				"\t'LAN_VAR' => \"Hello \$name\",\n".
				"];";

			$this->assertSame(array('orig' => array(
				'LC_ALL'   => 'nl_NL.UTF-8, nl_NL.utf8, dutch',
				'LAN_dl_1' => 'Downloads',
				'LAN_PATH' => 'Upload to e_PLUGINmenus.php',
			)), $this->lan->fill_phrases_array($strings, 'orig'));
		}

		public function testIs_utf8()
		{
			$strings = array(
				"Főadminisztrátor",
				"Hői",
				"Rendszerinformáció",
				"Felhasználó",
				"Regisztrált felhasználó");

			foreach($strings as $expected)
			{
				$actual = $this->lan->is_utf8($expected);
				$this->assertEquals(true, $actual, 'is_utf8() failed on '.$expected.'.');
			}


		}

		/**
		 * Reach the private locale reader.
		 *
		 * @param string $language language pack directory name
		 * @return bool|string
		 */
		protected function findLocale($language)
		{
			$method = new ReflectionMethod('lancheck', 'findLocale');

			return $method->invoke($this->lan, $language);
		}

		/**
		 * Write a scratch language pack, which _after() then removes.
		 *
		 * @param string $body PHP for the pack file, without the opening tag
		 * @return string the pack's language name
		 */
		protected function writeScratchPack($body)
		{
			$language = uniqid('Testlang');
			$this->scratchLang = e_LANGUAGEDIR.$language.'/';

			mkdir($this->scratchLang);
			file_put_contents($this->scratchLang.$language.'.php', "<?php\n".$body);

			return $language;
		}

		public function testFindLocaleReadsTheCoreEnglishPack()
		{
			$this->assertSame('en_GB', $this->findLocale('English'));
		}

		/** Third-party packs and release/v2.3.x still declare the codes with define(). */
		public function testFindLocaleReadsADefineStylePack()
		{
			$language = $this->writeScratchPack("define(\"CORE_LC\", \"xx\");\ndefine(\"CORE_LC2\", \"yy\");\n");

			$this->assertSame('xx_YY', $this->findLocale($language));
		}

		public function testFindLocaleReadsCodesSharingALine()
		{
			$language = $this->writeScratchPack("return ['CORE_LC' => 'xx', 'CORE_LC2' => 'yy'];\n");

			$this->assertSame('xx_YY', $this->findLocale($language));
		}

		/**
		 * The file to edit comes off the query string and is never checked, while
		 * toDB() leaves ../ completely intact (it encodes for HTML, not for the
		 * filesystem). The path decides where a directory gets created, where a
		 * stub .php file is written, and where the save lands.
		 */
		public function testInitRefusesATraversingFile()
		{
			$traversals = array(
				'../../../../tmp/e107-escape.php',
				'..\\..\\tmp\\e107-escape.php',
				'/etc/e107-escape.php',
				'admin/../../../../tmp/e107-escape.php',
				'lan_online.php'."\0".'.txt',
			);

			foreach($traversals as $file)
			{
				$_GET['sub']  = 'edit';
				$_GET['lan']  = 'English';
				$_GET['file'] = $file;

				$this->assertFalse($this->lan->init(),
					'The editor opened a file outside the language roots: '.$file);
				$this->assertArrayNotHasKey('lancheck-edit-file', $_SESSION,
					'A traversing path was handed to the save step: '.$file);
			}
		}

		/**
		 * The edit screen's caption comes from language.php's own language file and from SEP,
		 * which the admin theme defines; a unit run has neither and neither bears on the guard.
		 */
		protected function loadEditScreenLans()
		{
			e107::coreLan('language', true);

			if(!defined('SEP'))
			{
				define('SEP', ' &raquo; ');
			}
		}

		/** The guard must not be so tight that the feature stops working. */
		public function testInitStillOpensAnOrdinaryLanguageFile()
		{
			$this->loadEditScreenLans();

			$_GET['sub']  = 'edit';
			$_GET['lan']  = 'English';
			$_GET['file'] = 'lan_online.php';

			$result = $this->lan->init();

			$this->assertIsArray($result, 'An ordinary language file should still open.');
			$this->assertSame('edit', $result['mode']);
		}

		/**
		 * GHSA-pf37-7c5m-mpg3: the P and T types prefix the plugin and theme roots, and
		 * containment stopped at the root itself, so any writable .php file under a plugin
		 * opened in the editor and was replaced whole by the save that followed.
		 */
		public function testInitRefusesAPluginFileOutsideALanguagesDirectory()
		{
			$this->loadEditScreenLans();

			$_GET['sub']  = 'edit';
			$_GET['lan']  = 'English';
			$_GET['type'] = 'P';
			$_GET['file'] = 'download/handlers/SecureLinkDecorator.php';

			$this->assertEmpty($this->lan->init(),
				'The editor opened a plugin file that is not a language file.');
			$this->assertArrayNotHasKey('lancheck-edit-file', $_SESSION,
				'A plugin file outside a languages directory reached the save step.');
		}

		/** The plugin the editor is actually for still opens. */
		public function testInitStillOpensAPluginLanguageFile()
		{
			$this->loadEditScreenLans();

			$plugin = $this->writeScratchPlugin(array('English.php' => 'define("LAN_TEST_X", "Hello");'));

			$_GET['sub']  = 'edit';
			$_GET['lan']  = 'English';
			$_GET['type'] = 'P';
			$_GET['file'] = $plugin.'/languages/English.php';

			$result = $this->lan->init();

			$this->assertIsArray($result, 'A plugin language file should still open.');
			$this->assertSame('edit', $result['mode']);
		}

		/**
		 * GHSA-pf37-7c5m-mpg3: the header block the generator writes carried the
		 * display name of whoever pressed save, and a display name holding the
		 * sequence that ends a comment ended the header early, leaving the rest
		 * of the name to run as PHP on every page that loads the file.
		 */
		public function testWrite_lanfileKeepsUserInputOutOfTheGeneratedHeader()
		{
			$written = $this->writeLanFile(array('LAN_X'), array('harmless'));

			$this->assertStringNotContainsString(USERNAME, $written,
				'The generated file must carry no value the saving user controls.');

			$result = $this->includeGenerated('LAN_X');

			$this->assertSame(0, $result['exit'], 'Including the generated file must not fatal.');
			$this->assertSame('[VALUE]harmless', $result['stdout'],
				'Nothing but the translation may come out of the generated file.');
		}

		/**
		 * GHSA-pf37-7c5m-mpg3: the translation lands inside a double-quoted PHP
		 * string literal, so a value carrying a quote used to close define() early
		 * and run whatever followed, for every visitor to a page loading the file.
		 */
		public function testWrite_lanfileEscapesTheTranslation()
		{
			$payload = 'x"); echo "INJECTED_VALUE"; //';

			$this->writeLanFile(array('LAN_X'), array($payload));

			$this->assertSame(0, $this->lintGenerated(), 'Generated language file is not valid PHP.');

			$result = $this->includeGenerated('LAN_X');

			$this->assertSame('[VALUE]'.$payload, $result['stdout'],
				'The translation must survive verbatim as data and nothing else may run.');
		}

		/**
		 * The constant name arrives in the hidden newdef[] field, which is just as
		 * client-controlled as the textarea, and it is written into define("...")
		 * as well as into the if(!defined("...")) guard.
		 */
		public function testWrite_lanfileRejectsAnInjectedConstantName()
		{
			$payload = 'LAN_X", "x"); echo "INJECTED_NAME"; //';

			$this->writeLanFile(array($payload), array('harmless'));

			$this->assertSame(0, $this->lintGenerated(), 'Generated language file is not valid PHP.');

			$result = $this->includeGenerated('LAN_X');

			$this->assertStringNotContainsString('INJECTED_NAME', $result['stdout'],
				'A constant name that is not an identifier must never reach the generated file.');
		}

		/** The same name is also interpolated into the ndef++ "if (!defined(...))" guard. */
		public function testWrite_lanfileRejectsAnInjectedNdefGuard()
		{
			$payload = 'ndef++LAN_X")) { echo "INJECTED_NDEF"; } if (true) { //';

			$this->writeLanFile(array($payload), array('harmless'));

			$this->assertSame(0, $this->lintGenerated(), 'Generated language file is not valid PHP.');

			$result = $this->includeGenerated('LAN_X');

			$this->assertStringNotContainsString('INJECTED_NDEF', $result['stdout'],
				'The ndef++ guard must not be a second injection point for the constant name.');
		}

		/**
		 * PCRE's $ matches before a final newline as well as at the end of the subject, so a
		 * name ending in one passed the test and went into the file as a constant no template
		 * can ever reference by name.
		 */
		public function testWrite_lanfileRejectsAConstantNameEndingInANewline()
		{
			$written = $this->writeLanFile(array("FOO\n"), array('harmless'));

			$this->assertStringNotContainsString('FOO', $written,
				'A name that is not a usable identifier must not be written into the file.');
		}

		/**
		 * The writer refuses a name ending in a newline, so the reader has to refuse one too:
		 * a file already carrying such a name would otherwise put it back on the edit screen,
		 * where the attribute round trip turns the newline into a space and the next save
		 * drops the phrase from the file.
		 */
		public function testFill_phrases_arrayRejectsAConstantNameEndingInANewline()
		{
			$back = $this->lan->fill_phrases_array("<?php\ndefine('FOO\n', 'value');\n", 'tran');

			$this->assertArrayNotHasKey("FOO\n", $back['tran'],
				'The reader accepted a name the writer refuses to write.');
		}

		/**
		 * The LC_ALL branch interpolates the value with no quotes at all, so this
		 * one never even needed a quote to break out of.
		 */
		public function testWrite_lanfileQuotesTheSetlocaleValue()
		{
			$payload = 'en_GB.UTF-8); echo "INJECTED_LOCALE"; //';

			$this->writeLanFile(array('LC_ALL'), array($payload));

			$this->assertSame(0, $this->lintGenerated(), 'Generated language file is not valid PHP.');

			$result = $this->includeGenerated('LAN_UNUSED');

			$this->assertSame(0, $result['exit'],
				'Including the generated file must not fatal: '.$result['stdout']);
			$this->assertStringNotContainsString('INJECTED_LOCALE', $result['stdout'],
				'The setlocale() argument must be written as a quoted literal, not as source.');
		}

		/**
		 * Saving a language file that carries setlocale() must leave it loadable.
		 * The value reaches write_lanfile() as a bare locale name, and writing it
		 * unquoted produced `setlocale(LC_ALL,en_GB.UTF-8);`, which passes php -l
		 * (it parses as arithmetic on constants) and then fatals on include.
		 */
		public function testWrite_lanfileKeepsSetlocaleLoadable()
		{
			$this->writeLanFile(array('LC_ALL'), array('en_GB.UTF-8'));

			$this->assertSame(0, $this->lintGenerated(), 'Generated language file is not valid PHP.');

			$result = $this->includeGenerated('LAN_UNUSED');

			$this->assertSame(0, $result['exit'],
				'Including the generated file must not fatal.');
			$this->assertStringNotContainsString('Error', $result['stdout'],
				'setlocale() must be written with its argument quoted: '.$result['stdout']);
		}

		public function testWrite_lanfileKeepsEveryLocaleTheEditScreenRead()
		{
			$read = $this->lan->fill_phrases_array("setlocale(LC_ALL, 'nl_NL.UTF-8', 'nl_NL.utf8', 'dutch');\n", 'tran');

			$written = $this->writeLanFile(array('LC_ALL'), array($read['tran']['LC_ALL']));

			$this->assertStringContainsString("setlocale(LC_ALL, 'nl_NL.UTF-8', 'nl_NL.utf8', 'dutch');", $written);
		}

		/**
		 * Whatever the escaping does, an ordinary translation has to come back out
		 * of lancheck's own reader unchanged, or saving twice corrupts the file.
		 */
		public function testWrite_lanfileRoundTripsThroughItsOwnReader()
		{
			$values = array(
				'plain'          => 'Hello world',
				'apostrophe'     => "It's fine",
				'double quote'   => 'say "hi"',
				'backslash'      => 'C:\\path\\to',
				'dollar'         => 'Cost $5 and ${x}',
				'utf8'           => 'Főadminisztrátor',
				'quote and slug' => 'A \'quoted\' value',
			);

			foreach($values as $label => $value)
			{
				$written = $this->writeLanFile(array('LAN_X'), array($value));

				$this->assertSame(0, $this->lintGenerated(), 'Invalid PHP for case: '.$label);

				$result = $this->includeGenerated('LAN_X');
				$this->assertSame('[VALUE]'.$value, $result['stdout'],
					'Runtime value drifted for case: '.$label);

				$back = $this->lan->fill_phrases_array($written, 'tran');
				$this->assertSame($value, $back['tran']['LAN_X'],
					'fill_phrases_array() could not read back the value for case: '.$label);
			}
		}

		/** A NUL never belongs in a phrase, and var_export() can only write one as a concatenation, so the writer drops it. */
		public function testWrite_lanfileDropsNullBytesFromTheTranslation()
		{
			$written = $this->writeLanFile(array('LAN_X'), array('a'.chr(0).'b'));

			$this->assertSame(0, $this->lintGenerated(), 'Generated language file is not valid PHP.');

			$back = $this->lan->fill_phrases_array($written, 'tran');

			$this->assertArrayHasKey('LAN_X', $back['tran'], 'The phrase went missing entirely.');
			$this->assertSame('ab', $back['tran']['LAN_X'],
				'A NUL must be stripped so the phrase stays readable, not truncated at the NUL.');
		}

		/**
		 * The confirmation screen echoes back what was written; the translation was
		 * interpolated into that HTML raw.
		 */
		public function testWrite_lanfileEscapesTheConfirmationHtml()
		{
			$this->writeLanFile(array('LAN_X'), array('<script>alert(1)</script>'));

			$this->assertStringNotContainsString('<script>', $this->rendered,
				'The saved translation must be escaped before it is echoed back.');
		}

		/**
		 * The confirmation screen is the only account of what went to disk, and a phrase that
		 * is not valid UTF-8 is an ordinary condition of a language pack rather than an odd
		 * one, so the line has to survive one instead of disappearing.
		 */
		public function testWrite_lanfileShowsAPhraseThatIsNotValidUtf8()
		{
			$this->writeLanFile(array('LAN_X'), array("caf\xe9"));

			$this->assertStringContainsString('LAN_X', $this->rendered,
				'The confirmation screen dropped the whole line for a phrase that is not valid UTF-8.');
		}

		/**
		 * Write a scratch plugin language pack, which the run takes back out after the test.
		 *
		 * @param array $files file name => pack body, without the opening tag
		 * @return string the plugin's directory name
		 */
		protected function writeScratchPlugin($files)
		{
			$plugin = self::SCRATCH_PLUGIN;

			foreach($files as $name => $body)
			{
				$this->writeAppFile('e107_plugins/'.$plugin.'/languages/'.$name, "<?php\n".$body);
			}

			return $plugin;
		}

		/**
		 * A plugin that keeps its packs flat in languages/ leaves nothing before
		 * the first slash of the relative path.
		 */
		public function testGet_comp_lan_phrasesReadsAFlatPluginLayout()
		{
			$plugin = $this->writeScratchPlugin(array('English.php' => "define('LAN_TEST_FLAT', 'flat');
"));

			$phrases = $this->lan->get_comp_lan_phrases(e_PLUGIN.$plugin.'/languages/', 'English', 1);

			$this->assertSame(array('English.php' => array('LAN_TEST_FLAT' => 'flat')), $phrases);
		}

		/**
		 * The whitelist reads the component out of the path, and only once
		 * thirdPartyPlugins() has asked for it.
		 * The last assertion is the shape check_lanfiles() passes, where the
		 * component directory is already the root.
		 */
		public function testGet_comp_lan_phrasesFiltersOnTheComponentDirectory()
		{
			$plugin = $this->writeScratchPlugin(array('English.php' => "define('LAN_TEST_FLAT', 'flat');
"));
			$expected = array($plugin.'/languages/English.php' => array('LAN_TEST_FLAT' => 'flat'));

			$this->lan->thirdPartyPlugins(false);

			$this->lan->core_plugins = array($plugin);
			$this->assertSame($expected, $this->lan->get_comp_lan_phrases(e_PLUGIN, 'English', 2));

			$this->lan->core_plugins = array('not_a_plugin_of_ours');
			$this->assertSame(array(), $this->lan->get_comp_lan_phrases(e_PLUGIN, 'English', 2));

			$this->lan->core_plugins = array($plugin);
			$this->assertSame(array(), $this->lan->get_comp_lan_phrases(e_PLUGIN.$plugin.'/languages/', 'English', 1));
		}

		/**
		 * Put the checker into the state check_all() establishes before it
		 * verifies a pack.
		 *
		 * @param string $language the language being verified
		 */
		protected function startVerifying($language)
		{
			$transLanguage = new ReflectionProperty('lancheck', 'transLanguage');
			$transLanguage->setAccessible(true);
			$transLanguage->setValue($this->lan, $language);

			$_SESSION['lancheck'][$language] = array('file' => 0, 'def' => 0, 'bom' => 0, 'utf' => 0, 'parse' => 0, 'total' => 0);
		}

		/**
		 * Verify the scratch plugin's Dutch file against its English one, by default one that defines LAN_TEST_FLAT.
		 *
		 * @param string $dutch   the Dutch file's body, without the opening tag
		 * @param string $english the English file's body, without the opening tag
		 * @return string the rows check_lanfiles() renders
		 */
		protected function verifyDutch($dutch, $english = "define('LAN_TEST_FLAT', 'flat');\n")
		{
			$plugin = $this->writeScratchPlugin(array(
				'English.php' => $english,
				'Dutch.php'   => $dutch,
			));

			$this->startVerifying('Dutch');

			return $this->lan->check_lanfiles('P', $plugin, 'English', 'Dutch');
		}

		/** A pack with no BOM and no trailing content never gets a 'bom' entry. */
		public function testCheck_lanfilesAcceptsAPackWithoutABomEntry()
		{
			$this->assertStringContainsString(self::SCRATCH_PLUGIN, $this->verifyDutch("define('LAN_TEST_FLAT', 'plat');\n"));
		}

		/**
		 * The Edit link of a plugin or theme row opens the modal that hoists the
		 * form's save button into the modal footer, as the core file rows do.
		 */
		public function testCheck_lanfilesEditLinkHoistsTheSaveButton()
		{
			$this->assertStringContainsString("data-modal-submit='true'", $this->verifyDutch("define('LAN_TEST_FLAT', 'plat');\n"));
		}

		/**
		 * @return array the Dutch file's body, the error Verify should show for it, whether this PHP can find that error, and how many phrases the break leaves unreadable
		 */
		public function unparsableTranslationProvider()
		{
			return array(
				'a quote left unescaped' => array(
					"define(\"LAN_TEST_FLAT\", \"a \"b\" c\");\n",
					'/syntax error.* on line 2/',
					defined('TOKEN_PARSE'),
					1,
				),
				'a modifier written twice' => array(
					"class e107_tests_lancheck_doubled { public public \$x; }\ndefine('LAN_TEST_FLAT', 'plat');\n",
					'/Multiple access type modifiers.* on line 2/',
					class_exists('CompileError'),
					0,
				),
				'a message PHP cuts short inside a character' => array(
					"define(\"LAN_TEST_FLAT\", \"Нажмите\" \"OK чтобы удалить эту запись навсегда\");\n",
					'/syntax error.* on line 2/',
					defined('TOKEN_PARSE'),
					1,
				),
			);
		}

		/**
		 * @dataProvider unparsableTranslationProvider
		 * @param string $dutch
		 * @param string $error
		 * @param bool   $findable
		 * @param int    $unreadable
		 */
		public function testVerifyListsATranslationFileThatDoesNotParse($dutch, $error, $findable, $unreadable)
		{
			if(!$findable)
			{
				$this->markTestSkipped('PHP '.PHP_VERSION.' cannot find this error without stopping.');
			}

			$this->lan->errorsOnly(true);

			$text = $this->verifyDutch($dutch);

			$this->assertStringContainsString(self::SCRATCH_PLUGIN, $text, 'errors-only mode lists the file');
			$this->assertMatchesRegularExpression($error, $text);
			$this->assertSame(1, $_SESSION['lancheck']['Dutch']['parse']);
			$this->assertSame(1 + $unreadable, $_SESSION['lancheck']['Dutch']['total'], 'the file counts as an error, so no pack is built from it');
		}

		public function testVerifyListsAMissingPhraseWhoseNameHasALowerCaseLetter()
		{
			$this->lan->errorsOnly(true);

			$text = $this->verifyDutch("return ['LAN_TEST_FLAT' => 'plat'];\n", "return ['LAN_TEST_FLAT' => 'flat', 'LAN_test_mixed' => 'mixed'];\n");

			$this->assertStringContainsString('LAN_test_mixed: '.LAN_CHECK_5, $text);
			$this->assertSame(1, $_SESSION['lancheck']['Dutch']['total']);
		}

		public function testVerifyRunsNothingInTheFilesItChecks()
		{
			$this->verifyDutch("function e107_tests_lancheck_never_declared() {}\ndefine('LAN_TEST_FLAT', 'plat');\n");

			$this->assertFalse(function_exists('e107_tests_lancheck_never_declared'));
			$this->assertSame(0, $_SESSION['lancheck']['Dutch']['total']);
		}

		public function testVerifySaysOnceThatThisPhpCannotTellWhetherFilesParse()
		{
			if(defined('TOKEN_PARSE'))
			{
				$this->markTestSkipped('PHP '.PHP_VERSION.' can tell whether a file parses.');
			}

			$this->lan->errorsOnly(true);

			$this->assertSame('', $this->verifyDutch("define('LAN_TEST_FLAT', 'plat');\n"), 'errors-only mode still hides a clean file');
			$this->assertSame(0, $_SESSION['lancheck']['Dutch']['total'], 'a file nobody could check is not an error, so a pack can still be built');

			e107::coreLan('admin', true);
			$this->loadEditScreenLans();
			$this->lan->core_plugins = array(self::SCRATCH_PLUGIN);
			$this->lan->core_themes = array();
			$page = $this->lan->check_all('render', 'Dutch');

			$this->assertSame(1, substr_count($page['text'], PHP_VERSION), 'the page says once that this PHP cannot tell');
		}

	}
