<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Submits the download admin's form in a booted child as the main admin, asking it to move an upload into the downloads folder as it saves the download, installing the plugin for its tables and making the folders the move needs when the site lacks them.
 */
class download_adminMoveUploadTest extends \Test\Unit
{
	use \Test\ScriptClassPages;

	/** @var string a name no other test or earlier run uses */
	private $name;

	/** @var bool whether this test installed the plugin */
	private $installed = false;

	/** @var string[] folders this test made, deepest first */
	private $madeFolders = array();

	protected function _before()
	{
		if(!e107::getDb()->execute("SHOW TABLES LIKE '".MPREFIX."download'"))
		{
			e107::getPlugin()->install('download');
			$this->installed = true;
		}

		$this->name = 'download-admin-move-test-'.substr(md5(uniqid('', true)), 0, 12);
		$this->makeFolder(e_DOWNLOAD);
	}

	protected function _after()
	{
		clearstatcache();

		$folders = array(e_UPLOAD, $this->besideUploads(), e_DOWNLOAD, e_DOWNLOAD.$this->name.'/', $this->aboveDownloads(), e_FILE.'downloadimages/');

		foreach($folders as $folder)
		{
			foreach(array('.zip', '.png') as $extension)
			{
				if(is_file($folder.$this->name.$extension))
				{
					unlink($folder.$this->name.$extension);
				}
			}
		}

		foreach(array_reverse($this->madeFolders) as $folder)
		{
			rmdir($folder);
		}

		e107::getDb()->createQueryBuilder()->delete('download')->whereLike('download_name', $this->name.'%')->execute();

		if($this->installed)
		{
			e107::getPlugin()->uninstall('download', array('delete_tables' => true));
		}
	}

	/**
	 * @return array whether the upload goes into a folder inside the downloads folder rather than the folder itself
	 */
	public function downloadFolders()
	{
		return array(
			'the downloads folder'   => array(false),
			'a folder inside it'     => array(true),
		);
	}

	/**
	 * @dataProvider downloadFolders
	 * @param bool $inside
	 */
	public function testSavingADownloadMovesItsUploadIntoTheChosenDownloadsFolder($inside)
	{
		$folder = $inside ? $this->makeFolder(e_DOWNLOAD.$this->name.'/') : e_DOWNLOAD;
		$this->writeAppFile(e_UPLOAD.$this->name.'.zip', $this->name);

		$page = $this->submit(array('download_url' => $this->name.'.zip', 'move_file' => $folder));

		self::assertFileExists($folder.$this->name.'.zip', "the upload has to be moved into the chosen folder:\n".$page);
		self::assertFileDoesNotExist(e_UPLOAD.$this->name.'.zip', "the upload has to leave the upload folder:\n".$page);
	}

	public function testSavingADownloadMovesItsImageIntoTheLegacyImageFolder()
	{
		$this->makeFolder(e_FILE.'downloadimages/');
		$this->writeAppFile(e_UPLOAD.$this->name.'.png', $this->name);

		$page = $this->submit(array('move_image' => 1, 'download_image' => $this->name.'.png'));

		self::assertFileExists(e_FILE.'downloadimages/'.$this->name.'.png', "the image has to be moved into the legacy image folder:\n".$page);
		self::assertFileDoesNotExist(e_UPLOAD.$this->name.'.png', "the image has to leave the upload folder:\n".$page);
	}

	public function testSavingADownloadWhoseFileIsOutsideTheUploadFolderLeavesThatFileWhereItIs()
	{
		$this->writeAppFile($this->besideUploads().$this->name.'.zip', $this->name);
		$this->makeFolder(e_DOWNLOAD.$this->name.'/');

		$page = $this->submit(array('download_url' => '../'.$this->name.'.zip', 'move_file' => e_DOWNLOAD.$this->name.'/'));

		self::assertFileExists($this->besideUploads().$this->name.'.zip', "the file lies outside the upload folder:\n".$page);
		self::assertFileDoesNotExist(e_DOWNLOAD.$this->name.'.zip', "the file lies outside the upload folder:\n".$page);
	}

	public function testSavingADownloadWhoseFolderIsOutsideTheDownloadsFolderLeavesTheUploadWhereItIs()
	{
		$this->writeAppFile(e_UPLOAD.$this->name.'.zip', $this->name);

		$page = $this->submit(array('download_url' => $this->name.'.zip', 'move_file' => e_DOWNLOAD.'../'));

		self::assertFileExists(e_UPLOAD.$this->name.'.zip', "the folder lies outside the downloads folder:\n".$page);
		self::assertFileDoesNotExist($this->aboveDownloads().$this->name.'.zip', "the folder lies outside the downloads folder:\n".$page);
	}

	/**
	 * Posts the form as for a download made from an upload, with $posted naming what to move and where.
	 *
	 * @param array $posted
	 * @return string the page
	 */
	private function submit(array $posted)
	{
		return $this->openAsScriptClass(e_UC_MAINADMIN, 'e107_plugins/download/admin_download.php', 'mode=main&action=create', $posted + array(
			'submit_download'            => 1,
			'download_url'               => '',
			'move_file'                  => '',
			'download_filesize_external' => 1,
			'download_name'              => $this->name,
			'download_description'       => '',
			'download_keywords'          => '',
			'download_author'            => '',
			'download_author_email'      => '',
			'download_author_website'    => '',
			'download_category'          => 0,
			'download_active'            => 1,
			'download_thumb'             => '',
			'download_image'             => '',
			'download_comment'           => 0,
			'download_class'             => e_UC_PUBLIC,
			'download_visible'           => e_UC_PUBLIC,
			'download_datestamp'         => time(),
		));
	}

	/**
	 * Makes $folder and the folders above it that are missing, for _after() to take away again.
	 *
	 * @param string $folder with a trailing slash
	 * @return string $folder
	 */
	private function makeFolder($folder)
	{
		$missing = array();

		for($each = rtrim($folder, '/'); !is_dir($each); $each = dirname($each))
		{
			$missing[] = $each;
		}

		foreach(array_reverse($missing) as $each)
		{
			mkdir($each);
			$this->madeFolders[] = $each;
		}

		return $folder;
	}

	/**
	 * @return string the folder that holds the upload folder, with a trailing slash
	 */
	private function besideUploads()
	{
		return dirname(realpath(e_UPLOAD)).'/';
	}

	/**
	 * @return string the folder that holds the downloads folder, with a trailing slash
	 */
	private function aboveDownloads()
	{
		return dirname(rtrim(e_DOWNLOAD, '/')).'/';
	}
}
