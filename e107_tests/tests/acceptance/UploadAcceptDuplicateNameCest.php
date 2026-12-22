<?php

/**
 * Accepting a public upload whose name a download already has shows the database's error as text.
 */
class UploadAcceptDuplicateNameCest
{
	public function theErrorNamesTheDownloadAsText(AcceptanceTester $I)
	{
		$I->havePluginInstalled('download');
		$name = 'Dl '.uniqid().' <i title="mark">x</i>';
		$category = $I->haveInDatabase('e107_download_category', \Test\Rows::downloadCategory(array('download_category_name' => 'Uploads', 'download_category_sef' => 'uploads-'.uniqid())));
		$I->haveInDatabase('e107_download', \Test\Rows::download(array('download_name' => str_replace('"', '&quot;', $name), 'download_sef' => 'upload-'.uniqid(), 'download_category' => $category)));
		$file = uniqid('upload').'.txt';
		$I->writeAppFile('e107_system/'.\Helper\Acceptance::INSTALL_SITE_PATH.'/temp/'.$file, 'fixture');
		$upload = $I->haveInDatabase('e107_upload', array('upload_name' => htmlspecialchars($name), 'upload_file' => $file, 'upload_description' => 'fixture', 'upload_category' => $category, 'upload_owner' => 'download', 'upload_datestamp' => time()));

		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/upload.php?mode=main&action=edit&id='.$upload);
		$I->submitForm('form[id$=-form]', array('upload_name' => $name, 'upload_active' => 1, 'upload_category' => 'download__'.$category), 'etrigger_submit');

		$I->see('Duplicate entry', '.s-message-item');
		$I->see('<i title=', '.s-message-item');
		$I->dontSeeElement('.s-message-item i[title]');
	}
}
