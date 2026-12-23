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
 * Tables of a source site in the test database, and an import that reads them.
 */
trait import_source_tables
{
	/** @var string[] */
	private $sourceTables = array();

	/**
	 * Create a table of the source from its column names and the rows below them.
	 *
	 * @param string $name
	 * @param string $columns separated by spaces
	 * @param array[] $rows
	 */
	private function haveSource($name, $columns, array $rows = array())
	{
		$columns = explode(' ', $columns);
		$table = MPREFIX.'sourceprobe_'.$name;
		$this->sourceTables[] = 'sourceprobe_'.$name;

		e107::getDb()->gen("CREATE TABLE `{$table}` (`".implode("` VARCHAR(100) NOT NULL DEFAULT '', `", $columns)."` VARCHAR(100) NOT NULL DEFAULT '')");

		foreach($rows as $row)
		{
			e107::getDb()->gen("INSERT INTO `{$table}` (`".implode('`, `', array_slice($columns, 0, count($row)))."`) VALUES ('".implode("', '", $row)."')");
		}
	}

	/**
	 * @param base_import_class $provider
	 * @param string $task
	 * @param object $exporter
	 * @return array[] the rows the import would save
	 */
	private function import($provider, $task, $exporter)
	{
		$provider->ourDB = e107::getDb('sourceprobe');
		$provider->DBPrefix = MPREFIX.'sourceprobe_';

		self::assertTrue($provider->setupQuery($task), $task);

		$rows = array();

		while($row = $provider->getNext($exporter->getDefaults()))
		{
			$rows[] = $row;
		}

		$provider->endQuery();

		return $rows;
	}

	private function dropSource()
	{
		foreach($this->sourceTables as $table)
		{
			e107::getDb()->dropTable($table);
		}
	}
}
