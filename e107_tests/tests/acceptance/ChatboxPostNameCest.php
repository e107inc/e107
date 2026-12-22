<?php

/**
 * A chatbox post is stored under its member's name whatever characters the name has, and with the message as typed.
 */
class ChatboxPostNameCest
{
	const PASSWORD = 'Password1234';

	const MESSAGE = 'Fixture message, with a comma';

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('chatbox_menu');
	}

	public function _after(AcceptanceTester $I)
	{
		$I->dropPluginInstall('chatbox_menu');
		$I->dropPluginProbe();
	}

	public function aNameEndingInABackslash(AcceptanceTester $I)
	{
		$this->seePostStoredFor($I, 'fixture name\\');
	}

	public function aNameWithAnApostrophe(AcceptanceTester $I)
	{
		$this->seePostStoredFor($I, "Fixture O'Brien");
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $displayName as a sign-in service or an import may leave it in the user table
	 */
	private function seePostStoredFor(AcceptanceTester $I, $displayName)
	{
		$member = $I->haveMember('chatboxposter', self::PASSWORD, array('user_name' => $displayName));
		$I->loginToForum('chatboxposter', self::PASSWORD);

		$I->sendAjaxPostRequest('/e107_plugins/chatbox_menu/chatbox_menu.php', array(
			'chatbox_ajax' => '1',
			'cmessage'     => self::MESSAGE,
			'e-token'      => $I->grabForumToken('/usersettings.php'),
		));

		$I->seeInDatabase('e107_chatbox', array(
			'cb_nick' => $member.'.'.$displayName, 'cb_message' => self::MESSAGE, 'cb_blocked' => 0,
		));
	}
}
