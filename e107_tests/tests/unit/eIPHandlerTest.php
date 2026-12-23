<?php
	/**
	 * e107 website system
	 *
	 * Copyright (C) 2008-2020 e107 Inc (e107.org)
	 * Released under the terms and conditions of the
	 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
	 *
	 */

	class eIPHandlerTest extends \Codeception\Test\Unit
	{
		use \Test\BanlistRows;
		use \Test\BootedCli;
		use \Test\CorePrefs;
		use \Test\Locales;

		const RETRIGGER_HOURS = 6;
		const RETRIGGERED_IP = '203.0.113.77';
		const EXPIRED_IP = '203.0.113.78';
		const LIVE_IP = '203.0.113.79';
		const RACED_IP = '203.0.113.80';
		const STRANGER = '203.0.113.9';
		const REASON = 'eIPHandlerTest';
		const NO_BAN_FILE = "\$handler = new eIPHandler(sys_get_temp_dir().'/no-ban-file/'); ";

		private $banPage = '';

		/** @var eIPHandler */
		protected $ip;

		/** @var mixed the ban_durations pref as found, restored in _after() */
		private $savedDurations = null;

		/** @var mixed the ban_retrigger pref as found, restored in _after() */
		private $savedRetrigger = null;

		protected function _before()
		{
			$this->savedDurations = e107::getConfig()->get('ban_durations');
			$this->savedRetrigger = e107::getConfig()->get('ban_retrigger');

			try
			{
				$this->ip = $this->make('eIPHandler');
			} catch(Exception $e)
			{
				$this->assertTrue(false, "Couldn't load eIPHandler object");
			}
		}

		protected function _after()
		{
			e107::getConfig()->set('ban_durations', $this->savedDurations);
			e107::getConfig()->set('ban_retrigger', $this->savedRetrigger);
			putenv('REMOTE_ADDR');

			if(e107::getDb()->delete('banlist', "banlist_reason = '".self::REASON."'"))
			{
				// The retrigger under test regenerated the ban files with these
				// rows in. Put them back as they were.
				$this->ip->regenerateFiles();
			}
		}

		/**
		 * @param int $id
		 * @return int banlist_banexpires
		 */
		private function expiryOf($id)
		{
			return (int) e107::getDb()->retrieve('banlist', 'banlist_banexpires', '`banlist_id` = '.(int) $id);
		}

		/**
		 * A banned visitor coming back extends the ban that stopped them.
		 * banlist_ip is unique only together with the type, so keying the
		 * write on the address reaches every row stored under it,
		 * each one by the hours configured for the enforced row's type rather
		 * than its own.
		 */
		public function testRetriggerLeavesAnotherBanOnTheSameAddressAlone()
		{
			$config = e107::getConfig();
			$config->set('ban_retrigger', 1);
			$config->set('ban_durations', array(eIPHandler::BAN_TYPE_MANUAL => self::RETRIGGER_HOURS));

			$laterExpiry = time() + 999999;
			$enforced = $this->haveRow(self::RETRIGGERED_IP, eIPHandler::BAN_TYPE_MANUAL, time() + 60);
			$other = $this->haveRow(self::RETRIGGERED_IP, eIPHandler::BAN_TYPE_FLOOD, $laterExpiry);

			$before = time();
			$this->assertFalse($this->ip->checkBan("`banlist_ip`='".self::RETRIGGERED_IP."'", false, true),
				'the address is banned, so the check has to report it banned');

			$this->assertGreaterThanOrEqual($before + (self::RETRIGGER_HOURS * 3600), $this->expiryOf($enforced),
				'the ban that stopped the visitor has to run for its full duration again');
			$this->assertSame($laterExpiry, $this->expiryOf($other),
				'the other ban on that address is a ban of its own and nothing retriggered it');
		}

		/**
		 * Clearing a ban that has run out is a write on that row. Keyed on the
		 * caller's whole WHERE clause instead, it took every other ban the
		 * clause matched with it, which for the registration screen's
		 * address-or-domain query means one lapsed address ban deleting the
		 * live domain ban beside it.
		 */
		public function testClearingAnExpiredBanLeavesTheLiveOnesItWasLookedUpWith()
		{
			$laterExpiry = time() + 999999;
			$expired = $this->haveRow(self::EXPIRED_IP, eIPHandler::BAN_TYPE_MANUAL, time() - 60);
			$live = $this->haveRow(self::LIVE_IP, eIPHandler::BAN_TYPE_FLOOD, $laterExpiry);

			$query = "`banlist_ip`='".self::EXPIRED_IP."' OR `banlist_ip`='".self::LIVE_IP."'";
			$this->assertFalse($this->ip->checkBan($query, false, true),
				'the ban that ran out is cleared and the one still in force counts');

			$this->assertSame(0, (int) e107::getDb()->count('banlist', '(*)', 'WHERE `banlist_id` = '.$expired),
				'the ban that ran out has to be cleared');
			$this->assertSame($laterExpiry, $this->expiryOf($live),
				'a ban that has not run out has to survive the clearing of one that has');
		}


		public function testAdd_ban()
		{
			// $bantype = 1 for manual, 2 for flooding, 4 for multiple logins

			$banDurations = array(
			'0' => 0,
			'-1' => 0, // manually added ban
			'-2' => 0, // flood
			'-3' => 8, // hits
			'-4' => 10, // multi-login
			'-5' => 0, // imported
			'-6' => 0,  // banned user
			'-8' => 0 // unknown
			);

			//set ban duration pref.
			e107::getConfig()->set('ban_durations',$banDurations)->save(false,true, false);

			$result = $this->ip->add_ban(2,"unit test generated ban", '123.123.123.123', 0);
			$this->assertTrue($result);


		}

		/**
		 * @return array[] what add_ban() is given, whether it stores it
		 */
		public function addressesToBan()
		{
			return array(
				'two groups' => array('0000:0000', false),
				'two groups with letters' => array('2001:0db8', false),
				'six groups' => array('0000:0000:0000:0000:0000:ffff', false),
				'an address and a port, encoded' => array('1234:162e00:0000', false),
				'two groups and a colon' => array('0000:0000:', false),
				'an encoded address' => array('0000:0000:0000:0000:0000:ffff:0a4d:6305', true),
				'a short form' => array('2001:db8::6305', true),
				'an encoded range' => array('0000:0000:0000:0000:0000:ffff:0a4d:63xx', true),
				'a dotted address' => array('10.77.99.6', true),
				'an email address' => array('ann@banned.example', true),
			);
		}

		/**
		 * @dataProvider addressesToBan
		 * @param string $address
		 * @param bool $stored
		 */
		public function testABanIsStoredOnlyForAWholeAddress($address, $stored)
		{
			$answer = $this->ip->add_ban(2, self::REASON, $address, 0);

			$this->assertSame($stored, $answer);
			$this->assertCount($stored ? 1 : 0, $this->rowsThisTestWrote());
		}

		/**
		 * A ban another request wrote between add_ban()'s look-up and its insert is answered as already banned.
		 */
		public function testABanAnotherRequestWroteFirstIsAnsweredAsAlreadyBanned()
		{
			require_once(__DIR__.'/fixtures/RacingBanHandlerFixture.php');

			$address = $this->ip->ipEncode(self::RACED_IP);
			$restoreKey = \Test\BanlistAddressKey::set(true);
			$restorePrefs = $this->withCorePrefs(array('enable_rdns_on_ban' => 1));

			try
			{
				$handler = new RacingBanHandlerFixture();
				$handler->rivalRow = $this->banRow($address, eIPHandler::BAN_TYPE_FLOOD);

				$result = $handler->add_ban(2, self::REASON, $address, 0);
				$stored = (int) e107::getDb()->count('banlist', '(*)', "WHERE banlist_ip = '".$address."'");
			}
			finally
			{
				e107::getDb()->delete('banlist', "banlist_ip = '".$address."'");
				$restorePrefs();
				$restoreKey();
			}

			$this->assertSame(1, $result);
			$this->assertSame(1, $stored);
			$this->assertSame(0, $handler->regenerated, 'The request that lost wrote nothing, so it has no ban files to write again.');
		}

		public function testAnAddressWithABanAndAWhitelistEntryIsAnsweredAsWhitelisted()
		{
			$address = $this->ip->ipEncode(self::RACED_IP);
			$this->haveRow($address, eIPHandler::BAN_TYPE_MANUAL);
			$this->haveRow($address, eIPHandler::BAN_TYPE_WHITELIST);

			$this->assertFalse($this->ip->add_ban(2, self::REASON, $address, 0), 'checkBan() lets the whitelist entry win, so add_ban() has to answer the same way');
			$this->assertCount(2, $this->rowsThisTestWrote());
		}

		public function testTheAddressOfABannedMemberIsStoredAsTheBanOfAUser()
		{
			$address = $this->ip->ipEncode(self::RACED_IP);

			$this->assertTrue($this->ip->add_ban(6, self::REASON, $address, 1));

			$this->assertSame(array(eIPHandler::BAN_TYPE_USER), $this->typesStoredFor($address));
			$this->assertSame(1, $this->ip->add_ban(6, self::REASON, $address, 1));
		}

		/**
		 * @return array[] the entries of the ban file in their order, address => type, and what a visitor from 203.0.113.80 is told
		 */
		public function banFiles()
		{
			$visitor = '0000:0000:0000:0000:0000:ffff:cb00:7150';

			return array(
				'the entry of a member banned up to v2.3.14' => array(array(array($visitor, 6)), 0),
				'part of an address in such an entry' => array(array(array('0000:0000', 6)), 0),
				'a ban by hand after it' => array(array(array($visitor, 6), array($visitor, -1)), -1),
				'a ban by hand after a part of the address' => array(array(array('0000:0000', 6), array($visitor, -2)), -2),
				'the lowest and the highest such type, then a ban' => array(array(array($visitor, 99), array($visitor, 1), array($visitor, -6)), -6),
				'the whitelist before both' => array(array(array($visitor, 100), array($visitor, 6), array($visitor, -1)), 100),
				'a ban alone' => array(array(array($visitor, -6)), -6),
			);
		}

		/**
		 * @dataProvider banFiles
		 * @param array[] $entries
		 * @param int $answer
		 */
		public function testAMemberBanFromBeforeLeavesTheVisitorToTheOtherEntries($entries, $answer)
		{
			$file = '<?php'."\n; die();\n";
			foreach($entries as $entry)
			{
				$file .= $entry[0].' '.$entry[1]." 0\n";
			}

			$dir = sys_get_temp_dir().'/'.uniqid('ban-file-', true).'/';
			mkdir($dir);
			file_put_contents($dir.eIPHandler::BAN_FILE_IP_NAME.eIPHandler::BAN_FILE_EXTENSION, $file);

			try
			{
				$check = new ReflectionMethod('eIPHandler', 'checkIP');
				if(PHP_VERSION_ID < 80100) $check->setAccessible(true);
				$handler = $this->make('eIPHandler', array('ourConfigDir' => $dir));

				$this->assertSame($answer, (int) $check->invoke($handler, $this->ip->ipEncode(self::RACED_IP)));
			}
			finally
			{
				unlink($dir.eIPHandler::BAN_FILE_IP_NAME.eIPHandler::BAN_FILE_EXTENSION);
				rmdir($dir);
			}
		}

		/**
		 * @return array[] what add_ban() is given, the type it stores
		 */
		public function kindsOfBans()
		{
			return array(
				'by hand' => array(1, -1),
				'by flood protection' => array(2, -2),
				'for failed sign-ins' => array(4, -4),
				'of a member' => array(6, -6),
			);
		}

		/**
		 * @dataProvider kindsOfBans
		 * @param int $kind
		 * @param int $type
		 */
		public function testAnAddressWithAMemberBanFromBeforeTakesANewBan($kind, $type)
		{
			$address = $this->ip->ipEncode(self::RACED_IP);
			$this->haveRow($address, 6);

			$this->assertTrue($this->ip->add_ban($kind, self::REASON, $address, 1));

			$this->assertSame(array($type, 6), $this->typesStoredFor($address));
			$this->assertSame(1, $this->ip->add_ban($kind, self::REASON, $address, 1));
		}

		public function testTheBanInForceComesBeforeAMemberBanFromBefore()
		{
			$config = e107::getConfig();
			$config->set('ban_retrigger', 1);
			$config->set('ban_durations', array(eIPHandler::BAN_TYPE_MANUAL => self::RETRIGGER_HOURS));

			$old = $this->haveRow(self::RETRIGGERED_IP, 6);
			$enforced = $this->haveRow(self::RETRIGGERED_IP, eIPHandler::BAN_TYPE_MANUAL, time() + 60);

			$before = time();
			$this->assertFalse($this->ip->checkBan("`banlist_ip`='".self::RETRIGGERED_IP."'", false, true));

			$this->assertGreaterThanOrEqual($before + (self::RETRIGGER_HOURS * 3600), $this->expiryOf($enforced));
			$this->assertSame(0, $this->expiryOf($old));

			$this->haveRow(self::RETRIGGERED_IP, eIPHandler::BAN_TYPE_WHITELIST);
			$this->assertTrue($this->ip->checkBan("`banlist_ip`='".self::RETRIGGERED_IP."'", false, true));
		}

		/**
		 * @param string $address as stored
		 * @return int[] ascending
		 */
		private function typesStoredFor($address)
		{
			$rows = e107::getDb()->retrieve('banlist', 'banlist_bantype', "banlist_ip = '".$address."' ORDER BY banlist_bantype", true) ?: array();

			return array_map('intval', array_column($rows, 'banlist_bantype'));
		}

		/**
		 * @return array<string, array{callable}>
		 */
		public function hostNamesWithNoDot()
		{
			return array(
				'no PTR record, so gethostbyaddr() hands the address back' => array(function($address) { return $address; }),
				'a single-label name' => array(function() { return 'localhost'; }),
			);
		}

		/**
		 * @dataProvider hostNamesWithNoDot
		 * @param callable $hostNameOf the reverse-DNS answer for an address
		 */
		public function testAVisitorWithNoDottedHostNameIsLetThrough($hostNameOf)
		{
			$asked = array();
			$handler = $this->make('eIPHandler', array(
				'actionCount' => 1,
				'get_host_name' => function($address) use (&$asked, $hostNameOf)
				{
					$asked[] = $address;

					return $hostNameOf($address);
				},
			));
			$handler->setIP(self::STRANGER);
			$restorePrefs = $this->withCorePrefs(array('enable_rdns' => 1));

			try
			{
				$handler->ban();
			}
			finally
			{
				$restorePrefs();
			}

			$this->assertSame(array($handler->getIP()), $asked, 'ban() has to ask for the host name and carry on without one');
		}

		public function testASignedInUserWithNoDotInTheirEmailIsLetThrough()
		{
			list($output) = $this->runInBootedCliDefining(array('USEREMAIL' => 'admin@localhost'),
				"e107::getConfig()->set('enable_rdns', 0); ".
				"\$handler = e107::getIPHandler(); ".
				"\$count = new ReflectionProperty('eIPHandler', 'actionCount'); \$count->setAccessible(true); \$count->setValue(\$handler, 1); ".
				"\$handler->ban(); echo '@@CHECKED@@';", self::buffered());
			$page = implode("\n", $output);

			$this->assertStringNotContainsString('array_merge', $page);
			$this->assertStringContainsString('@@CHECKED@@', $page, "ban() stopped part way:\n".$page);
		}

		public static function membersAndBanListEntries()
		{
			return array(
				'every address of the domain' => array(array('*@example.org'), 'ann@example.org', true),
				'the address itself' => array(array('ann@example.org'), 'ann@example.org', true),
				'the address in other capitals' => array(array('Ann@Example.org'), 'ann@example.ORG', true),
				'a domain pattern, address at the domain' => array(array('*.example.org'), 'ann@example.org', true),
				'a domain pattern, address below the domain' => array(array('*.example.org'), 'ann@mail.example.org', true),
				'a network address in the list as well' => array(array('0000:0000:0000:0000:0000:ffff:cb00:71c8', '*@example.org'), 'ann@example.org', true),
				'an apostrophe, both encoded' => array(array('o&#039;neil@example.org'), 'o&#039;neil@example.org', true),
				'an apostrophe, one of them encoded' => array(array("o'neil@example.org"), 'o&#039;neil@example.org', true),
				'an apostrophe and the domain' => array(array('*@example.org'), 'o&#039;neil@example.org', true),
				'a domain that ends in the same letters' => array(array('*@example.org', '*.example.org'), 'ann@notexample.org', false),
				'a longer domain that begins alike' => array(array('*@example.org', '*.example.org', 'ann@example.org'), 'ann@example.org.test', false),
				'a host below the domain is another domain' => array(array('*@example.org'), 'ann@mail.example.org', false),
				'a longer name before the same domain' => array(array('ann@example.org'), 'joann@example.org', false),
				'a letter with an accent in the list' => array(array("ann@m\xC3\xBCller.example", "*@m\xC3\xBCller.example", "*.m\xC3\xBCller.example"), 'ann@muller.example', false),
				'a letter with an accent in the address' => array(array('ann@muller.example', '*@muller.example', '*.muller.example'), "ann@m\xC3\xBCller.example", false),
				'nobody of that domain' => array(array('*@example.org'), 'ann@example.net', false),
			);
		}

		/**
		 * @dataProvider membersAndBanListEntries
		 * @param string[] $entries
		 * @param string $email
		 * @param bool $refused
		 */
		public function testABanOnAnEmailAddressTurnsAwayTheMembersItNames($entries, $email, $refused)
		{
			$this->assertSame($refused, $this->isRefused($this->bansOn($entries), $email));
		}

		public function testAnAddressOnTheWhitelistOutweighsTheBanOnItsDomain()
		{
			$rows = $this->bansOn(array('*@example.org'));
			$rows[] = $this->banRow('ann@example.org', eIPHandler::BAN_TYPE_WHITELIST);

			$this->assertFalse($this->isRefused($rows, 'ann@example.org'));
		}

		public function testABanNeverTurnsAwayAMainAdministrator()
		{
			$rows = $this->bansOn(array('ann@example.org', '*@example.org', '*.example.org'));

			$this->assertFalse($this->isRefused($rows, 'ann@example.org', '0'));
			$this->assertTrue($this->isRefused($rows, 'ann@example.org', 'H'), 'an administrator with single permissions is under the list like a member');
		}

		public function testABanDoesNotTurnAwayAMainAdministratorWhoLooksAtTheSiteAsAMember()
		{
			$this->assertFalse($this->isRefused($this->bansOn(array('*@example.org')), 'ann@example.org', '', 1));
		}

		public function testABanLeftBehindByAnImportThatNeverFinishedIsNotEnforced()
		{
			$this->assertFalse($this->isRefused(array($this->banRow('*@example.org', eIPHandler::BAN_TYPE_TEMPORARY)), 'ann@example.org'));
		}

		public function testAnExpiredBanOnAnEmailAddressIsLifted()
		{
			$rows = array($this->banRow('*@example.org', eIPHandler::BAN_TYPE_MANUAL, time() - 10));

			$this->assertFalse($this->isRefused($rows, 'ann@example.org'));
			$this->assertSame(0, (int) e107::getDb()->count('banlist', '(*)', "WHERE banlist_reason = '".self::REASON."'"));
		}

		/**
		 * @return array[] what the visitor's address resolves to, the visitor's email address, whether *.bar.com turns them away
		 */
		public static function hostNamesAndEmailAddresses()
		{
			return array(
				'both end in similar letters'  => array('dsl.foobar.com', 'ann@foobar.com', false),
				'no email address at a domain' => array('dsl.foobar.com', '', false),
				'the host lies below'          => array('dsl.bar.com', 'ann@foobar.com', true),
				'the email address lies there' => array('dsl.foobar.com', 'ann@bar.com', true),
			);
		}

		/**
		 * @dataProvider hostNamesAndEmailAddresses
		 * @param string $host
		 * @param string $email
		 * @param bool $refused
		 */
		public function testAHostNameEntryTurnsAwayOnlyWhatLiesBelowIt($host, $email, $refused)
		{
			$rows = $this->bansOn(array('0000:0000:0000:0000:0000:ffff:cb00:71c8', '*.bar.com'));
			$seed = "e107::getConfig()->set('enable_rdns', 1); class ResolvedVisitor extends eIPHandler { public function get_host_name(\$ip) { return '".$host."'; } } \$handler = new ResolvedVisitor(); ";

			$this->assertSame($refused, $this->isRefused($rows, $email, '', 0, $seed));
		}

		public function testAWhitelistedNetworkAddressIsExemptFromABanOnTheEmailAddress()
		{
			$rows = $this->bansOn(array('*@example.org'));
			$rows[] = $this->banRow($this->ip->ipEncode('198.51.100.77'), eIPHandler::BAN_TYPE_WHITELIST);
			$rows[] = $this->banRow('0xanna@other.example', eIPHandler::BAN_TYPE_WHITELIST);

			foreach(array('198.51.100.77' => false, '198.51.100.78' => true) as $address => $refused)
			{
				putenv('REMOTE_ADDR='.$address);
				$this->assertSame($refused, $this->isRefused($rows, 'ann@example.org'), $address);
				$this->assertSame($refused, $this->isRefused($rows, 'ann@example.org', '', 0, self::NO_BAN_FILE), $address.' without a ban file');
			}
		}

		public function testAMainAdministratorCanSaveSettingsWithAnAddressThatIsOnTheBanList()
		{
			$save = "require_once(e_HANDLER.'validator_class.php'); foreach (array(USEREMAIL, 'bob@example.org') as \$email) { \$data = array('data' => array('user_email' => \$email), 'errors' => array()); e107::getUserSession()->userValidation(\$data); echo '@@'.\$email.(isset(\$data['errors']['user_email']) ? ' REFUSED@@' : ' KEPT@@'); } ";

			$this->assertFalse($this->isRefused($this->bansOn(array('*.example.org')), 'ann@example.org', '0', 0, $save));
			$this->assertStringContainsString('@@ann@example.org KEPT@@', $this->banPage);
			$this->assertStringContainsString('@@bob@example.org REFUSED@@', $this->banPage);
		}

		public function testExtendingABanOnAnEmailAddressDoesNotWriteTheBanFiles()
		{
			$count = "e107::getConfig()->set('ban_retrigger', 1)->set('ban_durations', array(".eIPHandler::BAN_TYPE_MANUAL." => 1)); class CountingHandler extends eIPHandler { public function regenerateFiles() { echo '@@WRITTEN@@'; } } \$handler = new CountingHandler(); ";

			$this->assertTrue($this->isRefused(array($this->banRow('*@example.org', eIPHandler::BAN_TYPE_MANUAL, time() + 60)), 'ann@example.org', '', 0, $count));
			$this->assertStringNotContainsString('@@WRITTEN@@', $this->banPage);
			$this->assertGreaterThan(time() + 3000, (int) e107::getDb()->retrieve('banlist', 'banlist_banexpires', "banlist_reason = '".self::REASON."'"));
		}

		public function testABanStillInForceCountsNextToOneThatIsOver()
		{
			$rows = array($this->banRow('*@example.org', eIPHandler::BAN_TYPE_MANUAL, time() - 10), $this->banRow('ann@example.org', eIPHandler::BAN_TYPE_FLOOD));

			$this->assertTrue($this->isRefused($rows, 'ann@example.org'));
			$this->assertSame(1, (int) e107::getDb()->count('banlist', '(*)', "WHERE banlist_reason = '".self::REASON."'"));
		}

		public function testAnEntryForADomainThatIsNoValidHostNameCounts()
		{
			$this->assertTrue($this->isRefused($this->bansOn(array('*.müller.example')), 'ann@müller.example'));
		}

		/**
		 * @param string[] $entries
		 * @return array[] ban list rows
		 */
		private function bansOn($entries)
		{
			$rows = array();
			foreach($entries as $entry)
			{
				$rows[] = $this->banRow($entry, eIPHandler::BAN_TYPE_MANUAL);
			}

			return $rows;
		}

		/**
		 * Runs in a UTF-8 locale, where escapeshellarg() keeps the accented letters of an address.
		 *
		 * @param array[] $rows the ban list
		 * @param string $email of the person signed in
		 * @param string $perms administrator permissions, '' for a member
		 * @param int $parentId the main administrator behind the account shown
		 * @param string $seed PHP that runs right before the check, where $handler is the handler that makes it
		 * @return bool whether the ban list ended the page
		 */
		private function isRefused($rows, $email, $perms = '', $parentId = 0, $seed = '')
		{
			e107::getDb()->delete('banlist', "banlist_reason = '".self::REASON."'");

			$data = array('user_admin' => (int) ($perms !== ''), 'user_perms' => $perms, 'user_email' => $email);
			$restore = $this->withLocale(LC_CTYPE, array('C.UTF-8', 'C.utf8'));

			try
			{
				$page = $this->outputOfBootedCli("e107::getUser()->setData(".var_export($data, true)."); ".
					"\$parent = new ReflectionProperty('e_user', '_parent_id'); \$parent->setAccessible(true); \$parent->setValue(e107::getUser(), ".$parentId."); ".
					"foreach(".var_export($rows, true)." as \$row) { echo e107::getDb()->insert('banlist', \$row) ? '@@LISTED@@' : ''; } ".
					"e107::getIPHandler()->regenerateFiles(); \$handler = new eIPHandler(); ".$seed."\$handler->ban(); echo '@@LET IN@@';", self::buffered(), array('USEREMAIL' => $email));
			}
			finally
			{
				$restore();
			}

			$this->assertSame(count($rows), substr_count($page, '@@LISTED@@'), $page);
			$this->banPage = $page;

			return strpos($page, '@@LET IN@@') === false;
		}

		public function testAHostNameInCapitalsIsLookedUpTheSameWhateverTheLocale()
		{
			$handler = $this->make('eIPHandler', array(
				'askForHostName' => function() { return 'HOST.MAIL.IN'; },
			));
			$restore = $this->withLocale(LC_CTYPE, array('tr_TR.UTF-8', 'tr_TR.utf8'));

			try
			{
				$host = $handler->makeDomainQuery($handler->get_host_name(self::STRANGER), '');
				$email = $handler->makeEmailQuery('Ann@MAIL.IN', '');
			}
			finally
			{
				$restore();
			}

			self::assertSame(array('*@host.mail.in', '*.in', '*.mail.in', '*.host.mail.in'), $host);
			self::assertStringContainsString("'*@mail.in'", $email);
		}

		public static function resolverAnswers()
		{
			return array(
				'a host name' => array('host-1.example.test', 'host-1.example.test'),
				'a name with an underscore' => array('a_b.example.test', 'a_b.example.test'),
				'no name, so the address comes back' => array(self::STRANGER, self::STRANGER),
				'a malformed address' => array(false, ''),
				'markup' => array('<b title=x>.example.test', self::STRANGER),
				'a quote' => array("a'b.example.test", self::STRANGER),
				'a line break at the end' => array("host.example.test\n", self::STRANGER),
			);
		}

		/**
		 * @dataProvider resolverAnswers
		 * @param string|false $answer
		 * @param string $expected
		 */
		public function testAHostNameIsMadeOfHostNameCharactersOnly($answer, $expected)
		{
			$handler = $this->make('eIPHandler', array(
				'askForHostName' => function() use ($answer) { return $answer; },
			));

			$this->assertSame($expected, $handler->get_host_name(self::STRANGER));
		}
	}
