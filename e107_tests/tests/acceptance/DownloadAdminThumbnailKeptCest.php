<?php

/**
 * The download edit form draws no thumbnail box where e107_files/downloadthumbs is missing, so a save must keep the stored thumbnail.
 */
class DownloadAdminThumbnailKeptCest
{
	const THUMB = '{e_MEDIA_IMAGE}2026-12/thumb.png';

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('download');
		$I->loginAsAdmin();
	}

	public function aSaveKeepsAThumbnailTheFormDoesNotShow(AcceptanceTester $I)
	{
		$download = $this->haveADownloadWithAThumbnail($I);

		$I->amOnPage('/e107_plugins/download/admin_download.php?mode=main&action=edit&id='.$download);
		$I->seeElement('input[name="submit_download"]');
		$I->dontSeeElement('[name="download_thumb"]');

		$renamed = 'Thumbnail kept renamed '.uniqid();
		$I->submitForm('#myform', array('download_name' => $renamed), 'submit_download');

		$I->seeInDatabase('e107_download', array('download_id' => $download, 'download_name' => $renamed, 'download_thumb' => self::THUMB));
	}

	/**
	 * @param AcceptanceTester $I
	 * @return int download_id
	 */
	private function haveADownloadWithAThumbnail(AcceptanceTester $I)
	{
		$category = $I->haveInDatabase('e107_download_category', \Test\Rows::downloadCategory(array(
			'download_category_name' => 'Thumbnail kept category', 'download_category_sef' => 'thumbnail-kept-category-'.uniqid(),
		)));

		return $I->haveInDatabase('e107_download', \Test\Rows::download(array(
			'download_name' => 'Thumbnail kept '.uniqid(), 'download_sef' => 'thumbnail-kept-'.uniqid(), 'download_category' => $category,
			'download_thumb' => self::THUMB,
		)));
	}
}
