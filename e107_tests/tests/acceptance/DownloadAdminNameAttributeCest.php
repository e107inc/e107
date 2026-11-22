<?php

/**
 * The download admin's edit form keeps a stored name or file size inside its value attribute.
 */
class DownloadAdminNameAttributeCest
{
	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('download');
		$I->loginAsAdmin();
	}

	public function aNameHoldingAQuoteStaysInItsField(AcceptanceTester $I)
	{
		$typed = 'Dl '.uniqid().' a &amp; b x" autofocus onfocus="window.__dl=1" data-dl="1';

		$this->openTheEditPage($I, array('download_name' => str_replace('"', '&quot;', $typed)));

		$I->dontSeeElement('#download-name[data-dl]');
		$I->seeInField('#download-name', html_entity_decode($typed, ENT_QUOTES, 'UTF-8'));
	}

	public function aNameHoldingAPercentEscapedQuoteStaysInItsField(AcceptanceTester $I)
	{
		$typed = 'Dl '.uniqid().' x%22 autofocus onfocus=%22window.__dl=2%22 data-dl=%221';

		$this->openTheEditPage($I, array('download_name' => $typed));

		$I->dontSeeElement('#download-name[data-dl]');
		$I->seeInField('#download-name', urldecode($typed));
	}

	public function aStoredFileSizeStaysInItsField(AcceptanceTester $I)
	{
		$size = "1' data-dl='3";

		$this->openTheEditPage($I, array('download_url' => 'https://example.test/dl.zip', 'download_filesize' => $size));

		$I->dontSeeElement('input[data-dl]');
		$I->seeInField('input[name=download_filesize_external]', $size);
	}

	/**
	 * Store a download with $stored in place of the fixture's columns and open its edit page as the main administrator.
	 *
	 * @param AcceptanceTester $I
	 * @param array $stored columns as they are stored
	 */
	private function openTheEditPage(AcceptanceTester $I, array $stored)
	{
		$category = $I->haveInDatabase('e107_download_category', \Test\Rows::downloadCategory(array(
			'download_category_name' => 'Name attribute category', 'download_category_sef' => 'name-attribute-category-'.uniqid(),
		)));
		$download = $I->haveInDatabase('e107_download', \Test\Rows::download(array_merge(array(
			'download_name' => 'Dl '.uniqid(), 'download_sef' => 'name-attribute-'.uniqid(), 'download_category' => $category,
		), $stored)));

		$I->amOnPage('/e107_plugins/download/admin_download.php?mode=main&action=edit&id='.$download);
	}
}
