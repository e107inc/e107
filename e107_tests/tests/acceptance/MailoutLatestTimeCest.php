<?php

/**
 * The earliest and the latest time to send, entered on the confirmation page of a mail.
 */
class MailoutLatestTimeCest
{
	const MAIL = 98721;

	public function _before(AcceptanceTester $I)
	{
		$I->resetFloodProtection();
		$I->haveInDatabase('e107_mail_content', array(
			'mail_source_id'      => self::MAIL,
			'mail_content_status' => 20,
			'mail_total_count'    => 1,
			'mail_togo_count'     => 1,
			'mail_create_date'    => time(),
			'mail_creator'        => 1,
			'mail_create_app'     => 'core',
			'mail_title'          => 'mailoutlatesttimecest',
			'mail_subject'        => 'mailoutlatesttimecest',
			'mail_body'           => 'mailoutlatesttimecest',
			'mail_body_templated' => '',
			'mail_other'          => '',
		));
		$I->loginAsAdmin();
	}

	public function bothTimesAreObeyed(AcceptanceTester $I)
	{
		$first = strtotime('+10 days');
		$last = strtotime('+20 days');
		$this->sendLater($I, $first, $last);

		$I->seeInDatabase('e107_mail_content', array('mail_source_id' => self::MAIL, 'mail_content_status' => 10, 'mail_last_date' => $last, 'mail_end_send' => 0));
		$I->seeInDatabase('e107_mail_recipients', array('mail_detail_id' => self::MAIL, 'mail_send_date' => $first));

		$I->amOnPage('/e107_admin/mailout.php?mode=pending&action=list');
		$I->see('Expiry Date');
		$I->see((string) date('Y', $last), '#plugin-mailout-list-table');
	}

	public function anEmptyFieldMeansNoLimit(AcceptanceTester $I)
	{
		$I->updateInDatabase('e107_mail_content', array('mail_last_date' => 1), array('mail_source_id' => self::MAIL));
		$this->sendLater($I, '', '');

		$I->seeInDatabase('e107_mail_content', array('mail_source_id' => self::MAIL, 'mail_content_status' => 10, 'mail_last_date' => 0, 'mail_end_send' => 0));
		$I->dontSeeInDatabase('e107_mail_recipients', array('mail_detail_id' => self::MAIL, 'mail_send_date' => strtotime('1999-11-30')));
	}

	/**
	 * @dataProvider latestTimesThatAreOver
	 */
	public function aLatestTimeThatIsOverIsRefused(AcceptanceTester $I, \Codeception\Example $times)
	{
		$this->sendLater($I, $times[0], $times[1]);

		$I->see('The latest time to send must be in the future');
		$I->seeInDatabase('e107_mail_content', array('mail_source_id' => self::MAIL, 'mail_content_status' => 20));
	}

	protected function latestTimesThatAreOver()
	{
		return array(
			array('', strtotime('-1 day')),
			array(strtotime('+20 days'), strtotime('+10 days')),
		);
	}

	public function aCopyHasNoLatestTime(AcceptanceTester $I)
	{
		$I->updateInDatabase('e107_mail_content', array('mail_content_status' => 0, 'mail_last_date' => 1), array('mail_source_id' => self::MAIL));
		$I->amOnPage('/e107_admin/mailout.php?mode=sent&action=list');
		$I->submitForm('#plugin-mailout-list-form', array('multiselect' => array(self::MAIL => self::MAIL), 'etrigger_batch' => 'copy'));

		$I->seeInDatabase('e107_mail_content', array('mail_title' => 'mailoutlatesttimecest', 'mail_content_status' => 22, 'mail_last_date' => 0));
		$I->seeInDatabase('e107_mail_content', array('mail_source_id' => self::MAIL, 'mail_content_status' => 0, 'mail_last_date' => 1));
	}

	public function aHeldEmailWhoseLatestTimeIsOverIsNotSent(AcceptanceTester $I)
	{
		$over = strtotime('2020-01-20 12:00');
		$I->updateInDatabase('e107_mail_content', array('mail_content_status' => 21, 'mail_last_date' => $over), array('mail_source_id' => self::MAIL));
		$this->haveRecipient($I, 13);
		$I->amOnPage('/e107_admin/mailout.php?mode=held&action=list');
		$I->see('Expiry Date');
		$I->see('2020', '#plugin-mailout-list-table');
		$I->submitForm('#plugin-mailout-list-form', array('multiselect' => array(self::MAIL => self::MAIL), 'etrigger_batch' => 'release'));

		$I->see('their latest time to send ("Expiry Date") is over');
		$I->dontSee('Emails that will go out');
		$I->seeInDatabase('e107_mail_content', array('mail_source_id' => self::MAIL, 'mail_content_status' => 21));
	}

	/**
	 * Post what the date picker leaves in its hidden fields.
	 *
	 * @param int|string $first
	 * @param int|string $last
	 */
	private function sendLater(AcceptanceTester $I, $first, $last)
	{
		$I->amOnPage('/e107_admin/mailout.php?mode=pending&action=list');
		$I->amOnPage('/e107_admin/mailout.php?mode=main&action=send&id='.self::MAIL.'&e-token='.$I->grabToken());
		$this->haveRecipient($I, 22);
		$I->submitForm('#email_send', array('mail_earliest_time' => $first, 'mail_latest_time' => $last), 'email_send');
	}

	private function haveRecipient(AcceptanceTester $I, $status)
	{
		$I->haveInDatabase('e107_mail_recipients', array(
			'mail_recipient_id'    => 0,
			'mail_recipient_email' => 'mailoutlatesttimecest@example.invalid',
			'mail_recipient_name'  => 'mailoutlatesttimecest',
			'mail_status'          => $status,
			'mail_detail_id'       => self::MAIL,
			'mail_send_date'       => 0,
			'mail_target_info'     => '',
		));
	}
}
