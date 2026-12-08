<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\System;

/**
 * Lengthens PHP's execution time limit, which holds for the whole request, and never shortens it.
 */
final class ExecutionLimit
{
	/**
	 * Restarts the limit at the longer of $seconds and the limit in force; creates none where none is in force, and does nothing where the host disabled set_time_limit().
	 *
	 * @param int $seconds
	 * @return void
	 */
	public static function extend($seconds)
	{
		$limit = (int) ini_get('max_execution_time');

		if($limit > 0)
		{
			self::restartAt(max($limit, (int) $seconds));
		}
	}

	/**
	 * Lifts the limit for the rest of the request; does nothing where the host disabled set_time_limit().
	 *
	 * @return void
	 */
	public static function remove()
	{
		self::restartAt(0);
	}

	/**
	 * @param int $seconds 0 for none
	 * @return void
	 */
	private static function restartAt($seconds)
	{
		if(function_exists('set_time_limit'))
		{
			@set_time_limit($seconds);
		}
	}
}
