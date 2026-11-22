<?php

/**
 * The download maintenance page lists an inactive download's address and mirror addresses as text.
 */
class DownloadAdminMaintenanceCest
{
	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('download');
		$I->loginAsAdmin();
	}

	public function anInactiveDownloadsStoredAddressKeepsItsAttributeValueQuoted(AcceptanceTester $I)
	{
		$this->haveInactiveDownload($I, 'https://example.test/<b title=&quot;x autofocus onfocus=maintq9() y&quot;>u</b>', '');

		$this->listInactiveDownloads($I);

		$I->seeElement('b[title="x autofocus onfocus=maintq9() y"]');
		$I->dontSeeElement('[onfocus^="maintq9"]');
	}

	public function anInactiveDownloadsMirrorAddressIsListedAsText(AcceptanceTester $I)
	{
		$mirror = $I->haveInDatabase('e107_download_mirror', array(
			'mirror_name' => 'Maintq9 mirror', 'mirror_url' => 'https://example.test/', 'mirror_image' => '',
			'mirror_location' => 'fixture', 'mirror_description' => 'fixture', 'mirror_count' => 0,
		));
		$this->haveInactiveDownload($I, '', $mirror.',https://example.test/maintq9?<i data-maintq9="1">,0,1'.chr(1));

		$this->listInactiveDownloads($I);

		$I->see('https://example.test/maintq9?<i data-maintq9="1">');
		$I->dontSeeElement('i[data-maintq9]');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $url download_url as stored
	 * @param string $mirrors download_mirror as stored
	 */
	private function haveInactiveDownload(AcceptanceTester $I, $url, $mirrors)
	{
		$category = $I->haveInDatabase('e107_download_category', array(
			'download_category_name' => 'Maintq9 category', 'download_category_description' => 'fixture',
			'download_category_icon' => '', 'download_category_parent' => 0, 'download_category_class' => 0,
			'download_category_order' => 1, 'download_category_sef' => 'maintq9-category-'.uniqid(),
		));
		$I->haveInDatabase('e107_download', array(
			'download_name' => 'Maintq9 '.uniqid(), 'download_url' => $url,
			'download_sef' => 'maintq9-'.uniqid(), 'download_author' => 'fixture',
			'download_author_email' => 'fixture@example.com', 'download_author_website' => '',
			'download_description' => 'fixture', 'download_keywords' => '', 'download_filesize' => 12,
			'download_requested' => 0, 'download_category' => $category, 'download_active' => 0,
			'download_datestamp' => time() - 3600, 'download_thumb' => '', 'download_image' => '',
			'download_comment' => 0, 'download_class' => 0, 'download_mirror' => $mirrors, 'download_mirror_type' => 0,
			'download_visible' => 0,
		));
	}

	/**
	 * @param AcceptanceTester $I
	 */
	private function listInactiveDownloads(AcceptanceTester $I)
	{
		$I->amOnPage('/e107_plugins/download/admin_download.php?mode=main&action=maint');
		$I->submitForm('#core-db-main-form', array('dl_maint' => 'inactive'), 'trigger_db_execute');
		$I->see('Maintq9');
	}
}
