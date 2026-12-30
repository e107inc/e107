<?php

/**
 * An email that became old while the mail queue stood still is held until an administrator sends or deletes it.
 */
class MailoutOverdueCest
{
	const OLD = 98711;

	const NEW_ONE = 98712;

	const NOBODY = 4000000;

	const HELD = '/e107_admin/mailout.php?mode=held&action=list';

	const PENDING_BOX = "a[href*='mailout.php?mode=pending&action=list']";

	const NOTICE = 'Old emails held back: 1.';

	public function _before(AcceptanceTester $I)
	{
		$I->resetFloodProtection();
		$I->updateInDatabase('e107_core', array('e107_value' => 0), array('e107_name' => 'mail_queue_last_move'));

		$this->haveWaitingEmail($I, self::OLD, 100);
		$this->haveWaitingEmail($I, self::NEW_ONE, 0);
	}

	public function _after(AcceptanceTester $I)
	{
		$this->switchTheTask($I, 0);
	}

	public function theMailPageSendsNoOldEmail(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$this->workThroughTheQueue($I);
		$I->assertSame('100', trim($I->grabPageSource()), 'The progress bar arrives');
		$this->seeOnlyTheNewEmailHadItsTurn($I);

		$this->choose($I, 'release');
		$I->see('Emails that will go out: 1');
		$I->dontSee(self::NOTICE);

		$this->workThroughTheQueue($I);
		$I->seeInDatabase('e107_mail_recipients', array('mail_detail_id' => self::OLD, 'mail_status' => 2));
	}

	public function theScheduledTaskSendsNoOldEmail(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/cron.php');
		$this->switchTheTask($I, 1);
		$I->amOnPage('/e107_admin/cron.php?mode=main&action=setup');
		$I->assertSame(1, preg_match('/cron\.php\?token=([0-9a-f]{40})/', $I->grabPageSource(), $found));
		$I->resetCookie('PHPSESSID');
		$this->waitForTheDueWindow();

		$I->amOnPage('/cron.php?token='.$found[1]);
		$I->see('OK');
		$this->seeOnlyTheNewEmailHadItsTurn($I);
	}

	public function theAdminHomeLeadsToTheListWhereItCanBeDeleted(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/admin.php');
		$I->dontSee(self::NOTICE);
		$I->seeElement(self::PENDING_BOX);
		$this->workThroughTheQueue($I);

		$I->amOnPage('/e107_admin/admin.php');
		$I->see(self::NOTICE);
		$I->dontSeeElement(self::PENDING_BOX);
		$I->click('Held Mailshots', '.alert-warning');
		$I->seeElement("option[value='release']");
		$I->see(self::NOTICE);

		$this->choose($I, 'delete');
		$I->click('Confirm Delete');
		$I->dontSeeInDatabase('e107_mail_content', array('mail_source_id' => self::OLD));
		$I->dontSeeInDatabase('e107_mail_recipients', array('mail_detail_id' => self::OLD));

		$I->amOnPage('/e107_admin/admin.php');
		$I->dontSee(self::NOTICE);
	}

	public function anAdministratorWhoMayOnlySendMailDecidesToo(AcceptanceTester $I)
	{
		$I->updateInDatabase('e107_mail_content', array('mail_content_status' => 21), array('mail_source_id' => self::OLD));
		$I->loginAsDelegatedAdmin('mailoutoverduecest', 'W');
		$I->amOnPage(self::HELD);
		$I->see(self::NOTICE);

		$this->choose($I, 'release');
		$I->dontSee(self::NOTICE);
		$I->seeInDatabase('e107_mail_content', array('mail_source_id' => self::OLD, 'mail_content_status' => 10));
	}

	public function anEmailThatIPutOnHoldMyselfIsNotSentFromThere(AcceptanceTester $I)
	{
		$I->updateInDatabase('e107_mail_content', array('mail_content_status' => 21), array('mail_source_id' => self::OLD));
		$I->updateInDatabase('e107_mail_recipients', array('mail_status' => 21), array('mail_detail_id' => self::OLD));
		$I->loginAsAdmin();
		$I->amOnPage(self::HELD);
		$I->see('mailoutoverduecest'.self::OLD);
		$I->dontSee('Old emails held back');
		$I->dontSeeElement("option[value='release']");

		$this->choose($I, 'release');
		$I->see('because an administrator put them on hold');
		$I->dontSee('Emails that will go out');
		$I->seeInDatabase('e107_mail_content', array('mail_source_id' => self::OLD, 'mail_content_status' => 21));
	}

	/**
	 * Its recipient has no account any more, so the queue cancels it when its turn comes.
	 */
	private function seeOnlyTheNewEmailHadItsTurn(AcceptanceTester $I)
	{
		$I->seeInDatabase('e107_mail_recipients', array('mail_detail_id' => self::NEW_ONE, 'mail_status' => 2));
		$I->seeInDatabase('e107_mail_recipients', array('mail_detail_id' => self::OLD, 'mail_status' => 13));
		$I->seeInDatabase('e107_mail_content', array('mail_source_id' => self::OLD, 'mail_content_status' => 21));
	}

	private function switchTheTask(AcceptanceTester $I, $active)
	{
		$I->updateInDatabase('e107_cron', array('cron_active' => $active, 'cron_tab' => '* * * * *'), array('cron_function' => '_system::procEmailQueue'));
	}

	/**
	 * cron.php runs a task on '* * * * *' only in the first 45 seconds of a minute.
	 */
	private function waitForTheDueWindow()
	{
		\Test\Poll::until(function()
		{
			return (int) date('s') < 35;
		}, 30);
	}

	private function choose(AcceptanceTester $I, $action)
	{
		$I->amOnPage(self::HELD);
		$I->submitForm('#plugin-mailout-list-form', array(
			'multiselect'    => array(self::OLD => self::OLD),
			'etrigger_batch' => $action,
		));
	}

	/**
	 * As the progress bar does after "Send Now".
	 */
	private function workThroughTheQueue(AcceptanceTester $I)
	{
		$I->amOnPage(self::HELD);
		$url = '/e107_admin/mailout.php?mode='.self::NEW_ONE.'&e-token='.$I->grabToken();
		$I->sendAjaxGetRequest($url);
		$I->sendAjaxGetRequest($url);
	}

	private function haveWaitingEmail(AcceptanceTester $I, $id, $days)
	{
		$queued = time() - $days * 86400;

		$I->haveInDatabase('e107_mail_content', array(
			'mail_source_id'      => $id,
			'mail_content_status' => 10,
			'mail_total_count'    => 1,
			'mail_togo_count'     => 1,
			'mail_create_date'    => $queued,
			'mail_creator'        => 1,
			'mail_create_app'     => 'notify',
			'mail_title'          => 'mailoutoverduecest'.$id,
			'mail_subject'        => 'mailoutoverduecest'.$id,
			'mail_body'           => 'mailoutoverduecest',
			'mail_body_templated' => '',
			'mail_other'          => var_export(array('mail_send_style' => 'notify'), true),
		));

		$I->haveInDatabase('e107_mail_recipients', array(
			'mail_recipient_id'    => self::NOBODY,
			'mail_recipient_email' => 'mailoutoverduecest@example.invalid',
			'mail_recipient_name'  => 'mailoutoverduecest',
			'mail_status'          => 13,
			'mail_detail_id'       => $id,
			'mail_send_date'       => $queued,
			'mail_target_info'     => var_export(array('USERNAME' => 'mailoutoverduecest'), true),
		));
	}
}
