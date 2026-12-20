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
 * What e107_tests/bin/e107-tests does with an env that --env names from another worktree, run from copies in scratch trees against a stand-in docker that records each call.
 */
class harnessEnvOwnershipTest extends \Codeception\Test\Unit
{
	use \Test\ScratchFiles;

	const THEIRS = 'e107-0000000a-php8-5-mariadb-10-11';
	const OURS = 'e107-0000000b-php8-5-mariadb-10-11';
	const RUNS_UNIT = 'exec .*lib/sandbox/run\.php unit';

	/** @var string the stand-in, which appends each call to docker.log and reads its envs from docker.ps */
	private $docker;

	/** @var string the tree whose copy of the harness every case runs */
	private $ours;

	/** @var string the tree THEIRS belongs to, with a copy of its own */
	private $theirs;

	protected function _before()
	{
		$this->docker = $this->makeScratchDir('harness_docker').'docker';
		$this->writeScratchFile($this->docker, <<<'SH'
#!/bin/sh
printf '%s\n' "$*" >> "$0.log"
case " $* " in
	' ps '*) cat "$0.ps" ;;
	*' ps --services '*) echo web ;;
	*' ps --format '*) echo 'db running healthy' ;;
	*' port '*) echo 0.0.0.0:8080 ;;
	*' up '*) printf '%s\t%s\t%s\t%s\t%s\trunning\tweb\n' "$COMPOSE_PROJECT_NAME" "$E107_PHP_VERSION" "$E107_DB_IMAGE" "$E107_WITH_XDEBUG" "$E107_APP_PATH" >> "$0.ps" ;;
esac
SH
		);
		chmod($this->docker, 0755);
		touch($this->docker.'.log');

		$this->ours = $this->treeWithHarness('harness_ours');
		$this->theirs = $this->treeWithHarness('harness_theirs');

		$this->writeScratchFile($this->docker.'.ps',
			self::THEIRS."\t8.5\tmariadb:10.11\tno\t".$this->theirs."\trunning\tweb\n"
			.self::OURS."\t8.5\tmariadb:10.11\tno\t".$this->ours."\trunning\tweb\n");
	}

	protected function _after()
	{
		$this->removeScratch();
	}

	/**
	 * @dataProvider commandsThatWriteOrRunTests
	 * @param string $command
	 */
	public function testACommandThatWritesOrRunsTestsRefusesAnotherWorktreesEnv($command)
	{
		list($output, $status) = $this->harnessWith('--env '.self::THEIRS.' '.$command);

		self::assertSame(1, $status, $output);
		self::assertStringContainsString('refusing to ', $output);
		self::assertStringContainsString(self::THEIRS.': it belongs to '.$this->theirs, $output);
		self::assertStringContainsString('Use --worktree '.$this->theirs.', or pass --force', $output);
		self::assertSame(array(), preg_grep('/^compose -p /', $this->dockerCalls()), 'the harness reached the env before refusing it');
	}

	public function commandsThatWriteOrRunTests()
	{
		return array(
			'run'      => array('run unit'),
			'ci-unit'  => array('ci-unit'),
			'exec'     => array('exec true'),
			'shell'    => array('shell'),
			'db-shell' => array('db-shell'),
			'sql'      => array("sql 'SELECT 1'"),
			'install'  => array('install'),
			'reset'    => array('reset'),
			'down'     => array('down'),
		);
	}

	/**
	 * @dataProvider commandsThatOnlyRead
	 * @param string $command
	 */
	public function testACommandThatOnlyReadsTakesAnotherWorktreesEnvAsGiven($command)
	{
		list($output, $status) = $this->harnessWith('--env '.self::THEIRS.' '.$command);

		self::assertSame(0, $status, $output);
		self::assertStringNotContainsString('refusing', $output);
	}

	public function commandsThatOnlyRead()
	{
		return array(
			'urls'   => array('urls'),
			'status' => array('status'),
			'logs'   => array('logs'),
			'list'   => array('list'),
		);
	}

	/**
	 * @dataProvider forcedCommands
	 * @param string $command
	 * @param string $call
	 * @param string $warning
	 */
	public function testForceActsOnAnotherWorktreesEnvAndSaysWhoseItIs($command, $call, $warning)
	{
		list($output, $status) = $this->harnessWith('--env '.self::THEIRS.' '.$command);

		self::assertSame(0, $status, $output);
		self::assertStringContainsString('!! '.$warning.' '.self::THEIRS.', which belongs to '.$this->theirs, $output);
		$this->assertCalled(self::THEIRS, $call);
	}

	public function forcedCommands()
	{
		return array(
			'--force before the command' => array('--force run unit', self::RUNS_UNIT, 'run tests in'),
			'--force after down'         => array('down --force', 'down --remove-orphans', 'tear down'),
		);
	}

	public function testThisWorktreesOwnEnvRunsTestsWithoutForce()
	{
		$this->assertRanTestsQuietlyIn(self::OURS, $this->harnessWith('--env '.self::OURS.' run unit'));
	}

	/**
	 * @dataProvider harnessModes
	 * @param int $mode of the owner's own copy, which --worktree hands over to only when it is executable
	 */
	public function testTheWorktreeTheRefusalNamesRunsTestsInItsEnvWithoutForce($mode)
	{
		chmod($this->theirs.'/e107_tests/bin/e107-tests', $mode);

		$this->assertRanTestsQuietlyIn(self::THEIRS,
			$this->harnessWith('--worktree '.escapeshellarg($this->theirs).' --env '.self::THEIRS.' run unit'));
	}

	public function harnessModes()
	{
		return array(
			'handed over to its own copy'    => array(0755),
			'targeted by the copy run here'  => array(0644),
		);
	}

	public function testCleanCleansThisWorktreeAndNeverThroughAnotherWorktreesEnv()
	{
		$config = $this->writeScratchFile($this->ours.'/e107_config.php', '<?php');

		list($output, $status) = $this->harnessWith('--env '.self::THEIRS.' clean');

		self::assertSame(0, $status, $output);
		self::assertFalse(is_file($config), 'clean left this worktree\'s install in place');
		self::assertSame(array(), $this->callsTo(self::THEIRS, ''), 'clean worked through the web container of an env that mounts another worktree');
	}

	/**
	 * @dataProvider relockForms
	 * @param string $force
	 */
	public function testRelockTearsDownTheEnvItStartedAndNotTheOneEnvNames($force)
	{
		list($output, $status) = $this->harnessWith('--env '.self::THEIRS.$force.' relock composer.php5.6.lock');

		self::assertSame(0, $status, $output);
		self::assertSame(array(), $this->callsTo(self::THEIRS, 'down'), $output);
		$this->assertCalled('e107-'.substr(sha1($this->ours), 0, 8).'-php5-6-mariadb-10-11', 'down --remove-orphans');
	}

	public function relockForms()
	{
		return array(
			'as given' => array(''),
			'forced'   => array(' --force'),
		);
	}

	/**
	 * @param string $label
	 * @return string the root of a fresh tree the harness recognises, its copy of the harness under test executable, without a trailing slash
	 */
	private function treeWithHarness($label)
	{
		$root = rtrim(realpath($this->makeScratchDir($label)), '/');
		mkdir($root.'/e107_handlers');
		$this->writeScratchFile($root.'/e107_tests/docker/compose.yml', '');
		$this->writeScratchFile($root.'/e107_tests/bin/e107-tests', file_get_contents(codecept_root_dir().'bin/e107-tests'));
		chmod($root.'/e107_tests/bin/e107-tests', 0755);

		return $root;
	}

	/**
	 * @param string $args shell words after the script
	 * @return array the output, stdout and stderr interleaved, then the exit status
	 */
	private function harnessWith($args)
	{
		$output = array();
		$status = 0;
		exec(sprintf('PATH=%s timeout 60 bash %s %s </dev/null 2>&1',
			escapeshellarg(dirname($this->docker).':'.getenv('PATH')), escapeshellarg($this->ours.'/e107_tests/bin/e107-tests'), $args), $output, $status);

		if($status === 124)
		{
			self::fail("the harness wedged:\n".implode("\n", $output));
		}

		return array(implode("\n", $output), $status);
	}

	/**
	 * @return string[] the arguments of every docker call so far, one per line of them
	 */
	private function dockerCalls()
	{
		return file($this->docker.'.log', FILE_IGNORE_NEW_LINES);
	}

	/**
	 * @param string $project
	 * @param array $run the output and exit status {@see harnessEnvOwnershipTest::harnessWith()} returned
	 */
	private function assertRanTestsQuietlyIn($project, array $run)
	{
		list($output, $status) = $run;

		self::assertSame(0, $status, $output);
		self::assertStringNotContainsString('belongs to', $output);
		$this->assertCalled($project, self::RUNS_UNIT);
	}

	/**
	 * @param string $project
	 * @param string $pattern as for {@see harnessEnvOwnershipTest::callsTo()}
	 */
	private function assertCalled($project, $pattern)
	{
		self::assertNotEmpty($this->callsTo($project, $pattern), "no compose call on $project matched $pattern:\n".implode("\n", $this->dockerCalls()));
	}

	/**
	 * @param string $project
	 * @param string $pattern a regular expression the rest of the compose call must start with, '' for any
	 * @return string[] the compose calls on $project that match
	 */
	private function callsTo($project, $pattern)
	{
		return preg_grep('#^compose -p '.preg_quote($project, '#').' '.$pattern.'#', $this->dockerCalls());
	}
}
