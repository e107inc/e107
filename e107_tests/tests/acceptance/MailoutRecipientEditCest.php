<?php

/**
 * A queued recipient's copy goes to the address its mail was built for unless the main administrator edits it, so an administrator who may only send mail cannot redirect a member's personalised values.
 */
class MailoutRecipientEditCest
{
	const MAIL_ID = 98711;

	const RECIPIENT = 'mailoutrecipienteditcest';

	const ADDRESS = 'mailoutrecipienteditcest@example.invalid';

	const MAILER = 'mailoutrecipienteditcestw';

	/** @var int */
	private $targetId;

	public function _before(AcceptanceTester $I)
	{
		$I->resetFloodProtection();

		$I->haveInDatabase('e107_mail_content', array(
			'mail_source_id'      => self::MAIL_ID,
			'mail_content_status' => 20,
			'mail_total_count'    => 1,
			'mail_togo_count'     => 1,
			'mail_create_date'    => 1,
			'mail_creator'        => 1,
			'mail_create_app'     => 'core',
			'mail_title'          => self::RECIPIENT,
			'mail_subject'        => self::RECIPIENT,
			'mail_body'           => 'Key |SIGNUP_LINK|',
			'mail_body_templated' => '',
			'mail_other'          => var_export(array('mail_send_style' => 'textonly'), true),
		));

		$this->targetId = (int) $I->haveInDatabase('e107_mail_recipients', array(
			'mail_recipient_id'    => 1,
			'mail_recipient_email' => self::RECIPIENT.'@example.com',
			'mail_recipient_name'  => self::RECIPIENT,
			'mail_status'          => 22,
			'mail_detail_id'       => self::MAIL_ID,
			'mail_send_date'       => 0,
			'mail_target_info'     => var_export(array('SIGNUP_LINK' => 'mailoutrecipienteditcestkey'), true),
		));
	}

	public function aMailOnlyAdministratorCannotReaddressAQueuedCopy(AcceptanceTester $I)
	{
		$I->loginAsDelegatedAdmin(self::MAILER, 'W');

		$this->postAddress($I, self::ADDRESS);

		$I->seeInDatabase('e107_mail_recipients', array('mail_target_id' => $this->targetId, 'mail_recipient_email' => self::RECIPIENT.'@example.com'));

		$I->amOnPage('/e107_admin/mailout.php?mode=recipients&action=edit&id='.$this->targetId);
		$I->dontSeeElement('input[name=mail_recipient_email]');
	}

	public function theMainAdministratorMayStillEditAQueuedCopy(AcceptanceTester $I)
	{
		$I->loginAsAdmin();

		$this->postAddress($I, self::ADDRESS);

		$I->seeInDatabase('e107_mail_recipients', array('mail_target_id' => $this->targetId, 'mail_recipient_email' => self::ADDRESS));
	}

	private function postAddress(AcceptanceTester $I, $address)
	{
		$I->amOnPage('/e107_admin/mailout.php?mode=recipients&action=list');
		$I->sendPostRequest('/e107_admin/mailout.php?mode=recipients&action=edit&id='.$this->targetId, array(
			'e-token'              => $I->grabToken(),
			'mail_recipient_email' => $address,
			'mail_detail_id'       => self::MAIL_ID,
			'mail_status'          => 22,
			'etrigger_submit'      => 'update',
		));
	}
}
