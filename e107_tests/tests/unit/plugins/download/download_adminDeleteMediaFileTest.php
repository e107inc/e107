<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Deletes downloads from the download admin's list in a booted child as the main admin, where a download whose file or image is a media item takes that item and its file with it, installing the plugin for its tables when the site lacks it.
 */
class download_adminDeleteMediaFileTest extends \Codeception\Test\Unit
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

		$this->name = 'download-admin-delete-test-'.substr(md5(uniqid('', true)), 0, 12);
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

	public function testDeletingADownloadRemovesItsMediaFiles()
	{
		$file = e_MEDIA_FILE.$this->name.'.zip';
		$image = e_MEDIA_IMAGE.$this->name.'.png';

		$page = $this->deleteDownload('{e_MEDIA_FILE}'.$this->name.'.zip', $file, '{e_MEDIA_IMAGE}'.$this->name.'.png', $image);

		self::assertFileNotExists($file, "deleting a download removes its media file:\n".$page);
		self::assertFileNotExists($image, "deleting a download removes its media image:\n".$page);
	}

	public function testDeletingADownloadWhoseMediaAddressesClimbOutOfTheMediaFolderLeavesThoseFiles()
	{
		$file = $this->besideMedia($this->name.'.zip');
		$image = $this->besideMedia($this->name.'.png');

		$page = $this->deleteDownload('{e_MEDIA_FILE}../../'.$this->name.'.zip', $file, '{e_MEDIA_IMAGE}../../'.$this->name.'.png', $image);

		self::assertFileExists($file, "the download's media file lies outside the media folder:\n".$page);
		self::assertFileExists($image, "the download's media image lies outside the media folder:\n".$page);
	}

	/**
	 * Writes $file and $image, records them as media items at $url and $imageUrl, saves a download using both, and deletes it from the list.
	 *
	 * @param string $url
	 * @param string $file where $url leads
	 * @param string $imageUrl
	 * @param string $image where $imageUrl leads
	 * @return string the page
	 */
	private function deleteDownload($url, $file, $imageUrl, $image)
	{
		$this->getModule('\Helper\Unit')->writeAppFile($this->appRelative($file), $this->name);
		$this->getModule('\Helper\Unit')->writeAppFile($this->appRelative($image), $this->name);

		$db = e107::getDb();

		foreach(array($url, $imageUrl) as $address)
		{
			$db->insert('core_media', array(
				'media_caption' => $this->name,
				'media_url'     => $address,
				'media_usedby'  => '',
				'media_tags'    => '',
			));
		}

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
			array('etrigger_delete' => array($id => $id), 'etrigger_delete_confirm' => 1));

		self::assertSame(0, (int) $db->count('download', '(*)', 'download_id = '.$id),
			"the list never deleted the download:\n".$page);
		self::assertSame(0, (int) $db->count('core_media', '(*)', "media_caption LIKE '".$this->name."%'"),
			"deleting the download has to erase the media records it used:\n".$page);

		return $page;
	}

	/**
	 * @param string $path a path in the ./ or absolute form e107's path constants give
	 * @return string the same path relative to the app root, whose missing folders the deployer creates
	 */
	private function appRelative($path)
	{
		if(strpos($path, './') === 0)
		{
			return (string) substr($path, 2);
		}

		$root = realpath(APP_PATH).'/';

		return strpos($path, $root) === 0 ? (string) substr($path, strlen($root)) : $path;
	}

	/**
	 * @param string $name
	 * @return string the path of $name in the folder that holds the media folder
	 */
	private function besideMedia($name)
	{
		return dirname(rtrim(e_MEDIA, '/')).'/'.$name;
	}
}
