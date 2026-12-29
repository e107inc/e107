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
 * What `e107-tests run` exits with, by what each suite it ran did: 0 passed, 1 failed, 5 had no test to run.
 */
class harnessRunStatusTest extends \Codeception\Test\Unit
{
	use \Test\ScratchFiles;
	use \Test\HarnessCopies;

	protected function _before()
	{
		$this->makeHarnessCopy();
		$this->listEnvs(array('e107-0000000b-php8-5-mariadb-10-11' => $this->ours));
	}

	protected function _after()
	{
		$this->removeScratch();
	}

	/**
	 * @dataProvider runs
	 * @param string $suites what run is given
	 * @param int $unit what the unit suite's run exits with
	 * @param int $others what every other suite's does
	 * @param int $expected
	 */
	public function testARunFailsForWantOfTestsOnlyWhenNoSuiteHadAny($suites, $unit, $others, $expected)
	{
		$this->writeScratchFile($this->docker.'.run', 'case " $* " in *" lib/sandbox/run.php unit "*) exit '.$unit.' ;; *) exit '.$others.' ;; esac');

		list($output, $status) = $this->harnessWith('run '.$suites);

		self::assertSame($expected, $status, $output);
	}

	public function runs()
	{
		return array(
			'the one suite had none'               => array('unit -g x', 5, 0, 5),
			'the one suite passed'                 => array('unit -g x', 0, 5, 0),
			'one of several had tests and passed'  => array('all -g x', 0, 5, 0),
			'one of several had tests and failed'  => array('all -g x', 1, 5, 1),
			'none of several had any'              => array('all -g x', 5, 5, 5),
		);
	}
}
