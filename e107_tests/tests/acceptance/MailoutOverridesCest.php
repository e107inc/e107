<?php

/**
 * A mail keeps only the plain values its form posts for its other fields, so an administrator who may only send mail cannot post settings for the mailer into it.
 */
class MailoutOverridesCest
{
	const MAILER = 'mailoutoverridescestw';

	const BCC = 'mailoutoverridescest@example.invalid';

	public function aComposedMailKeepsNoPostedArray(AcceptanceTester $I)
	{
		$title = 'mailoutoverridescest'.uniqid();

		$I->loginAsDelegatedAdmin(self::MAILER, 'W');

		$I->amOnPage('/e107_admin/mailout.php?mode=main&action=create');
		$I->submitForm('#plugin-mailout-form', array(
			'mail_title'      => $title,
			'mail_subject'    => $title,
			'mail_body'       => 'Key |SIGNUP_LINK|',
			'mail_overrides'  => array('bcc' => self::BCC),
			'mail_send_style' => array('header' => '', 'body' => '{BODY}', 'footer' => '', 'bcc' => self::BCC),
		), 'etrigger_submit');

		$other = (string) $I->grabFromDatabase('e107_mail_content', 'mail_other', array('mail_title' => $title));

		$I->assertStringContainsString('mail_body_author', $other, 'the mail must have been saved');
		$I->assertStringNotContainsString(self::BCC, $other);
	}
}
