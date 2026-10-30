<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * An admin page's body id names the page and its mode and action, and stays an id whatever mode and action it is given.
 */
class AdminBodyIdCest
{
	public function _before(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
	}

	public function aPageModeAndActionNameTheBody(AcceptanceTester $I)
	{
		$I->amOnPage('/e107_admin/users.php?mode=main&action=list');
		$I->seeElement('body#admin-users-main-list');
	}

	public function markupInTheModeStaysOutOfThePage(AcceptanceTester $I)
	{
		$I->amOnPage('/e107_admin/admin.php?mode='.rawurlencode('main"><adminbodyprobe>x').'&action=list');

		$I->dontSeeElement('adminbodyprobe');
		$I->seeElement('body[id^="admin-admin-main"]');
	}
}
