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
 * Columns newer than the suite's database, a v2.3.0 dump, which a unit test adds where they are missing and drops again.
 */
trait LaterColumns
{
	/** @var string[][] the columns this test added, by table */
	private $addedLaterColumns = array();

	/**
	 * Adds whichever of these columns the table lacks; call {@see LaterColumns::dropLaterColumns()} from _after().
	 *
	 * @param string $table without the table prefix
	 * @param string[] $types the column types as core_sql.php declares them, by column name
	 * @return void
	 */
	protected function haveLaterColumns($table, array $types)
	{
		$db = \e107::getDb();

		foreach($types as $column => $type)
		{
			if($db->field($table, $column))
			{
				continue;
			}

			self::assertNotFalse($db->gen('ALTER TABLE `#'.$table.'` ADD `'.$column.'` '.$type), 'Could not add '.$table.'.'.$column);
			$this->addedLaterColumns[$table][] = $column;
		}
	}

	/**
	 * @return void
	 */
	protected function dropLaterColumns()
	{
		foreach($this->addedLaterColumns as $table => $columns)
		{
			foreach($columns as $column)
			{
				\e107::getDb()->gen('ALTER TABLE `#'.$table.'` DROP `'.$column.'`');
			}
		}

		$this->addedLaterColumns = array();
	}
}
