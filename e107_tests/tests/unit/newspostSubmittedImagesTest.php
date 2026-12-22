<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Making a news item from a submission moves the submission's own images into the media library, and no other file.
 */
class newspostSubmittedImagesTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\LaterColumns;
	use \Test\ScriptClassPages;

	const TITLE = 'newspostSubmittedImagesTest';

	/** An image the submission came with, in the upload folder. */
	const SUBMITTED = 'newspostSubmittedImagesTest.png';

	/** A file beside the upload folder. */
	const OUTSIDE = 'newspostSubmittedImagesTestOutside.txt';

	/** Another file in the upload folder, which the submission does not name. */
	const UNRELATED = 'newspostSubmittedImagesTestUnrelated.txt';

	/** An image picked from the media library in the form. */
	const PICKED = '{e_MEDIA_IMAGE}2026-01/newspostSubmittedImagesTestPicked.png';

	/** @var int */
	private $submission = 0;

	protected function _before()
	{
		$this->haveLaterColumns('news', array('news_meta_title' => "varchar(255) NOT NULL default ''", 'news_modified' => "int(10) unsigned NOT NULL default '0'"));

		$this->submission = (int) e107::getDb()->insert('submitnews', \Test\Rows::submittedNews(array('submitnews_title' => self::TITLE, 'submitnews_file' => self::SUBMITTED)));
		self::assertGreaterThan(0, $this->submission, 'the submission was not seeded');

		$this->plant(realpath(e_UPLOAD).'/'.self::SUBMITTED, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
		$this->plant(realpath(e_UPLOAD).'/'.self::UNRELATED, self::TITLE);
		$this->plant($this->besideUploads(), self::TITLE);
	}

	protected function _after()
	{
		$db = e107::getDb();
		$db->delete('submitnews', 'submitnews_id = '.$this->submission);
		$db->delete('news', "news_title = '".self::TITLE."'");

		foreach($db->retrieve('core_media', 'media_url', "media_url LIKE '%".self::TITLE."%'", true) as $imported)
		{
			unlink(e107::getParser()->replaceConstants($imported['media_url']));
		}
		$db->delete('core_media', "media_url LIKE '%".self::TITLE."%'");

		$this->dropLaterColumns();
	}

	public function testAFileTheSubmissionDoesNotNameStaysWhereItIs()
	{
		$page = $this->approveWith(array('../'.self::OUTSIDE, '{e_UPLOAD}'.self::UNRELATED));

		self::assertFileExists($this->besideUploads(), "a file outside the upload folder was moved:\n".$page);
		self::assertFileExists(e_UPLOAD.self::UNRELATED, "a file of somebody else's was moved:\n".$page);
	}

	public function testTheSubmissionsImageIsMovedAndAPickedOneIsKept()
	{
		$page = $this->approveWith(array(self::SUBMITTED, self::PICKED));

		$images = explode(',', (string) $this->savedImages());

		self::assertFileNotExists(e_UPLOAD.self::SUBMITTED, "the submission's image was left in the upload folder:\n".$page);
		self::assertCount(2, $images, $page);
		self::assertStringStartsWith('{e_MEDIA_IMAGE}', $images[0]);
		self::assertStringContainsString(self::TITLE, $images[0]);
		self::assertSame(self::PICKED, $images[1]);
	}

	/**
	 * @param string[] $images the images the approval form posts
	 * @return string the page
	 */
	private function approveWith(array $images)
	{
		$page = $this->openAsScriptClass(e_UC_NOBODY, 'e107_admin/newspost.php', 'mode=main&action=create&sub='.$this->submission, array(
			'etrigger_submit'  => 'create',
			'news_title'       => self::TITLE,
			'news_sef'         => strtolower(self::TITLE),
			'news_body'        => 'words',
			'news_extended'    => '',
			'news_summary'     => '',
			'news_meta_description' => '',
			'news_meta_title'  => '',
			'news_meta_robots' => '',
			'news_category'    => 1,
			'news_author'      => '1#admin',
			'news_class'       => e_UC_PUBLIC,
			'news_render_type' => array(0),
			'news_thumbnail'   => $images,
		));

		self::assertNotNull($this->savedImages(), "the item was not saved:\n".$page);

		return $page;
	}

	/**
	 * @return string|null news_thumbnail of the item this test saved
	 */
	private function savedImages()
	{
		$rows = e107::getDb()->retrieve('news', 'news_thumbnail', "news_title = '".self::TITLE."'", true);

		return $rows ? $rows[0]['news_thumbnail'] : null;
	}

	/**
	 * @return string the path of the file beside the upload folder
	 */
	private function besideUploads()
	{
		return dirname(realpath(e_UPLOAD)).'/'.self::OUTSIDE;
	}

	/**
	 * @param string $path absolute path of a file for the run to take back out
	 * @param string $contents
	 */
	private function plant($path, $contents)
	{
		$this->getModule('\Helper\Unit')->writeAppFile(str_replace(realpath(APP_PATH).'/', '', $path), $contents);
	}
}
