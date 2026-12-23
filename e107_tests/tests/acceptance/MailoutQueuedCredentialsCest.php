<?php

/**
 * A queued mail's per-recipient values carry the recipient's activation link and, for a resend that resets passwords, the new password; an administrator who may only send mail does not get to read them.
 */
class MailoutQueuedCredentialsCest
{
	const MAIL_ID = 98701;

	const RECIPIENT = 'mailoutqueuedcest';

	const KEY = 'mailoutqueuedcestactivationkey';

	const PASSWORD = 'MailoutQueuedCestPassword';

	const MAILER = 'mailoutqueuedcestw';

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
			'mail_body'           => '',
			'mail_body_templated' => '',
			'mail_other'          => var_export(array('mail_send_style' => 'signup'), true),
		));

		$I->haveInDatabase('e107_mail_recipients', array(
			'mail_recipient_id'    => 1,
			'mail_recipient_email' => self::RECIPIENT.'@example.com',
			'mail_recipient_name'  => self::RECIPIENT,
			'mail_status'          => 13,
			'mail_detail_id'       => self::MAIL_ID,
			'mail_send_date'       => 2147483647,
			'mail_target_info'     => var_export(array(
				'USERNAME'        => self::RECIPIENT,
				'LOGINNAME'       => self::RECIPIENT,
				'PASSWORD'        => self::PASSWORD,
				'ACTIVATION_LINK' => 'signup.php?activate.1.'.self::KEY,
				'ACTIVATION_URL'  => 'signup.php?activate.1.'.self::KEY,
				'SIGNUP_LINK'     => self::KEY,
			), true),
		));
	}

	public function theRecipientListOffersNoColumnWithTheirValues(AcceptanceTester $I)
	{
		$I->loginAsDelegatedAdmin(self::MAILER, 'W');

		$I->amOnPage('/e107_admin/mailout.php?mode=recipients&action=list');
		$I->see(self::RECIPIENT);

		$I->sendPostRequest('/e107_admin/mailout.php?mode=recipients&action=list', array(
			'e-token'           => $I->grabToken(),
			'e-columns'         => array('mail_target_id', 'mail_recipient_name', 'mail_recipient_email', 'mail_target_info', 'options'),
			'etrigger_ecolumns' => 1,
		));

		$I->amOnPage('/e107_admin/mailout.php?mode=recipients&action=list');
		$I->see(self::RECIPIENT);
		$I->dontSeeInSource(self::KEY);
		$I->dontSeeInSource(self::PASSWORD);
	}

	public function aRecipientsPreviewShowsExampleCredentials(AcceptanceTester $I)
	{
		$I->loginAsDelegatedAdmin(self::MAILER, 'W');

		$I->amOnPage('/e107_admin/mailout.php?mode=main&action=preview&id='.self::MAIL_ID.'&user=1');
		$I->see(self::RECIPIENT);
		$I->seeInSource('testing-activation');
		$I->seeInSource('MyPass123');
		$I->dontSeeInSource(self::KEY);
		$I->dontSeeInSource(self::PASSWORD);
	}

	public function aPreviewIsAPageWithoutScripts(AcceptanceTester $I)
	{
		$I->loginAsAdmin();

		$I->amOnPage('/e107_admin/mailout.php?mode=main&action=preview&id='.self::MAIL_ID.'&user=1');
		$I->see(self::RECIPIENT);
		$I->seeHttpHeader('Content-Security-Policy', "script-src 'none'");
	}

	public function aPreviewShowsAStoredNameAsText(AcceptanceTester $I)
	{
		$I->updateInDatabase('e107_mail_recipients', array('mail_target_info' => var_export(array('USERNAME' => '<em>Ann</em>'), true)), array('mail_detail_id' => self::MAIL_ID));
		$I->loginAsAdmin();

		$I->amOnPage('/e107_admin/mailout.php?mode=main&action=preview&id='.self::MAIL_ID.'&user=1');
		$I->see('<em>Ann</em>');
		$I->dontSeeElement('em');
	}
}
