<?php

/**
 * Covers what a CI job says of the databases it ran a suite on: `.github/actions/harness-stack/cells.sh`, with a stand-in for `e107-tests` and for the clock that cuts it off.
 */
class harnessCellsTest extends \Codeception\Test\Unit
{
	use \Test\ScratchFiles;

	/** @var string with a trailing slash */
	private $root;

	protected function _before()
	{
		$this->root = $this->makeScratchDir('harness_cells');
		$this->script($this->root.'bin/timeout', 'echo "$3" >'.escapeshellarg($this->root.'limit')."\nshift 3\nexec \"\$@\"");
		$this->script($this->root.'bin/date', 'cat '.escapeshellarg($this->root.'now'));
		$this->writeScratchFile($this->root.'now', '0');
	}

	protected function _after()
	{
		$this->removeScratch();
	}

	/**
	 * @dataProvider runs
	 * @param array[] $runs by database, what its run prints and exits with; `timeout` exits with 124 when it cut a run off, with 137 when it had to kill it
	 * @param string[] $expected the lines after the last log group, %d for the minutes a run may take
	 * @param bool $long whether the runs end when their time is up
	 */
	public function testTheLastLinesSayHowEachFailedRunEnded(array $runs, array $expected, $long = false)
	{
		$lines = $this->runCells($runs, $long);

		$last = array_slice($lines, array_search('::endgroup::', array_reverse($lines, true), true) + 1);
		$minutes = (int) file_get_contents($this->root.'limit') / 60;
		self::assertSame(array_map(function($line) use ($minutes)
		{
			return str_replace('%d', $minutes, $line);
		}, $expected), $last);
	}

	public function runs()
	{
		$passed = "\033[32;1m✔\033[39;22m \033[35;1mfooTest:\033[39;22m One \033[32m(0.01s)\033[39m\n";
		$failed = "\033[31;1m✖\033[39;22m \033[35;1mfooTest:\033[39;22m Two | \"50%\" \033[32m(0.01s)\033[39m\n";
		$erred = "\033[31;1mE\033[39;22m \033[35;1mfooTest:\033[39;22m Three \033[32m(0.01s)\033[39m\n";
		$list = "There was 1 failure:\n1) fooTest: Two\nFAILURES!\nTests: 2, Assertions: 2, Failures: 1.\n";
		$warned = "\033[33;1mW\033[39;22m \033[35;1mfooTest:\033[39;22m Four \033[32m(0.01s)\033[39m\n";
		$log = '; the log is the group of that name in this step.';

		return array(
			'every one passed'              => array(array('mysql:8.0' => array($passed, 0)), array()),
			'one failed, then one passed'   => array(
				array('mysql:8.0' => array($passed.$failed.$list, 1), 'mariadb:10.11' => array($passed, 0)),
				array("::error title=PHP 5.6%2C mysql%3A8.0::PHP 5.6, mysql:8.0: run failed (exit 1)$log%0A1) fooTest: Two"),
			),
			'one cut off, then one passed'  => array(
				array('mysql:8.0' => array($passed, 124), 'mariadb:10.11' => array($passed, 0)),
				array("::error title=PHP 5.6%2C mysql%3A8.0::PHP 5.6, mysql:8.0: cut off by our limit of %d minutes, no failed test in its output so far$log"),
			),
			'both cut off, one with faults' => array(
				array('mysql:8.0' => array($passed.$failed.$erred.$warned, 124), 'mariadb:10.11' => array($passed, 124)),
				array(
					"::error title=PHP 5.6%2C mysql%3A8.0::PHP 5.6, mysql:8.0: cut off by our limit of %d minutes, failed tests in its output so far: 3$log%0A✖ fooTest: Two | \"50%25\" (0.01s)%0AE fooTest: Three (0.01s)%0AW fooTest: Four (0.01s)",
					"::error title=PHP 5.6%2C mariadb%3A10.11::PHP 5.6, mariadb:10.11: cut off by our limit of %d minutes, no failed test in its output so far$log",
				),
			),
			'cut off in the middle of a line' => array(
				array('mysql:8.0' => array($passed.'fooTest: Fi', 124)),
				array("::error title=PHP 5.6%2C mysql%3A8.0::PHP 5.6, mysql:8.0: cut off by our limit of %d minutes, no failed test in its output so far$log"),
			),
			'killed when its time was up'   => array(
				array('mysql:8.0' => array($passed.$failed, 137)),
				array("::error title=PHP 5.6%2C mysql%3A8.0::PHP 5.6, mysql:8.0: cut off by our limit of %d minutes, failed tests in its output so far: 1$log%0A✖ fooTest: Two | \"50%25\" (0.01s)"),
				true,
			),
			'killed before that'            => array(
				array('mysql:8.0' => array($passed, 137)),
				array("::error title=PHP 5.6%2C mysql%3A8.0::PHP 5.6, mysql:8.0: run failed (exit 137)$log"),
			),
		);
	}

	/**
	 * @param array[] $runs
	 * @param bool $long
	 * @return string[] what the job's step prints
	 */
	private function runCells(array $runs, $long)
	{
		$this->cells('plan --php 5.6', implode("\n", array_map(function($db)
		{
			return "--db $db";
		}, array_keys($runs)))."\n");
		foreach($runs as $db => $run)
		{
			$cell = $this->root.'e107-cells/'.strtr($db, ':.', '--');
			$this->writeScratchFile("$cell.up.rc", '0');
			$this->writeScratchFile("$cell/output", $run[0]);
			$this->script("$cell/e107_tests/bin/e107-tests", 'cat '.escapeshellarg("$cell/output")."\n"
				.($long ? 'cat '.escapeshellarg($this->root.'limit').' >'.escapeshellarg($this->root.'now')."\n" : '')."exit {$run[1]}");
		}

		return $this->cells('run ci-unit', '');
	}

	/** @return string[] the output of cells.sh */
	private function cells($arguments, $input)
	{
		$command = 'PATH='.escapeshellarg($this->root.'bin').':"$PATH" RUNNER_TEMP='.escapeshellarg($this->root)
			.' GITHUB_WORKSPACE='.escapeshellarg($this->root).' GITHUB_STEP_SUMMARY=/dev/null '
			.escapeshellarg(dirname(codecept_root_dir()).'/.github/actions/harness-stack/cells.sh')." $arguments 2>&1";
		exec('printf %s '.escapeshellarg($input)." | $command", $output);

		return $output;
	}

	private function script($path, $body)
	{
		chmod($this->writeScratchFile($path, "#!/bin/sh\n$body\n"), 0755);
	}
}
