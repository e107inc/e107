<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A table that was just made from a definition doesn't differ from it, however briefly the definition is written.
 */
class tableMadeFromItsDefinitionTest extends \Codeception\Test\Unit
{
	const TABLE = 'aa_as_defined';

	protected function _before()
	{
		require_once(e_HANDLER.'db_verify_class.php');
	}

	protected function _after()
	{
		e107::getDb()->gen('DROP TABLE IF EXISTS `#'.self::TABLE.'`');
	}

	/**
	 * @dataProvider definitions
	 * @param string $column
	 */
	public function testItDoesntDiffer($column)
	{
		$this->createTable($column);

		self::assertSame(array(), $this->differences($column));
	}

	/**
	 * @return array
	 */
	public function definitions()
	{
		$columns = array('datetime NULL', 'datetime', 'date', 'int(10) unsigned', 'int(10) NULL', 'tinyint(1) NULL', 'decimal(10,2)', 'varchar(50)', 'varchar(50) NULL', "enum('a','b')", 'blob NULL', 'blob', 'text', 'text NULL', 'mediumtext NOT NULL', "varchar(50) DEFAULT 'x'", "varchar(50) NULL DEFAULT ''", 'int(10) DEFAULT NULL', "int(10) NOT NULL DEFAULT '0'", "int(10) NOT NULL DEFAULT '-1'", 'int(10) NOT NULL DEFAULT -1', "int(10) unsigned zerofill NOT NULL DEFAULT '0'", "decimal(10,2) NOT NULL DEFAULT '0'", 'decimal(10,2) NOT NULL DEFAULT 0.5', "decimal(5,2) NOT NULL DEFAULT '-1.50'", "float NOT NULL DEFAULT '0'", 'tinyint(1) NOT NULL DEFAULT false', 'tinyint(1) NOT NULL DEFAULT true');

		return array_combine($columns, array_map(function($column) { return array($column); }, $columns));
	}

	public function testACounterDoesntHaveToSayNotNull()
	{
		$this->createTable('int(10)', 'int(10) unsigned AUTO_INCREMENT');

		self::assertSame(array(), $this->differences('int(10)', 'int(10) unsigned AUTO_INCREMENT'));
	}

	/**
	 * @dataProvider changes
	 * @param string $made
	 * @param string $defined
	 */
	public function testAChangeIsStillNoticed($made, $defined)
	{
		$this->createTable($made);

		self::assertSame(array('aa_value'), $this->differences($defined));
	}

	/**
	 * @return array
	 */
	public function changes()
	{
		return array(
			'NULL is refused now'       => array('varchar(50)', "varchar(50) NOT NULL DEFAULT ''"),
			'NULL is allowed now'       => array("varchar(50) NOT NULL DEFAULT ''", 'varchar(50)'),
			'the default is NULL now'   => array("int(10) DEFAULT '5'", 'int(10)'),
			'the default is a value now' => array('int(10)', "int(10) DEFAULT '5'"),
			'text, NULL is refused now' => array('text', 'text NOT NULL'),
			'another number'            => array("decimal(10,2) NOT NULL DEFAULT '1.05'", "decimal(10,2) NOT NULL DEFAULT '1.5'"),
			'another sign'              => array("int(10) NOT NULL DEFAULT '-1'", "int(10) NOT NULL DEFAULT '1'"),
			'ten times the number'      => array("int(10) NOT NULL DEFAULT '10'", "int(10) NOT NULL DEFAULT '1'"),
			'a comment with a comma'    => array("varchar(50) NOT NULL DEFAULT '' COMMENT 'a, b'", 'varchar(50) DEFAULT NULL'),
		);
	}

	/**
	 * @param string $column
	 * @param string $id
	 */
	private function createTable($column, $id = 'int(10) unsigned NOT NULL AUTO_INCREMENT')
	{
		self::assertNotFalse(e107::getDb()->gen(str_replace(self::TABLE, '`#'.self::TABLE.'`', $this->definition($column, $id))));
	}

	/**
	 * @param string $column
	 * @param string $id
	 * @return string[] the names of the columns that count as changed
	 */
	private function differences($column, $id = 'int(10) unsigned NOT NULL AUTO_INCREMENT')
	{
		$check = new db_verify;
		$check->errors = $check->results = array();
		$check->sqlFileTables = array('aa' => $check->getSqlFileTables($this->definition($column, $id)));
		$check->compare('aa');
		$different = array();
		self::assertArrayHasKey('aa_value', $check->results[self::TABLE], 'the column is read');

		foreach($check->results[self::TABLE] as $name => $result)
		{
			if(is_array($result) && $result['_status'] !== 'ok')
			{
				$different[] = $name;
			}
		}

		return $different;
	}

	/**
	 * @param string $column
	 * @param string $id
	 * @return string
	 */
	private function definition($column, $id)
	{
		return 'CREATE TABLE '.self::TABLE." (\n`aa_id` ".$id.",\n`aa_value` ".$column.",\nPRIMARY KEY (`aa_id`)\n) ENGINE=InnoDB;\n";
	}
}
