<?php

/**
 * What of a posted message the chatbox keeps.
 */
class ChatboxMessageTextCest
{
	const PASSWORD = 'Password1234';

	const POST_PAGE = '/e107_plugins/chatbox_menu/chatbox_menu.php';

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('chatbox_menu');
		$I->haveMember('chatboxposter', self::PASSWORD);
		$I->loginToForum('chatboxposter', self::PASSWORD);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->dropPluginInstall('chatbox_menu');
		$I->dropPluginProbe();
	}

	public function theTextInsideAClosedCodeWithoutTheCode(AcceptanceTester $I)
	{
		$this->post($I, 'say [b]hello[/b] to [1] and [i]her');

		$I->seeInDatabase('e107_chatbox', array('cb_message' => 'say hello to [1] and [i]her'));
	}

	public function nothingOfAMessageThatIsTooLong(AcceptanceTester $I)
	{
		$started = microtime(true);
		$this->post($I, str_repeat('[', 100000));
		$took = microtime(true) - $started;

		$I->assertLessThan(8, $took);
		$I->dontSeeInDatabase('e107_chatbox', array('cb_blocked' => 0));
	}

	private function post(AcceptanceTester $I, $message)
	{
		$I->sendAjaxPostRequest(self::POST_PAGE, array(
			'chatbox_ajax' => '1',
			'cmessage'     => $message,
			'e-token'      => $I->grabForumToken('/usersettings.php'),
		));
	}
}
