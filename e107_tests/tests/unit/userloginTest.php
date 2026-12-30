<?php

	use e107\Passkey\Passkeys;
	use Test\SoftwareAuthenticator;

	class userloginTest extends \Test\Unit
	{
		use \Test\MemberRows;
		use \Test\PasskeyFixtures;

		/** Fixture password; e107 reads any 32-character hash as PASSWORD_E107_MD5. */
		const FIXTURE_PASS = 'never-used-by-these-tests';

		/** How many statements signing an account in with its password costs where passkeys take no part. */
		const SIGN_IN_STATEMENTS = 2;

		/** A documentation address, which the passkey sign-ins come from; outside the range {@see \Test\Unit::nextVisitorAddress()} hands to booted children, whose failed sign-ins would count towards its ban. */
		const PASSKEY_TEST_IP = '203.0.113.77';

		/** @var callable[] what puts back the prefs, the event listeners and the passkey service a passkey test changed */
		private $restore = array();

		/** user_join that makes the signup token an md5 of the form 0e[0-9]{30}. */
		const MAGIC_JOIN = 18194810;

		/** @var userlogin */
		protected $lg;

		/** @var string|null online_user_id of a row a test put on the online list */
		private $onlineUserId;

		protected function _after()
		{
			if(null !== $this->onlineUserId)
			{
				e107::getDb()->createQueryBuilder()->delete('online')->where('online_user_id', $this->onlineUserId)->execute();
			}

			foreach(array_reverse($this->restore) as $restore)
			{
				$restore();
			}

			$this->restore = array();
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

		public function testAMemberWhoseMailBouncedIsShownTheirAddressAsText()
		{
			$xup = 'Facebook_100000000000077';
			$id = $this->haveProviderUser('bouncedmember', $xup);
			e107::getDb()->createQueryBuilder()->update('user')
				->set('user_email', '"<i>o\'neill</i>"@example.com')
				->set('user_ban', USER_EMAIL_BOUNCED)
				->where('user_id', $id)
				->execute();

			e107::getMessage()->reset(false, false, true);
			$lg = new userlogin();

			$this->assertTrue($lg->loginProvider($xup));
			$this->assertStringContainsString('&quot;&lt;i&gt;o&#039;neill&lt;/i&gt;&quot;@example.com', e107::getMessage()->mergeWithSession(true)->render('default', E_MESSAGE_WARNING, false));
		}

		public function testAnAccountSetToDeletedDoesNotSignInUntilItIsActiveAgain()
		{
			$xup = 'Facebook_100000000000704';
			$id = $this->haveProviderUser('setdeleted', $xup);

			e107::getDb()->createQueryBuilder()->update('user')->set('user_ban', USER_BOUNCED_RESET)->where('user_id', $id)->execute();
			$lg = new userlogin();
			$this->assertFalse($lg->loginProvider($xup));
			$this->assertSame(array(), $lg->getUserData());

			e107::getDb()->createQueryBuilder()->update('user')->set('user_ban', USER_VALIDATED)->where('user_id', $id)->execute();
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
			e107::getDb()->createQueryBuilder()->update('user')->set('user_ban', 5)->where('user_id', $id)->execute();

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
			$sql->createQueryBuilder()->update('user')->set('user_loginname', 'Deleted-Login-'.$deleted)->set('user_ban', 3)->set('user_class', '3')->set('user_admin', 1)->set('user_perms', '4')->where('user_id', $deleted)->execute();
			$sql->createQueryBuilder()->update('user')->set('user_class', '3')->where('user_id', $member)->execute();

			require_once(e_PLUGIN.'user/user_setup.php');
			$setup = new user_setup();
			$this->assertTrue($setup->upgrade_required());
			$setup->upgrade_post();
			$this->assertFalse($setup->upgrade_required());

			$kept = function($id) use ($sql)
			{
				return implode('|', $sql->createQueryBuilder()->select('user_xup', 'user_class', 'user_admin', 'user_perms')->from('user')->where('user_id', $id)->fetchRow());
			};
			$this->assertSame('||0|', $kept($deleted));
			$this->assertSame('Facebook_100000000000006|3|0|', $kept($member));

			$closed = $sql->createQueryBuilder()->select('user_ban', 'user_email', 'user_password')->from('user')->where('user_id', $deleted)->fetchRow();
			$this->assertSame('5|', $closed['user_ban'].'|'.$closed['user_email']);
			$this->assertNotSame(md5(self::FIXTURE_PASS), $closed['user_password']);

			$sql->createQueryBuilder()->update('user')->set('user_class', '3')->set('user_ban', USER_VALIDATED)->where('user_id', $deleted)->execute();
			$this->assertTrue($setup->upgrade_required());
			$setup->upgrade_post();
			$this->assertSame('||0|', $kept($deleted));
			$this->assertSame(USER_VALIDATED, (int) $sql->createQueryBuilder()->select('user_ban')->from('user')->where('user_id', $deleted)->fetchOne());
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

		public function testAPasskeySignsInItsMember()
		{
			list($id, $authenticator) = $this->haveAMemberWithAPasskey('pkmember');
			list($response, $ticket) = $this->answerOf($authenticator);

			$lg = new userlogin();

			$this->assertTrue($lg->loginPasskey($response, $ticket, true));
			$this->assertSame($id, (int) $lg->getUserData()['user_id']);
			$this->assertSame('0', $lg->getUserData()['user_admin']);
			$this->assertGreaterThan(0, (int) $this->passkeyOf($id)['passkey_last_used'], 'the use was recorded');
		}

		public function testAPasskeySignsInAnAdministrator()
		{
			list($id, $authenticator) = $this->haveAMemberWithAPasskey('pkadmin');
			e107::getDb()->createQueryBuilder()->update('user')->set('user_admin', 1)->set('user_perms', '0')->where('user_id', $id)->execute();
			list($response, $ticket) = $this->answerOf($authenticator);

			$lg = new userlogin();

			$this->assertTrue($lg->loginPasskey($response, $ticket, true));
			$this->assertSame($id, (int) $lg->getUserData()['user_id']);
			$this->assertSame('1', $lg->getUserData()['user_admin']);
		}

		public function testAPasskeySignInAnswersEachAccountStatusAsAPasswordSignInDoes()
		{
			foreach(array(USER_VALIDATED, USER_BANNED, USER_REGISTERED_NOT_VALIDATED, USER_EMAIL_BOUNCED, USER_BOUNCED_RESET, USER_TEMPORARY_ACCOUNT) as $ban)
			{
				$name = 'pkstatus'.$ban;
				list($id, $authenticator) = $this->haveAMemberWithAPasskey($name);
				e107::getDb()->createQueryBuilder()->update('user')->set('user_ban', $ban)->set('user_password', md5(self::FIXTURE_PASS))->where('user_id', $id)->execute();
				list($response, $ticket) = $this->answerOf($authenticator);

				$byPassword = $this->outcomeOf(function () use ($name) { return (new userlogin())->login($name, self::FIXTURE_PASS, 0, '', true); });
				$byPasskey = $this->outcomeOf(function () use ($response, $ticket) { return (new userlogin())->loginPasskey($response, $ticket, true); });

				$this->assertSame($byPassword, $byPasskey, 'user_ban '.$ban);
				$this->assertSame($byPasskey[0], (int) $this->passkeyOf($id)['passkey_last_used'] > 0, 'the use was recorded, user_ban '.$ban);
			}
		}

		public function testEachVetoStopsAPasskeySignInBeforeAnyoneIsSignedIn()
		{
			foreach(array('preuserlogin' => false, 'user_validlogin' => true) as $event => $used)
			{
				list($id, $authenticator) = $this->haveAMemberWithAPasskey('pkveto'.$event);
				list($response, $ticket) = $this->answerOf($authenticator);
				$this->haveListeners(array($event => 'veto', 'login' => 'hear'));

				$this->assertFalse((new userlogin())->loginPasskey($response, $ticket, true), $event);
				$this->assertSame(array(), userloginTestListener::$heard, $event);
				$this->assertSame($used, (int) $this->passkeyOf($id)['passkey_last_used'] > 0, 'whether the use was recorded, '.$event);
			}
		}

		public function testPreuserloginIsGivenTheLoginName()
		{
			list($id, $authenticator) = $this->haveAMemberWithAPasskey('pkpreuser');
			list($response, $ticket) = $this->answerOf($authenticator);
			$this->haveListeners(array('preuserlogin' => 'hear'));

			$this->assertTrue((new userlogin())->loginPasskey($response, $ticket, true));
			$this->assertSame(array(array('preuserlogin', 'pkpreuser')), userloginTestListener::$heard);
		}

		public function testARefusedAnswerIsCountedAsAFailedSignInNamingWhyAndNothingSent()
		{
			list($id, $authenticator) = $this->haveAMemberWithAPasskey('pkrefused');
			list($response, $ticket) = $this->answerOf($authenticator, array('signature' => 'not the signature'));

			$lg = new userlogin();

			$this->assertFalse($lg->loginPasskey($response, $ticket, true));
			$this->assertSame(array(str_replace('[x]', 'response', LAN_LOGIN_PASSKEY_NOTE).' ::: '.LAN_LOGIN_1.':'), self::failedSignInNotes(e107::getIPHandler()->getIP()));
			$this->assertSame(array(LAN_LOGIN_PASSKEY_REFUSED), e107::getMessage()->get('error', 'default', true));
			$this->assertSame(array(), $lg->getUserData());
		}

		public function testRefusedAnswersReachingTheLimitBanTheAddress()
		{
			$this->havePrefs(array('autoban' => 1, 'failed_login_limit' => 3, 'ban_durations' => array(eIPHandler::BAN_TYPE_LOGINS => 1)));
			$this->haveAMemberWithAPasskey('pkban');
			$lg = new userlogin();

			for($attempt = 1; $attempt <= 3; $attempt++)
			{
				$this->assertFalse($lg->loginPasskey('{}', e107::getPasskeys()->beginSignIn()->getTicket(), true));
			}

			$this->assertSame(0, $this->loginBans());

			$this->assertFalse($lg->loginPasskey('{}', e107::getPasskeys()->beginSignIn()->getTicket(), true));
			$this->assertSame(1, $this->loginBans());
		}

		public function testWronglyTypedPasskeyArgumentsAreRefusedAndCountNothing()
		{
			$this->haveAMemberWithAPasskey('pktyped');
			$ticket = e107::getPasskeys()->beginSignIn()->getTicket();

			foreach(array(array(null, $ticket), array(array(), $ticket), array('{}', null), array('{}', 7)) as $arguments)
			{
				try
				{
					(new userlogin())->loginPasskey($arguments[0], $arguments[1], true);
					$this->fail('Accepted '.var_export($arguments, true));
				}
				catch(InvalidArgumentException $expected)
				{
					$this->assertSame(array(), self::failedSignInNotes(e107::getIPHandler()->getIP()));
				}
			}
		}

		public function testATicketThatWillNotOpenOrWasUsedAsksToTryAgainAndCountsNothing()
		{
			list($id, $authenticator) = $this->haveAMemberWithAPasskey('pkticket');
			list($response, $ticket) = $this->answerOf($authenticator);
			$this->assertTrue((new userlogin())->loginPasskey($response, $ticket, true));

			foreach(array('spent' => $ticket, 'unreadable' => 'not a ticket') as $fault => $refused)
			{
				$this->assertFalse((new userlogin())->loginPasskey($response, $refused, true), $fault);
				$this->assertSame(array(), self::failedSignInNotes(e107::getIPHandler()->getIP()), $fault);
				$this->assertSame(array(LAN_PASSKEY_FORM_EXPIRED), e107::getMessage()->get('error', 'default', true), $fault);
			}
		}

		public function testAPasskeySignInWritesTheSignInToTheUserAudit()
		{
			$this->restore[] = $this->withCorePrefs(array('user_audit_opts' => array(USER_AUDIT_LOGIN => 1)));
			list($id, $authenticator) = $this->haveAMemberWithAPasskey('pkaudit');
			list($response, $ticket) = $this->answerOf($authenticator);

			$this->assertTrue((new userlogin())->loginPasskey($response, $ticket, true));

			$remarks = e107::getDb()->createQueryBuilder()->select('dblog_remarks')->from('audit_log')
				->where('dblog_eventcode', 'USER_'.USER_AUDIT_LOGIN)->where('dblog_user_id', $id)->fetchAll();
			e107::getDb()->createQueryBuilder()->delete('audit_log')->where('dblog_user_id', $id)->execute();

			$this->assertCount(1, $remarks);
			$this->assertStringContainsString('[type] => passkey', $remarks[0]['dblog_remarks']);
			$this->assertStringContainsString('[login_name] => pkaudit', $remarks[0]['dblog_remarks']);
		}

		public function testThePasskeyWayInCannotBeChosenThroughLogin()
		{
			list($id) = $this->haveAMemberWithAPasskey('pkchosen');

			foreach(array('passkey', 'provider', 'signup', true, 1) as $autologin)
			{
				$lg = new userlogin();

				$this->assertFalse($lg->login('pkchosen', '', $autologin, '', true), var_export($autologin, true));
				$this->assertSame(array(), $lg->getUserData(), var_export($autologin, true));
			}
		}

		public function testAfterPasskeySignInsOnTheSameObjectAPasswordSignInChecksThePasswordAgain()
		{
			list(, $authenticator) = $this->haveAMemberWithAPasskeyAndAPassword('pkthenpassword');
			list($response, $ticket) = $this->answerOf($authenticator);
			list($refused, $refusedTicket) = $this->answerOf($authenticator, array('signature' => 'not the signature'));
			$lg = new userlogin();
			$this->assertTrue($lg->loginPasskey($response, $ticket, true));
			$this->assertFalse($lg->loginPasskey($refused, $refusedTicket, true));

			$this->assertFalse($lg->login('pkthenpassword', '', 0, '', true), 'no password');
			$this->assertFalse($lg->login('pkthenpassword', 'not the password', 0, '', true), 'a wrong password');
			$this->assertTrue($lg->login('pkthenpassword', self::FIXTURE_PASS, 0, '', true), 'the password');
		}

		public function testAPasskeySignInAdmitsAnAccountAlreadyOnlineAsAPasswordSignInDoes()
		{
			list($id, $authenticator) = $this->haveAMemberWithAPasskey('pkonline');
			$this->onlineUserId = $id.'.pkonline';
			e107::getDb()->createQueryBuilder()->insert('online')->values(array(
				'online_timestamp' => time(),
				'online_user_id'   => $this->onlineUserId,
				'online_ip'        => e107::getIpHandler()->ipEncode('203.0.113.9'),
				'online_location'  => '',
			))->execute();
			$this->restore[] = $this->withCorePrefs(array('disallowMultiLogin' => 1, 'session_save_method' => 'files', 'track_online' => 1));
			list($response, $ticket) = $this->answerOf($authenticator);

			$this->assertTrue((new userlogin())->loginPasskey($response, $ticket, true));
		}

		public function testTheCurrentUserModelHoldsTheAccountOnlyOnceAPasskeySignedItIn()
		{
			list($id, $authenticator) = $this->haveAMemberWithAPasskey('pkmodel');
			$this->haveListeners(array('user_validlogin' => 'veto', 'user_login' => 'hear'));
			list($response, $ticket) = $this->answerOf($authenticator);
			$model = new e_user();
			$this->assertFalse($model->isUser(), 'a guest to begin with');

			$this->assertFalse($model->loginPasskey($response, $ticket));
			$this->assertFalse($model->isUser(), 'still a guest after a refused sign-in');
			$this->assertSame(array(), userloginTestListener::$heard);

			$this->haveListeners(array('user_login' => 'hear'));
			list($response, $ticket) = $this->answerOf($authenticator);

			$this->assertTrue($model->loginPasskey($response, $ticket));
			$this->assertSame($id, (int) $model->getId());
			$this->assertSame(array(array('user_login', (string) $id)), array_map(function ($heard) { return array($heard[0], $heard[1]['user_id']); }, userloginTestListener::$heard));
		}

		public function testTheCurrentUserModelRefusesWhilePasskeysAreUnavailable()
		{
			list($id, $authenticator) = $this->haveAMemberWithAPasskey('pkmodeloff');
			list($response, $ticket) = $this->answerOf($authenticator);
			e107::setRegistry('core/e107/passkeys', $this->examplePasskeys(true, false));
			$model = new e_user();

			$this->assertFalse($model->loginPasskey($response, $ticket));
			$this->assertFalse($model->isUser());
			$this->assertSame('0', $this->passkeyOf($id)['passkey_last_used']);
		}

		public function testTheCurrentUserModelOfASignedInMemberIsLeftAsItIs()
		{
			$model = new e_user();
			$model->setData(array('user_id' => 7, 'user_name' => 'signed in'));
			$this->haveAMemberWithAPasskey('pkmodelin');
			$calls = array();
			$refusals = array();
			e107::setRegistry('core/e107/passkeys', new \Test\RecordingPasskeys($this->examplePasskeys(true), $calls, $refusals));

			$this->assertTrue($model->loginPasskey('{}', 'a ticket'));
			$this->assertSame(7, (int) $model->getId());
			$this->assertSame(array(), $calls);
		}

		public function testTheRightPasswordOfAnAccountThatAlwaysAsksForAPasskeySignsNobodyIn()
		{
			$this->haveAMemberWhoAlwaysAsks('pkasks');
			$this->haveListeners(array('preuserlogin' => 'hear', 'user_validlogin' => 'hear', 'login' => 'hear'));
			$lg = new userlogin();

			$outcome = $this->outcomeOf(function () use ($lg) { return $lg->login('pkasks', self::FIXTURE_PASS, 1, '', true); });

			$this->assertSame(array(false, array('error' => array(LAN_LOGIN_PASSKEY_REQUIRED)), array()), $outcome);
			$this->assertSame(array(), $lg->getUserData());
			$this->assertSame(array(), userloginTestListener::$heard, 'no event of a sign-in, so no session and no cookie');
			$this->assertSame(array(), self::failedSignInNotes(e107::getIPHandler()->getIP()));
		}

		public function testEveryOtherSignInThatUserloginMakesStopsTheSameWay()
		{
			list($id) = $this->haveAMemberWhoAlwaysAsks('pkways');
			$xup = 'Facebook_100000000000008';
			e107::getDb()->createQueryBuilder()->update('user')->set('user_xup', $xup)->where('user_id', $id)->execute();
			$row = e107::getDb()->createQueryBuilder()->select('user_name', 'user_password', 'user_join')->from('user')->where('user_id', $id)->fetchRow();
			$token = md5($row['user_name'].$row['user_password'].$row['user_join']);
			$this->haveListeners(array('preuserlogin' => 'hear', 'user_validlogin' => 'hear', 'login' => 'hear'));

			foreach(array(
				'provider' => function () use ($xup) { $lg = new userlogin(); return array($lg->loginProvider($xup), $lg->getUserData()); },
				'signup'   => function () use ($token) { $lg = new userlogin(); return array($lg->login('pkways', $token, 'signup', '', true), $lg->getUserData()); },
			) as $way => $signIn)
			{
				$this->assertSame(array(array(false, array()), array('error' => array(LAN_LOGIN_PASSKEY_REQUIRED)), array()), $this->outcomeOf($signIn), $way);
			}

			$this->assertSame(array(), userloginTestListener::$heard);
			$this->assertSame(array(), self::failedSignInNotes(e107::getIPHandler()->getIP()));
		}

		public function testAPasskeySignsInAnAccountThatAlwaysAsksForOne()
		{
			list($id, $authenticator) = $this->haveAMemberWhoAlwaysAsks('pkaskspasskey');
			list($response, $ticket) = $this->answerOf($authenticator);
			$lg = new userlogin();

			$this->assertTrue($lg->loginPasskey($response, $ticket, true));
			$this->assertSame($id, (int) $lg->getUserData()['user_id']);
		}

		public function testStoppedSignInsAreNotCountedTowardsABan()
		{
			$this->havePrefs(array('autoban' => 1, 'failed_login_limit' => 2, 'ban_durations' => array(eIPHandler::BAN_TYPE_LOGINS => 1)));
			$this->haveAMemberWhoAlwaysAsks('pkasksban');

			for($attempt = 1; $attempt <= 3; $attempt++)
			{
				$this->assertFalse((new userlogin())->login('pkasksban', self::FIXTURE_PASS, 0, '', true));
			}

			$this->assertSame(array(), self::failedSignInNotes(e107::getIPHandler()->getIP()));
			$this->assertSame(0, $this->loginBans());
			$this->assertFalse((new userlogin())->login('pkasksban', 'not the password', 0, '', true));
			$this->assertCount(1, self::failedSignInNotes(e107::getIPHandler()->getIP()), 'a wrong password is noted as before');
		}

		public function testWithPasskeysSwitchedOffOrAnotherSignInPluginThePasswordSignsIn()
		{
			$this->haveAMemberWhoAlwaysAsks('pkasksoff');

			e107::setRegistry('core/e107/passkeys', $this->examplePasskeys(true, false));
			$this->assertTrue((new userlogin())->login('pkasksoff', self::FIXTURE_PASS, 0, '', true), 'switched off');

			e107::setRegistry('core/e107/passkeys', $this->examplePasskeys(true));
			$this->assertFalse((new userlogin())->login('pkasksoff', self::FIXTURE_PASS, 0, '', true), 'switched on');

			$this->haveAlternateAuthentication();
			$this->assertTrue((new userlogin())->login('pkasksoff', self::FIXTURE_PASS, 0, '', true), 'another sign-in plugin');
		}

		public function testWithPasskeysSwitchedOffOrAnotherSignInPluginTheSignInAsksTheServiceOnlyForTheSwitch()
		{
			$this->haveAMemberWhoAlwaysAsks('pkasksquiet');
			$calls = array();
			$refusals = array();
			e107::setRegistry('core/e107/passkeys', new \Test\RecordingPasskeys($this->examplePasskeys(true, false), $calls, $refusals));

			$this->assertTrue((new userlogin())->login('pkasksquiet', self::FIXTURE_PASS, 0, '', true));
			$this->assertSame(array(array('isSwitchedOn')), $calls);

			$calls = array();
			e107::setRegistry('core/e107/passkeys', new \Test\RecordingPasskeys($this->examplePasskeys(true), $calls, $refusals));
			$this->haveAlternateAuthentication();

			$this->assertTrue((new userlogin())->login('pkasksquiet', self::FIXTURE_PASS, 0, '', true));
			$this->assertSame(array(array('isSwitchedOn')), $calls, 'another sign-in plugin');
		}

		public function testTheStopCostsOneStatementWithPasskeysSwitchedOnAndNoneWithThemOff()
		{
			foreach(array('pkcostfirst', 'pkcostoff', 'pkcoston') as $name)
			{
				$this->haveAMemberWithAPasskeyAndAPassword($name);
			}

			e107::setRegistry('core/e107/passkeys', null);
			$db = e107::getDb();
			$cost = function ($name) use ($db)
			{
				$before = $db->queryCount();
				$this->assertTrue((new userlogin())->login($name, self::FIXTURE_PASS, 0, '', true), $name);

				return $db->queryCount() - $before;
			};

			$this->havePrefs(array('passkeys' => 0));
			$cost('pkcostfirst');
			$before = $db->queryCount();
			e107::getPasskeys()->isSwitchedOn();
			$this->assertSame($before, $db->queryCount(), 'the service is built and asked for the switch without a statement');
			$this->assertSame(self::SIGN_IN_STATEMENTS, $cost('pkcostoff'));
			$this->havePrefs(array('passkeys' => 1));

			$this->assertSame(self::SIGN_IN_STATEMENTS + 1, $cost('pkcoston'));
		}

		public function testWhilePasskeysCannotBeUsedHereTheStopSaysWhyAndThePasswordStillSignsNobodyIn()
		{
			$this->havePrefs(array('siteurl' => 'https://example.org/a&b/'));
			$this->haveAMemberWhoAlwaysAsks('pkaskselsewhere');
			e107::coreLan('passkey');

			foreach(array(
				array($this->examplePasskeys(false), LAN_PASSKEY_UNAVAILABLE),
				array($this->examplePasskeys(true, true, array(Passkeys::OBSTACLE_OPENSSL)), LAN_PASSKEY_UNAVAILABLE),
				array($this->examplePasskeys(true, true, array(Passkeys::OBSTACLE_OTHER_ADDRESS)), str_replace('[x]', 'https://example.org/a&amp;b/', LAN_PASSKEY_OTHER_ADDRESS)),
			) as $case)
			{
				list($passkeys, $why) = $case;
				e107::setRegistry('core/e107/passkeys', $passkeys);

				$this->assertSame(
					array(false, array('error' => array(LAN_LOGIN_PASSKEY_REQUIRED.' '.$why)), array()),
					$this->outcomeOf(function () { return (new userlogin())->login('pkaskselsewhere', self::FIXTURE_PASS, 0, '', true); }),
					$why
				);
			}
		}

		public function testAReadThatFailsStopsEveryAccountAlikeWithoutSayingItAsksAndCountsNothing()
		{
			$this->havePrefs(array('autoban' => 1, 'failed_login_limit' => 1, 'ban_durations' => array(eIPHandler::BAN_TYPE_LOGINS => 1)));
			$this->haveAMemberWhoAlwaysAsks('pkunreadasks');
			$this->haveAMemberWithAPasskeyAndAPassword('pkunreadplain');
			$db = $this->construct(\e_db_pdo::class, array(), array('execute' => false, 'getLastErrorNumber' => 2006));

			foreach(array('pkunreadasks', 'pkunreadplain', 'pkunreadasks') as $name)
			{
				e107::setRegistry('core/e107/passkeys', $this->examplePasskeys(true, true, array(), $db));

				$this->assertSame(
					array(false, array('error' => array(LAN_LOGIN_TRY_AGAIN)), array()),
					$this->outcomeOf(function () use ($name) { return (new userlogin())->login($name, self::FIXTURE_PASS, 0, '', true); }),
					$name
				);
			}

			$this->assertSame(array(), self::failedSignInNotes(e107::getIPHandler()->getIP()));
			$this->assertSame(0, $this->loginBans());
		}

		public function testWithoutTheTableOrItsNewColumnThePasswordSignsInAndTheVisitorIsShownNothing()
		{
			$this->haveAMemberWhoAlwaysAsks('pkasksupdate');
			\Test\CoreTable::dropColumns('passkey', array('passkey_required'));
			$signIn = function () { return (new userlogin())->login('pkasksupdate', self::FIXTURE_PASS, 0, '', true); };

			foreach(array('the column' => function () {}, 'the table' => function () { $this->dropPasskeyTable(); }) as $missing => $drop)
			{
				$drop();
				e107::setRegistry('core/e107/passkeys', $this->examplePasskeys(true));

				$this->assertSame(array(true, array(), array()), $this->outcomeOf($signIn), 'without '.$missing);
			}
		}

		public function testAStoppedSignInQueuesItsNoticeAlone()
		{
			list($id) = $this->haveAMemberWhoAlwaysAsks('pkasksbounced');
			e107::getDb()->createQueryBuilder()->update('user')->set('user_ban', USER_EMAIL_BOUNCED)->where('user_id', $id)->execute();
			$signIn = function () { return (new userlogin())->login('pkasksbounced', self::FIXTURE_PASS, 0, '', true); };

			$stopped = $this->outcomeOf($signIn);
			e107::setRegistry('core/e107/passkeys', $this->examplePasskeys(true, false));
			$signedIn = $this->outcomeOf($signIn);

			$this->assertSame(array(false, array('error' => array(LAN_LOGIN_PASSKEY_REQUIRED)), array()), $stopped);
			$this->assertSame(array(true, array(), array('warning')), array($signedIn[0], $signedIn[1], array_keys($signedIn[2])), 'the warning a signed-in account is shown');
		}

		public function testAtTheFrontEndAStoppedSignInGoesOnToThePasskeyPageAtTheSiteUrlWithItsNotice()
		{
			list($id) = $this->haveAMemberWhoAlwaysAsks('pkasksfront');
			$row = e107::getDb()->createQueryBuilder()->select('user_name', 'user_password', 'user_join')->from('user')->where('user_id', $id)->fetchRow();
			$token = md5($row['user_name'].$row['user_password'].$row['user_join']);

			foreach(array(
				'the password' => "e107::getUser()->login('pkasksfront', ".var_export(self::FIXTURE_PASS, true).", 0, '', false); ",
				'signup'       => "(new userlogin())->login('pkasksfront', ".var_export($token, true).", 'signup'); ",
			) as $way => $signIn)
			{
				list($sentTo, $now, $next, $signedInAs, $siteUrl) = $this->atTheFrontEnd($signIn, 'example.org');

				$this->assertStringStartsNotWith('https://example.org/', $siteUrl, 'SITEURL is not the Site URL preference in this child');
				$this->assertSame('https://example.org/index.php?passkey', $sentTo, $way);
				$this->assertSame(array(array(), array('error' => array(LAN_LOGIN_PASSKEY_REQUIRED)), 0), array($now, $next, $signedInAs), $way);
			}
		}

		public function testAStoppedSocialSignInLandsWhereTheProviderSendsItWithTheNoticeOnceAndNothingCounted()
		{
			list($id) = $this->haveAMemberWhoAlwaysAsks('pkaskssocial');
			e107::getDb()->createQueryBuilder()->update('user')->set('user_xup', 'Facebook_pkaskssocial')->where('user_id', $id)->execute();
			$failures = count(self::failedSignInNotes());
			$seed = "e107::getConfig()->set('social_login_active', 1); ";
			$seed .= "class userloginTestProvider { public function isConnected() { return false; } public function authenticate() {} public function getUserProfile() { \$profile = new \\Hybridauth\\User\\Profile(); \$profile->identifier = 'pkaskssocial'; \$profile->displayName = 'pkaskssocial'; return \$profile; } } ";
			$signIn = "(new e_user_provider('Facebook', array('callback' => SITEURL, 'providers' => array('Facebook' => array('enabled' => true, 'adapter' => 'userloginTestProvider')))))->login('https://example.org/landing'); ";

			list($sentTo, , $next, $signedInAs) = $this->atTheFrontEnd($signIn, 'example.org', $seed);

			$this->assertSame(array('https://example.org/landing', array('error' => array(LAN_LOGIN_PASSKEY_REQUIRED)), 0), array($sentTo, $next, $signedInAs));
			$this->assertCount($failures, self::failedSignInNotes());
		}

		public function testAtTheFrontEndAStoppedSignInStaysWhereItWasWhenNoPasskeyCanBeAskedForHere()
		{
			$this->haveAMemberWhoAlwaysAsks('pkasksstay');
			$signIn = "e107::getUser()->login('pkasksstay', ".var_export(self::FIXTURE_PASS, true).", 0, '', false); ";
			$unreadable = "class userloginTestUnreadable extends e_db_pdo { public function execute(\$sql, \$params = array()) { return false; } } e107::setRegistry('core/e107/singleton/dbpasskey', new userloginTestUnreadable()); ";
			e107::coreLan('passkey');

			foreach(array(
				'at another address' => array('other.example', '', LAN_LOGIN_PASSKEY_REQUIRED.' '.str_replace('[x]', 'https://example.org/', LAN_PASSKEY_OTHER_ADDRESS)),
				'unreadable'         => array('example.org', $unreadable, LAN_LOGIN_TRY_AGAIN),
			) as $case => $expected)
			{
				list($host, $seed, $notice) = $expected;

				$this->assertSame(array('', array('error' => array($notice)), array(), 0), array_slice($this->atTheFrontEnd($signIn, $host, $seed), 0, 4), $case);
			}
		}

		/**
		 * @param string $name its login name too
		 * @return array the account's id and the authenticator holding its passkey
		 */
		private function haveAMemberWithAPasskey($name)
		{
			if(null === e107::getRegistry('core/e107/passkeys'))
			{
				$this->atADocumentationAddress();
				$this->havePasskeyTable();
				e107::setRegistry('core/e107/passkeys', $this->examplePasskeys(true));
				$this->restore[] = function ()
				{
					e107::setRegistry('core/e107/passkeys', null);
					$this->dropPasskeyTable();
					$this->dropMemberRows();
				};
			}

			$id = $this->haveMemberNamed($name, $name, 1600000000);
			$authenticator = new SoftwareAuthenticator(-7);
			$this->enrol(e107::getPasskeys(), $id, $authenticator, 'Phone');

			return array($id, $authenticator);
		}

		/**
		 * @param string $name its login name too
		 * @return array the account's id and the authenticator holding its one passkey, made for the site's address; its password is {@see userloginTest::FIXTURE_PASS}
		 */
		private function haveAMemberWhoAlwaysAsks($name)
		{
			$member = $this->haveAMemberWithAPasskeyAndAPassword($name);
			e107::getPasskeys()->requireFor($member[0]);

			return $member;
		}

		/**
		 * @param string $name its login name too
		 * @return array as {@see userloginTest::haveAMemberWithAPasskey()}, with the password {@see userloginTest::FIXTURE_PASS}
		 */
		private function haveAMemberWithAPasskeyAndAPassword($name)
		{
			$member = $this->haveAMemberWithAPasskey($name);
			e107::getDb()->createQueryBuilder()->update('user')->set('user_password', md5(self::FIXTURE_PASS))->where('user_id', $member[0])->execute();

			return $member;
		}

		/**
		 * Makes Alternate Authentication look installed until the test ends, with core's own passwords as its method.
		 *
		 * @return void
		 */
		private function haveAlternateAuthentication()
		{
			$this->havePrefs(array('auth_method' => 'e107'));
			e107::getConfig()->setPref('plug_installed/alt_auth', '2.4');
			$this->restore[] = function () { e107::getConfig()->removePref('plug_installed/alt_auth'); };
		}

		/**
		 * Signs in as a request of the front end does, in a booted child that is no command line, with passkeys switched on for https://example.org/ and the visitor a guest.
		 *
		 * @param string $signIn PHP that signs in, asking for the redirect
		 * @param string $host the request's Host
		 * @param string $seed PHP run before it
		 * @return array the address the visitor was sent to, '' when none; the messages queued for this page, then for the next; who is signed in; the child's SITEURL
		 */
		private function atTheFrontEnd($signIn, $host, $seed = '')
		{
			$php = "e107::getConfig()->set('passkeys', 1)->set('siteurl', 'https://example.org/'); \$_SERVER['HTTP_HOST'] = ".var_export($host, true)."; ";
			$php .= "e107::setRegistry('core/e107/current_user', new e_user()); ".self::printedRedirects().$seed;
			$php .= 'register_shutdown_function(function () { $messages = e107::getMessage(); echo "\nOUTCOME=", json_encode(array($messages->getAll("default", true), $messages->getAllSession("default", true), (int) e107::getUser()->getId(), SITEURL)), "\n"; }); ';

			list($output) = $this->runInBootedCli($php.$signIn, self::BUFFERED, array());
			$sentTo = preg_replace('/^REDIRECTED TO /', '', implode("\n", preg_grep('/^REDIRECTED TO /', $output)));

			return array_merge(array($sentTo), self::reportedAfter($output, 'OUTCOME=', 'the child signing in'));
		}

		/**
		 * @param SoftwareAuthenticator $authenticator
		 * @param array $tamper as {@see SoftwareAuthenticator::get()} takes it
		 * @return string[] the browser's answer to a new sign-in, and its ticket
		 */
		private function answerOf(SoftwareAuthenticator $authenticator, array $tamper = array())
		{
			$ceremony = e107::getPasskeys()->beginSignIn();

			return array(self::answerToSignIn($ceremony, $authenticator, $tamper), $ceremony->getTicket());
		}

		/**
		 * Makes the requests come from a documentation address until the test ends, and takes away the failed sign-ins and bans noted against it.
		 *
		 * @return void
		 */
		private function atADocumentationAddress()
		{
			if(isset($this->restore['address']))
			{
				return;
			}

			$handler = e107::getIPHandler();
			$address = $handler->getIP(true);
			$handler->setIP(self::PASSKEY_TEST_IP);
			$this->restore['address'] = function () use ($handler, $address)
			{
				$noted = $handler->getIP();
				$handler->setIP($address);
				e107::getDb()->createQueryBuilder()->delete('generic')->where('gen_ip', $noted)->execute();
				e107::getDb()->createQueryBuilder()->delete('banlist')->where('banlist_ip', $noted)->execute();
				$handler->regenerateFiles();
			};
		}

		/**
		 * @param int $userId
		 * @return array the account's passkey row
		 */
		private function passkeyOf($userId)
		{
			return e107::getDb()->createQueryBuilder()->select('*')->from('passkey')->where('passkey_user_id', $userId)->fetchRow();
		}

		/**
		 * @param callable $signIn
		 * @return array what it returned, then the messages it queued for this page and for the next
		 */
		private function outcomeOf(callable $signIn)
		{
			$messages = e107::getMessage();
			$messages->getAll('default', true);
			$messages->getAllSession('default', true);

			return array($signIn(), $messages->getAll('default', true), $messages->getAllSession('default', true));
		}

		/**
		 * @return int the documentation address's failed sign-in bans
		 */
		private function loginBans()
		{
			return (int) e107::getDb()->createQueryBuilder()->from('banlist')
				->where('banlist_ip', e107::getIPHandler()->getIP())->where('banlist_bantype', eIPHandler::BAN_TYPE_LOGINS)->count();
		}

		/**
		 * @param array $prefs set in the core prefs and in the global $pref the login code reads
		 * @return void
		 */
		private function havePrefs(array $prefs)
		{
			$this->restore[] = $this->withCorePrefs($prefs);

			foreach($prefs as $name => $value)
			{
				$GLOBALS['pref'][$name] = $value;
			}
		}

		/**
		 * @param string[] $methods by event, the {@see userloginTestListener} method that answers it, in place of any listener a test gave before
		 * @return void
		 */
		private function haveListeners(array $methods)
		{
			$event = e107::getEvent();

			if(!isset($this->restore['listeners']))
			{
				$before = $event->functions;
				$this->restore['listeners'] = function () use ($event, $before)
				{
					$event->functions = $before;
				};
			}

			call_user_func($this->restore['listeners']);
			userloginTestListener::$heard = array();

			foreach($methods as $name => $method)
			{
				$event->register($name, array('userloginTestListener', $method));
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

	/**
	 * An event listener for {@see userloginTest}: it vetoes, or it notes what it heard and lets the event through.
	 */
	class userloginTestListener
	{
		/** @var array[] each event heard, as array(name, data) */
		public static $heard = array();

		/**
		 * @return string
		 */
		public static function veto()
		{
			return 'Vetoed by a listener.';
		}

		/**
		 * @param mixed $data
		 * @param string $name
		 * @return string
		 */
		public static function hear($data, $name)
		{
			self::$heard[] = array($name, $data);

			return '';
		}
	}
