<?php
	/**
	 * Created by PhpStorm.
	 * User: Wiz
	 * Date: 2/10/2019
	 * Time: 2:21 PM
	 */


	class e107_db_debugTest extends \Codeception\Test\Unit
	{
		use \Test\CurrentUser;

		/** @var e107_db_debug */
		protected $dbg;


		protected function _before()
		{

			try
			{
				$this->dbg = $this->make('e107_db_debug');
			}
			catch(Exception $e)
			{
				$this::fail("Couldn't load e107_db_debug object");
			}

            $this->dbg->active(false);
		}

		public function testShow_Log()
		{
            $result = $this->dbg->Show_Log();
            $this::assertEmpty($result);
		}

		public function testShow_Includes()
		{
            $result = $this->dbg->Show_Includes();
            $this::assertEmpty($result);
		}

		public function testShow_DEPRECATED()
		{
            $result = $this->dbg->Show_DEPRECATED();
            $this->assertEmpty($result);
		}

		public function testLog()
		{
			$this->dbg->active(true);
			$res = $this->dbg->log('hello world');
			$this->assertTrue($res, 'db_debug->log() method returned false.');


			$result = $this->dbg->Show_Log();
			$this->assertStringContainsString('e107_db_debugTest->testLog()&nbsp;',$result);
			$this->assertStringNotContainsString('()()', $result);

		}

		public function testLogWithoutTheRequestedTraceFrame()
		{
			$this->dbg->active(true);
			$res = $this->dbg->log('hello world', 999);
			$this->assertTrue($res, 'db_debug->log() method returned false.');

			$result = $this->dbg->Show_Log();
			$this->assertStringContainsString('{main}', $result);
		}

		public function testDumpWithoutTheRequestedTraceFrame()
		{
			$this->dbg->dump('hello world', 999);

			$result = $this->dbg->Show_Log();
			$this->assertStringContainsString('{main}', $result);
		}

		public function testShow_Performance()
		{
            $result = $this->dbg->Show_Performance();
            $this::assertEmpty($result);

		}

		public function testShow_PATH()
		{
            $result = $this->dbg->Show_PATH();
            $this::assertEmpty($result);
		}

		public function testShow_SQL_Details()
		{
            $result = $this->dbg->Show_SQL_Details();
            $this::assertEmpty($result);

			$this->dbg->active(true);
			$this->dbg->setSQLDetails(null);

		}


		public function testShow_SC_BB()
		{
            $result = $this->dbg->Show_SC_BB();
            $this::assertEmpty($result);
		}

		public function testShow_SC_BBPrintsTheCodeAndParameterAsText()
		{
			$this->dbg->scbbcodes = array(
				array('type' => 1, 'code' => 'b', 'parm' => '<img src=x onerror=alert(1)>', 'details' => '<pre>bb_b.php</pre>'),
				array('type' => -2, 'code' => '<svg onload=alert(2)>', 'parm' => '', 'details' => ''),
			);

			$result = $this->dbg->Show_SC_BB(true);

			$this::assertStringNotContainsString('<img', $result);
			$this::assertStringNotContainsString('<svg', $result);
			$this::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $result);
			$this::assertStringContainsString('&lt;svg onload=alert(2)&gt;', $result);
			$this::assertStringContainsString('<pre>bb_b.php</pre>', $result);
		}

		/**
		 * @dataProvider queriesCarryingMarkup
		 * @param string $statement run with this object as the database's debugger
		 * @param array $params bound to the statement
		 * @param array $markup the panel's own markup, which stays markup
		 */
		public function testShow_SQL_DetailsPrintsEachQueryAsText($statement, array $params, array $markup)
		{
			$db = e107::getDb('e107_db_debugTest');
			$debugger = new ReflectionProperty('e_db_pdo', 'dbg');
			$debugger->setAccessible(true);
			$debugger->setValue($db, $this->dbg);
			$this->dbg->active(true);
			$this->dbg->logTime('e107_db_debugTest');
			$db->debugMode(true);

			try
			{
				if($params)
				{
					$db->db_Query(array('PREPARE' => $statement, 'BIND' => $params), null, 'db_Select');
				}
				else
				{
					$db->gen($statement);
				}
			}
			finally
			{
				$db->debugMode(false);
				$debugger->setValue($db, e107::getDebug());
			}

			$result = $this->sqlDetailsForAMainAdmin();

			$this::assertStringNotContainsString('<b>probe</b>', $result);
			$this::assertStringContainsString('&lt;b&gt;probe&lt;/b&gt;', $result);

			foreach($markup as $expected)
			{
				$this::assertStringContainsString($expected, $result);
			}
		}

		/**
		 * @return array a statement, a prepared statement and a statement the server refuses, each carrying markup
		 */
		public function queriesCarryingMarkup()
		{
			return array(
				'a statement'                    => array("SELECT '<b>probe</b>' AS probe", array(), array('Good Queries')),
				'a prepared statement'           => array("SELECT '<b>probe</b>' AS probe, :n AS n", array('n' => array('value' => 1, 'type' => PDO::PARAM_INT)), array('Good Queries', 'BIND:<pre')),
				'a statement the server refuses' => array('SELECT <b>probe</b>', array(), array('Query Errors!')),
			);
		}

		public function testShow_SQL_DetailsPrintsTheServersErrorAsText()
		{
			$this->dbg->active(true);
			$this->dbg->logTime('e107_db_debugTest');
			$this->dbg->Mark_Query('SELECT <b>probe</b>', 'PDO', false, array(), 0.0, '');

			$result = $this->sqlDetailsForAMainAdmin();

			$this::assertStringContainsString('Error in query:', $result);
			$this::assertStringNotContainsString('<b>probe</b>', $result);
			$this::assertStringContainsString('near &#039;&lt;b&gt;probe&lt;/b&gt;&#039;', $result);
		}

		public function testShow_SQL_DetailsPrintsEachStatementAsItWasSent()
		{
			$this->dbg->active(true);
			$this->dbg->logTime('e107_db_debugTest');
			$this->dbg->Mark_Query("UPDATE probe SET quote = '&#039;', broken = '\xC3('", 'PDO', true, array(), 0.0, '');

			$result = $this->sqlDetailsForAMainAdmin();

			$this::assertStringContainsString('quote = &#039;&amp;#039;&#039;', $result);
			$this::assertStringContainsString("broken = &#039;\xEF\xBF\xBD(&#039;", $result);
		}

		/**
		 * @return string|false the SQL analysis as a main administrator is shown it
		 */
		private function sqlDetailsForAMainAdmin()
		{
			$restore = $this->withCurrentUser(new e_user_model(array('user_id' => 1, 'user_admin' => 1, 'user_perms' => '0')));

			try
			{
				return $this->dbg->Show_SQL_Details(true);
			}
			finally
			{
				$restore();
			}
		}
	}
