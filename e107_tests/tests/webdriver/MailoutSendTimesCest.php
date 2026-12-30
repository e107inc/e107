<?php

/** The confirmation page of a mail takes over the times that are picked in its two calendars. */
class MailoutSendTimesCest
{
	const MAIL = 98731;

	public function theTimesPickedInTheCalendarsAreObeyed(WebDriverTester $I)
	{
		$I->haveInDatabase('e107_mail_content', array(
			'mail_source_id'      => self::MAIL,
			'mail_content_status' => 20,
			'mail_create_date'    => time(),
			'mail_creator'        => 1,
			'mail_create_app'     => 'core',
			'mail_title'          => 'mailoutsendtimescest',
			'mail_subject'        => 'mailoutsendtimescest',
			'mail_body'           => 'mailoutsendtimescest',
			'mail_body_templated' => '',
			'mail_other'          => '',
		));
		$I->amSignedInAs();
		$I->amOnPage('/e107_admin/mailout.php?mode=pending&action=list');
		$I->amOnPage('/e107_admin/mailout.php?mode=main&action=send&id='.self::MAIL.'&e-token='.$I->grabToken());

		$this->pickADay($I, 'mail_earliest_time', 1);
		$this->pickADay($I, 'mail_latest_time', 2);
		$first = (int) $I->grabValueFrom('input[name=mail_earliest_time]');
		$last = (int) $I->grabValueFrom('input[name=mail_latest_time]');
		$I->assertGreaterThan(time(), $first);
		$I->assertGreaterThan($first, $last);

		$I->click('button[name=email_send]');
		$I->waitForText('Emails added to send queue', 10);
		$I->seeInDatabase('e107_mail_content', array('mail_source_id' => self::MAIL, 'mail_content_status' => 10, 'mail_last_date' => $last));
	}

	/**
	 * @param string $field
	 * @param int $months how many months ahead
	 */
	private function pickADay(WebDriverTester $I, $field, $months)
	{
		$calendar = '.datetimepicker.dropdown-menu[style*="display: block"]';

		$I->click('#e-datepicker-'.str_replace('_', '-', $field));
		$I->waitForElementVisible($calendar, 5);
		for($i = 0; $i < $months; $i++)
		{
			$I->click($calendar.' .datetimepicker-days th.next');
		}
		$I->click('//td[@class="day" and text()="15"][ancestor::div[contains(@style, "display: block")]]');
		$I->click($calendar.' .datetimepicker-hours .hour:nth-child(12)');
		$I->click($calendar.' .datetimepicker-minutes .minute:nth-child(7)');
		$I->waitForElementNotVisible($calendar, 5);
	}
}
