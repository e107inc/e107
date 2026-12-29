<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2020 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

abstract class e_db_abstractTest extends \Codeception\Test\Unit
{
	use \Test\CorePrefs;

	/** @var e_db */
	protected $db;
	protected $dbConfig = array();

	/**
	 * @throws Exception
	 * @return e_db
	 */
	abstract protected function makeDb();

	/**
	 * Prevent creating too many connections to database server
	 */
	public function _after()
	{
		$this->db->close();
	}

	protected function loadConfig()
	{
		/** @var Helper\SiteDb $db */
		try
		{
			$db = $this->getModule('\Helper\SiteDb');
		}
		catch (Exception $e)
		{
			$this->fail("Couldn't load \Helper\SiteDb object");
		}

		$config = array();
		$config['mySQLserver']      = $db->_getDbHostname();
		$config['mySQLport']        = $db->_getDbPort();
		$config['mySQLuser']        = $db->_getDbUsername();
		$config['mySQLpassword']    = $db->_getDbPassword();
		$config['mySQLdefaultdb']   = $db->_getDbName();

		$this->dbConfig = $config;
	}

	public function testGetPDO()
	{
		$result = $this->db->getPDO();
		$this->assertTrue($result);
	}

	public function testGetMode()
	{
		$actual = $this->db->getMode();
		$this->assertEquals('NO_ENGINE_SUBSTITUTION', $actual);
	}

	public function testDb_Connect()
	{
		$result = $this->db->db_Connect($this->dbConfig['mySQLserver'], $this->dbConfig['mySQLuser'], $this->dbConfig['mySQLpassword'], $this->dbConfig['mySQLdefaultdb']);
		$this->assertTrue($result);

		$result = $this->db->db_Connect($this->dbConfig['mySQLserver'], $this->dbConfig['mySQLuser'], "wrong password", $this->dbConfig['mySQLdefaultdb']);
		$this->assertEquals('e1', $result);

		$result = $this->db->db_Connect($this->dbConfig['mySQLserver'], $this->dbConfig['mySQLuser'], $this->dbConfig['mySQLpassword'], "wrong database");
		$this->assertEquals('e2', $result);
	}

	public function testGetServerInfo()
	{

		$result = $this->db->getServerInfo();
		$this->assertStringNotContainsString('?',$result);
	}

	/**
	 * connect() test.
	 */
	public function testConnect()
	{
		$result = $this->db->connect($this->dbConfig['mySQLserver'], $this->dbConfig['mySQLuser'], "wrong Password");
		$this->assertFalse($result);

		$result = $this->db->connect($this->dbConfig['mySQLserver'], $this->dbConfig['mySQLuser'], $this->dbConfig['mySQLpassword']);
		$this->assertTrue($result);

		$result = $this->db->connect($this->dbConfig['mySQLserver'].":".$this->dbConfig['mySQLport'], $this->dbConfig['mySQLuser'], $this->dbConfig['mySQLpassword']);
		$this->assertTrue($result);
	}

	/**
	 * A refused connection records the driver error number rather than the SQLSTATE; before PHP 7.3.22 and 7.4.10 the exception carries no errorInfo at all and the number is only in its code, which is why {@see e_db_pdo::_errorNumber()} reads both.
	 *
	 * @see https://github.com/e107inc/e107/issues/5993
	 * @see https://github.com/e107inc/e107/issues/6040
	 */
	public function testARefusedConnectionRecordsTheDriverErrorNumber()
	{
		$result = $this->db->connect($this->dbConfig['mySQLserver'], $this->dbConfig['mySQLuser'], 'wrong password');

		$this->assertFalse($result, 'precondition: the connection has to be refused');
		$this->assertSame(1045, $this->db->getLastErrorNumber(),
			'a refused connection has to report the driver error number');
		$this->assertNotSame('', $this->db->getLastErrorText(),
			'a refused connection has to report the driver error text');
	}

	public function testARefusedDb_ConnectRecordsTheDriverErrorNumber()
	{
		$result = $this->db->db_Connect($this->dbConfig['mySQLserver'], $this->dbConfig['mySQLuser'], 'wrong password', $this->dbConfig['mySQLdefaultdb']);

		$this->assertSame('e1', $result, 'precondition: db_Connect() has to be refused');
		$this->assertSame(1045, $this->db->getLastErrorNumber(),
			'a refused db_Connect() has to report the driver error number');
	}

	/**
	 * @see https://github.com/e107inc/e107/issues/6663
	 */
	public function testConnectUsesTheConfiguredPort()
	{
		$server = $this->dbConfig['mySQLserver'];
		$user = $this->dbConfig['mySQLuser'];
		$password = $this->dbConfig['mySQLpassword'];
		$database = $this->dbConfig['mySQLdefaultdb'];
		$port = $this->dbConfig['mySQLport'];
		$closedPort = 1;

		if($server === 'localhost' || !$port)
		{
			$this->markTestSkipped("needs the suite's database reached over TCP on a port its DSN names");
		}

		$this->assertFalse($this->makeDbConfiguredWith(array('mySQLport' => $closedPort))->connect($server, $user, $password),
			'a configured port that nothing listens on has to refuse the connection');
		$this->assertTrue($this->makeDbConfiguredWith(array('mySQLport' => $port))->connect($server, $user, $password),
			'the configured port has to connect');
		$this->assertSame('e1', $this->makeDbConfiguredWith(array('mySQLport' => $closedPort))->db_Connect($server, $user, $password, $database),
			'db_Connect() has to refuse a configured port that nothing listens on');
		$this->assertTrue($this->makeDbConfiguredWith(array('mySQLport' => $port))->db_Connect($server, $user, $password, $database),
			'db_Connect() has to connect on the configured port');

		$this->assertFalse($this->db->connect($server.':'.$closedPort, $user, $password),
			'a server string naming a port that nothing listens on has to refuse the connection');
		$this->assertTrue($this->db->connect($server.':'.$port, $user, $password),
			'a server string naming the right port has to connect');

		$this->assertSame('e1', $this->db->db_Connect($server.':'.$closedPort, $user, $password, $database),
			'db_Connect() has to refuse a server string naming a port that nothing listens on');
		$this->assertTrue($this->db->db_Connect($server.':'.$port, $user, $password, $database),
			'db_Connect() has to connect on a server string naming the right port');
	}

	/**
	 * @see https://github.com/e107inc/e107/issues/6663
	 */
	public function testConnectAskingForANewLinkConnects()
	{
		$this->assertTrue($this->db->connect($this->dbConfig['mySQLserver'], $this->dbConfig['mySQLuser'], $this->dbConfig['mySQLpassword'], true));
	}

	/**
	 * @param array $settings the e107_config.php database settings to override
	 * @return e_db built while e107_config.php names $settings.
	 */
	protected function makeDbConfiguredWith(array $settings)
	{
		$e107 = e107::getInstance();
		$config = new \e107\Reflection\ReflectionProperty($e107, 'e107_config_mysql_info');
		$original = $config->getValue($e107);

		$db = $this->makeDb();
		$config->setValue($e107, $settings + $original);

		try
		{
			$db->__construct();
		}
		finally
		{
			$config->setValue($e107, $original);
		}

		return $db;
	}

	public function testDatabase()
	{
		$this->db->connect($this->dbConfig['mySQLserver'], $this->dbConfig['mySQLuser'], $this->dbConfig['mySQLpassword']);
		$result = $this->db->database($this->dbConfig['mySQLdefaultdb']);

		$this->assertTrue($result);

		$result = $this->db->database("missing_database");
		$this->assertFalse($result);

		$result = $this->db->database($this->dbConfig['mySQLdefaultdb'], MPREFIX,  true);
		$this->assertTrue($result);
		$this->assertEquals("`".$this->dbConfig["mySQLdefaultdb"]."`.".\Helper\Unit::E107_MYSQL_PREFIX,
			$this->db->mySQLPrefix);
	}

	/**
	 * The server tells an account that could see the database that it does not exist (1049),
	 * and any other account that access is denied (1044); either is the driver's number.
	 *
	 * @see https://github.com/e107inc/e107/issues/6040
	 */
	public function testARefusedDatabaseSelectionRecordsTheDriverErrorNumber()
	{
		$this->db->connect($this->dbConfig['mySQLserver'], $this->dbConfig['mySQLuser'], $this->dbConfig['mySQLpassword']);

		$this->assertFalse($this->db->database('missing_database'),
			'precondition: the database selection has to be refused');
		$this->assertContains($this->db->getLastErrorNumber(), array(1044, 1049),
			'a refused database selection has to report the driver error number');
		$this->assertNotSame('', $this->db->getLastErrorText(),
			'a refused database selection has to report the driver error text');
	}

	/**
	 * selectTree() orders the rows depth first with siblings in order-column order, reports each
	 * row's level, applies the caller's where clause to the rows and not to the tree they sit in,
	 * and needs nothing beyond SELECT on the table: no routine is created, so it runs for an
	 * account without CREATE ROUTINE, or without SUPER on a binary-logging MySQL 8. Roots 1 and
	 * 10 share an order, so a key built from the bare id would put 10's subtree among 1's children.
	 */
	public function testSelectTreeOrdersDepthFirstWithoutRoutines()
	{
		$db = $this->db;
		$db->gen('DROP TABLE IF EXISTS `#tree`');
		$db->gen('CREATE TABLE `#tree` (id int NOT NULL PRIMARY KEY, parent int NOT NULL, ordering int NOT NULL, grade int NOT NULL)');
		$db->gen('INSERT INTO `#tree` (id, parent, ordering, grade) VALUES'
			.' (1, 0, 1, 10), (2, 1, 2, 20), (3, 1, 1, 30), (4, 3, 1, 60), (10, 0, 1, 40), (11, 10, 1, 50)');
		$db->resetTableList();

		$found = $db->selectTree('tree', 'parent', 'id', 'ordering');
		$error = (string) $db->getLastErrorText();
		$rows = array();

		while($row = $db->fetch())
		{
			$rows[(int) $row['id']] = $row;
		}

		$this->assertSame('', $error);
		$this->assertSame(6, $found);
		$this->assertSame(6, $db->foundRows());
		$this->assertSame(array(1, 3, 4, 2, 10, 11), array_keys($rows));
		$this->assertSame(array(1, 2, 3, 2, 1, 2), array_values(array_map('intval', array_column($rows, '_depth'))));
		$this->assertStringStartsWith($rows[1]['_treesort'], $rows[3]['_treesort']);
		$this->assertStringStartsWith($rows[3]['_treesort'], $rows[4]['_treesort']);
		$this->assertArrayNotHasKey('_treeid', $rows[1]);
		$this->assertSame('30', (string) $rows[3]['grade']);

		$found = $db->selectTree('tree', 'parent', 'id', 'ordering', 'grade > 25');
		$error = (string) $db->getLastErrorText();
		$ids = array();
		$depths = array();

		while($row = $db->fetch())
		{
			$ids[] = (int) $row['id'];
			$depths[] = (int) $row['_depth'];
		}

		$this->assertSame('', $error);
		$this->assertSame(4, $found);
		$this->assertSame(array(3, 4, 10, 11), $ids);
		$this->assertSame(array(2, 3, 1, 2), $depths);

		$db->gen('DELETE FROM `#tree`');
		$found = $db->selectTree('tree', 'parent', 'id', 'ordering');
		$error = (string) $db->getLastErrorText();
		$row = $db->fetch();
		$db->gen('DROP TABLE IF EXISTS `#tree`');

		$this->assertSame('', $error);
		$this->assertSame(0, $found);
		$this->assertFalse($row);
	}

	public function testDb_Mark_Time()
	{
		$this->db->debugMode(true);
		e107::getDebug()->aTimeMarks = [];
		e107::getDebug()->nTimeMarks = 0;
		e107::getDebug()->e107_db_debug();

		$this->db->db_Mark_Time("Testing");

		$actual = e107::getDebug()->getTimeMarkers();

		$this->assertTrue(is_array($actual));
		$this->assertEquals('Testing', $actual[1]['What']);
		$this->assertArrayHasKey('Index', $actual[1]);
		$this->assertArrayHasKey('Time', $actual[1]);
		$this->assertArrayHasKey('Memory', $actual[1]);

		$this->db->debugMode(false);
		e107::getDebug()->aTimeMarks = [];
		e107::getDebug()->nTimeMarks = 0;
		e107::getDebug()->e107_db_debug();
		$result = $this->db->db_Mark_Time("Testing");
		$this->assertNull($result);
		$this->assertEquals(1, count(e107::getDebug()->getTimeMarkers()));


	}

	public function testDb_IsLang()
	{
		$result = $this->db->db_IsLang('news', false);
		$this->assertEquals('news', $result);

		$this->db->copyTable('news','lan_spanish_news',true, true);

		$restorePrefs = $this->withCorePrefs(array('multilanguage' => true));

		try
		{
			$this->db->setLanguage('Spanish');
			$this->db->resetTableList(); // reload the table list so it includes the copied table above.

			$result = $this->db->db_IsLang('news', false);
			$this->assertEquals('lan_spanish_news', $result);

			$result = $this->db->db_IsLang('news', true);
			$expected = array ('spanish' => array ('e107_news' => 'e107_lan_spanish_news', ),);
			$this->assertEquals($expected, $result);
		}
		finally
		{
			$this->db->setLanguage('English');
			$this->db->dropTable('lan_spanish_news');
			$restorePrefs();
		}
	}

	public function testDb_Write_log()
	{
		$log_type = 127;
		$remark =  'e_db_abstractTest';
		$query = 'query goes here';

		$this->db->db_Write_log($log_type, $remark, $query);

		$data = $this->db->retrieve('dblog','dblog_title, dblog_user_id', "dblog_type = ".$log_type. " AND dblog_title = '".$remark ."' ");

		$expected = array (
			'dblog_title' => 'e_db_abstractTest',
			'dblog_user_id' => '1',
		);

		$this->assertEquals($expected, $data);
	}

	public function testDb_Query()
	{


		$userp = "3, 'Display Name', 'Username', '', 'password-hash', '', 'email@address.com', '', '', 0, ".time().", 0, 0, 0, 0, 0, '127.0.0.1', 0, '', 0, 1, '', '', '0', '', ".time().", ''";
		$this->db->db_Query("REPLACE INTO ".MPREFIX."user VALUES ({$userp})" );

		$this->db->db_Query("SELECT user_email FROM ".MPREFIX."user WHERE user_id = 3");
		$result = $this->db->fetch();
		$this->assertEquals('email@address.com', $result['user_email']);
		$this->db->db_Query("DELETE FROM ".MPREFIX."user WHERE user_id = 3");

		// duplicate unique field 'media_cat_category', should return false/error.
		$result = $this->db->db_Query("INSERT INTO ".MPREFIX."core_media_cat(media_cat_owner,media_cat_title,media_cat_category,media_cat_sef,media_cat_diz,media_cat_class,media_cat_image,media_cat_order) SELECT media_cat_owner,media_cat_title,media_cat_category,media_cat_sef,media_cat_diz,media_cat_class,media_cat_image,media_cat_order FROM ".MPREFIX."core_media_cat WHERE media_cat_id = 1");
		$err = $this->db->getLastErrorText();
		$this->assertFalse($result, $err);
	}


	public function testRetrieve()
	{
		// 'single' field value mode.
		$expected = 'e107';
		$result = $this->db->retrieve('user', 'user_name', 'user_id = 1');
		$this->assertEquals($expected,$result);

		$result = $this->db->retrieve("SELECT user_name FROM #user WHERE user_id = 1");
		$this->assertEquals($expected,$result);

		// 'one' row mode.
		$expected = array ('user_id' => '1', 'user_name' => 'e107',	);
		$result = $this->db->retrieve('user', 'user_id, user_name', 'user_id = 1');
		$this->assertEquals($expected,$result);

		$result = $this->db->retrieve("SELECT user_id, user_name FROM #user WHERE user_id = 1");
		$this->assertEquals($expected,$result);

		$result = $this->db->retrieve("SELECT user_id, user_name FROM #user WHERE user_id = 1");
		$this->assertEquals($expected,$result);

		$result = $this->db->retrieve('user', 'missing_field, user_name', 'user_id = 1');
		$this->assertEquals(array(),$result);

		$result = $this->db->retrieve('user', 'missing_field', 'user_id = 1');
		$this->assertEmpty($result);

		$this->db->select('user', 'user_id, user_name', 'user_id = 1');
		$result = $this->db->retrieve(null);
		$this->assertEquals($expected,$result);

		// 'multi' row mode.
		$expected = array ( 0 =>  array (   'user_id' => '1', 'user_name' => 'e107', ),);
		$result = $this->db->retrieve('user', 'user_id, user_name', 'user_id = 1', true);
		$this->assertEquals($expected,$result);


		$result = $this->db->retrieve("SELECT user_id, user_name FROM #user WHERE user_id = 1", true);
		$this->assertEquals($expected,$result);


		$expected = array();
		$result = $this->db->retrieve('missing_table', 'user_id, user_name', 'user_id = 1', true);
		$this->assertEquals($expected,$result);

		$this->db->select('plugin');
		$result = $this->db->retrieve(null, null, null, true);
		$this->assertArrayHasKey('plugin_name', $result[14]);

		$result = $this->db->retrieve('plugin', '*', null, true);
		$this->assertArrayHasKey('plugin_name', $result[14]);


		$result = $this->db->retrieve('plugin', 'plugin_id, plugin_name, plugin_path', '', true, 'plugin_path');
		$this->assertArrayHasKey('banner', $result);
		$this->assertArrayHasKey('plugin_name', $result['banner']);

		// Fetch only mode
		$this->db->select('plugin');
		$result = $this->db->retrieve(null, 'plugin_id, plugin_name, plugin_path', '', true, 'plugin_path');
		$this->assertArrayHasKey('banner', $result);
		$this->assertArrayHasKey('plugin_name', $result['banner']);

	}

	public function testSelect()
	{

		$result = $this->db->select('user', 'user_id, user_name', 'user_id = 1');
		$this->assertEquals(1, $result);

		$result = $this->db->select('user', 'user_id, user_name', 'user_id = 999');
		$this->assertEquals(0, $result);

		$result = $this->db->select('user', 'user_id, user_name', 'WHERE user_id = 1', true);
		$this->assertEquals(1, $result);

	}

	public function testDb_Select()
	{
		$result = $this->db->db_Select('user', 'user_id, user_name', 'user_id = 1');
		$this->assertEquals(1, $result);

		$result = $this->db->db_Select('user', 'user_id, user_name', 'user_id = 999');
		$this->assertEquals(0, $result);

		$result = $this->db->db_Select('user', 'user_id, user_name', 'WHERE user_id = 1', true);
		$this->assertEquals(1, $result);

		$result = $this->db->db_Select('user', 'missing_field, user_name', 'WHERE user_id = 1', true);
		$this->assertFalse($result);


		$result = $this->db->db_Select('user', 'user_id', 'WHERE user_id = 1', true, true); // debug enabled
		$log = e107::getDebug()->getLog();
		$this->assertEquals(1, $result);

		$found = false;
		foreach($log as $val)
		{
			if($val['Message'] === "SELECT user_id FROM e107_user WHERE user_id = 1")
			{
				$found = true;
			}
		}

		$this->assertTrue($found, "Couldn't find debug log message for db_Select() item.");

	}


	public function testDb_Select_gen()
	{
		$this->db->db_Select_gen(
			"UPDATE `#user` SET user_signature = 'something else' WHERE user_id = 1"
		);
		$result = $this->db->db_Select_gen(
			"UPDATE `#user` SET user_signature = 'e_db' WHERE user_id = 1"
		);
		$this->assertEquals(1,$result);
		$result = $this->db->db_Select_gen(
			"UPDATE `#user` SET user_signature = 'e_db' WHERE user_id = 1"
		);
		$this->assertEquals(0,$result);


		$qry = "INSERT INTO #core_media_cat(media_cat_owner,media_cat_title,media_cat_sef,media_cat_diz,media_cat_class,media_cat_image,media_cat_order) SELECT media_cat_owner,media_cat_title,media_cat_sef,media_cat_diz,media_cat_class,media_cat_image,media_cat_order FROM #core_media_cat WHERE media_cat_id = 1";
		$this->db->db_Select_gen($qry);


		$qry = "INSERT INTO #core_media_cat(media_cat_owner,media_cat_title,media_cat_sef,media_cat_diz,media_cat_class,media_cat_image,media_cat_order) SELECT media_cat_owner,media_cat_title,media_cat_sef,media_cat_diz,media_cat_class,media_cat_image,media_cat_order FROM #core_media_cat WHERE media_cat_id = 1";
		$result = $this->db->db_Select_gen($qry);
		$this->assertFalse($result);
		//	$error = $this->db->getLastErrorText();

		$result = $this->db->db_Query("INSERT INTO ".MPREFIX."core_media_cat(media_cat_owner,media_cat_title,media_cat_category,media_cat_sef,media_cat_diz,media_cat_class,media_cat_image,media_cat_order) SELECT media_cat_owner,media_cat_title,media_cat_category,media_cat_sef,media_cat_diz,media_cat_class,media_cat_image,media_cat_order FROM ".MPREFIX."core_media_cat WHERE media_cat_id = 1");
		$err = $this->db->getLastErrorText();
		$this->assertFalse($result, $err);


	}

	public function testInsert()
	{
		// Test 1
		$actual = $this->db->insert('tmp', array('tmp_ip' => '127.0.0.1', 'tmp_time' => '12345435', 'tmp_info' => 'Insert test'));
		$this->assertEquals(1, $actual, 'Unable to add record to table #tmp');

		// Test 2 Verify content
		$expected = array(
			'tmp_ip' => '127.0.0.1',
			'tmp_time' => '12345435',
			'tmp_info' => 'Insert test'
		);
		$actual = $this->db->retrieve('tmp', '*','tmp_ip = "127.0.0.1" AND tmp_time = 12345435');
		$this->assertEquals($expected, $actual, 'Inserted content doesn\'t match the retrieved content');

		// Test with auto-update on duplicate key found.
		$insert = array(
			'media_cat_category'    => '_common_image', // unique key.
			'media_cat_diz'         => "modified by e_db_abstractTest->insert test",
			'_DUPLICATE_KEY_UPDATE' => true
		);

		$this->db->insert('core_media_cat', $insert);
		$actual = $this->db->retrieve('core_media_cat', 'media_cat_diz','media_cat_category = "_common_image" ');
		$this->assertEquals("modified by e_db_abstractTest->insert test", $actual);

	}

	/**
	 * A zero written to a todb column is stored as "0" and an empty string as "", on every PHP version.
	 */
	public function testInsertKeepsAZeroInATodbColumn()
	{
		$ids = array();

		try
		{
			foreach(array('0' => 0, '' => '') as $stored => $written)
			{
				$id = $this->db->insert('links', array('link_name' => 'todb probe', 'link_url' => 'todb-probe.php', 'link_class' => $written));
				$this->assertNotEmpty($id, 'Unable to add a probe link');
				$ids[] = (int) $id;

				$this->assertSame((string) $stored, $this->db->retrieve('links', 'link_class', 'link_id = '.(int) $id),
					'link_class was written as '.var_export($written, true));
			}
		}
		finally
		{
			foreach($ids as $id)
			{
				$this->db->delete('links', 'link_id = '.$id);
			}
		}
	}


	public function testIndex()
	{
		$result = $this->db->index('plugin', 'plugin_path');
		$this->assertTrue($result);

	}

	public function testLastInsertId()
	{
		$insert = array(
			'gen_id'    => 0,
			'gen_type'  => 'whatever',
			'gen_datestamp' => time(),
			'gen_user_id'   => 1,
			'gen_ip'        => '127.0.0.1',
			'gen_intdata'   => '',
			'gen_chardata'   => ''
		);

		$this->db->insert('generic', $insert);
		$actual = $this->db->lastInsertId();
		$this->assertGreaterThan(0,$actual);

	}

	public function testFoundRows()
	{
		$this->db->debugMode(false);
		$this->db->gen('SELECT SQL_CALC_FOUND_ROWS * FROM `#user` WHERE user_id = 1');
		$row = $this->db->fetch();
		$this->assertArrayHasKey('user_name', $row);
		$result = $this->db->foundRows();
		$this->assertEquals(1, $result);

	}

	/**
	 * A counting SELECT that fails has no total of its own, so {@see e_db::foundRows()} must not report one.
	 *
	 * @see https://github.com/e107inc/e107/issues/6651
	 */
	public function testFoundRowsIsNotReadAfterAFailedStatement()
	{
		$this->db->debugMode(false);
		$this->db->gen('SELECT SQL_CALC_FOUND_ROWS plugin_id FROM `#plugin` LIMIT 1');
		$this->assertGreaterThan(1, $this->db->foundRows());

		$this->assertFalse($this->db->gen('SELECT SQL_CALC_FOUND_ROWS no_such_column FROM `#plugin` LIMIT 1'));
		$this->assertFalse($this->db->foundRows());
	}

	/**
	 * With debugging on, the total survives the debug panel's EXPLAIN of the counting SELECT, and the next statement still clears it.
	 *
	 * @see https://github.com/e107inc/e107/issues/6651
	 */
	public function testFoundRowsIsClearedByTheNextStatementWithDebuggingOn()
	{
		$this->db->debugMode(true);
		$this->db->gen('SELECT SQL_CALC_FOUND_ROWS plugin_id FROM `#plugin` LIMIT 1');
		$this->assertGreaterThan(1, $this->db->foundRows());

		$this->db->gen('SELECT 1');
		$this->db->debugMode(false);

		$this->assertFalse($this->db->foundRows());
	}

	/**
	 * @see https://github.com/e107inc/e107/issues/6651
	 */
	public function testFoundRowsIsClearedByAStatementRefusedBeforeItRuns()
	{
		$this->db->debugMode(false);
		$this->db->gen('SELECT SQL_CALC_FOUND_ROWS plugin_id FROM `#plugin` LIMIT 1');
		$this->assertGreaterThan(1, $this->db->foundRows());

		$this->assertFalse($this->db->gen(''));
		$this->assertFalse($this->db->foundRows());
	}

	public function testDb_Rows()
	{
		$this->db->retrieve('plugin', '*');
		$result = $this->db->db_Rows();

		$this->assertGreaterThan(10,$result);

	}

	public function testDb_Insert()
	{
		$actual = $this->db->db_Insert('tmp', array('tmp_ip' => '127.0.0.1', 'tmp_time' => time(), 'tmp_info' => 'test 2'));
		$this->assertTrue($actual);
//
		$this->db->debugMode(true);// todo causes a hang while testing. (see db_Query() )
		$actual = $this->db->db_Insert('missing_table', array('tmp_ip' => '127.0.0.1', 'tmp_time' => time(), 'tmp_info' => 'test 2'));
		$this->assertFalse($actual);
		$this->db->debugMode(false);

	}

	public function testReplace()
	{
		$insert = array(
			'gen_id'    => 1,
			'gen_type'  => 'whatever',
			'gen_datestamp' => time(),
			'gen_user_id'   => 1,
			'gen_ip'        => '127.0.0.1',
			'gen_intdata'   => '',
			'gen_chardata'   => ''
		);

		$result = $this->db->replace('generic', $insert);

		$this->assertNotEmpty($result);

	}

	public function testDb_Replace()
	{
		$insert = array(
			'gen_id'    => 1,
			'gen_type'  => 'whatever',
			'gen_datestamp' => time(),
			'gen_user_id'   => 1,
			'gen_ip'        => '127.0.0.1',
			'gen_intdata'   => '',
			'gen_chardata'   => ''
		);

		$result = $this->db->db_Replace('generic', $insert);

		$this->assertNotEmpty($result);
	}

	public function testUpdate()
	{
		$db = $this->db;

		$db->delete('tmp');

		// Test 1
		$expected = $db->update('tmp', array('tmp_ip' => '127.0.0.1', 'tmp_time' => time(), 'tmp_info' => 'Update test 1', 'WHERE' => 'tmp_ip="127.0.0.1"'));
		$this->assertEmpty($expected, "Test 1 update() failed (not empty {$expected})");

		$actual = 1;
		// Test 2
		$db->insert('tmp', array('tmp_ip' => '127.0.0.1', 'tmp_time' => time(), 'tmp_info' => 'test 2'));
		$expected = $db->update('tmp', array('tmp_ip' => '127.0.0.1', 'tmp_time' => '1234567', 'tmp_info' => 'Update test 2a', 'WHERE' => 'tmp_ip="127.0.0.1"'));
		$this->assertEquals($expected, $actual, "Test 2 update() failed ({$actual} != {$expected}");

		// Test 3
		$expected = $db->update('tmp', 'tmp_ip = "127.0.0.1", tmp_time = tmp_time + 1, tmp_info = "Update test 3" WHERE tmp_ip="127.0.0.1"');
		$this->assertEquals($expected, $actual, "Test 3 update() failed ({$actual} != {$expected}");

		// Test 4: Verify content
		$expected = array(
			'tmp_ip' => '127.0.0.1',
			'tmp_time' => '1234568',
			'tmp_info' => 'Update test 3'
		);
		$actual = $this->db->retrieve('tmp', '*','tmp_ip = "127.0.0.1"');
		$this->assertEquals($expected, $actual, 'Test 4: Updated content doesn\'t match the retrieved content');

		// Test for Error response.
		$actual = $this->db->update('tmp', 'tmp_ip = "127.0.0.0 WHERE tmp_ip = "125.123.123.13"');
		$this->assertFalse($actual);

	}

	public function testDb_Update()
	{
		$this->db->delete('tmp', "tmp_ip = '127.0.0.1'");
		$this->db->insert('tmp', array('tmp_ip' => '127.0.0.1', 'tmp_time' => time(), 'tmp_info' => 'test 2'));
		$actual = $this->db->db_Update('tmp', 'tmp_ip = "127.0.0.1", tmp_time = tmp_time + 1, tmp_info = "test 3" WHERE tmp_ip="127.0.0.1"');
		$this->assertEquals(1,$actual);
	}
	public function testDb_QueryCount()
	{
		$this->db->select('user', '*');
		$this->db->select('plugin','*');

		$result = $this->db->db_QueryCount();
		$this->assertGreaterThan(1,$result);

	}


	public function testGetLastQuery()
	{
		$this->db->select('user');
		$result = $this->db->getLastQuery();
		$this->assertEquals("SELECT * FROM e107_user", $result);
	}


	public function testDb_UpdateArray()
	{

		$array = array(
			'user_comments' => 28,
		);

		$result = $this->db->db_UpdateArray('user', $array, ' WHERE user_id = 1');

		$this->assertEquals(1,$result);

		$actual = $this->db->retrieve('user', 'user_comments', 'user_id = 1');

		$expected = '28';

		$this->assertEquals($expected,$actual);

		$reset = array(
			'user_comments' => 0,
			'WHERE'=> "user_id = 1"
		);

		$this->db->update('user', $reset);


	}

	public function testTruncate()
	{
		$this->db->truncate('generic');

		$count = $this->db->count('generic');

		$this->assertEquals(0, $count);

	}

	public function testDb_Fetch()
	{
		$this->db->select('user', '*', 'user_id = 1');
		$row = $this->db->db_Fetch();
		$this->assertArrayHasKey('user_ip', $row);

		$qry = 'SHOW CREATE TABLE `'.MPREFIX."user`";
		$this->db->gen($qry);

		$row = $this->db->db_Fetch('num');
		$this->assertEquals('e107_user', $row[0]);

		$check = (strpos($row[1], "CREATE TABLE `e107_user`") !== false);
		$this->assertTrue($check);

		$this->db->select('user', '*', 'user_id = 1');
		$row = $this->db->db_Fetch();
		$this->assertEquals("e107", $row['user_name']);
		$this->assertFalse(isset($row[0]), "MYSQL_NUM keys not expected");
		$this->assertFalse(isset($row[1]), "MYSQL_NUM keys not expected");

		// legacy tests
		$this->db->select('user', '*', 'user_id = 1');
		$row = $this->db->db_Fetch(MYSQL_ASSOC);
		$this->assertArrayHasKey('user_ip', $row);

		$qry = 'SHOW CREATE TABLE `'.MPREFIX."user`";
		$this->db->gen($qry);

		$row = $this->db->db_Fetch(MYSQL_NUM);
		$this->assertEquals('e107_user', $row[0]);

		$this->db->select('user', '*', 'user_id = 1');
		$row = $this->db->db_Fetch(MYSQL_BOTH);
		$this->assertEquals("e107", $row['user_name']);
		$this->assertEquals("e107", $row[1]);

	}


	public function testDb_Count()
	{
		$count = $this->db->count('user');
		$this->assertGreaterThan(0, $count);

		$result = $this->db->db_Count('user','(*)', 'user_id = 1');
		$this->assertEquals(1,$result);

		$result = $this->db->db_Count('SELECT COUNT(*) FROM '.MPREFIX.'plugin ','generic');
		$this->assertGreaterThan(20, $result);

		$result = $this->db->db_Count('user','(*)', 'user_missing = 1');
		$this->assertFalse($result);

		$result = $this->db->db_Count('SELECT COUNT(*) FROM '.MPREFIX.'missing ','generic');
		$this->assertFalse($result);
	}
	public function testCloseEndsTheServerConnectionWithAResultOutstanding()
	{
		$this->assertTrue($this->connectOwnSession($this->db, $this->dbConfig['mySQLdefaultdb']));
		$id = $this->sessionOf($this->db);
		$this->assertGreaterThan(0, $id);
		$this->assertNotFalse($this->db->select('user', 'user_id', 'user_id > 0'));

		$this->db->close();

		$this->assertNotSame($id, $this->sessionOf(e107::getDb()), 'the probe must not be the connection under test');
		$this->assertTrue($this->sessionEnds($id), "server connection $id survived close()");
	}

	/**
	 * @param e_db $db
	 * @return int the server's id for the session $db runs in
	 */
	protected function sessionOf($db)
	{
		return (int) $db->retrieve('SELECT CONNECTION_ID()');
	}

	/**
	 * @param e_db $db
	 * @param string $database
	 * @param string $prefix
	 * @return bool whether $db now runs in a session no other instance shares, with $database selected
	 */
	protected function connectOwnSession($db, $database, $prefix = MPREFIX)
	{
		return $db->connect($this->dbConfig['mySQLserver'], $this->dbConfig['mySQLuser'], $this->dbConfig['mySQLpassword'], true)
			&& $db->database($database, $prefix);
	}

	/**
	 * @param int $session
	 * @return bool whether the server ended $session within two seconds
	 */
	protected function sessionEnds($session)
	{
		$probe = e107::getDb();

		return \Test\Poll::until(function () use ($probe, $session)
		{
			return !$probe->retrieve('SELECT ID FROM information_schema.PROCESSLIST WHERE ID = ' . $session, false);
		}, 2);
	}

	public function testDelete()
	{
		// make sure the table is empty
		// table may contain data, so number of deleted records is unknown,
		// but should always be >= 0
		$actual = $this->db->delete('tmp');
		$this->assertGreaterThanOrEqual(0, $actual, 'Unable to empty the table.');

		// Check if the returned value is equal to the number of affected records
		$expected = $actual;
		$actual = $this->db->rowCount();
		$this->assertEquals($expected, $actual, "Number of deleted records is wrong ({$expected} != {$actual})");

		// Insert some records
		$this->db->insert('tmp', array('tmp_ip' => '127.0.0.1', 'tmp_time' => time(), 'tmp_info' => 'Delete test 1'));
		$this->db->insert('tmp', array('tmp_ip' => '127.0.0.2', 'tmp_time' => time(), 'tmp_info' => 'Delete test 2'));
		$this->db->insert('tmp', array('tmp_ip' => '127.0.0.3', 'tmp_time' => time(), 'tmp_info' => 'Delete test 3'));

		// Count records
		$expected = 3;
		$actual = $this->db->count('tmp');
		$this->assertEquals($expected, $actual, "Number of inserted records is wrong ({$expected} != {$actual})");

		// Delete 1 record
		$expected = 1;
		$actual = $this->db->delete('tmp', 'tmp_ip="127.0.0.1"');
		$this->assertEquals($expected, $actual, 'Unable to delete 1 records.');

		// Check if the returned value is equal to the number of affected records
		$expected = $actual;
		$actual = $this->db->rowCount();
		$this->assertEquals($expected, $actual, "Number of deleted records is wrong ({$expected} != {$actual})");

		// Delete all remaining (2) records
		$expected = 2;
		$actual = $this->db->delete('tmp');
		$this->assertEquals($expected, $actual, 'Unable to delete the remaining records.');

		// Check if the returned value is equal to the number of affected records
		$expected = $actual;
		$actual = $this->db->rowCount();
		$this->assertEquals($expected, $actual, "Number of deleted records is wrong ({$expected} != {$actual})");

		// Delete from an table that doesn't exist
		$actual = $this->db->delete('tmp_unknown_table');
		$this->assertFalse($actual, 'Trying to delete records from an invalid table should return FALSE!');
	}

	public function testDb_Delete()
	{
		$expected = $this->db->count('tmp');
		$actual = $this->db->db_Delete('tmp');
		$this->assertEquals($expected, $actual, 'Unable to delete all records.');
	}


	public function testDb_SetErrorReporting()
	{
		$this->db->db_SetErrorReporting(false);
		// fixme - getErrorReporting.
	}

	public function testDb_getList()
	{
		$this->db->select('plugin', '*');
		$rows = $this->db->db_getList();
		$this->assertArrayHasKey('plugin_name', $rows[2]);
	}


	public function testMax()
	{
		$insert = array(
			'gen_id'    => 0,
			'gen_type'  => 'testMax',
			'gen_datestamp' => time(),
			'gen_user_id'   => 333,
			'gen_ip'        => '127.0.0.1',
			'gen_intdata'   => '',
			'gen_chardata'   => ''
		);

		$this->db->insert('generic', $insert);


		$insert = array(
			'gen_id'    => 0,
			'gen_type'  => 'testMax',
			'gen_datestamp' => time(),
			'gen_user_id'   => 555,
			'gen_ip'        => '127.0.0.1',
			'gen_intdata'   => '',
			'gen_chardata'   => ''
		);

		$this->db->insert('generic', $insert);


		$result = $this->db->max('generic', 'gen_user_id');
		$this->assertEquals('555', $result);

		$result = $this->db->max('generic', 'gen_user_id');
		$this->assertEquals('555', $result, "gen_ip = '127.0.0.1'");

		$result = $this->db->max('generic', 'gen_user_id', "gen_ip = '127.0.0.1'");
		$this->assertEquals('555', $result);


	}


	public function testDb_FieldList()
	{
		$result = $this->db->db_FieldList('user');
		$this->assertEquals('user_id', $result[0]);

		$result = $this->db->db_FieldList('user', null, true);
		$this->assertEquals('user_id', $result['user_id']);

		$result = $this->db->db_FieldList('missing_table');
		$this->assertFalse($result);

	}

	public function testDb_Field()
	{
		$result = $this->db->db_Field('plugin', 'plugin_path');
		$this->assertTrue($result);

		$result = $this->db->db_Field('plugin', 2);
		$this->assertEquals('plugin_version', $result);

	}

	public function testColumnCount()
	{
		$this->db->select('user');
		$result = $this->db->columnCount();
		$this->assertEquals(27, $result);

	}

	public function testField()
	{
		$result = $this->db->field('plugin', 'plugin_path');
		$this->assertTrue($result);
	}

	public function testEscape()
	{
		$result = $this->db->escape(123);
		$this->assertEquals(123,$result);

		$result = $this->db->escape("Can't", true);
		$this->assertEquals("Can\'t", $result);
	}

	public function testDb_Table_exists()
	{
		$result = $this->db->db_Table_exists('plugin');
		$this->assertTrue($result);

		$result = $this->db->db_Table_exists('plugin', 'French');
		$this->assertFalse($result);

		$result = $this->db->db_Table_exists('plugin', 'English');
		$this->assertFalse($result);
	}

	public function testIsEmpty()
	{
		$this->db->copyTable('user', 'test_is_empty', true, true);

		$result = $this->db->isEmpty('test_is_empty');
		$this->assertFalse($result);

		$this->db->truncate('test_is_empty');

		$result = $this->db->isEmpty('test_is_empty');
		$this->assertTrue($result);

		$this->db->dropTable('test_is_empty');

		$result = $this->db->isEmpty();
		$this->assertFalse($result);

	}

	public function testDb_ResetTableList()
	{
		$this->db->db_ResetTableList();
	}

	public function testDb_TableList()
	{
		$list = $this->db->db_TableList();

		$present = in_array('banlist', $list);
		$this->assertTrue($present);

		$list = $this->db->db_TableList('nologs');
		$present = in_array('admin_log', $list);
		$this->assertFalse($present);

		$list = $this->db->db_TableList('lan');
		$this->assertEmpty($list);

		$list = $this->db->db_TableList('invalid');
		$this->assertEmpty($list);
	}

	public function testTables()
	{
		$list = $this->db->tables();

		if(empty($list))
		{
			$error = $this->db->getLastQuery();
			$this->assertNotEmpty($list,"tables() didn't return a list of database tables.\n".$error);
		}

		$present = in_array('banlist', $list);
		$this->assertTrue($present);

		$list = $this->db->tables('nologs');
		$present = in_array('admin_log', $list);
		$this->assertFalse($present);

	}

	public function testTablesLeaveOutAnotherInstallWhosePrefixDiffersAtTheUnderscore()
	{
		$this->assertSame('e107_', MPREFIX);
		$this->db->gen('CREATE TABLE IF NOT EXISTS e107b_news (id INT)');

		try
		{
			$list = $this->db->tables();
		}
		finally
		{
			$this->db->gen('DROP TABLE IF EXISTS e107b_news');
		}

		$this->assertContains('news', $list);
		$this->assertNotContains('_news', $list);
	}

	public function testTablesQuoteAPrefixRatherThanRefuseItsCharacters()
	{
		$this->db->gen('CREATE TABLE IF NOT EXISTS `e107$\'_news` (id INT)');

		try
		{
			$this->db->mySQLPrefix = 'e107$\'_';
			$this->db->resetTableList();
			$list = $this->db->tables();
		}
		finally
		{
			$this->db->gen('DROP TABLE IF EXISTS `e107$\'_news`');
		}

		$this->assertSame(array('news'), $list);
	}

	public function testDb_CopyRow()
	{
		$result = $this->db->db_CopyRow('news', '*', "news_id = 1");
		$this->assertGreaterThan(1,$result);

		$result = $this->db->db_CopyRow('bla');
		$this->assertFalse($result);

		$result = $this->db->db_CopyRow('bla', 'non_exist',  "news_id = 1");
		$this->assertFalse($result);

		$result = $this->db->db_CopyRow(null);
		$this->assertFalse($result);

		$result = $this->db->db_CopyRow('news', null);
		$this->assertFalse($result);
	}

	public function testDb_CopyTable()
	{
		$this->db->db_CopyTable('news', 'news_bak', false, true);
		$result = $this->db->retrieve('news_bak', 'news_title', 'news_id = 1');

		$this->assertEquals('Welcome to e107', $result);


		$result = $this->db->db_CopyTable('non_exist', 'news_bak', false, true);
		$this->assertFalse($result);

	}

	public function testGetLanguage()
	{
		$result = $this->db->getLanguage();
		$this->assertEquals('English', $result);

		$this->db->setLanguage('French');
		$result = $this->db->getLanguage();
		$this->assertEquals('French', $result);

	}
	/**
	 * Both backends answer with the MySQL error number. The PDO driver used to
	 * store PDOException::getCode(), which is the SQLSTATE, so a caller
	 * comparing against a MySQL number never matched on a PDO install.
	 *
	 * @see https://github.com/e107inc/e107/issues/5993
	 */
	public function testGetLastErrorNumber()
	{
		$this->db->select('doesnt_exists');
		$result = $this->db->getLastErrorNumber();
		$this->assertSame(1146, $result);
	}

	/**
	 * A duplicate-key insert is the number callers actually branch on, as
	 * featurebox's admin_config.php does with 1062 to explain which layout is
	 * already taken. On PDO that comparison saw the SQLSTATE '23000'.
	 *
	 * @see https://github.com/e107inc/e107/issues/5993
	 */
	public function testDuplicateKeyReportsTheMysqlErrorNumber()
	{
		$table = MPREFIX.'test_duplicate_key';

		$this->db->dropTable('test_duplicate_key');

		$this->assertNotFalse($this->db->gen('CREATE TABLE `'.$table.'` (`id` INT NOT NULL, PRIMARY KEY (`id`))'),
			'precondition: the table has to be created, or the insert below fails for the wrong reason');

		$this->assertNotFalse($this->db->gen('INSERT INTO `'.$table.'` (`id`) VALUES (1)'),
			'precondition: the first insert has to land');

		$this->assertFalse($this->db->gen('INSERT INTO `'.$table.'` (`id`) VALUES (1)'),
			'a duplicate key has to come back as a failed query');
		$this->assertSame(1062, $this->db->getLastErrorNumber(),
			'a duplicate key has to report ER_DUP_ENTRY, not the SQLSTATE');

		$this->db->dropTable('test_duplicate_key');
	}

	public function testIsTableFollowsATableThisConnectionCreatesAndDrops()
	{
		$table = 'test_is_table_cache';

		$this->db->dropTable($table);
		$this->assertFalse($this->db->isTable($table), 'precondition: the table must start absent');

		$this->assertNotFalse($this->db->gen('CREATE TABLE `'.MPREFIX.$table.'` (`id` INT NOT NULL, PRIMARY KEY (`id`))'),
			'precondition: the table has to be created');
		$this->assertTrue($this->db->isTable($table),
			'isTable() answered from the list it cached before the CREATE TABLE');

		$this->db->dropTable($table);
		$this->assertFalse($this->db->isTable($table),
			'isTable() answered from the list it cached before the DROP TABLE');
	}

	public function testGetLastErrorText()
	{
		$this->db->select('doesnt_exists');
		$result = $this->db->getLastErrorText();

		$actual = (strpos($result,"doesn't exist")!== false );

		$this->assertTrue($actual);
	}

	/**
	 * The recorded error belongs to the query that just ran, not to the last one
	 * that failed. The PDO driver on this branch never cleared the state at all,
	 * so a single failed query left every later success still reporting it, and
	 * the callers that branch on the number, model_class among them, would
	 * announce an error over work that had succeeded.
	 *
	 * @see https://github.com/e107inc/e107/issues/5993
	 */
	public function testASuccessfulQueryClearsAnEarlierError()
	{
		$this->db->select('doesnt_exists');

		$this->assertNotEquals(0, $this->db->getLastErrorNumber(),
			'precondition: querying a table that is not there has to register an error');

		$this->db->select('user', 'user_id', '`user_id` = 1');

		$this->assertEquals(0, $this->db->getLastErrorNumber(),
			'a query that succeeded must not still be reporting the previous failure');
		$this->assertSame('', $this->db->getLastErrorText());
	}

	public function testResetLastError()
	{
		$this->db->select('doesnt_exists');
		$this->db->resetLastError();

		$num = $this->db->getLastErrorNumber();
		$this->assertEquals(0, $num);

	}

	/**
	 * Both backends answer the same shape, so a caller that passes the message on reads the same thing whichever driver the site runs.
	 */
	public function testDbErrorReturnsTheDocumentedShape()
	{
		$this->db->select('user', 'user_id', '`user_id` = 1');

		$this->assertNull($this->db->dbError('probeAfterASuccess'),
			'no error has to come back as null');

		$this->db->select('doesnt_exists');
		$reported = $this->db->dbError('probeAfterAFailure');

		$this->assertNotSame('', $this->db->getLastErrorText(),
			'precondition: querying a table that is not there has to record driver text');
		$this->assertStringContainsString('probeAfterAFailure', $reported,
			'the error text has to carry the caller it was given');
		$this->assertStringContainsString($this->db->getLastErrorText(), $reported,
			'the error text has to carry the driver message too, in whatever language the server speaks it');
	}

	/**
	 * Reading the last error must not turn error display on for the rest of the request: the mode belongs to db_SetErrorReporting().
	 */
	public function testDbErrorLeavesTheErrorReportingModeAlone()
	{
		$mode = new \e107\Reflection\ReflectionProperty($this->db, 'mySQLerror');

		$this->db->select('user', 'user_id', '`user_id` = 1');
		$this->db->db_SetErrorReporting(true);
		$this->db->dbError('probeWithTheModeOn');

		$this->assertTrue($mode->getValue($this->db),
			'dbError() must not clear the error reporting mode');

		$this->db->db_SetErrorReporting(false);
		$this->db->select('doesnt_exists');
		$this->db->dbError('probeWithTheModeOff');

		$this->assertFalse($mode->getValue($this->db),
			'dbError() must not set the error reporting mode');
	}


	public function testGetFieldDefs()
	{
		$actual = $this->db->getFieldDefs('plugin');

		$expected = array (
			'_FIELD_TYPES' =>
				array (
					'plugin_id' => 'int',
					'plugin_name' => 'escape',
					'plugin_version' => 'escape',
					'plugin_path' => 'escape',
					'plugin_installflag' => 'int',
					'plugin_addons' => 'escape',
					'plugin_category' => 'escape',
				),
			'_NOTNULL' =>
				array (
					'plugin_id' => '',
					'plugin_addons' => '',
				),
		);

		$this->assertEquals($expected, $actual);
	}

	public function testGetFieldDefsRebuildsACacheFileThatWasReadHalfWritten()
	{
		$file = e_CACHE_DB . 'plugin.php';
		$whole = $this->db->getFieldDefs('plugin');
		$this->assertNotEmpty($whole);

		$backup = is_file($file) ? file_get_contents($file) : null;
		$this->assertNotNull($backup, 'reading the definition should have left a cache file to tear');

		try
		{
			file_put_contents($file, substr($backup, 0, (int) (strlen($backup) / 2)));

			$fresh = $this->makeDb();
			$fresh->__construct();

			$this->assertEquals($whole, $fresh->getFieldDefs('plugin'), 'a torn cache file was memoised instead of rebuilt');
			$this->assertEquals($whole, e107::unserialize(file_get_contents($file)), 'the rebuild did not rewrite the torn file');
		}
		finally
		{
			file_put_contents($file, $backup);
		}
	}

	/**
	 * {@see e_db_pdo::loadTableDef()} writes a zero-byte file for a table its
	 * definition file leaves untyped.
	 */
	public function testGetFieldDefsKeepsAZeroByteCacheFileAsAnUntypedTable()
	{
		$file = e_CACHE_DB . 'plugin.php';
		$this->db->getFieldDefs('plugin');
		$backup = is_file($file) ? file_get_contents($file) : null;
		$this->assertNotNull($backup);

		try
		{
			file_put_contents($file, '');

			$fresh = $this->makeDb();
			$fresh->__construct();

			$this->assertSame(array(), $fresh->getFieldDefs('plugin'));
			clearstatcache();
			$this->assertSame(0, filesize($file), 'an untyped table was treated as a torn cache and rebuilt');
		}
		finally
		{
			file_put_contents($file, $backup);
		}
	}


	/**
	 * @desc Test primary methods against a secondary database instance (ensures mysqlPrefix is working correctly)
	 */
	public function testSecondaryDatabaseInstance()
	{
		try
		{
			$xql = $this->makeDb();
		}
		catch (Exception $e)
		{
			$this->fail("Couldn't load e_db object");
		}

		$xql->__construct();

		$config =  e107::getMySQLConfig();

		$database = $config['mySQLdefaultdb'];
		$table = 'test';
		$MPREFIX = 'another_prefix_';
		$xql->connect($config['mySQLserver'], $config['mySQLuser'], $config['mySQLpassword']);

		// use new database
		$use = $xql->database($database,$MPREFIX,true);

		if($use === false)
		{
			$this->fail("Failed to select new database");
		}

		$create = "CREATE TABLE `".$database."`.".$MPREFIX.$table." (
					 `test_id` int(4) NOT NULL AUTO_INCREMENT,
					 `test_var` varchar(255) NOT NULL,
					 PRIMARY KEY (`test_id`)
					) ENGINE=InnoDB DEFAULT CHARSET=utf8;
			";

		// cleanup
		$xql->gen("DROP TABLE IF EXISTS `$database`.{$MPREFIX}{$table}");

		// create table
		if(!$xql->gen($create))
		{
			$this->fail("Failed to create table in secondary database");
		}

		if(!$res = $xql->db_FieldList($table))
		{
			$err = $xql->getLastErrorText();
			$this->fail("Failed to get field list from secondary database:\n".$err);

		}

		$this->assertEquals('test_id', $res[0]);

		if(!$tabs = $xql->tables())
		{
			$err = $xql->getLastQuery();
			$this->fail("Failed to get table list from secondary database:\n".$err);
		}


		// Insert
		$arr = array('test_id'=>0, 'test_var'=>'Example insert');
		if(!$xql->insert($table, $arr))
		{
			$err = $xql->getLastErrorText();
			$this->fail("Failed to insert into secondary database: ".$err);
		}

		// Copy Row.
		if(!$copied = $xql->db_CopyRow($table, '*', "test_id = 1"))
		{
			$err = $xql->getLastErrorText();
			$this->fail("Failed to copy row into secondary database table: ".$err);
		}


		// Select
		if(!$xql->select($table,'*','test_id !=0'))
		{
			$err = $xql->getLastErrorText();
			$this->fail("Failed to select from secondary database: ".$err);
		}


		// fetch
		$row = $xql->fetch();
		$this->assertNotEmpty($row['test_var'], "Failed to fetch from secondary database");
		$this->assertEquals('Example insert',$row['test_var'], $xql->getLastErrorText());


		// update
		$upd = array('test_var' => "Updated insert",'WHERE' => "test_id = 1");
		if(!$xql->update($table,$upd))
		{
			$err = $xql->getLastErrorText();
			$this->fail("Failed to update secondary database table: ".$err);
		}

		// update (legacy)
		$upd2 = $xql->update($table, "test_var = 'Updated legacy' WHERE test_id = 1");
		$this->assertNotEmpty($upd2, "UPDATE (legacy) failed on secondary database table: ".$xql->getLastErrorText());


		// primary database retrieve
		$username = $this->db->retrieve('user','user_name', 'user_id  = 1');
		$this->assertNotEmpty($username, "Lost connection with primary database.");


		// count
		$count = $xql->count($table, "(*)", "test_id = 1");
		$this->assertNotEmpty($count, "COUNT failed on secondary database table: ".$xql->getLastErrorText());

		// delete
		if(!$xql->delete($table, "test_id = 1"))
		{
			$err = $xql->getLastErrorText();
			$this->fail("Failed to delete secondary database table row: ".$err);
		}

		// Truncate & isEmpty
		$xql->truncate($table);
		$empty = $xql->isEmpty($table);
		$this->assertTrue($empty,"isEmpty() or truncate() failed");
	}

	/**
	 * select(), count(), delete(), db_FieldList(), insert(), replace() and update() interpolate the table name unquoted into the statement they build, so a table name outside the identifier grammar has to fail closed on both backends.
	 */
	public function testCrudEntryPointsRejectHostileTableIdentifier()
	{
		$db = $this->db;

		// every payload here is one an unguarded backend runs as SQL, and none of
		// them changes a row
		$this->assertFalse($db->select('user WHERE 1 = 1 -- ', 'user_id'),
			'select() must refuse a table name that carries its own WHERE clause');
		$this->assertFalse($db->count('user WHERE 1 = 1 -- '),
			'count() must refuse a table name that carries its own WHERE clause');
		$this->assertFalse($db->delete('user WHERE 1 = 0 -- '),
			'delete() must refuse a table name that carries its own WHERE clause');
		$this->assertFalse($db->db_FieldList('user WHERE 1 = 1 -- '),
			'db_FieldList() must refuse a table name that carries its own WHERE clause');
		$this->assertFalse($db->db_FieldList('user', MPREFIX.'user WHERE 1 = 1 -- '),
			'db_FieldList() must refuse a hostile prefix as well as a hostile table');
		$this->assertFalse($db->select("user\n", 'user_id'),
			'select() must refuse an identifier with a trailing newline, as db_FieldList() already did');

		// the write entry points build a statement that does not parse, so the -1
		// error number is what separates a refusal from a driver error here
		foreach(array('insert', 'replace', 'update') as $method)
		{
			$db->resetLastError();
			$this->assertFalse($db->$method('user WHERE 1 = 0 -- ', array('user_name' => 'x')),
				$method.'() must refuse a hostile table identifier');
			$this->assertSame(-1, $db->getLastErrorNumber(),
				$method.'() must refuse before the driver sees the statement');
			$this->assertStringContainsString($method, $db->getLastErrorText(),
				$method.'() must name itself in the refusal');
		}

		$db->resetLastError();
		$this->assertFalse($db->db_UpdateArray('user WHERE 1 = 0 -- ', array('user_name' => 'x')),
			'db_UpdateArray() must refuse a hostile table identifier');
		$this->assertSame(-1, $db->getLastErrorNumber(),
			'db_UpdateArray() must refuse before the driver sees the statement');

		// valid identifiers behave exactly as before
		$this->assertNotFalse($db->select('user', 'user_id', 'user_id = 1'),
			'select() must still accept a plain table identifier');
		$this->assertSame(1, (int) $db->count('user', '(*)', 'user_id = 1'),
			'count() must still accept a plain table identifier');
		$this->assertNotFalse($db->db_FieldList('user'),
			'db_FieldList() must still accept a plain table identifier');
		$this->assertNotFalse($db->db_FieldList('user', MPREFIX),
			'db_FieldList() must still accept an explicit table prefix');
		$this->assertSame(
			1,
			(int) $db->count("SELECT COUNT(*) FROM `".MPREFIX."user` WHERE user_id = 1", 'generic'),
			"count() 'generic' raw-query escape hatch must still work"
		);
	}

	/**
	 * @dataProvider entryPointsGuardingTheTableIdentifier
	 */
	public function testARefusedTableIdentifierRecordsAnErrorNumber($method, $table)
	{
		$this->db->resetLastError();

		$this->assertFalse($this->db->$method($table),
			$method.'() has to refuse a hostile table identifier');
		$this->assertSame(-1, $this->db->getLastErrorNumber(),
			$method.'() refuses before the server sees anything, which the contract spells -1');
		$this->assertStringContainsString($method, $this->db->getLastErrorText(),
			$method.'() has to say which operation refused, and name itself correctly');
	}

	/**
	 * One case per entry point, so a revert run reds each of them separately rather than stopping at the first. db_FieldList() is not here because the two backends refuse it under different names: e_db_pdo delegates to fields() and e_db_mysql does not have one.
	 *
	 * @return array
	 */
	public function entryPointsGuardingTheTableIdentifier()
	{
		return array(
			'select' => array('select', 'user WHERE 1 = 1 -- '),
			'count'  => array('count', 'user WHERE 1 = 1 -- '),
			'delete' => array('delete', 'user WHERE 1 = 0 -- '),
		);
	}

	public function testTheShowsqlListingShowsAQueryAsText()
	{
		global $queryinfo;

		$listed = $queryinfo;
		$server = $_SERVER;
		$queryinfo = array();
		$_SERVER['QUERY_STRING'] = 'showsql';
		$_SERVER['HTTP_SEC_FETCH_SITE'] = 'none';
		$_SERVER['HTTP_SEC_FETCH_MODE'] = 'navigate';
		$_SERVER['HTTP_SEC_FETCH_DEST'] = 'document';

		try
		{
			$this->db->gen("SELECT 'R3<b>x</b>' AS listed");
		}
		finally
		{
			$_SERVER = $server;
		}

		$listing = implode("\n", $queryinfo);
		$queryinfo = $listed;

		$this->assertStringNotContainsString("'R3<b>x</b>'", $listing);
		$this->assertStringContainsString('&#039;R3&lt;b&gt;x&lt;/b&gt;&#039;', $listing);
	}

}
