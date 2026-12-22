<?php

/**
 * The download admin's edit form keeps a stored name, file size or author's details inside its value attribute, and saving it names the download as text.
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

	public function theAuthorsDetailsStayInTheirFields(AcceptanceTester $I)
	{
		$author = array('download_author' => "O'Neill", 'download_author_email' => "o'neill@example.com", 'download_author_website' => "https://example.com/o'neill");

		$this->openTheEditPage($I, $author);

		foreach ($author as $field => $value)
		{
			$I->seeInField('input[name='.$field.']', $value);
		}
	}

	public function anAuthorStoredEncodedReadsAsTyped(AcceptanceTester $I)
	{
		$this->openTheEditPage($I, array('download_author' => 'Tom &amp; Jo O&#039;Neill'));

		$I->seeInField('input[name=download_author]', "Tom & Jo O'Neill");
	}

	public function savingADownloadNamesItAsTextInTheMessage(AcceptanceTester $I)
	{
		$name = 'Dl '.uniqid().' a & b <i data-dl="1">';
		$this->openTheEditPage($I, array());

		$I->submitForm('#myform', array('download_name' => $name), 'submit_download');

		$I->see($name, '.s-message-item a');
		$I->dontSeeElement('.s-message-item [data-dl]');
	}

	public function savingADownloadAsItStandsKeepsItsTextsTexts(AcceptanceTester $I)
	{
		$stored = array('download_name' => 'Dl '.uniqid().' &lt;i&gt;x&lt;/i&gt;', 'download_description' => 'Use &lt;i&gt;x&lt;/i&gt;', 'download_author' => 'Bea &lt;i&gt;x&lt;/i&gt;', 'download_author_email' => 'bea &lt;i&gt;x&lt;/i&gt;', 'download_author_website' => 'site &lt;i&gt;x&lt;/i&gt;');
		$this->openTheEditPage($I, $stored);

		$I->submitForm('#myform', array(), 'submit_download');

		$I->seeInDatabase('e107_download', $stored);
	}

	public function addingADownloadNamesItAsTextInTheMessage(AcceptanceTester $I)
	{
		$name = 'Dl '.uniqid().' a & b <i data-dl="1">';
		$this->openTheEditPage($I, array());
		$category = $I->grabValueFrom('select[name=download_category]');

		$I->amOnPage('/e107_plugins/download/admin_download.php?mode=main&action=create');
		$I->submitForm('#myform', array('download_name' => $name, 'download_category' => $category, 'download_url_external' => 'https://example.com/a.zip', 'download_filesize_external' => '1', 'download_filesize_unit' => 'KB'), 'submit_download');

		$I->see($name, '.s-message-item a');
		$I->dontSeeElement('.s-message-item [data-dl]');
	}

	public function aNameAnotherDownloadHasIsTextInTheError(AcceptanceTester $I)
	{
		$name = 'Dl '.uniqid().' <i title="a data-dl=1 b">x</i>';

		foreach (array(1, 2) as $download)
		{
			$this->openTheEditPage($I, array());
			$I->submitForm('#myform', array('download_name' => $name), 'submit_download');
		}

		$I->see('Duplicate entry', '.s-message-item');
		$I->see('<i title=', '.s-message-item');
		$I->dontSeeElement('.s-message-item [data-dl]');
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
