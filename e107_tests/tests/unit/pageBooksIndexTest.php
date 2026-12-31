<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The books index page.php prints with no query, in a List Books/Chapters Template layout that cannot list the books itself.
 */
class pageBooksIndexTest extends \Test\Unit
{
	/** a book the sample database ships */
	const BOOK = 1;

	/** a chapter of that book */
	const CHAPTER = 2;

	/**
	 * @return array[] core layouts with no listBooks part, each with the comment its listChapters part opens with
	 */
	public function layoutsWithoutABooksList()
	{
		return array(
			'Panel' => array('panel', '<!-- Chapter Template: Panel listChapters -->'),
			'Grid'  => array('grid', '<!-- Chapter Template: Grid listChapters -->'),
		);
	}

	/**
	 * @dataProvider layoutsWithoutABooksList
	 * @param string $layout
	 * @param string $chapters
	 */
	public function testTheBooksAreListedWithDefaultsBooksListAndTheLayoutsChapters($layout, $chapters)
	{
		$page = $this->booksIndex($layout);

		self::assertStringContainsString("<ul class='page-books-list'>", $page, "the books index has to use the Default layout's books list");
		self::assertStringContainsString('>'.$this->bookName().'</a></h3>', $page, 'the books index has to list the book');
		self::assertStringContainsString($chapters, $page, "the chapters inside each book have to keep the chosen layout's own list");
	}

	public function testALayoutThatIsGoneListsTheBooksAndChaptersWithDefault()
	{
		$page = $this->booksIndex('pageBooksIndexTest_gone');

		self::assertStringContainsString('>'.$this->bookName().'</a></h3>', $page, 'the books index has to list the book');
		self::assertStringContainsString("<ul class='page-chapters-list'>", $page, "the chapters have to be listed with the Default layout's chapter list");
		self::assertSame(1, substr_count($page, "The chapter template 'pageBooksIndexTest_gone' was not found."), 'an administrator has to be told once that the layout is missing');
	}

	public function testAPreferenceNeverSavedListsTheBooksAndChaptersWithDefault()
	{
		$page = $this->booksIndex(null);

		self::assertStringContainsString('>'.$this->bookName().'</a></h3>', $page, 'the books index has to list the book');
		self::assertStringContainsString("<ul class='page-chapters-list'>", $page, "the chapters have to be listed with the Default layout's chapter list");
		self::assertStringNotContainsString('Admin Only Message', $page, 'an administrator has nothing to be told about a layout nobody chose');
		self::assertStringNotContainsString('Using null as an array offset', $page);
	}

	/**
	 * @param string|null $layout the List Books/Chapters Template preference, null for one never saved
	 * @return string page.php with no query, listing the books and not the pages in no chapter, as the main administrator sees it
	 */
	private function booksIndex($layout)
	{
		$seed = "e107::getConfig()->set('listBooks', 1)->set('listPages', 0)->set('listBooksTemplate', ".var_export($layout, true)."); ";

		return $this->renderInBootedCli('page.php', $seed, self::BUFFERED, array('e_ADMIN_AREA' => false));
	}

	/**
	 * @return string the name of the book, once the sample database is checked to hold it and its chapter for everybody
	 */
	private function bookName()
	{
		$chapter = e107::getDb()->createQueryBuilder()
			->select('chapter_id')->from('page_chapters')
			->where('chapter_id', self::CHAPTER)->where('chapter_parent', self::BOOK)->where('chapter_visibility', '0')
			->fetchOne();
		self::assertNotEmpty($chapter, 'This test needs a chapter everybody may see in the book.');

		$book = e107::getDb()->createQueryBuilder()
			->select('chapter_name')->from('page_chapters')
			->where('chapter_id', self::BOOK)->where('chapter_parent', 0)->where('chapter_visibility', '0')
			->fetchOne();
		self::assertNotEmpty($book, 'This test needs a book everybody may see.');

		return $book;
	}
}
