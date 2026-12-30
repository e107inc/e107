<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The repair of a table gives a column the default its definition names, letter by letter.
 */
class textDefaultKeepsItsCaseTest extends \Codeception\Test\Unit
{
	const TABLE = 'aa_text_default';

	/** @var db_verify */
	private $check;

	protected function _before()
	{
		require_once(e_HANDLER.'db_verify_class.php');
		$this->check = new db_verify;
	}

	protected function _after()
	{
		e107::getDb()->gen('DROP TABLE IF EXISTS `#'.self::TABLE.'`');
	}

	/**
	 * @dataProvider columns
	 * @param string $made
	 * @param string $defined
	 */
	public function testANewRowGetsTheDefaultOfTheDefinition($made, $defined)
	{
		$this->compare($made, $defined);
		$this->check->compileResults();
		$this->check->runFix();
		e107::getDb()->gen('INSERT INTO `#'.self::TABLE.'` (aa_id) VALUES (1)');

		self::assertSame('left Side', e107::getDb()->retrieve(self::TABLE, 'aa_value', 'aa_id = 1'));
	}

	/**
	 * @return array
	 */
	public function columns()
	{
		return array(
			'the column gets longer'               => array("varchar(20) NOT NULL DEFAULT 'left Side'", "varchar(30) NOT NULL default 'left Side'"),
			'the column is new'                    => array('int(10) NOT NULL', "varchar(30) NOT NULL default 'left Side'"),
			'an earlier repair wrote it in capitals' => array("varchar(30) NOT NULL DEFAULT 'LEFT SIDE'", "varchar(30) NOT NULL default 'left Side'"),
		);
	}

	public function testTheServerMaySpellTheDefaultOfAnEnumAsInItsList()
	{
		$this->compare("enum('Yes','No') NOT NULL DEFAULT 'yes'", "enum('Yes','No') NOT NULL DEFAULT 'yes'");

		self::assertSame('ok', $this->check->results[self::TABLE]['aa_value']['_status']);
	}

	/**
	 * @dataProvider defaults
	 * @param string $written
	 * @param string $read
	 */
	public function testOnlyTheWordsOutsideQuotesAreReadInCapitals($written, $read)
	{
		$fields = $this->check->getFields('`aa_value` '.$written.",\n");

		self::assertSame($read, trim($fields['aa_value']['default']));
	}

	/**
	 * @return array
	 */
	public function defaults()
	{
		return array(
			array("varchar(30) NOT NULL default 'left Side'", "DEFAULT 'left Side'"),
			array("varchar(30) not null default ''", "DEFAULT ''"),
			array("int(10) NOT NULL default '0'", "DEFAULT '0'"),
			array('int(10) default null', 'DEFAULT NULL'),
			array('int(10) unsigned NOT NULL auto_increment', 'AUTO_INCREMENT'),
			array('timestamp NOT NULL default current_timestamp', 'DEFAULT CURRENT_TIMESTAMP'),
		);
	}

	/**
	 * @param string $made
	 * @param string $defined
	 */
	private function compare($made, $defined)
	{
		e107::getDb()->gen(str_replace(self::TABLE, '`#'.self::TABLE.'`', $this->definition($made)));

		$this->check->errors = $this->check->results = $this->check->indices = $this->check->fixList = array();
		$this->check->sqlFileTables = array('aa' => $this->check->getSqlFileTables($this->definition($defined)));
		$this->check->compare('aa');
	}

	/**
	 * @param string $column
	 * @return string
	 */
	private function definition($column)
	{
		return 'CREATE TABLE '.self::TABLE." (\n`aa_id` int(10) unsigned NOT NULL,\n`aa_value` ".$column.",\nPRIMARY KEY (`aa_id`)\n) ENGINE=InnoDB;\n";
	}
}
