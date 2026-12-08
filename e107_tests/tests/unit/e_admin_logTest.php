<?php
	/**
	 * e107 website system
	 *
	 * Copyright (C) 2008-2019 e107 Inc (e107.org)
	 * Released under the terms and conditions of the
	 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
	 *
	 */


	class e_admin_logTest extends \Test\Unit
	{

		/** The event code the booted children roll, and the rows {@see e_admin_logTest::_after()} takes back out. */
		const ROLLED = 'TEST_SELF';

		/** @var e_admin_log */
		protected $log;


		protected function _before()
		{

			try
			{
				$this->log = $this->make('e_admin_log');
			}
			catch(Exception $e)
			{
				$this::fail("Couldn't load e_admin_log object");
			}

			$this->log->__construct();
		}

		protected function _after()
		{
			e107::getDb()->createQueryBuilder()->delete('dblog')->where('dblog_eventcode', self::ROLLED)->execute();
		}
		public function testAddArray()
		{
			$arr = array('one'=>'two', 'three'=>'four');
			$this->log->addArray($arr)->save('ADD_ARRAY');

			$result = $this->log->getLastLog();

			$this::assertNotEmpty($result['dblog_eventcode']);
			$this::assertSame('ADD_ARRAY', $result['dblog_eventcode']);
			$this::assertSame("Array[!br!]([!br!]    [one] =&gt; two[!br!]    [three] =&gt; four[!br!])[!br!]",$result['dblog_remarks']);

		}

		public function testSetUser()
		{
			$arr = array('one'=>'two', 'three'=>'four');

			$this->log->addArray($arr)->setUser(5, 'testuser')->save('ADD_W_USER');

			$result = $this->log->getLastLog();

			$this::assertNotEmpty($result['dblog_eventcode']);
			$this::assertSame('ADD_W_USER', $result['dblog_eventcode']);
			$this::assertEquals(5, $result['dblog_user_id']);

		}
		public function testLogArrayAll()
		{
			$arr = array('one'=>'test', 'two'=>'testing');
			$this->log->logArrayAll('TEST',$arr);

			$result = $this->log->getLastLog();

			$this::assertNotEmpty($result['dblog_eventcode']);

			$this::assertSame('TEST', $result['dblog_eventcode']);
			$this::assertSame("Array[!br!]([!br!]    [one] =&gt; test[!br!]    [two] =&gt; testing[!br!])[!br!]", $result['dblog_remarks']);

		}
		public function testAdd()
		{
			// add to admin_log
			$this->log->add('testAdd Title', "testAdd Message", E_LOG_INFORMATIVE, 'TEST_ADD');
			$result = $this->log->getLastLog();

			$this::assertNotEmpty($result['dblog_eventcode']);

			$this::assertSame('TEST_ADD', $result['dblog_eventcode']);
			$this::assertSame("testAdd Message", $result['dblog_remarks']);
			$this::assertSame('testAdd Title', $result['dblog_title']);

			// add to rolling log (dblog)
			$this->log->rollingLog(true);
			$this->log->add('Rolling Title', "Rolling Message", E_LOG_INFORMATIVE, 'TEST_ROLL',  LOG_TO_ROLLING);
			$result = $this->log->getLastLog(LOG_TO_ROLLING);

			$this::assertNotEmpty($result['dblog_eventcode']);
			$this::assertSame('TEST_ROLL', $result['dblog_eventcode']);
			$this::assertSame("Rolling Message", $result['dblog_remarks']);

			$this->log->rollingLog(false);

		}

		/**
		 * The main admin's visit to admin_log.php is left out of the rolling log wherever the admin area is served from, and only that page's.
		 */
		public function testViewingTheLogPageRollsNothing()
		{
			self::assertSame(0, $this->rolledFor('/', array(), '/e107_admin/admin_log.php'),
				'Viewing admin_log.php under the default admin folder rolled the visit into the rolling log.');

			self::assertSame(0, $this->rolledFor('/sub/', array('ADMIN_DIRECTORY' => 'mysite_admin/'), '/sub/mysite_admin/admin_log.php'),
				'Viewing admin_log.php on a site in a subfolder, under a renamed admin folder, rolled the visit into the rolling log, because '
				. 'the check that leaves the page out compared the request with the default address rather than the configured one.');

			self::assertSame(0, $this->rolledFor('/', array('ADMIN_HTTP' => 'https://example.test/panel/'), '/panel/admin_log.php'),
				'Viewing admin_log.php where the admin area is served from an address of its own rolled the visit into the rolling log.');

			self::assertSame(1, $this->rolledFor('/sub/', array('ADMIN_DIRECTORY' => 'mysite_admin/'), '/sub/mysite_admin/admin.php'),
				'Another admin page rolled nothing, so the rolling log was never on and the cases above would pass whatever the check compared.');

			self::assertSame(1, $this->rolledFor('/', array('ADMIN_DIRECTORY' => 'mysite_admin/'), '/e107_admin/admin_log.php'),
				'The default address was left out on a site whose admin folder is renamed, so the check matches more than the configured page.');
		}

		public function testTheLogPageStillStopsWhenTheCallerAsksTo()
		{
			list($output, $status) = $this->eventIn('/', array(), '/e107_admin/admin_log.php', true);

			self::assertSame(0, $status, implode("\n", $output));
			self::assertSame(array(), preg_grep('/^ROLLED:/', $output),
				'addEvent() returned on the log page when its caller asked it to stop, because leaving the visit out of the rolling log left the method.');
		}

		/**
		 * @param string $webRoot
		 * @param array $dirs
		 * @param string $requestUri
		 * @return int the rows the one event added
		 */
		private function rolledFor($webRoot, array $dirs, $requestUri)
		{
			list($output) = $this->eventIn($webRoot, $dirs, $requestUri, false);

			return self::reportedAfter($output, 'ROLLED:', "the child for $requestUri");
		}

		/**
		 * Rolls one event in a booted child serving $requestUri from a site at $webRoot, with $dirs set in e107's folder map after the boot; the child prints ROLLED: and the rows the event added once addEvent() returns.
		 *
		 * @param string $webRoot e_HTTP
		 * @param array $dirs folder map entries, e.g. ADMIN_DIRECTORY, which a CLI child otherwise takes from the suite's own config
		 * @param string $requestUri
		 * @param bool $finished what addEvent() is told about stopping
		 * @return array the output lines, then the exit status
		 */
		private function eventIn($webRoot, array $dirs, $requestUri, $finished)
		{
			$count = "e107::getDb()->createQueryBuilder()->from('dblog')->where('dblog_eventcode', '".self::ROLLED."')->count()";
			$php = "foreach(".var_export($dirs, true)." as \$key => \$dir) { e107::getInstance()->e107_dirs[\$key] = \$dir; } "
				. "e107::getLog()->rollingLog(true); "
				. "\$before = $count; "
				. "echo 'SERVED:', json_encode(e_REQUEST_HTTP), PHP_EOL; "
				. "e107::getLog()->addEvent(4, -1, '".self::ROLLED."', 'Rolled', 'e_admin_logTest', ".var_export($finished, true).", LOG_TO_ROLLING); "
				. "echo 'ROLLED:', json_encode((int) ($count - \$before)), PHP_EOL;";

			$result = $this->runInBootedCliDefining(array('e_HTTP' => $webRoot), $php, '', array('REQUEST_URI' => $requestUri));

			self::assertSame($requestUri, self::reportedAfter($result[0], 'SERVED:', "the child for $requestUri"),
				'The child served another address than the one it was handed, so this case measured nothing.');

			return $result;
		}

	}
