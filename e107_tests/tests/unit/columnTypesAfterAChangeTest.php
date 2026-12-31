<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * insert() and update() treat a value by its column's type, which e107 keeps in a file. After a change of the table it has to be the new type.
 */
class columnTypesAfterAChangeTest extends \Codeception\Test\Unit
{
	/** @var string without the prefix */
	private $table;

	/** @var int a new table for each case, because e107 keeps the types of a table for the whole request */
	private static $cases = 0;

	protected function _before()
	{
		$this->table = 'aa_types_'.(++self::$cases);
		$this->createTable('int(10) unsigned NOT NULL DEFAULT 0');
		e107::getDb()->insert($this->table, array('aa_value' => 12));

		self::assertSame('12', $this->stored());
		self::assertFileExists($this->remembered());
	}

	protected function _after()
	{
		e107::getDb()->gen('DROP TABLE IF EXISTS `#'.$this->table.'`');
		@unlink($this->remembered());
	}

	public function testANumberThatBecameText()
	{
		e107::getDb()->gen('ALTER TABLE `#'.$this->table."` CHANGE `aa_value` `aa_value` varchar(50) NOT NULL DEFAULT ''");

		self::assertFalse(is_file($this->remembered()), 'The next request reads the types from this file.');
		$this->assertStores('a text');
	}

	public function testAWholeNumberThatBecameADecimal()
	{
		e107::getDb()->gen("\n\talter table #".$this->table.' MODIFY aa_value decimal(10,2) NOT NULL DEFAULT 0');

		$this->assertStores('19.99');
	}

	public function testATableThatWasRemovedAndMadeAgain()
	{
		e107::getDb()->gen('DROP TABLE `#'.$this->table.'`');
		$this->createTable("varchar(50) NOT NULL DEFAULT ''");

		$this->assertStores('a text');
	}

	public function testATableThatTookTheNameOfAnother()
	{
		$other = $this->table;
		$this->table .= '_new';
		$this->createTable("varchar(50) NOT NULL DEFAULT ''");
		e107::getDb()->gen('DROP TABLE `#'.$other.'`');
		e107::getDb()->gen('RENAME TABLE `#'.$this->table.'` TO `#'.$other.'`');
		$this->table = $other;

		$this->assertStores('a text');
	}

	/**
	 * @dataProvider ways
	 * @param string $statement
	 */
	public function testOtherWaysToWriteTheChange($statement)
	{
		e107::getDb()->gen(sprintf($statement, '`#'.$this->table.'`', "`aa_value` varchar(50) NOT NULL DEFAULT ''"));

		$this->assertStores('a text');
	}

	/**
	 * @return array
	 */
	public function ways()
	{
		return array(
			'a comment before it'       => array('/* 2.0 */ ALTER TABLE %s MODIFY %s'),
			'lines of comments'         => array("-- 2.0\n# a text now\nALTER TABLE %s MODIFY %s"),
			'a comment in the middle'   => array('ALTER /* 2.0 */ TABLE %s MODIFY %s'),
			'a counter at the same time' => array('ALTER TABLE %s AUTO_INCREMENT = 5, MODIFY %s'),
		);
	}

	public function testATableThatWasRemovedOutsideE107AndMadeAgain()
	{
		$old = file_get_contents($this->remembered());
		e107::getDb()->gen('DROP TABLE `#'.$this->table.'`');
		file_put_contents($this->remembered(), $old);
		$this->createTable("varchar(50) NOT NULL DEFAULT ''");

		$this->assertStores('a text');
	}

	public function testAStatementThatWasPrepared()
	{
		e107::getDb()->db_Query(array('PREPARE' => 'ALTER TABLE `'.MPREFIX.$this->table."` MODIFY `aa_value` varchar(50) NOT NULL DEFAULT ''"));

		$this->assertStores('a text');
	}

	public function testAChangeThatWasRefusedForgetsNothing()
	{
		self::assertFalse(e107::getDb()->gen('ALTER TABLE `#'.$this->table.'` DROP `aa_missing`'));

		self::assertFileExists($this->remembered());
		$this->assertStores('13');
	}

	public function testSettingTheCounterForgetsNothing()
	{
		e107::getDb()->gen('ALTER TABLE `#'.$this->table.'`  AUTO_INCREMENT=1');

		self::assertFileExists($this->remembered());
	}

	public function testALoopGoesOnWhileTheTypesAreReadAgain()
	{
		$sql = e107::getDb();
		$sql->insert($this->table, array('aa_value' => 13));
		$sql->insert($this->table, array('aa_value' => 14));
		$sql->gen('ALTER TABLE `#'.$this->table."` MODIFY `aa_value` varchar(50) NOT NULL DEFAULT ''");

		$sql->gen('SELECT * FROM `#'.$this->table.'`');
		while($row = $sql->fetch())
		{
			e107::getDb('aa_types')->update($this->table, array('data' => array('aa_value' => 'no. '.$row['aa_value']), 'WHERE' => 'aa_id = '.(int) $row['aa_id']));
		}

		self::assertSame('no. 12,no. 13,no. 14', $sql->retrieve('SELECT GROUP_CONCAT(aa_value ORDER BY aa_id) FROM `#'.$this->table.'`'));
	}

	/**
	 * @param string $type
	 */
	private function createTable($type)
	{
		e107::getDb()->gen('CREATE TABLE `#'.$this->table.'` (`aa_id` int(10) unsigned NOT NULL AUTO_INCREMENT, `aa_value` '.$type.', PRIMARY KEY (`aa_id`)) DEFAULT CHARSET=utf8');
	}

	/**
	 * @param string $value
	 */
	private function assertStores($value)
	{
		$id = e107::getDb()->insert($this->table, array('aa_value' => $value));
		self::assertSame($value, $this->stored());

		e107::getDb()->update($this->table, array('data' => array('aa_value' => '7'), 'WHERE' => 'aa_id = '.(int) $id));
		e107::getDb()->update($this->table, array('data' => array('aa_value' => $value), 'WHERE' => 'aa_id = '.(int) $id));
		self::assertSame($value, $this->stored());
	}

	/**
	 * @return string the value of the last row
	 */
	private function stored()
	{
		return (string) e107::getDb()->retrieve('SELECT aa_value FROM `#'.$this->table.'` ORDER BY aa_id DESC LIMIT 1');
	}

	/**
	 * @return string
	 */
	private function remembered()
	{
		return e_CACHE_DB.$this->table.'.php';
	}
}
