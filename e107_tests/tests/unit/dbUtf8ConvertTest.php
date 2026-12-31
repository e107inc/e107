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
class dbUtf8ConvertTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;

	/** Appended to the site's prefix to give the conversion's own connection a prefix only the probes under it carry. */
	const OWN = 'utf8own_';

	/** @var array[] the collation and character set a server reports for utf8; MariaDB 10.6 and later name it utf8mb3 */
	private static $utf8 = array(array('utf8_general_ci', 'utf8'), array('utf8mb3_general_ci', 'utf8mb3'));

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

	/** @var string the character set of the suite's connection before the test */
	private $connectionCharset;

	protected function _before()
	{
		if(substr(MPREFIX, -1) !== '_')
		{
			$this->markTestSkipped('The site prefix has no trailing underscore for a neighbouring prefix to differ at.');
		}

		$this->neighbour = substr(MPREFIX, 0, -1).'xutf8probe';
		$this->own = MPREFIX.self::OWN.'probe';
		$this->ownNeighbour = MPREFIX.substr(self::OWN, 0, -1).'xprobe';
		$this->ownNames = MPREFIX.self::OWN.'names';
		$this->ownView = MPREFIX.self::OWN.'view';

		$sql = e107::getDb();
		$sql->gen('SELECT DEFAULT_CHARACTER_SET_NAME AS schema_charset, DEFAULT_COLLATION_NAME AS schema_collation FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = DATABASE()');
		$this->schemaDefault = $sql->fetch() ?: null;
		$this->connectionCharset = $sql->retrieve('SELECT @@character_set_client AS connection_charset');
		$sql->gen('SET NAMES utf8mb4');

		$this->dropFixtures();

		foreach(array($this->neighbour, $this->other, $this->own, $this->ownNeighbour) as $table)
		{
			$sql->gen('CREATE TABLE `'.$table.'` (probe_text VARCHAR(40) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=latin1');
		}
	}

	protected function _after()
	{
		$this->dropFixtures();

		if($this->connectionCharset)
		{
			e107::getDb()->gen('SET NAMES '.$this->connectionCharset);
		}

		if($this->schemaDefault)
		{
			e107::getDb()->gen('ALTER DATABASE `'.e107::getMySQLConfig('defaultdb').'` DEFAULT CHARACTER SET '.$this->schemaDefault['schema_charset'].' COLLATE '.$this->schemaDefault['schema_collation']);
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

		$this->assertContains($this->characterSets($this->own), self::$utf8, "the conversion did not reach the table under its prefix:\n".$page);

		foreach(array($this->ownNeighbour, $this->other) as $table)
		{
			$this->assertSame(array('latin1_swedish_ci', 'latin1'), $this->characterSets($table), $table);
		}
	}

	/**
	 * @return array[] a table's columns and keys, its engine and collation, two texts, the reason the page gives and the change to the second text that clears it
	 */
	public function refusedTables()
	{
		$note = ", probe_note VARCHAR(40) NOT NULL DEFAULT ''";

		return array(
			'names that become equal' => array(
				"probe_text VARCHAR(40) NOT NULL DEFAULT 'x'".$note.', UNIQUE KEY probe_text (probe_text)', 'InnoDB', 'utf8_bin',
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
			'latin1 text in MyISAM' => array(
				'probe_text TEXT NOT NULL'.$note, 'MyISAM', 'latin1_swedish_ci',
				array('plain', 'Müller und Söhne'), 'Incorrect string value', null,
			),
			'latin1 columns under one FULLTEXT index' => array(
				"probe_text VARCHAR(40) NOT NULL DEFAULT 'x'".$note.', FULLTEXT KEY probe_both (probe_text, probe_note)', 'MyISAM', 'latin1_swedish_ci',
				array('plain', 'cafÃ©'), 'FULLTEXT index probe_both', null,
			),
			'an emoji' => array(
				"probe_text VARCHAR(40) NOT NULL DEFAULT 'x'".$note, 'InnoDB', 'utf8mb4_general_ci',
				array('plain', "good \xF0\x9F\x98\x80 day"), 'Incorrect string value', 'good day',
			),
		);
	}

	/**
	 * Under utf8_general_ci an ß is a single s, so a unique index refuses the second name; latin1 text is not valid UTF-8, and was cut at its first accent.
	 *
	 * @dataProvider refusedTables
	 * @param string $definition
	 * @param string $engine
	 * @param string $collation
	 * @param string[] $texts
	 * @param string $error
	 * @param string|null $cleared
	 */
	public function testATableTheServerWillNotConvertStaysAsItWas($definition, $engine, $collation, array $texts, $error, $cleared)
	{
		$this->createNames($definition, $engine, $collation, $texts);
		$before = $this->columns($this->ownNames);
		$sets = $this->characterSets($this->ownNames);

		$page = $this->convert();

		$this->assertSame($texts, $this->texts());
		$this->assertSame($before, $this->columns($this->ownNames), "every column is what it was:\n".$page);
		$this->assertSame($sets, $this->characterSets($this->ownNames), 'the table keeps its collation, so Check Charset goes on listing it');
		$this->assertContains($this->characterSets($this->own), self::$utf8, 'the other tables are still converted');
		$this->assertStringContainsString($error, $page, 'the page has to say what is in the way');
		$this->assertStringNotContainsString('Database Converted successfully', $page);

		if($cleared !== null)
		{
			e107::getDb()->gen('UPDATE `'.$this->ownNames."` SET probe_text = '".$cleared."' WHERE probe_note = 'row 1'");
			$page = $this->convert();

			$this->assertContains($this->characterSets($this->ownNames), self::$utf8, "with the text changed, pressing the button again converts the table:\n".$page);
			$this->assertSame(array($texts[0], $cleared), $this->texts());
		}
	}

	/**
	 * @return array[] a collation, a text of 40 letters as it is stored and as it reads once converted
	 */
	public function convertedTables()
	{
		return array(
			'UTF-8 bytes in latin1' => array('latin1_swedish_ci', str_repeat('Ã©', 20), str_repeat('é', 20)),
			'utf8 in another collation' => array('utf8_unicode_ci', str_repeat('é', 40), str_repeat('é', 40)),
			'utf8mb4' => array('utf8mb4_unicode_ci', str_repeat('é', 40), str_repeat('é', 40)),
		);
	}

	/**
	 * @dataProvider convertedTables
	 * @param string $collation
	 * @param string $stored
	 * @param string $converted
	 */
	public function testAConvertedColumnKeepsItsWholeTextAndTheRestOfItsDefinition($collation, $stored, $converted)
	{
		$definition = "probe_text VARCHAR(40) NOT NULL DEFAULT 'it''s, x' COMMENT 'who''s who, `here`', probe_note CHAR(10) NOT NULL DEFAULT '', probe_body MEDIUMTEXT, KEY probe_text (probe_text(5))";
		$this->createNames($definition, 'InnoDB', $collation, array($stored));
		e107::getDb()->gen('CREATE VIEW `'.$this->ownView.'` AS SELECT probe_text FROM `'.$this->ownNames.'`');
		$before = $this->columns($this->ownNames);

		$page = $this->convert();

		$after = $this->columns($this->ownNames);
		$this->assertSame(array($converted), $this->texts(), $page);

		foreach($after as $name => $column)
		{
			$this->assertContains($column['probe_collation'], array('utf8_general_ci', 'utf8mb3_general_ci'), $name);
			unset($column['probe_collation'], $before[$name]['probe_collation']);
			$this->assertSame($before[$name], $column, $name);
		}

		$this->assertStringContainsString('Database Converted successfully', $page);
	}

	/**
	 * @param string $definition
	 * @param string $engine
	 * @param string $collation
	 * @param string[] $texts
	 */
	private function createNames($definition, $engine, $collation, array $texts)
	{
		$sql = e107::getDb();
		$sql->gen('CREATE TABLE `'.$this->ownNames.'` ('.$definition.') ENGINE='.$engine.' DEFAULT CHARSET='.strtok($collation, '_').' COLLATE='.$collation);

		foreach($texts as $n => $text)
		{
			$sql->gen('INSERT INTO `'.$this->ownNames."` (probe_text, probe_note) VALUES ('".$text."', 'row ".$n."')");
		}

		$this->assertSame($texts, $this->texts(), 'the table must hold the texts, or the conversion proves nothing');
	}

	/**
	 * @return string[]
	 */
	private function texts()
	{
		$sql = e107::getDb();
		$sql->gen('SELECT probe_text FROM `'.$this->ownNames.'` ORDER BY probe_note');

		return array_values(array_column($sql->rows(), 'probe_text'));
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
	 * @param string $table
	 * @return array[] each column's type, collation, nullability, default and comment, by name, in ordinal order
	 */
	private function columns($table)
	{
		$sql = e107::getDb();
		$sql->gen("SELECT COLUMN_NAME AS probe_name, COLUMN_TYPE AS probe_type, COLLATION_NAME AS probe_collation, IS_NULLABLE AS probe_null, COLUMN_DEFAULT AS probe_default, COLUMN_COMMENT AS probe_comment FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '".$sql->escape($table)."' ORDER BY ORDINAL_POSITION");

		return array_column($sql->rows(), null, 'probe_name');
	}

	/**
	 * @return string[]
	 */
	private function fixtures()
	{
		return array($this->neighbour, $this->other, $this->own, $this->ownNeighbour, $this->ownNames);
	}

	private function dropFixtures()
	{
		e107::getDb()->gen('DROP VIEW IF EXISTS `'.$this->ownView.'`');
		e107::getDb()->gen('DROP TABLE IF EXISTS `'.implode('`, `', $this->fixtures()).'`');
	}

	/**
	 * @param string $table
	 * @return string[] the table's default collation and its column's character set
	 */
	private function characterSets($table)
	{
		$sql = e107::getDb();
		$sql->gen("SELECT t.TABLE_COLLATION, c.CHARACTER_SET_NAME FROM information_schema.TABLES t JOIN information_schema.COLUMNS c ON c.TABLE_SCHEMA = t.TABLE_SCHEMA AND c.TABLE_NAME = t.TABLE_NAME WHERE t.TABLE_SCHEMA = DATABASE() AND t.TABLE_NAME = '".$sql->escape($table)."' AND c.COLUMN_NAME = 'probe_text'");
		$row = $sql->fetch();

		return $row ? array($row['TABLE_COLLATION'], $row['CHARACTER_SET_NAME']) : array();
	}
}
