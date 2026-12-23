<?php

/**
 * A mail that a main administrator saves keeps the address he uses for the site; one that anybody else saves keeps none, whatever the form posts.
 */
class MailoutSiteAddressCest
{
	const MAILER = 'mailoutsiteaddresscestw';

	const POSTED = 'https://mailoutsiteaddresscest.invalid';

	public function onlyAMainAdministratorsRequestSaysWhatTheAddressOfTheSiteIs(AcceptanceTester $I)
	{
		$title = 'mailoutsiteaddresscest'.uniqid();

		$I->resetAllCookies();
		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/mailout.php?mode=main&action=create');
		$this->save($I, $title);
		$this->seeAddress($I, $title, true);

		$id = $I->grabFromDatabase('e107_mail_content', 'mail_source_id', array('mail_title' => $title));

		$I->resetAllCookies();
		$I->loginAsDelegatedAdmin(self::MAILER, 'W');
		$I->amOnPage('/e107_admin/mailout.php?mode=main&action=edit&id='.$id);
		$this->save($I, $title);
		$this->seeAddress($I, $title, false);

		$I->amOnPage('/e107_admin/mailout.php?mode=main&action=create');
		$this->save($I, $title.'b');
		$this->seeAddress($I, $title.'b', false);
	}

	private function save(AcceptanceTester $I, $title)
	{
		$I->submitForm('#plugin-mailout-form', array(
			'mail_title'   => $title,
			'mail_subject' => $title,
			'mail_body'    => 'Key |SIGNUP_LINK|',
			'mail_site'    => self::POSTED,
			'mail_other'   => array('mail_site' => self::POSTED),
		), 'etrigger_submit');
	}

	private function seeAddress(AcceptanceTester $I, $title, $isKept)
	{
		$other = (string) $I->grabFromDatabase('e107_mail_content', 'mail_other', array('mail_title' => $title));

		$I->assertStringContainsString('mail_site', $other, 'the mail must have been saved');
		$I->assertSame($isKept ? 1 : 0, preg_match('~mail_site\W+https?:~', $other));
		$I->assertStringNotContainsString(self::POSTED, $other);
	}
}
