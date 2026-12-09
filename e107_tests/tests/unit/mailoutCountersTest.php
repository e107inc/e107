<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The counters e107_admin/mailout.php takes down when an admin deletes a pending recipient.
 *
 * @see https://github.com/e107inc/e107/issues/6667
 */
class mailoutCountersTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\PageXPath;
	use \Test\ScriptClassPages;
	use \Test\RefusedStatements;

	/** @var int */
	private $mail = 0;

	/** @var int */
	private $recipient = 0;

	protected function _before()
	{
		require_once(e_HANDLER.'mail_manager_class.php');

		$this->mail = (int) e107::getDb()->insert('mail_content', array(
			'mail_content_status' => MAIL_STATUS_PENDING,
			'mail_total_count'    => 5,
			'mail_togo_count'     => 0,
			'mail_title'          => 'mailoutCountersTest',
			'mail_subject'        => 'mailoutCountersTest',
			'mail_body'           => 'body',
		));

		$this->recipient = (int) e107::getDb()->insert('mail_recipients', array(
			'mail_recipient_email' => 'mailout-counters@e107help.test',
			'mail_recipient_name'  => 'mailoutCountersTest',
			'mail_status'          => MAIL_STATUS_PENDING,
			'mail_detail_id'       => $this->mail,
		));
	}

	protected function _after()
	{
		e107::getDb()->delete('mail_recipients', 'mail_target_id = '.$this->recipient);
		e107::getDb()->delete('mail_content', 'mail_source_id = '.$this->mail);
	}

	public function testDeletingAPendingRecipientCountsItOffAMailWithNoneLeftToGo()
	{
		$page = $this->openAsScriptClass(e_UC_NOBODY, 'e107_admin/mailout.php', 'mode=recipients&action=list',
			array('etrigger_delete' => array($this->recipient => $this->recipient)), $this->recordStatements());

		self::assertNoRowLeft('mail_recipients', 'mail_target_id', array($this->recipient), $page);
		$this->assertNoRefusalNaming($page, 'mail_togo_count');

		$counts = e107::getDb()->retrieve('mail_content', 'mail_total_count, mail_togo_count', 'mail_source_id = '.$this->mail);

		self::assertSame(array(4, 0), array((int) $counts['mail_total_count'], (int) $counts['mail_togo_count']));
	}
}
