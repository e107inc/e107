<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\Database\Schema\Plan\Change;

use e107\Database\Schema\Introspect\ColumnSchema;
use e107\Database\Schema\SchemaBuilder;
use e107\Database\Schema\Table;
use RuntimeException;

/**
 * Bring a live column back to its declared definition in full, splicing the
 * definition line the server wrote for it ({@see ColumnSchema::getDdl()}).
 *
 * Renders no placement, so the column stays where it is.
 */
final class ModifyColumn extends AbstractChange
{
	/** @var ColumnSchema the declared column, whole */
	private $column;

	/** @var bool */
	private $mayLoseData;

	/**
	 * @param string $sqlFile
	 * @param string $table Unprefixed logical table name.
	 * @param ColumnSchema $column The declared column; it must carry the server's own definition line.
	 */
	public function __construct($sqlFile, $table, ColumnSchema $column, $mayLoseData = false)
	{
		parent::__construct($sqlFile, $table);

		$this->column = $column;
		$this->mayLoseData = (bool) $mayLoseData;
	}

	/**
	 * @return bool
	 */
	public function mayLoseData()
	{
		return $this->mayLoseData;
	}

	/**
	 * @return ColumnSchema
	 */
	public function getColumn()
	{
		return $this->column;
	}

	/**
	 * The same column with its type, length, sign and character set alone: NULL allowed and no default, so that the server has only the stored values to object to. A `timestamp` says NULL in words, because older servers otherwise take it for NOT NULL and fill empty ones with the current time.
	 *
	 * @return ModifyColumn
	 */
	public function typeOnly()
	{
		$column = $this->column;
		$definition = '`'.str_replace('`', '``', $column->getName()).'` '.$column->getColumnType();

		if($column->getCharset() !== null)
		{
			$definition .= ' CHARACTER SET '.$column->getCharset();
		}

		if($column->getCollation() !== null)
		{
			$definition .= ' COLLATE '.$column->getCollation();
		}

		if(stripos($column->getColumnType(), 'timestamp') === 0)
		{
			$definition .= ' NULL';
		}

		if(strpos($column->getExtra(), 'auto_increment') !== false)
		{
			$definition .= ' AUTO_INCREMENT';
		}

		return new self($this->getSqlFile(), $this->getTable(), $column->withDdl($definition), true);
	}

	/**
	 * The types that the stored values have to go through between an ENUM or SET and a number: a server may otherwise take the place in the list for the value, so that `'1'` of `enum('0','1')` becomes 2. A FLOAT as text has no more than six digits.
	 *
	 * @param ColumnSchema $before the column with the definition that the table has now
	 * @return ModifyColumn[] to be run in this order before the column itself
	 */
	public function stepsFrom(ColumnSchema $before)
	{
		$from = $this->typeIn($before);
		$steps = array();

		if($this->isList() === in_array($from, array('enum', 'set'), true) || preg_match('/char|text/', $from.$this->typeIn($this->column)))
		{
			return $steps;
		}

		foreach(($from === 'float') ? array('double', 'varchar(64)') : array('varchar(64)') as $type)
		{
			$steps[] = new self($this->getSqlFile(), $this->getTable(), $this->column->withDdl('`'.str_replace('`', '``', $this->column->getName()).'` '.$type), true);
		}

		return $steps;
	}

	/**
	 * @return bool true for an ENUM or SET
	 */
	public function isList()
	{
		return in_array($this->typeIn($this->column), array('enum', 'set'), true);
	}

	/**
	 * @param ColumnSchema $column
	 * @return string the type its definition line names, without a length
	 */
	private function typeIn(ColumnSchema $column)
	{
		return preg_match('/^\s*`(?:[^`]|``)+`\s+(\w+)/', (string) $column->getDdl(), $found) ? strtolower($found[1]) : '';
	}

	/**
	 * @return string
	 */
	public function describe()
	{
		return 'Modify column `'.$this->column->getName().'`';
	}

	/**
	 * @param SchemaBuilder $schema
	 * @return string
	 * @throws RuntimeException when the column carries no captured definition.
	 */
	public function toSql(SchemaBuilder $schema)
	{
		return $this->onTable($schema)->getSQL();
	}

	/**
	 * @param SchemaBuilder $schema
	 * @return bool false when the server refused
	 * @throws RuntimeException when the column carries no captured definition.
	 */
	public function run(SchemaBuilder $schema)
	{
		return $this->onTable($schema)->execute() !== false;
	}

	/**
	 * @param SchemaBuilder $schema
	 * @return Table
	 * @throws RuntimeException when the column carries no captured definition.
	 */
	private function onTable(SchemaBuilder $schema)
	{
		$definition = $this->captured($this->column->getDdl(), 'column `'.$this->column->getName().'`');

		return $schema->tablePhysical($this->getTable())->modifyColumnRaw($definition);
	}
}
