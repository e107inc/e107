<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

/**
 * Which files the HTML importer reads and writes for the pages the imported site links to.
 */
class html_importTest extends \Codeception\Test\Unit
{
	const SITE = 'http://old.example.net';

	/** @var html_import_fetch_double */
	private $import;

	/** @var string the importer's folder for SITE */
	private $folder;

	/** @var string a file name beside the temp folder, outside the importer's */
	private $outside;

	protected function _before()
	{
		require_once(e_PLUGIN.'import/providers/html_import_class.php');
		require_once(__DIR__.'/html_import_fetch_double.php');

		$this->import = new html_import_fetch_double();
		$this->import->feedUrl = self::SITE;
		$this->import->useTidy = false;

		$this->folder = e_TEMP.md5(self::SITE).'/';
		$this->outside = 'html_import_outside_'.uniqid().'.html';
	}

	protected function _after()
	{
		@unlink(dirname(e_TEMP).'/'.$this->outside);

		foreach(glob($this->folder.'*') ?: array() as $file)
		{
			@unlink($file);
		}

		@rmdir($this->folder);
	}

	public function testALinkThatClimbsOutOfTheImportFolderIsNeitherFetchedNorWritten()
	{
		$html = $this->readPage('../../'.$this->outside);

		self::assertSame(array(), $this->import->requested);
		self::assertFalse(file_exists(dirname(e_TEMP).'/'.$this->outside), 'A page was written outside the import folder');
		self::assertSame("Couldn't read file", $html);
	}

	public function testALinkThatClimbsOutOfTheImportFolderIsNotRead()
	{
		file_put_contents(dirname(e_TEMP).'/'.$this->outside, '<p>Outside the import folder.</p>');

		self::assertSame("Couldn't read file", $this->readPage('../../'.$this->outside));
	}

	public function testAPageOfTheImportedSiteIsFetchedIntoTheImportFolder()
	{
		$html = $this->readPage('about.html');

		self::assertSame(array(self::SITE.'/about.html'), $this->import->requested);
		self::assertSame($this->import->page, $html);
		self::assertFileExists($this->folder.'about.html');
	}

	/**
	 * @param string $link
	 * @return string
	 */
	private function readPage($link)
	{
		$method = new \e107\Reflection\ReflectionMethod('html_import', 'getRawHtml');

		return $method->invoke($this->import, $link);
	}
}
