<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The list of books and chapters in e107_admin/cpage.php, whose query also counts the pages in each.
 */
class cpageChapterListTest extends \Test\Unit
{
	const NAME = 'Quokka Chapter';

	/** @var int */
	private $chapterId;

	/** @var int a page in that chapter */
	private $pageId;

	protected function _before()
	{
		$this->chapterId = (int) e107::getDb()->createQueryBuilder()->insert('page_chapters')->insertGetId(array(
			'chapter_name'             => self::NAME,
			'chapter_sef'              => 'quokka-chapter',
			'chapter_meta_description' => '',
			'chapter_visibility'       => 250,
		));
		$this->pageId = (int) e107::getDb()->createQueryBuilder()->insert('page')->insertGetId(array(
			'page_title'   => 'Quokka Page',
			'page_chapter' => $this->chapterId,
			'page_text'    => '',
		));
	}

	protected function _after()
	{
		e107::getDb()->createQueryBuilder()->delete('page_chapters')->where('chapter_id', $this->chapterId)->execute();
		e107::getDb()->createQueryBuilder()->delete('page')->where('page_id', $this->pageId)->execute();
	}

	/**
	 * @dataProvider requestsThatFindTheChapterAlone
	 * @param string $request
	 */
	public function testTheListShowsOnlyWhatIsAskedFor($request)
	{
		self::assertSame(array('row-'.$this->chapterId => '1'), $this->pageCountsFor($request));
	}

	public function requestsThatFindTheChapterAlone()
	{
		return array(
			'one word'        => array('searchquery=quokka'),
			'two words'       => array('searchquery=quokka+chapter'),
			'a chosen filter' => array('filter_options=chapter_visibility__250'),
		);
	}

	public function testAWordNoChapterHoldsFindsNone()
	{
		self::assertSame(array(), $this->pageCountsFor('searchquery=wombat'));
	}

	/**
	 * @param string $request
	 * @return string[] the number of pages the list prints for each row it draws, by the row's id
	 */
	private function pageCountsFor($request)
	{
		$page = $this->openAdminPage('e107_admin/cpage.php', 'mode=cat&action=list&'.$request);
		$xpath = self::pageXPath($page);
		$counts = array();

		foreach($xpath->query("//table[contains(@class,'adminlist')]//tr[starts-with(@id,'row-')]") as $row)
		{
			$counts[$row->getAttribute('id')] = trim($xpath->evaluate("string(td[contains(@class,'page-count')])", $row));
		}

		return $counts;
	}
}
