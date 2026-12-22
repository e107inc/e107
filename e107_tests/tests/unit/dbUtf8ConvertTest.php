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

	/** @var string a table under the conversion's prefix, made by the test that needs it */
	private $ownNames;

	/** @var string a view under the conversion's prefix */
	private $ownView;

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
		$this->ownNames = MPREFIX.self::OWN.'names';
		$this->ownView = MPREFIX.self::OWN.'view';
		$this->ownNeighbour = MPREFIX.substr(self::OWN, 0, -1).'xprobe';

		$sql = e107::getDb();
		$sql->execute('SELECT DEFAULT_CHARACTER_SET_NAME AS schema_charset, DEFAULT_COLLATION_NAME AS schema_collation FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = DATABASE()');
		$this->schemaDefault = $sql->fetch() ?: null;

		$this->dropFixtures();

		foreach(array($this->neighbour, $this->other, $this->own, $this->ownNeighbour) as $table)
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
		$page = $this->openAdminPage('e107_admin/db.php', '', '0', "\$_POST['convert_to_utf8'] = 1; ");

		$this->assertStringContainsString(MPREFIX.'user', $page, "the form did not list the site's own tables:\n".$page);
		$this->assertStringNotContainsString($this->neighbour, $page);
	}

	public function testTheConversionConvertsOnlyTheTablesUnderItsPrefix()
	{
		$page = $this->convert();

		$this->assertSame(array('utf8mb4_general_ci', 'utf8mb4'), $this->characterSets($this->own), "the conversion did not reach the table under its prefix:\n".$page);

		foreach(array($this->ownNeighbour, $this->other) as $table)
		{
			$this->assertSame(array('latin1_swedish_ci', 'latin1'), $this->characterSets($table), $table);
		}
	}

	/**
	 * @return array[] a table's columns and keys, its engine and collation, two texts its present state tells apart or holds whole, the reason the page gives and the change to the second row that clears it
	 */
	public function refusedTables()
	{
		$note = ", probe_note VARCHAR(40) NOT NULL DEFAULT ''";

		return array(
			'names that become equal' => array(
				"probe_text VARCHAR(40) NOT NULL DEFAULT 'x'".$note.', UNIQUE KEY probe_text (probe_text)', 'InnoDB', 'utf8mb4_unicode_ci',
				array('Weis', 'Weiß'), 'Duplicate entry', 'Weiss',
			),
			'a key over two text columns' => array(
				"probe_text VARCHAR(40) NOT NULL DEFAULT 'x'".$note.", probe_pair VARCHAR(40) NOT NULL DEFAULT 'same', UNIQUE KEY probe_pair (probe_text, probe_pair)", 'InnoDB', 'utf8mb4_unicode_ci',
				array('Weis', 'Weiß'), 'Duplicate entry', 'Weiss',
			),
			'names kept as UTF-8 bytes in latin1' => array(
				"probe_text VARCHAR(40) NOT NULL DEFAULT 'x'".$note.', UNIQUE KEY probe_text (probe_text)', 'InnoDB', 'latin1_swedish_ci',
				array('Weis', 'WeiÃŸ'), 'Duplicate entry', 'Weiss',
			),
			'latin1 text' => array(
				"probe_text VARCHAR(40) NOT NULL DEFAULT 'x'".$note, 'InnoDB', 'latin1_swedish_ci',
				array('café noir', 'Müller und Söhne'), 'Incorrect string value', null,
			),
			'latin1 columns under one FULLTEXT index' => array(
				"probe_text VARCHAR(40) NOT NULL DEFAULT 'x'".$note.', FULLTEXT KEY probe_both (probe_text, probe_note)', 'MyISAM', 'latin1_swedish_ci',
				array('plain', 'cafÃ©'), 'FULLTEXT index probe_both', null,
			),
		);
	}

	/**
	 * Under utf8mb4_general_ci an ß is a single s, so a unique index refuses the second name; latin1 text is not valid UTF-8, and was cut at its first accent.
	 *
	 * @dataProvider refusedTables
	 */
	public function testATableTheServerWillNotConvertStaysAsItWas($definition, $engine, $collation, array $texts, $error, $cleared)
	{
		$sql = e107::getDb();
		$charset = strtok($collation, '_');
		$sql->execute('CREATE TABLE `'.$this->ownNames.'` ('.$definition.') ENGINE='.$engine.' DEFAULT CHARSET='.$charset.' COLLATE='.$collation);

		foreach($texts as $n => $text)
		{
			$sql->execute('INSERT INTO `'.$this->ownNames.'` (probe_text, probe_note) VALUES (:text, :note)', array('text' => $text, 'note' => 'row '.$n));
		}

		$before = $this->columns($this->ownNames);
		$page = $this->convert();

		$this->assertSame($texts, $this->texts());
		$this->assertSame($before, $this->columns($this->ownNames), "every column is what it was:\n".$page);
		$this->assertSame(array($collation, $charset), $this->characterSets($this->ownNames), 'the table keeps its collation, so Check Charset goes on listing it');
		$this->assertSame(array('utf8mb4_general_ci', 'utf8mb4'), $this->characterSets($this->own), 'the other tables are still converted');
		$this->assertStringContainsString($error, $page, 'the page has to say what is in the way');

		if($cleared !== null)
		{
			$sql->execute('UPDATE `'.$this->ownNames."` SET probe_text = :text WHERE probe_note = 'row 1'", array('text' => $cleared));
			$page = $this->convert();

			$this->assertSame(array('utf8mb4_general_ci', 'utf8mb4'), $this->characterSets($this->ownNames), "with the name changed, pressing the button again converts the table:\n".$page);
			$this->assertSame(array($texts[0], $cleared), $this->texts());
		}
	}

	/**
	 * Five letters are ten bytes here, so an index on the first five tells the names apart as text only. A view has no columns of its own to convert.
	 */
	public function testAnIndexOnTheFirstLettersAndAViewAreNoObstacle()
	{
		$sql = e107::getDb();
		$sql->execute('CREATE TABLE `'.$this->ownNames."` (probe_text VARCHAR(40) NOT NULL DEFAULT 'x', probe_note VARCHAR(40) NOT NULL DEFAULT '', UNIQUE KEY probe_text (probe_text(5))) ENGINE=InnoDB DEFAULT CHARSET=utf8");
		$sql->execute('INSERT INTO `'.$this->ownNames."` (probe_text, probe_note) VALUES ('éééa', 'row 0'), ('éééb', 'row 1')");
		$sql->execute('CREATE VIEW `'.$this->ownView.'` AS SELECT probe_text FROM `'.$this->ownNames.'`');

		$page = $this->convert();

		$this->assertSame(array('utf8mb4_general_ci', 'utf8mb4'), $this->characterSets($this->ownNames), $page);
		$this->assertSame(array('éééa', 'éééb'), $this->texts());
		$this->assertStringContainsString('Database Converted successfully', $page);
	}

	/**
	 * @return string[]
	 */
	private function texts()
	{
		$sql = e107::getDb();
		$sql->execute('SELECT probe_text FROM `'.$this->ownNames.'` ORDER BY probe_note');

		return array_column($sql->rows(), 'probe_text');
	}

	/**
	 * Presses the button for the tables under the conversion's own prefix.
	 *
	 * @return string the page
	 */
	private function convert()
	{
		return $this->openAdminPage('e107_admin/db.php', '', '0', "e107::getDb('utf8-convert')->mySQLPrefix = MPREFIX.'".self::OWN."'; \$_POST['perform_utf8_convert'] = 1; ");
	}

	/**
	 * @return string[]
	 */
	private function fixtures()
	{
		return array($this->neighbour, $this->other, $this->own, $this->ownNeighbour, $this->ownNames);
	}

	/**
	 * @param string $table
	 * @return array[] each column's type, collation, nullability and default, by name, in ordinal order
	 */
	private function columns($table)
	{
		$sql = e107::getDb();
		$sql->execute('SELECT COLUMN_NAME, COLUMN_TYPE, COLLATION_NAME, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :name ORDER BY ORDINAL_POSITION', array('name' => $table));

		return array_column($sql->rows(), null, 'COLUMN_NAME');
	}

	private function dropFixtures()
	{
		e107::getDb()->execute('DROP VIEW IF EXISTS `'.$this->ownView.'`');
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
