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
 * How the importers store an image a remote source names: under a name and an extension chosen here.
 */
class importRemoteImageTest extends \Codeception\Test\Unit
{
	/** 2x2 PNG. */
	const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAC0lEQVQImWNgQAYAAA4AAbGa6gYAAAAASUVORK5CYII=';

	/** 2x2 GIF. */
	const GIF = 'R0lGODdhAgACAIAAAAQCBAAAACwAAAAAAgACAAACAoRRADs=';

	/** 2x2 BMP. */
	const BMP = 'Qk1GAAAAAAAAADYAAAAoAAAAAgAAAAIAAAABABgAAAAAABAAAAATCwAAEwsAAAAAAAAAAAAA////////AAAA////////AAA=';

	/** @var import_remote_image_double */
	private $import;

	/** @var string */
	private $dir;

	protected function _before()
	{
		require_once(e_PLUGIN.'import/providers/rss_import_class.php');
		require_once(__DIR__.'/import_remote_image_double.php');

		$this->dir = e_TEMP.'import_target_'.uniqid().'/';
		mkdir($this->dir);

		$this->import = new import_remote_image_double();
	}

	protected function _after()
	{
		foreach (glob($this->dir.'*') ?: array() as $file)
		{
			@unlink($file);
		}

		@rmdir($this->dir);

		foreach (glob(e_TEMP.'import_*.tmp') ?: array() as $file)
		{
			@unlink($file);
		}
	}

	public function testTheStoredExtensionComesFromTheBytes()
	{
		$this->import->bytes = base64_decode(self::PNG);

		$name = $this->import->storeRemoteImage('http://feed.example.net/logo.jpg', $this->dir);

		self::assertSame(1, preg_match('/^logo_[0-9a-f]{10}\.png$/', $name), $name);
		self::assertFileExists($this->dir.$name);
		self::assertSame(array($this->dir.$name), glob($this->dir.'*'),
			'Nothing under the extension the URL asked for may be left behind');
	}

	public function testAnImageWhoseUrlWasHonestKeepsItsName()
	{
		$this->import->bytes = base64_decode(self::GIF);

		$name = $this->import->storeRemoteImage('http://feed.example.net/banner.gif', $this->dir);

		self::assertSame(1, preg_match('/^banner_[0-9a-f]{10}\.gif$/', $name), $name);
	}

	public function testABitmapIsStoredUnderItsOwnExtension()
	{
		$this->import->bytes = base64_decode(self::BMP);

		$name = $this->import->storeRemoteImage('http://feed.example.net/logo.png', $this->dir);

		self::assertSame(1, preg_match('/^logo_[0-9a-f]{10}\.bmp$/', $name), $name);
	}

	public function testAPayloadThatIsNotAnImageIsNotStored()
	{
		$this->import->bytes = '<?php echo "payload"; ?>';

		self::assertFalse($this->import->storeRemoteImage('http://feed.example.net/shell.php', $this->dir));
		self::assertSame(array(), glob($this->dir.'*'), 'Nothing at all may be left in the directory');
	}

	public function testAPayloadNamedAsAnImageIsNotStoredEither()
	{
		$this->import->bytes = '<?php echo "payload"; ?>';

		self::assertFalse($this->import->storeRemoteImage('http://feed.example.net/x.jpg', $this->dir));
		self::assertSame(array(), glob($this->dir.'*'));
	}

	public function testAnSvgIsNotStored()
	{
		$this->import->bytes = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';

		self::assertFalse($this->import->storeRemoteImage('http://feed.example.net/icon.svg', $this->dir));
	}

	public function testAnEmptyAnswerLeavesNothingStaged()
	{
		$this->import->bytes = '';

		self::assertFalse($this->import->storeRemoteImage('http://feed.example.net/empty.png', $this->dir));
		self::assertSame(array(), glob(e_TEMP.'import_*.tmp'),
			'The staging file must not be left in the temporary directory');
	}

	public function testAnUnreachableRemoteStoresNothing()
	{
		$this->import->reachable = false;

		self::assertFalse($this->import->storeRemoteImage('http://feed.example.net/logo.png', $this->dir));
		self::assertSame(array(), glob($this->dir.'*'));
		self::assertSame(array(), glob(e_TEMP.'import_*.tmp'));
	}

	public function testTheRealFetchRefusesAnAddressThatIsNotHttp()
	{
		$source = e_TEMP.'import_local_source_'.uniqid().'.png';
		file_put_contents($source, base64_decode(self::PNG));

		try
		{
			$this->assertTheRealFetchRefuses('file://'.realpath($source));
		}
		finally
		{
			@unlink($source);
		}
	}

	public function testTheRealFetchRefusesALoopbackAddress()
	{
		$this->assertTheRealFetchRefuses('http://127.0.0.1/e107_images/adminlogo.png');
	}

	public function testTheLocalNameKeepsNothingTheRemoteChose()
	{
		$this->import->bytes = base64_decode(self::PNG);

		$name = $this->import->storeRemoteImage('http://feed.example.net/albums/2026/holiday snap.php?as=.jpg', $this->dir);

		self::assertSame(1, preg_match('/^holiday_snap_[0-9a-f]{10}\.png$/', $name), $name);
	}

	public function testAUrlWithNoNameStillGetsOne()
	{
		$this->import->bytes = base64_decode(self::PNG);

		$name = $this->import->storeRemoteImage('http://feed.example.net/', $this->dir);

		self::assertSame(1, preg_match('/^image_[0-9a-f]{10}\.png$/', $name), $name);
	}

	public function testACallersPrefixLeadsTheStoredName()
	{
		$this->import->bytes = base64_decode(self::PNG);

		$avatar = $this->import->storeRemoteImage('http://drupal.example.net/sites/default/files/picture.gif', $this->dir, 'ap_0000012_');
		$climber = $this->import->storeRemoteImage('http://drupal.example.net/x.gif', $this->dir, '../evil_');

		self::assertSame(1, preg_match('/^ap_0000012_picture_[0-9a-f]{10}\.png$/', $avatar), $avatar);
		self::assertSame(1, preg_match('/^evil_x_[0-9a-f]{10}\.png$/', $climber), $climber);
	}

	public function testAStoredFileIsNotFetchedOrWrittenAgain()
	{
		$this->import->bytes = base64_decode(self::PNG);
		$first = $this->import->storeRemoteImage('http://feed.example.net/logo.png', $this->dir);

		$this->import->bytes = base64_decode(self::GIF);

		self::assertSame($first, $this->import->storeRemoteImage('http://feed.example.net/logo.png', $this->dir));
		self::assertSame(base64_decode(self::PNG), file_get_contents($this->dir.$first),
			'The stored copy must be the one already there');
		self::assertCount(1, $this->import->requested, 'The second run must not go back to the remote host at all');
	}

	public function testTwoUrlsSharingABasenameDoNotCollide()
	{
		$this->import->bytes = base64_decode(self::PNG);

		$first = $this->import->storeRemoteImage('http://feed.example.net/2020/01/header.jpg', $this->dir);
		$second = $this->import->storeRemoteImage('http://feed.example.net/2021/05/header.jpg', $this->dir);

		self::assertNotSame($first, $second, 'Two addresses must give two files');
		self::assertCount(2, glob($this->dir.'*'));
		self::assertCount(2, $this->import->requested);
	}

	public function testTwoUrlsDifferingOnlyInExtensionDoNotCollide()
	{
		$this->import->bytes = base64_decode(self::PNG);

		self::assertNotSame(
			$this->import->storeRemoteImage('http://feed.example.net/logo.jpg', $this->dir),
			$this->import->storeRemoteImage('http://feed.example.net/logo.jpeg', $this->dir));
	}

	/**
	 * Assert that the real, guarded fetch stores and stages nothing for $url.
	 *
	 * @param string $url
	 */
	private function assertTheRealFetchRefuses($url)
	{
		$this->import->realFetch = true;

		self::assertFalse($this->import->storeRemoteImage($url, $this->dir), $url);
		self::assertSame(array(), glob($this->dir.'*'), 'A refused address must not be stored');
		self::assertSame(array(), glob(e_TEMP.'import_*.tmp'), 'Nothing may be staged for a refused address');
	}
}
