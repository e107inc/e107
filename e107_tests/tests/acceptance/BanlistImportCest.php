<?php

/**
 * The ban-list import, from the form on Tools > Ban List > Import/Export to the file it reads.
 */
class BanlistImportCest
{
	const TRANSFER = '/e107_admin/banlist.php?mode=main&action=transfer';
	const UPLOAD = 'banlist/bans.csv';
	const UPLOADED_ADDRESS = '0000:0000:0000:0000:0000:ffff:c612:4646';

	public function _before(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$I->haveInstallerFileTypes(array('csv'));
	}

	public function _after(AcceptanceTester $I)
	{
		$I->getDbModule()->_getDbh()->prepare('DELETE FROM e107_banlist WHERE banlist_ip = ?')->execute(array(self::UPLOADED_ADDRESS));
	}

	public function theImportFormImportsItsFile(AcceptanceTester $I)
	{
		$I->amOnPage(self::TRANSFER);
		$I->attachFile('#ban_import_form input[type="file"]', self::UPLOAD);
		$I->submitForm('#ban_import_form', array(), 'ban_import');

		$I->see('1 lines imported from file '.basename(self::UPLOAD));
		$I->seeInDatabase('e107_banlist', array('banlist_ip' => self::UPLOADED_ADDRESS));
	}
}
