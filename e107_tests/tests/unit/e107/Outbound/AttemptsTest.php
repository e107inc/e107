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

use e107\Cache\Stamp;

/**
 * What is remembered of each endpoint's requests: the last success, the last attempt and its reason, and when a run of failures began.
 */
class AttemptsTest extends \Test\Unit
{
	/** An hour, in seconds: how long ago the seeded records were written. */
	const EARLIER = 3600;

	/** @var string */
	private $directory;

	/** @var Stamp */
	private $stamps;

	/** @var Attempts */
	private $attempts;

	protected function _before()
	{
		$this->directory = e_TEMP.'e107_tests_outbound_attempts/';

		if(!is_dir($this->directory))
		{
			mkdir($this->directory, 0755);
		}

		$this->stamps = new Stamp($this->directory);
		$this->attempts = new Attempts($this->stamps);
	}

	protected function _after()
	{
		array_map('unlink', glob($this->directory.'*.php'));
		rmdir($this->directory);
	}

	/**
	 * @param array $record
	 * @return void
	 */
	private function seedUpdateCheck(array $record)
	{
		$this->stamps->write('outbound_update_check', $record);
	}

	public function testNothingRecordedReadsAsNull()
	{
		self::assertNull($this->attempts->last('update-check'));
	}

	public function testASuccessIsRecordedWithNoReasonAndNoFailingRun()
	{
		$before = time();
		$this->attempts->record('update-check', true, 'ignored');
		$last = $this->attempts->last('update-check');

		self::assertSame(array('last_success', 'last_attempt', 'succeeded', 'reason', 'failing_since'), array_keys($last));
		self::assertGreaterThanOrEqual($before, $last['last_success']);
		self::assertSame($last['last_success'], $last['last_attempt']);
		self::assertTrue($last['succeeded']);
		self::assertSame('', $last['reason']);
		self::assertSame(0, $last['failing_since']);
	}

	public function testAFirstFailureStartsARunAndHasNoSuccessToRemember()
	{
		$before = time();
		$this->attempts->record('update-check', false, 'timeout');
		$last = $this->attempts->last('update-check');

		self::assertSame(0, $last['last_success']);
		self::assertGreaterThanOrEqual($before, $last['last_attempt']);
		self::assertFalse($last['succeeded']);
		self::assertSame('timeout', $last['reason']);
		self::assertSame($last['last_attempt'], $last['failing_since']);
	}

	public function testAFailureAfterASuccessKeepsTheSuccessAndStartsARun()
	{
		$earlier = time() - self::EARLIER;
		$this->seedUpdateCheck(array('last_success' => $earlier, 'last_attempt' => $earlier, 'succeeded' => true, 'reason' => '', 'failing_since' => 0));

		$this->attempts->record('update-check', false, 'http-503');
		$last = $this->attempts->last('update-check');

		self::assertSame($earlier, $last['last_success']);
		self::assertGreaterThan($earlier, $last['last_attempt']);
		self::assertFalse($last['succeeded']);
		self::assertSame('http-503', $last['reason']);
		self::assertSame($last['last_attempt'], $last['failing_since']);
	}

	public function testAFurtherFailureKeepsTheStartOfTheRunAndTakesTheNewReason()
	{
		$earlier = time() - self::EARLIER;
		$this->seedUpdateCheck(array('last_success' => $earlier - self::EARLIER, 'last_attempt' => $earlier, 'succeeded' => false, 'reason' => 'timeout', 'failing_since' => $earlier));

		$this->attempts->record('update-check', false, 'connect');
		$last = $this->attempts->last('update-check');

		self::assertSame($earlier - self::EARLIER, $last['last_success']);
		self::assertGreaterThan($earlier, $last['last_attempt']);
		self::assertSame('connect', $last['reason']);
		self::assertSame($earlier, $last['failing_since']);
	}

	public function testASuccessEndsTheRun()
	{
		$earlier = time() - self::EARLIER;
		$this->seedUpdateCheck(array('last_success' => 0, 'last_attempt' => $earlier, 'succeeded' => false, 'reason' => 'timeout', 'failing_since' => $earlier));

		$this->attempts->record('update-check', true);
		$last = $this->attempts->last('update-check');

		self::assertGreaterThan($earlier, $last['last_success']);
		self::assertTrue($last['succeeded']);
		self::assertSame('', $last['reason']);
		self::assertSame(0, $last['failing_since']);
	}

	public function testEachEndpointKeepsARecordOfItsOwn()
	{
		$this->attempts->record('news-feed', true);
		$this->attempts->record('plugin-feed', false, 'empty');
		$this->attempts->record('theme-feed', false, 'dns');

		self::assertTrue($this->attempts->last('news-feed')['succeeded']);
		self::assertSame('empty', $this->attempts->last('plugin-feed')['reason']);
		self::assertSame('dns', $this->attempts->last('theme-feed')['reason']);
		self::assertNull($this->attempts->last('update-check'));
		self::assertCount(3, glob($this->directory.'outbound_*.php'), 'one file per endpoint, so requests that run side by side write different files');
	}

	public function testARecordThatLacksAFieldReadsAsNull()
	{
		$this->seedUpdateCheck(array('last_attempt' => time(), 'succeeded' => true));

		self::assertNull($this->attempts->last('update-check'));
	}
}
