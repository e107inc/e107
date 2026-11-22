<?php

/**
 * A category's download list sorts and pages by the stored settings only as far as they name a listed order, a direction and a number.
 */
class DownloadListOrderCest
{
	/** @var int */
	private $category;

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('download');

		$this->category = $I->haveInDatabase('e107_download_category', array(
			'download_category_name' => 'Listq8o category', 'download_category_description' => 'fixture',
			'download_category_icon' => '', 'download_category_parent' => 0, 'download_category_class' => 0,
			'download_category_order' => 1, 'download_category_sef' => 'listq8o-category-'.uniqid(),
		));
		$this->haveDownload($I, 'Listq8o Alpha', time() - 7200);
		$this->haveDownload($I, 'Listq8o Beta', time() - 3600);

		$I->haveSitePrefUntilAfter('download_order', 'download_datestamp');
		$I->haveSitePrefUntilAfter('download_sort', 'desc');
		$I->haveSitePrefUntilAfter('download_view', '10');
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function aListedOrderAndDirectionStillSortTheList(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('download_order', 'download_name');
		$I->haveSitePrefUntilAfter('download_sort', 'ASC');
		$I->haveSitePrefUntilAfter('download_view', '1');

		$I->amOnPage('/e107_plugins/download/download.php?list.'.$this->category);

		$I->see('Listq8o Alpha');
		$I->dontSee('Listq8o Beta');
	}

	public function anOrderOutsideTheListSortsByDate(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('download_order', 'download_listq8o');

		$I->amOnPage('/e107_plugins/download/download.php?action=list&id='.$this->category);

		$I->see('Listq8o Alpha');
		$I->see('Listq8o Beta');
	}

	public function aDirectionOtherThanAscendingSortsNewestFirst(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('download_sort', 'desc, download_listq8o');
		$I->haveSitePrefUntilAfter('download_view', '1');

		$I->amOnPage('/e107_plugins/download/download.php?list.'.$this->category);

		$I->see('Listq8o Beta');
		$I->dontSee('Listq8o Alpha');
	}

	public function aPageSizeIsReadAsANumber(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('download_view', '1 listq8o');

		$I->amOnPage('/e107_plugins/download/download.php?action=list&id='.$this->category);

		$I->see('Listq8o Beta');
		$I->dontSee('Listq8o Alpha');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name
	 * @param int $datestamp
	 */
	private function haveDownload(AcceptanceTester $I, $name, $datestamp)
	{
		$I->haveInDatabase('e107_download', array(
			'download_name' => $name, 'download_url' => 'fixture.txt',
			'download_sef' => 'listq8o-'.uniqid(), 'download_author' => 'fixture',
			'download_author_email' => '', 'download_author_website' => '',
			'download_description' => 'fixture', 'download_keywords' => '', 'download_filesize' => 12,
			'download_requested' => 0, 'download_category' => $this->category, 'download_active' => 1,
			'download_datestamp' => $datestamp, 'download_thumb' => '', 'download_image' => '',
			'download_comment' => 0, 'download_class' => 0, 'download_mirror' => '', 'download_mirror_type' => 0,
			'download_visible' => 0,
		));
	}
}
