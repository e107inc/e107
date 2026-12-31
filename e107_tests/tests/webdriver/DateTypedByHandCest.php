<?php

/** A date typed into a date field is the date the form sends, spaces and all, and the open calendar moves to it. */
class DateTypedByHandCest
{
	use \Test\DateFieldPage;

	/**
	 * @dataProvider typedDates
	 */
	public function aTypedDateIsKeptAndTheCalendarFollowsIt(WebDriverTester $I, \Codeception\Example $date)
	{
		$this->typeDate($I, array('format' => $date['format'], 'return' => 'string'), $date['typed']);

		$I->seeInField('input[name=e107_tests_date]', $date['typed']);
	}

	/** @return array */
	protected function typedDates()
	{
		return array(
			array('format' => 'dd M yyyy', 'typed' => '01 Dec 2020'),
			array('format' => 'dd.mm.yyyy', 'typed' => '01.12.2020'),
		);
	}

	public function aTypedDateAndTimeIsSentAsItsTimestamp(WebDriverTester $I)
	{
		$this->typeDate($I, array('mode' => 'datetime', 'format' => 'DD, dd M, yyyy HH:ii P'), 'Tuesday, 01 Dec, 2020 02:30 PM');

		$I->seeInField('input[name=e107_tests_date]', $I->executeJS('return String(new Date(2020, 11, 1, 14, 30).getTime() / 1000);'));
	}

	private function typeDate(WebDriverTester $I, array $options, $typed)
	{
		$this->amOnDateField($I, $options);
		$this->openCalendar($I);

		$I->pressKey(self::$dateField, $typed);
		$I->see('December 2020', '.datetimepicker-days .switch');
		$I->assertSame('1', $I->grabTextFrom('.datetimepicker-days .day.active'));

		$I->pressKey(self::$dateField, \Facebook\WebDriver\WebDriverKeys::TAB);
		$I->seeInField(self::$dateField, $typed);
	}
}
