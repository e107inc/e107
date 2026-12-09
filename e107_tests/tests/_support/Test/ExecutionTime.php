<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

/**
 * PHP's execution time limit around a test's own work, for tests that hold code to what it leaves of the limit.
 */
trait ExecutionTime
{
	/**
	 * Runs $run under a limit of $seconds, then puts back the limit the test found, whatever $run does.
	 *
	 * @param int      $seconds 0 for none
	 * @param callable $run
	 * @return string the limit in force when $run returned, as ini_get() reads it
	 */
	protected static function executionLimitAfter($seconds, callable $run)
	{
		$found = (int) ini_get('max_execution_time');
		set_time_limit($seconds);

		try
		{
			$run();

			return ini_get('max_execution_time');
		}
		finally
		{
			set_time_limit($found);
		}
	}
}
