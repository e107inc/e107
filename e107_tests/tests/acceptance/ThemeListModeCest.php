<?php

/**
 * The theme list links to a theme's details with the mode the page runs in, not with the text of its own address.
 *
 * @see e107_admin/theme.php theme_admin_form_ui::chooseOptions()
 */
class ThemeListModeCest
{
	const MARKUP = "MODE'><b>x</b>";

	public function _before(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
	}

	public function theModeInTheAddressIsNotPrinted(AcceptanceTester $I)
	{
		$I->amOnPage('/e107_admin/theme.php?mode='.rawurlencode(self::MARKUP.'&mode=main').'&action=choose');

		$I->seeResponseCodeIs(200);
		$I->dontSeeInSource("MODE'><b>");
		$I->seeInSource('theme.php?mode=main&id=');
	}
}
