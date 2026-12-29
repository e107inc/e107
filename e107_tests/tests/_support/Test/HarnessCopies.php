<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace Test;

/**
 * Runs a copy of e107_tests/bin/e107-tests in a scratch tree against a stand-in docker that records each call; for a test that uses {@see ScratchFiles} too.
 */
trait HarnessCopies
{
	/** @var string the stand-in, which appends each call to docker.log, reads its envs from docker.ps and hands a suite's run to docker.run where there is one */
	private $docker;

	/** @var string the tree whose copy of the harness every case runs */
	private $ours;

	/**
	 * @return void
	 */
	private function makeHarnessCopy()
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
	*' lib/sandbox/run.php '*) [ ! -f "$0.run" ] || exec sh "$0.run" "$@" ;;
esac
SH
		);
		chmod($this->docker, 0755);
		touch($this->docker.'.log');

		$this->ours = $this->treeWithHarness('harness_ours');
	}

	/**
	 * @param array<string,string> $envs the tree each project belongs to
	 * @return void
	 */
	private function listEnvs(array $envs)
	{
		$rows = '';
		foreach($envs as $project => $tree)
		{
			$rows .= "$project\t8.5\tmariadb:10.11\tno\t$tree\trunning\tweb\n";
		}

		$this->writeScratchFile($this->docker.'.ps', $rows);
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
}
