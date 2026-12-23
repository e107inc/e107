<?php

/**
 * Which private messages an administrator of the PM plugin reaches through its admin pages.
 *
 * @see e107_plugins/pm/admin_config.php  pm_admin::$perm, private_msg_ui::init()
 */
class PmAdminMessagesCest
{
	const ADMIN = '/e107_plugins/pm/admin_config.php';

	const THEIRS = 'p7pm between two members';

	const OWN = 'p7pm to the administrator';

	/** LAN_NO_PERMISSIONS */
	const REFUSED = 'You do not have permission';

	/** @var int id of a message between two other members */
	private $theirs;

	public function _before(AcceptanceTester $I)
	{
		$I->resetAllCookies();
		$I->havePluginInstalled('pm');

		$from = $I->haveMember('p7pmfrom', 'p7pmfrom');
		$to = $I->haveMember('p7pmto', 'p7pmto');
		$this->theirs = $this->haveMessage($I, $from, $to, self::THEIRS);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->dropPluginInstall('pm');
	}

	public function anAdministratorOfThePluginDoesNotSeeOtherMembersMessages(AcceptanceTester $I)
	{
		$this->haveMessage($I, 1, $this->loginAsPmAdministrator($I), self::OWN);

		$I->amOnPage(self::ADMIN.'?mode=main&action=list');
		$I->dontSeeInSource(self::THEIRS);

		foreach(array('main', 'inbox', 'outbox') as $mode)
		{
			$I->amOnPage(self::ADMIN.'?mode='.$mode.'&action=edit&id='.$this->theirs);
			$I->dontSeeInSource(self::THEIRS);
		}

		foreach(array('outbox', 'Outbox', 'INBOX', 'Inbox', 'inbox') as $mode)
		{
			$I->amOnPage(self::ADMIN.'?mode='.$mode.'&action=list');
			$I->dontSeeInSource(self::THEIRS);
		}

		$I->seeInSource(self::OWN);
	}

	public function anAdministratorOfThePluginKeepsTheOptionsAndTheirOwnMessages(AcceptanceTester $I)
	{
		$own = $this->haveMessage($I, 1, $this->loginAsPmAdministrator($I), self::OWN);

		foreach(array('main&action=prefs', 'main&action=limits', 'main&action=maint', 'inbox&action=list', 'outbox&action=list', 'outbox&action=create') as $page)
		{
			$I->amOnPage(self::ADMIN.'?mode='.$page);
			$I->dontSee(self::REFUSED);
			$I->seeElement('input[name="e-token"]');
		}

		$this->markRead($I, 'inbox', $own);
		$I->seeInDatabase('e107_private_msg', array('pm_id' => $own, 'pm_read' => 1));
	}

	public function theAnswerKeepsTheSubjectAText(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$I->amOnPage(self::ADMIN.'?mode=outbox&action=create&to=1&subject='.base64_encode('Use &lt;b&gt;, 5 &lt; 6'));
		$I->seeInField('input[name=pm_subject]', 'Re: Use &lt;b>, 5 &lt; 6');
	}

	public function theInboxIsThatOfTheAdministratorAlone(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$toANameLikeTheId = $this->haveMessage($I, $I->haveMember('p7pmgroup', 'p7pmgroup'), '1st group, ', 'p7pm to a group');

		$I->amOnPage(self::ADMIN.'?mode=inbox&action=list');
		$I->dontSeeInSource('p7pm to a group');

		foreach(array($this->theirs, $toANameLikeTheId) as $id)
		{
			$I->amOnPage(self::ADMIN.'?mode=inbox&action=edit&id='.$id);
			$I->dontSeeInSource('p7pm ');
			$this->markRead($I, 'inbox', $id);
			$I->seeInDatabase('e107_private_msg', array('pm_id' => $id, 'pm_read' => 0));
		}
	}

	public function anAdministratorOfThePluginCannotRewriteOrMarkAnotherMembersMessage(AcceptanceTester $I)
	{
		$this->loginAsPmAdministrator($I);
		$token = $I->grabFreshAdminToken(self::ADMIN.'?mode=inbox&action=list');

		foreach(array('main', 'inbox', 'outbox') as $mode)
		{
			$I->sendPostRequest(self::ADMIN.'?mode='.$mode.'&action=edit&id='.$this->theirs, array(
				'pm_subject'      => 'p7pm rewritten',
				'pm_text'         => 'p7pm rewritten',
				'etrigger_submit' => 'update',
				'e-token'         => $token,
			));
			$this->markRead($I, $mode, $this->theirs);
		}

		$I->seeInDatabase('e107_private_msg', array('pm_id' => $this->theirs, 'pm_subject' => self::THEIRS, 'pm_text' => self::THEIRS, 'pm_read' => 0));
	}

	public function aNewMessageGoesToTheMemberPicked(AcceptanceTester $I)
	{
		$to = (int) $I->grabFromDatabase('e107_user', 'user_id', array('user_name' => 'p7pmto'));

		$this->sendNewMessage($I, (string) $to);

		$I->seeInDatabase('e107_private_msg', array('pm_subject' => 'p7pm new', 'pm_to' => $to));
	}

	public function aNewMessageToATypedNameIsRefused(AcceptanceTester $I)
	{
		$this->sendNewMessage($I, 'p7pmto');

		$I->assertStringContainsString('Please enter a recipient', $I->grabPageSource());
		$I->dontSeeInDatabase('e107_private_msg', array('pm_subject' => 'p7pm new'));
	}

	/**
	 * @example {"to": "%dnd_dave"}
	 * @example {"to": "%d.dave"}
	 * @example {"to": ""}
	 */
	public function theFormComesBackWithoutARefusedRecipient(AcceptanceTester $I, \Codeception\Example $example)
	{
		$member = $I->grabFromDatabase('e107_user', 'user_id', array('user_name' => 'p7pmto'));

		$this->sendNewMessage($I, sprintf($example['to'], $member));

		$page = $I->grabPageSource();
		$I->assertStringContainsString('Please enter a recipient', $page);
		$I->assertStringContainsString("name='pm_to' value=''", $page);
		$I->assertStringContainsString("name='pm_subject' value='p7pm new'", $page);
	}

	public function theMainAdministratorStillReadsTheLog(AcceptanceTester $I)
	{
		$I->loginAsAdmin();

		$I->amOnPage(self::ADMIN.'?mode=main&action=list');
		$I->seeInSource(self::THEIRS);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $to what the To field posts: a member's id from the picker, or whatever was typed without scripts
	 * @return void
	 */
	private function sendNewMessage(AcceptanceTester $I, $to)
	{
		$this->loginAsPmAdministrator($I);
		$page = self::ADMIN.'?mode=outbox&action=create';

		$I->sendPostRequest($page, array(
			'pm_to'           => $to,
			'pm_subject'      => 'p7pm new',
			'pm_text'         => 'Hello.',
			'etrigger_submit' => 'create',
			'e-token'         => $I->grabFreshAdminToken($page),
		));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $mode
	 * @param int $id pm_id
	 * @return void
	 */
	private function markRead(AcceptanceTester $I, $mode, $id)
	{
		$I->sendPostRequest(self::ADMIN.'?mode='.$mode.'&action=list', \Test\AdminListPost::batch('bool__pm_read__1', $id, 'e-multiselect') + array(
			'e-token' => $I->grabFreshAdminToken(self::ADMIN.'?mode=inbox&action=list'),
		));
	}

	/**
	 * @param AcceptanceTester $I
	 * @return int user_id
	 */
	private function loginAsPmAdministrator(AcceptanceTester $I)
	{
		$plugin = (int) $I->grabFromDatabase('e107_plugin', 'plugin_id', array('plugin_path' => 'pm'));

		return $I->loginAsDelegatedAdmin('p7pmadmin', 'P'.$plugin.'.');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $from
	 * @param int|string $to a member's id, or the names the sender's own copy of a message to several holds
	 * @param string $text
	 * @return int pm_id
	 */
	private function haveMessage(AcceptanceTester $I, $from, $to, $text)
	{
		return $I->haveInDatabase('e107_private_msg', array(
			'pm_from'        => $from,
			'pm_to'          => $to,
			'pm_sent'        => time(),
			'pm_read'        => 0,
			'pm_subject'     => $text,
			'pm_text'        => $text,
			'pm_sent_del'    => 0,
			'pm_read_del'    => 0,
			'pm_attachments' => '',
			'pm_option'      => '',
			'pm_size'        => strlen($text),
		));
	}
}
