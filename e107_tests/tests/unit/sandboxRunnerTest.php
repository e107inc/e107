<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputOption;

/**
 * Which arguments {@see \Sandbox\Runner::run()} lets through to codecept, and which it reads as tests, judged before the run mounts or starts anything.
 */
class sandboxRunnerTest extends \Codeception\Test\Unit
{
	protected function _before()
	{
		require_once codecept_root_dir().'lib/sandbox/autoload.php';
	}

	public function testAnOptionCodeceptRunDoesNotTakeIsRefusedBeforeTheRunStarts()
	{
		$this->expectException('Symfony\Component\Console\Exception\RuntimeException');
		$this->expectExceptionMessage('The "--php" option does not exist.');

		$this->runner()->run(1, array('--php', '5.6', 'unit', 'tests/unit/aTest.php'));
	}

	public function testOptionsCodeceptRunTakesStartTheRun()
	{
		$this->expectException('LogicException');
		$this->expectExceptionMessage('the run started');

		$this->runner()->run(1, array('--steps', '-g', 'failed', '--', 'tests/unit/aTest.php'));
	}

	public function testCodeceptRunAndItsApplicationOptionsAreTakenAndTheirValuesAreNotTests()
	{
		$args = array('-c', 'codeception.yml', '-vvv', '--steps', '-g', 'failed', '--seed', '7', 'tests/unit/aTest.php');

		self::assertSame(array('tests/unit/aTest.php'), \Sandbox\Runner::testsIn(\Sandbox\Runner::codeceptOptions(), $args));
	}

	/** @return \Sandbox\Runner one whose first shell command, the first thing a run that starts does, throws */
	private function runner()
	{
		$shell = $this->createMock('Sandbox\Shell');
		$shell->method('run')->willThrowException(new \LogicException('the run started'));
		$scratch = sys_get_temp_dir().'/sandboxRunnerTest-'.uniqid();

		return new \Sandbox\Runner(
			$shell,
			$this->createMock('Sandbox\Databases'),
			new \Sandbox\Suite('unit', $scratch, array('path' => "$scratch/tests/unit/")),
			new \Sandbox\Timings("$scratch/timings.json"),
			array('codecept' => 'codecept', 'loops' => 'loops', 'dump' => "$scratch/dump.sql", 'base_path' => '', 'output' => "$scratch/output"),
			new InputDefinition(array(
				new InputOption('steps'),
				new InputOption('group', 'g', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY),
			))
		);
	}
}
