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
		$columns = array('datetime NULL', 'datetime', 'date', 'int(10) unsigned', 'int(10) NULL', 'tinyint(1) NULL', 'decimal(10,2)', 'varchar(50)', 'varchar(50) NULL', 'char(3)', 'char(1) NULL', "char(3) NOT NULL DEFAULT ''", "enum('a','b')", 'blob NULL', 'blob', 'text', 'text NULL', 'mediumtext NOT NULL', "varchar(50) DEFAULT 'x'", "varchar(50) NULL DEFAULT ''", 'int(10) DEFAULT NULL', "int(10) NOT NULL DEFAULT '0'", "int(10) NOT NULL DEFAULT '-1'", 'int(10) NOT NULL DEFAULT -1', "int(10) unsigned zerofill NOT NULL DEFAULT '0'", "decimal(10,2) NOT NULL DEFAULT '0'", 'decimal(10,2) NOT NULL DEFAULT 0.5', "decimal(5,2) NOT NULL DEFAULT '-1.50'", "float NOT NULL DEFAULT '0'", 'tinyint(1) NOT NULL DEFAULT false', 'tinyint(1) NOT NULL DEFAULT true');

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
			'another colour'            => array("char(7) NOT NULL DEFAULT '#ffffff'", "char(7) NOT NULL DEFAULT '#000000'"),
			'a char is longer now'      => array("char(3) NOT NULL DEFAULT ''", "char(5) NOT NULL DEFAULT ''"),
		);
	}

	/**
	 * @dataProvider types
	 * @param string $type
	 */
	public function testAMissingColumnIsAdded($type)
	{
		$this->createTable('int(10) NULL', 'int(10) unsigned NOT NULL AUTO_INCREMENT', '`aa_code` '.$type.' NOT NULL');
		$expected = $this->typeOf('aa_code');
		self::assertNotSame('', $expected);
		$this->_after();

		$this->createTable('int(10) NULL');
		$definition = 'int(10) NULL,'."\n".'`aa_code` '.$type.' NOT NULL';
		$this->repair($definition);

		self::assertSame($expected, $this->typeOf('aa_code'));
		self::assertSame(array(), $this->differences($definition));
	}

	/**
	 * @return array
	 */
	public function types()
	{
		$types = array('char(3)', 'char (3)', 'char', 'character(3)', 'nchar(3)', 'varchar(9)', 'bool', 'boolean', 'tinyint(1)', 'int', 'integer', 'bigint(20) unsigned', 'double', 'double unsigned', 'double(8,2)', 'double precision', 'double precision unsigned', "decimal(10,\n2)", "enum('a',\n\t'b',\n\t'c')", 'real', 'float', 'float(5,2)', 'decimal', 'decimal(5)', 'decimal(5, 2)', 'dec(5,2)', 'fixed(5,2)', 'numeric(5,2)', 'bit', 'bit(8)', 'binary', 'binary(3)', 'varbinary(9)', 'year', 'date', 'time', 'datetime', "enum('a','b')", "enum('Left', 'it''s (right), or not')", "set('a' , 'b')", 'tinytext', 'mediumtext', 'blob', 'longblob', 'char  (3)', 'character varying(9)', 'char varying(9)', 'nvarchar(9)', 'decimal  (10,2)', 'decimal /* money */ (10,2)', 'binary  (16)', 'set("a","b")', "enum  ('a','b')", "enum('it\\'s','b')", "enum('a ','b')", "enum('a\\\\b','c')");

		return array_combine($types, array_map(function($type) { return array($type); }, $types));
	}

	/**
	 * @dataProvider typeChanges
	 * @param string $made
	 * @param string $defined
	 */
	public function testAChangedTypeIsRepaired($made, $defined)
	{
		$this->createTable($defined);
		$expected = $this->typeOf('aa_value');
		$this->_after();

		$this->createTable($made);
		self::assertSame(array('aa_value'), $this->differences($defined));
		$this->repair($defined);

		self::assertSame($expected, $this->typeOf('aa_value'));
		self::assertSame(array(), $this->differences($defined));
	}

	/**
	 * @return array
	 */
	public function typeChanges()
	{
		return array(
			'a value more in an enum'  => array("enum('a','b') NOT NULL DEFAULT 'a'", "enum('a','b','c') NOT NULL DEFAULT 'a'"),
			'another order in an enum' => array("enum('a','b') NOT NULL DEFAULT 'a'", "enum('b','a') NOT NULL DEFAULT 'a'"),
			'a value more in a set'    => array("set('a') NOT NULL", "set('a','b') NOT NULL"),
			'more digits'              => array('decimal(5,2) NOT NULL', 'dec(8,2) NOT NULL'),
			'float to double'          => array('float NOT NULL', 'double NOT NULL'),
			'int to float'             => array('int(10) NOT NULL', 'float NOT NULL'),
			'varchar to char'          => array('varchar(3) NOT NULL', 'char(3) NOT NULL'),
			'int to boolean'           => array('int(10) NOT NULL', 'boolean NOT NULL'),
			'a value more, in double quotes' => array("enum('a','b') NOT NULL", 'enum("a","b","c") NOT NULL'),
		);
	}

	/**
	 * @dataProvider waysToWriteAColumn
	 * @param string $written
	 */
	public function testAColumnIsRepairedAsItIsWritten($written)
	{
		$this->createTable($written);
		$expected = $this->definitionOf('aa_value');
		self::assertSame(array(), $this->differences($written));
		$this->_after();

		$this->createTable('int(3) NULL');
		$this->repair($written);

		self::assertSame($expected, $this->definitionOf('aa_value'));
	}

	/**
	 * @return array
	 */
	public function waysToWriteAColumn()
	{
		$columns = array("char(7) NOT NULL DEFAULT '#FFFFFF'", "varchar(50) NOT NULL DEFAULT 'A/B, {C} @D'", "varchar(50) NOT NULL DEFAULT 'IT''S'", "varchar(50) NOT NULL DEFAULT 'IT\\'S'", 'varchar(50) NOT NULL DEFAULT "IT\'S"', "varchar(50) DEFAULT '' NOT NULL", "int(10) DEFAULT '0'  NOT NULL", "int(10) NOT NULL DEFAULT '0' UNIQUE", 'int(10) NOT NULL UNIQUE KEY', "varchar(50) NOT NULL DEFAULT 'NOT NULL'", "varchar(50) NOT NULL DEFAULT 'C:\\\\'", "varchar(50) NOT NULL DEFAULT 'A\\%B'", "varchar(50) NOT NULL DEFAULT '-- A#B'", "varchar(50) NOT NULL DEFAULT ''   ", "varchar(50) NOT NULL DEFAULT '', -- the name", 'varchar(50) NOT NULL, # the name', "enum('A','B') NOT NULL DEFAULT 'A'");

		return array_combine($columns, array_map(function($column) { return array($column); }, $columns));
	}

	/**
	 * @dataProvider lines
	 * @param string $line
	 */
	public function testALineIsReadHoweverItIsSpaced($line)
	{
		$check = new db_verify;
		$file = $check->getSqlFileTables('CREATE TABLE '.self::TABLE." (\n".$line."\n) ENGINE=InnoDB;");

		self::assertSame(array('aa_value' => array('type' => 'INT', 'value' => '10', 'attributes' => 'UNSIGNED', 'null' => 'NOT NULL', 'default' => "DEFAULT '0'")), $check->getFields($file['data'][0]));
	}

	/**
	 * @return array
	 */
	public function lines()
	{
		return array(
			'one space'         => array("`aa_value` int(10) unsigned NOT NULL DEFAULT '0',"),
			'tabs'              => array("\t`aa_value`\tint(10)\tunsigned\tNOT NULL\tDEFAULT\t'0',"),
			'tabs, no quotes'   => array("\t\taa_value\tint(10)\t\tunsigned not null default '0'\t,"),
			'many spaces'       => array('aa_value'.str_repeat(' ', 300).'int'.str_repeat(' ', 300).'(10)'.str_repeat(' ', 300).'unsigned'.str_repeat(' ', 300)."NOT NULL  DEFAULT  '0'".str_repeat(' ', 300)),
			'no space'          => array("`aa_value`int(10)unsigned NOT NULL DEFAULT '0'"),
			'a comment inside'  => array("aa_value int /* how many */ (10) unsigned NOT NULL DEFAULT '0'"),
			'comments behind'   => array("aa_value int(10) unsigned NOT NULL DEFAULT '0' # the user's number\n-- and nothing else"),
			'a comment, comma'  => array("aa_value int(10) unsigned NOT NULL DEFAULT '0', -- how many, or none"),
			'three lines'       => array("aa_value int(10) unsigned\n\tNOT NULL\n\tDEFAULT '0',"),
			'a break inside'    => array("aa_value int\n(10)   \n unsigned NOT NULL -- how many\n DEFAULT '0'"),
			'the comma in front' => array("aa_value int(10) unsigned NOT NULL DEFAULT '0'\n\t, KEY aa_key (aa_value)"),
			'double quotes'     => array('aa_value INTEGER(10) UNSIGNED NOT NULL DEFAULT "0"'),
		);
	}

	/**
	 * @dataProvider counters
	 * @param string $written
	 */
	public function testACounterIsReadInAnyOrder($written)
	{
		$check = new db_verify;
		$fields = $check->getFields('`aa_id` '.$written.",\n");

		self::assertSame(array('INT', 'NOT NULL', 'AUTO_INCREMENT'), array($fields['aa_id']['type'], $fields['aa_id']['null'], $fields['aa_id']['default']));
	}

	/**
	 * @return array
	 */
	public function counters()
	{
		return array(
			array('int(10) unsigned NOT NULL AUTO_INCREMENT'),
			array('int(10) unsigned NOT NULL auto_increment PRIMARY KEY'),
			array('int NOT NULL PRIMARY KEY AUTO_INCREMENT'),
			array('integer unsigned AUTO_INCREMENT NOT NULL'),
			array('int(10) unsigned NOT NULL auto_increment KEY'),
			array('int(10)  unsigned NOT NULL AUTO_INCREMENT COMMENT "The id"'),
		);
	}

	public function testAColumnIsAddedBehindOneWithAReservedName()
	{
		$columns = "int(10) NULL,\n`from` char(3) NOT NULL DEFAULT ''";
		$this->createTable($columns);
		$this->repair($columns.",\n`aa_code` int(10) NULL");

		self::assertSame('int', substr($this->typeOf('aa_code'), 0, 3));
	}

	/**
	 * @dataProvider names
	 * @param string $name
	 */
	public function testANameIsReadWhole($name)
	{
		$check = new db_verify;

		foreach(array($name, '`'.$name.'`') as $written)
		{
			foreach(array('text', 'varchar(9)', 'boolean') as $type)
			{
				self::assertSame(array($name), array_keys($check->getFields($written.' '.$type." NOT NULL,\n")));
			}
		}
	}

	/**
	 * @return array
	 */
	public function names()
	{
		return array_map(function($name) { return array($name); }, array('gen_chardata', 'charset', 'aa_char', 'my_date', 'int_boolean', 'e107_name', 'option_10', 'fieldName', 'Name', 'Index_name', 'keyword'));
	}

	/**
	 * @dataProvider indexes
	 * @param string $index
	 */
	public function testAnIndexIsNoColumn($index)
	{
		$check = new db_verify;

		self::assertSame(array('aa_id'), array_keys($check->getFields("aa_id int(10) NOT NULL,\n".$index."\n")));
	}

	/**
	 * @return array
	 */
	public function indexes()
	{
		return array_map(function($index) { return array($index); }, array('KEY chart_id (chart_id)', 'KEY date (date)', 'INDEX date_id (date_id)', 'UNIQUE KEY text (text)', 'UNIQUE date_id (date_id)', 'KEY `date` (`date`)', 'PRIMARY KEY (date)', 'FULLTEXT text (text)', 'key date (date)', 'unique key year (year)'));
	}

	/**
	 * @param string $name
	 * @return array what the server says of a column, without its index
	 */
	private function definitionOf($name)
	{
		$sql = e107::getDb();
		self::assertNotEmpty($sql->gen('SHOW COLUMNS FROM `#'.self::TABLE."` LIKE '".$name."'"), 'the table has the column');
		$column = $sql->fetch();

		return array($column['Type'], $column['Null'], $column['Default']);
	}

	/**
	 * @param string $name
	 * @return string
	 */
	private function typeOf($name)
	{
		$column = $this->definitionOf($name);

		return $column[0];
	}

	/**
	 * @param string $column
	 */
	private function repair($column)
	{
		$check = $this->check($column);
		$check->compileResults();
		$check->runFix();
	}

	/**
	 * @param string $column
	 * @param string $id
	 * @param string $more a second column, with its name
	 */
	private function createTable($column, $id = 'int(10) unsigned NOT NULL AUTO_INCREMENT', $more = '')
	{
		$column .= ($more === '') ? '' : ",\n".$more;
		self::assertNotFalse(e107::getDb()->gen(str_replace(self::TABLE, '`#'.self::TABLE.'`', $this->definition($column, $id))));
	}

	/**
	 * @param string $column
	 * @param string $id
	 * @return string[] the names of the columns that count as changed
	 */
	private function differences($column, $id = 'int(10) unsigned NOT NULL AUTO_INCREMENT')
	{
		$check = $this->check($column, $id);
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
	 * @return db_verify the comparison of the table with this definition
	 */
	private function check($column, $id = 'int(10) unsigned NOT NULL AUTO_INCREMENT')
	{
		$check = new db_verify;
		$check->errors = $check->results = $check->indices = $check->fixList = array();
		$check->sqlFileTables = array('aa' => $check->getSqlFileTables($this->definition($column, $id)));
		$check->compare('aa');

		return $check;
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
