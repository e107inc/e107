<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Deletes downloads from the download admin's list in a booted child as the main admin, where a download whose file or image is a media item takes that item's record with it, installing the plugin for its tables when the site lacks it.
 */
class download_adminDeleteMediaRecordTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\PageXPath;
	use \Test\ScriptClassPages;

	/** @var string a name no other test or earlier run uses */
	private $name;

	/** @var bool whether this test installed the plugin */
	private $installed = false;

	protected function _before()
	{
		if(!e107::getDb()->gen("SHOW TABLES LIKE '".MPREFIX."download'"))
		{
			e107::getPlugin()->install('download');
			$this->installed = true;
		}

		$this->name = 'download-admin-record-test-'.substr(md5(uniqid('', true)), 0, 12);
	}

	protected function _after()
	{
		$db = e107::getDb();
		$db->delete('download', "download_name LIKE '".$this->name."%'");
		$db->delete('core_media', "media_caption LIKE '".$this->name."%'");

		if($this->installed)
		{
			e107::getPlugin()->uninstall('download', array('delete_tables' => true));
		}
	}

	/**
	 * @return array how the download's media addresses end, after the folder constant
	 */
	public function addressEndings()
	{
		return array(
			'a plain name'       => array(false),
			'a name with quotes' => array(true),
		);
	}

	/**
	 * Deleting a download erases the media records its addresses name and leaves every other record alone, whatever the addresses hold.
	 *
	 * @dataProvider addressEndings
	 * @param bool $quoted whether the names carry the SQL that would match another record's caption
	 */
	public function testDeletingADownloadErasesOnlyTheMediaRecordsItsAddressesName($quoted)
	{
		$url = '{e_MEDIA_FILE}'.$this->ending($quoted, 'file').'.zip';
		$imageUrl = '{e_MEDIA_IMAGE}'.$this->ending($quoted, 'image').'.png';

		$db = e107::getDb();

		$this->recordMedia($this->name, $url);
		$this->recordMedia($this->name, $imageUrl);
		$this->recordMedia($this->name.'-file', '{e_MEDIA_FILE}'.$this->name.'-other.zip');
		$this->recordMedia($this->name.'-image', '{e_MEDIA_IMAGE}'.$this->name.'-other.png');

		$id = (int) $db->insert('download', array(
			'download_name'        => $this->name,
			'download_url'         => $url,
			'download_image'       => $imageUrl,
			'download_description' => '',
			'download_keywords'    => '',
			'download_thumb'       => '',
			'download_mirror'      => '',
		));

		self::assertGreaterThan(0, $id, 'the download was not seeded');

		$page = $this->openAsScriptClass(e_UC_MAINADMIN, 'e107_plugins/download/admin_download.php', 'mode=main&action=list',
			\Test\AdminListPost::confirmedRowDelete($id));

		self::assertSame(0, (int) $db->count('download', '(*)', 'download_id = '.$id),
			"the list never deleted the download:\n".$page);
		self::assertSame(2, (int) $db->count('core_media', '(*)', "media_caption LIKE '".$this->name."-%'"),
			"deleting the download erased media records it did not use:\n".$page);
		self::assertSame(0, (int) $db->count('core_media', '(*)', "media_caption = '".$this->name."'"),
			"deleting the download has to erase the media records it used:\n".$page);
	}

	/**
	 * @param bool $quoted
	 * @param string $kind the suffix of the caption the quoted ending's SQL would match
	 * @return string
	 */
	private function ending($quoted, $kind)
	{
		return $quoted ? "' OR media_caption='".$this->name.'-'.$kind."' -- ".$this->name : $this->name;
	}

	/**
	 * @param string $caption
	 * @param string $url
	 * @return void
	 */
	private function recordMedia($caption, $url)
	{
		e107::getDb()->insert('core_media', array(
			'media_caption' => $caption,
			'media_url'     => $url,
			'media_usedby'  => '',
			'media_tags'    => '',
		));
	}
}
