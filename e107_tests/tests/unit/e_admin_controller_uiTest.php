<?php
	/**
	 * e107 website system
	 *
	 * Copyright (C) 2008-2020 e107 Inc (e107.org)
	 * Released under the terms and conditions of the
	 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
	 *
	 */


	class e_admin_controller_uiTest extends \Codeception\Test\Unit
	{
		use \Test\BootedCli;

		/** @var e_admin_controller_ui */
		protected $ui;

		protected function _before()
		{

			try
			{
				$this->ui = $this->make('e_admin_controller_ui');
			}
			catch(Exception $e)
			{
				$this->fail("Couldn't load e_admin_controller_ui object");
			}

		}

		public function testJoinAlias()
		{
			// Simple Join --------------
			$qry = "SELECT u.*, ue.* FROM #user AS u LEFT JOIN #user_extended as ue on u.user_id = ue.user_extended_id";
			$this->ui->joinAlias($qry);

			$actual = $this->ui->getJoinAlias();
			$expected = array (  'user' => 'u',  'user_extended' => 'ue',);
			$this->assertEquals($expected,$actual);

			$actual = $this->ui->getJoinField();
			$expected = array (   'user_id' => 'u.user_id',   'user_extended_id' => 'ue.user_extended_id', );
			$this->assertEquals($expected,$actual);

			// Complex Join

			$qry2 = "SELECT e.*,m.mem_id, m.mem_firstname, m.mem_lastname, cl.cal_appointment_start FROM `#calls` AS e 
			LEFT JOIN `#member` as m ON 
			(
				e.calls_direction = 'Inbound' AND m.mem_status NOT LIKE '%DUP%' AND e.calls_from !='' AND 
				(
					e.calls_from = REPLACE(m.mem_phone_day, '-', '') 
					OR e.calls_from = REPLACE(m.mem_phone_night, '-', '')  
					OR e.calls_from = REPLACE(m.mem_phone_cell , '-', '') 
					OR e.calls_from = REPLACE(m.mem_phone_other1 , '-', '') 
					OR e.calls_from = REPLACE(m.mem_phone_other2 , '-', '')
				)
			
			) 
			LEFT JOIN `#member_calender` AS cl ON 
			(
				e.calls_direction = 'Outbound' AND 
				(
					cl.cal_by_phone = REPLACE(m.mem_phone_day, '-', '') 
					OR cl.cal_by_cell = REPLACE(m.mem_phone_cell , '-', '') 
				)
			
			) ";

			$this->ui->joinAlias($qry2);

			$actual = $this->ui->getJoinAlias();
			$expected = array ( 'user' => 'u',  'user_extended' => 'ue',  'calls' => 'e',  'member' => 'm', 'member_calender' => 'cl', );
			$this->assertEquals($expected,$actual);


			$actual = $this->ui->getJoinField();
			$expected = array (
			  'user_id' => 'u.user_id',
			  'user_extended_id' => 'ue.user_extended_id',
			  'calls_direction' => 'e.calls_direction',
			  'calls_from' => 'e.calls_from',
			  'mem_id' => 'm.mem_id',
			  'mem_firstname' => 'm.mem_firstname',
			  'mem_lastname' => 'm.mem_lastname',
			  'mem_status' => 'm.mem_status',
			  'mem_phone_day' => 'm.mem_phone_day',
			  'mem_phone_night' => 'm.mem_phone_night',
			  'mem_phone_cell' => 'm.mem_phone_cell',
			  'mem_phone_other1' => 'm.mem_phone_other1',
			  'mem_phone_other2' => 'm.mem_phone_other2',
			  'cal_appointment_start' => 'cl.cal_appointment_start',
			  'cal_by_phone' => 'cl.cal_by_phone',
			  'cal_by_cell' => 'cl.cal_by_cell',
			);

			$this->assertEquals($expected,$actual);

		}

		/**
		 * @dataProvider filtersNamedWithMarkup
		 * @param string $filterOptions
		 * @param int $printed
		 */
		public function testTheFilterDebugLinesPrintTheRequestedFilterAsText($filterOptions, $printed)
		{
			$debug = $this->listDebug(array(), '', $filterOptions, e_UC_PUBLIC);

			$this->assertSame($printed, substr_count($debug, '&lt;b&gt;term&lt;/b&gt;'), $debug);
			$this->assertStringNotContainsString('<b>term</b>', $debug);
		}

		/**
		 * @return array filters with no handler, with the handler every list page has, and with markup in the handler's name, each with how many debug lines print the markup
		 */
		public function filtersNamedWithMarkup()
		{
			return array(
				'no handler'     => array('unknown__<b>term</b>', 1),
				'search handler' => array('searchfield__<b>term</b>', 2),
				'handler name'   => array('<b>term</b>__x', 1),
			);
		}

		public function testTheSearchDebugLinesPrintTheRequestedTermAsText()
		{
			$fields = array('user_name' => array('title' => 'Name', '__tableField' => 'u.user_name', 'type' => 'text', 'data' => 'safestr'));
			$debug = $this->listDebug($fields, '<b>term</b>', '', e_UC_PUBLIC);

			$this->assertStringContainsString('@@searchQuery: <b>&lt;b&gt;term&lt;/b&gt;</b>@@', $debug);
			$this->assertStringContainsString('@@Searching for custom search method: ListDebugProbe::handleListUserNameSearch(&lt;b&gt;term&lt;/b&gt;)@@', $debug);
			$this->assertStringContainsString('@@Executing custom search callback <strong>ListDebugProbe::handleListUserNameSearch(&lt;b&gt;term&lt;/b&gt;)</strong>@@', $debug);
			$this->assertSame(1, preg_match('/@@QRY=[^@]*&lt;b&gt;term&lt;\/b&gt;/', $debug), $debug);
			$this->assertStringNotContainsString('<b>term</b>', $debug);
		}

		/**
		 * @dataProvider datePeriodsNamedWithMarkup
		 * @param string $period
		 * @param int $postHtml
		 * @param string $printed
		 */
		public function testTheDateFilterDebugLinesPrintTheRequestedPeriodAsText($period, $postHtml, $printed)
		{
			$fields = array('stamp' => array('title' => 'Stamp', '__tableField' => 'u.stamp', 'type' => 'datestamp', 'data' => 'int'));
			$debug = $this->listDebug($fields, '', 'datestamp__stamp__' . $period, $postHtml);

			$this->assertStringContainsString('@@' . $printed, $debug);
		}

		/**
		 * @return array a period the filter does not know, and one it knows once toDB() has stripped the markup from it, each with who may post HTML (e_UC_PUBLIC, e_UC_NOBODY) and the start of the line it prints
		 */
		public function datePeriodsNamedWithMarkup()
		{
			return array(
				'unknown period' => array('<b>period</b>', 0, '[&lt;b&gt;period&lt;/b&gt;] Between Thu, 01 Jan 70 '),
				'future period'  => array('n<b></b>day', 255, '[n&lt;b&gt;&lt;/b&gt;day] Between now and '),
			);
		}

		/**
		 * @dataProvider offsetsInTheAddress
		 * @param string $from
		 * @param int $expected
		 */
		public function testAListNeverStartsBeforeItsFirstRow($from, $expected)
		{
			require_once(__DIR__ . '/fixtures/AdminUiFilterResponseProbeFixture.php');

			$fields = array('user_name' => array('title' => 'Name', '__tableField' => 'u.user_name', 'type' => 'text', 'data' => 'safestr'));
			$list = new AdminUiFilterResponseProbeFixture($fields, '');

			list($raw, $sql) = $list->listQueriesFrom($from);

			$this->assertSame($expected, $raw['limitFrom']);
			$this->assertStringEndsWith(' LIMIT ' . $expected . ', 50', $sql);
		}

		/**
		 * @return array what the address holds as from, and the offset the list is read from
		 */
		public function offsetsInTheAddress()
		{
			return array(
				'below the first row' => array('-10', 0),
				'a later page'        => array('40', 40),
			);
		}

		/**
		 * Builds a list query in a child at the SQL debug level, the only level the date and query lines print at, for a list with a custom search handler for user_name.
		 *
		 * @param array $fields the list's field declarations
		 * @param string $term the requested search term
		 * @param string $filterOptions the requested filter
		 * @param int $postHtml the class that may post HTML, which decides whether toDB() keeps markup
		 * @return string the debug messages the query left, each between @@ marks
		 */
		private function listDebug(array $fields, $term, $filterOptions, $postHtml)
		{
			$php = "require_once(e_HANDLER.'admin_ui.php'); ";
			$php .= "require_once(" . var_export(__DIR__ . '/fixtures/AdminUiFilterResponseProbeFixture.php', true) . "); ";
			$php .= "e107::coreLan('admin', true); ";
			$php .= "\$_E107['phpunit'] = true; ";
			$php .= "e107::getConfig()->set('post_html', " . (int) $postHtml . "); ";
			$php .= "class ListDebugProbe extends AdminUiFilterResponseProbeFixture { public function handleListUserNameSearch(\$term) { return \"u.user_name = '\$term'\"; } } ";
			$php .= "\$list = new ListDebugProbe(" . var_export($fields, true) . ", " . var_export($term, true) . "); ";
			$php .= "\$list->listQuery(" . var_export($filterOptions, true) . "); ";
			$php .= "echo '@@', implode('@@', (array) e107::getMessage()->get(E_MESSAGE_DEBUG, 'default', true)), '@@';";

			list($output) = $this->runInBootedCliDefining(array('E107_DEBUG_LEVEL' => 2), $php);

			return implode("\n", $output);
		}

	}
