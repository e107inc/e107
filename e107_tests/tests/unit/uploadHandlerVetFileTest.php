<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Covers what vet_file() accepts and refuses under a .webp name.
 */
class uploadHandlerVetFileTest extends \Codeception\Test\Unit
{
	use \Test\ScratchFiles;

	protected function _before()
	{
		require_once(e_HANDLER.'upload_handler.php');
	}

	protected function _after()
	{
		$this->removeScratch();
	}

	/**
	 * @return array one file in each of the three WebP layouts, and one whose size field holds a line feed
	 */
	public function genuineWebpFiles()
	{
		return array(
			'lossy'                 => array(self::lossyWebp()),
			'lossless'              => array(base64_decode('UklGRhoAAABXRUJQVlA4TA0AAAAvAAAAEAcQERGIiP4HAA==')),
			'extended'              => array(file_get_contents(APP_PATH.'/e107_themes/bootstrap3/images/logo.webp')),
			'line feed in the size' => array(substr_replace(self::lossyWebp(), "\x0a", 4, 1)),
		);
	}

	/**
	 * @dataProvider genuineWebpFiles
	 * @param string $contents
	 */
	public function testAGenuineWebpIsAccepted($contents)
	{
		self::assertTrue($this->vet('picture.webp', $contents));
		self::assertTrue($this->vet('PICTURE.WEBP', $contents));
		self::assertTrue($this->vet('picture.webp', $contents, true));
		self::assertTrue($this->vet('picture.webp', $contents, 'webp', array('png' => 1)));
	}

	/**
	 * @return array contents that are not a WebP image
	 */
	public function filesThatOnlyCarryTheName()
	{
		return array(
			'plain text'               => array('just some words'),
			'nothing'                  => array(''),
			'a PNG image'              => array(file_get_contents(APP_PATH.'/e107_tests/tests/_data/icon_64.png')),
			'a WAV sound'              => array("RIFF\x24\x00\x00\x00WAVEfmt "),
			'a WebP cut short'         => array("RIFF\x24\x00\x00\x00WEBP"),
			'an unknown WebP layout'   => array("RIFF\x24\x00\x00\x00WEBPVP8Z"),
			'a WebP after a space'     => array(' '.self::lossyWebp()),
			'a WebP after a line feed' => array("\n".self::lossyWebp()),
		);
	}

	/**
	 * @dataProvider filesThatOnlyCarryTheName
	 * @param string $contents
	 */
	public function testAFileThatOnlyCarriesTheNameIsRefused($contents)
	{
		self::assertSame(4, $this->vet('picture.webp', $contents));
		self::assertSame(4, $this->vet('picture.webp', $contents, true));
		self::assertSame(4, $this->vet('picture.webp', $contents, 'webp', array('png' => 1)));
	}

	public function testAWebpThatHoldsPhpTagsIsStillRefused()
	{
		foreach(array(false, true, 'webp') as $unknown)
		{
			self::assertSame(3, $this->vet('picture.webp', self::lossyWebp().'<?php', $unknown));
			self::assertSame(7, $this->vet('picture.webp', self::lossyWebp().'<?=', $unknown));
		}
	}

	public function testAWebpTheSiteDoesNotAllowIsStillRefused()
	{
		self::assertSame(1, $this->vet('picture.webp', self::lossyWebp(), false, array('png' => 1)));
	}

	public function testAGenuineWebpUnderAnUnknownExtensionIsStillRefused()
	{
		self::assertSame(8, $this->vet('picture.avif', self::lossyWebp(), false, array('avif' => 1)));
	}

	/**
	 * @return string the bytes of a 1x1 WebP image
	 */
	private static function lossyWebp()
	{
		return base64_decode('UklGRiIAAABXRUJQVlA4IBYAAAAwAQCdASoBAAEADsD+JaQAA3AAAAAA');
	}

	/**
	 * @param string $name
	 * @param string $contents
	 * @param bool|string $unknown
	 * @param array $allowed
	 * @return bool|int
	 */
	private function vet($name, $contents, $unknown = false, $allowed = array('webp' => 1))
	{
		$path = $this->makeScratchDir('vet_file').'upload';
		file_put_contents($path, $contents);

		return vet_file($path, $name, $allowed, $unknown);
	}
}
