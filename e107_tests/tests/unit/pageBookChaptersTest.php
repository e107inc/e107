<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The chapter listing page.php renders for a book, as a visitor sees it.
 */
class pageBookChaptersTest extends \Test\Unit
{
	use \Test\PageChapters;

	const PREFIX = 'chapters_probe_';

	protected function _after()
	{
		$this->dropChapters();
	}

	public function testABookWithAnEmptyChapterTemplateListsItsChaptersToAVisitor()
	{
		$book = $this->haveChapter(self::PREFIX.'book', array('chapter_parent' => 0, 'chapter_template' => ''));
		$this->haveChapter(self::PREFIX.'first', array('chapter_parent' => $book, 'chapter_order' => 1));
		$this->haveChapter(self::PREFIX.'second', array('chapter_parent' => $book, 'chapter_order' => 2));

		$page = $this->renderInBootedCli('page.php', '$_GET = array("bk" => "'.$book.'"); ', self::BUFFERED, self::VISITOR + array('e_QUERY' => 'bk='.$book));

		$this->assertStringNotContainsString('Chapter template not found', $page);
		$this->assertSame(array(self::PREFIX.'first', self::PREFIX.'second'), $this->listedChapters($page), 'The book does not list its chapters to a visitor.');
	}

	/**
	 * @param string $page
	 * @return string[] the chapter names in the book's chapter list, in order
	 */
	private function listedChapters($page)
	{
		$names = array();

		foreach(self::pageXPath($page)->query("//ul[contains(concat(' ', normalize-space(@class), ' '), ' page-chapters-list ')]//h4/a") as $link)
		{
			$names[] = trim($link->textContent);
		}

		return $names;
	}
}
