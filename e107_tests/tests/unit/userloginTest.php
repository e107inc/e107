<?php


	class userloginTest extends \Codeception\Test\Unit
	{
		use \Test\CorePrefs;

		/** Fixture password; e107 reads any 32-character hash as PASSWORD_E107_MD5. */
		const FIXTURE_PASS = 'never-used-by-these-tests';

		/** user_join that makes the signup token an md5 of the form 0e[0-9]{30}. */
		const MAGIC_JOIN = 18194810;

		/** @var userlogin */
		protected $lg;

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
					'username'      => 'e107',
					'userpass'      => 'e107',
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

				$restorePrefs = $this->withCorePrefs(array('user_new_period' => 3));

				try
				{
					$result = $this->lg->login('newuser', 'newuser', 0, '', true);
				}
				finally
				{
					$restorePrefs();
				}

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

		public function testAMemberWhoseMailBouncedIsShownTheirAddressAsText()
		{
			$xup = 'Facebook_100000000000077';
			$id = $this->haveProviderUser('bouncedmember', $xup);
			$sql = e107::getDb();
			$sql->update('user', "user_email='".$sql->escape('"<i>o\'neill</i>"@example.com')."', user_ban=".USER_EMAIL_BOUNCED.' WHERE user_id='.$id);

			e107::getMessage()->reset(false, false, true);
			$lg = new userlogin();

			$this->assertTrue($lg->loginProvider($xup));
			$this->assertStringContainsString('&quot;&lt;i&gt;o&#039;neill&lt;/i&gt;&quot;@example.com', e107::getMessage()->mergeWithSession(true)->render('default', E_MESSAGE_WARNING, false));
		}

		public function testAnAccountSetToDeletedDoesNotSignInUntilItIsActiveAgain()
		{
			$xup = 'Facebook_100000000000704';
			$id = $this->haveProviderUser('setdeleted', $xup);

			e107::getDb()->update('user', 'user_ban='.USER_BOUNCED_RESET.' WHERE user_id='.$id);
			$lg = new userlogin();
			$this->assertFalse($lg->loginProvider($xup));
			$this->assertSame(array(), $lg->getUserData());

			e107::getDb()->update('user', 'user_ban='.USER_VALIDATED.' WHERE user_id='.$id);
			$lg = new userlogin();
			$this->assertTrue($lg->loginProvider($xup));
		}

		/**
		 * Accounts deleted before the user plugin cleared user_xup still carry it.
		 */
		public function testAnAccountItsOwnerDeletedDoesNotSignInThroughItsProvider()
		{
			$xup = 'Facebook_100000000000014';
			$id = $this->haveProviderUser('xupdeleted', $xup);
			e107::getDb()->update('user', 'user_ban=5 WHERE user_id='.$id);

			$lg = new userlogin();

			$this->assertFalse($lg->loginProvider($xup));
			$this->assertSame(array(), $lg->getUserData());
		}

		public function testUpgradingTheUserPluginClearsAccountsDeletedBefore()
		{
			$xup = 'Facebook_100000000000005';
			$deleted = $this->haveProviderUser('xupcleared', $xup);
			$member = $this->haveProviderUser('Deleted-Login-0', 'Facebook_100000000000006');
			$sql = e107::getDb();
			$sql->update('user', "user_loginname='Deleted-Login-".$deleted."', user_ban=3, user_class='3', user_admin=1, user_perms='4' WHERE user_id=".$deleted);
			$sql->update('user', "user_class='3' WHERE user_id=".$member);

			require_once(e_PLUGIN.'user/user_setup.php');
			$setup = new user_setup();
			$this->assertTrue($setup->upgrade_required());
			$setup->upgrade_post();
			$this->assertFalse($setup->upgrade_required());

			$columns = 'user_xup, user_class, user_admin, user_perms';
			$row = $sql->retrieve('user', $columns, 'user_id='.$deleted);
			$this->assertSame('||0|', implode('|', $row));
			$row = $sql->retrieve('user', $columns, 'user_id='.$member);
			$this->assertSame('Facebook_100000000000006|3|0|', implode('|', $row));

			$closed = $sql->retrieve('user', 'user_ban, user_email, user_password', 'user_id='.$deleted);
			$this->assertSame('5|', $closed['user_ban'].'|'.$closed['user_email']);
			$this->assertNotSame(md5(self::FIXTURE_PASS), $closed['user_password']);

			$sql->update('user', "user_class='3', user_ban=".USER_VALIDATED." WHERE user_id=".$deleted);
			$this->assertTrue($setup->upgrade_required());
			$setup->upgrade_post();
			$row = $sql->retrieve('user', $columns, 'user_id='.$deleted);
			$this->assertSame('||0|', implode('|', $row));
			$this->assertSame(USER_VALIDATED, (int) $sql->retrieve('user', 'user_ban', 'user_id='.$deleted));
		}

		/**
		 * As array(the linked member's name, which their identity ends with, the identity that is not theirs).
		 *
		 * @return array<string, string[]>
		 */
		public function identitiesThatResembleAnother()
		{
			return array(
				'a number sign more'     => array('xupresembled1', 'OpenID_https://id.e107help.test#/xupresembled1'),
				'an equals sign more'    => array('xupresembled2', 'OpenID_https://id.e107help.test/=xupresembled2'),
				'the word OR more'       => array('xupresembled3', 'OpenID_https://id.e107help.test OR /xupresembled3'),
				'an accent more'         => array('xupresembled4', "OpenID_https://id.e107h\xC3\xA9lp.test/xupresembled4"),
				'capital letters'        => array('xupresembled5', 'OpenID_https://id.e107help.test/XUPRESEMBLED5'),
			);
		}

		/**
		 * @dataProvider identitiesThatResembleAnother
		 * @param string $name
		 * @param string $xup
		 */
		public function testLoginProviderRefusesAnIdentityThatOnlyResemblesTheLinkedOne($name, $xup)
		{
			$this->haveProviderUser($name, 'OpenID_https://id.e107help.test/'.$name);

			$lg = new userlogin();

			$this->assertFalse($lg->loginProvider($xup));
			$this->assertSame(array(), $lg->getUserData());
		}

		public function testLoginProviderAdmitsAnIdentityWithSignsALoginNameMayNotHold()
		{
			$xup = 'OpenID_https://id.e107help.test/?user=member#2026';
			$id = $this->haveProviderUser('xupsigns', $xup);

			$lg = new userlogin();

			$this->assertTrue($lg->loginProvider($xup));

			$data = $lg->getUserData();
			$this->assertSame($id, (int) $data['user_id']);
		}

		public function testLoginProviderAdmitsTheProvidersNameInAnotherLetterCase()
		{
			$this->haveProviderUser('xupcase', 'Facebook_100000000000004');

			$lg = new userlogin();

			$this->assertTrue($lg->loginProvider('facebook_100000000000004'));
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

		public function testACaptchaAnswerThatCannotBeClaimedFailsTheLogin()
		{
			$result = $this->loginWithAnUnclaimableCaptcha('login', 'logcode', true);

			$this->assertStringContainsString(rtrim(secure_image::SPENT_DIRECTORY, '/'), (string) $result);
		}

		public function testACaptchaAnswerThatCannotBeClaimedOpensTheAdminArea()
		{
			$this->assertTrue($this->loginWithAnUnclaimableCaptcha('admin', 'admincode', true));
		}

		public function testAWrongCaptchaAnswerFailsTheAdminLoginWhereNoneCanBeClaimed()
		{
			$this->assertNotTrue($this->loginWithAnUnclaimableCaptcha('admin', 'admincode', false));
		}

		/**
		 * Signs in with a CAPTCHA while the folder that records used answers cannot be created.
		 *
		 * @param string $area for {@see userlogin::setSecureImageMode()}
		 * @param string $pref the setting that puts a CAPTCHA on that area's form
		 * @param bool $right whether the answer typed is the right one
		 * @return bool|string what {@see userlogin::login()} returned
		 */
		private function loginWithAnUnclaimableCaptcha($area, $pref, $right)
		{
			$config = e107::getConfig();
			$before = $config->get($pref);
			$directory = e_CACHE_CONTENT.rtrim(secure_image::SPENT_DIRECTORY, '/');
			$aside = $directory.'-'.uniqid();

			if(is_dir($directory))
			{
				rename($directory, $aside);
			}

			touch($directory);

			try
			{
				$config->set($pref, 1);
				$captcha = e107::getSecureImg();
				$_POST['rand_num'] = $captcha->createCode();
				$_POST['code_verify'] = $captcha->getSecret().($right ? '' : 'x');
				$this->lg->setSecureImageMode($area);
				$this->lg->test();

				return $this->lg->login('e107', 'e107', 0, '', true);
			}
			finally
			{
				unlink($directory);

				if(is_dir($aside))
				{
					rename($aside, $directory);
				}

				unset($_POST['rand_num'], $_POST['code_verify']);
				$config->set($pref, $before);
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
			$id = e107::getDb()->insert('user', array(
				'user_name'      => $name,
				'user_loginname' => $name,
				'user_login'     => $name,
				'user_email'     => $name.'@example.com',
				'user_password'  => md5(self::FIXTURE_PASS),
				'user_join'      => $join === null ? time() : $join,
				'user_ban'       => USER_VALIDATED,
				'user_class'     => '',
				'user_xup'       => $xup,
			));

			$this->assertNotEmpty($id);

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


	}
