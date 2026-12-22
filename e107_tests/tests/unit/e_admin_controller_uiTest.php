<?php
	/**
	 * e107 website system
	 *
	 * Copyright (C) 2008-2020 e107 Inc (e107.org)
	 * Released under the terms and conditions of the
	 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
	 *
	 */

	class e_admin_controller_uiTest extends \Test\Unit
	{

		/** @var e_admin_ui */
		protected $ui;
		protected $req;

		protected function _before()
		{
			try
			{
				$this->ui = $this->make(e_admin_ui::class);
				$this->req = $this->make(e_admin_request::class);
				$this->ui->setRequest($this->req);
			}
			catch (Exception $e)
			{
				$this::fail("Couldn't load e_admin_controller_ui object: " . $e->getMessage());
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

			self::assertEquals($expected,$actual);

		}

		public function test_ModifyListQrySearch()
		{

			$listQry = 'SELECT u.* FROM `#user`  WHERE 1 ';
			$filterOptions = '';
			$tablePath = '`#user`.';
			$tableFrom = '`#user`';
			$primaryName = 'user_id';
			$raw = false;
			$orderField = null;
			$qryAsc = null;
			$forceFrom = false;
			$qryFrom = 0;
			$forceTo = false;
			$perPage = 10;
			$qryField = null;
			$isfilter = false;
			$handleAction = 'List';

			$this->ui->setFields([
					'user_id'           => array('title'=>'User ID', '__tableField' => 'u.user_id', 'type'=>'int', 'data'=>'int'),
					'user_name' 		=> array('title' => 'Name',	'__tableField' => 'u.user_name', 'type' => 'text',	 'data'=>'safestr'), // Display name
 		            'user_login' 		=> array('title' => 'Login','__tableField' => 'u.user_login', 'type' => 'text',	 'data'=>'safestr'), // Real name (no real vetting)
 		            'user_phone' 		=> array('title' => 'Phone','__tableField' => 'u.user_phone', 'search'=>true, 'type' => 'text',	 'data'=>'safestr'), // Real name (no real vetting)


 			]);

			// Test single word search term.
			$result = $this->ui->_modifyListQrySearch($listQry, 'admin', $filterOptions, $tablePath,  $tableFrom, $primaryName, $raw, $orderField, $qryAsc, $forceFrom, $qryFrom, $forceTo, $perPage, $qryField,  $isfilter, $handleAction);
			$expected = "SELECT u.* FROM `#user`  WHERE 1  AND  ( u.user_name LIKE '%admin%' OR u.user_login LIKE '%admin%' OR u.user_phone LIKE '%admin%' )  LIMIT 0, 10";
			$this::assertSame($expected, $result);

			// Test multiple word search term.
			$result = $this->ui->_modifyListQrySearch($listQry, 'firstname lastname', $filterOptions, $tablePath,  $tableFrom, $primaryName, $raw, $orderField, $qryAsc, $forceFrom, $qryFrom, $forceTo, $perPage, $qryField,  $isfilter, $handleAction);
			$expected = "SELECT u.* FROM `#user`  WHERE 1  AND  ( ((u.user_name LIKE '%firstname%' OR u.user_login LIKE '%firstname%' OR u.user_phone LIKE '%firstname%') AND (u.user_name LIKE '%lastname%' OR u.user_login LIKE '%lastname%' OR u.user_phone LIKE '%lastname%')) )  LIMIT 0, 10";
			$this::assertSame($expected, $result);

			// Search term in quotes.
			$expected = "SELECT u.* FROM `#user`  WHERE 1  AND  ( u.user_name LIKE '%firstname lastname%' OR u.user_login LIKE '%firstname lastname%' OR u.user_phone LIKE '%firstname lastname%' )  LIMIT 0, 10";

			// Double-quotes.
			$result = $this->ui->_modifyListQrySearch($listQry, '"firstname lastname"', $filterOptions, $tablePath,  $tableFrom, $primaryName, $raw, $orderField, $qryAsc, $forceFrom, $qryFrom, $forceTo, $perPage, $qryField,  $isfilter, $handleAction);
			$this::assertSame($expected, $result);

			// Single-quotes.
			$result = $this->ui->_modifyListQrySearch($listQry, "'firstname lastname'", $filterOptions, $tablePath,  $tableFrom, $primaryName, $raw, $orderField, $qryAsc, $forceFrom, $qryFrom, $forceTo, $perPage, $qryField,  $isfilter, $handleAction);
			$this::assertSame($expected, $result);

			// Single quote as apostophie.
			$result = $this->ui->_modifyListQrySearch($listQry, "burt's", $filterOptions, $tablePath,  $tableFrom, $primaryName, $raw, $orderField, $qryAsc, $forceFrom, $qryFrom, $forceTo, $perPage, $qryField,  $isfilter, $handleAction);
			$expected = "SELECT u.* FROM `#user`  WHERE 1  AND  ( u.user_name LIKE '%burt&#039;s%' OR u.user_login LIKE '%burt&#039;s%' OR u.user_phone LIKE '%burt&#039;s%' )  LIMIT 0, 10";
			$this::assertSame($expected, $result);

			// Raw mode.
			$result = $this->ui->_modifyListQrySearch($listQry, "burt's", $filterOptions, $tablePath,  $tableFrom, $primaryName, true, $orderField, $qryAsc, $forceFrom, $qryFrom, $forceTo, $perPage, $qryField,  $isfilter, $handleAction);
			$expected = array (  'joinWhere' =>
				  array (
				  ),
				  'filter' =>
				  array (
				    0 => 'u.user_name LIKE \'%burt&#039;s%\'',
				    1 => 'u.user_login LIKE \'%burt&#039;s%\'',
				    2 => 'u.user_phone LIKE \'%burt&#039;s%\'',
				  ),
				  'listQrySql' =>
				  array (
				  ),
				  'filterFrom' =>
				  array (
				  ),
				  'search' =>
				  array (
				  ),
				  'tableFromName' => '`#user`',
				  'tableFrom' =>
				  array (
				    0 => '`#user`.*',
				  ),
				  'joinsFrom' =>
				  array (
				  ),
				  'joins' =>
				  array (
				  ),
				  'groupField' => '',
				  'orderField' => '',
				  'orderType' => 'ASC',
				  'limitFrom' => 0,
				  'limitTo' => 10,
				);

			$this::assertSame($expected, $result);


		}

		public function testAMultiWordSearchLeavesOutAFieldThatDeclaresNoData()
		{
			$this->ui->setFields(array(
				'plugin_name'    => array('__tableField' => 'p.plugin_name', 'type' => 'text', 'data' => 'str'),
				'plugin_author'  => array('__tableField' => 'p.plugin_author', 'type' => 'text', 'data' => false),
				'plugin_notes'   => array('__tableField' => 'p.plugin_notes', 'type' => 'text', 'data' => 'str', 'nolist' => true),
				'plugin_untyped' => array('__tableField' => 'p.plugin_untyped', 'type' => 'text'),
			));

			$sql = $this->searchPlugins('alpha beta');

			$this::assertStringContainsString("(p.plugin_name LIKE '%alpha%' OR p.plugin_notes LIKE '%alpha%')", $sql);
			$this::assertStringNotContainsString('plugin_author', $sql);
			$this::assertStringNotContainsString('plugin_untyped', $sql);
		}

		/**
		 * @dataProvider searchesOfMoreThanThreeWords
		 */
		public function testASearchOfMoreThanThreeWordsMatchesThePhrase($term, $phrase)
		{
			$this->ui->setFields(array(
				'plugin_name'  => array('__tableField' => 'p.plugin_name', 'type' => 'text', 'data' => 'str'),
				'plugin_notes' => array('__tableField' => 'p.plugin_notes', 'type' => 'text', 'data' => 'str', 'nolist' => true),
			));

			$this::assertStringContainsString(
				"WHERE  ( ((p.plugin_name LIKE '%".$phrase."%' OR p.plugin_notes LIKE '%".$phrase."%')) ) ",
				$this->searchPlugins($term)
			);
		}

		public function searchesOfMoreThanThreeWords()
		{
			return array(
				'four words'            => array('one two three four', 'one two three four'),
				'five words and a star' => array('one tw* three four five', 'one tw% three four five'),
			);
		}

		public function testThreeWordsWithExtraSpacesAreStillSearchedOneByOne()
		{
			$this->ui->setFields(array(
				'plugin_name' => array('__tableField' => 'p.plugin_name', 'type' => 'text', 'data' => 'str'),
			));

			$this::assertStringContainsString(
				"((p.plugin_name LIKE '%one%') AND (p.plugin_name LIKE '%0%') AND (p.plugin_name LIKE '%three%'))",
				$this->searchPlugins('one  0 three')
			);
		}

		public function testAMultiWordSearchKeepsWhatACustomSearchHandlerMatches()
		{
			require_once(__DIR__ . '/fixtures/AdminUiBanlistSearchFixture.php');
			$this->ui = $this->make(AdminUiBanlistSearchFixture::class);
			$this->ui->setRequest($this->req);
			$this->ui->setFields(array(
				'banlist_ip'     => array('__tableField' => 'p.banlist_ip', 'type' => 'text', 'data' => 'str'),
				'banlist_reason' => array('__tableField' => 'p.banlist_reason', 'type' => 'text', 'data' => 'str'),
			));

			$this::assertStringContainsString(
				"( banlist_ip = 'failed login' OR ((p.banlist_ip LIKE '%failed%' OR p.banlist_reason LIKE '%failed%') AND (p.banlist_ip LIKE '%login%' OR p.banlist_reason LIKE '%login%')) )",
				$this->searchPlugins('failed login')
			);
		}

		/**
		 * @param string $term
		 * @return string the list query for a search with no filter chosen
		 */
		private function searchPlugins($term)
		{
			return $this->ui->_modifyListQrySearch('SELECT p.* FROM `#plugin` AS p', $term, '', 'p.', '`#plugin` AS p', 'plugin_id', false, null, null, false, 0, false, 10, null, false, 'List');
		}

		public function test_ModifyListQrySearchField()
		{
			$listQry = 'SELECT u.* FROM `#user`  WHERE 1 ';
			$filterOptions = '';
			$tablePath = '`#user`.';
			$tableFrom = '`#user`';
			$primaryName = 'user_id';
			$raw = false;
			$orderField = null;
			$qryAsc = null;
			$forceFrom = false;
			$qryFrom = 0;
			$forceTo = false;
			$perPage = 10;
			$qryField = null;
			$isfilter = false;
			$handleAction = 'List';

			// Simulate a custom search handler for user_phone
			$this->ui = $this->make(e_admin_ui::class, array(
				'handleListSearchfieldFilter' => function ($field)
				{
					$search = $this->ui->getQuery('searchquery');
					return "u.user_phone LIKE '%custom_phone_" .  $search . "%'";
				},
			));

			$this->ui->setFields([
					'user_id'           => array('title'=>'User ID', '__tableField' => 'u.user_id', 'type'=>'int', 'data'=>'int'),
					'user_name' 		=> array('title' => 'Name',	'__tableField' => 'u.user_name', 'type' => 'text',	 'data'=>'safestr'), // Display name
 		            'user_login' 		=> array('title' => 'Login','__tableField' => 'u.user_login', 'type' => 'text',	 'data'=>'safestr'), // Real name (no real vetting)
 		            'user_phone' 		=> array('title' => 'Phone','__tableField' => 'u.user_phone', 'search'=>true, 'type' => 'text',	 'data'=>'safestr'), // Real name (no real vetting)


 			]);
			// Search Specific Field Test

			$this->req->setAction('List');
			$this->req->setQuery('searchquery', '5551234');
			$this->ui->setRequest($this->req);

		    // Test custom search specifically for user_phone
		    $filterOptions = 'searchfield__user_phone';
		    $result = $this->ui->_modifyListQrySearch($listQry, '5551234', $filterOptions, $tablePath, $tableFrom, $primaryName, $raw, $orderField, $qryAsc, $forceFrom, $qryFrom, $forceTo, $perPage, $qryField, $isfilter, $handleAction);

		    // Expected result when the custom search handler is used
		    $expected = "SELECT u.* FROM `#user`  WHERE 1  AND u.user_phone LIKE '%custom_phone_5551234%' LIMIT 0, 10";
		    $this::assertSame($expected, $result);


		}

		/**
		 * Replays a list query the banlist admin page once ran, recorded with its inputs and the SQL it produced.
		 *
		 * @dataProvider recordedListQueries
		 * @param string $file
		 */
		public function testModifyListQrySearchReproducesARecordedQuery($file)
		{
			require_once(__DIR__ . '/fixtures/AdminUiBanlistSearchFixture.php');
			$this->ui = $this->make(AdminUiBanlistSearchFixture::class);
			$this->ui->setRequest($this->req);

			$data = json_decode(file_get_contents($file), true);
			$this::assertNotNull($data, basename($file) . ' does not decode: ' . json_last_error_msg());

			$call = $data['methodInvocation'];
			$prepared = $data['preProcessedData'];

			if(!empty($prepared['listOrder']))
			{
				$this->ui->setListOrder($prepared['listOrder']);
			}

			$this->ui->setFields($prepared['fields']);

			if(!empty($call['searchTerm']))
			{
				$this->ui->setQuery('searchquery', $call['searchTerm']);
			}

			if(!empty($call['handleAction']))
			{
				$this->req->setAction($call['handleAction']);
			}

			$query = $this->ui->_modifyListQrySearch(
				$call['listQry'], $call['searchTerm'], $call['filterOptions'], $call['tablePath'],
				$call['tableFrom'], $call['primaryName'], $call['raw'], $call['orderField'],
				$call['qryAsc'], $call['forceFrom'], $call['qryFrom'], $call['forceTo'],
				$call['perPage'], $call['qryField'], $call['isfilter'], $call['handleAction']
			);

			$this::assertEquals($data['expected'], $query);
		}

		/**
		 * @return array one case per file under _data/e_admin_ui/_modifyListQrySearch/, named for it
		 */
		public function recordedListQueries()
		{
			$cases = array();

			foreach(glob(codecept_data_dir('e_admin_ui/_modifyListQrySearch/*.json')) as $file)
			{
				$cases[basename($file, '.json')] = array($file);
			}

			if(empty($cases))
			{
				throw new RuntimeException('No recorded list queries to replay under _data/e_admin_ui/_modifyListQrySearch/');
			}

			return $cases;
		}

		/**
		 * @dataProvider filtersNamedWithMarkup
		 * @param string $filterOptions
		 * @param int $printed
		 */
		public function testTheFilterDebugLinesPrintTheRequestedFilterAsText($filterOptions, $printed)
		{
			$debug = $this->listDebug(array(), '', $filterOptions, e_UC_PUBLIC);

			$this::assertSame($printed, substr_count($debug, '&lt;b&gt;term&lt;/b&gt;'), $debug);
			$this::assertStringNotContainsString('<b>term</b>', $debug);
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

			$this::assertStringContainsString('@@searchQuery: <b>&lt;b&gt;term&lt;/b&gt;</b>@@', $debug);
			$this::assertStringContainsString('@@Searching for custom search method: ListDebugProbe::handleListUserNameSearch(&lt;b&gt;term&lt;/b&gt;)@@', $debug);
			$this::assertStringContainsString('@@Executing custom search callback <strong>ListDebugProbe::handleListUserNameSearch(&lt;b&gt;term&lt;/b&gt;)</strong>@@', $debug);
			$this::assertSame(1, preg_match('/@@QRY=[^@]*&lt;b&gt;term&lt;\/b&gt;/', $debug), $debug);
			$this::assertStringNotContainsString('<b>term</b>', $debug);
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

			$this::assertStringContainsString('@@' . $printed, $debug);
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
			$php .= "e107::getConfig()->set('post_html', " . (int) $postHtml . "); ";
			$php .= "class ListDebugProbe extends AdminUiFilterResponseProbeFixture { public function handleListUserNameSearch(\$term) { return \"u.user_name = '\$term'\"; } } ";
			$php .= "\$list = new ListDebugProbe(" . var_export($fields, true) . ", " . var_export($term, true) . "); ";
			$php .= "\$list->listQuery(" . var_export($filterOptions, true) . "); ";
			$php .= "echo '@@', implode('@@', (array) e107::getMessage()->get(E_MESSAGE_DEBUG, 'default', true)), '@@';";

			list($output) = $this->runInBootedCliDefining(array('E107_DEBUG_LEVEL' => 2), $php);

			return implode("\n", $output);
		}

	}
