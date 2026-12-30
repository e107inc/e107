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
class pluginTablesUpdateTest extends \Test\Unit
{
	/** @var string */
	private $folder;

	/** @var string[] */
	private $possible = array('aa_one', 'aa_two', 'aa_Three');

	/** @var int */
	private static $cases = 0;

	protected function _after()
	{
		e107::getPlugin()->install_plugin_xml($this->folder, 'uninstall');
		$this->deleteAppFile('e107_plugins/'.$this->folder.'/plugin.xml');
		$this->deleteAppFile('e107_plugins/'.$this->definitions());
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
	public static function updates()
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

		$this->upload('2.0', array('aa_one'), 100);
		e107::getPlugin()->install_plugin_xml($this->folder, 'upgrade');

		$check = $this->checkDefinitions();
		$check->compare($this->folder);

		self::assertStringContainsString('varchar(100)', $check->sqlFileTables[$this->folder]['data'][0]);
		self::assertEmpty($check->errors());
	}

	public function testAnUpdateWhoseTableIsRefusedIsNotRecorded()
	{
		$this->folder = 'aa_tables_'.(++self::$cases);
		$this->upload('1.0', array('aa_one'));
		e107::getPlugin()->install_plugin_xml($this->folder, 'install');

		$this->upload('2.0', array('aa_one', 'aa_two'));
		$this->writeAppFile('e107_plugins/'.$this->definitions(), str_replace('varchar', 'varchr', $this->readDefinitions()));

		self::assertFalse(e107::getPlugin()->install_plugin_xml($this->folder, 'upgrade'));
		self::assertSame('1.0', e107::getDb()->retrieve('plugin', 'plugin_version', "plugin_path='".$this->folder."'"));
		self::assertStringContainsString(MPREFIX.'aa_two', e107::getMessage()->render('default', E_MESSAGE_ERROR));
	}

	/**
	 * @return string
	 */
	private function readDefinitions()
	{
		return file_get_contents(e_PLUGIN.$this->definitions());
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
	 * @param int $length
	 */
	private function upload($version, $tables, $length = 50)
	{
		$this->writeAppFile('e107_plugins/'.$this->folder.'/plugin.xml', '<?xml version="1.0" encoding="utf-8"?>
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
			$sql .= 'CREATE TABLE '.$table." (\n`aa_id` int(10) unsigned NOT NULL AUTO_INCREMENT,\n`aa_name` varchar(".$length.") NOT NULL DEFAULT '',\nPRIMARY KEY (`aa_id`)\n) ENGINE=InnoDB;\n";
		}

		if($sql)
		{
			$this->writeAppFile('e107_plugins/'.$this->definitions(), '<?php exit; ?>'."\n".$sql);
		}

		e107::getPlug()->clearCache();
	}
}
