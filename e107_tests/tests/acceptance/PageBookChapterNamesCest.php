<?php

/**
 * A custom page names its book and chapter only to a visitor their visibility admits, and stays as readable as its own class makes it.
 */
class PageBookChapterNamesCest
{
	const MEMBERS = 253;

	/** @var string */
	private $marker;

	/** @var array<string, int> chapter_id of every book and chapter this test planted, by name */
	private $chapters = array();

	public function _before(AcceptanceTester $I)
	{
		$this->marker = strtolower(uniqid('bookchapter', false));
		$this->chapters = array();
		$I->resetAllCookies();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->dropThemeFixtures();
	}

	public function aReadablePageNamesOnlyTheBookAndChapterAGuestMaySeeOnBootstrap5(AcceptanceTester $I)
	{
		$this->seeOnlyTheNamesAGuestMaySee($I, 'bootstrap5');
	}

	public function aReadablePageNamesOnlyTheBookAndChapterAGuestMaySeeOnALegacyTheme(AcceptanceTester $I)
	{
		$this->seeOnlyTheNamesAGuestMaySee($I, 'voux');
	}

	public function aRefusedPageNamesNeitherItsBookNorItsChapterOnBootstrap5(AcceptanceTester $I)
	{
		$this->seeARefusalNameNothing($I, 'bootstrap5');
	}

	public function aRefusedPageNamesNeitherItsBookNorItsChapterOnALegacyTheme(AcceptanceTester $I)
	{
		$this->seeARefusalNameNothing($I, 'voux');
	}

	public function aChapterAGuestMaySeeDoesNotNameItsMembersBookOnBootstrap5(AcceptanceTester $I)
	{
		$this->seeAChapterWithoutItsBook($I, 'bootstrap5');
	}

	public function aChapterAGuestMaySeeDoesNotNameItsMembersBookOnALegacyTheme(AcceptanceTester $I)
	{
		$this->seeAChapterWithoutItsBook($I, 'voux');
	}

	public function aMemberSeesTheMembersBookAndChapterOfAPage(AcceptanceTester $I)
	{
		$I->haveSiteTheme('bootstrap5');
		$page = $this->havePageIn($I, 'memberpage', $this->haveChapter($I, 'memberchapter', self::MEMBERS, $this->haveChapter($I, 'memberbook', self::MEMBERS)), self::MEMBERS);
		$I->haveMember($this->marker, $this->marker);
		$I->loginAsMember($this->marker, $this->marker);

		$I->amOnPage('/page.php?id='.$page);

		$I->see($this->field('memberpage', 'text'));
		$I->seeInSource($this->field('memberbook', 'name'));
		$I->seeInSource($this->field('memberchapter', 'name'));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $theme
	 * @return void
	 */
	private function seeOnlyTheNamesAGuestMaySee(AcceptanceTester $I, $theme)
	{
		$I->haveSiteTheme($theme);
		$open = $this->havePageIn($I, 'openpage', $this->haveChapter($I, 'openchapter', 0, $this->haveChapter($I, 'openbook', 0)));
		$inHiddenChapter = $this->havePageIn($I, 'pageone', $this->haveChapter($I, 'hiddenchapter', self::MEMBERS, $this->haveChapter($I, 'sharedbook', 0)));
		$inHiddenBook = $this->havePageIn($I, 'pagetwo', $this->haveChapter($I, 'listedchapter', 0, $this->haveChapter($I, 'hiddenbook', self::MEMBERS)));

		$I->amOnPage('/page.php?id='.$open);
		$I->see($this->field('openpage', 'text'));
		$I->seeInSource($this->field('openbook', 'name'));
		$I->seeInSource($this->field('openchapter', 'name'));

		$I->amOnPage('/page.php?id='.$inHiddenChapter);
		$I->see($this->field('pageone', 'text'));
		$I->seeInSource($this->field('sharedbook', 'name'));
		$this->dontSeeTheNameSlugOrLinkOf($I, 'hiddenchapter');

		$I->amOnPage('/page.php?id='.$inHiddenBook);
		$I->see($this->field('pagetwo', 'text'));
		$this->dontSeeTheNameSlugOrLinkOf($I, 'hiddenbook');
		$this->dontSeeTheNameSlugOrLinkOf($I, 'listedchapter');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $theme
	 * @return void
	 */
	private function seeARefusalNameNothing(AcceptanceTester $I, $theme)
	{
		$I->haveSiteTheme($theme);
		$page = $this->havePageIn($I, 'lockedpage', $this->haveChapter($I, 'lockedchapter', self::MEMBERS, $this->haveChapter($I, 'lockedbook', self::MEMBERS)), self::MEMBERS);

		$I->amOnPage('/page.php?id='.$page);

		$I->see($this->field('lockedpage', 'title'));
		$I->dontSee($this->field('lockedpage', 'text'));
		$this->dontSeeTheNameSlugOrLinkOf($I, 'lockedbook');
		$this->dontSeeTheNameSlugOrLinkOf($I, 'lockedchapter');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $theme
	 * @return void
	 */
	private function seeAChapterWithoutItsBook(AcceptanceTester $I, $theme)
	{
		$I->haveSiteTheme($theme);
		$openChapter = $this->haveChapter($I, 'indexchapter', 0, $this->haveChapter($I, 'indexbook', 0));
		$this->havePageIn($I, 'indexpage', $openChapter);
		$listed = $this->haveChapter($I, 'shownchapter', 0, $this->haveChapter($I, 'privatebook', self::MEMBERS));
		$this->havePageIn($I, 'shownpage', $listed);

		$I->amOnPage('/page.php?ch='.$openChapter);
		$I->see($this->field('indexpage', 'title'));
		$I->seeInSource($this->field('indexbook', 'name'));

		$I->amOnPage('/page.php?ch='.$listed);
		$I->see($this->field('shownpage', 'title'));
		$this->dontSeeTheNameSlugOrLinkOf($I, 'privatebook');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name
	 * @return void
	 */
	private function dontSeeTheNameSlugOrLinkOf(AcceptanceTester $I, $name)
	{
		$I->dontSeeInSource($this->field($name, 'name'));
		$I->dontSeeInSource($this->field($name, 'sef'));
		$I->dontSeeElement('a[href$="?bk='.$this->chapters[$name].'"]');
		$I->dontSeeElement('a[href$="?ch='.$this->chapters[$name].'"]');
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name
	 * @param int $visibility chapter_visibility
	 * @param int $book chapter_id of the book, or 0 to plant a book
	 * @return int chapter_id
	 */
	private function haveChapter(AcceptanceTester $I, $name, $visibility, $book = 0)
	{
		return $this->chapters[$name] = $I->haveInDatabase('e107_page_chapters', \Test\Rows::chapter(array(
			'chapter_parent'     => $book,
			'chapter_name'       => $this->field($name, 'name'),
			'chapter_sef'        => $this->field($name, 'sef'),
			'chapter_visibility' => $visibility,
		)));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name
	 * @param int $chapter
	 * @param int $class page_class
	 * @return int page_id
	 */
	private function havePageIn(AcceptanceTester $I, $name, $chapter, $class = 0)
	{
		return $I->haveInDatabase('e107_page', \Test\Rows::page(array(
			'page_title'     => $this->field($name, 'title'),
			'page_sef'       => $this->field($name, 'pagesef'),
			'page_chapter'   => $chapter,
			'page_class'     => (string) $class,
			'page_text'      => $this->field($name, 'text'),
			'page_author'    => 1,
			'page_datestamp' => time() - 60,
			'page_template'  => 'default',
		)));
	}

	/**
	 * @param string $name
	 * @param string $field
	 * @return string the value this test plants in $field of row $name
	 */
	private function field($name, $field)
	{
		return $this->marker.$name.$field;
	}
}
