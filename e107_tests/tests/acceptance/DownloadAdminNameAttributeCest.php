<?php

/**
 * The download admin's edit form keeps a stored name inside its value attribute.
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

		$this->openTheEditPage($I, str_replace('"', '&quot;', $typed));

		$I->dontSeeElement('#download-name[data-dl]');
		$I->seeInField('#download-name', html_entity_decode($typed, ENT_QUOTES, 'UTF-8'));
	}

	public function aNameHoldingAPercentEscapedQuoteStaysInItsField(AcceptanceTester $I)
	{
		$typed = 'Dl '.uniqid().' x%22 autofocus onfocus=%22window.__dl=2%22 data-dl=%221';

		$this->openTheEditPage($I, $typed);

		$I->dontSeeElement('#download-name[data-dl]');
		$I->seeInField('#download-name', urldecode($typed));
	}

	/**
	 * Store a download under $stored and open its edit page as the main administrator.
	 *
	 * @param AcceptanceTester $I
	 * @param string $stored the name as toDB() stores it
	 */
	private function openTheEditPage(AcceptanceTester $I, $stored)
	{
		$category = $I->haveInDatabase('e107_download_category', \Test\Rows::downloadCategory(array(
			'download_category_name' => 'Name attribute category', 'download_category_sef' => 'name-attribute-category-'.uniqid(),
		)));
		$download = $I->haveInDatabase('e107_download', \Test\Rows::download(array(
			'download_name' => $stored, 'download_sef' => 'name-attribute-'.uniqid(), 'download_category' => $category,
		)));

		$I->amOnPage('/e107_plugins/download/admin_download.php?mode=main&action=edit&id='.$download);
	}
}
