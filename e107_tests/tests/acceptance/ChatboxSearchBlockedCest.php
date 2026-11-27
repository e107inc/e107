<?php

/**
 * The chatbox search lists no message a moderator blocked, to anyone, as the chatbox itself shows none.
 */
class ChatboxSearchBlockedCest
{
	const PLUGIN = 'chatbox_menu';

	/** @var string */
	private $marker;

	public function _before(AcceptanceTester $I)
	{
		$this->marker = strtolower(uniqid('chatboxsearch', false));
		$I->havePluginInstalled(self::PLUGIN);
		$I->haveTheSearchSettingsOpened();
		$I->resetAllCookies();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->dropPluginInstall(self::PLUGIN);
	}

	public function aBlockedMessageGivesAGuestsSearchNothing(AcceptanceTester $I)
	{
		$this->haveMessage($I, 'shown', 0);
		$this->haveMessage($I, 'blocked', 1);

		$this->search($I);

		$I->see($this->field('shown'));
		$I->dontSeeInSource($this->field('blocked'));
	}

	public function aBlockedMessageGivesItsModeratorsSearchNothingEither(AcceptanceTester $I)
	{
		$this->haveMessage($I, 'shown', 0);
		$this->haveMessage($I, 'blocked', 1);

		$I->loginAsAdmin();
		$this->search($I);

		$I->see($this->field('shown'));
		$I->dontSeeInSource($this->field('blocked'));
	}

	private function search(AcceptanceTester $I)
	{
		$I->amOnPage('/search.php?q='.$this->marker.'keyword&t='.self::PLUGIN.'&r=0');
		$I->seeResponseCodeIs(200);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name
	 * @param int $blocked cb_blocked
	 * @return int cb_id
	 */
	private function haveMessage(AcceptanceTester $I, $name, $blocked)
	{
		return $I->haveInDatabase('e107_chatbox', array(
			'cb_nick'      => '1.e107',
			'cb_message'   => 'Before '.$this->marker.'keyword after '.$this->field($name).'.',
			'cb_datestamp' => time() - 60,
			'cb_blocked'   => $blocked,
			'cb_ip'        => '127.0.0.1',
		));
	}

	/**
	 * @param string $name
	 * @return string
	 */
	private function field($name)
	{
		return $this->marker.$name;
	}
}
