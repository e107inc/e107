<?php

/**
 * A blank class rule in a column whose blank e107 itself wrote or reads as public stays public to a guest.
 */
class BlankPublicClassRuleCest
{
	/** The class every closed fixture is closed to; a guest does not hold it. */
	const CLASS_STAFF = 202;

	public function _before(AcceptanceTester $I)
	{
		$I->haveUserClass(self::CLASS_STAFF, 'fixture_staff');
		$I->resetAllCookies();
	}

	/**
	 * e107 1.0.3 and 1.0.4 saved a download's Visibility of Everyone as an empty download_visible.
	 */
	public function aDownloadSavedVisibleToEveryoneByE107OneIsListedAndViewable(AcceptanceTester $I)
	{
		$I->havePluginInstalled('download');
		$I->resetAllCookies();

		$category = $I->haveInDatabase('e107_download_category', array(
			'download_category_name' => 'Fixture Blank Category',
			'download_category_description' => 'fixture',
			'download_category_icon' => '',
			'download_category_parent' => 0,
			'download_category_class' => 0,
			'download_category_order' => 1,
			'download_category_sef' => 'fixture-blank-category',
		));
		$blank = $this->haveDownload($I, 'BLANKVISIBLEDL', $category, '');
		$closed = $this->haveDownload($I, 'CLOSEDVISIBLEDL', $category, (string) self::CLASS_STAFF);

		$I->amOnPage('/e107_plugins/download/download.php?list.'.$category);
		$I->see('BLANKVISIBLEDL');
		$I->dontSee('CLOSEDVISIBLEDL');

		$I->amOnPage('/e107_plugins/download/download.php?view.'.$blank);
		$I->seeInSource('Body of BLANKVISIBLEDL');

		$I->amOnPage('/e107_plugins/download/download.php?view.'.$closed);
		$I->dontSeeInSource('Body of CLOSEDVISIBLEDL');
	}

	/**
	 * The menu renderer reads a blank menu_class as no restriction, so a chapter's panel lists that page's menu.
	 */
	public function aPageMenuWithABlankClassIsListedInItsChaptersPanel(AcceptanceTester $I)
	{
		$book = $this->haveChapter($I, 0, 'fixture-blank-book', 'default');
		$chapter = $this->haveChapter($I, $book, 'fixture-blank-chapter', 'panel');

		$I->haveInDatabase('e107_page', \Test\Rows::page(array(
			'page_title' => 'BLANKMENUPAGE',
			'page_sef' => 'blankmenupage',
			'page_chapter' => $chapter,
			'page_order' => 1,
			'menu_name' => 'blankmenupage',
			'menu_title' => 'BLANKMENUPAGE',
			'menu_text' => 'Body of BLANKMENUPAGE',
			'menu_class' => '',
		)));
		$I->haveInDatabase('e107_page', \Test\Rows::page(array(
			'page_title' => 'CLOSEDMENUPAGE',
			'page_sef' => 'closedmenupage',
			'page_chapter' => $chapter,
			'page_order' => 2,
			'menu_name' => 'closedmenupage',
			'menu_title' => 'CLOSEDMENUPAGE',
			'menu_text' => 'Body of CLOSEDMENUPAGE',
			'menu_class' => (string) self::CLASS_STAFF,
		)));

		$I->amOnPage('/page.php?ch='.$chapter);
		$I->seeInSource('Body of BLANKMENUPAGE');
		$I->dontSeeInSource('Body of CLOSEDMENUPAGE');
	}

	/**
	 * A media row keeps media_userclass's default of an empty string, and request.php sends that file to everyone.
	 */
	public function aMediaFileWithABlankClassIsSentToEveryone(AcceptanceTester $I)
	{
		$files = array('BLANKMEDIAFILE' => '', 'CLOSEDMEDIAFILE' => (string) self::CLASS_STAFF);
		$ids = array();

		try
		{
			foreach($files as $marker => $userclass)
			{
				$I->writeAppFile('e107_plugins/page/'.strtolower($marker).'.txt', $marker);
				$ids[$marker] = $I->haveInDatabase('e107_core_media', array(
					'media_name' => $marker,
					'media_category' => '_common_file',
					'media_url' => '{e_PLUGIN}page/'.strtolower($marker).'.txt',
					'media_type' => 'text/plain',
					'media_usedby' => '',
					'media_tags' => '',
					'media_userclass' => $userclass,
				));
			}

			$I->amOnPage('/request.php?file='.$ids['BLANKMEDIAFILE']);
			$I->seeInSource('BLANKMEDIAFILE');

			$I->amOnPage('/request.php?file='.$ids['CLOSEDMEDIAFILE']);
			$I->dontSeeInSource('CLOSEDMEDIAFILE');
		}
		finally
		{
			foreach(array_keys($files) as $marker)
			{
				$I->deleteAppFile('e107_plugins/page/'.strtolower($marker).'.txt');
			}
		}
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name the download's name, also the marker its description carries
	 * @param int $category
	 * @param string $visible download_visible
	 * @return int download id
	 */
	private function haveDownload(AcceptanceTester $I, $name, $category, $visible)
	{
		return $I->haveInDatabase('e107_download', array(
			'download_name' => $name,
			'download_url' => 'fixture.txt',
			'download_sef' => strtolower($name),
			'download_author' => 'fixture',
			'download_author_email' => 'fixture@example.com',
			'download_author_website' => '',
			'download_description' => 'Body of '.$name,
			'download_keywords' => '',
			'download_filesize' => 12,
			'download_requested' => 0,
			'download_category' => $category,
			'download_active' => 1,
			'download_datestamp' => time() - 3600,
			'download_thumb' => '',
			'download_image' => '',
			'download_comment' => 0,
			'download_class' => 253,
			'download_mirror' => '',
			'download_mirror_type' => 0,
			'download_visible' => $visible,
		));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $parent 0 for a book
	 * @param string $sef
	 * @param string $template chapter_template
	 * @return int chapter id
	 */
	private function haveChapter(AcceptanceTester $I, $parent, $sef, $template)
	{
		return $I->haveInDatabase('e107_page_chapters', array(
			'chapter_parent' => $parent,
			'chapter_name' => $sef,
			'chapter_sef' => $sef,
			'chapter_meta_description' => '',
			'chapter_meta_keywords' => '',
			'chapter_manager' => 254,
			'chapter_icon' => '',
			'chapter_image' => '',
			'chapter_order' => 0,
			'chapter_visibility' => 0,
			'chapter_template' => $template,
		));
	}
}
