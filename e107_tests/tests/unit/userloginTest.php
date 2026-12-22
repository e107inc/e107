<?php


	class userloginTest extends \Test\Unit
	{

		/** Fixture password; e107 reads any 32-character hash as PASSWORD_E107_MD5. */
		const FIXTURE_PASS = 'never-used-by-these-tests';

		/** user_join that makes the signup token an md5 of the form 0e[0-9]{30}. */
		const MAGIC_JOIN = 18194810;

		/** @var userlogin */
		protected $lg;

		/** @var string|null online_user_id of a row a test put on the online list */
		private $onlineUserId;

		/** @var int[] accounts a test added */
		private $userIds = array();

		protected function _after()
		{
			if($this->userIds)
			{
				e107::getDb()->createQueryBuilder()->delete('user')->whereIn('user_id', $this->userIds)->execute();
			}

			if(null !== $this->onlineUserId)
			{
				e107::getDb()->createQueryBuilder()->delete('online')->where('online_user_id', $this->onlineUserId)->execute();
			}
		}

		protected function _before()
		{

			try
			{
				/** @var userlogin lg */
				$this->lg = $this->make('userlogin');
			}

			catch(Exception $e)
			{
				$this->assertTrue(false, $e->getMessage());
			}

			$this->lg->__construct();

		}
		public function testLogin()
		{
			$tests = array(
				0 => array(
					'username'      => 'invalid_user',
					'userpass'      => '',
					'autologin'     => 0,
					'noredirect'    => true, 
					'response'      => '',
					'_expected_'    => false
				),
				1 => array(
					'username'      => \Helper\AdminLogin::ADMIN_USER,
					'userpass'      => \Helper\AdminLogin::ADMIN_PASS,
					'autologin'     => 0,
					'noredirect'    => true,
					'response'      => '',
					'_expected_'    => true
				),
			);
			
			foreach($tests as $var)
			{
				$result = $this->lg->login($var['username'], $var['userpass'], $var['autologin'], $var['response'], $var['noredirect']);
				$this->assertSame($var['_expected_'], $result);
			}

		}

		public function testLoginNewUser()
		{

				e107::getConfig()->set('user_new_period', 3)->save(false,true); // set new user period to 3 days.

				$insert = array(
					'user_name'			=> 'newuser',
					'user_email'		=> 'newuser@newuser.com',
					'user_loginname'	=> 'newuser',
					'user_password'		=> md5('newuser'),
					'user_login'		=> 'newuser',
					'user_join'			=> strtotime('5 days ago'),
					'user_class'        => e_UC_NEWUSER.',3,'.e_UC_MODS,

				);

				$newid = e107::getDb()->insert('user',$insert);
				$this->assertNotEmpty($newid);

				$result = $this->lg->login('newuser', 'newuser', 0, '', true);
				$this->assertTrue($result);

				$class = e107::getDb()->retrieve('user', 'user_class', "user_id = ".$newid);

				$this->assertSame("3,248", $class); // new user class was removed!


		}

		/**
		 * GHSA-9gr7-g6pw-5244: 'provider' arrived as the $autologin argument, which
		 * class2.php fills from $_POST, and checkUserPassword() returns true for it
		 * without looking at a password.
		 */
		public function testProviderModeIsNotSelectableThroughLogin()
		{
			$xup = 'Facebook_100000000000001';
			$this->haveProviderUser('xupvictim', $xup);

			$lg = new userlogin();

			$this->assertFalse($lg->login($xup, '', 'provider', '', true));
			$this->assertSame(array(), $lg->getUserData());
		}

		/**
		 * The mode itself still works for the OAuth callback that owns it.
		 */
		public function testLoginProviderAdmitsTheLinkedAccount()
		{
			$xup = 'Facebook_100000000000002';
			$id = $this->haveProviderUser('xupmember', $xup);

			$lg = new userlogin();

			$this->assertTrue($lg->loginProvider($xup));

			$data = $lg->getUserData();
			$this->assertSame($id, (int) $data['user_id']);
		}

		/**
		 * The flag the mode now travels on must not survive the call that set it,
		 * or the next login on the same instance inherits a password-free session.
		 */
		public function testProviderFlagDoesNotLeakIntoTheNextLogin()
		{
			$xup = 'Facebook_100000000000003';
			$this->haveProviderUser('xupleak', $xup);

			$lg = new userlogin();
			$lg->loginProvider('Facebook_no-such-identifier');

			$this->assertFalse($lg->login($xup, '', 0, '', true));
		}

		/**
		 * GHSA-c33m item 3: the force-login token was compared with !=, and PHP
		 * compares two numeric strings numerically, so a stored token of the form
		 * 0e[0-9]{30} matched any password that also reads as zero. "0e0" is not
		 * empty(), so the blank-field guard does not catch it either.
		 */
		public function testSignupTokenIsNotMatchedByANumericLookalike()
		{
			$this->haveProviderUser('xupmagic', '', self::MAGIC_JOIN);

			$token = md5('xupmagic'.md5(self::FIXTURE_PASS).self::MAGIC_JOIN);
			$this->assertTrue($token == '0e0', 'fixture no longer yields a 0e-form token');

			$lg = new userlogin();

			$this->assertFalse($lg->login('xupmagic', '0e0', 'signup', '', true));
		}

		/**
		 * @dataProvider namesStoredInTwoForms
		 */
		public function testAMemberSignsInByWhatTheyTypeHoweverItIsStored($allowEmailLogin, $typed, array $stored)
		{
			$id = $this->haveUser($stored + array('user_name' => 'maryobrien', 'user_loginname' => 'maryobrien', 'user_email' => 'mary@example.test'));

			$this->assertSame($id, $this->signedInAs($allowEmailLogin, $typed));
		}

		public function namesStoredInTwoForms()
		{
			$encoded = array('user_loginname' => 'mary&#039;s', 'user_email' => 'mary.o&#039;brien@example.test');

			return array(
				'an address stored encoded, where only that is allowed' => array(1, "mary.o'brien@example.test", $encoded),
				'an address stored encoded, where both are allowed'     => array(2, "mary.o'brien@example.test", $encoded),
				'a login name stored encoded'                           => array(0, "mary's", $encoded),
				'a login name with an ampersand'                        => array(0, 'mary&co', array('user_loginname' => 'mary&amp;co')),
				'an imported address stored as typed'                   => array(1, "mary.o'brien@example.test", array('user_email' => "mary.o'brien@example.test")),
			);
		}

		public function testTheEncodedAccountIsTheOneThatSignsInWhereBothFormsExist()
		{
			$this->haveUser(array('user_name' => 'imported', 'user_loginname' => "mary's", 'user_email' => 'imported@example.test'));
			$id = $this->haveUser(array('user_name' => 'edited', 'user_loginname' => 'mary&#039;s', 'user_email' => 'edited@example.test'));

			$this->assertSame($id, $this->signedInAs(0, "mary's"));
		}

		/**
		 * @param int $allowEmailLogin the preference
		 * @param string $typed login name or address
		 * @return int|null id of the member who is signed in
		 */
		private function signedInAs($allowEmailLogin, $typed)
		{
			$restore = $this->withCorePrefs(array('allowEmailLogin' => $allowEmailLogin));

			try
			{
				$lg = new userlogin();

				if(!$lg->login($typed, self::FIXTURE_PASS, 0, '', true))
				{
					return null;
				}

				$data = $lg->getUserData();

				return (int) $data['user_id'];
			}
			finally
			{
				$restore();
			}
		}

		/**
		 * @param string $name
		 * @param string $xup
		 * @param int|null $join defaults to now
		 * @return int user id
		 */
		private function haveProviderUser($name, $xup, $join = null)
		{
			return $this->haveUser(array(
				'user_name'      => $name,
				'user_loginname' => $name,
				'user_login'     => $name,
				'user_email'     => $name.'@example.com',
				'user_join'      => $join === null ? time() : $join,
				'user_xup'       => $xup,
			));
		}

		/**
		 * @param array $fields column => value, over an active member's
		 * @return int user id
		 */
		private function haveUser(array $fields)
		{
			$id = e107::getDb()->createQueryBuilder()->insert('user')->insertGetId(\Test\Rows::user($fields + array(
				'user_password' => md5(self::FIXTURE_PASS),
				'user_join'     => time(),
				'user_ban'      => USER_VALIDATED,
				'user_class'    => '',
			)));

			$this->assertNotEmpty($id);
			$this->userIds[] = (int) $id;

			return (int) $id;
		}


		public function testErrorMessages()
		{
			$result = $this->lg->test();

			foreach($result as $var)
			{
				$this->assertNotEmpty($var);
			}

		}

		/**
		 * #6302: with file sessions and Track Online on, an account on the online list was refused a sign-in, and every refusal counted towards the failed-login ban.
		 */
		public function testDisallowMultiLoginAdmitsAnAccountAlreadyOnline()
		{
			$admin = e107::getDb()->createQueryBuilder()->select('user_id', 'user_name')->from('user')
				->where('user_loginname', \Helper\AdminLogin::ADMIN_USER)->fetchRow();
			$this->onlineUserId = $admin['user_id'].'.'.$admin['user_name'];

			e107::getDb()->createQueryBuilder()->insert('online')->values(array(
				'online_timestamp' => time(),
				'online_user_id'   => $this->onlineUserId,
				'online_ip'        => e107::getIpHandler()->ipEncode('203.0.113.9'),
				'online_location'  => '',
			))->execute();

			$restore = $this->withCorePrefs(array('disallowMultiLogin' => 1, 'session_save_method' => 'files', 'track_online' => 1));

			try
			{
				$this->assertTrue($this->lg->login(\Helper\AdminLogin::ADMIN_USER, \Helper\AdminLogin::ADMIN_PASS, 0, '', true));
			}
			finally
			{
				$restore();
			}
		}


	}
