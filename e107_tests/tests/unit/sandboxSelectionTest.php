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
 * Which test files a run's arguments select, the suite's own and a plugin's, and what a run that selects none does.
 */
class sandboxSelectionTest extends \Codeception\Test\Unit
{
	use \Test\ScratchFiles;

	/** @var string the scratch site's e107_tests, without a trailing slash */
	private $root;

	protected function _before()
	{
		require_once codecept_root_dir().'lib/sandbox/autoload.php';

		$site = realpath($this->makeScratchDir('sandbox_selection'));
		$this->root = $site.'/e107_tests';
		foreach(array(
			'e107_tests/tests/unit/OtherTest.php',
			'e107_tests/tests/unit/OwnTest.php',
			'e107_tests/tests/unit/deep/DeepTest.php',
			'e107_tests/tests/unit/deep/notes.php',
			'e107_tests/tests/acceptance/OwnCest.php',
			'e107_plugins/foo/tests/unit/FooTest.php',
			'e107_plugins/foo/tests/unit/deep/FooDeepTest.php',
			'e107_plugins/foo/tests/acceptance/FooCest.php',
			'e107_plugins/foo/vendor/library/tests/LibraryTest.php',
			'e107_plugins/bar/tests/unit/BarTest.php',
			'e107_plugins/bare/plugin.php',
		) as $file)
		{
			$this->writeScratchFile("$site/$file", '<?php');
		}
	}

	protected function _after()
	{
		$this->removeScratch();
	}

	/**
	 * @dataProvider names
	 * @param string $suite
	 * @param string $name
	 * @param string[] $expected
	 */
	public function testANameSelectsTheSuitesTestsThere($suite, $name, array $expected)
	{
		self::assertSame($expected, $this->suite($suite)->files($name));
	}

	public function names()
	{
		$foo = array('../e107_plugins/foo/tests/unit/FooTest.php', '../e107_plugins/foo/tests/unit/deep/FooDeepTest.php');

		return array(
			"a plugin's tests"                     => array('unit', '../e107_plugins/foo/tests/unit', $foo),
			"a plugin's test file"                 => array('unit', '../e107_plugins/foo/tests/unit/FooTest.php', array($foo[0])),
			"one test of a plugin's, no .php"      => array('unit', '../e107_plugins/foo/tests/unit/FooTest:testOne', array($foo[0])),
			'a plugin, for unit'                   => array('unit', '../e107_plugins/foo/', $foo),
			'a plugin, for acceptance'             => array('acceptance', '../e107_plugins/foo', array('../e107_plugins/foo/tests/acceptance/FooCest.php')),
			'every plugin'                         => array('unit', '../e107_plugins', array_merge(array('../e107_plugins/bar/tests/unit/BarTest.php'), $foo)),
			'a plugin without tests'               => array('unit', '../e107_plugins/bare', array()),
			"a folder of the suite's own"          => array('unit', 'deep', array('tests/unit/deep/DeepTest.php')),
			'a plugin, from the suite\'s folder'    => array('unit', '../../../e107_plugins/foo', $foo),
			"the suite's own, spelt with a dot"    => array('unit', './tests/unit/deep', array('tests/unit/deep/DeepTest.php')),
		);
	}

	public function testWithoutANameOnlyTheSuitesOwnTestsAreSelected()
	{
		self::assertSame(array('tests/unit/OtherTest.php', 'tests/unit/OwnTest.php', 'tests/unit/deep/DeepTest.php'), $this->suite('unit')->files());
	}

	public function testAPluginsFileLinkedIntoTheSuiteIsTheSuitesOwn()
	{
		mkdir($this->root.'/tests/acceptance/foo');
		symlink('../../../../e107_plugins/foo/tests/acceptance/FooCest.php', $this->root.'/tests/acceptance/foo/FooCest.php');

		self::assertSame(array('tests/acceptance/foo/FooCest.php'), $this->suite('acceptance')->files('tests/acceptance/foo'));
	}

	/**
	 * @dataProvider workers
	 * @param int $workers
	 */
	public function testABatchHoldsOnlyFilesThatMayShareIt($workers)
	{
		$shares = array('own/A.php' => 'own', 'plugin/B.php' => 'plugin', 'own/C.php' => 'own', 'plugin/D.php' => 'plugin', 'own/E.php' => 'own');
		$queue = new \Sandbox\Queue(array_combine(array_keys($shares), array(5.0, 4.0, 3.0, 2.0, 1.0)), $workers, $shares);

		$handedOut = array();
		while(!$queue->isEmpty())
		{
			$batch = $queue->next();
			self::assertCount(1, array_unique(array_intersect_key($shares, array_flip($batch))), 'one batch mixes '.implode(', ', $batch));
			$handedOut = array_merge($handedOut, $batch);
		}

		sort($handedOut);
		self::assertSame(array('own/A.php', 'own/C.php', 'own/E.php', 'plugin/B.php', 'plugin/D.php'), $handedOut);
	}

	public function workers()
	{
		return array('one worker' => array(1), 'two workers' => array(2));
	}

	/**
	 * @dataProvider commands
	 * @param int $jobs
	 * @param string[] $args the run's
	 * @param string[] $expected what codecept is given by each process, the files of a list in brackets
	 */
	public function testEachProcessIsToldToRunItsShareAndNoMore($jobs, array $args, array $expected)
	{
		$selection = new \Sandbox\Selection($this->suite('unit'), $args, array('-g', '--group'), array(
			'tests/unit/OwnTest.php:testOne',
			'../e107_plugins/foo/tests/unit/FooTest.php:testOne',
			$this->root.'/../e107_plugins/foo/tests/unit/FooTest.php:testTwo',
			'../e107_plugins/foo/tests/unit/deep/FooDeepTest.php',
			'../e107_plugins/gone/tests/unit/GoneTest.php:testOne',
		));
		$queue = new \Sandbox\Queue(array_fill_keys($selection->files(), 1.0), $jobs, $selection->shares($jobs));

		$commands = array();
		while(!$queue->isEmpty())
		{
			$batch = new \Sandbox\Batch(count($commands), $queue->next(), 1, '', $this->root.'/batch-'.count($commands));
			$command = implode(' ', array_merge($selection->targets($batch), $selection->options($batch)));
			$list = $batch->dir.'/files.txt';
			$commands[] = is_file($list) ? str_replace($list, '['.implode(', ', $this->sorted(file($list, FILE_IGNORE_NEW_LINES))).']', $command) : $command;
		}

		self::assertSame($this->sorted($expected), $this->sorted($commands));
	}

	public function commands()
	{
		$foo = '../e107_plugins/foo/tests/unit';

		return array(
			'the whole suite'                        => array(1, array('--steps'), array('--steps')),
			'a group of it'                          => array(1, array('-g', 'slow'), array('-g slow')),
			'two of its files'                       => array(1, array('OwnTest', 'OtherTest'), array('-o groups: sandbox: [tests/unit/OtherTest.php, tests/unit/OwnTest.php] -g sandbox')),
			'a group of two of its files'            => array(1, array('OwnTest', 'OtherTest', '-g', 'slow'), array('tests/unit/OtherTest.php -g slow', 'tests/unit/OwnTest.php -g slow')),
			'one test of a file'                     => array(1, array('OwnTest:testOne'), array('tests/unit/OwnTest.php:testOne')),
			'one data set of a test'                 => array(1, array('OwnTest:testOne with data set "a/b:c"'), array('tests/unit/OwnTest.php:testOne with data set "a/b:c"')),
			'one test, whichever file has it'        => array(1, array(':testOne'), array('tests/unit:testOne')),
			'a plugin, on one worker'                => array(1, array('../e107_plugins/foo'), array($foo)),
			'a plugin, on two'                       => array(2, array('../e107_plugins/foo'), array("$foo/FooTest.php", "$foo/deep/FooDeepTest.php")),
			"a plugin, from the suite's folder"      => array(1, array('../../../e107_plugins/foo/tests/unit'), array($foo)),
			'a group of a plugin'                    => array(1, array('../e107_plugins/foo', '-g', 'slow'), array("$foo -g slow")),
			'one test of a plugin, on one worker'    => array(1, array('../e107_plugins/foo:testOne'), array("$foo:testOne")),
			'one test of a plugin, on two'           => array(2, array('../e107_plugins/foo:testOne'), array("$foo/FooTest.php:testOne", "$foo/deep/FooDeepTest.php:testOne")),
			'every plugin and one file of the suite' => array(1, array('../e107_plugins', 'OwnTest'), array($foo, '../e107_plugins/bar/tests/unit/BarTest.php', 'tests/unit/OwnTest.php')),
			'what failed'                            => array(1, array('-g', 'failed', '--steps'), array('-g failed --steps', "$foo/FooTest.php::(testOne|testTwo)\b --steps", "$foo/deep/FooDeepTest.php --steps")),
			'what failed in one file'                => array(1, array('-g', 'failed', "$foo/FooTest.php"), array("$foo/FooTest.php::(testOne|testTwo)\b")),
		);
	}

	/**
	 * @dataProvider selectionsOfNothing
	 * @param string[] $args
	 * @param string $sentence
	 */
	public function testARunThatSelectsNoTestSaysSoAndFailsBeforeItSetsAnythingUp(array $args, $sentence)
	{
		$shell = $this->createMock('\Sandbox\Shell');
		$shell->expects(self::never())->method('run');
		$runner = new \Sandbox\Runner($shell, $this->createMock('\Sandbox\Databases'), $this->suite('unit'), new \Sandbox\Timings($this->root.'/timings.json'), array(
			'codecept'      => 'false',
			'loops'         => 'false',
			'dump'          => '',
			'base_path'     => '',
			'output'        => $this->root.'/tests/_output/unit',
			'value_options' => array('-g', '--group'),
		));

		ob_start();
		try
		{
			$status = $runner->run(1, $args);
		}
		finally
		{
			$output = ob_get_clean();
		}

		self::assertSame(5, $status, $output);
		self::assertStringStartsWith($sentence, $output);
	}

	public function testAnAbsolutePathSelectsTheTestsThere()
	{
		$suite = $this->suite('unit');

		self::assertSame(array('tests/unit/deep/DeepTest.php'), $suite->files($this->root.'/tests/unit/deep'));
		self::assertSame(array('../e107_plugins/bar/tests/unit/BarTest.php'), $suite->files(dirname($this->root).'/e107_plugins/bar'));
	}

	/**
	 * @dataProvider filters
	 * @param string[] $args
	 * @param bool $refused
	 */
	public function testAFilterBesideTheFailedListIsRefusedOnlyWhereAPluginsTestsNeedOne(array $args, $refused)
	{
		$selection = new \Sandbox\Selection($this->suite('unit'), array_merge(array('-g', 'failed'), $args), array('-g', '--group', '--filter'), array(
			'tests/unit/OwnTest.php:testOne',
			'../e107_plugins/foo/tests/unit/FooTest.php:testOne',
		));

		self::assertSame($refused, $selection->fault() !== null, (string) $selection->fault());
	}

	public function filters()
	{
		return array(
			"for a plugin's"          => array(array('--filter', 'testOne'), true),
			"for the suite's own"     => array(array('--filter', 'testOne', 'OwnTest'), false),
			'none'                    => array(array('--steps'), false),
			'a name\'s own filter'    => array(array('OwnTest:testOne'), true),
		);
	}

	public function selectionsOfNothing()
	{
		return array(
			'a plugin without tests'      => array(array('--no-colors', '../e107_plugins/bare'), "No test ran: none of the unit suite's tests matches `../e107_plugins/bare`. The unit suite's tests are the files ending in Test.php or Cest.php in tests/unit/ and in a plugin's ../e107_plugins/<plugin>/tests/unit/."),
			'a path that is not there'    => array(array('tests/unit/GoneTest.php'), 'No test ran: there is no tests/unit/GoneTest.php. '),
			'that beside one that is'     => array(array('OwnTest', 'GoneTest'), 'No test ran: there is no GoneTest. '),
			'nothing on the failed list'  => array(array('-g', 'failed'), "No test ran: none of the unit suite's tests matches `-g failed`.\n"),
		);
	}

	public function testFilesOfOneNameInTwoPluginsKeepTheirOutputApart()
	{
		$labels = array_map(function($file)
		{
			$batch = new \Sandbox\Batch(1, array($file), 1, '', $this->root.'/batch');

			return $batch->label();
		}, array('../e107_plugins/foo/tests/acceptance/AdminCest.php', '../e107_plugins/bar/tests/acceptance/AdminCest.php', 'tests/acceptance/AdminCest.php'));

		self::assertSame(array('foo-AdminCest', 'bar-AdminCest', 'AdminCest'), $labels);
	}

	/**
	 * @param string[] $strings
	 * @return string[]
	 */
	private function sorted(array $strings)
	{
		sort($strings);

		return $strings;
	}

	/**
	 * @param string $name
	 * @return \Sandbox\Suite
	 */
	private function suite($name)
	{
		return new \Sandbox\Suite($name, $this->root, array(
			'path'       => $this->root.'/tests/'.$name.'/',
			'modules'    => array('enabled' => array()),
			'extensions' => array('enabled' => array('Extension\SandboxGuard')),
		));
	}
}
