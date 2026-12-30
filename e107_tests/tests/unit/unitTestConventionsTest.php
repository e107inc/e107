<?php
	/**
	 * Guards the guarantees \Test\Unit makes to every unit test.
	 *
	 * The unit suite runs against two PHPUnit generations (PHPUnit 10+ via
	 * Codeception 5.x on PHP 8.1+, PHPUnit 5.7 / 6.x via Codeception 4.x on the
	 * PHP 5.6 and 7.0 cells), which do not share a complete assertion
	 * vocabulary. \Test\Unit carries \Helper\PhpUnitCompat to bridge that gap,
	 * so a test that extends a PHPUnit or Codeception base directly loses the
	 * bridge and fails on the legacy cells only -- typically in CI, long after
	 * it was written, with an error that says nothing about the cause.
	 *
	 * This test turns that delayed, remote failure into an immediate local one.
	 */

	class unitTestConventionsTest extends \Test\Unit
	{
		/**
		 * Base classes that a unit test must not extend directly, in every
		 * spelling the suite could reach them by. \Test\Unit extends the first
		 * of them on the suite's behalf.
		 *
		 * @var array
		 */
		private static $forbiddenParents = array(
			'\\Codeception\\Test\\Unit',
			'Codeception\\Test\\Unit',
			'\\PHPUnit\\Framework\\TestCase',
			'PHPUnit\\Framework\\TestCase',
			'TestCase',
		);

		/** @var array the functions that start a process */
		private static $launchers = array('exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen');

		public function testTheSharedBaseClassCarriesTheCompatibilityBridge()
		{
			$this->assertTrue(
				class_exists('\\Test\\Unit'),
				'\\Test\\Unit must be autoloadable from tests/_support/Test/Unit.php.'
			);

			$this->assertTrue(
				in_array('Helper\\PhpUnitCompat', class_uses('\\Test\\Unit'), true),
				'\\Test\\Unit must use \\Helper\\PhpUnitCompat: it is the only reason '
				. 'the suite has a shared base class at all.'
			);
		}

		public function testEveryUnitTestExtendsTheSharedBaseClass()
		{
			$offenders = array();

			foreach (\Test\Tree::phpFiles('tests/unit') as $file)
			{
				$parent = $this->declaredParent(file_get_contents($file));
				if ($parent === null)
				{
					continue;
				}

				$offenders[] = \Test\Tree::relativePath($file) . ' extends ' . $parent;
			}

			sort($offenders);

			$this->assertSame(
				array(),
				$offenders,
				"These unit tests extend a PHPUnit or Codeception base class directly.\n"
				. "Extend \\Test\\Unit instead -- it is that base class plus\n"
				. "\\Helper\\PhpUnitCompat, without which the PHPUnit 8/9-era assertion\n"
				. "names (assertMatchesRegularExpression, assertFileDoesNotExist,\n"
				. "assertDirectoryDoesNotExist) fatal on the PHP 5.6 and 7.0 cells."
			);
		}

		/**
		 * A unit test is not marked for a process of its own, which Codeception would not give it.
		 */
		public function testNoUnitTestIsMarkedForAProcessOfItsOwn()
		{
			$offenders = array();

			foreach (\Test\Tree::phpFiles('tests/unit') as $file)
			{
				if ($this->isMarkedForAProcessOfItsOwn(file_get_contents($file)))
				{
					$offenders[] = \Test\Tree::relativePath($file);
				}
			}

			$this->assertSame(
				array(),
				$offenders,
				"These unit tests are marked with one of PHPUnit's separate process annotations.\n"
				. "Codeception 5 ignores it, so on PHP 8.1 and later the test shares its process, and\n"
				. "Codeception 4 fails the test before its first line. Start the part that needs a\n"
				. "process of its own with \\Test\\Unit::runInCli() or runInBootedCli() instead."
			);
		}

		/**
		 * @dataProvider markedSources
		 * @param string $source
		 * @param bool $flagged
		 */
		public function testTheMarkIsReadWhereverPhpUnitReadsIt($source, $flagged)
		{
			$this->assertSame($flagged, $this->isMarkedForAProcessOfItsOwn("<?php\n" . $source));
		}

		public function markedSources()
		{
			return array(
				'on a line of its own' => array("/**\n * @runInSeparateProcess\n */\nfunction testBoot() {}", true),
				'in a docblock of one line' => array('/** @runInSeparateProcess */ function testBoot() {}', true),
				'after other text' => array("/**\n * Defines a constant, so @runInSeparateProcess\n */\nfunction testBoot() {}", true),
				'on a class, for each test' => array("/**\n * @runTestsInSeparateProcesses\n */\nclass bootTest {}", true),
				'on a class, for all tests' => array("/**\n * @runClassInSeparateProcess\n */\nclass bootTest {}", true),
				'in a string' => array("\$mark = '@runInSeparateProcess';", false),
				'in a comment PHPUnit does not read' => array("// @runInSeparateProcess\nfunction testBoot() {}", false),
				'not at all' => array('/** Boots in a separate process. */ function testBoot() {}', false),
			);
		}

		/**
		 * A child process that outlives its timeout fails the test that started it instead of stalling every test behind it.
		 */
		public function testASubprocessThatNeverReturnsFailsItsOwnTest()
		{
			try
			{
				$this->runInCli('sleep(30);', '', array(), 0.1);
			}
			catch (\Exception $wedged)
			{
				$this->assertStringContainsString('wedged', $wedged->getMessage());

				return;
			}

			self::fail(
				"A subprocess that never returns has to fail the test that started it.\n"
				. "\\Test\\Unit::runInCli() runs every child it starts under the timeout\n"
				. "utility for exactly that reason, and asserts on the status it reports."
			);
		}

		/**
		 * A timeout too small for the wrapper to express fails the test that asked for it instead of running the child unbounded.
		 */
		public function testATimeoutTooSmallToExpressFailsItsOwnTest()
		{
			$sentinel = sys_get_temp_dir().'/'.uniqid('runInCli-', true);

			try
			{
				$this->runInCli('touch('.var_export($sentinel, true).');', '', array(), 0.0004);
			}
			catch (\Exception $unbounded)
			{
				$this->assertStringContainsString('only a duration above zero', $unbounded->getMessage());
				$this->assertFileDoesNotExist($sentinel, 'The child ran before its budget was refused, so the refusal came too late to bound it.');

				return;
			}

			self::fail(
				"A budget the wrapper renders as zero leaves the child unbounded,\n"
				. "which is the one thing \\Test\\Unit::runInCli() exists to prevent, so it\n"
				. "refuses the budget rather than running the child without a timeout."
			);
		}

		/**
		 * Every booted child visits as itself, because e107 counts page hits per address and warns the ninetieth visit within five minutes off the site.
		 */
		public function testEachBootedChildVisitsAsItsOwnAddress()
		{
			$first  = $this->visit();
			$second = $this->visit($first['key']);

			self::assertTrue($first['counting'],
				'The child booted with tracking or flood control off, so nothing counts hits and this case would pass whatever the helper did.');
			self::assertNotSame($first['visitor'], $second['visitor'],
				'Two children of one run presented e107 with the same address, so the run is one visitor and its later boots meet the flood warning instead of the page under test.');
			self::assertLessThanOrEqual($first['hits'], $second['hits'],
				'Booting the second child added a hit to the first child\'s address ('.$first['visitor'].'), which is what warns a run off the site part way through.');
		}

		/**
		 * Boots a child and reports the address it visited as, encoded and for display, whether e107 counted the visit at all, and the hits standing against $key (its own address when omitted).
		 *
		 * @param string $key an encoded address, as e107 stores it
		 * @return array visitor, key, counting and hits
		 */
		private function visit($key = '')
		{
			$counted = $key === '' ? 'e107::getIPHandler()->getIP(false)' : "'".$key."'";

			list($output) = $this->runInBootedCli(
				"\$hits = e107::getDb()->createQueryBuilder()->select('online_pagecount')->from('online')"
				."->where('online_ip', ".$counted.")->where('online_user_id', '0')->fetchOne(); "
				."echo 'VISITOR=', e107::getIPHandler()->getIP(true), ' KEY=', e107::getIPHandler()->getIP(false), "
				."' COUNTING=', (int) !deftrue('e_TRACKING_DISABLED'), ' HITS=', (int) \$hits, PHP_EOL;");

			$visit = array();
			foreach ($output as $line)
			{
				if (preg_match('/^VISITOR=(\S+) KEY=([0-9a-fA-F:.]+) COUNTING=([01]) HITS=(\d+)$/', $line, $visit))
				{
					return array('visitor' => $visit[1], 'key' => $visit[2], 'counting' => $visit[3] === '1', 'hits' => (int) $visit[4]);
				}
			}

			self::fail("The child never reported the visit it made. It printed:\n".implode("\n", $output));
		}

		/**
		 * A child that boots e107 is started by {@see \Test\Unit::runInBootedCli()} or {@see \Test\Unit::runInCli()}, which bound it with a timeout; this catches a test file that starts a process and names class2.php itself.
		 */
		public function testNoUnitTestBootsE107InAChildByHand()
		{
			$offenders = array();

			foreach (\Test\Tree::phpFiles('tests/unit') as $file)
			{
				if ($this->startsAChildOfItsOwn(file_get_contents($file)))
				{
					$offenders[] = \Test\Tree::relativePath($file);
				}
			}

			$this->assertSame(
				array(),
				$offenders,
				"These unit tests start a process and name class2.php.\n"
				. "Boot the child with \\Test\\Unit::runInBootedCli() instead, or with runInCli()\n"
				. "and a boot string of its own when it needs its own environment. Both run it\n"
				. "under timeout, so a child that wedges fails its own test rather than stalling\n"
				. "every test behind it. A test whose process is not that bootstrap says why in\n"
				. "a docblock, on one line: @ownSubprocess and the reason."
			);
		}

		/**
		 * @dataProvider childSources
		 * @param string $source
		 * @param bool $flagged
		 */
		public function testTheBootCheckReadsCodeAndTheReasonGiven($source, $flagged)
		{
			$this->assertSame($flagged, $this->startsAChildOfItsOwn($source));
		}

		public function childSources()
		{
			$spliced = <<<'PHP'
<?php
$code = "\$_E107 = array('cli' => true); ";
$code .= "require_once('" . addslashes(APP_PATH . '/class2.php') . "'); ";
exec(sprintf('php -r %s 2>&1', escapeshellarg($code)), $output, $status);
PHP;

			$namedElsewhere = <<<'PHP'
<?php
$class2Path = $root . '/class2.php';
$php = "require_once ('" . addslashes($class2Path) . "'); ";
\shell_exec('php -r ' . escapeshellarg($php));
PHP;

			$interpolated = <<<'PHP'
<?php
$code = <<<CODE
require_once('{$root}/class2.php');
echo e_VERSION;
CODE;
$child = proc_open(array(PHP_BINARY, '-r', $code), $descriptors, $pipes);
PHP;

			$wholeInOneString = <<<'PHP'
<?php
exec('cd ' . escapeshellarg(APP_PATH) . ' && php -r ' . escapeshellarg("require_once 'class2.php'; echo e_VERSION;"));
PHP;

			$backticks = <<<'PHP'
<?php
$version = `php -r "require_once('{$root}/class2.php'); echo e_VERSION;"`;
PHP;

			$noReason = <<<'PHP'
<?php
/**
 * @ownSubprocess
 */
class probeTest
{
	public function testBoot()
	{
		passthru('php -r ' . escapeshellarg("require_once('" . APP_PATH . "/class2.php');"));
	}
}
PHP;

			$noReasonOnOneLine = <<<'PHP'
<?php
/** @ownSubprocess */
class probeTest
{
	public function testBoot()
	{
		passthru('php -r ' . escapeshellarg("require_once('" . APP_PATH . "/class2.php');"));
	}
}
PHP;

			$sharedBase = <<<'PHP'
<?php
$this->runInCli("require_once('" . APP_PATH . "/class2.php');", '', array('HTTP_HOST' => 'mta.example.com'));
PHP;

			$aMethodNamedExec = <<<'PHP'
<?php
$code = "require_once('" . APP_PATH . "/class2.php'); ";
$pdo->exec($code);
PHP;

			$noClass2 = <<<'PHP'
<?php
exec('php -r ' . escapeshellarg('include ' . var_export($target, true) . ';'), $output, $status);
PHP;

			$noProcess = <<<'PHP'
<?php
$this->assertStringContainsString("require_once('../../class2.php');", $page);
PHP;

			$class2InAComment = <<<'PHP'
<?php
// The page it lints requires class2.php.
exec('php -l ' . escapeshellarg($file), $output, $status);
PHP;

			$reasonGiven = <<<'PHP'
<?php
/** @ownSubprocess lints the generated page with php -l; class2.php is text the page is asserted to hold */
class generatorTest
{
	public function testLint()
	{
		$this->assertStringContainsString("require_once('../../class2.php');", $page);
		exec('php -l ' . escapeshellarg($file), $output, $status);
	}
}
PHP;

			return array(
				'class2.php spliced into a require for php -r' => array($spliced, true),
				'the path built in a statement of its own' => array($namedElsewhere, true),
				'the path interpolated into a heredoc' => array($interpolated, true),
				'a whole require in one string' => array($wholeInOneString, true),
				'a child run through backticks' => array($backticks, true),
				'the tag without a reason' => array($noReason, true),
				'the one-line tag without a reason' => array($noReasonOnOneLine, true),
				'a boot string handed to the shared base' => array($sharedBase, false),
				'a method that shares a launcher name' => array($aMethodNamedExec, false),
				'a child that names no class2.php' => array($noClass2, false),
				'class2.php with no process' => array($noProcess, false),
				'class2.php named only in a comment' => array($class2InAComment, false),
				'the tag with its reason' => array($reasonGiven, false),
			);
		}

		/**
		 * A test that writes the process-wide parser gets every setting back as it was found, in the type it was found in.
		 */
		public function testTheParserStateHelperPutsBackWhatItFound()
		{
			$parser = e107::getParser();
			$outer = $this->parserState();

			self::assertSame(
				array('staticUrl', 'modRewriteMedia', 'fontawesome', 'bootstrap', 'multibyte', 'thumbWidth',
					'thumbHeight', 'thumbCrop'),
				array_keys($outer),
				"\\Test\\Unit captures a parser setting this test does not dirty below, or has stopped capturing\n"
				. "one it does. Every setting the base class promises to put back is written here first, because\n"
				. "an assertion over the captured array alone passes whatever that array happens to contain.");

			try
			{
				$modRewriteMedia = new \e107\Reflection\ReflectionProperty('e_parse', 'modRewriteMedia');
				$modRewriteMedia->setValue($parser, '');

				$found = $this->parserState();

				$parser->setmodRewriteMedia(true);
				$parser->setFontAwesome(6);
				$parser->setBootstrap(5);
				$parser->setMultibyte(!$found['multibyte']);
				$parser->thumbWidth(320);
				$parser->thumbHeight(240);
				$parser->thumbCrop(1);
				$parser->setStaticUrl('https://static.example.com/');
				$parser->staticUrl('{e_WEB}script.js');

				self::assertNotSame(array(), $parser->getStaticUrlMap(),
					"Nothing below measures the discarding of a URL map unless serving a path under a static\n"
					. "URL builds one. e_parse::staticUrl() returns before it builds anything when e_ADMIN_AREA\n"
					. "is true, so a unit process booted inside an admin directory would land here.");

				$this->restoreParserState($found);

				self::assertSame($found, $this->parserState(),
					"A parser setting came back as something other than what \\Test\\Unit::parserState() found.\n"
					. "e_parse::setmodRewriteMedia() casts to bool over a parser born holding '', and\n"
					. "setFontAwesome() and setBootstrap() cast to int over properties born holding null, so\n"
					. "the setters cannot put back every value they accept and\n"
					. "\\Test\\Unit::restoreParserState() writes the properties instead.");

				self::assertSame(array(), $parser->getStaticUrlMap(),
					'The map of the domain already issued per path describes the static URL that has just been '
					. 'replaced, so leaving it behind serves the next test a domain nothing configures any more.');
			}
			finally
			{
				$this->restoreParserState($outer);
			}
		}

		/**
		 * An override that a save stored while it was set is taken out of storage as well as memory when it is put back.
		 */
		public function testAPreferenceOverrideThatASaveStoredIsPutBackInStorage()
		{
			$config = e107::getConfig();
			$restore = $this->withCorePrefs(array(__CLASS__ => 1));

			try
			{
				$config->saveWithoutLog(false, true, false);

				self::assertSame(1, self::storedPrefsArray('SitePrefs')[__CLASS__], 'the save has to have stored the override for the test to say anything');
			}
			finally
			{
				$restore();
			}

			self::assertNull($config->get(__CLASS__));
			self::assertArrayNotHasKey(__CLASS__, self::storedPrefsArray('SitePrefs'), 'the override a save stored was left in storage');
		}

		/**
		 * An override on a configuration holding a whole array its caller supplied, which journals no change, is taken out of storage too when a save stored it.
		 */
		public function testAnOverrideOnAWholeArrayThatASaveStoredIsPutBackInStorage()
		{
			$this->withScratchRow(function (e_pref $config)
			{
				$config->loadData(array('found' => 1), false);
				$restore = $this->withConfigPrefs($config, array('found' => 2));
				$config->saveWithoutLog(false, true, false);
				$restore();

				self::assertSame(1, self::storedPrefsArray(__CLASS__)['found']);
			});
		}

		/**
		 * A stored row put back is put back in the memory of the configuration that caches it too, which a save had taken the row's newer values into.
		 */
		public function testAStoredRowPutBackIsPutBackInMemoryToo()
		{
			$this->withScratchRow(function (e_pref $config)
			{
				$config->set('kept', 1)->saveWithoutLog(false, true, false);
				$restoreKept = $this->keepStoredPrefs(__CLASS__, $config);

				$elsewhere = new e_pref(__CLASS__, __CLASS__);
				$elsewhere->load(null, true)->set('kept', 2)->saveWithoutLog(false, true, false);
				$config->set('saved', 1)->saveWithoutLog(false, true, false);

				self::assertSame(2, $config->get('kept'), 'the save has to have taken the stored value on for the test to say anything');

				$restoreKept();

				self::assertSame(1, $config->get('kept'));
			});
		}

		/**
		 * A row there was none of is taken out of the memory of the configuration that caches it too when it is removed again.
		 */
		public function testARowRemovedAgainIsTakenOutOfMemoryToo()
		{
			$this->withScratchRow(function (e_pref $config)
			{
				$restoreAbsent = $this->keepStoredPrefs(__CLASS__, $config);
				$config->set('kept', 1)->saveWithoutLog(false, true, false);

				self::assertNotNull(self::storedPrefsValue(__CLASS__), 'the save has to have stored the row for the test to say anything');

				$restoreAbsent();

				self::assertNull(self::storedPrefsValue(__CLASS__));
				self::assertNull($config->get('kept'));
			});
		}

		/**
		 * A preference override nothing saved is put back in memory alone, so its restore stores nothing else the process has set.
		 */
		public function testAPreferenceOverrideNothingSavedLeavesStorageAlone()
		{
			$config = e107::getConfig();
			$before = self::storedPrefsValue('SitePrefs');
			$config->set(__CLASS__, 1);

			try
			{
				$restore = $this->withCorePrefs(array('post_html' => e_UC_NOBODY));
				$restore();

				self::assertSame($before, self::storedPrefsValue('SitePrefs'));
			}
			finally
			{
				$config->remove(__CLASS__);
			}
		}

		/**
		 * Runs $run with a configuration of a row of its own, which is gone again afterwards.
		 *
		 * @param callable $run given the {@see \e_pref}
		 * @return void
		 */
		private function withScratchRow($run)
		{
			$config = new e_pref(__CLASS__, __CLASS__);
			$restoreRow = $this->keepStoredPrefs(__CLASS__, $config);

			try
			{
				$run($config);
			}
			finally
			{
				$restoreRow();
			}
		}

		/**
		 * Whether a docblock in $source holds one of PHPUnit's separate process annotations, which it reads anywhere on a line.
		 *
		 * @param string $source
		 * @return bool
		 */
		private function isMarkedForAProcessOfItsOwn($source)
		{
			$mark = '/@run(?:TestsIn|ClassIn|In)SeparateProcess(?:es)?\b/';

			if (!preg_match($mark, $source))
			{
				return false;
			}

			foreach (token_get_all($source) as $token)
			{
				if (\Test\Tokens::id($token) === T_DOC_COMMENT && preg_match($mark, $token[1]))
				{
					return true;
				}
			}

			return false;
		}

		/**
		 * The parent class a file declares, if it is one a test must not
		 * extend directly.
		 *
		 * @param string $source
		 * @return string|null
		 */
		private function declaredParent($source)
		{
			$matches = array();
			if (!preg_match_all('/\bclass\s+\w+\s+extends\s+(\\\\?[A-Za-z_\\\\][\w\\\\]*)/', $source, $matches))
			{
				return null;
			}

			foreach ($matches[1] as $parent)
			{
				if (in_array($parent, self::$forbiddenParents, true))
				{
					return $parent;
				}
			}

			return null;
		}

		/**
		 * Whether $source starts a process and names class2.php in a string without a docblock that gives the reason, as `@ownSubprocess <reason>` on one line.
		 *
		 * @param string $source
		 * @return bool
		 */
		private function startsAChildOfItsOwn($source)
		{
			$tokens = token_get_all($source);
			$launches = false;
			$namesClass2 = false;

			foreach ($tokens as $i => $token)
			{
				$id = \Test\Tokens::id($token);

				if ($id === T_DOC_COMMENT && preg_match('/(?:^|\*)[ \t]*@ownSubprocess[ \t]+(?!\*+\/)\S/m', $token[1]))
				{
					return false;
				}

				$launches = $launches || $id === '`' || in_array(\Test\Tokens::calledFunction($tokens, $i), self::$launchers, true);
				$namesClass2 = $namesClass2 || (in_array($id, array(T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE), true)
					&& strpos($token[1], 'class2.php') !== false);
			}

			return $launches && $namesClass2;
		}
	}
