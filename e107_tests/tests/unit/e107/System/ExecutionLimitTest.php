<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\System;

/**
 * Asking for time leaves the request a limit at least as long as the one it had, and none where it had none.
 */
class ExecutionLimitTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\ExecutionTime;

	/**
	 * @return array[] the limit in force, the seconds asked for, and the limit in force after
	 */
	public function limitsAroundARequestForTime()
	{
		return array(
			'none in force'    => array(0, 60, 0),
			'a shorter one'    => array(10, 60, 60),
			'a longer one'     => array(600, 60, 600),
			'one just as long' => array(60, 60, 60),
		);
	}

	/**
	 * @dataProvider limitsAroundARequestForTime
	 * @param int $before
	 * @param int $seconds
	 * @param int $after
	 */
	public function testAskingForTimeOnlyEverLengthensTheLimitInForce($before, $seconds, $after)
	{
		self::assertSame((string) $after, self::executionLimitAfter($before, function () use ($seconds)
		{
			ExecutionLimit::extend($seconds);
		}));
	}

	public function testAskingForTimeWhereTheHostDisabledTheLimitChangesNothing()
	{
		$php = "require '".addslashes(e_HANDLER.'System/ExecutionLimit.php')."'; ";
		$php .= "ini_set('max_execution_time', '10'); ";
		$php .= "\\e107\\System\\ExecutionLimit::extend(60); ";
		$php .= "echo 'limit:'.ini_get('max_execution_time');";

		list($output, $status) = $this->runInCli($php, '-d disable_functions=set_time_limit -d display_errors=1');

		self::assertSame(0, $status, implode("\n", $output));
		self::assertSame(array('limit:10'), $output);
	}
}
