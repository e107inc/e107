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
 * What the RSS importer writes into the media tree, which is inside the document root, and when.
 */
class rss_importTest extends \Codeception\Test\Unit
{
	/** 2x2 PNG, so getimagesize() has something real to report. */
	const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAC0lEQVQImWNgQAYAAA4AAbGa6gYAAAAASUVORK5CYII=';

	/** @var string feed URL the importer derives its directory from */
	private $feed = 'http://feed.example.net/unit.xml';

	/** @var string[] import directories removed after each test */
	private $dirs = array();

	protected function _before()
	{
		require_once(e_PLUGIN.'import/providers/rss_import_class.php');
		require_once(e_PLUGIN.'import/providers/blogger_import_class.php');
		require_once(e_PLUGIN.'import/providers/livejournal_import_class.php');
		require_once(__DIR__.'/import_remote_image_double.php');

		$_POST = array();
		$this->dirs = array($this->importDir($this->feed));
	}

	protected function _after()
	{
		$_POST = array();

		foreach ($this->dirs as $dir)
		{
			foreach (glob($dir.'/*') ?: array() as $file)
			{
				@unlink($file);
			}

			@rmdir($dir);
		}
	}

	/**
	 * @return array
	 */
	public function importerProvider()
	{
		return array(
			'rss'         => array('rss_import', array('rss_feed' => $this->feed)),
			'blogger'     => array('blogger_import', array('bloggerUrl' => 'http://blog.example.net')),
			'livejournal' => array('livejournal_import', array('siteUrl' => 'http://x.livejournal.com')),
		);
	}

	/**
	 * @dataProvider importerProvider
	 * @param string $class
	 * @param array  $post
	 */
	public function testTheImageOptOutIsHonoured($class, $post)
	{
		$body = '<p><img src="http://127.0.0.1/logo.png" alt="x" /></p>';

		$returned = $this->importWithImagesOff($class, $post, function ($importer) use ($body)
		{
			return $importer->saveImages($body, 'news');
		});

		self::assertSame($body, $returned, 'With image saving off the body must come back untouched');
	}

	public function testTheNewsRouteHonoursTheImageOptOut()
	{
		$source = $this->newsItem();

		$target = $this->importWithImagesOff('rss_import', array('rss_feed' => $this->feed), function ($importer) use ($source)
		{
			$target = array();
			$importer->copyNewsData($target, $source);

			return $target;
		});

		self::assertSame('', $target['news_thumbnail'], 'Nothing was downloaded, so nothing may be named as the thumbnail');
	}

	public function testTheNewsRouteStillImportsWhenAskedTo()
	{
		$rss = $this->importerAskedForImages(base64_decode(self::PNG));

		$target = array();
		$source = $this->newsItem();
		$rss->copyNewsData($target, $source);

		$stored = glob($this->importDir($this->feed).'/*');

		self::assertCount(1, $stored, 'With image saving on the news route must still download what the feed carries');
		self::assertSame(1, preg_match('/^logo_[0-9a-f]{10}\.png$/', basename($stored[0])), basename($stored[0]));
		self::assertStringContainsString(basename($stored[0]), $target['news_thumbnail']);
		self::assertStringNotContainsString('http://127.0.0.1/logo.png', $target['news_body'], 'The body must point at the local copy');
	}

	public function testAnImageIsStoredUnderTheExtensionItsBytesCallFor()
	{
		$rss = $this->importerAskedForImages(base64_decode(self::PNG));

		$body = $rss->saveImages('<p><img src="http://feed.example.net/logo.jpg" alt="x" /></p>', 'news');
		$stored = glob($this->importDir($this->feed).'/*');

		self::assertCount(1, $stored, 'One image in, one file out');
		self::assertSame(1, preg_match('/^logo_[0-9a-f]{10}\.png$/', basename($stored[0])), basename($stored[0]));
		self::assertStringContainsString(basename($stored[0]), $body, 'The body must point at the file that was stored');
		self::assertStringNotContainsString('http://feed.example.net/logo.jpg', $body);
	}

	public function testAFeedItemThatIsNotAnImageIsNotStored()
	{
		$rss = $this->importerAskedForImages('<?php echo "payload"; ?>');

		$body = '<p><img src="http://feed.example.net/shell.php" alt="x" /></p>';

		self::assertSame($body, $rss->saveImages($body, 'news'), 'Nothing was stored, so the body must still name the remote address');
		self::assertSame(array(), glob($this->importDir($this->feed).'/*'), 'Nothing at all may be written into the media tree');
	}

	public function testAFeedAddressInADebugLineIsText()
	{
		e107::getMessage()->reset();

		$rss = $this->importerAskedForImages('');
		$rss->saveImages('<p><img src="http://feed.example.net/&lt;img src=x onerror=alert(1)&gt;.png" alt="x" /></p>', 'news');

		$debug = implode(' ', (array) e107::getMessage()->get(E_MESSAGE_DEBUG, 'default', true));

		self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $debug);
		self::assertStringNotContainsString('<img', $debug, 'The feed chooses the address, so the debug line must show it as text');
	}

	/**
	 * Run $import on a $class importer set up from $post without image saving, assert it made no import directory, and return its answer.
	 *
	 * @param string   $class
	 * @param array    $post
	 * @param callable $import
	 * @return mixed what $import returned, or the message of what it threw
	 */
	private function importWithImagesOff($class, array $post, $import)
	{
		$_POST = $post;
		$dir = '';

		try
		{
			$importer = new $class();
			$importer->init();
			$dir = $this->importDir($importer->feedUrl);
			$this->dirs[] = $dir;
			$answer = $import($importer);
		}
		catch (\Exception $e)
		{
			$answer = $e->getMessage();
		}

		self::assertFalse($dir !== '' && is_dir($dir), 'With image saving off the importer must not create its directory');

		return $answer;
	}

	/**
	 * An importer for this feed with image saving on, whose remote host answers every image with $bytes.
	 *
	 * @param string $bytes
	 * @return import_remote_image_double
	 */
	private function importerAskedForImages($bytes)
	{
		$_POST = array('rss_feed' => $this->feed, 'rss_saveimages' => 1);

		$rss = new import_remote_image_double();
		$rss->init();
		$rss->bytes = $bytes;

		return $rss;
	}

	/**
	 * @return array
	 */
	private function newsItem()
	{
		return array(
			'title'       => array('a headline'),
			'description' => array('<p><img src="http://127.0.0.1/logo.png" alt="x" /></p>'),
			'pubDate'     => array('Thu, 01 Jan 2026 00:00:00 +0000'),
		);
	}

	/**
	 * The directory the importer of $feed writes into.
	 *
	 * @param string $feed
	 * @return string
	 */
	private function importDir($feed)
	{
		return e_MEDIA.'images/'.substr(md5($feed), 0, 10);
	}
}
