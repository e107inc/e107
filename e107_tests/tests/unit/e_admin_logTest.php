<?php
	/**
	 * e107 website system
	 *
	 * Copyright (C) 2008-2019 e107 Inc (e107.org)
	 * Released under the terms and conditions of the
	 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
	 *
	 */


	class e_admin_logTest extends \Codeception\Test\Unit
	{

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
				$this->assertTrue(false, "Couldn't load e_admin_log object");
			}

			$this->log->__construct();
		}
		public function testAddArray()
		{
			$arr = array('one'=>'two', 'three'=>'four');
			$this->log->addArray($arr)->save('ADD_ARRAY');

			$result = $this->log->getLastLog();

			$this->assertNotEmpty($result['dblog_eventcode']);
			$this->assertSame('ADD_ARRAY', $result['dblog_eventcode']);
			$this->assertSame("Array[!br!]([!br!]    [one] =&gt; two[!br!]    [three] =&gt; four[!br!])[!br!]",$result['dblog_remarks']);

		}
		public function testLogArrayAll()
		{
			$arr = array('one'=>'test', 'two'=>'testing');
			$this->log->logArrayAll('TEST',$arr);

			$result = $this->log->getLastLog();

			$this->assertNotEmpty($result['dblog_eventcode']);

			$this->assertSame('TEST', $result['dblog_eventcode']);
			$this->assertSame("Array[!br!]([!br!]    [one] =&gt; test[!br!]    [two] =&gt; testing[!br!])[!br!]", $result['dblog_remarks']);

		}
		public function testAdd()
		{
			// add to admin_log
			$this->log->add('testAdd Title', "testAdd Message", E_LOG_INFORMATIVE, 'TEST_ADD');
			$result = $this->log->getLastLog();

			$this->assertNotEmpty($result['dblog_eventcode']);

			$this->assertSame('TEST_ADD', $result['dblog_eventcode']);
			$this->assertSame("testAdd Message", $result['dblog_remarks']);
			$this->assertSame('testAdd Title', $result['dblog_title']);

			// add to rolling log (dblog)
			$this->log->rollingLog(true);
			$this->log->add('Rolling Title', "Rolling Message", E_LOG_INFORMATIVE, 'TEST_ROLL',  LOG_TO_ROLLING);
			$result = $this->log->getLastLog(LOG_TO_ROLLING);

			$this->assertNotEmpty($result['dblog_eventcode']);
			$this->assertSame('TEST_ROLL', $result['dblog_eventcode']);
			$this->assertSame("Rolling Message", $result['dblog_remarks']);

			$this->log->rollingLog(false);

		}

		public function testAPreferenceSaveLogsTheCredentialsItChangedMasked()
		{
			$prefid = 'e_admin_logTest';
			$pref = new e_pref($prefid);
			$pref->set('smtp_password', '')
				->set('mail_bounce_pass', '')
				->set('social_login', array())
				->set('sitetag', '')
				->save(false, true, false);

			$since = $this->log->getLastLog();

			$pref->set('smtp_password', 'LogTestSmtpSecret')
				->set('mail_bounce_pass', 'LogTestBounceSecret')
				->set('social_login', array('Facebook' => array('enabled' => 1, 'keys' => array('id' => 'LogTestClientId', 'secret' => 'LogTestSocialSecret'))))
				->set('sitetag', 'LogTestTagline')
				->save(false, true, false);

			$written = e107::getDb()->retrieve('SELECT * FROM #admin_log WHERE dblog_id > '.(int) $since['dblog_id'], true);

			e107::getDb()->delete('core', "e107_name = '".$prefid."'");
			e107::getCache()->clear_sys('Config_'.$prefid);

			$this->assertCount(1, $written);
			$result = $written[0];
			$this->assertSame('PREFS_01', $result['dblog_eventcode']);
			$this->assertStringNotContainsString('LogTestSmtpSecret', $result['dblog_remarks']);
			$this->assertStringNotContainsString('LogTestBounceSecret', $result['dblog_remarks']);
			$this->assertStringNotContainsString('LogTestSocialSecret', $result['dblog_remarks']);
			$this->assertStringContainsString('[smtp_password] =&gt; ********', $result['dblog_remarks']);
			$this->assertStringContainsString('[mail_bounce_pass] =&gt; ********', $result['dblog_remarks']);
			$this->assertStringContainsString('[secret] =&gt; ********', $result['dblog_remarks']);
			$this->assertStringContainsString('LogTestClientId', $result['dblog_remarks']);
			$this->assertStringContainsString('LogTestTagline', $result['dblog_remarks']);
		}

		public function testLogArrayDiffsLogsTheCredentialsItChangedMasked()
		{
			$old = array('mailer' => 'php', 'smtp_password' => 'LogTestOldSmtp', 'mail_bounce_pass' => 'LogTestOldBounce');
			$new = array('mailer' => 'smtp', 'smtp_password' => 'LogTestNewSmtp', 'mail_bounce_pass' => 'LogTestNewBounce');

			$this->assertTrue($this->log->logArrayDiffs($new, $old, 'MAIL_03'));

			$result = $this->log->getLastLog();

			$this->assertSame('MAIL_03', $result['dblog_eventcode']);
			$this->assertStringNotContainsString('LogTestNewSmtp', $result['dblog_remarks']);
			$this->assertStringNotContainsString('LogTestNewBounce', $result['dblog_remarks']);
			$this->assertStringContainsString('[smtp_password] =&gt; ********', $result['dblog_remarks']);
			$this->assertStringContainsString('[mailer] =&gt; smtp', $result['dblog_remarks']);
		}

		public function testARecordUpdateLogsTheCredentialsItChangedMasked()
		{
			$hash = '$2y$12$LogTestNewHashLogTestNewHashLogTestNewHashLogTestNew';
			$new = array('user_password' => $hash, 'page_password' => 'LogTestPagePassword', 'banner_clientpassword' => 'LogTestBannerPassword', 'user_login' => 'LogTestRealName');
			$old = array('user_password' => '$2y$12$LogTestOldHash', 'page_password' => '', 'banner_clientpassword' => '', 'user_login' => '');

			$this->log->addArray($new, $old)->save('ADMINUI_02');

			$result = $this->log->getLastLog();

			$this->assertSame('ADMINUI_02', $result['dblog_eventcode']);
			$this->assertStringNotContainsString('LogTestNewHash', $result['dblog_remarks']);
			$this->assertStringNotContainsString('LogTestPagePassword', $result['dblog_remarks']);
			$this->assertStringNotContainsString('LogTestBannerPassword', $result['dblog_remarks']);
			$this->assertStringContainsString('[user_password] =&gt; ********', $result['dblog_remarks']);
			$this->assertStringContainsString('[page_password] =&gt; ********', $result['dblog_remarks']);
			$this->assertStringContainsString('LogTestRealName', $result['dblog_remarks']);
		}

		public function testAnEventLoggedFromAnArrayMasksTheCredentialsInIt()
		{
			$detail = array(
				'e_cron_pwd'   => 'LogTestCronToken',
				'social_login' => array('Apple' => array('keys' => array('id' => 'LogTestAppleId', 'key_content' => 'LogTestApplePrivateKey'))),
				'secret'       => array('LogTestNestedSecret'),
			);

			$this->log->add('LOGTEST_01', $detail, E_LOG_INFORMATIVE, 'LOGTEST_01');

			$result = $this->log->getLastLog();

			$this->assertSame('LOGTEST_01', $result['dblog_eventcode']);
			$this->assertStringNotContainsString('LogTestCronToken', $result['dblog_remarks']);
			$this->assertStringNotContainsString('LogTestApplePrivateKey', $result['dblog_remarks']);
			$this->assertStringNotContainsString('LogTestNestedSecret', $result['dblog_remarks']);
			$this->assertStringContainsString('LogTestAppleId', $result['dblog_remarks']);
		}

	}
