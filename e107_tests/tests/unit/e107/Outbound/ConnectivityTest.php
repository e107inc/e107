<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\Outbound;

/**
 * What an administrator is told of the gate's records: when e107.org last answered, how the newest request to it went and why it failed, for the endpoints on e107.org together and for each endpoint alone.
 */
class ConnectivityTest extends \Test\Unit
{
	use \Test\GateDouble;

	/** A time the seeded records count back from, and the step between them. */
	const NOON = 1765108800;
	const HOUR = 3600;

	/** @var callable */
	private $restorePrefs;

	protected function _before()
	{
		$this->restorePrefs = $this->withCorePrefs(array('longdate' => '%Y-%m-%d %H:%M', 'shortdate' => '%d/%m/%Y'));

		\e107::includeLan(e_LANGUAGEDIR.'English/admin/lan_privacy.php', true);
	}

	protected function _after()
	{
		call_user_func($this->restorePrefs);
		$this->removeGate();
	}

	/**
	 * @param array $addresses as {@see Endpoints::__construct()}
	 * @return Connectivity over a gate that holds the seeded records and fails the test when it is asked to request
	 */
	private function connectivity(array $addresses = array())
	{
		$gate = $this->gate(new \e_pref('e107_tests_connectivity'), $this->gateTransportNeverAsked(), $addresses);

		return new Connectivity($gate, \e107::getDate(), \e107::getParser());
	}

	/**
	 * @param string $endpoint
	 * @param int $attempted when the endpoint was last asked
	 * @param string|null $reason why that failed, null when it succeeded
	 * @param int $succeeded when it last succeeded, where that was before a failure
	 * @return void
	 */
	private function seed($endpoint, $attempted, $reason = null, $succeeded = 0)
	{
		$this->gateHolds(array($endpoint => self::gateRecord($attempted, $reason, $succeeded)));
	}

	/**
	 * @param int $time
	 * @return string the time as the site writes a long date
	 */
	private static function written($time)
	{
		return \e107::getDate()->convert_date($time, 'long');
	}

	/**
	 * @return array the phrases of the page's language file, by key
	 */
	private static function phrases()
	{
		return self::englishPhrases('admin/lan_privacy.php');
	}

	public function testWithNothingOnRecordThereIsNoSuccessAndNoAttempt()
	{
		$connectivity = $this->connectivity();

		self::assertNull($connectivity->lastSuccess());
		self::assertNull($connectivity->lastAttempt());

		foreach((new Endpoints())->ids() as $id)
		{
			self::assertNull($connectivity->lastAttemptAt($id), $id);
		}
	}

	public function testASuccessIsBothTheLastSuccessAndTheLastAttempt()
	{
		$this->seed('update-check', self::NOON);
		$phrases = self::phrases();
		$succeeded = array('when' => self::written(self::NOON), 'succeeded' => true, 'reason' => '');

		$connectivity = $this->connectivity();

		self::assertStringStartsWith('2025-12-07 ', self::written(self::NOON));
		self::assertNotSame(self::written(self::NOON), self::written(self::NOON - self::HOUR));
		self::assertSame(self::written(self::NOON), $connectivity->lastSuccess());
		self::assertSame(array('request' => $phrases['LAN_PRIVACY_UPDATE_CHECK_LABEL']) + $succeeded, $connectivity->lastAttempt());
		self::assertSame($succeeded, $connectivity->lastAttemptAt('update-check'));
		self::assertNull($connectivity->lastAttemptAt('news-feed'));
	}

	/**
	 * @return array[] the reason a record holds, then the key of the phrase that words it and the status that phrase shows
	 */
	public function reasons()
	{
		return array(
			'a name lookup'                    => array('dns', 'LAN_PRIVACY_REASON_DNS', ''),
			'a connection'                     => array('connect', 'LAN_PRIVACY_REASON_CONNECT', ''),
			'a timeout'                        => array('timeout', 'LAN_PRIVACY_REASON_TIMEOUT', ''),
			'the secure connection'            => array('tls', 'LAN_PRIVACY_REASON_TLS', ''),
			'a server error'                   => array('http-503', 'LAN_PRIVACY_REASON_HTTP', '503'),
			'a page that is not there'         => array('http-404', 'LAN_PRIVACY_REASON_HTTP', '404'),
			'an empty answer'                  => array('empty', 'LAN_PRIVACY_REASON_EMPTY', ''),
			'an address that did not resolve'  => array('unresolved', 'LAN_PRIVACY_REASON_UNRESOLVED', ''),
			'a failure nothing is known about' => array('failed', 'LAN_PRIVACY_REASON_FAILED', ''),
			'a reason nobody knows'            => array('p7rp', 'LAN_PRIVACY_REASON_FAILED', ''),
			'a known reason in capitals'       => array('DNS', 'LAN_PRIVACY_REASON_FAILED', ''),
			'a status that is no number'       => array('http-5x3', 'LAN_PRIVACY_REASON_FAILED', ''),
			'a status that is missing'         => array('http-', 'LAN_PRIVACY_REASON_FAILED', ''),
			'a status with a line after it'    => array("http-503\n", 'LAN_PRIVACY_REASON_FAILED', ''),
			'the tier, which records nothing'  => array('tier', 'LAN_PRIVACY_REASON_FAILED', ''),
			'no reason at all'                 => array('', 'LAN_PRIVACY_REASON_FAILED', ''),
		);
	}

	/**
	 * @dataProvider reasons
	 * @param string $reason
	 * @param string $key
	 * @param string $status
	 */
	public function testAFailureIsWordedByItsReasonAndLeavesTheEarlierSuccessStanding($reason, $key, $status)
	{
		$this->seed('news-feed', self::NOON, $reason, self::NOON - self::HOUR);
		$phrases = self::phrases();
		$worded = str_replace('[x]', $status, $phrases[$key]);
		$failed = array('when' => self::written(self::NOON), 'succeeded' => false, 'reason' => $worded);

		$connectivity = $this->connectivity();

		self::assertNotSame('', $worded);
		self::assertStringNotContainsString('[', $worded);
		self::assertSame($worded, $connectivity->reason($reason));
		self::assertSame(array('request' => $phrases['LAN_PRIVACY_NEWS_FEED_LABEL']) + $failed, $connectivity->lastAttempt());
		self::assertSame($failed, $connectivity->lastAttemptAt('news-feed'));
		self::assertSame(self::written(self::NOON - self::HOUR), $connectivity->lastSuccess());
	}

	public function testOnlyAFailureThatBroughtNoAnswerBackCountsAsUnanswered()
	{
		$connectivity = $this->connectivity();
		$unanswered = array();

		foreach(array('dns', 'connect', 'timeout', 'tls', 'unresolved', 'http-503', 'http-404', 'empty', 'failed', 'p7rp', 'DNS', 'tier', '') as $reason)
		{
			if($connectivity->unanswered($reason))
			{
				$unanswered[] = $reason;
			}
		}

		self::assertSame(array('dns', 'connect', 'timeout', 'tls', 'unresolved'), $unanswered);
	}

	public function testEveryReasonTheGateRecordsHasWordsOfItsOwn()
	{
		$phrases = self::phrases();
		$connectivity = $this->connectivity();
		$worded = array();

		foreach(array('dns', 'connect', 'timeout', 'tls', 'http-500', 'empty', 'unresolved', 'failed') as $reason)
		{
			$worded[$reason] = $connectivity->reason($reason);
		}

		self::assertSame(array_values(array_unique($worded)), array_values($worded));
		self::assertSame($phrases['LAN_PRIVACY_REASON_FAILED'], $worded['failed']);
	}

	/**
	 * @return array[] when the update check and the plugin feed were each last asked, then the endpoint the newest attempt is
	 */
	public function orders()
	{
		return array(
			'the update check asked last' => array(self::NOON, self::NOON - self::HOUR, 'update-check'),
			'the plugin feed asked last'  => array(self::NOON - self::HOUR, self::NOON, 'plugin-feed'),
			'both in the same second'     => array(self::NOON, self::NOON, 'update-check'),
		);
	}

	/**
	 * @dataProvider orders
	 * @param int $updateCheck
	 * @param int $pluginFeed
	 * @param string $newest
	 */
	public function testTheNewestAttemptAndTheNewestSuccessAreTakenAcrossTheEndpoints($updateCheck, $pluginFeed, $newest)
	{
		$this->seed('update-check', $updateCheck, 'timeout', $updateCheck - 2 * self::HOUR);
		$this->seed('plugin-feed', $pluginFeed, 'dns', $pluginFeed - 2 * self::HOUR);
		$phrases = self::phrases();
		$expected = array(
			'update-check' => array('LAN_PRIVACY_UPDATE_CHECK_LABEL', 'LAN_PRIVACY_REASON_TIMEOUT'),
			'plugin-feed'  => array('LAN_PRIVACY_PLUGIN_FEED_LABEL', 'LAN_PRIVACY_REASON_DNS'),
		);

		$connectivity = $this->connectivity();

		self::assertSame(array(
			'request'   => $phrases[$expected[$newest][0]],
			'when'      => self::written(max($updateCheck, $pluginFeed)),
			'succeeded' => false,
			'reason'    => $phrases[$expected[$newest][1]],
		), $connectivity->lastAttempt());
		self::assertSame(self::written(max($updateCheck, $pluginFeed) - 2 * self::HOUR), $connectivity->lastSuccess());
	}

	public function testTheDownloadsFromGitHubAreNoContactWithE107Org()
	{
		$this->seed('update-check', self::NOON - 3 * self::HOUR, 'connect');
		$this->seed('language-pack-download', self::NOON - self::HOUR);
		$this->seed('github-sync', self::NOON, 'failed');
		$phrases = self::phrases();

		$connectivity = $this->connectivity();

		self::assertNull($connectivity->lastSuccess());
		self::assertSame($phrases['LAN_PRIVACY_UPDATE_CHECK_LABEL'], $connectivity->lastAttempt()['request']);
		self::assertSame(
			array('when' => self::written(self::NOON - self::HOUR), 'succeeded' => true, 'reason' => ''),
			$connectivity->lastAttemptAt('language-pack-download')
		);
		self::assertSame(
			array('when' => self::written(self::NOON), 'succeeded' => false, 'reason' => $phrases['LAN_PRIVACY_REASON_FAILED']),
			$connectivity->lastAttemptAt('github-sync')
		);
	}

	public function testWithOnlyDownloadsFromGitHubOnRecordThereIsNoAttemptAtE107Org()
	{
		$this->seed('language-pack-download', self::NOON);
		$this->seed('github-sync', self::NOON);

		$connectivity = $this->connectivity();

		self::assertNull($connectivity->lastSuccess());
		self::assertNull($connectivity->lastAttempt());
	}

	public function testAFeedASiteMovedOffE107OrgIsNoContactWithE107Org()
	{
		$this->seed('news-feed', self::NOON);
		$this->seed('theme-feed', self::NOON - self::HOUR);
		$phrases = self::phrases();

		$connectivity = $this->connectivity(array('news-feed' => 'https://mirror.example/adminfeed'));

		self::assertSame(self::written(self::NOON - self::HOUR), $connectivity->lastSuccess());
		self::assertSame($phrases['LAN_PRIVACY_THEME_FEED_LABEL'], $connectivity->lastAttempt()['request']);
		self::assertSame(self::written(self::NOON), $connectivity->lastAttemptAt('news-feed')['when']);
	}
}
