<?php

/** The date picker's calendar stays folded on a theme that loads no Bootstrap, because backcompat.css carries the dropdown rule the widget leaves to Bootstrap. */
class DatePickerWithoutBootstrapCest
{
	use \Test\DateFieldPage;

	public function _before(WebDriverTester $I)
	{
		$I->haveThemeFixture('tpstate3_plain');
		$I->haveSiteTheme('tpstate3_plain');
	}

	public function calendarStaysFoldedUntilTheFieldIsClicked(WebDriverTester $I)
	{
		$this->amOnDateField($I, array('format' => 'yyyy-mm-dd', 'return' => 'string'));
		$I->seeElement(self::$dateField);
		$I->dontSeeElement(self::$calendar);

		$this->openCalendar($I);

		$drop = $I->executeJS('var calendar = document.querySelector(".datetimepicker.dropdown-menu").getBoundingClientRect(), field = document.querySelector("input.e-date").getBoundingClientRect(); return Math.round(calendar.top - field.top);');
		$I->assertGreaterThan(0, $drop, 'The calendar did not hang from its field');
		$I->assertLessThan(40, $drop, 'The calendar opened somewhere other than under its field');
	}
}
