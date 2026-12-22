<?php

class EmailFormFieldsCest
{
	public function _before(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('email_item_class', '0');
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function theNameAGuestTypedStaysInItsField(AcceptanceTester $I)
	{
		$this->seeKept($I, 'author_name', "O'Brien' data-added='1", 'O&#039;Brien&#039; data-added=&#039;1');
	}

	public function theAddressTypedStaysInItsField(AcceptanceTester $I)
	{
		$this->seeKept($I, 'email_send', "o'data-added=1/@example.com", 'o&#039;data-added=1/@example.com');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $field
	 * @param string $typed
	 * @param string $printed
	 */
	private function seeKept(AcceptanceTester $I, $field, $typed, $printed)
	{
		$I->amOnPage('/email.php?referer');
		$token = $I->grabAttributeFrom("input[name='e-token']", 'value');
		$I->sendAjaxPostRequest('/email.php?referer', array('e-token' => $token, $field => $typed));

		$I->seeInSource("name='".$field."'");
		$I->seeInSource("value='".$printed."'");
	}
}
