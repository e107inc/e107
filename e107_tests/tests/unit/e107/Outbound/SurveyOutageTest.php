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
 * When a run of failed update checks is news: only on a Survey site, only once its first and latest failures are seven days apart, and named by the time it began.
 */
class SurveyOutageTest extends \Test\Unit
{
	use \Test\GateDouble;

	const NOW = 1765108800;
	const DAY = 86400;

	/** @var \e_pref */
	private $config;

	protected function _before()
	{
		$this->config = new \e_pref('e107_tests_survey_outage');
	}

	protected function _after()
	{
		$this->removeGate();
	}

	/**
	 * @param string|null $tier the tier the site stores, null for none
	 * @param array|null $record what is on record of the update check, null for nothing
	 * @return int[]|null
	 */
	private function outage($tier, $record)
	{
		if($record !== null)
		{
			$this->gateHolds(array('update-check' => $record));
		}

		$this->config->set('privacy_tier', $tier);
		$outage = new SurveyOutage($this->gate($this->config, $this->gateTransportNeverAsked()));

		return $outage->run();
	}

	/**
	 * @param string|null $tier as {@see SurveyOutageTest::outage()}
	 * @param array|null $record as {@see SurveyOutageTest::outage()}
	 * @return int when the run that is news began, 0 when none is
	 */
	private function since($tier, $record)
	{
		$run = $this->outage($tier, $record);

		return ($run === null) ? 0 : $run['first'];
	}

	/**
	 * @param int $began when the run's first update check failed
	 * @return array the record of a run whose latest update check failed at {@see SurveyOutageTest::NOW}
	 */
	private static function failingSince($began)
	{
		return self::gateRecord(self::NOW, 'dns', 0, $began);
	}

	/**
	 * @return array[] the stored tier, then how long before its latest failure the run of failed update checks began, in seconds, then whether that is news
	 */
	public function failingRuns()
	{
		return array(
			'Survey, seven days to the second' => array('survey', 7 * self::DAY, true),
			'Survey, a second short of seven'  => array('survey', 7 * self::DAY - 1, false),
			'Survey, six days'                 => array('survey', 6 * self::DAY, false),
			'Survey, a month'                  => array('survey', 30 * self::DAY, true),
			'Survey in another case, a month'  => array(" Survey\n", 30 * self::DAY, true),
			'Functional, a month'              => array('functional', 30 * self::DAY, false),
			'Dark, a month'                    => array('dark', 30 * self::DAY, false),
			'no tier stored, a month'          => array(null, 30 * self::DAY, false),
		);
	}

	/**
	 * @dataProvider failingRuns
	 * @param string|null $tier
	 * @param int $lasted
	 * @param bool $news
	 */
	public function testARunOfFailuresIsNewsOnlyOnASurveySiteOnceItHasLastedSevenDays($tier, $lasted, $news)
	{
		$began = self::NOW - $lasted;

		self::assertSame($news ? $began : 0, $this->since($tier, self::failingSince($began)));
	}

	public function testOneFailureNobodyHasRepeatedIsNoNewsHoweverLongAgoItWas()
	{
		self::assertSame(0, $this->since('survey', self::gateRecord(self::NOW - 30 * self::DAY, 'dns')));
	}

	public function testTheRunIsGivenByItsFirstFailureAndItsLatest()
	{
		$began = self::NOW - 8 * self::DAY;

		self::assertSame(
			array('first' => $began, 'last' => self::NOW - 60),
			$this->outage('survey', self::gateRecord(self::NOW - 60, 'timeout', self::NOW - 9 * self::DAY, $began))
		);
	}

	public function testAnUpdateCheckThatLastSucceededIsNoNewsHoweverLongAgo()
	{
		self::assertSame(0, $this->since('survey', self::gateRecord(self::NOW - 30 * self::DAY)));
	}

	public function testASurveySiteWithNoUpdateCheckOnRecordHasNothingToSay()
	{
		self::assertSame(0, $this->since('survey', null));
	}

	public function testOnlyTheUpdateChecksRecordCounts()
	{
		$this->gateHolds(array('news-feed' => self::failingSince(self::NOW - 30 * self::DAY)));

		self::assertSame(0, $this->since('survey', null));
	}

	public function testASuccessEndsARunAndTheNextRunIsDatedFromItsOwnStart()
	{
		$first = self::NOW - 30 * self::DAY;
		$second = self::NOW - 8 * self::DAY;

		self::assertSame($first, $this->since('survey', self::failingSince($first)));
		self::assertSame(0, $this->since('survey', self::gateRecord(self::NOW - 10 * self::DAY)));
		self::assertSame($second, $this->since('survey', self::failingSince($second)));
	}
}
