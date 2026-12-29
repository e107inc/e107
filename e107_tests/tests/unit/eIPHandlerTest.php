<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2020 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

use e107\Ip\Range;
use e107\Ip\RangeFile;
use e107\Ip\RangeSet;
use e107\Reflection\ReflectionMethod;
use e107\Reflection\ReflectionProperty;

class eIPHandlerTest extends \Test\Unit
{
	use \Test\BanlistRows;

	const VISITOR = '198.51.100.77';
	const NEIGHBOUR = '198.51.100.78';
	const TEST_NET = '198.51.100.0/24';
	const STRANGER = '203.0.113.9';
	const OUTSIDER = '203.0.113.99';
	const REASON = 'eIPHandlerTest';
	const NO_BAN_FILE = "\$handler = new eIPHandler(sys_get_temp_dir().'/no-ban-file/'); ";
	const RETRIGGER_HOURS = 6;

	/** @var eIPHandler */
	protected $ip;

	/** @var string what the last page of {@see eIPHandlerTest::isRefused()} wrote */
	private $banPage = '';

	/** @var string[] scratch directories to remove */
	private $scratchDirs = array();

	/** @var mixed the enable_rdns pref as found */
	private $savedRdns = null;

	/** @var mixed the ban_retrigger pref as found */
	private $savedRetrigger = null;

	/** @var mixed the ban_durations pref as found */
	private $savedDurations = null;

	protected function _before()
	{
		$this->savedRdns = e107::getConfig()->get('enable_rdns');
		$this->savedRetrigger = e107::getConfig()->get('ban_retrigger');
		$this->savedDurations = e107::getConfig()->get('ban_durations');
		unset($_SERVER['REMOTE_ADDR']);

		try
		{
			$this->ip = $this->make('eIPHandler');
			$this->ip->regenerateFiles();
		}
		catch(Exception $e)
		{
			$this::fail("Couldn't load eIPHandler object");
		}
	}


	protected function _after()
	{
		$this->getModule('\Helper\Unit')->forgetBanAnswers();
		unset($_SERVER['REMOTE_ADDR']);
		putenv('REMOTE_ADDR');
		e107::getConfig()->set('enable_rdns', $this->savedRdns);
		e107::getConfig()->set('ban_retrigger', $this->savedRetrigger);
		e107::getConfig()->set('ban_durations', $this->savedDurations);

		e107::getDb()->createQueryBuilder()->delete('banlist')->where('banlist_reason', self::REASON)->execute();

		$this->ip->regenerateFiles();

		foreach($this->scratchDirs as $dir)
		{
			array_map('unlink', glob($dir.'*'));
			rmdir($dir);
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
	 * A compiled range table in a directory of its own, for constructing the
	 * handler without touching the site's files or the database.
	 *
	 * @param array[] $rows each: text, id, type, expires
	 * @param int $others rows that are patterns rather than addresses
	 * @return string the directory, with a trailing slash
	 */
	private function haveTable(array $rows, $others = 0)
	{
		$dir = sys_get_temp_dir().'/e107_iph_'.uniqid('', true).'/';
		mkdir($dir, 0777, true);
		$this->scratchDirs[] = $dir;

		$set = new RangeSet();
		foreach($rows as $row)
		{
			$set->add(Range::fromString($row[0]), $row[1], $row[2], $row[3], $row[0]);
		}
		for($i = 0; $i < $others; $i++)
		{
			$set->addOther();
		}
		$set->compile();
		file_put_contents($dir.eIPHandler::BAN_FILE_RANGES_NAME.eIPHandler::BAN_FILE_EXTENSION, RangeFile::render($set));

		return $dir;
	}

	/**
	 * @param string $name
	 * @return mixed a private property of the handler under test
	 */
	private function handlerProperty($name)
	{
		$property = new ReflectionProperty(eIPHandler::class, $name);

		return $property->getValue($this->ip);
	}

	/**
	 * @param string $visitor REMOTE_ADDR for the child
	 * @return string[] the child's output lines
	 */
	private function bootAs($visitor)
	{
		putenv('REMOTE_ADDR='.$visitor);
		list($output) = $this->runInBootedCli('echo "REACHED";');
		putenv('REMOTE_ADDR');

		return $output;
	}


	/**
	 * Test IPHandler::ipDecode()
	 */
	public function testIpDecode()
	{

		$this->ip->__construct();

		$this::assertEquals("101.102.103.104", $this->ip->ipDecode("101.102.103.104")); // IPv4 returns itself

		$this::assertEquals("10.11.12.13", $this->ip->ipDecode("0000:0000:0000:0000:0000:ffff:0a0b:0c0d")); // IPv6 uncompressed

		$this::assertEquals("201.202.203.204", $this->ip->ipDecode("00000000000000000000ffffc9cacbcc")); // 32-char hex

		// $this::assertEquals("123.123.123.123", $this->ip->ipDecode("::ffff:7b7b:7b7b")); // Fully compressed IPv6 (not supported)

		// 	$this::assertEquals("192.0.2.128", $this->ip->ipDecode("::ffff:c000:0280")); // RFC 4291 short form (not supported)

		//	$this::assertEquals("8.8.8.8", $this->ip->ipDecode("0:0:0:0:0:ffff:808:808")); // Uncompressed mapped with short ints (not supported)

		//	$this::assertEquals("8.8.4.4", $this->ip->ipDecode("::ffff:808:404")); // Double compressed form (not supported)

		//	$this::assertEquals("1.2.3.4", $this->ip->ipDecode("::ffff:1.2.3.4")); // Embedded dot-decimal IPv4 (not supported)
	}


	public function testGetCurrentIP()
	{

		$method = new ReflectionMethod($this->ip, 'getCurrentIP');

		$tests = [
			0 => [
				'server'   => [
					'REMOTE_ADDR' => '123.123.123.123'
				],
				'expected' => '123.123.123.123'
			]
		];

		foreach($tests as $index => $test)
		{
			$this->ip->setIP(null);
			$result = $method->invoke($this->ip, $test['server']); // IP6
			$expected = $this->ip->ipEncode($test['expected']); // convert to IP6.

			$this::assertSame($expected, $result, "Failed on #$index");
		}

	}


	/**
	 * The address a proxy passes on is taken only from a proxy on a private address, also where the server reports IPv4 addresses in their IPv6 form.
	 */
	public function testForwardedAddressIsTakenFromAPrivateProxyOnly()
	{
		$method = new ReflectionMethod($this->ip, 'getCurrentIP');
		$seen = array();
		putenv('HTTP_X_FORWARDED_FOR=9.9.9.9');

		try
		{
			foreach(array('8.8.8.8', '::ffff:8.8.8.8', '10.0.0.45', '::ffff:10.0.0.45') as $remote)
			{
				$this->ip->setIP(null);
				$seen[$remote] = $this->ip->ipDecode($method->invoke($this->ip, array('REMOTE_ADDR' => $remote)));
			}
		}
		finally
		{
			putenv('HTTP_X_FORWARDED_FOR');
		}

		self::assertSame(array('8.8.8.8' => '8.8.8.8', '::ffff:8.8.8.8' => '8.8.8.8', '10.0.0.45' => '9.9.9.9', '::ffff:10.0.0.45' => '9.9.9.9'), $seen);
	}

	/**
	 * Test IPHandler::add_ban()
	 */
	public function testAdd_ban()
	{

		$this->ip->__construct();

		$banDurations = array(
			'0'  => 0,
			'-1' => 0, // manually added ban
			'-2' => 0, // flood
			'-3' => 8, // hits
			'-4' => 10, // multi-login
			'-5' => 0, // imported
			'-6' => 0,  // banned user
			'-8' => 0 // unknown
		);

	//	e107::getConfig()->set('ban_durations', $banDurations)->save(false, true, false);

		$result = $this->ip->add_ban(2, self::REASON, '123.123.123.123');
		$this::assertTrue($result);
	}

	/**
	 * A visitor inside a whitelisted range is let through however many bans
	 * cover the same address, and the whitelist row is the one remembered, so
	 * the log names it. The directory handed to the constructor is used as
	 * given: realpath() strips the trailing slash every file name is built on.
	 */
	public function testWhitelistedVisitorIsLetThroughAndRemembered()
	{
		$dir = $this->haveTable(array(
			array(self::TEST_NET, 1, eIPHandler::BAN_TYPE_WHITELIST, 0),
			array(self::VISITOR, 2, eIPHandler::BAN_TYPE_MANUAL, 0),
		));
		$_SERVER['REMOTE_ADDR'] = self::VISITOR;

		$this->ip->__construct($dir);

		self::assertSame(self::VISITOR, $this->ip->getIP(true));
		self::assertSame(self::TEST_NET, $this->handlerProperty('matchAddress'), 'the whitelist row has to be the match');
		self::assertFalse($this->handlerProperty('clearBan'));
		self::assertSame(rtrim(realpath($dir), '/').'/', $this->ip->getConfigDir());
	}

	/**
	 * An address no range covers is neither banned nor remembered.
	 */
	public function testUnlistedVisitorIsLetThrough()
	{
		$dir = $this->haveTable(array(array(self::TEST_NET, 1, eIPHandler::BAN_TYPE_MANUAL, 0)));
		$_SERVER['REMOTE_ADDR'] = self::STRANGER;

		$this->ip->__construct($dir);

		self::assertSame('', $this->handlerProperty('matchAddress'));
		self::assertFalse($this->handlerProperty('clearBan'));
	}

	/**
	 * An expired ban does not stop the visitor, but its row is remembered so
	 * ban() can delete it once the database is open, by id rather than by an
	 * address no wildcard row equals (#6205). A whitelist row over the same
	 * address is still the match.
	 */
	public function testExpiredBanIsRememberedForClearing()
	{
		$dir = $this->haveTable(array(array(self::VISITOR, 5, eIPHandler::BAN_TYPE_FLOOD, time() - 5)));
		$_SERVER['REMOTE_ADDR'] = self::VISITOR;

		$this->ip->__construct($dir);

		$expired = $this->handlerProperty('clearBan');
		self::assertSame(5, $expired['id'], 'the expired row is remembered by id');
		self::assertSame(self::VISITOR, $expired['ip']);
		self::assertSame('', $this->handlerProperty('matchAddress'));

		$dir = $this->haveTable(array(
			array('10.77.66.*', 6, eIPHandler::BAN_TYPE_FLOOD, time() - 5),
			array('10.77.0.0/16', 7, eIPHandler::BAN_TYPE_WHITELIST, 0),
		));
		$_SERVER['REMOTE_ADDR'] = '10.77.66.65';
		$this->ip = $this->make('eIPHandler');

		$this->ip->__construct($dir);

		$expired = $this->handlerProperty('clearBan');
		self::assertSame(6, $expired['id']);
		self::assertSame('10.77.0.0/16', $this->handlerProperty('matchAddress'));
	}

	/**
	 * A file that is not a range table, such as the prefix-token file older
	 * versions wrote under a similar name, leaves the visitor unbanned rather
	 * than stopping every request, and the site regenerates on the next
	 * database-backed check.
	 */
	public function testAForeignTableIsAnEmptyOne()
	{
		$dir = sys_get_temp_dir().'/e107_iph_'.uniqid('', true).'/';
		mkdir($dir, 0777, true);
		$this->scratchDirs[] = $dir;
		file_put_contents($dir.eIPHandler::BAN_FILE_RANGES_NAME.eIPHandler::BAN_FILE_EXTENSION, "<?php\n; die();\n0000:0000:0000:0000:0000:ffff:c633:644d -1 0\n");
		$_SERVER['REMOTE_ADDR'] = self::VISITOR;

		$this->ip->__construct($dir);

		self::assertSame('', $this->handlerProperty('matchAddress'));
		self::assertFalse($this->handlerProperty('rangeSetLoaded'), 'ban() has to know there is nothing loaded');
	}

	/**
	 * A ban row stored in dotted form bans the address it names. The old
	 * prefix scan compared it against the encoded visitor address and
	 * matched nobody, while the banlist screen listed it as live (#6245).
	 */
	public function testDottedIpv4BanRowBansTheAddress()
	{
		$this->haveRow(self::VISITOR, eIPHandler::BAN_TYPE_MANUAL);
		$this->ip->regenerateFiles();

		self::assertNotContains('REACHED', $this->bootAs(self::VISITOR), 'the dotted row has to ban the address it names');
		self::assertContains('REACHED', $this->bootAs(self::NEIGHBOUR), 'and nobody else');
	}

	/**
	 * A visit from inside an expired wildcard ban deletes that row. ban()
	 * used to delete by an address rebuilt from the truncated token, which
	 * no wildcard row equals, so the row stayed and cost one dead DELETE per
	 * request (#6205).
	 */
	public function testExpiredWildcardBanIsDeletedByBan()
	{
		$id = $this->haveRow('10.77.66.*', eIPHandler::BAN_TYPE_FLOOD, time() - 10);
		$this->ip->regenerateFiles();

		self::assertContains('REACHED', $this->bootAs('10.77.66.65'), 'an expired ban stops nobody');
		self::assertSame(0, e107::getDb()->createQueryBuilder()->from('banlist')->where('banlist_id', $id)->count(),
			'the expired row has to be gone after the visit');
	}

	/**
	 * The whitelist exists so the site's own people cannot be locked out by
	 * an automatic ban. add_ban() only ever looked for a whitelist row
	 * equal to the address, so a whitelisted range protected nobody in it.
	 * The addresses are passed encoded, as every caller in core passes them.
	 */
	public function testAddBanRefusesAnAddressInsideAWhitelistedRange()
	{
		$this->haveRow(self::TEST_NET, eIPHandler::BAN_TYPE_WHITELIST);
		$this->ip->regenerateFiles();
		$_SERVER['REMOTE_ADDR'] = self::STRANGER;
		$this->ip->__construct();
		$inside = $this->ip->ipEncode(self::VISITOR);
		$outside = $this->ip->ipEncode(self::OUTSIDER);

		self::assertFalse($this->ip->add_ban(2, self::REASON, $inside), 'an address inside a whitelisted range cannot be banned');
		self::assertSame(0, e107::getDb()->createQueryBuilder()->from('banlist')->where('banlist_ip', $inside)->count());
		self::assertTrue($this->ip->add_ban(2, self::REASON, $outside), 'an address outside it can');
		self::assertSame(1, e107::getDb()->createQueryBuilder()->from('banlist')->where('banlist_ip', $outside)->count());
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
			'an encoded address' => array('0000:0000:0000:0000:0000:ffff:0a4d:6305', true),
			'a short form' => array('2001:db8::6305', true),
			'a dotted address' => array('10.77.99.6', true),
			'a range' => array('2001:db8:6305::/48', true),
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
		$this->ip->__construct();

		$answer = $this->ip->add_ban(2, self::REASON, $address, 0);

		self::assertSame($stored, $answer);
		self::assertCount($stored ? 1 : 0, $this->rowsThisTestWrote());
	}

	/**
	 * A ban another request wrote between add_ban()'s look-up and its insert is answered as already banned.
	 */
	public function testABanAnotherRequestWroteFirstIsAnsweredAsAlreadyBanned()
	{
		require_once(__DIR__.'/fixtures/RacingBanHandlerFixture.php');

		$address = $this->ip->ipEncode(self::OUTSIDER);
		$restoreKey = \Test\BanlistAddressKey::set(true);
		$restorePrefs = $this->withCorePrefs(array('enable_rdns_on_ban' => 1));

		try
		{
			$handler = new RacingBanHandlerFixture();
			$handler->rivalRow = $this->banRow($address, eIPHandler::BAN_TYPE_FLOOD);

			$result = $handler->add_ban(2, self::REASON, $address, 0);
			$stored = e107::getDb()->createQueryBuilder()->from('banlist')->where('banlist_ip', $address)->count();
		}
		finally
		{
			e107::getDb()->createQueryBuilder()->delete('banlist')->where('banlist_ip', $address)->execute();
			$restorePrefs();
			$restoreKey();
		}

		self::assertSame(1, $result);
		self::assertSame(1, $stored);
		self::assertSame(0, $handler->regenerated, 'The request that lost wrote nothing, so it has no ban files to write again.');
	}

	public function testAnAddressWithABanAndAWhitelistEntryIsAnsweredAsWhitelisted()
	{
		$address = $this->ip->ipEncode(self::OUTSIDER);
		$this->haveRow($address, eIPHandler::BAN_TYPE_MANUAL);
		$this->haveRow($address, eIPHandler::BAN_TYPE_WHITELIST);

		self::assertFalse($this->ip->add_ban(2, self::REASON, $address, 0), 'checkBan() lets the whitelist entry win, so add_ban() has to answer the same way');
		self::assertCount(2, $this->rowsThisTestWrote());
	}

	/**
	 * @return array<string, array{callable}>
	 */
	public function reverseDnsAnswers()
	{
		return array(
			'a dotted host name' => array(function() { return 'host.example.test'; }),
			'no PTR record, so gethostbyaddr() hands the address back' => array(function($address) { return $address; }),
			'a single-label name' => array(function() { return 'localhost'; }),
		);
	}

	/**
	 * A ban list holding only host patterns is still a ban list. ban() skips
	 * the reverse-DNS check when it believes the list is empty, and the old
	 * file counted only address rows, so a host-only list was never checked.
	 * The table here holds one pattern and no address, which the old file
	 * could not express at all.
	 *
	 * @dataProvider reverseDnsAnswers
	 * @param callable $hostNameOf the reverse-DNS answer for an address
	 */
	public function testHostnameOnlyBanlistStillRunsTheDomainCheck($hostNameOf)
	{
		$asked = array();
		$this->ip = $this->make('eIPHandler', array(
			'get_host_name' => function($address) use (&$asked, $hostNameOf)
			{
				$asked[] = $address;

				return $hostNameOf($address);
			},
		));
		$dir = $this->haveTable(array(), 1);
		e107::getConfig()->set('enable_rdns', 1);
		$_SERVER['REMOTE_ADDR'] = self::STRANGER;
		$this->ip->__construct($dir);

		$this->ip->ban();

		self::assertSame(array($this->ip->getIP()), $asked, 'the reverse-DNS check has to run for a host-only list, and carry on whatever name it gets');
	}

	/**
	 * Deprecated, and still answering as it always has: the truncated token
	 * is padded with x nibbles and colons to the 39 characters of a stored
	 * address.
	 */
	public function testIp6AddWildcardsPadsToTheStoredLength()
	{
		self::assertSame('0000:0000:0000:0000:0000:ffff:0a4d:42xx', $this->ip->ip6AddWildcards('0000:0000:0000:0000:0000:ffff:0a4d:42'));
		self::assertSame('0000:0000:0000:0000:0000:ffff:xxxx:xxxx', $this->ip->ip6AddWildcards('0000:0000:0000:0000:0000:ffff'));
		self::assertSame('2001:0db8:0000:0000:0000:0000:0000:0001', $this->ip->ip6AddWildcards('2001:0db8:0000:0000:0000:0000:0000:0001'));
	}

	/**
	 * Deprecated, and still answering as it always has, including the
	 * answer that made it unfit for the ban file: a host name made of hex
	 * digits and dots is an address to it.
	 */
	public function testWhatIsThisKeepsItsRoughGuesses()
	{
		self::assertSame('ip', $this->ip->whatIsThis('10.77.66.65'));
		self::assertSame('ip', $this->ip->whatIsThis('2001:db8::1'));
		self::assertSame('ip', $this->ip->whatIsThis('10.77.66.*'));
		self::assertSame('ip', $this->ip->whatIsThis('bad.cc'));
		self::assertSame('email', $this->ip->whatIsThis('user@example.com'));
		self::assertSame('url', $this->ip->whatIsThis('https://example.com/'));
		self::assertSame('ftp', $this->ip->whatIsThis('ftp://example.com/'));
		self::assertSame('unknown', $this->ip->whatIsThis('example.org'));
	}

	public function testIsAddressRoutable()
	{

		$testCases = [
			['ip' => '8.8.8.8', 'expected' => true],
			['ip' => '192.168.1.1', 'expected' => false],
			['ip' => '127.0.0.1', 'expected' => false],
			['ip' => '10.0.0.45', 'expected' => false],
			['ip' => '172.20.5.4', 'expected' => false],
			['ip' => '169.254.1.2', 'expected' => false],
			['ip' => '224.0.0.1', 'expected' => false],
			['ip' => '240.0.0.1', 'expected' => false],
			['ip' => '24.300.0.124', 'expected' => false],
			['ip' => '2001:4860:4860::8888', 'expected' => true],
			['ip' => '::ffff:8.8.8.8', 'expected' => true],
			['ip' => '0000:0000:0000:0000:0000:ffff:0808:0808', 'expected' => true],
			['ip' => '::ffff:10.0.0.45', 'expected' => false],
			['ip' => '::ffff:127.0.0.1', 'expected' => false],
			['ip' => '::ffff:224.0.0.1', 'expected' => false],
			['ip' => '::1', 'expected' => false],
		];

		foreach($testCases as $case)
		{
			$desc = sprintf("%s should %s be routable", $case['ip'], $case['expected'] ? '' : 'not');
			$result = $this->ip->isAddressRoutable($case['ip']);
			$this::assertSame($case['expected'], $result, $desc);
		}

	}


	/**
	 * Test IPHandler::ipEncode()
	 */
	public function testIpEncode()
	{

		$tests = [
			// IPv4 to IPv6-mapped form
			0  => [
				'ip'        => '192.168.1.100',
				'wildCards' => false,
				'div'       => ':',
				'expected'  => '0000:0000:0000:0000:0000:ffff:c0a8:0164'
			],
			// IPv6
			1  => [
				'ip'        => '2001:0db8:85a3:0000:0000:8a2e:0370:7334',
				'wildCards' => false,
				'div'       => ':',
				'expected'  => '2001:0db8:85a3:0000:0000:8a2e:0370:7334'
			],
			// IPv6 (shortened)
			2  => [
				'ip'        => '2001:db8::1',
				'wildCards' => false,
				'div'       => ':',
				'expected'  => '2001:0db8:0000:0000:0000:0000:0000:0001'
			],
			// Zero-padded hex (div = '')
			3  => [
				'ip'        => '127.0.0.1',
				'wildCards' => false,
				'div'       => '',
				'expected'  => '00000000000000000000ffff7f000001'
			],
			// Wildcard input: expects encoded hex with xx
			4  => [
				'ip'        => '192.168.1.*',
				'wildCards' => true,
				'div'       => ':',
				'expected'  => '0000:0000:0000:0000:0000:ffff:c0a8:01xx'
			],

			// Invalid input
			5  => [
				'ip'        => 'not.an.ip',
				'wildCards' => false,
				'div'       => ':',
				'expected'  => '0000:0000:0000:0000:0000:ffff:0000:0000'
			],
			6  => [
				'ip'        => '192.168.1.x',
				'wildCards' => true,
				'div'       => ':',
				'expected'  => '0000:0000:0000:0000:0000:ffff:c0a8:01xx'
			],
			7  => [
				'ip'        => '',
				'wildCards' => false,
				'div'       => ':',
				'expected'  => false
			],
			8  => [
				'ip'        => null,
				'wildCards' => false,
				'div'       => ':',
				'expected'  => false
			],
			9  => [
				'ip'        => '*.*.*.*',
				'wildCards' => true,
				'div'       => ':',
				'expected'  => '0000:0000:0000:0000:0000:ffff:xxxx:xxxx'
			],
			10 => [
				'ip'        => '256.300.1.1', // invalid IP, should be 0-255.
				'wildCards' => false,
				'div'       => ':',
				'expected'  => '0000:0000:0000:0000:0000:ffff:10012c:0101' // should be false
			],
			11 => [
				'ip'        => '::',
				'wildCards' => false,
				'div'       => ':',
				'expected'  => '0000:0000:0000:0000:0000:0000:0000:0000'
			],
			12 => [
				'ip'        => 'ffff:ffff:ffff:ffff:ffff:ffff:ffff:ffff',
				'wildCards' => false,
				'div'       => ':',
				'expected'  => 'ffff:ffff:ffff:ffff:ffff:ffff:ffff:ffff'
			],
		];

		foreach($tests as $i => $case)
		{
			$result = $this->ip->ipEncode($case['ip'], $case['wildCards'], $case['div']);
			$msg = "Failed on test #$i ({$case['ip']})";
			$this::assertSame($case['expected'], $result, $msg);
		}

	}


	public function testMakeEmailQuery()
	{

		$email = 'cameron@mydomain.co.uk';

		// Test with empty $fieldname
		$result = $this->ip->makeEmailQuery($email, '');
		$expected = ['cameron@mydomain.co.uk', '*@mydomain.co.uk', '*.uk', '*.co.uk', '*.mydomain.co.uk'];
		$this::assertSame($expected, $result);


		// Test with default $fieldname
		$result = $this->ip->makeEmailQuery($email);
		$expected = "`banlist_ip`='cameron@mydomain.co.uk' OR `banlist_ip`='*@mydomain.co.uk' OR `banlist_ip`='*.uk' OR `banlist_ip`='*.co.uk' OR `banlist_ip`='*.mydomain.co.uk'";
		$this::assertSame($expected, $result);


		// Test invalid email
		$result = $this->ip->makeEmailQuery('invalid_email', '');
		$expected = [];
		$this::assertSame($expected, $result);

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
		self::assertSame($refused, $this->isRefused($this->bansOn($entries), $email));
	}

	public function testAnAddressOnTheWhitelistOutweighsTheBanOnItsDomain()
	{
		$rows = $this->bansOn(array('*@example.org'));
		$rows[] = $this->banRow('ann@example.org', eIPHandler::BAN_TYPE_WHITELIST);

		self::assertFalse($this->isRefused($rows, 'ann@example.org'));
	}

	public function testABanNeverTurnsAwayAMainAdministrator()
	{
		$rows = $this->bansOn(array('ann@example.org', '*@example.org', '*.example.org'));

		self::assertFalse($this->isRefused($rows, 'ann@example.org', '0'));
		self::assertTrue($this->isRefused($rows, 'ann@example.org', 'H'), 'an administrator with single permissions is under the list like a member');
	}

	public function testABanDoesNotTurnAwayAMainAdministratorWhoLooksAtTheSiteAsAMember()
	{
		self::assertFalse($this->isRefused($this->bansOn(array('*@example.org')), 'ann@example.org', '', 1));
	}

	public function testABanOnAnEmailAddressDoesNotWaitForTheBanFileToBeWritten()
	{
		self::assertTrue($this->isRefused($this->bansOn(array('*@example.org')), 'ann@example.org', '', 0, self::NO_BAN_FILE));
	}

	public function testABanDoesNotTurnAwayAMainAdministratorWhoTriesOutSomebodyElsesPermissions()
	{
		$emulate = "\$effective = new e107\\Reflection\\ReflectionMethod('e_user', '_setEffectiveModel'); \$effective->invoke(e107::getUser(), new e_user_model(array('user_admin' => 1, 'user_perms' => 'H'))); echo e107::getUser()->isMainAdmin() ? '' : '@@EMULATING@@'; ";

		self::assertFalse($this->isRefused($this->bansOn(array('*@example.org')), 'ann@example.org', '0', 0, $emulate));
		self::assertStringContainsString('@@EMULATING@@', $this->banPage);
	}

	public function testABanLeftBehindByAnImportThatNeverFinishedIsNotEnforced()
	{
		self::assertFalse($this->isRefused(array($this->banRow('*@example.org', eIPHandler::BAN_TYPE_TEMPORARY)), 'ann@example.org'));
	}

	public function testAnExpiredBanOnAnEmailAddressIsLifted()
	{
		$rows = array($this->banRow('*@example.org', eIPHandler::BAN_TYPE_MANUAL, time() - 10));

		self::assertFalse($this->isRefused($rows, 'ann@example.org'));
		self::assertSame(0, (int) e107::getDb()->count('banlist', '(*)', "WHERE banlist_reason = '".self::REASON."'"));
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

		self::assertSame($refused, $this->isRefused($rows, $email, '', 0, $seed));
	}

	public function testAWhitelistedNetworkAddressIsExemptFromABanOnTheEmailAddress()
	{
		$rows = $this->bansOn(array('*@example.org'));
		$rows[] = $this->banRow($this->ip->ipEncode('198.51.100.77'), eIPHandler::BAN_TYPE_WHITELIST);
		$rows[] = $this->banRow('0xanna@other.example', eIPHandler::BAN_TYPE_WHITELIST);

		foreach(array('198.51.100.77' => false, '198.51.100.78' => true) as $address => $refused)
		{
			putenv('REMOTE_ADDR='.$address);
			self::assertSame($refused, $this->isRefused($rows, 'ann@example.org'), $address);
			self::assertSame($refused, $this->isRefused($rows, 'ann@example.org', '', 0, self::NO_BAN_FILE), $address.' without a ban file');
		}
	}

	public function testAMainAdministratorCanSaveSettingsWithAnAddressThatIsOnTheBanList()
	{
		$save = "require_once(e_HANDLER.'validator_class.php'); foreach (array(USEREMAIL, 'bob@example.org') as \$email) { \$data = array('data' => array('user_email' => \$email), 'errors' => array()); e107::getUserSession()->userValidation(\$data); echo '@@'.\$email.(isset(\$data['errors']['user_email']) ? ' REFUSED@@' : ' KEPT@@'); } ";

		self::assertFalse($this->isRefused($this->bansOn(array('*.example.org')), 'ann@example.org', '0', 0, $save));
		self::assertStringContainsString('@@ann@example.org KEPT@@', $this->banPage);
		self::assertStringContainsString('@@bob@example.org REFUSED@@', $this->banPage);
	}

	public function testExtendingABanOnAnEmailAddressDoesNotWriteTheBanFiles()
	{
		$count = "e107::getConfig()->set('ban_retrigger', 1)->set('ban_durations', array(".eIPHandler::BAN_TYPE_MANUAL." => 1)); class CountingHandler extends eIPHandler { public function regenerateFiles() { echo '@@WRITTEN@@'; } } \$handler = new CountingHandler(); ";

		self::assertTrue($this->isRefused(array($this->banRow('*@example.org', eIPHandler::BAN_TYPE_MANUAL, time() + 60)), 'ann@example.org', '', 0, $count));
		self::assertStringNotContainsString('@@WRITTEN@@', $this->banPage);
		self::assertGreaterThan(time() + 3000, (int) e107::getDb()->retrieve('banlist', 'banlist_banexpires', "banlist_reason = '".self::REASON."'"));
	}

	public function testABanStillInForceCountsNextToOneThatIsOver()
	{
		$rows = array($this->banRow('*@example.org', eIPHandler::BAN_TYPE_MANUAL, time() - 10), $this->banRow('ann@example.org', eIPHandler::BAN_TYPE_FLOOD));

		self::assertTrue($this->isRefused($rows, 'ann@example.org'));
		self::assertSame(1, (int) e107::getDb()->count('banlist', '(*)', "WHERE banlist_reason = '".self::REASON."'"));
	}

	public function testAnEntryForADomainThatIsNoValidHostNameCounts()
	{
		self::assertTrue($this->isRefused($this->bansOn(array('*.müller.example')), 'ann@müller.example'));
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
				"\$parent = new e107\\Reflection\\ReflectionProperty('e_user', '_parent_id'); \$parent->setValue(e107::getUser(), ".$parentId."); ".
				"foreach(".var_export($rows, true)." as \$row) { echo e107::getDb()->insert('banlist', \$row) ? '@@LISTED@@' : ''; } ".
				"e107::getIPHandler()->regenerateFiles(); \$handler = new eIPHandler(); ".$seed."\$handler->ban(); echo '@@LET IN@@';", self::BUFFERED, array('USEREMAIL' => $email));
		}
		finally
		{
			$restore();
		}

		self::assertSame(count($rows), substr_count($page, '@@LISTED@@'), $page);
		$this->banPage = $page;

		return strpos($page, '@@LET IN@@') === false;
	}

	public function testAHostNameInCapitalsIsLookedUpTheSameWhateverTheLocale()
	{
		$handler = $this->make('eIPHandler', array(
			'askForHostName' => function() { return 'HOST.MAIL.IN'; },
		));
		$restore = $this->withLocale(LC_CTYPE, self::TURKISH_LOCALE);

		try
		{
			$host = $handler->makeDomainQuery($handler->get_host_name(self::STRANGER), '');
			$email = $this->ip->makeEmailQuery('Ann@MAIL.IN', '');
		}
		finally
		{
			$restore();
		}

		self::assertSame(array('*.in', '*.mail.in', '*.host.mail.in'), $host);
		self::assertSame(array('Ann@MAIL.IN', '*@mail.in', '*.in', '*.mail.in'), $email);
	}

	public function testMakeDomainQuery()
	{

		// Test valid domain
		$domain = 'mydomain.co.uk';
		$result = $this->ip->makeDomainQuery($domain, '');
		$expected = ['*.uk', '*.co.uk', '*.mydomain.co.uk'];
		$this::assertSame($expected, $result);


		// Test email address
		$result = $this->ip->makeDomainQuery('user@mydomain.co.uk', '');
		$expected = false;
		$this::assertSame($expected, $result);


		// Test invalid domain
		$result = $this->ip->makeDomainQuery('invalid#domain', '');
		$expected = false;
		$this::assertSame($expected, $result);


		// Test with fieldName
		$result = $this->ip->makeDomainQuery('mydomain.co.uk', 'banlist_ip');
		$expected = [
			"(`banlist_ip`='*.uk')",
			"(`banlist_ip`='*.co.uk')",
			"(`banlist_ip`='*.mydomain.co.uk')"
		];

		$this::assertSame($expected, $result);

	}


	// ----


	/**
	 * @group runs-in-separate-process
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @return void
	 */
	public function testCheckBanNoBan()
	{

		$query = "`banlist_ip`='cameron@mydomain.co.uk' OR `banlist_ip`='*@mydomain.co.uk' OR `banlist_ip`='*.uk' OR `banlist_ip`='*.co.uk' OR `banlist_ip`='*.mydomain.co.uk'";

		// Ensure no ban exists
		e107::getDb()->delete('banlist', "`banlist_ip` IN ('cameron@mydomain.co.uk', '*@mydomain.co.uk')");
		$this->ip->regenerateFiles();

		// Clear session cache
		e107::getSession('eIPHandler')->clearData();

		// Test: no ban
		$result = $this->ip->checkBan($query, true, true);
		$this::assertTrue($result);

		// Verify session cache is set
		$cached = e107::getSession('eIPHandler')->get('ban_check_' . md5($query));
		$this::assertIsArray($cached);
		$this::assertTrue($cached['result']);
		$this::assertArrayHasKey('timestamp', $cached);
	}

	/**
	 * @group runs-in-separate-process
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @return void
	 */
	public function testCheckBanActiveBan()
	{

		$this->ip->add_ban(1, '', 'cameron@mydomain.co.uk');

		// Test: active ban
		$query = "`banlist_ip`='cameron@mydomain.co.uk' OR `banlist_ip`='*@mydomain.co.uk' OR `banlist_ip`='*.uk' OR `banlist_ip`='*.co.uk' OR `banlist_ip`='*.mydomain.co.uk'";
		$result = $this->ip->checkBan($query, true, true);
		$this::assertFalse($result); // ie. banned.

		// Verify session cache is set
		$cached = e107::getSession('eIPHandler')->get('ban_check_' . md5($query));
		$this::assertIsArray($cached);
		$this::assertFalse($cached['result']);
		$this::assertArrayHasKey('timestamp', $cached);

		// Cleanup
		e107::getDb()->delete('banlist');
		$this->ip->regenerateFiles();
	}

	/**
	 * @group runs-in-separate-process
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @return void
	 */
	public function testCheckBanThrottling()
	{

		$query = "`banlist_ip`='cameron@mydomain.co.uk' OR `banlist_ip`='*@mydomain.co.uk' OR `banlist_ip`='*.uk' OR `banlist_ip`='*.co.uk' OR `banlist_ip`='*.mydomain.co.uk'";

		// Ensure no ban exists
		e107::getDb()->delete('banlist', "`banlist_ip` IN ('cameron@mydomain.co.uk', '*@mydomain.co.uk')");


		$result1 = $this->ip->checkBan($query, true, true);
		$result2 = $this->ip->checkBan($query, true, true);

		$this::assertTrue($result1);
		$this::assertTrue($result2);

		// Verify session cache is set
		$cached = e107::getSession('eIPHandler')->get('ban_check_' . md5($query));
		$this::assertIsArray($cached);
		$this::assertTrue($cached['result']);
	}

	/**
	 * @group runs-in-separate-process
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @return void
	 */
	public function testCheckBanCacheExpiration()
	{
		e107::getSession('eIPHandler')->clearData();
		$query = "`banlist_ip`='cameron@mydomain.co.uk' OR `banlist_ip`='*@mydomain.co.uk' OR `banlist_ip`='*.uk' OR `banlist_ip`='*.co.uk' OR `banlist_ip`='*.mydomain.co.uk'";

		// Ensure no ban exists
		e107::getDb()->delete('banlist', "`banlist_ip` IN ('cameron@mydomain.co.uk', '*@mydomain.co.uk')");
		$this->ip->regenerateFiles();

		// Set a cached result (no ban)
		e107::getSession('eIPHandler')->set('ban_check_' . md5($query), [
			'result'    => true,
			'timestamp' => time() - 5 // Within 10 seconds
		]);

		// Test: cached result within 10 seconds
		$result = $this->ip->checkBan($query, true, true);
		$this::assertTrue($result);

		// Simulate cache expiration (11 seconds)
		e107::getSession('eIPHandler')->set('ban_check_' . md5($query), [
			'result'    => true,
			'timestamp' => time() - 370 // must be more than 360 @see checkban() line $cached['timestamp'] <= 360
		]);

		$this->ip->add_ban(1,"nothing", 'cameron@mydomain.co.uk');

		// Test: new ban after expiration
		$result = $this->ip->checkBan($query, true, true);
		$this::assertFalse($result);

		// Cleanup
		e107::getDb()->delete('banlist', "`banlist_ip`='cameron@mydomain.co.uk'");
	}

	/**
	 * A banned visitor coming back extends the ban that stopped them. banlist_ip
	 * is unique only together with the type, so keying the write on the address
	 * reaches every row stored under it, each one by the hours
	 * configured for the enforced row's type rather than its own.
	 *
	 * @group runs-in-separate-process
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @return void
	 */
	public function testRetriggerLeavesAnotherBanOnTheSameAddressAlone()
	{
		$config = e107::getConfig();
		$config->set('ban_retrigger', 1);
		$config->set('ban_durations', array(eIPHandler::BAN_TYPE_MANUAL => self::RETRIGGER_HOURS));

		$laterExpiry = time() + 999999;
		$enforced = $this->haveRow(self::STRANGER, eIPHandler::BAN_TYPE_MANUAL, time() + 60);
		$other = $this->haveRow(self::STRANGER, eIPHandler::BAN_TYPE_FLOOD, $laterExpiry);

		$before = time();
		self::assertFalse($this->ip->checkBan("`banlist_ip`='".self::STRANGER."'", false, true),
			'the address is banned, so the check has to report it banned');

		self::assertGreaterThanOrEqual($before + (self::RETRIGGER_HOURS * 3600), $this->expiryOf($enforced),
			'the ban that stopped the visitor has to run for its full duration again');
		self::assertSame($laterExpiry, $this->expiryOf($other),
			'the other ban on that address is a ban of its own and nothing retriggered it');
	}

	/**
	 * Clearing a ban that has run out is a write on that row. Keyed on the
	 * caller's whole WHERE clause instead, it took every other ban the clause
	 * matched with it, which for the registration screen's address-or-domain
	 * query means one lapsed address ban deleting the live domain ban beside it.
	 *
	 * @group runs-in-separate-process
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @return void
	 */
	public function testClearingAnExpiredBanLeavesTheLiveOnesItWasLookedUpWith()
	{
		$laterExpiry = time() + 999999;
		$expired = $this->haveRow(self::OUTSIDER, eIPHandler::BAN_TYPE_MANUAL, time() - 60);
		$live = $this->haveRow(self::STRANGER, eIPHandler::BAN_TYPE_FLOOD, $laterExpiry);

		$query = "`banlist_ip`='".self::OUTSIDER."' OR `banlist_ip`='".self::STRANGER."'";
		self::assertFalse($this->ip->checkBan($query, false, true),
			'the ban that ran out is cleared and the one still in force counts');

		self::assertSame(array($live), $this->rowsThisTestWrote(),
			'the ban that ran out is cleared, and the one that has not is left where it was');
		self::assertSame($laterExpiry, $this->expiryOf($live),
			'a ban that has not run out has to survive the clearing of one that has');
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
