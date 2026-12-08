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
 * The statements a booted child's default connection ran, accepted or refused, for a page whose only trace of a failed write is the refusal itself; keep this in PHP 5.6 syntax.
 */
trait RefusedStatements
{
	/**
	 * PHP for a booted child's seed that records the default connection's statements and, on shutdown, writes each one's outcome and text.
	 *
	 * @return string
	 */
	protected function recordStatements()
	{
		return "e107::getDebug()->active(true); e107::getDb()->debugMode(true); "
			."register_shutdown_function(function() { foreach(e107::getDebug()->getSQLDetails() as \$statement) { "
			."fwrite(STDERR, '@@'.(empty(\$statement['ok']) ? 'refused' : 'accepted').'|'.\$statement['query'].'@@'); } }); ";
	}

	/**
	 * Fails if a refusal's message names $column, as error 1690's does, or if no accepted statement names it.
	 *
	 * @param string $output what a child seeded with {@see RefusedStatements::recordStatements()} wrote
	 * @param string $column
	 * @return void
	 */
	protected function assertNoRefusalNaming($output, $column)
	{
		preg_match_all('/@@(accepted|refused)\|(.*?)@@/s', $output, $recorded, PREG_SET_ORDER);

		$refused = array();
		$touched = false;

		foreach($recorded as $statement)
		{
			if(strpos($statement[2], $column) === false)
			{
				continue;
			}

			if($statement[1] === 'refused')
			{
				$refused[] = $statement[2];
			}
			else
			{
				$touched = true;
			}
		}

		self::assertSame(array(), $refused);
		self::assertTrue($touched, 'The debug log recorded no accepted statement naming '.$column.":\n".$output);
	}

	/**
	 * Asserts that no row of $table has $key in $values, as after a page deleted them; $output goes in the message so a failure shows what the page printed.
	 *
	 * @param string $table without the prefix
	 * @param string $key
	 * @param int[] $values
	 * @param string $output
	 * @return void
	 */
	protected static function assertNoRowLeft($table, $key, array $values, $output)
	{
		self::assertSame(0, \e107::getDb()->count($table, '(*)', $key.' IN ('.implode(',', array_map('intval', $values)).')'), 'a row of '.$table." was left:\n".$output);
	}
}
