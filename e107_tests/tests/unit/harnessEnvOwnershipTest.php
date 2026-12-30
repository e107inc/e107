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
 * What e107_tests/bin/e107-tests does with an env that --env names from another worktree and with a worktree that git has half removed, run from copies in scratch trees against a stand-in docker that records each call.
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
	 * @dataProvider halfRemovedWorktrees
	 * @param string[] $gone what is missing from the worktree
	 * @param string $why
	 */
	public function testAHalfRemovedWorktreeIsRefusedAndTheCheckoutAroundItIsLeftAlone(array $gone, $why)
	{
		$around = $this->treeWithHarness('harness_around');
		$worktree = $this->worktreeIn($around);
		foreach($gone as $path)
		{
			is_dir("$worktree/$path") ? self::removeTree("$worktree/$path") : unlink("$worktree/$path");
		}
		$installed = array($this->writeScratchFile($around.'/e107_config.php', '<?php'), $this->writeScratchFile($worktree.'/e107_config.php', '<?php'));
		$own = $worktree.'/e107_tests/bin/e107-tests';
		!is_file($own) || chmod($own, 0644);

		$runs = array($this->harnessWith('--worktree '.escapeshellarg($worktree).' clean'));
		if(is_file($own))
		{
			$this->ours = $worktree;
			$runs[] = $this->harnessWith('clean');
		}

		self::assertSame($installed, array_values(array_filter($installed, 'is_file')), 'clean removed an installed site: '.$runs[0][0]);
		foreach($runs as $run)
		{
			self::assertSame(1, $run[1], $run[0]);
			self::assertStringContainsString("refusing to run 'clean': $worktree is not a whole worktree: ".str_replace('%around', $around, $why), $run[0]);
		}
	}

	public function halfRemovedWorktrees()
	{
		return array(
			'its harness and .git are gone' => array(array('e107_tests', '.git', 'record'), 'it has no e107_tests/docker or no e107_handlers'),
			'half of its folder is gone'    => array(array('e107_handlers', '.git', 'record'), 'it has no e107_tests/docker or no e107_handlers'),
			'its record in git is gone'     => array(array('record'), 'git has no record of it any more'),
			'only its .git is gone'         => array(array('.git'), 'it has no .git and lies inside %around'),
		);
	}

	/**
	 * @dataProvider commandsThatWriteOrRunTests
	 * @dataProvider commandsThatWriteElsewhere
	 * @param string $command
	 */
	public function testACommandThatWritesOrRunsTestsRefusesAWorktreeGitHasNoRecordOf($command)
	{
		$this->ours = $this->worktreeIn($this->treeWithHarness('harness_around'));
		self::removeTree($this->ours.'/record');

		list($output, $status) = $this->harnessWith($command);

		self::assertSame(1, $status, $output);
		self::assertStringContainsString("refusing to run '".strtok($command, ' ')."': ".$this->ours.' is not a whole worktree', $output);
		self::assertSame(array(), $this->dockerCalls());
	}

	public function commandsThatWriteElsewhere()
	{
		return array(
			'up'     => array('up'),
			'clean'  => array('clean'),
			'relock' => array('relock composer.php5.6.lock'),
			'image'  => array('image --build'),
			'gc'     => array('gc'),
			'graft'  => array('graft /nowhere'),
		);
	}

	/**
	 * @dataProvider commandsThatOnlyRead
	 * @param string $command
	 */
	public function testACommandThatOnlyReadsAnswersInAWorktreeGitHasNoRecordOf($command)
	{
		$this->ours = $this->worktreeIn($this->treeWithHarness('harness_around'));
		self::removeTree($this->ours.'/record');

		list($output, $status) = $this->harnessWith('--env '.self::THEIRS.' '.$command);

		self::assertSame(0, $status, $output);
	}

	/**
	 * @dataProvider commandsThatOnlyRead
	 * @param string $command
	 */
	public function testACommandThatOnlyReadsAnswersForAFolderWithoutAHarness($command)
	{
		self::removeTree($this->theirs.'/e107_tests');

		list($output, $status) = $this->harnessWith('--worktree '.escapeshellarg($this->theirs).' --env '.self::THEIRS.' '.$command);

		self::assertSame(0, $status, $output);
	}

	public function testAWorktreeGitHasARecordOfByARelativePathRunsTests()
	{
		$this->recordWorktree($this->theirs, './record');

		$this->assertRanTestsQuietlyIn(self::THEIRS,
			$this->harnessWith('--worktree '.escapeshellarg($this->theirs).' --env '.self::THEIRS.' run unit'));
	}

	public function testAWorktreeInsideAnotherCheckoutIsCleanedAlone()
	{
		$around = $this->treeWithHarness('harness_around');
		mkdir($around.'/.git');
		$worktree = $this->worktreeIn($around);
		$this->ours = $around;

		foreach(array($worktree, $around) as $cleaned)
		{
			$config = $this->writeScratchFile($cleaned.'/e107_config.php', '<?php');
			$other = $this->writeScratchFile(($cleaned === $around ? $worktree : $around).'/e107_config.php', '<?php');

			list($output, $status) = $this->harnessWith('--worktree '.escapeshellarg($cleaned).' clean');

			self::assertSame(0, $status, $output);
			self::assertFalse(is_file($config), $output);
			self::assertTrue(is_file($other), $output);
		}
	}

	public function testTheHarnessHandedOverToIsToldToStayInItsOwnWorktree()
	{
		$this->writeScratchFile($this->theirs.'/e107_tests/bin/e107-tests', "#!/bin/sh\necho \"\$E107_TESTS_NO_HANDOVER \$*\"\n");

		list($output) = $this->harnessWith('--worktree '.escapeshellarg($this->theirs).' clean');

		self::assertStringEndsWith("\n1 clean", $output);
	}

	/**
	 * @dataProvider commandsThatTakeNoFlags
	 * @param string $command
	 */
	public function testAFlagAfterACommandThatTakesNoneIsRefused($command)
	{
		$config = $this->writeScratchFile($this->ours.'/e107_config.php', '<?php');

		list($output, $status) = $this->harnessWith($command.' --worktree '.escapeshellarg($this->theirs));

		self::assertSame(1, $status, $output);
		self::assertStringContainsString('--worktree and --force go before it', $output);
		self::assertFileExists($config);
		self::assertSame(array(), $this->dockerCalls());
	}

	/**
	 * @dataProvider refsToGraft
	 * @param string $ref
	 * @param string $branch the branch the second of the two worktrees at that commit has
	 * @param int $worktrees how many are at that commit
	 * @param string|null $grafted
	 */
	public function testGraftWritesOnlyIntoTheWorktreeThatHasTheRef($ref, $branch, $worktrees, $grafted)
	{
		$this->writeScratchFile($this->ours.'/e107_tests/lib/sandbox/run.php', '');
		$this->writeScratchFile($this->ours.'/e107_tests/lib/config.php', '');
		$trees = array();
		$list = '';
		foreach(array_slice(array('first' => 'other', 'second' => $branch), 2 - $worktrees) as $name => $checkedOut)
		{
			$trees[$name] = rtrim($this->makeScratchDir('graft_'.$name), '/');
			mkdir($trees[$name].'/e107_admin');
			$list .= "worktree {$trees[$name]}\nHEAD abc\nbranch refs/heads/$checkedOut\n\n";
		}
		$git = $this->writeScratchFile(dirname($this->docker).'/git', "#!/bin/sh\ncase \"\$*\" in *rev-parse*) echo abc ;; *) cat \"\$0.list\" ;; esac\n");
		$this->writeScratchFile($git.'.list', $list);
		chmod($git, 0755);

		list($output, $status) = $this->harnessWith('graft '.$ref);

		self::assertSame($grafted === null ? 1 : 0, $status, $output);
		self::assertSame($grafted === null ? array() : array($grafted), array_keys(array_filter($trees, function($tree)
		{
			return is_dir($tree.'/e107_tests');
		})), $output);
	}

	public function refsToGraft()
	{
		return array(
			'a branch another worktree is level with' => array('mine', 'mine', 2, 'second'),
			'a commit one worktree is at'             => array('abc', 'mine', 1, 'second'),
			'a commit two worktrees are at'           => array('abc', 'mine', 2, null),
		);
	}

	public function commandsThatTakeNoFlags()
	{
		return array(
			'clean'    => array('clean'),
			'install'  => array('install'),
			'relock'   => array('relock composer.lock'),
			'shell'    => array('shell'),
			'db-shell' => array('db-shell'),
		);
	}

	/**
	 * @dataProvider pathsThatNameNoWorktree
	 * @param string $path below this worktree
	 */
	public function testWorktreeTakesTheRootFolderAlone($path)
	{
		$config = $this->writeScratchFile($this->ours.'/e107_config.php', '<?php');

		list($output, $status) = $this->harnessWith('--worktree '.escapeshellarg($path === '' ? '' : $this->ours.$path).' clean');

		self::assertSame(1, $status, $output);
		self::assertFileExists($config);
	}

	public function pathsThatNameNoWorktree()
	{
		return array(
			'none'                    => array(''),
			'a folder of a worktree'  => array('/e107_handlers'),
			'a folder that is not there' => array('/gone'),
		);
	}

	/**
	 * @param string $around
	 * @return string the root of a whole worktree inside the checkout $around, with git's record of it in its folder "record"
	 */
	private function worktreeIn($around)
	{
		$worktree = $around.'/worktrees/one';
		mkdir(dirname($worktree));
		rename($this->treeWithHarness('harness_inner'), $worktree);
		$this->recordWorktree($worktree, $worktree.'/record');

		return $worktree;
	}

	/**
	 * @param string $root
	 * @param string $record git's record of the worktree, its folder "record", as the worktree's .git names it
	 * @return void
	 */
	private function recordWorktree($root, $record)
	{
		mkdir($root.'/record');
		$this->writeScratchFile($root.'/.git', "gitdir: $record\n");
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
