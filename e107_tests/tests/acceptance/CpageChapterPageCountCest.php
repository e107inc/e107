<?php

/**
 * Admin > Pages > Chapters lists how many pages each chapter holds, and offers no box for that count on the chapter form.
 */
class CpageChapterPageCountCest
{
	const COUNT_BOX = 'input[name=chapter_page_count]';

	/** @var int */
	private $chapterId;

	public function _before(AcceptanceTester $I)
	{
		$this->chapterId = $I->haveInDatabase('e107_page_chapters', \Test\Rows::chapter(array(
			'chapter_name' => 'Sweep chapter 5542',
			'chapter_sef'  => 'sweep-chapter-5542',
		)));

		$I->haveInDatabase('e107_page', \Test\Rows::page(array(
			'page_title'   => 'Sweep page 5542',
			'page_sef'     => 'sweep-page-5542',
			'page_chapter' => $this->chapterId,
		)));

		$I->loginAsAdmin();
	}

	public function theChapterFormsOfferNoPageCountBox(AcceptanceTester $I)
	{
		$I->wantTo('edit and create a chapter without a page-count box I cannot save');

		$pages = array(
			'/e107_admin/cpage.php?mode=cat&action=edit&id='.$this->chapterId,
			'/e107_admin/cpage.php?mode=cat&action=create',
		);

		foreach($pages as $page)
		{
			$I->amOnPage($page);
			$I->seeElement('input[name=chapter_sef]');
			$I->dontSeeElement(self::COUNT_BOX);
		}
	}

	public function theChapterListStillCountsThePages(AcceptanceTester $I)
	{
		$I->wantTo('see how many pages a chapter holds on the chapter list');

		$I->amOnPage('/e107_admin/cpage.php?mode=cat&action=list');
		$I->see('1', '#row-'.$this->chapterId.' td.page-count');
	}
}
