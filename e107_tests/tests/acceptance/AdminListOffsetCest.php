<?php

/**
 * An administration list takes its offset as a number, whatever its address holds.
 *
 * @see e_form::renderListForm()
 * @see e107::set_request()
 */
class AdminListOffsetCest
{
	const MARKUP = '<b>OFFSET</b>';

	public function _before(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
	}

	public function theOffsetInTheAddressIsNotPrinted(AcceptanceTester $I)
	{
		$markup = rawurlencode(rawurlencode(self::MARKUP));

		$I->amOnPage('/e107_admin/users.php?mode=main&action=list&from=0%7%257dD'.$markup.'%7%257DBX');

		$I->seeResponseCodeIs(200);
		$I->seeElement('#e107-user-list-table, #core-user-list-table, table.adminlist');
		$I->dontSeeInSource(self::MARKUP);
	}
}
