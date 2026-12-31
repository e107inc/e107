<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2018 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

use e107\Database\SqlFragment;
use e107\Reflection\ReflectionMethod;
use e107\Reflection\ReflectionProperty;

class db_verifyTest extends \Test\Unit
{
	/** @var string what the last {@see db_verifyTest::verifiedExtendedFields()} printed */
	private $verifiedPage = '';

	/** @var db_verify */
	private $dbv;

	protected function _before()
	{

		require_once(e_HANDLER . "db_verify_class.php");
		try
		{
			$this->dbv = $this->make('db_verify');
		}
		catch(Exception $e)
		{
			self::fail("Couldn't load db_verify object");
		}

		$this->dbv->__construct();
	}

	public function testItSettlesEngineAndCharsetForTheSchemaCore()
	{
		$this->assertInstanceOf('e107\\Database\\Schema\\Declared\\EngineCharsetResolverInterface', $this->dbv);

		$table = new \e107\Database\Schema\Declared\DeclaredTable('core', 'user', 'user_id int(10) unsigned NOT NULL AUTO_INCREMENT, PRIMARY KEY (user_id)', null, null);
		$intended = $this->dbv->resolve($table);

		$this->assertNotEmpty($intended['engine']);
		$this->assertNotEmpty($intended['charset']);
	}

	public function testGetFields()
	{

		$data = "table_id int(10) unsigned NOT NULL auto_increment,
  table_name varchar(100) NOT NULL default '',
  table_email varchar(100) NOT NULL default '',
  table_user int(10) unsigned NOT NULL default '0',
  table_title varchar(200) NOT NULL default '',
  table_category tinyint(3) unsigned NOT NULL default '0',
  table_json JSON NOT NULL,
  table_item text NOT NULL,
  table_datestamp int(10) unsigned NOT NULL default '0',
  table_ip varchar(45) NOT NULL default '',
  table_auth tinyint(3) unsigned NOT NULL default '0',
  table_file text NOT NULL,
  table_keywords  varchar(255) NOT NULL default '',
  table_description text,
  table_summary text,
  table_media text,
  table_email2 tinyint(3) unsigned NOT NULL default '0',
  table_email90 tinyint(3) unsigned NOT NULL default '0',
  e107_name varchar(100) NOT NULL default '',
  FULLTEXT (table_title),
  FULLTEXT (table_description),
  PRIMARY KEY  (table_id)";

		$expected = array(
			'table_id'          =>
				array(
					'type'       => 'INT',
					'value'      => '10',
					'attributes' => 'UNSIGNED',
					'null'       => 'NOT NULL',
					'default'    => 'AUTO_INCREMENT',
				),
			'table_name'        =>
				array(
					'type'       => 'VARCHAR',
					'value'      => '100',
					'attributes' => '',
					'null'       => 'NOT NULL',
					'default'    => 'DEFAULT \'\'',
				),
			'table_email'       =>
				array(
					'type'       => 'VARCHAR',
					'value'      => '100',
					'attributes' => '',
					'null'       => 'NOT NULL',
					'default'    => 'DEFAULT \'\'',
				),
			'table_user'        =>
				array(
					'type'       => 'INT',
					'value'      => '10',
					'attributes' => 'UNSIGNED',
					'null'       => 'NOT NULL',
					'default'    => 'DEFAULT \'0\'',
				),
			'table_title'       =>
				array(
					'type'       => 'VARCHAR',
					'value'      => '200',
					'attributes' => '',
					'null'       => 'NOT NULL',
					'default'    => 'DEFAULT \'\'',
				),
			'table_category'    =>
				array(
					'type'       => 'TINYINT',
					'value'      => '3',
					'attributes' => 'UNSIGNED',
					'null'       => 'NOT NULL',
					'default'    => 'DEFAULT \'0\'',
				),
			'table_json'        =>
				array(
					'type'       => 'JSON',
					'value'      => '',
					'attributes' => '',
					'null'       => 'NOT NULL',
					'default'    => '',
				),
			'table_item'        =>
				array(
					'type'       => 'TEXT',
					'value'      => '',
					'attributes' => '',
					'null'       => 'NOT NULL',
					'default'    => '',
				),
			'table_datestamp'   =>
				array(
					'type'       => 'INT',
					'value'      => '10',
					'attributes' => 'UNSIGNED',
					'null'       => 'NOT NULL',
					'default'    => 'DEFAULT \'0\'',
				),
			'table_ip'          =>
				array(
					'type'       => 'VARCHAR',
					'value'      => '45',
					'attributes' => '',
					'null'       => 'NOT NULL',
					'default'    => 'DEFAULT \'\'',
				),
			'table_auth'        =>
				array(
					'type'       => 'TINYINT',
					'value'      => '3',
					'attributes' => 'UNSIGNED',
					'null'       => 'NOT NULL',
					'default'    => 'DEFAULT \'0\'',
				),
			'table_file'        =>
				array(
					'type'       => 'TEXT',
					'value'      => '',
					'attributes' => '',
					'null'       => 'NOT NULL',
					'default'    => '',
				),
			'table_keywords'    =>
				array(
					'type'       => 'VARCHAR',
					'value'      => '255',
					'attributes' => '',
					'null'       => 'NOT NULL',
					'default'    => 'DEFAULT \'\'',
				),
			'table_description' =>
				array(
					'type'       => 'TEXT',
					'value'      => '',
					'attributes' => '',
					'null'       => '',
					'default'    => '',
				),
			'table_summary'     =>
				array(
					'type'       => 'TEXT',
					'value'      => '',
					'attributes' => '',
					'null'       => '',
					'default'    => '',
				),
			'table_media'       =>
				array(
					'type'       => 'TEXT',
					'value'      => '',
					'attributes' => '',
					'null'       => '',
					'default'    => '',
				),
			'table_email2'      =>
				array(
					'type'       => 'TINYINT',
					'value'      => '3',
					'attributes' => 'UNSIGNED',
					'null'       => 'NOT NULL',
					'default'    => 'DEFAULT \'0\'',
				),
			'table_email90'     =>
				array(
					'type'       => 'TINYINT',
					'value'      => '3',
					'attributes' => 'UNSIGNED',
					'null'       => 'NOT NULL',
					'default'    => 'DEFAULT \'0\'',
				),
			'e107_name'         =>
				array(
					'type'       => 'VARCHAR',
					'value'      => '100',
					'attributes' => '',
					'null'       => 'NOT NULL',
					'default'    => 'DEFAULT \'\'',
				),
		);

		$actual = $this->dbv->getFields($data);
		self::assertEquals($expected, $actual);


	}


	public function testGetIndex()
	{

		$data = "`schedule_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
			  `schedule_cust_id` int(11) NOT NULL,
			  `schedule_description` text NOT NULL,
			  `schedule_complete` int(1) unsigned NOT NULL DEFAULT 0,
			  PRIMARY KEY (`schedule_id`),
			  FULLTEXT (`schedule_description`),
			  UNIQUE KEY `schedule_cust_id` (`schedule_cust_id_key`),
			  KEY `schedule_invoice_id` (`schedule_invoice_id_key`)";

		$expected = array(
			'schedule_id'          =>
				array(
					'type'    => 'PRIMARY',
					'keyname' => 'schedule_id',
					'field'   => 'schedule_id',
				),
			'schedule_description' =>
				array(
					'type'    => 'FULLTEXT',
					'keyname' => 'schedule_description',
					'field'   => 'schedule_description',
				),
			'schedule_cust_id'     =>
				array(
					'type'    => 'UNIQUE',
					'keyname' => 'schedule_cust_id_key',
					'field'   => 'schedule_cust_id',
				),
			'schedule_invoice_id'  =>
				array(
					'type'    => '',
					'keyname' => 'schedule_invoice_id_key',
					'field'   => 'schedule_invoice_id',
				),
		);


		$result = $this->dbv->getIndex($data);
		self::assertEquals($expected, $result);
	}

	/**
	 * @see https://github.com/e107inc/e107/issues/5054
	 */
	public function testGetIndexOptionalLengthAndSortOrder()
	{

		$data = <<<EOF
`field1` int(10) unsigned NOT NULL AUTO_INCREMENT,
`field2` varchar(100) NOT NULL DEFAULT '',
`field3` varchar(100) NOT NULL DEFAULT '',
`field4` varchar(100) NOT NULL DEFAULT '',
KEY (`field1`),
INDEX `field2` (`field2` DESC),
KEY `field3` (`field3` (100) ASC),
INDEX `field4` (`field4` (100)),
EOF;

		$expected = array(
			'field1' =>
				array(
					'type'    => '',
					'keyname' => 'field1',
					'field'   => 'field1',
				),
			'field2' =>
				array(
					'type'    => '',
					'keyname' => 'field2',
					'field'   => 'field2',
				),
			'field3' =>
				array(
					'type'    => '',
					'keyname' => 'field3',
					'field'   => 'field3',
				),
			'field4' =>
				array(
					'type'    => '',
					'keyname' => 'field4',
					'field'   => 'field4',
				),
		);

		$result = $this->dbv->getIndex($data);
		self::assertEquals($expected, $result);
	}


	function testGetIndexCompositeKeys()
	{

		$data = <<<DATA
history_id int(10) unsigned NOT NULL auto_increment,
history_table varchar(64) NOT NULL default '',
history_pid varchar(64) NOT NULL default '',
history_record_id int(10) unsigned NOT NULL default '0',
history_action enum('delete','restore','update') NOT NULL,
history_data LONGTEXT DEFAULT NULL,
history_user_id int(10) unsigned NOT NULL default '0',
history_datestamp int(10) unsigned NOT NULL default '0',
history_restored int(10) unsigned NOT NULL default '0',
PRIMARY KEY (history_id),
KEY history_table_record (history_table, history_record_id),
KEY history_datestamp (history_datestamp)
DATA;

		$expected = array(
			'history_id'           =>
				array(
					'type'    => 'PRIMARY',
					'keyname' => 'history_id',
					'field'   => 'history_id',
				),
			'history_table_record' =>
				array(
					'type'    => '',
					'keyname' => 'history_table,history_record_id',
					'field'   => 'history_table_record',
				),
			'history_datestamp'    =>
				array(
					'type'    => '',
					'keyname' => 'history_datestamp',
					'field'   => 'history_datestamp',
				),
		);

		$actual = $this->dbv->getIndex($data);
		self::assertEquals($expected, $actual);

	}

	/**
	 * FIXME: This test has no assertions!
	 */

	public function testGetFixQuery()
	{

		$sqlFileData = "table_id int(10) unsigned NOT NULL auto_increment,
  table_name varchar(100) NOT NULL default '',
  table_email varchar(100) NOT NULL default '',
  table_user int(10) unsigned NOT NULL default '0',
  table_title varchar(200) NOT NULL default '',
  table_category tinyint(3) unsigned NOT NULL default '0',
  table_json JSON NOT NULL,
  table_item text NOT NULL,
  table_datestamp int(10) unsigned NOT NULL default '0',
  table_ip varchar(45) NOT NULL default '',
  table_auth tinyint(3) unsigned NOT NULL default '0',
  table_file text NOT NULL,
  table_keywords  varchar(255) NOT NULL default '',
  table_description text,
  table_summary text,
  table_media text,
  PRIMARY KEY  (table_id)
  UNIQUE KEY `table_email` (`table_email`),
  KEY `table_user` (`table_user`)
  ";

		$actual = $this->dbv->getFixQuery('alter', 'table', 'table_ip', $sqlFileData);
		$expected = "ALTER TABLE `e107_table` CHANGE `table_ip` `table_ip` VARCHAR(45)  NOT NULL DEFAULT ''";
		self::assertEquals($expected, $actual);


		$actual = $this->dbv->getFixQuery('insert', 'table', 'table_auth', $sqlFileData);
		$expected = "ALTER TABLE `e107_table` ADD `table_auth` TINYINT(3) UNSIGNED NOT NULL DEFAULT '0' AFTER table_ip";
		self::assertEquals($expected, $actual);

		$actual = $this->dbv->getFixQuery('insert', 'table', 'table_json', $sqlFileData);
		$expected = "ALTER TABLE `e107_table` ADD `table_json` JSON NOT NULL AFTER table_category";
		self::assertEquals($expected, $actual);

		$actual = $this->dbv->getFixQuery('index', 'table', 'table_email', $sqlFileData);
		$expected = 'ALTER TABLE `e107_table` ADD UNIQUE `table_email` (table_email);';
		self::assertEquals($expected, $actual);

		$actual = $this->dbv->getFixQuery('index', 'table', 'table_user', $sqlFileData);
		$expected = 'ALTER TABLE `e107_table` ADD INDEX `table_user` (table_user);';
		self::assertEquals($expected, $actual);

		$actual = $this->dbv->getFixQuery('create', 'table', 'table_user', $sqlFileData, 'InnoDB');
		$expected = 'CREATE TABLE `e107_table` (table_id int(10) unsigned NOT NULL auto_increment,
				  table_name varchar(100) NOT NULL default \'\',
				  table_email varchar(100) NOT NULL default \'\',
				  table_user int(10) unsigned NOT NULL default \'0\',
				  table_title varchar(200) NOT NULL default \'\',
				  table_category tinyint(3) unsigned NOT NULL default \'0\',
				  table_json JSON NOT NULL,
				  table_item text NOT NULL,
				  table_datestamp int(10) unsigned NOT NULL default \'0\',
				  table_ip varchar(45) NOT NULL default \'\',
				  table_auth tinyint(3) unsigned NOT NULL default \'0\',
				  table_file text NOT NULL,
				  table_keywords  varchar(255) NOT NULL default \'\',
				  table_description text,
				  table_summary text,
				  table_media text,
				  PRIMARY KEY  (table_id)
				  UNIQUE KEY `table_email` (`table_email`),
				  KEY `table_user` (`table_user`)
				  ) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE utf8mb4_general_ci;';

		$expected = str_replace("\t", "", $expected);
		$actual = str_replace("\t", "", $actual);

		self::assertEquals($expected, $actual);

		//
		//	echo $actual;


	}

	/**
	 * A derived FULLTEXT index (from an e_search config) is registered under the
	 * base table name, but the repair path receives the language-prefixed table
	 * name (lan_<language>_<base>). getFixQuery() must normalise to the base name
	 * so the derived definition is found and the full FULLTEXT clause is emitted,
	 * not a truncated "ALTER TABLE ... ADD " that MySQL rejects with error 1064.
	 *
	 * @see https://github.com/e107inc/e107/issues/5797
	 */
	public function testGetFixQueryDerivedFulltextIndexOnLanguageTable()
	{

		// Base "news" table as declared in the SQL file: the FULLTEXT index is
		// NOT declared inline here; it is derived from an e_search config.
		$sqlFileData = "news_id int(10) unsigned NOT NULL auto_increment,
  news_title varchar(200) NOT NULL default '',
  news_body text NOT NULL,
  PRIMARY KEY (news_id)";

		// Stand in for the e_search-derived FULLTEXT indexer; the fixture only
		// knows the base "news" table, so the language-prefixed name resolves
		// to nothing, mirroring production where no e_search config exists
		// under lan_dutch_news.
		require_once(__DIR__ . '/fixtures/FakeFulltextIndexerFixture.php');
		$fakeIndexer = new FakeFulltextIndexerFixture();

		// $this->dbv is a Codeception mock subclass, so reflect the declaring
		// class to reach the private property rather than the mock instance.
		$prop = new ReflectionProperty('db_verify', 'fulltextIndexer');
		$prop->setValue($this->dbv, $fakeIndexer);

		$actual = $this->dbv->getFixQuery('index', 'lan_dutch_news', 'ft_news_news_title', $sqlFileData);

		$expected = 'ALTER TABLE `e107_lan_dutch_news` ADD FULLTEXT `ft_news_news_title` (news_title);';
		self::assertEquals($expected, $actual);

		// Guard against a regression to the empty-ADD form (issue #5797).
		self::assertStringContainsString('FULLTEXT `ft_news_news_title` (news_title)', $actual);
		self::assertStringEndsNotWith('ADD ', $actual);
	}

	public function testToMysql()
	{

		$tests = array(
			0 =>
				array(
					'type'       => 'TINYINT',
					'value'      => '3',
					'attributes' => 'UNSIGNED',
					'null'       => 'NOT NULL',
					'default'    => 'DEFAULT \'0\'',
				),
			1 =>
				array(
					'type'       => 'JSON',
					'value'      => '',
					'attributes' => '',
					'null'       => 'NOT NULL',
					'default'    => '',
				),
		);


		$expected = array(
			"TINYINT(3) UNSIGNED NOT NULL DEFAULT '0'",
			"JSON NOT NULL",
		);


		foreach($tests as $k => $data)
		{
			$result = $this->dbv->toMysql($data);
			self::assertEquals($expected[$k], $result);

		}

		$indexTests = [
			0 => [
				'input' => array ( 'type' => '', 'keyname' => 'dblog_eventcode', 'field' => 'dblog_eventcode', ),
				'expected' => "INDEX `dblog_eventcode` (dblog_eventcode);"
				],
			1 => [
				'input' => 	array ( 'type' => '', 'keyname' => 'dblog_eventcode,dblog_title', 'field' => 'dblog_eventcode_title', ),
				'expected' => "INDEX `dblog_eventcode_title` (dblog_eventcode,dblog_title);"
				],
			2 => [
				'input' => 	array ( 'type' => '', 'keyname' => 'dblog_user_id', 'field' => 'dblog_user_id', ),
				'expected' => "INDEX `dblog_user_id` (dblog_user_id);"
				]
		];

		foreach($indexTests as $k => $data)
		{
			$result = $this->dbv->toMysql($data['input'], 'index');
			self::assertEquals($data['expected'], $result);
		}

	}

	public function testGetSqlFileTables()
	{

		$tests = array(


			'missing_index' =>
				"CREATE TABLE `e107_submitnews` (
				 `submitnews_id` int(10) unsigned NOT NULL,
				 `submitnews_name` varchar(100) NOT NULL DEFAULT '',
				 `submitnews_email` varchar(100) NOT NULL DEFAULT '',
				 `submitnews_title` varchar(200) NOT NULL DEFAULT '',
				 `submitnews_category` tinyint(3) unsigned NOT NULL DEFAULT '0',
				 `submitnews_item` text NOT NULL,
				 `submitnews_datestamp` int(10) unsigned NOT NULL DEFAULT '0',
				 `submitnews_ip` varchar(45) NOT NULL DEFAULT '',
				 `submitnews_auth` tinyint(3) unsigned NOT NULL DEFAULT '0',
				 `submitnews_file` text NOT NULL,
				 `submitnews_keywords` varchar(255) NOT NULL DEFAULT '',
				 `submitnews_description` text,
				 `submitnews_summary` text,
				 `submitnews_media` text,
				 `submitnews_user` int(10) unsigned NOT NULL DEFAULT '0'
				) ENGINE=MyISAM DEFAULT CHARSET=utf8;",


			'user_extended' =>
				"CREATE TABLE `e107_user_extended` (
				 `user_extended_id` int(10) unsigned NOT NULL DEFAULT '0',
				 `user_hidden_fields` text,
				 `user_country` varchar(255) DEFAULT NULL,
				 `user_szulido` date NOT NULL,
				 `user_tag` varchar(255) DEFAULT 'Tagsága nem él. (((',
				 `user_jegyzet` text,
				 `user_homepage` varchar(255) DEFAULT NULL,
				 `user_tagimappa` varchar(255) DEFAULT NULL,
				 `user_belepesi` varchar(255) DEFAULT 'Egyeztetés alatt',
				 `user_timezone` varchar(255) DEFAULT '+0',
				 PRIMARY KEY (`user_extended_id`)
				) ENGINE=MyISAM DEFAULT CHARSET=utf8;",

			'banlist' =>
				"CREATE TABLE `e107_banlist` (
					 `banlist_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
					 `banlist_ip` varchar(100) NOT NULL DEFAULT '',
					 `banlist_bantype` tinyint(3) NOT NULL DEFAULT '0',
					 `banlist_datestamp` int(10) unsigned NOT NULL DEFAULT '0',
					 `banlist_banexpires` int(10) unsigned NOT NULL DEFAULT '0',
					 `banlist_admin` smallint(5) unsigned NOT NULL DEFAULT '0',
					 `banlist_reason` tinytext NOT NULL,
					 `banlist_notes` tinytext NOT NULL,
					 PRIMARY KEY (`banlist_id`),
					 KEY `banlist_datestamp` (`banlist_datestamp`),
					 KEY `banlist_banexpires` (`banlist_banexpires`),
					 KEY `banlist_ip` (`banlist_ip`)
					) ENGINE=MyISAM AUTO_INCREMENT=182 DEFAULT CHARSET=utf8;",

			'test_json' =>
				"CREATE TABLE `e107_test_comment` (
					`eml_id` int(11) unsigned NOT NULL AUTO_INCREMENT,
					`eml_hash` varchar(20) NOT NULL,
					`eml_datestamp` int(11) unsigned NOT NULL,
					`eml_json` JSON NOT NULL,
					`eml_to` varchar(50) NOT NULL,
					PRIMARY KEY (`eml_id`),
					UNIQUE KEY `eml_hash` (`eml_hash`)
				  	) ENGINE=MyISAM DEFAULT CHARSET=utf8;",

			'test_comment' =>
				"CREATE TABLE `e107_test_comment` (
					`eml_id` int(11) unsigned NOT NULL AUTO_INCREMENT,
					`eml_hash` varchar(20) NOT NULL,
					`eml_datestamp` int(11) unsigned NOT NULL,
					`eml_from` varchar(50) NOT NULL COMMENT 'This is the from field',
					`eml_to` varchar(50) NOT NULL,
					PRIMARY KEY (`eml_id`),
					UNIQUE KEY `eml_hash` (`eml_hash`)
				  	) ENGINE=InnoDB DEFAULT CHARSET=utf8;",

			'multiple'       =>

				"CREATE TABLE e107_plugin (
					  plugin_id int(10) unsigned NOT NULL auto_increment,
					  plugin_name varchar(100) NOT NULL default '',
					  plugin_version varchar(10) NOT NULL default '',
					  plugin_path varchar(100) NOT NULL default '',
					  plugin_installflag tinyint(1) unsigned NOT NULL default '0',
					  plugin_addons text NOT NULL,
					  plugin_category varchar(100) NOT NULL default '',
					  PRIMARY KEY  (plugin_id),
					  UNIQUE KEY plugin_path (plugin_path)
					) ENGINE=MyISAM;					
					CREATE TABLE e107_rate (
					  rate_id int(10) unsigned NOT NULL auto_increment,
					  rate_table varchar(100) NOT NULL default '',
					  rate_itemid int(10) unsigned NOT NULL default '0',
					  rate_rating int(10) unsigned NOT NULL default '0',
					  rate_votes int(10) unsigned NOT NULL default '0',
					  rate_voters text NOT NULL,
					  rate_up int(10) unsigned NOT NULL default '0',
					  rate_down int(10) unsigned NOT NULL default '0',
					  PRIMARY KEY  (rate_id)
					) ENGINE=MyISAM;
							
				",
			'syntax_variant' =>
				"CREATE TABLE e107_test (
				 `test_id` int(10) unsigned NOT NULL,
				 `test_name` varchar(100) not null default '',

				 `test_summary` text,

				) ENGINE = MYISAM;",

		);

		$expected = array(

			'missing_index' => array(
				'tables' =>
					array(
						0 => 'submitnews',
					),
				'data'   =>
					array(
						0 => '`submitnews_id` int(10) unsigned NOT NULL,
					 `submitnews_name` varchar(100) NOT NULL DEFAULT \'\',
					 `submitnews_email` varchar(100) NOT NULL DEFAULT \'\',
					 `submitnews_title` varchar(200) NOT NULL DEFAULT \'\',
					 `submitnews_category` tinyint(3) unsigned NOT NULL DEFAULT \'0\',
					 `submitnews_item` text NOT NULL,
					 `submitnews_datestamp` int(10) unsigned NOT NULL DEFAULT \'0\',
					 `submitnews_ip` varchar(45) NOT NULL DEFAULT \'\',
					 `submitnews_auth` tinyint(3) unsigned NOT NULL DEFAULT \'0\',
					 `submitnews_file` text NOT NULL,
					 `submitnews_keywords` varchar(255) NOT NULL DEFAULT \'\',
					 `submitnews_description` text,
					 `submitnews_summary` text,
					 `submitnews_media` text,
					 `submitnews_user` int(10) unsigned NOT NULL DEFAULT \'0\'',
					),
				'engine' =>
					array(
						0 => 'MyISAM',
					),
			),


			'user_extended' => array(
				'tables' =>
					array(
						0 => 'user_extended',
					),
				'data'   =>
					array(
						0 => '`user_extended_id` int(10) unsigned NOT NULL DEFAULT \'0\',
								 `user_hidden_fields` text,
								 `user_country` varchar(255) DEFAULT NULL,
								 `user_szulido` date NOT NULL,
								 `user_tag` varchar(255) DEFAULT \'Tagsága nem él. (((\',
								 `user_jegyzet` text,
								 `user_homepage` varchar(255) DEFAULT NULL,
								 `user_tagimappa` varchar(255) DEFAULT NULL,
								 `user_belepesi` varchar(255) DEFAULT \'Egyeztetés alatt\',
								 `user_timezone` varchar(255) DEFAULT \'+0\',
								 PRIMARY KEY (`user_extended_id`)',
					),
				'engine' =>
					array(
						0 => 'MyISAM',
					),
			),

			'banlist' => array(
				'tables' =>
					array(
						0 => 'banlist',
					),
				'data'   =>
					array(
						0 => '`banlist_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
									 `banlist_ip` varchar(100) NOT NULL DEFAULT \'\',
									 `banlist_bantype` tinyint(3) NOT NULL DEFAULT \'0\',
									 `banlist_datestamp` int(10) unsigned NOT NULL DEFAULT \'0\',
									 `banlist_banexpires` int(10) unsigned NOT NULL DEFAULT \'0\',
									 `banlist_admin` smallint(5) unsigned NOT NULL DEFAULT \'0\',
									 `banlist_reason` tinytext NOT NULL,
									 `banlist_notes` tinytext NOT NULL,
									 PRIMARY KEY (`banlist_id`),
									 KEY `banlist_datestamp` (`banlist_datestamp`),
									 KEY `banlist_banexpires` (`banlist_banexpires`),
									 KEY `banlist_ip` (`banlist_ip`)',
					),
				'engine' =>
					array(
						0 => 'MyISAM',
					),
			),


			'test_json' => array(
				'tables' =>
					array(
						0 => 'test_comment',
					),
				'data'   =>
					array(
						0 => '`eml_id` int(11) unsigned NOT NULL AUTO_INCREMENT,
				`eml_hash` varchar(20) NOT NULL,
				`eml_datestamp` int(11) unsigned NOT NULL,
				`eml_json` JSON NOT NULL,
				`eml_to` varchar(50) NOT NULL,
				PRIMARY KEY (`eml_id`),
				UNIQUE KEY `eml_hash` (`eml_hash`)',
					),
				'engine' =>
					array(
						0 => 'MyISAM',
					),
			),

			'test_comment' => array(
				'tables' =>
					array(
						0 => 'test_comment',
					),
				'data'   =>
					array(
						0 => '`eml_id` int(11) unsigned NOT NULL AUTO_INCREMENT,
								`eml_hash` varchar(20) NOT NULL,
									`eml_datestamp` int(11) unsigned NOT NULL,
									`eml_from` varchar(50) NOT NULL COMMENT \'This is the from field\',
									`eml_to` varchar(50) NOT NULL,
									PRIMARY KEY (`eml_id`),
									UNIQUE KEY `eml_hash` (`eml_hash`)',
					),
				'engine' =>
					array(
						0 => 'InnoDB',
					),
			),

			'multiple' =>
				array(
					'tables' =>
						array(
							0 => 'plugin',
							1 => 'rate',
						),
					'data'   =>
						array(
							0 => 'plugin_id int(10) unsigned NOT NULL auto_increment,
										  plugin_name varchar(100) NOT NULL default \'\',
										  plugin_version varchar(10) NOT NULL default \'\',
										  plugin_path varchar(100) NOT NULL default \'\',
										  plugin_installflag tinyint(1) unsigned NOT NULL default \'0\',
										  plugin_addons text NOT NULL,
										  plugin_category varchar(100) NOT NULL default \'\',
										  PRIMARY KEY  (plugin_id),
										  UNIQUE KEY plugin_path (plugin_path)',
							1 => 'rate_id int(10) unsigned NOT NULL auto_increment,
										  rate_table varchar(100) NOT NULL default \'\',
										  rate_itemid int(10) unsigned NOT NULL default \'0\',
										  rate_rating int(10) unsigned NOT NULL default \'0\',
										  rate_votes int(10) unsigned NOT NULL default \'0\',
										  rate_voters text NOT NULL,
										  rate_up int(10) unsigned NOT NULL default \'0\',
										  rate_down int(10) unsigned NOT NULL default \'0\',
										  PRIMARY KEY  (rate_id)',
						),
					'engine' =>
						array(
							0 => 'MyISAM',
							1 => 'MyISAM',
						),
				),

			'syntax_variant' => array(
				'tables' =>
					array(
						0 => 'test',
					),
				'data'   =>
					array(
						0 => '`test_id` int(10) unsigned NOT NULL,
				 `test_name` varchar(100) not null default \'\',

				 `test_summary` text,',
					),
				'engine' =>
					array(
						0 => 'MyISAM',
					),
			),
		);


		foreach($tests as $table => $sql)
		{

			$actual = $this->dbv->getSqlFileTables($sql);

			self::assertEquals($expected[$table]['tables'], $actual['tables'], "Table " . $table . " could not be parsed.");

			foreach($expected[$table]['data'] as $k => $data)
			{
				$data = str_replace("\t", '', $data);
				self::assertEquals($data, $actual['data'][$k], "Table " . $table . "['data'][" . $k . "] did not match.");
			}

			self::assertEquals($expected[$table]['engine'], $actual['engine'], "Test Key: '" . $table . "' failed on 'engine'");

		}

	}

	/**
     * @param string $file
     * @param string $sql
     */
    private function prepareResults($file, $sql)
	{

		$fileData = array();
		$sqlData = array();

		$fileData['field'] = $this->dbv->getFields($file);
		$sqlData['field'] = $this->dbv->getFields($sql);

		$fileData['index'] = $this->dbv->getIndex($file);
		$sqlData['index'] = $this->dbv->getIndex($sql);

		$fileData['engine'] = $this->dbv->getIntendedStorageEngine("InnoDB");
		$sqlData['engine'] = $this->dbv->getCanonicalStorageEngine("InnoDB");

		$fileData['charset'] = $this->dbv->getIntendedCharset("utf8mb4");
		$sqlData['charset'] = $this->dbv->getCanonicalCharset("utf8mb4");


		return ['fileData' => $fileData, 'sqlData' => $sqlData];

	}

	public function testPrepareResults()
	{


		$sql = "`schedule_id` int(10) unsigned NOT NULL auto_increment,
				`schedule_user_id`  int(11) NOT NULL,
				`schedule_invoice_id` int(11) NOT NULL,
				`schedule_name`  varchar(50) NOT NULL default '',
				`schedule_location`  varchar(50) NOT NULL default '',
				`schedule_data` LONGTEXT DEFAULT NULL,
				`schedule_results` text NOT NULL,
				PRIMARY KEY  (`schedule_id`);";

		$file = "`schedule_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
			  `schedule_user_id` int(11) NOT NULL,
			  `schedule_invoice_id` int(11) NOT NULL,
			  `schedule_name` varchar(100) NOT NULL DEFAULT '',
			  `schedule_location` varchar(50) NOT NULL DEFAULT '',
			  `schedule_begin_date` int(11) NOT NULL,
			  `schedule_data` JSON DEFAULT NULL,
			  `schedule_results` text NOT NULL,
			  PRIMARY KEY (`schedule_id`),
			  UNIQUE KEY `schedule_user_id` (`schedule_user_id`),
			  FULLTEXT (`schedule_name`),
			  KEY `schedule_invoice_id` (`schedule_invoice_id`)
            ";

		$result = $this->prepareResults($file, $sql);

		$this->dbv->prepareResults('schedule', 'myplugin', $result['sqlData'], $result['fileData']);

		$resultFields = $this->dbv->getResults();
		$expected = array(
			'schedule' =>
				array(
					'schedule_id'         =>
						array(
							'_status' => 'ok',
						),
					'schedule_user_id'    =>
						array(
							'_status' => 'ok',
						),
					'schedule_invoice_id' =>
						array(
							'_status' => 'ok',
						),
					'schedule_name'       =>
						array(
							'_status'  => 'mismatch',
							'_diff'    =>
								array(
									'value' => '100',
								),
							'_valid'   =>
								array(
									'type'       => 'VARCHAR',
									'value'      => '100',
									'attributes' => '',
									'null'       => 'NOT NULL',
									'default'    => 'DEFAULT \'\'',
								),
							'_invalid' =>
								array(
									'type'       => 'VARCHAR',
									'value'      => '50',
									'attributes' => '',
									'null'       => 'NOT NULL',
									'default'    => 'DEFAULT \'\'',
								),
							'_file'    => 'myplugin',
						),
					'schedule_location'   =>
						array(
							'_status' => 'ok',
						),
					'schedule_begin_date' =>
						array(
							'_status' => 'missing_field',
							'_valid'  =>
								array(
									'type'       => 'INT',
									'value'      => '11',
									'attributes' => '',
									'null'       => 'NOT NULL',
									'default'    => '',
								),
							'_file'   => 'myplugin',
						),
					'schedule_data'       =>
						array(
							'_status' => 'ok',
						),
					'schedule_results'    =>
						array(
							'_status' => 'ok',
						),
				),
		);


		self::assertEquals($expected, $resultFields);


		$resultIndices = $this->dbv->getResults('indices');
		$expected = array(
			'schedule' =>
				array(
					'schedule_id'         =>
						array(
							'_status' => 'ok',
						),
					'schedule_user_id'    =>
						array(
							'_status' => 'missing_index',
							'_valid'  =>
								array(
									'type'    => 'UNIQUE',
									'keyname' => 'schedule_user_id',
									'field'   => 'schedule_user_id',
								),
							'_file'   => 'myplugin',
						),
					'schedule_invoice_id' =>
						array(
							'_status' => 'missing_index',
							'_valid'  =>
								array(
									'type'    => '',
									'keyname' => 'schedule_invoice_id',
									'field'   => 'schedule_invoice_id',
								),
							'_file'   => 'myplugin',
						),
					'schedule_name'       =>
						array(
							'_status' => 'missing_index',
							'_valid'  =>
								array(
									'type'    => 'FULLTEXT',
									'keyname' => 'schedule_name',
									'field'   => 'schedule_name',
								),
							'_file'   => 'myplugin',
						),
				),
		);

		self::assertEquals($expected, $resultIndices);

		$result['fileData']['charset'] = "utf8mb4";
		$result['sqlData']['charset'] = "utf8";

		$result = $this->dbv->prepareResults('schedule', 'myplugin', $result['sqlData'], $result['fileData']);
		$resultFields = $this->dbv->getErrors();
		$expected = array(
			'schedule' =>
				array(
					'_status'    => 8,
					'_file'      => 'myplugin',
					'_valid_8'   => 'utf8mb4',
					'_invalid_8' => 'utf8',
				),
		);
		self::assertSame($expected, $resultFields);
		self::assertSame(1, $this->dbv->errors());

	}

	public function testSyntaxCheck()
	{

		$file = "`affiliate_id` int(10) unsigned NOT NULL auto_increment,
		  `affiliate_code` varchar(10) NOT NULL DEFAULT '',
		  `affiliate_name` varchar(30) NOT NULL DEFAULT '',
		  'affiliate_email` varchar(50) NOT NULL DEFAULT '',
		  'affiliate_phone` varchar(16) NOT NULL DEFAULT '',
		  `affiliate_sef` varchar(30) NOT NULL DEFAULT '',
		  `affiliate_schema` varchar(30) NOT NULL DEFAULT '',
		  `affiliate_cust_id` int(11) NOT NULL,
		  `affiliate_user_id` int(11) NOT NULL,
		  `affiliate_date` int(11) NOT NULL,
		  `affiliate_discount` DECIMAL(6,2) NOT NULL DEFAULT '0.00',
		  `affiliate_expires` int(11) NOT NULL,
		  `affiliate_earned` int(6) NOT NULL,
		  `affiliate_spent` int(6) NOT NULL,
		  `affiliate_balance` int(6) NOT NULL,
		  `affiliate_history` text,
		  `affiliate_assignee` INT(3) NOT NULL DEFAULT 0,
		  PRIMARY KEY  (`affiliate_id`),
		  UNIQUE KEY `affiliate_code` (`affiliate_code`)";


		$result = $this->dbv->hasSyntaxIssue($file);


		var_export($result);

	}

	public function testGetCanonicalStorageEngine()
	{

		$input = "InnoDB";

		$output = $this->dbv->getCanonicalStorageEngine($input);

		self::assertEquals($input, $output);
	}

	public function testGetCanonicalStorageEngineUnknownStorageEngine()
	{

		$this->expectException(UnexpectedValueException::class);

		$this->dbv->getCanonicalStorageEngine("FakeEngine");
	}

	public function testGetCanonicalCharsetUtf8Alias()
	{

		$input = "utf8";
		$expected = "utf8mb4";

		$output = $this->dbv->getCanonicalCharset($input);

		self::assertEquals($expected, $output);
	}

	public function testGetCanonicalCharsetOther()
	{

		$inputs = ["latin1", "utf8mb3", "utf8mb4"];

		foreach($inputs as $input)
		{
			$output = $this->dbv->getCanonicalCharset($input);

			self::assertEquals($input, $output);
		}
	}

	public function testGetIntendedStorageEngine()
	{

		$output = $this->dbv->getIntendedStorageEngine("MyISAM");
		self::assertEquals("InnoDB", $output);

		$output = $this->dbv->getIntendedStorageEngine("MYISAM");
		self::assertEquals("InnoDB", $output);

		$output = $this->dbv->getIntendedStorageEngine("InnoDB");
		self::assertEquals("InnoDB", $output);

		$output = $this->dbv->getIntendedStorageEngine("INNODB");
		self::assertEquals("InnoDB", $output);

		$output = $this->dbv->getIntendedStorageEngine("Aria");
		self::assertContains($output, ["Aria", "Maria", "MyISAM"]);

		$output = $this->dbv->getIntendedStorageEngine("MEMORY");
		self::assertEquals("MEMORY", $output);
	}

	/**
	 * The capability probes have to reach the real server. If they silently
	 * answered "modern" for everything, every fallback below would go untaken
	 * and the only symptom would be an install failing on an old server.
	 */
	public function testServerCapabilityProbesReachTheServer()
	{

		$innodb = $this->dbv->maxIndexKeyBytes('InnoDB');
		self::assertContains($innodb, array(767, 3072),
			"InnoDB key limit must be one of the two values MySQL actually uses");

		self::assertEquals(1000, $this->dbv->maxIndexKeyBytes('MyISAM'));

		// MyISAM has always had FULLTEXT; whether InnoDB does is the question,
		// and either answer is legitimate depending on the server under test.
		self::assertTrue($this->dbv->engineSupportsFulltext('MyISAM'));
		self::assertIsBool($this->dbv->innodbSupportsFulltext());
		self::assertSame(
			$this->dbv->innodbSupportsFulltext(),
			$this->dbv->engineSupportsFulltext('InnoDB')
		);

		// Every server in the matrix that can carry a 3072-byte index also has
		// InnoDB FULLTEXT, so a large prefix implies the newer engine.
		if($innodb === 3072)
		{
			self::assertTrue($this->dbv->innodbSupportsFulltext(),
				"a server with large index prefixes is well past MySQL 5.6");
		}
	}

	public function testDeriveTableRequirements()
	{

		$fields = $this->dbv->getFields(
			"forum_id int(10) unsigned NOT NULL auto_increment,
  forum_name varchar(250) NOT NULL default '',
  forum_sef varchar(250) default NULL,
  forum_description text,
"
		);

		$plain = $this->dbv->deriveTableRequirements($fields, $this->dbv->getIndex(
			"PRIMARY KEY  (`forum_id`),
  UNIQUE KEY `forum_sef` (`forum_sef`),
"
		));
		self::assertFalse($plain['needsFulltext']);
		self::assertEquals(250, $plain['widestIndexChars'],
			"the unique key over varchar(250) is the widest, and it is what trips error 1071");

		$ft = $this->dbv->deriveTableRequirements($fields, $this->dbv->getIndex(
			"PRIMARY KEY  (`forum_id`),
  FULLTEXT (`forum_name`),
"
		));
		self::assertTrue($ft['needsFulltext']);
		self::assertEquals(0, $ft['widestIndexChars'],
			"a FULLTEXT index is not held to the key-length limit, so it adds no width");

		// An int-only index costs nothing that a character set could change.
		$ints = $this->dbv->deriveTableRequirements($fields, $this->dbv->getIndex(
			"PRIMARY KEY  (`forum_id`),
"
		));
		self::assertEquals(0, $ints['widestIndexChars']);
	}

	/**
	 * A table needing FULLTEXT must not be put on an engine that has none here.
	 */
	public function testGetIntendedStorageEngineHonoursAFulltextRequirement()
	{

		$needsFulltext = array('needsFulltext' => true);

		$engine = $this->dbv->getIntendedStorageEngine("InnoDB", $needsFulltext);
		self::assertTrue($this->dbv->engineSupportsFulltext($engine),
			"chosen engine must be able to carry the FULLTEXT index the table declares");

		$engine = $this->dbv->getIntendedStorageEngine("MyISAM", $needsFulltext);
		self::assertTrue($this->dbv->engineSupportsFulltext($engine));

		// Without the requirement the preferred engine still wins, whether or
		// not it could carry a FULLTEXT index.
		self::assertEquals("InnoDB", $this->dbv->getIntendedStorageEngine("InnoDB"));
		self::assertEquals("InnoDB", $this->dbv->getIntendedStorageEngine("MyISAM"));
	}

	/**
	 * varchar(250) unique needs 1000 bytes at utf8mb4 and 750 at utf8, so on a
	 * 767-byte server the table has to step down to keep the index.
	 */
	public function testGetIntendedCharsetNarrowsOnlyWhenTheIndexWouldNotFit()
	{

		$wide = array('widestIndexChars' => 250, 'engine' => 'InnoDB');
		$expected = ($this->dbv->maxIndexKeyBytes('InnoDB') >= 1000) ? 'utf8mb4' : 'utf8';
		self::assertEquals($expected, $this->dbv->getIntendedCharset('utf8mb4', $wide));

		// Comfortably inside every limit, so never narrowed.
		$narrow = array('widestIndexChars' => 100, 'engine' => 'InnoDB');
		self::assertEquals('utf8mb4', $this->dbv->getIntendedCharset('utf8mb4', $narrow));

		// No index width means nothing to measure against.
		self::assertEquals('utf8mb4', $this->dbv->getIntendedCharset('utf8mb4', array()));

		// A character set that was never utf8mb4 is left alone; narrowing only
		// ever steps down from the preferred one.
		self::assertEquals('latin1', $this->dbv->getIntendedCharset('latin1', $wide));

		// MyISAM's 1000-byte limit fits varchar(250) at utf8mb4 exactly.
		$myisam = array('widestIndexChars' => 250, 'engine' => 'MyISAM');
		self::assertEquals('utf8mb4', $this->dbv->getIntendedCharset('utf8mb4', $myisam));
	}

	public function testGetIntendedCharset()
	{

		$output = $this->dbv->getIntendedCharset("");
		self::assertEquals("utf8mb4", $output);

		$output = $this->dbv->getIntendedCharset();
		self::assertEquals("utf8mb4", $output);

		$output = $this->dbv->getIntendedCharset("utf8");
		self::assertEquals("utf8mb4", $output);

		$output = $this->dbv->getIntendedCharset("utf8mb3");
		self::assertEquals("utf8mb3", $output);

		$output = $this->dbv->getIntendedCharset("latin1");
		self::assertEquals("latin1", $output);
	}

	/**
	 * A 'convert' whose engine and character set already match has no clause to
	 * add, so getFixQuery() hands back the empty string it started with. That is
	 * correct; what mattered is that runFix() used to hand it straight to PDO,
	 * where an empty statement is a ValueError, not a PDOException, and so took
	 * the whole request down instead of being reported.
	 *
	 * @see https://github.com/e107inc/e107/discussions/5904
	 */
	public function testGetFixQueryReturnsNothingForAConvertWithNothingToChange()
	{

		$live = $this->dbv->getSqlFileTables($this->dbv->getSqlData('user'));

		self::assertNotEmpty($live['engine'][0],
			'precondition: the user table has to be readable to compare against');

		$actual = $this->dbv->getFixQuery(
			'convert',
			'user',
			'all',
			'',
			$live['engine'][0],
			$live['charset'][0]
		);

		self::assertSame('', $actual,
			'nothing differs, so there is no statement to build');
	}

	/**
	 * compare() decides whether a table is wrong and runFix() decides what to
	 * change it to. Both have to reach the same engine and character set, or
	 * compare() queues a 'convert' that getFixQuery() then cannot build.
	 *
	 * The order is the part that goes wrong when this is spelled out twice: the
	 * engine sets the index key limit, and the key limit is what narrows the
	 * character set, so the engine has to be settled first and fed back in.
	 * Asking for the character set without the table's requirements skips the
	 * narrowing entirely and answers something compare() never would.
	 */
	public function testIntendedEngineAndCharsetNarrowsUsingTheEngineItJustChose()
	{

		$method = new ReflectionMethod('db_verify', 'intendedEngineAndCharset');

		$fields = $this->dbv->getFields(
			"forum_id int(10) unsigned NOT NULL auto_increment,
  forum_sef varchar(250) default NULL,
"
		);

		// A unique key over varchar(250) needs 1000 bytes at four bytes per
		// character, which is exactly MyISAM's limit and over InnoDB's older one.
		$indexes = $this->dbv->getIndex(
			"PRIMARY KEY  (`forum_id`),
  UNIQUE KEY `forum_sef` (`forum_sef`),
"
		);

		$intended = $method->invoke($this->dbv, $fields, $indexes, 'MyISAM', 'utf8mb4');

		self::assertArrayHasKey('engine', $intended);
		self::assertArrayHasKey('charset', $intended);

		$expected = $this->dbv->getIntendedCharset('utf8mb4', array(
			'widestIndexChars' => 250,
			'engine'           => $intended['engine'],
		));

		self::assertSame($expected, $intended['charset'],
			'the character set has to be settled against the engine that was just chosen');

		// And the thing that actually broke: asking without the requirements
		// gives a different answer whenever narrowing applies.
		if($expected !== 'utf8mb4')
		{
			self::assertNotSame($this->dbv->getIntendedCharset('utf8mb4'), $intended['charset'],
				'dropping the requirements is what made the two passes disagree');
		}
	}

	/**
	 * runFix() reads the top level of fixList as an SQL file name, so a
	 * whole-table fix filed under the table's own name resolves to nothing and
	 * is skipped. It only ever appeared to work for the handful of tables that
	 * share a name with the file that declares them, `core` among them.
	 *
	 * @see https://github.com/e107inc/e107/discussions/5904
	 */
	public function testAWholeTableFixIsFiledUnderTheSqlFileThatDeclaredIt()
	{

		$sql = e107::getDb();

		$sql->execute('SHOW TABLE STATUS WHERE Name = "' . MPREFIX . 'core_media"');
		$before = $sql->fetch('assoc');
		self::assertNotEmpty($before['Collation'],
			'precondition: core_media has to exist to be broken and put back');

		$sql->execute('ALTER TABLE `#core_media` CONVERT TO CHARACTER SET latin1 COLLATE latin1_swedish_ci');

		$this->dbv->__construct();
		$this->dbv->compare('core');
		$this->dbv->compileResults();
		$fixList = $this->dbv->fixList;

		$charset = (string) substr($before['Collation'], 0, strpos($before['Collation'], '_'));
		$sql->execute('ALTER TABLE `#core_media` CONVERT TO CHARACTER SET ' . $charset .
			' COLLATE ' . $before['Collation']);

		self::assertArrayNotHasKey('core_media', $fixList,
			'core_media is a table, not an SQL file, and runFix() looks this key up in sqlFileTables');

		self::assertArrayHasKey('core_media', $fixList['core'],
			'precondition: the character set change has to have been noticed at all');
		self::assertContains('convert', $fixList['core']['core_media']['all']);
	}


	public function testRunFix()
	{

		self::markTestSkipped('Inconsistent behavior');

		$sql = e107::getDb();

		if(!e107::isInstalled('rss_menu'))
		{
			e107::getPlugin()->install('rss_menu');
		}

		// Prepare table.
		$sql->gen('ALTER TABLE `#rss` CONVERT TO CHARACTER SET utf8 COLLATE utf8_general_ci;');
		$sql->gen('SHOW TABLE STATUS WHERE Name = "' . MPREFIX . 'rss"');
		$row = $sql->fetch('assoc');

		if(isset($row['Collation'])) // TODO Get Working on all.
		{
			self::assertStringNotContainsString('utf8mb4', $row['Collation']);
		}

		// Fix table.
		$this->dbv->init(true);
		$this->dbv->compare('rss');
		$this->dbv->compileResults();
		$this->dbv->runFix();


		// validate table.
		$sql->gen('SHOW TABLE STATUS WHERE Name = "' . MPREFIX . 'rss"');
		$row = $sql->fetch('assoc');

		if(isset($row['Collation'])) // TODO Get Working on all.
		{
			self::assertStringContainsString('utf8mb4_general_ci', $row['Collation']);
		}


	}

	/**
	 * innodb_large_prefix decides the key limit only on servers that still act on it. MariaDB 10.3 to 10.5
	 * list it as a no-op that reads back empty, or OFF when a configuration sets it, and build 3072-byte keys
	 * regardless; reading that as 767 narrowed every wide-keyed table to utf8 (discussion #6091).
	 *
	 * @dataProvider serverCapabilityProvider
	 */
	public function testMaxIndexKeyBytesTrustsInnodbLargePrefixOnlyWhereItActs($version, $largePrefix, $expected)
	{

		$this->givenServerCapabilities($version, $largePrefix);

		self::assertSame($expected, $this->dbv->maxIndexKeyBytes('InnoDB'));
		self::assertSame(1000, $this->dbv->maxIndexKeyBytes('MyISAM'));
	}

	public function serverCapabilityProvider()
	{

		return array(
			'mariadb 10.1 default'  => array('10.1.48-MariaDB', 'OFF', 767),
			'mariadb 10.2 set off'  => array('10.2.44-MariaDB', 'OFF', 767),
			'mariadb 10.2 default'  => array('10.2.44-MariaDB', 'ON', 3072),
			'mariadb 10.3 default'  => array('10.3.39-MariaDB', '', 3072),
			'mariadb 10.3 set off'  => array('10.3.39-MariaDB', 'OFF', 3072),
			'mariadb 10.5 set off'  => array('10.5.29-MariaDB', 'OFF', 3072),
			'mariadb 10.6'          => array('10.6.28-MariaDB', null, 3072),
			'mysql 5.6 default'     => array('5.6.51', 'OFF', 767),
			'mysql 5.7 default'     => array('5.7.44', 'ON', 3072),
			'mysql 5.7 set off'     => array('5.7.44', 'OFF', 767),
			'mysql 8.0'             => array('8.0.46', null, 3072),
			'unreadable version'    => array('', 'OFF', 3072),
		);
	}

	/**
	 * A table that already stands at utf8mb4 is never narrowed, whatever the probe says: the server built it
	 * with these keys, so they fit. Narrowing is for a table that has yet to be created.
	 */
	public function testGetIntendedCharsetKeepsTheCharsetALiveTableAlreadyStandsAt()
	{

		$this->givenServerCapabilities('10.1.48-MariaDB', 'OFF');
		$wide = array('widestIndexChars' => 255, 'engine' => 'InnoDB');

		self::assertSame('utf8', $this->dbv->getIntendedCharset('utf8mb4', $wide));
		self::assertSame('utf8mb4', $this->dbv->getIntendedCharset('utf8mb4', $wide + array('existingCharset' => 'utf8mb4')));
		self::assertSame('utf8', $this->dbv->getIntendedCharset('utf8mb4', $wide + array('existingCharset' => 'utf8')));
		self::assertSame('utf8', $this->dbv->getIntendedCharset('utf8mb4', $wide + array('existingCharset' => 'latin1')));
	}

	/**
	 * The proof is the live table's indexed character columns, not its default collation: Check charset sets
	 * the default with one ALTER that touches no column, so a half-converted table on a 767-byte server reads
	 * utf8mb4 at the table and utf8 at the key.
	 *
	 * @dataProvider liveTableProvider
	 */
	public function testResolveReadsTheLiveKeysBeforeNarrowing($engine, $tableCharset, $columnCharset, $keyWidth, $expected)
	{

		$this->givenServerCapabilities('10.1.48-MariaDB', 'OFF');

		$table = new \e107\Database\Schema\Declared\DeclaredTable(
			'forum',
			'forum',
			"forum_id int(10) unsigned NOT NULL auto_increment,\n  forum_sef varchar(250) default NULL,\n  PRIMARY KEY (forum_id),\n  UNIQUE KEY forum_sef (forum_sef)",
			'InnoDB',
			'utf8mb4'
		);

		$live = new \e107\Database\Schema\Introspect\TableSchema(
			MPREFIX . 'forum',
			$engine,
			$tableCharset,
			$tableCharset . '_general_ci',
			array(
				new \e107\Database\Schema\Introspect\ColumnSchema('forum_id', 'int(10) unsigned', false, null, 'auto_increment', null, null, '', 1),
				new \e107\Database\Schema\Introspect\ColumnSchema('forum_sef', 'varchar(' . $keyWidth . ')', true, null, '', $columnCharset, null, '', 2),
			),
			array(
				new \e107\Database\Schema\Introspect\IndexSchema('PRIMARY', \e107\Database\Schema\Introspect\IndexSchema::KIND_PRIMARY, array(new \e107\Database\Schema\Introspect\IndexPart('forum_id', null, 'A'))),
				new \e107\Database\Schema\Introspect\IndexSchema('forum_sef', \e107\Database\Schema\Introspect\IndexSchema::KIND_UNIQUE, array(new \e107\Database\Schema\Introspect\IndexPart('forum_sef', null, 'A'))),
			)
		);

		$declaredOnly = $this->dbv->resolve($table);
		$againstLive = $this->dbv->resolve($table, $live);

		self::assertSame('utf8', $declaredOnly['charset']);
		self::assertSame($expected, $againstLive['charset']);
	}

	public function liveTableProvider()
	{

		return array(
			'key stands at utf8mb4'                  => array('InnoDB', 'utf8mb4', null, 250, 'utf8mb4'),
			'table default only, key still utf8'     => array('InnoDB', 'utf8mb4', 'utf8', 250, 'utf8'),
			'key at utf8mb4 but on MyISAM'           => array('MyISAM', 'utf8mb4', null, 250, 'utf8'),
			'key at utf8mb4 but narrower than declared' => array('InnoDB', 'utf8mb4', null, 100, 'utf8'),
			'table still utf8'                       => array('InnoDB', 'utf8', null, 250, 'utf8'),
		);
	}

	/**
	 * Discussion #6091: on MariaDB 10.5 the session table read "Character set should be utf8 but is utf8mb4",
	 * and Repair converted it down. A live table at utf8mb4 with a 255-character unique key is the server's own
	 * word that such a key fits.
	 */
	public function testCompareDoesNotReportALiveUtf8mb4TableAsDriftWhenTheProbeSays767()
	{

		$sql = e107::getDb();
		$table = MPREFIX . 'dbvtest_wide';
		$body = "id int NOT NULL,\n  k varchar(255) NOT NULL DEFAULT '',\n  PRIMARY KEY (id),\n  UNIQUE KEY k (k)";

		$sql->gen('DROP TABLE IF EXISTS `' . $table . '`');

		if(!$sql->gen('CREATE TABLE `' . $table . '` (' . $body . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'))
		{
			self::markTestSkipped('this server cannot build a 1020-byte key, so there is nothing a wrong probe could narrow');
		}

		try
		{
			$this->dbv->sqlFileTables['dbvtest'] = array(
				'tables'  => array('dbvtest_wide'),
				'data'    => array($body),
				'engine'  => array('InnoDB'),
				'charset' => array('utf8mb4'),
			);

			$this->givenServerCapabilities('10.1.48-MariaDB', 'OFF');
			$this->dbv->compare('dbvtest');

			$charsets = $this->dbv->getIntendedCharsets();

			self::assertSame('utf8mb4', $charsets['dbvtest_wide']);
			self::assertSame(0, $this->dbv->errors['dbvtest_wide']['_status'] & db_verify::STATUS_TABLE_MISMATCH_DEFAULT_CHARSET);
			self::assertSame(0, $this->dbv->errors(), 'the table matches its declaration in every respect');
		}
		finally
		{
			$sql->gen('DROP TABLE IF EXISTS `' . $table . '`');
		}
	}

	/**
	 * A conversion the target cannot hold must fail, not rewrite the data: under e107's usual sql_mode the
	 * server replaces every 4-byte character with '?' and only warns.
	 */
	public function testALossyCharsetConversionFailsAndLeavesTheDataAlone()
	{

		$sql = e107::getDb();
		$table = MPREFIX . 'dbvtest_lossy';

		$sql->gen('DROP TABLE IF EXISTS `' . $table . '`');
		$sql->gen('CREATE TABLE `' . $table . "` (id int NOT NULL, s varchar(20) NOT NULL DEFAULT '', PRIMARY KEY (id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		$sql->gen('INSERT INTO `' . $table . "` (id, s) VALUES (1, CONCAT('x', 0xF09F9880, 'y'))");

		try
		{
			$this->dbv->sqlFileTables['dbvtest'] = array(
				'tables'  => array('dbvtest_lossy'),
				'data'    => array("id int NOT NULL,\n  s varchar(20) NOT NULL DEFAULT '',\n  PRIMARY KEY (id)"),
				'engine'  => array('InnoDB'),
				'charset' => array('latin1'),
			);

			$before = $sql->getMode();

			$this->dbv->compare('dbvtest');

			self::assertNotSame(0, $this->dbv->errors['dbvtest_lossy']['_status'] & db_verify::STATUS_TABLE_MISMATCH_DEFAULT_CHARSET,
				'declared latin1 against live utf8mb4 is the conversion under test');

			$this->dbv->compileResults();

			self::assertFalse($this->dbv->getFixPlan()->isEmpty(), 'the conversion is planned, so the repair below attempts it');

			$this->dbv->runFix();

			self::assertSame($before, $sql->getMode(), 'the session sql_mode is put back afterwards');

			$sql->gen('SELECT HEX(s) AS h FROM `' . $table . '` WHERE id = 1');
			$row = $sql->fetch();
			self::assertSame('78F09F988079', $row['h'], 'the 4-byte character survived');

			$sql->execute('SHOW TABLE STATUS WHERE Name = :name', array('name' => $table));
			$status = $sql->fetch();
			self::assertStringStartsWith('utf8mb4', $status['Collation'], 'the table was left as it was');
		}
		finally
		{
			$sql->gen('DROP TABLE IF EXISTS `' . $table . '`');
		}
	}

	/**
	 * Making a column NOT NULL outside strict mode turns NULL into an empty string, so it shows whether anything
	 * still rewrites the rows of a table whose conversion was refused.
	 */
	public function testNothingRewritesTheRowsOfATableWhoseConversionWasRefused()
	{

		$sql = e107::getDb();
		$table = MPREFIX . 'dbvtest_refusal';

		$sql->gen('DROP TABLE IF EXISTS `' . $table . '`');
		$sql->gen('CREATE TABLE `' . $table . "` (id int NOT NULL, s varchar(20) NOT NULL DEFAULT '', n varchar(20) DEFAULT NULL, PRIMARY KEY (id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		$sql->gen('INSERT INTO `' . $table . "` (id, s, n) VALUES (1, CONCAT('x', 0xF09F9880, 'y'), NULL)");

		try
		{
			$this->dbv->sqlFileTables['dbvtest'] = array(
				'tables'  => array('dbvtest_refusal'),
				'data'    => array("id int NOT NULL,\n  s varchar(20) NOT NULL DEFAULT '',\n  n varchar(20) NOT NULL DEFAULT '',\n  PRIMARY KEY (id)"),
				'engine'  => array('InnoDB'),
				'charset' => array('latin1'),
			);

			$before = $sql->getMode();

			$this->dbv->compare('dbvtest');
			$this->dbv->compileResults();

			self::assertCount(2, $this->dbv->getFixPlan()->getChanges(), 'the conversion and the NOT NULL change are both planned');

			$this->dbv->runFix();

			self::assertSame($before, $sql->getMode(), 'the session sql_mode is put back afterwards');

			$sql->gen('SELECT HEX(s) AS h, n FROM `' . $table . '` WHERE id = 1');
			$row = $sql->fetch();
			self::assertSame('78F09F988079', $row['h'], 'the conversion was refused');
			self::assertNull($row['n'], 'the change after it left the row alone too');
		}
		finally
		{
			$sql->gen('DROP TABLE IF EXISTS `' . $table . '`');
		}
	}

	/**
	 * The probe has to agree with what the server builds: a 1000-byte utf8mb4 primary key is exactly what a
	 * 767-byte server refuses with error 1071 and a 3072-byte server takes without a word.
	 */
	public function testInnodbKeyLimitMatchesWhatTheServerBuilds()
	{

		$sql = e107::getDb();
		$table = MPREFIX . 'dbvtest_keylimit';

		$sql->gen('DROP TABLE IF EXISTS `' . $table . '`');
		$built = $sql->gen('CREATE TABLE `' . $table . "` (k varchar(250) NOT NULL DEFAULT '', PRIMARY KEY (k)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		$sql->gen('DROP TABLE IF EXISTS `' . $table . '`');

		self::assertSame(($built !== false) ? 3072 : 767, $this->dbv->maxIndexKeyBytes('InnoDB'));
	}

	/**
	 * Check charset's converter used to restate a column as bare `varbinary(N)` and `varchar(N) CHARACTER SET utf8mb4`,
	 * so every column it touched came out `NULL DEFAULT NULL`. Built on the server's own definition, nothing else
	 * about the column moves, and a FULLTEXT column, which cannot become binary, is converted in the second step alone.
	 */
	public function testUtf8ConversionStatementsChangeNothingButTheTypeAndCharacterSet()
	{

		$sql = e107::getDb();
		$table = MPREFIX . 'dbvtest_convert';

		$sql->gen('DROP TABLE IF EXISTS `' . $table . '`');
		$sql->gen('CREATE TABLE `' . $table . "` (id int NOT NULL, a varchar(255) NOT NULL DEFAULT 'x' COMMENT 'kept', c char(10) NOT NULL DEFAULT '', t text NOT NULL, f varchar(100) NOT NULL DEFAULT '', e enum('a','b') NOT NULL DEFAULT 'a', PRIMARY KEY (id), FULLTEXT KEY f (f)) ENGINE=MyISAM DEFAULT CHARSET=utf8");
		$sql->gen('INSERT INTO `' . $table . "` (id, a, c, t, f) VALUES (1, REPEAT(0xC3A9, 255), 'ab', 'body', 'words')");

		try
		{
			$statements = $this->dbv->utf8ConversionStatements($table, array('a', 'c', 't', 'f', 'e', 'missing'));

			self::assertCount(3, $statements['binary']);
			self::assertStringContainsString("MODIFY `a` varbinary(765) NOT NULL DEFAULT 'x' COMMENT 'kept';", $statements['binary'][0], '255 characters of three-byte utf8 are 765 bytes');
			self::assertStringContainsString("MODIFY `c` varbinary(30) NOT NULL DEFAULT '';", $statements['binary'][1], 'a char goes through varbinary, which does not pad');
			self::assertStringContainsString('MODIFY `t` blob NOT NULL;', $statements['binary'][2]);

			self::assertCount(4, $statements['restore']);
			self::assertStringContainsString("MODIFY `a` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'x' COMMENT 'kept';", $statements['restore'][0]);
			self::assertStringContainsString("MODIFY `c` char(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT '';", $statements['restore'][1]);
			self::assertStringContainsString('MODIFY `t` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL;', $statements['restore'][2]);
			self::assertStringContainsString("MODIFY `f` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT '';", $statements['restore'][3]);

			$run = array_merge(
				$statements['binary'],
				array('ALTER TABLE `' . $table . '` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci'),
				$statements['restore']
			);

			foreach($run as $statement)
			{
				self::assertNotFalse($sql->gen($statement), $statement);
			}

			$sql->execute("SELECT COLUMN_NAME, IS_NULLABLE, COLUMN_DEFAULT, COLLATION_NAME FROM information_schema.columns WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME IN ('a', 'c', 't', 'f')", array('table' => $table));
			$after = array();

			while($row = $sql->fetch())
			{
				$after[$row['COLUMN_NAME']] = $row;
			}

			foreach(array('a', 'c', 't', 'f') as $name)
			{
				self::assertSame('NO', $after[$name]['IS_NULLABLE'], $name . ' stays NOT NULL');
				self::assertSame('utf8mb4_general_ci', $after[$name]['COLLATION_NAME']);
			}

			self::assertContains($after['a']['COLUMN_DEFAULT'], array('x', "'x'"), 'the default survives; MariaDB quotes it');

			$sql->gen('SELECT CHAR_LENGTH(a) AS a_chars, HEX(c) AS c_hex, t, f FROM `' . $table . '` WHERE id = 1');
			$row = $sql->fetch();
			self::assertSame(255, (int) $row['a_chars'], 'a multibyte value is not cut on the way through binary');
			self::assertSame('6162', $row['c_hex'], 'a char value is not padded on the way through binary');
			self::assertSame('body', $row['t']);
			self::assertSame('words', $row['f']);
		}
		finally
		{
			$sql->gen('DROP TABLE IF EXISTS `' . $table . '`');
		}
	}

	/**
	 * A field copied in with its struct row and no column is what #5728 reported Database check calling sound.
	 */
	public function testVerifyReportsAMissingExtendedFieldColumn()
	{

		$this->givenExtendedField('dbvtest_missing', 1);

		try
		{
			$results = $this->verifiedExtendedFields(array('verify_table' => array('core')))->getResults();

			self::assertArrayHasKey('user_dbvtest_missing', $results['user_extended'], 'the struct defines the field, so its column is declared');
			self::assertSame('missing_field', $results['user_extended']['user_dbvtest_missing']['_status']);
		}
		finally
		{
			$this->removeExtendedField('dbvtest_missing');
		}
	}

	public function testVerifyReportsAnExtendedFieldTypeMismatch()
	{

		$this->givenExtendedField('dbvtest_typed', 6, 'VARCHAR(255)');

		try
		{
			$results = $this->verifiedExtendedFields(array('verify_table' => array('core')))->getResults();

			self::assertArrayHasKey('user_dbvtest_typed', $results['user_extended']);
			self::assertSame('mismatch', $results['user_extended']['user_dbvtest_typed']['_status'], 'an integer field saves an INT(11) column');
		}
		finally
		{
			$this->removeExtendedField('dbvtest_typed');
		}
	}

	public function testVerifyReportsTheOtherExtendedFieldsWhenTheServerRefusesOne()
	{

		$this->givenExtendedField('dbvtest_refused', 6, null, 'abc');
		$this->givenExtendedField('dbvtest_missing', 1);

		try
		{
			$results = $this->verifiedExtendedFields(array('verify_table' => array('core')))->getResults();

			self::assertArrayHasKey('user_dbvtest_missing', $results['user_extended'], 'a field the server refuses does not hide the others');
			self::assertArrayNotHasKey('user_dbvtest_refused', $results['user_extended']);
			self::assertStringContainsString('user_dbvtest_refused', $this->verifiedPage, 'the refused field is named');
		}
		finally
		{
			$this->removeExtendedField('dbvtest_refused');
			$this->removeExtendedField('dbvtest_missing');
		}
	}

	public function testVerifyComparesUserExtendedWhenAFieldNameFoldsOntoADeclaredColumn()
	{

		$this->givenExtendedField('Hidden_Fields', 1);
		$this->givenExtendedField('dbvtest_missing', 1);

		try
		{
			$results = $this->verifiedExtendedFields(array('verify_table' => array('core')))->getResults();

			self::assertArrayHasKey('user_dbvtest_missing', $results['user_extended'], 'a field named like user_hidden_fields does not hide the others');
			self::assertStringNotContainsString('user_Hidden_Fields', $this->verifiedPage, 'it has no column of its own to check, so nothing is refused');
		}
		finally
		{
			$this->removeExtendedField('Hidden_Fields');
			$this->removeExtendedField('dbvtest_missing');
		}
	}

	public function testVerifyRepairAddsTheMissingExtendedFieldColumn()
	{

		$this->givenExtendedField('dbvtest_repair', 1);

		try
		{
			$this->verifiedExtendedFields(array(
				'runfix' => 1,
				'fix'    => array('core' => array('user_extended' => array('user_dbvtest_repair' => array('insert')))),
			));

			self::assertNotFalse(e107::getDb()->field('user_extended', 'user_dbvtest_repair'), 'the ticked fix adds the column');
		}
		finally
		{
			$this->removeExtendedField('dbvtest_repair');
		}
	}

	public function testVerifyLeavesCategoryAndAddonFieldsOut()
	{

		$this->givenExtendedField('dbvtest_category', 0);
		$this->givenExtendedField('dbvtest_addon', 12);

		try
		{
			$results = $this->verifiedExtendedFields(array('verify_table' => array('core')))->getResults();

			self::assertArrayNotHasKey('user_dbvtest_category', $results['user_extended'], 'a category has no column');
			self::assertArrayNotHasKey('user_dbvtest_addon', $results['user_extended'], 'an add-on field is typed by its plugin, not by the struct');
		}
		finally
		{
			$this->removeExtendedField('dbvtest_category');
			$this->removeExtendedField('dbvtest_addon');
		}
	}

	public function testVerifyRepairAddsOneOfTwoMissingExtendedFieldColumnsOnItsOwn()
	{

		$this->givenExtendedField('dbvtest_first', 1);
		$this->givenExtendedField('dbvtest_second', 1);

		try
		{
			$this->verifiedExtendedFields(array(
				'runfix' => 1,
				'fix'    => array('core' => array('user_extended' => array('user_dbvtest_second' => array('insert')))),
			));

			$sql = e107::getDb();
			self::assertNotFalse($sql->field('user_extended', 'user_dbvtest_second'), 'the ticked fix adds its column while the one declared before it is still missing');
			self::assertFalse($sql->field('user_extended', 'user_dbvtest_first'), 'the unticked fix is not run');
		}
		finally
		{
			$this->removeExtendedField('dbvtest_first');
			$this->removeExtendedField('dbvtest_second');
		}
	}

	public function testVerifyRepairCreatesATickedMissingTable()
	{

		$this->withCoreTableDropped('rate', function ()
		{
			$this->verifiedExtendedFields(array(
				'runfix' => 1,
				'fix'    => array('core' => array('rate' => array('all' => array('create')))),
			), new db_verify());

			self::assertTrue(e107::getDb()->isTable('rate'), 'the ticked create builds the table');
		});
	}

	public function testVerifyReportsAMissingTableWithoutAWarning()
	{

		$this->withCoreTableDropped('rate', function ()
		{
			$this->verifiedExtendedFields(array('verify_table' => array('core')), $this->verifierOf('rate'));

			self::assertStringContainsString(DBVLAN_13, $this->verifiedPage);
			self::assertStringContainsString('fix[core][rate][all][]', $this->verifiedPage);
		});
	}

	/**
	 * The update routine applies every planned change unasked, so a struct-derived MODIFY must never reach it.
	 */
	public function testCompareAllLeavesExtendedFieldColumnsAlone()
	{

		$this->givenExtendedField('dbvtest_update', 6, 'VARCHAR(255)');

		try
		{
			$dbv = $this->verifierOf('user_extended');
			$dbv->compareAll();
			$results = $dbv->getResults();

			self::assertArrayNotHasKey('user_dbvtest_update', $results['user_extended']);
		}
		finally
		{
			$this->removeExtendedField('dbvtest_update');
		}
	}

	/**
	 * @param string $name field name without its user_ prefix.
	 * @param int $type EUF_* type.
	 * @param string|null $column the live column to build for it, or null for none.
	 * @param string $default
	 * @return void
	 */
	private function givenExtendedField($name, $type, $column = null, $default = '')
	{

		$sql = e107::getDb();

		self::assertGreaterThan(0, (int) $sql->createQueryBuilder()->insert('user_extended_struct')->insertGetId(array(
			'user_extended_struct_name'    => $name,
			'user_extended_struct_text'    => $name,
			'user_extended_struct_type'    => $type,
			'user_extended_struct_values'  => '',
			'user_extended_struct_default' => $default,
		)), $sql->getLastErrorText());

		if($column !== null)
		{
			$sql->schema()->addColumn('user_extended', 'user_' . $name, SqlFragment::raw($column));
		}

		e107::setRegistry('core/userextended/structure');
	}

	/**
	 * @param string $name
	 * @return void
	 */
	private function removeExtendedField($name)
	{

		$sql = e107::getDb();
		$sql->createQueryBuilder()->delete('user_extended_struct')->where('user_extended_struct_name', $name)->execute();

		if($sql->field('user_extended', 'user_' . $name) !== false)
		{
			$sql->schema()->dropColumn('user_extended', 'user_' . $name);
		}

		e107::setRegistry('core/userextended/structure');
	}

	/**
	 * Runs the check with a core table dropped, and builds the table again afterwards.
	 *
	 * @param string $table without the table prefix
	 * @param callable $check
	 * @return void
	 */
	private function withCoreTableDropped($table, callable $check)
	{

		\Test\CoreTable::drop($table);

		try
		{
			$check();
		}
		finally
		{
			\Test\CoreTable::create($table);
		}
	}

	/**
	 * A db_verify that declares only this one core table, so the comparison and any repair stay on that table.
	 *
	 * @param string $table without the table prefix
	 * @return db_verify
	 */
	private function verifierOf($table)
	{

		$dbv = new db_verify();
		$file = $dbv->sqlFileTables['core'];
		$key = array_search($table, $file['tables'], true);

		self::assertNotFalse($key, 'core_sql.php declares ' . $table);

		$dbv->sqlFileTables = array('core' => array(
			'tables'  => array($key => $table),
			'data'    => array($key => $file['data'][$key]),
			'engine'  => array($key => $file['engine'][$key]),
			'charset' => array($key => $file['charset'][$key]),
		));

		return $dbv;
	}

	/**
	 * Database check as the admin page runs it, with the form fields given posted.
	 *
	 * @param array $post
	 * @param db_verify|null $dbv null for one that declares only user_extended.
	 * @return db_verify
	 */
	private function verifiedExtendedFields(array $post, $dbv = null)
	{

		if(!defined('SEP'))
		{
			define('SEP', ' &raquo; ');
		}

		$dbv = ($dbv === null) ? $this->verifierOf('user_extended') : $dbv;
		$saved = $_POST;
		$_POST = $post;

		ob_start();

		try
		{
			$dbv->verify();
		}
		finally
		{
			$this->verifiedPage = (string) ob_get_clean();
			$_POST = $saved;
		}

		return $dbv;
	}

	private function givenServerCapabilities($version, $largePrefix)
	{

		$property = new ReflectionProperty('db_verify', 'serverCapabilities');
		$property->setAccessible(true);
		$property->setValue($this->dbv, array(
			'version'           => $version,
			'isMariaDb'         => stripos($version, 'mariadb') !== false,
			'innodbLargePrefix' => $largePrefix,
		));
	}

}
