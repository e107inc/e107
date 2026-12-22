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
		$this->seeKept($I, 'author_name', "O'Brien' data-added='1");
	}

	public function theAddressTypedStaysInItsField(AcceptanceTester $I)
	{
		$this->seeKept($I, 'email_send', "o'data-added=1/@example.com");
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $field
	 * @param string $typed
	 */
	private function seeKept(AcceptanceTester $I, $field, $typed)
	{
		$I->amOnPage('/email.php?referer');
		$I->fillField($field, $typed);
		$I->click('emailsubmit');

		$I->seeInField($field, $typed);
		$I->dontSeeElement('[data-added]');
	}
}
