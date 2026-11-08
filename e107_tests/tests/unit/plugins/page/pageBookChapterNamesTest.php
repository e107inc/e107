<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The page plugin's search, shortcodes and navigation name a book or chapter only to a visitor its visibility admits.
 */
class pageBookChapterNamesTest extends \Test\Unit
{
	/** The sample database's book, chapter and page: {@see pageHelper::addSefFields()} keeps the chapter list it read first for the whole process. */
	const BOOK = 1;

	const CHAPTER = 2;

	const PAGE = 1;

	/** @var int a userclass the runtime user is not a member of */
	private $absentClass = 42;

	/** @var array<int, int> chapter_visibility as the test found it */
	private $visibility = array();

	/** @var mixed the page request as the test found it */
	private $request;

	protected function _before()
	{
		require_once(e_PLUGIN.'page/includes/pageHelper.php');
		require_once(e_PLUGIN.'page/e_search.php');
		require_once(e_PLUGIN.'page/e_shortcode.php');
		require_once(e_PLUGIN.'page/e_sitelink.php');
		require_once(e_CORE.'shortcodes/batch/page_shortcodes.php');
		e107::coreLan('search');

		$this->assertNotContains((string) $this->absentClass, explode(',', USERCLASS_LIST), 'This test needs a userclass the runtime user is outside of.');

		foreach(array(self::BOOK, self::CHAPTER) as $id)
		{
			$this->visibility[$id] = (int) e107::getDb()->createQueryBuilder()
				->select('chapter_visibility')->from('page_chapters')
				->where('chapter_id', $id)
				->fetchOne();
		}

		$this->request = e107::getRegistry('core/page/request');
	}

	protected function _after()
	{
		foreach($this->visibility as $id => $visibility)
		{
			$this->setVisibility($id, $visibility);
		}

		e107::setRegistry('core/page/request', $this->request);
	}

	public function testTheSearchCategoriesNameNoBookTheVisitorMayNotSee()
	{
		$this->setVisibility(self::BOOK, $this->absentClass);
		$this->setVisibility(self::CHAPTER, 0);

		$this->assertSame('Chapter 1', $this->categoryTitle(new page_search()));
	}

	public function testTheSearchResultsNameNoBookTheVisitorMayNotSee()
	{
		$this->setVisibility(self::BOOK, $this->absentClass);
		$this->setVisibility(self::CHAPTER, 0);

		$this->assertSame('Chapter 1 | ', $this->preTitle(new page_search()));
	}

	public function testTheSearchNamesTheBookOfAChapterTheVisitorMaySee()
	{
		$this->setVisibility(self::BOOK, 0);
		$this->setVisibility(self::CHAPTER, 0);

		$search = new page_search();

		$this->assertSame('General - Chapter 1', $this->categoryTitle($search));
		$this->assertSame('General &raquo; Chapter 1 | ', $this->preTitle($search));
	}

	public function testThePageShortcodesNameNoBookOrChapterTheVisitorMayNotSee()
	{
		$this->setVisibility(self::BOOK, $this->absentClass);
		$this->setVisibility(self::CHAPTER, $this->absentClass);

		foreach($this->requests() as $action => $id)
		{
			$shortcodes = $this->pageShortcodes($action, $id);

			$this->assertSame('', $shortcodes->sc_page_chapter_name(), $action);
			$this->assertSame('', $shortcodes->sc_page_chapter_description(), $action);
		}
	}

	public function testThePageShortcodesNameABookOrChapterTheVisitorMaySee()
	{
		$this->setVisibility(self::BOOK, 0);
		$this->setVisibility(self::CHAPTER, 0);

		$names = array('showPage' => 'Chapter 1', 'listPages' => 'Chapter 1', 'listChapters' => 'General');

		foreach($this->requests() as $action => $id)
		{
			$this->assertSame($names[$action], $this->pageShortcodes($action, $id)->sc_page_chapter_name(), $action);
		}
	}

	public function testTheNavigationListsNoBookTheVisitorMayNotSee()
	{
		$this->setVisibility(self::BOOK, $this->absentClass);
		$this->setVisibility(self::CHAPTER, 0);

		$this->assertNotContains('General', $this->linkNames((new page_sitelink())->bookNav()));
	}

	public function testTheNavigationOfABookListsNoChapterTheVisitorMayNotSee()
	{
		$this->setVisibility(self::BOOK, 0);
		$this->setVisibility(self::CHAPTER, $this->absentClass);

		$this->assertNotContains('Chapter 1', $this->linkNames((new page_sitelink())->bookNavChapters(self::BOOK)));
	}

	public function testTheNavigationOfABookTheVisitorMayNotSeeHasNoCaption()
	{
		$this->setVisibility(self::BOOK, $this->absentClass);
		$this->setVisibility(self::CHAPTER, 0);

		$this->assertNotContains('General', $this->linkNames($this->bookNavigationWithCaption()));
	}

	public function testTheNavigationNamesTheBooksAndChaptersTheVisitorMaySee()
	{
		$this->setVisibility(self::BOOK, 0);
		$this->setVisibility(self::CHAPTER, 0);

		$navigation = new page_sitelink();

		$this->assertContains('General', $this->linkNames($navigation->bookNav()));
		$this->assertContains('Chapter 1', $this->linkNames($navigation->bookNavChapters(self::BOOK)));
		$this->assertContains('General', $this->linkNames($this->bookNavigationWithCaption()));
	}

	public function testAChapterTheVisitorMaySeeKeepsItsAddressInABookTheyMayNot()
	{
		$this->setVisibility(self::BOOK, 0);
		$this->setVisibility(self::CHAPTER, 0);
		$address = $this->chapterUrl();

		$this->setVisibility(self::BOOK, $this->absentClass);

		$this->assertNotEmpty($address);
		$this->assertSame($address, $this->chapterUrl());
	}

	/**
	 * @return array<string, int> each request the page shortcodes read a chapter for, and the id it names
	 */
	private function requests()
	{
		return array('showPage' => self::PAGE, 'listPages' => self::CHAPTER, 'listChapters' => self::BOOK);
	}

	/**
	 * @param string $action
	 * @param int $id
	 * @return page_shortcodes built for that request
	 */
	private function pageShortcodes($action, $id)
	{
		e107::setRegistry('core/page/request', array('action' => $action, 'id' => $id));

		return new page_shortcodes();
	}

	/**
	 * @return string|null what {CHAPTER_URL} prints for the sample chapter
	 */
	private function chapterUrl()
	{
		$batch = new cpage_shortcodes();
		$batch->setChapter(self::CHAPTER);

		return $batch->sc_chapter_url();
	}

	/**
	 * @return array the sample book's navigation, captioned with the book's name as {PAGE_NAVIGATION} asks
	 */
	private function bookNavigationWithCaption()
	{
		return (new page_sitelink())->pageNav(array('book' => self::BOOK, 'chapters' => true), true);
	}

	/**
	 * @param mixed $navigation what the page navigation returns
	 * @return string[] every caption and link name in it
	 */
	private function linkNames($navigation)
	{
		$names = array();

		foreach((array) $navigation as $key => $value)
		{
			if($key === 'title' || $key === 'link_name')
			{
				$names[] = $value;
			}
			elseif(is_array($value))
			{
				$names = array_merge($names, $this->linkNames($value));
			}
		}

		return $names;
	}

	/**
	 * @param page_search $search
	 * @return string|null the advanced search's label for the sample chapter
	 */
	private function categoryTitle(page_search $search)
	{
		$config = $search->config();

		foreach($config['advanced']['cat']['list'] as $category)
		{
			if((string) $category['id'] === (string) self::CHAPTER)
			{
				return $category['title'];
			}
		}

		return null;
	}

	/**
	 * @param page_search $search
	 * @return string the prefix a search result for the sample page carries
	 */
	private function preTitle(page_search $search)
	{
		$result = $search->compile(array(
			'page_id'        => self::PAGE,
			'page_title'     => 'Article 1',
			'page_sef'       => 'article-1',
			'page_text'      => 'text',
			'page_metadscr'  => '',
			'page_metakeys'  => '',
			'page_fields'    => '',
			'page_chapter'   => self::CHAPTER,
			'page_datestamp' => 0,
			'menu_image'     => '',
		));

		return $result['pre_title'];
	}

	/**
	 * @param int $id chapter_id
	 * @param int $visibility
	 * @return void
	 */
	private function setVisibility($id, $visibility)
	{
		e107::getDb()->createQueryBuilder()->update('page_chapters')
			->set('chapter_visibility', (int) $visibility)
			->where('chapter_id', (int) $id)
			->execute();
	}
}
