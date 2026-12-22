<?php

/**
 * The online menu's captions come back into their fields as they were typed.
 *
 * @see e107_plugins/online/config.php
 */
class AdminCaptionWithAnApostropheCest
{
	const PAGE = '/e107_plugins/online/config.php';

	public function anOnlineCaptionFillsItsFieldAgain(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$I->amOnPage(self::PAGE);
		$before = $I->grabValueFrom('input[name=online_caption]');

		$I->fillField('input[name=online_caption]', "Who's online");
		$I->click('[name=update_menu]');
		$I->amOnPage(self::PAGE);
		$I->seeInField('input[name=online_caption]', "Who's online");

		$I->fillField('input[name=online_caption]', $before);
		$I->click('[name=update_menu]');
	}
}
