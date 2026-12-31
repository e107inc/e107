<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * An update of a plugin follows the table definitions in the files it was given, not a copy made before they arrived.
 */
class pluginTablesUpdateTest extends \Codeception\Test\Unit
{
	/** @var string */
	private $folder;

	/** @var string[] */
	private $possible = array('aa_one', 'aa_two', 'aa_Three');

	/** @var int */
	private static $cases = 0;

	protected function _before()
	{
		e107::getCache()->clearAll('db');
	}

	protected function _after()
	{
		e107::getPlugin()->install_plugin_xml($this->folder, 'uninstall');
		$this->getModule('\Helper\Unit')->deleteAppFile('e107_plugins/'.$this->folder.'/plugin.xml');
		$this->getModule('\Helper\Unit')->deleteAppFile('e107_plugins/'.$this->definitions());
		e107::getPlug()->clearCache();

		foreach($this->possible as $table)
		{
			e107::getDb()->gen('DROP TABLE IF EXISTS `'.MPREFIX.$table.'`');
		}
	}

	/**
	 * @dataProvider updates
	 * @param string $suffix of the plugin's folder
	 * @param string[] $before
	 * @param string[] $after
	 */
	public function testAnUpdateMakesTheTablesItsFilesAskFor($suffix, $before, $after)
	{
		$this->folder = 'aa_tables_'.(++self::$cases).$suffix;
		$this->upload('1.0', $before);
		e107::getPlugin()->install_plugin_xml($this->folder, 'install');
		$this->checkDefinitions();

		self::assertSame($before, $this->tables());

		$this->upload('2.0', $after);
		e107::getPlugin()->install_plugin_xml($this->folder, 'upgrade');

		self::assertSame('2.0', e107::getDb()->retrieve('plugin', 'plugin_version', "plugin_path='".$this->folder."'"));
		self::assertSame($after, $this->tables());
		self::assertEmpty(e107::getSingleton('db_verify', e_HANDLER.'db_verify_class.php')->errors(), 'the update left an error behind for the check that follows it');
	}

	/**
	 * @return array
	 */
	public function updates()
	{
		return array(
			'one more table'          => array('', array('aa_one'), array('aa_one', 'aa_two')),
			'the first table'         => array('', array(), array('aa_one')),
			'a capital in its name'    => array('', array('aa_one'), array('aa_one', 'aa_Three')),
			'a folder named as a menu' => array('_menu', array('aa_one'), array('aa_one', 'aa_two')),
		);
	}

	public function testTheNextCheckComparesWithTheNewDefinitions()
	{
		$this->folder = 'aa_tables_'.(++self::$cases);
		$this->upload('1.0', array('aa_one'));
		e107::getPlugin()->install_plugin_xml($this->folder, 'install');
		$this->checkDefinitions();

		$this->upload('2.0', array('aa_one'), "varchar(100) NOT NULL DEFAULT ''");
		e107::getPlugin()->install_plugin_xml($this->folder, 'upgrade');

		$check = $this->checkDefinitions();
		$check->compare($this->folder);

		self::assertStringContainsString('varchar(100)', $check->sqlFileTables[$this->folder]['data'][0]);
		self::assertEmpty($check->errors());
	}

	/**
	 * @dataProvider columns
	 * @param string $suffix of the plugin's folder
	 * @param string $before the column's definition
	 * @param string|null $stored
	 * @param string $after
	 * @param string $type of the column after the update
	 * @param string|null $kept
	 */
	public function testAnUpdateKeepsWhatAColumnHolds($suffix, $before, $stored, $after, $type, $kept)
	{
		$this->folder = 'aa_tables_'.(++self::$cases).$suffix;
		$table = 'aa_column_'.self::$cases;
		$this->possible = array($table, 'aa_two');
		$this->upload('1.0', array($table), $before);
		e107::getPlugin()->install_plugin_xml($this->folder, 'install');
		$this->checkDefinitions();
		e107::getDb()->insert($table, array('aa_id' => 1, 'aa_name' => '5'));
		e107::getDb()->insert($table, array('aa_id' => 2, 'aa_name' => $stored));
		$mode = e107::getDb()->getMode();

		$this->upload('2.0', array($table, 'aa_two'), $after);
		e107::getPlugin()->install_plugin_xml($this->folder, 'upgrade');

		self::assertSame($kept, e107::getDb()->retrieve($table, 'aa_name', 'aa_id = 2'));
		self::assertStringContainsString('`aa_name` '.$type, e107::getSingleton('db_verify', e_HANDLER.'db_verify_class.php')->getSqlData($table));
		self::assertSame(array($table, 'aa_two'), $this->tables());
		self::assertSame($mode, e107::getDb()->getMode());
	}

	public function testAFractionKeepsAllItsDigitsWhenAListIsRefused()
	{
		$table = $this->updateOneColumn('float NOT NULL', "enum('1','2') NOT NULL DEFAULT '1'", '16777215');

		self::assertSame(1, (int) e107::getDb()->count($table, '(*)', 'WHERE aa_name = 16777215'));
		self::assertStringContainsString('`aa_name` float NOT NULL', e107::getSingleton('db_verify')->getSqlData($table));
	}

	public function testAValueIsntEmptiedWhenItNoLongerFitsTheOldList()
	{
		$table = $this->updateOneColumn("enum('05','07') NOT NULL", "int(10) NOT NULL DEFAULT ''", '07');

		self::assertSame('7', e107::getDb()->retrieve($table, 'aa_name', 'aa_id = 1'));
		self::assertStringContainsString('The column `aa_name` of the table `'.MPREFIX.$table."` didn't get its old definition back", e107::getMessage()->render());
	}

	public function testAListKeepsItsValueWhenTheNewDefaultIsRefused()
	{
		$table = $this->updateOneColumn("enum('10','20') NOT NULL", "int(10) NOT NULL DEFAULT ''", '20');

		self::assertSame('20', e107::getDb()->retrieve($table, 'aa_name', 'aa_id = 1'));
		self::assertStringContainsString("`aa_name` enum('10','20') NOT NULL", e107::getSingleton('db_verify')->getSqlData($table));
	}

	/**
	 * @return array
	 */
	public function columns()
	{
		$long = str_repeat('long ', 6).'value';
		$text = "varchar(50) NOT NULL DEFAULT ''";
		$shorter = "varchar(20) NOT NULL DEFAULT ''";
		$number = "int(10) unsigned NOT NULL DEFAULT '0'";

		return array(
			'shorter than a stored text'            => array('', $text, $long, $shorter, 'varchar(50)', $long),
			'the same in a folder named as a menu'  => array('_menu', $text, $long, $shorter, 'varchar(50)', $long),
			'shorter, but every text fits'          => array('', $text, 'fits', $shorter, 'varchar(20)', 'fits'),
			'too small for a stored number'         => array('', $number, '70000', "tinyint(3) unsigned NOT NULL DEFAULT '0'", 'int', '70000'),
			'shorter, and empty values are filled'  => array('', 'varchar(50) DEFAULT NULL', null, $shorter, 'varchar(20) NOT NULL', ''),
			'longer, and empty values are filled'   => array('', 'varchar(50) DEFAULT NULL', null, "varchar(100) NOT NULL DEFAULT ''", 'varchar(100) NOT NULL', ''),
			'another sign, empty values are filled' => array('', 'tinyint(3) DEFAULT NULL', null, $number, 'int', '0'),
			'a list becomes a number'               => array('', "enum('5','7') NOT NULL DEFAULT '5'", '7', $number, 'int', '7'),
			'a set becomes a number'                => array('', "set('5','7') NOT NULL DEFAULT '5'", '7', $number, 'int', '7'),
			'a list with a word stays a list'       => array('', "enum('5','no') NOT NULL DEFAULT '5'", 'no', $number, "enum('5','no')", 'no'),
			'a list with an empty value stays a list' => array('', "enum('5','7') NOT NULL DEFAULT '5'", '', $number, "enum('5','7') NOT NULL DEFAULT '5'", ''),
			'a refused list keeps its comment'      => array('', "enum('5','no') NOT NULL DEFAULT '5' COMMENT 'number # 1'", 'no', $number, "enum('5','no') NOT NULL DEFAULT '5' COMMENT 'number # 1'", 'no'),
			'a number becomes a list'               => array('', $number, '1', "enum('0','1','5') NOT NULL DEFAULT '0'", "enum('0','1','5')", '1'),
			'a number that is not in the list'      => array('', $number, '7', "enum('0','1','5') NOT NULL DEFAULT '0'", 'int', '7'),
			'a list without a stored value'         => array('', "enum('5','7','9') NOT NULL DEFAULT '5'", '9', "enum('5','7') NOT NULL DEFAULT '5'", "enum('5','7','9')", '9'),
			'a price with two spaces in its type'   => array('', 'decimal(10,2) NOT NULL', '1.55', "decimal  (10,2) NOT NULL DEFAULT '0.00'", 'decimal(10,2)', '1.55'),
			'a list becomes a text'                 => array('', "enum('5','7') NOT NULL DEFAULT '5'", '7', $shorter, 'varchar(20)', '7'),
			'a larger type, empty values are filled' => array('', 'varchar(50) DEFAULT NULL', null, 'text NOT NULL', 'text NOT NULL', ''),
		);
	}

	/**
	 * @dataProvider timestamps
	 * @param string $before the column's definition
	 * @param string|null $stored
	 * @param string $after
	 */
	public function testAnUpdateKeepsTheDateOfATimestamp($before, $stored, $after)
	{
		$table = $this->updateOneColumn($before, $after, $stored);

		self::assertSame($stored, e107::getDb()->retrieve($table, 'aa_name', 'aa_id = 1'));
		$check = $this->checkDefinitions();
		self::assertStringContainsString('`aa_name` timestamp', $check->getSqlData($table));

		$check->errors = array();
		$check->compare($this->folder);
		self::assertSame(array(), $check->errors, 'Nothing is left to change.');
	}

	/**
	 * @return array
	 */
	public function timestamps()
	{
		$date = '2001-02-03 04:05:06';

		return array(
			'nobody changed it, NULL allowed'    => array('timestamp NULL', $date, 'timestamp NULL'),
			'nobody changed it, with a default'  => array('timestamp DEFAULT CURRENT_TIMESTAMP', $date, 'timestamp DEFAULT CURRENT_TIMESTAMP'),
			'nobody changed it, an old length'   => array('timestamp NULL', $date, 'timestamp(14) NULL'),
			'nobody changed it, NULL refused'    => array('timestamp NOT NULL', $date, 'timestamp NOT NULL'),
			'NULL is allowed now'                => array('timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP', $date, 'timestamp NULL DEFAULT NULL'),
			'it was a datetime'                  => array('datetime DEFAULT NULL', $date, 'timestamp NULL DEFAULT NULL'),
			'it was a datetime, and it is empty' => array('datetime DEFAULT NULL', null, 'timestamp NULL DEFAULT NULL'),
		);
	}

	public function testATimestampKeepsTheAutomaticTimeAnOlderServerGaveIt()
	{
		$table = $this->updateOneColumn('timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP', 'timestamp NOT NULL', '2001-02-03 04:05:06');

		self::assertStringContainsStringIgnoringCase('ON UPDATE CURRENT_TIMESTAMP', $this->checkDefinitions()->getSqlData($table));
	}

	public function testATimestampLosesAnAutomaticTimeThatItsAuthorTookAway()
	{
		$table = $this->updateOneColumn('timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP', 'timestamp NULL', '2001-02-03 04:05:06');

		self::assertStringNotContainsString('on update', strtolower($this->checkDefinitions()->getSqlData($table)));
	}

	public function testATimestampWithAnOldLengthIsAdded()
	{
		$table = $this->updateOneColumn("varchar(50) NOT NULL DEFAULT '',\n`aa_first` int(10) NULL", "varchar(50) NOT NULL DEFAULT '',\n`aa_first` int(10) NULL,\n`aa_when` timestamp(14) NULL");

		self::assertStringContainsString('`aa_when` timestamp', $this->checkDefinitions()->getSqlData($table));
	}

	/**
	 * @dataProvider fractions
	 * @param string $before the column's definition
	 * @param string $after
	 */
	public function testAnUpdateKeepsFractionsOfASecond($before, $after)
	{
		if(version_compare(e107::getDb()->getServerInfo(), '5.6.4', '<'))
		{
			self::markTestSkipped('This server has no fractions of a second.');
		}

		$table = $this->updateOneColumn($before, $after, '2001-02-03 04:05:06.789');

		self::assertSame('2001-02-03 04:05:06.789', e107::getDb()->retrieve($table, 'aa_name', 'aa_id = 1'));
	}

	/**
	 * @return array
	 */
	public function fractions()
	{
		return array(
			'nobody changed it' => array('datetime(3) NULL', 'datetime(3) NULL'),
			'it was a datetime' => array('datetime(3) DEFAULT NULL', 'timestamp(3) NULL DEFAULT NULL'),
		);
	}

	public function testAnUpdateSaysWhichColumnItLeftAlone()
	{
		$table = $this->updateOneColumn("varchar(50) NOT NULL DEFAULT ''", "varchar(10) NOT NULL DEFAULT ''");

		self::assertStringContainsString('The column `aa_name` of the table `'.MPREFIX.$table.'` was left as it is', e107::getMessage()->render());
	}

	public function testAColumnWhoseNewDefaultIsRefusedKeepsItsOldOne()
	{
		$table = $this->updateOneColumn("varchar(50) NOT NULL DEFAULT 'a\\\\b'", "varchar(60) NOT NULL DEFAULT '".str_repeat('x', 70)."'");

		e107::getDb()->gen('SHOW COLUMNS FROM `'.MPREFIX.$table."` LIKE 'aa_name'");
		$column = e107::getDb()->fetch();

		self::assertSame(array('varchar(50)', 'NO', 'a\\b'), array($column['Type'], $column['Null'], $column['Default']));
	}

	/**
	 * @param string $before the column's definition
	 * @param string $after
	 * @param string|null $stored
	 * @return string the table
	 */
	private function updateOneColumn($before, $after, $stored = 'longer than ten characters')
	{
		$this->folder = 'aa_tables_'.(++self::$cases);
		$table = 'aa_column_'.self::$cases;
		$this->possible = array($table);
		$this->upload('1.0', array($table), $before);
		e107::getPlugin()->install_plugin_xml($this->folder, 'install');
		e107::getDb()->insert($table, array('aa_id' => 1, 'aa_name' => $stored));
		e107::getMessage()->reset();

		$this->upload('2.0', array($table), $after);
		e107::getPlugin()->install_plugin_xml($this->folder, 'upgrade');

		return $table;
	}

	/**
	 * @return db_verify as the admin area's update notice builds it, which leaves a copy of the definitions in the cache
	 */
	private function checkDefinitions()
	{
		return e107::getObject('db_verify', null, e_HANDLER.'db_verify_class.php');
	}

	/**
	 * @return string
	 */
	private function definitions()
	{
		return $this->folder.'/'.str_replace('_menu', '', $this->folder).'_sql.php';
	}

	/**
	 * @return string[] which of the possible tables exist
	 */
	private function tables()
	{
		return array_values(array_filter($this->possible, function($table)
		{
			return (bool) e107::getDb()->retrieve("SHOW TABLES LIKE '".MPREFIX.$table."'");
		}));
	}

	/**
	 * @param string $version
	 * @param string[] $tables
	 * @param string $column
	 */
	private function upload($version, $tables, $column = "varchar(50) NOT NULL DEFAULT ''")
	{
		$this->getModule('\Helper\Unit')->writeAppFile('e107_plugins/'.$this->folder.'/plugin.xml', '<?xml version="1.0" encoding="utf-8"?>
<e107Plugin name="Tables test" version="'.$version.'" date="2026-12-30" compatibility="2.0" installRequired="true">
<author name="e107" url="https://e107.org" />
<summary>x</summary>
<description>x</description>
<category>misc</category>
</e107Plugin>
');

		$sql = '';

		foreach($tables as $table)
		{
			$sql .= 'CREATE TABLE '.$table." (\n`aa_id` int(10) unsigned NOT NULL AUTO_INCREMENT,\n`aa_name` ".$column.",\nPRIMARY KEY (`aa_id`)\n) ENGINE=InnoDB;\n";
		}

		if($sql)
		{
			$this->getModule('\Helper\Unit')->writeAppFile('e107_plugins/'.$this->definitions(), '<?php exit; ?>'."\n".$sql);
		}

		e107::getPlug()->clearCache();
	}
}
