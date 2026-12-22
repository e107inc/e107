<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A page title made from stored text stays inside the <title> element {@see renderTitle()} fills, whatever HTML its author was allowed to save.
 */
class PageTitleStoredTextCest
{
	const CAT_CREATE = '/e107_plugins/download/admin_download.php?mode=cat&action=create';

	const CREATE = '/e107_plugins/download/admin_download.php?mode=main&action=create';

	const NAME = 'Ttlq4 Tom\'s Q&A &amp; <!--</title><script>ttlq4()</script>-->';

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('download');
		$I->haveSitePrefUntilAfter('post_html', 254);
		$I->haveSitePrefUntilAfter('post_script', 255);
		$I->haveSitePrefUntilAfter('download_reportbroken', 254);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function aDownloadNameSavedByADownloadsAdministratorStaysInTheTitle(AcceptanceTester $I)
	{
		$plugin = (int) $I->grabFromDatabase('e107_plugin', 'plugin_id', array('plugin_path' => 'download'));
		$I->loginAsDelegatedAdmin('ttlq4', 'P'.$plugin);

		$I->amOnPage(self::CAT_CREATE);
		$I->fillField('download_category_name', 'Ttlq4 category');
		$I->click('#etrigger-submit');

		$I->amOnPage(self::CREATE);
		$I->submitForm('#myform', array(
			'download_name'        => self::NAME.' '.uniqid(),
			'download_category'    => $I->grabFromDatabase('e107_download_category', 'download_category_id', array('download_category_name' => 'Ttlq4 category')),
			'download_description' => 'fixture',
		), 'submit_download');

		$download = (int) $I->grabFromDatabase('e107_download', 'download_id', array('download_name like' => 'Ttlq4%'));
		$I->assertGreaterThan(0, $download, 'the downloads administrator could not save the download');

		$I->resetAllCookies();
		$I->loginAsAdmin();
		$I->amOnPage('/e107_plugins/download/download.php?action=report&id='.$download);

		$I->seeInTitle("Ttlq4 Tom's Q&A & <!--</title><script>ttlq4()</script>-->");
		$I->dontSeeElement('//script[contains(., "ttlq4")]');
	}
}
