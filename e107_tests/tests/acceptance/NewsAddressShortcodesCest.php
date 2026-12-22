<?php

/**
 * The news lists by tag and by author show the name from the address as the visitor wrote it, shortcodes included.
 */
class NewsAddressShortcodesCest
{
	public function aTagIsShownAsWritten(AcceptanceTester $I)
	{
		$I->amOnPage('/news.php?tag='.rawurlencode('{LOGO}'));

		$I->see('Tag: "{LOGO}"');
	}

	public function anAuthorIsShownAsWritten(AcceptanceTester $I)
	{
		$I->amOnPage('/news.php?author='.rawurlencode('{LOGO}'));

		$I->see('Author: "{LOGO}"');
	}
}
