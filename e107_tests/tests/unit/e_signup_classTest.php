<?php
	/**
	 * e107 website system
	 *
	 * Copyright (C) 2008-2019 e107 Inc (e107.org)
	 * Released under the terms and conditions of the
	 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
	 *
	 */


	class e_signup_classTest extends \Test\Unit
	{

		/** The password the fixture account is created with. */
		const RESEND_PASSWORD = 'resend-fixture-password';

		/** @var e_signup */
		protected $sup;

		/** @var array preference values as they were before a test changed them */
		protected $restorePrefs = array();

		protected function _before()
		{
			require_once(e_HANDLER."user_handler.php");
			require_once(e_HANDLER."e_signup_class.php");
			try
			{
				$this->sup = $this->make('e_signup');
			}
			catch(Exception $e)
			{
				$this->assertTrue(false, "Couldn't load e_signup object");
			}

			$this->sup->__construct();

		}

		protected function _after()
		{
			if(empty($this->restorePrefs))
			{
				return;
			}

			$config = e107::getConfig();

			foreach($this->restorePrefs as $key => $value)
			{
				$config->set($key, $value);
			}

			$config->save(false, true);

			$this->restorePrefs = array();

			$this->syncRollingLog();
		}

		public function testProcessActivationLink()
		{
			$sess = '1234567890';
			$insert = array(
				'user_id'   => 0,
				'user_name' => 'e_signup_class',
				'user_loginname'    => 'e_signup',
				'user_email'        => 'test@test.com',
				'user_sess' => $sess,
				'user_ban' => USER_REGISTERED_NOT_VALIDATED,
			);

			$num = e107::getDb()->insert('user', $insert);

			$this->assertGreaterThan(0,$num);

			$result = $this->sup->processActivationLink('activate.'.$num.'.'.$sess);
			$this->assertEquals('success', $result);

			$result = $this->sup->processActivationLink('activate.'.$num.'.'.$sess);
			$this->assertEquals('exists', $result);

			$result = $this->sup->processActivationLink('activate.'.($num + 1).'.'.$sess);
			$this->assertEquals('invalid', $result);

			$this->sup->processActivationLink('activate.'.($num + 1).'.'.$sess.".fr");
			$this->assertEquals("Privacy Policy", LAN_SIGNUP_122, "Language file failed to load.");


		}


		public function emptyReducingCodeProvider()
		{
			return array(
				'a control character' => array("\x01"),
				'a space'             => array(' '),
				'a newline'           => array("\n"),
			);
		}


		/**
		 * @dataProvider emptyReducingCodeProvider
		 * @param string $code a code toDB() reduces to an empty one, which the main administrator holds
		 */
		public function testAnEmptyReducingActivationCodeActivatesNobodyAndLiftsNoBan($code)
		{
			$id = $this->haveAccount('bannedbystander', 'bannedbystander@example.com', USER_BANNED, '');
			$before = $this->userTableSnapshot();

			$result = $this->sup->processActivationLink('activate.0.'.$code);
			$after = $this->userTableSnapshot();
			$this->deleteUser($id);

			$this->assertEquals($before, $after, 'an empty-reducing activation code must leave every account as it was, the banned one still banned');
			$this->assertEquals('invalid', $result, 'an empty-reducing activation code must match no account at id 0');
		}

		public function testABannedAccountStaysBannedWhenItsOwnCodeIsReplayed()
		{
			$code = 'Bn7kQ2xT9wR4mL6pA1sD3fG5hJ8cV0zE';

			$this->assertLinkLeavesTheAccountAsItWas(USER_BANNED, $code, $code, 'invalid');
		}

		/** An admin can set a pending account active before its link is followed, which leaves the code in place. */
		public function testAnAccountActivatedBeforeItsLinkWasFollowedIsToldItIsActive()
		{
			$code = 'Ad5mN8qR2tW4yB6dF1hJ3lK7sV9xC0eG';

			$this->assertLinkLeavesTheAccountAsItWas(USER_VALIDATED, $code, $code, 'exists');
		}

		/** A case-insensitive lookup would let a pending code in another letter case activate the account. */
		public function testACaseVariantOfAPendingCodeDoesNotActivateTheAccount()
		{
			$code = 'aB3dE5gH7jK9mN1pQ2sT4vW6xY8zC0eF';

			$this->assertLinkLeavesTheAccountAsItWas(USER_REGISTERED_NOT_VALIDATED, $code, strtoupper($code), 'invalid');
		}

		public function testAPendingAccountIsActivatedByItsOwnCodeAndNothingElseChanges()
		{
			$code = 'Pk4mZ8qR2tW6yB1dF3hJ5lN7sV9xC0eG';
			$before = $this->userTableSnapshot();
			$id = $this->haveAccount('pendingok', 'pendingok@example.com', USER_REGISTERED_NOT_VALIDATED, $code);

			$result = $this->sup->processActivationLink('activate.'.$id.'.'.$code);
			$after = $this->userTableSnapshot();
			$this->deleteUser($id);
			$state = $after[$id];
			unset($after[$id]);

			$this->assertEquals('success', $result, 'a pending account must be activated by its own code');
			$this->assertEquals('0', $state[0], 'an activated account is no longer banned');
			$this->assertEquals('', $state[1], 'an activated account no longer carries an activation code');
			$this->assertEquals($before, $after, 'activating one account must change no other account');
		}


		/**
		 * The resend form checked the password itself, so a guess left none of
		 * the evidence the same guess leaves on the login form.
		 */
		public function testAWrongResendPasswordLeavesWhatAWrongLoginLeaves()
		{
			$name = 'resendvictim';
			$email = $name.'@example.com';

			$this->haveAccount($name, $email);
			$this->havePrefs(array('user_reg_veri' => 1, 'roll_log_active' => 1));

			require_once(e_HANDLER.'login.php');

			$start = $this->failureEvidenceFor($name);

			$lg = new userlogin();
			$lg->login($name, 'not-the-password', 0, '', true);

			$afterLogin = $this->failureEvidenceFor($name);

			$out = $this->runResend($name, 'not-the-password', 'moved-'.$email);

			$afterResend = $this->failureEvidenceFor($name);

			$fromLogin = $this->evidenceAdded($start, $afterLogin);
			$fromResend = $this->evidenceAdded($afterLogin, $afterResend);

			$this->assertStringNotContainsString(LAN_INCORRECT_PASSWORD, $out,
				'the resend form told the visitor their password was wrong, which says the account exists');

			$this->assertTrue(in_array(true, $fromLogin, true),
				'the login form recorded nothing at all, so there is nothing to compare against');

			$this->assertSame($fromLogin, $fromResend,
				'a wrong resend password did not leave the evidence a wrong login leaves');

			$this->assertSame($email, $this->valueOf($name, 'user_email'),
				'the wrong password still moved the account to another address');
		}


		/**
		 * A login menu rendered after the answer would otherwise say a login failed, which only an account that exists can cause.
		 */
		public function testAWrongResendPasswordLeavesTheLoginMenuNothingToSay()
		{
			$name = 'resendquiet';
			$email = $name.'@example.com';

			$this->haveAccount($name, $email);
			$this->havePrefs(array('user_reg_veri' => 1));

			$out = $this->runResend($name, 'not-the-password', 'moved-'.$email,
				'echo "LOGINMESSAGE=[".(defined("LOGINMESSAGE") ? LOGINMESSAGE : "")."]";');

			$this->assertStringContainsString('LOGINMESSAGE=[]', $out,
				'the wrong resend password left a login failure message for the rest of the page: '.$out);
		}


		/**
		 * The account's own password still moves the address when the stored
		 * hash is in a format the site no longer prefers, where CheckPassword()
		 * answers with a replacement hash instead of TRUE.
		 */
		public function testARightResendPasswordMovesTheAddressAndIsNotCounted()
		{
			$name = 'resendmember';
			$email = $name.'@example.com';
			$moved = 'moved-'.$email;

			$this->haveAccount($name, $email);
			$this->havePrefs(array('user_reg_veri' => 1, 'roll_log_active' => 1, 'passwordEncoding' => 1));

			$before = $this->failureEvidenceFor($name);

			$this->runResend($name, self::RESEND_PASSWORD, $moved);

			$this->assertSame($before, $this->failureEvidenceFor($name),
				'a correct password was recorded as a failed login');

			$this->assertSame($moved, $this->valueOf($name, 'user_email'),
				'the correct password did not move the account to the new address');
		}


		public function testTheResendPreviewShowsTheMembersNameAndAddressAsText()
		{
			$this->havePrefs(array('user_reg_veri' => 1, 'allowEmailLogin' => 1));
			$id = $this->haveAccount('resendpreviewtext', '"<em>ann</em>"@example.com');
			e107::getDb()->createQueryBuilder()->update('user')->set('user_name', '<em>Ann</em>')->where('user_id', $id)->execute();

			$page = $this->runResend('resendpreviewtext', '', '');
			$mail = (string) substr($page, 0, strpos($page, '</html>'));

			$this->assertStringContainsString(' &lt;em&gt;Ann&lt;/em&gt;,<br />', $mail);
			$this->assertStringContainsString('<b> "&lt;em&gt;ann&lt;/em&gt;"@example.com </b>', $mail);
			$this->assertStringNotContainsString('<em>', $mail);
		}


		/** Runs as the main administrator, so it covers the preview arm; SignupResendCest covers the guest's. */
		public function testTheResendPreviewLeavesTheAccountsPasswordAlone()
		{
			$name = 'resendkeepspassword';
			$id = $this->haveAccount($name, $name.'@example.com');
			$this->havePrefs(array('user_reg_veri' => 1, 'signup_option_password' => 0));

			$before = $this->valueOf($name, 'user_password');

			$out = $this->runResend($name, '', '');

			$this->assertNotFalse(strpos($out, 'signup.php?activate.'.$id),
				'the resend never rendered the activation email for this account: '.$out);

			$this->assertSame($before, $this->valueOf($name, 'user_password'),
				'the resend preview replaced the password of an account it was only asked to preview');
		}


		/**
		 * @param string $name
		 * @param string $email
		 * @param int $ban the account's user_ban; pending unless given
		 * @param string $sess the account's user_sess
		 * @return int user id
		 */
		private function haveAccount($name, $email, $ban = USER_REGISTERED_NOT_VALIDATED, $sess = 'resend-fixture-session')
		{
			$id = e107::getDb()->createQueryBuilder()->insert('user')->insertGetId(array(
				'user_name'      => $name,
				'user_loginname' => $name,
				'user_login'     => $name,
				'user_email'     => $email,
				'user_password'  => md5(self::RESEND_PASSWORD),
				'user_join'      => time(),
				'user_ban'       => $ban,
				'user_class'     => '',
				'user_sess'      => $sess,
			));

			$this->assertNotEmpty($id, 'could not write the account this test needs');

			return (int) $id;
		}


		/**
		 * @param array $prefs set for this test and restored after it
		 * @return void
		 */
		private function havePrefs($prefs)
		{
			$config = e107::getConfig();

			foreach($prefs as $key => $value)
			{
				$this->restorePrefs[$key] = e107::getPref($key);
				$config->set($key, $value);
			}

			$config->save(false, true);

			$this->syncRollingLog();
		}


		/**
		 * The log object read the preference once, when it was built.
		 *
		 * @return void
		 */
		private function syncRollingLog()
		{
			e107::getLog()->rollingLog(!empty(e107::getPref('roll_log_active')));
		}


		/**
		 * @param string $name
		 * @param string $column
		 * @return string what that column currently carries for the account
		 */
		private function valueOf($name, $column)
		{
			return e107::getDb()->createQueryBuilder()
				->select($column)->from('user')->where('user_loginname', $name)->fetchOne();
		}


		/**
		 * @param string $name
		 * @return array how much of each kind of failure evidence names $name
		 */
		private function failureEvidenceFor($name)
		{
			$notes = e107::getDb()->createQueryBuilder()
				->select('dblog_remarks')->from('dblog')
				->where('dblog_eventcode', 'LOGIN')
				->fetchAll();

			$failures = e107::getDb()->createQueryBuilder()
				->select('gen_chardata')->from('generic')
				->where('gen_type', 'failed_login')
				->fetchAll();

			return array(
				'note'    => $this->rowsMentioning($notes, 'dblog_remarks', $name),
				'failure' => $this->rowsMentioning($failures, 'gen_chardata', $name),
			);
		}


		/**
		 * @param array $rows
		 * @param string $column
		 * @param string $name
		 * @return int
		 */
		private function rowsMentioning($rows, $column, $name)
		{
			$found = 0;

			foreach($rows as $row)
			{
				if(strpos($row[$column], $name) !== false)
				{
					$found++;
				}
			}

			return $found;
		}


		/**
		 * @param array $before from {@see e_signup_classTest::failureEvidenceFor()}
		 * @param array $after from {@see e_signup_classTest::failureEvidenceFor()}
		 * @return array which kinds of evidence the attempt in between added
		 */
		private function evidenceAdded($before, $after)
		{
			$added = array();

			foreach($after as $kind => $count)
			{
				$added[$kind] = $count > $before[$kind];
			}

			return $added;
		}


		/**
		 * Posts the resend form in its own request, because its duplicate-address
		 * branch ends in message_handler(), which exits.
		 *
		 * @param string $name what the visitor typed in the identifier field
		 * @param string $password what the visitor typed in the password field
		 * @param string $newEmail the address the visitor asks the account to be moved to
		 * @param string $then PHP run in the same request once the form has answered
		 * @return string everything the request wrote
		 */
		private function runResend($name, $password, $newEmail, $then = '')
		{
			$post = array(
				'submit_resend'   => 1,
				'resend_email'    => $name,
				'resend_newemail' => $newEmail,
				'resend_password' => $password,
			);

			$php  = '$userMethods = e107::getUserSession(); ';
			$php .= 'e107::coreLan("signup"); ';
			$php .= '$_POST = '.var_export($post, true).'; ';
			$php .= "require_once('".addslashes(APP_PATH.'/e107_handlers/e_signup_class.php')."'); ";
			$php .= '$signup = new e_signup(); $signup->run("resend"); '.$then;

			list($output, ) = $this->runInBootedCli($php);

			return implode("\n", $output);
		}


		public function testTheResendPreviewNamesTheAddressAsText()
		{
			$name = 'resendnamesaddress';
			$this->haveAccount($name, '"<i>o\'neill</i>"@example.com');
			$this->havePrefs(array('user_reg_veri' => 1));

			$this->assertNotFalse(strpos($this->runResend($name, '', ''), ' &quot;&lt;i&gt;o&#039;neill&lt;/i&gt;&quot;@example.com - '));
		}


		/**
		 * @param int $ban the account's user_ban
		 * @param string $stored the account's user_sess
		 * @param string $linkCode the code the link carries
		 * @param string $expected what the link must answer
		 * @return void
		 */
		private function assertLinkLeavesTheAccountAsItWas($ban, $stored, $linkCode, $expected)
		{
			$id = $this->haveAccount('activationlinktarget', 'activationlinktarget@example.com', $ban, $stored);

			$result = $this->sup->processActivationLink('activate.'.$id.'.'.$linkCode);
			$after = $this->userTableSnapshot();
			$this->deleteUser($id);

			$this->assertEquals(array((string) $ban, $stored, ''), $after[$id], 'the link must leave the account\'s ban, code and classes as they were');
			$this->assertEquals($expected, $result, 'the link must answer '.$expected.' for this account');
		}


		/**
		 * @return array every account's ban, session and classes, keyed by user id
		 */
		private function userTableSnapshot()
		{
			$snap = array();

			foreach(e107::getDb()->createQueryBuilder()->select('*')->from('user')->fetchAll() as $row)
			{
				$snap[(int) $row['user_id']] = array((string) $row['user_ban'], (string) $row['user_sess'], (string) $row['user_class']);
			}

			ksort($snap);

			return $snap;
		}


		/**
		 * @param int $id
		 * @return void
		 */
		private function deleteUser($id)
		{
			e107::getDb()->createQueryBuilder()->delete('user')->where('user_id', (int) $id)->execute();
		}

	}
