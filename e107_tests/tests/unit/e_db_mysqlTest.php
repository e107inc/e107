<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2020 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

use e107\Reflection\ReflectionProperty;

class e_db_mysqlTest extends e_db_abstractTest
{
	protected function makeDb()
	{
		return $this->make('e_db_mysql');
	}

	protected function _before()
	{
		require_once(e_HANDLER."mysql_class.php");
		try
		{
			$this->db = $this->makeDb();
		}
		catch (Exception $e)
		{
			$this->fail("Couldn't load e_db_mysql object");
		}


		// Simulate PHP 5.6
		defined('MYSQL_ASSOC') or define('MYSQL_ASSOC', 1);
		defined('MYSQL_NUM') or define('MYSQL_NUM', 2);
		defined('MYSQL_BOTH') or define('MYSQL_BOTH', 3);
		$this->db->__construct();
		$this->loadConfig();

		$this->db->db_Connect(
			$this->dbConfig['mySQLserver'],
			$this->dbConfig['mySQLuser'],
			$this->dbConfig['mySQLpassword'],
			$this->dbConfig['mySQLdefaultdb']
		);
	}

	public function _after()
	{
		$db_impl = $this->getDbImplementation();
		if (@empty($db_impl->server_info)) return;

		parent::_after();
	}

	public function testGetPDO()
	{
		$result = $this->db->getPDO();
		$this->assertFalse($result);
	}

	public function testGetServerInfo()
	{
		$result = $this->db->getServerInfo();
		$this->assertRegExp('/[0-9]+\./', $result);
	}

	/**
	 * @see https://github.com/e107inc/e107/issues/6040
	 */
	public function testBackupWithoutPdoRecordsAnErrorNumber()
	{
		$this->assertFalse($this->db->backup(),
			'precondition: the mysqli backend cannot take a backup');
		$this->assertSame(-1, $this->db->getLastErrorNumber(),
			'a refusal that carries no driver number has to report -1');
		$this->assertNotSame('', $this->db->getLastErrorText(),
			'a refused backup has to say why');
	}

	public function testDb_Close()
	{
	    $db_impl = $this->getDbImplementation();
	    if (!empty($db_impl->server_info))
	    {
	        $this->db->db_Close();
	        // Reading a property off a closed mysqli triggers a PHP 5.6
	        // warning ("Couldn't fetch mysqli") that Codeception 4.x
	        // promotes to a test error. Suppress with @ so the property
	        // access still returns the empty value we are asserting on.
	        self::assertTrue(@empty($db_impl->server_info));
	    }
	    else
	    {
	        self::assertTrue(true); // Connection is already closed, so the test passes
	    }
	}

	private function getDbImplementation()
	{
		$db_property = new ReflectionProperty($this->db, 'mySQLaccess');
		return $db_property->getValue($this->db);
	}

	/**
	 * e_db_mysql::db_Set_Charset() interpolates the charset into
	 * "SET NAMES `$charset`", so a backtick or quote would break out of the
	 * identifier context. The guard must reject any non-plain charset token.
	 */
	public function testSetCharsetRejectsHostileCharset()
	{
		$db = $this->db;

		$this->assertSame('Invalid charset', $db->db_Set_Charset('utf8mb4`; DROP TABLE x; -- '),
			'db_Set_Charset() must reject a charset containing a backtick');
		$this->assertSame('Invalid charset', $db->db_Set_Charset("utf8' OR '1'='1"),
			'db_Set_Charset() must reject a charset containing a quote');

		// A plain charset token is accepted (empty message, no error).
		$this->assertSame('', $db->db_Set_Charset('utf8mb4'),
			'db_Set_Charset() must still accept a plain charset token');
	}

	/**
	 * With the panel on and this driver serving the site's default instance, the panel's EXPLAIN of a counting SELECT runs on an instance of its own, so the caller keeps its count.
	 *
	 * @see https://github.com/e107inc/e107/issues/6651
	 */
	public function testFoundRowsSurvivesTheDebugPanelsExplain()
	{
		global $db_debug;
		$panel = $db_debug;
		$debug = e107::getDebug();
		$wasActive = (new ReflectionProperty($debug, 'active'))->getValue($debug);
		$default = e107::getRegistry('core/e107/singleton/db');

		e107::setRegistry('core/e107/singleton/db', $this->db);
		$db_debug = $debug;
		$debug->active(true);
		$this->db->debugMode(true);

		try
		{
			$this->db->gen('SELECT SQL_CALC_FOUND_ROWS plugin_id FROM `#plugin` LIMIT 1');
			$this->assertGreaterThan(1, $this->db->foundRows());
		}
		finally
		{
			$this->db->debugMode(false);
			$debug->active($wasActive);
			$db_debug = $panel;
			e107::setRegistry('core/e107/singleton/db', $default);
		}
	}

	public function testTheInsertIdIsTheInstancesOwnWhenAnotherInstanceQueriesInBetween()
	{
		global $db_ConnectionID;
		$first = $db_ConnectionID;
		$db_ConnectionID = $this->getDbImplementation();

		try
		{
			$other = $this->makeDb();
			$other->__construct();
			$this->assertSame($this->db->retrieve('SELECT CONNECTION_ID()'), $other->retrieve('SELECT CONNECTION_ID()'),
				'the two have to share a link for this to prove anything');

			$this->assertNotFalse($this->db->execute('CREATE TEMPORARY TABLE `#e_db_share_test` (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, v INT)'));
			$this->db->execute('INSERT INTO `#e_db_share_test` (v) VALUES (1), (2)');
			$this->db->execute('INSERT INTO `#e_db_share_test` (v) VALUES (:v)', array('v' => 3));
			$other->retrieve('SELECT 1');

			$this->assertSame(3, $this->db->lastInsertId());
		}
		finally
		{
			$this->db->execute('DROP TEMPORARY TABLE IF EXISTS `#e_db_share_test`');
			$db_ConnectionID = $first;
		}
	}
}
