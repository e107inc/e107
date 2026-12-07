<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Database Utilities' Convert to UTF-8 in e107_admin/db.php keeps to the site's own tables when the database holds others too.
 *
 * @see https://github.com/e107inc/e107/issues/6676
 */
class dbUtf8ConvertTest extends \Test\Unit
{
	/** Appended to the site's prefix to give the conversion's own connection a prefix only the probes under it carry. */
	const OWN = 'utf8own_';

	/** @var string a table of another install whose prefix differs from the site's only where the site's has an underscore */
	private $neighbour;

	/** @var string a table of another application, under no e107 prefix */
	private $other = 'utf8other_probe';

	/** @var string a table under the conversion's prefix */
	private $own;

	/** @var string a table whose name differs from the conversion's prefix only where that has an underscore */
	private $ownNeighbour;

	/** @var array|null the database's default character set and collation before the test */
	private $schemaDefault;

	protected function _before()
	{
		if(substr(MPREFIX, -1) !== '_')
		{
			$this->markTestSkipped('The site prefix has no trailing underscore for a neighbouring prefix to differ at.');
		}

		$this->neighbour = substr(MPREFIX, 0, -1).'xutf8probe';
		$this->own = MPREFIX.self::OWN.'probe';
		$this->ownNeighbour = MPREFIX.substr(self::OWN, 0, -1).'xprobe';

		$sql = e107::getDb();
		$sql->execute('SELECT DEFAULT_CHARACTER_SET_NAME AS schema_charset, DEFAULT_COLLATION_NAME AS schema_collation FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = DATABASE()');
		$this->schemaDefault = $sql->fetch() ?: null;

		$this->dropFixtures();

		foreach($this->fixtures() as $table)
		{
			$sql->execute('CREATE TABLE `'.$table.'` (probe_text VARCHAR(40) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=latin1');
		}
	}

	protected function _after()
	{
		$this->dropFixtures();

		if($this->schemaDefault)
		{
			e107::getDb()->execute('ALTER DATABASE `'.e107::getMySQLConfig('defaultdb').'` DEFAULT CHARACTER SET '.$this->schemaDefault['schema_charset'].' COLLATE '.$this->schemaDefault['schema_collation']);
		}
	}

	public function testTheConversionFormListsNoTableOfANeighbouringPrefix()
	{
		$page = $this->renderInBootedCli('e107_admin/db.php', "\$_POST['convert_to_utf8'] = 1; ", '', self::ADMIN_THEME);

		$this->assertStringContainsString(MPREFIX.'user', $page, "the form did not list the site's own tables:\n".$page);
		$this->assertStringNotContainsString($this->neighbour, $page);
	}

	public function testTheConversionConvertsOnlyTheTablesUnderItsPrefix()
	{
		$seed = "e107::getDb('utf8-convert')->mySQLPrefix = MPREFIX.'".self::OWN."'; \$_POST['perform_utf8_convert'] = 1; ";

		$page = $this->renderInBootedCli('e107_admin/db.php', $seed, '', self::ADMIN_THEME);

		$this->assertSame(array('utf8mb4_general_ci', 'utf8mb4'), $this->characterSets($this->own), "the conversion did not reach the table under its prefix:\n".$page);

		foreach(array($this->ownNeighbour, $this->other) as $table)
		{
			$this->assertSame(array('latin1_swedish_ci', 'latin1'), $this->characterSets($table), $table);
		}
	}

	/**
	 * @return string[]
	 */
	private function fixtures()
	{
		return array($this->neighbour, $this->other, $this->own, $this->ownNeighbour);
	}

	private function dropFixtures()
	{
		e107::getDb()->execute('DROP TABLE IF EXISTS `'.implode('`, `', $this->fixtures()).'`');
	}

	/**
	 * @param string $table
	 * @return string[] the table's default collation and its column's character set
	 */
	private function characterSets($table)
	{
		$sql = e107::getDb();
		$sql->execute("SELECT t.TABLE_COLLATION, c.CHARACTER_SET_NAME FROM information_schema.TABLES t JOIN information_schema.COLUMNS c ON c.TABLE_SCHEMA = t.TABLE_SCHEMA AND c.TABLE_NAME = t.TABLE_NAME WHERE t.TABLE_SCHEMA = DATABASE() AND t.TABLE_NAME = :name AND c.COLUMN_NAME = 'probe_text'", array('name' => $table));
		$row = $sql->fetch();

		return $row ? array($row['TABLE_COLLATION'], $row['CHARACTER_SET_NAME']) : array();
	}
}
