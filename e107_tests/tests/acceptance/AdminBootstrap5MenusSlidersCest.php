<?php

/**
 * Admin menus, sliders and dialogs carry the attributes Bootstrap 5's scripts look for, next to the ones Bootstrap 3 reads.
 */
class AdminBootstrap5MenusSlidersCest
{
	public function _before(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
	}

	public function everyMenuOfTheTopBarOpens(AcceptanceTester $I)
	{
		$I->amOnPage('/e107_admin/users.php?mode=main&action=list');

		$toggle = "//ul[contains(@class, 'nav-admin')]//a[contains(@class, 'dropdown-toggle')][@data-toggle='dropdown']";
		$I->seeElement($toggle."[@data-bs-toggle='dropdown']");
		$I->dontSeeElement($toggle."[not(@data-bs-toggle='dropdown')]");
	}

	public function theButtonOfTheTopBarOpensItOnANarrowScreen(AcceptanceTester $I)
	{
		$I->amOnPage('/e107_admin/users.php?mode=main&action=list');
		$I->seeElement("//button[@data-toggle='collapse'][@data-target='.navbar-collapse'][@data-bs-toggle='collapse'][@data-bs-target='.navbar-collapse']");
	}

	public function everyDialogCloses(AcceptanceTester $I)
	{
		$item = $I->haveInDatabase('e107_submitnews', \Test\Rows::submittedNews(array('submitnews_title' => 'k5title')));

		$dialogs = array(
			'/e107_admin/users.php?mode=main&action=list'   => 'uiModal',
			'/e107_admin/newspost.php?mode=sub&action=list' => 'submitted_'.$item,
			'/e107_admin/eurl.php?mode=main&action=config'  => 'eurl_',
		);

		foreach($dialogs as $page => $id)
		{
			$I->amOnPage($page);
			$button = "//div[starts-with(@id, '".$id."')]//*[@data-dismiss='modal']";
			$I->seeElement($button."[@data-bs-dismiss='modal']");
			$I->dontSeeElement($button."[not(@data-bs-dismiss='modal')]");
		}
	}

	public function theThemeSliderHasButtons(AcceptanceTester $I)
	{
		$I->amOnPage('/e107_admin/theme.php?mode=main&action=choose');
		$this->seeButtons($I, 'admin-ui-carousel');
	}

	public function theFilePickerHasSlidesAndButtons(AcceptanceTester $I)
	{
		$I->amOnPage('/e107_admin/image.php?mode=main&action=dialog&for=news&bbcode=img&glyph=1&tagid=k5&iframe=1');
		$this->seeButtons($I, 'media-carousel-glyph');

		$slider = "//div[@id='media-carousel-glyph'][@data-interval='false'][@data-bs-interval='false'][@data-wrap='false'][@data-bs-wrap='false']";
		$I->seeElement($slider."/div/div[@class='carousel-item item active']");
		$I->dontSeeElement($slider."/div/div[not(contains(@class, 'carousel-item'))]");
	}

	private function seeButtons(AcceptanceTester $I, $slider)
	{
		foreach(array('prev', 'next') as $to)
		{
			$I->seeElement("//a[@id='".$slider."-".$to."'][@href='#".$slider."'][@data-slide='".$to."'][@data-bs-slide='".$to."']");
		}
	}
}
