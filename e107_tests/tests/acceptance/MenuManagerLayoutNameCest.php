<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The layout the Menu Manager shows keeps only the letters, digits, hyphens and underscores of the name it is given.
 */
class MenuManagerLayoutNameCest
{
	const CONFIGURE = '/e107_admin/menus.php?configure=';

	public function _before(AcceptanceTester $I)
	{
		$I->haveSiteTheme('bootstrap5');
		$I->loginAsAdmin();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->dropThemeFixtures();
	}

	public function aLayoutNameKeepsItsLettersAndCase(AcceptanceTester $I)
	{
		$I->amOnPage(self::CONFIGURE.'jumbotron_home');
		$I->seeElement('body#layout-jumbotron-home');

		$I->amOnPage(self::CONFIGURE.'legacyCustom');
		$I->seeElement('body#layout-legacycustom');
	}

	public function markupInTheNameStaysOutOfThePage(AcceptanceTester $I)
	{
		$I->amOnPage(self::CONFIGURE.rawurlencode('jumbotron_home"><layoutprobe>x'));

		$I->dontSeeElement('layoutprobe');
		$I->seeElement('body#layout-jumbotron-homelayoutprobex');
	}
}
