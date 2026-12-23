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
			$this->assertTrue($this->ip->checkBan($query, false, true),
				'the ban that was read had expired, so this visitor is not banned by it');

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
