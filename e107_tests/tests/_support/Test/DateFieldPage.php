<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

/**
 * A public page with one empty date field, named e107_tests_date, for a WebDriver Cest that uses its calendar.
 */
trait DateFieldPage
{
	private static $dateField = 'input[id^=e-datepicker-]';

	private static $calendar = '.datetimepicker.dropdown-menu';

	/**
	 * @param array $options as {@see \e_form::datepicker()} takes them
	 */
	private function amOnDateField(\WebDriverTester $I, array $options)
	{
		$I->haveProbe('e107_tests_date_field_probe.php', strtr($this->dateFieldSource(), array('{{OPTIONS}}' => var_export($options, true))));
		$I->amOnProbe();
		$I->waitForElement(self::$calendar, 5);
	}

	private function openCalendar(\WebDriverTester $I)
	{
		$I->click(self::$dateField);
		$I->waitForElementVisible(self::$calendar, 5);
	}

	/** @return string */
	private function dateFieldSource()
	{
		return <<<'PHP'
<?php
// Fixture for Test\DateFieldPage.
$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
$e107_tests_date_field = e107::getForm()->datepicker('e107_tests_date', '', {{OPTIONS}});
require_once(HEADERF);
echo $e107_tests_date_field;
require_once(FOOTERF);
PHP;
	}
}
