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
 * The statements a booted child's default connection ran from one file, accepted or refused, for a page whose only trace of a failed write is the refusal itself; keep this in PHP 5.6 syntax.
 *
 * The debug log credits a statement to the file that called QueryBuilder::execute() for it; one run through fetchAll(), fetchEach() or count() is credited to QueryBuilder.php, and one a legacy method such as select(), gen() or delete() ran to whatever called the function holding that call.
 */
trait RefusedStatements
{
	/**
	 * PHP for a booted child's seed that records the default connection's statements and, on shutdown, writes each one's outcome, issuing file and text.
	 *
	 * @return string
	 */
	protected function recordStatements()
	{
		return "e107::getDebug()->active(true); e107::getDb()->debugMode(true); "
			."register_shutdown_function(function() { foreach(e107::getDebug()->getSQLDetails() as \$statement) { "
			."fwrite(STDERR, '@@'.(empty(\$statement['ok']) ? 'refused' : 'accepted').'|'.\$statement['caller'].'|'.\$statement['query'].'@@'); } }); ";
	}

	/**
	 * @param string $output what a child seeded with {@see RefusedStatements::recordStatements()} wrote
	 * @param string $file path under the app root of the file the debug log credits, e.g. 'e107_admin/comment.php'
	 * @return array[] one array('accepted'|'refused', the statement or, for a refused one, the server's answer) per statement credited to $file
	 */
	private function statementsFrom($output, $file)
	{
		preg_match_all('/@@(accepted|refused)\|(.*?)\|(.*?)@@/s', $output, $recorded, PREG_SET_ORDER);

		$issued = array();

		foreach($recorded as $statement)
		{
			if(strpos($statement[2], '/'.$file.'(') !== false)
			{
				$issued[] = array($statement[1], $statement[3]);
			}
		}

		return $issued;
	}

	/**
	 * Fails if the server refused any statement the debug log credits to $file, or if it credits $file with no statement naming $column, which would leave the first check proving nothing.
	 *
	 * @param string $output what a child seeded with {@see RefusedStatements::recordStatements()} wrote
	 * @param string $file path under the app root of the file the debug log credits
	 * @param string $column
	 * @return void
	 */
	protected function assertNoStatementRefused($output, $file, $column)
	{
		$issued = $this->statementsFrom($output, $file);

		self::assertSame(array(), array_values(array_filter($issued, function($statement)
		{
			return $statement[0] === 'refused';
		})));

		self::assertNotEmpty(array_filter($issued, function($statement) use ($column)
		{
			return strpos($statement[1], $column) !== false;
		}), 'The debug log recorded no statement from '.$file.' naming '.$column.":\n".$output);
	}
}
