<?php

/**
 * What the RSS importer fetches into the media tree, which the web server serves, and under which name.
 */
class RssImportCest
{
	const PROBE_FILE = 'e107_tests_rss_import_probe.php';

	/** Where the fixture "remote host" serves its images from. */
	const FIXTURE_DIR = 'e107_tests_rss_fixtures';

	/** Printed by the payload when a web server runs it rather than serves it. */
	const PAYLOAD = 'E107-RSS-IMPORT-EXECUTED';

	/** Printed by the polyglot when a web server runs it; written in two halves everywhere else. */
	const POLYGLOT_PAYLOAD = 'E107-RSS-POLYGLOT-EXECUTED';

	/** Feed names the tests import under. */
	const FEEDS = 'off,script,shell,png,photo,news,newson,poly';

	/** 2x2 PNG, GIF and JPEG, so getimagesize() has something real to report. */
	const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAC0lEQVQImWNgQAYAAA4AAbGa6gYAAAAASUVORK5CYII=';

	const GIF = 'R0lGODdhAgACAIAAAAQCBAAAACwAAAAAAgACAAACAoRRADs=';

	const JPG = '/9j/4AAQSkZJRgABAQEAYABgAAD//gA7Q1JFQVRPUjogZ2QtanBlZyB2MS4wICh1c2luZyBJSkcgSlBFRyB2NjIpLCBxdWFsaXR5ID0gNjAK/9sAQwANCQoLCggNCwoLDg4NDxMgFRMSEhMnHB4XIC4pMTAuKS0sMzpKPjM2RjcsLUBXQUZMTlJTUjI+WmFaUGBKUVJP/9sAQwEODg4TERMmFRUmTzUtNU9PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09P/8AAEQgAAgACAwEiAAIRAQMRAf/EAB8AAAEFAQEBAQEBAAAAAAAAAAABAgMEBQYHCAkKC//EALUQAAIBAwMCBAMFBQQEAAABfQECAwAEEQUSITFBBhNRYQcicRQygZGhCCNCscEVUtHwJDNicoIJChYXGBkaJSYnKCkqNDU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6g4SFhoeIiYqSk5SVlpeYmZqio6Slpqeoqaqys7S1tre4ubrCw8TFxsfIycrS09TV1tfY2drh4uPk5ebn6Onq8fLz9PX29/j5+v/EAB8BAAMBAQEBAQEBAQEAAAAAAAABAgMEBQYHCAkKC//EALURAAIBAgQEAwQHBQQEAAECdwABAgMRBAUhMQYSQVEHYXETIjKBCBRCkaGxwQkjM1LwFWJy0QoWJDThJfEXGBkaJicoKSo1Njc4OTpDREVGR0hJSlNUVVZXWFlaY2RlZmdoaWpzdHV2d3h5eoKDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uLj5OXm5+jp6vLz9PX29/j5+v/aAAwDAQACEQMRAD8A8wooooA//9k=';

	public function _before(AcceptanceTester $I)
	{
		$I->startFollowingRedirects();

		$I->haveProbe(self::PROBE_FILE, $this->probeSource());

		$I->writeAppFile(self::FIXTURE_DIR.'/shell.php', $this->shellFixture());
		$I->writeAppFile(self::FIXTURE_DIR.'/polyglot.php', $this->polyglotFixture());
		$I->writeAppFile(self::FIXTURE_DIR.'/redirect.php', $this->redirectFixture());
		$I->writeAppFile(self::FIXTURE_DIR.'/script.jpg', $this->payloadSource());
		$I->writeAppFile(self::FIXTURE_DIR.'/png.jpg', base64_decode(self::PNG));
		$I->writeAppFile(self::FIXTURE_DIR.'/photo.jpg', base64_decode(self::JPG));
		$I->writeAppFile(self::FIXTURE_DIR.'/blocked.jpg', base64_decode(self::JPG));

		$I->probe('act=reset');
	}

	public function _after(AcceptanceTester $I)
	{
		$I->startFollowingRedirects();

		$I->probe('act=reset');

		$I->deleteAppFile(self::FIXTURE_DIR.'/shell.php');
		$I->deleteAppFile(self::FIXTURE_DIR.'/polyglot.php');
		$I->deleteAppFile(self::FIXTURE_DIR.'/redirect.php');
		$I->deleteAppFile(self::FIXTURE_DIR.'/script.jpg');
		$I->deleteAppFile(self::FIXTURE_DIR.'/png.jpg');
		$I->deleteAppFile(self::FIXTURE_DIR.'/photo.jpg');
		$I->deleteAppFile(self::FIXTURE_DIR.'/blocked.jpg');
	}

	public function aGenuineImageStillImports(AcceptanceTester $I)
	{
		$run = $I->probe('act=import&feed=photo&save=1&fixture=photo.jpg');
		$stored = $this->grab('/FILES=(\S*)/', $run);

		$I->assertMatchesRegularExpression('/^photo_[0-9a-f]{10}\.jpg$/', $stored,
			'A real image must still be imported, and be the only file stored');

		$body = $this->grab('/BODY=(.*)/', $run);

		$I->assertStringNotContainsString($this->grab('/SRC=(\S+)/', $run), $body,
			'The remote address must be gone from the body');
		$I->assertStringContainsString($stored, $body,
			'The body must be rewritten to point at the local copy');

		$I->assertSame('1', $this->grab('/MEDIA_ROWS=(\d+)/', $run),
			'The imported image must reach the media manager');
	}

	public function theImportedImageIsStillServedByTheWebServer(AcceptanceTester $I)
	{
		$run = $I->probe('act=import&feed=photo&save=1&fixture=photo.jpg');

		$url = $this->grab('/MEDIA_URL=(\S+)/', $run).$this->grab('/RELPATH=(\S+)/', $run)
			.'/'.$this->grab('/FILES=(\S*)/', $run);

		$I->resetAllCookies();
		$I->stopFollowingRedirects();
		$I->amOnPage($url);

		$I->seeResponseCodeIs(200);
		$I->assertSame("\xFF\xD8\xFF", substr($I->grabPageSource(), 0, 3),
			'The stored image must come back off the web server unchanged');
	}

	public function theOptOutStopsTheImporterWritingAnything(AcceptanceTester $I)
	{
		$run = $I->probe('act=import&feed=off&save=0&fixture=photo.jpg');

		$I->assertSame('?', $this->grab('/FILES=(\S*)/', $run),
			'With image saving off, no file may be written');
		$I->assertSame('0', $this->grab('/DIR_EXISTS=(\d)/', $run),
			'With image saving off, not even the directory may be created');
	}

	public function theNewsImportRouteHonoursTheOptOut(AcceptanceTester $I)
	{
		$run = $I->probe('act=news&feed=news&save=0&fixture=photo.jpg');

		$I->assertSame('?', $this->grab('/FILES=(\S*)/', $run),
			'copyNewsData() must not download when image saving is off');
		$I->assertSame('', $this->grab('/THUMB=(\S*)/', $run),
			'Nothing was downloaded, so nothing may be named as the thumbnail');
	}

	public function theNewsImportRouteStillImportsWhenAskedTo(AcceptanceTester $I)
	{
		$run = $I->probe('act=news&feed=newson&save=1&fixture=photo.jpg');
		$stored = $this->grab('/FILES=(\S*)/', $run);

		$I->assertMatchesRegularExpression('/^photo_[0-9a-f]{10}\.jpg$/', $stored,
			'With image saving on, copyNewsData() must still download what the feed carries');
		$I->assertStringContainsString($stored, $this->grab('/THUMB=(\S*)/', $run),
			'news_thumbnail must name the image that was stored');
	}

	public function bytesThatAreNotAnImageAreNotWritten(AcceptanceTester $I)
	{
		$run = $I->probe('act=import&feed=script&save=1&fixture=script.jpg&names=script.jpg');

		$I->assertSame('0', $this->grab('/FILE:script\.jpg=(\d)/', $run),
			'A payload that is not an image must not be written whatever the URL claims');
		$I->assertSame('', $this->grab('/FILES=(\S*)/', $run),
			'Nothing at all may be left in the directory');
	}

	public function aPayloadNamedPhpIsNeitherStoredNorExecuted(AcceptanceTester $I)
	{
		$run = $I->probe('act=import&feed=shell&save=1&fixture=shell.php&names=shell.php');

		$url = $this->grab('/MEDIA_URL=(\S+)/', $run).$this->grab('/RELPATH=(\S+)/', $run).'/shell.php';

		$I->resetAllCookies();
		$I->stopFollowingRedirects();
		$I->amOnPage($url);

		$I->dontSeeInSource(self::PAYLOAD);

		$I->assertSame('0', $this->grab('/FILE:shell\.php=(\d)/', $run),
			'A PHP payload from a feed must not be written into the media tree');
	}

	public function aPolyglotIsStoredUnderTheExtensionItsBytesCallFor(AcceptanceTester $I)
	{
		$run = $I->probe('act=import&feed=poly&save=1&fixture=polyglot.php&names=polyglot.php');
		$stored = $this->grab('/FILES=(\S*)/', $run);

		$I->assertSame('0', $this->grab('/FILE:polyglot\.php=(\d)/', $run),
			'The extension the URL asked for must not be used, however real the bytes are');
		$I->assertMatchesRegularExpression('/^polyglot_[0-9a-f]{10}\.gif$/', $stored,
			'The extension getimagesize() reports must be used');

		$I->resetAllCookies();
		$I->stopFollowingRedirects();
		$I->amOnPage($this->grab('/MEDIA_URL=(\S+)/', $run)
			.$this->grab('/RELPATH=(\S+)/', $run).'/'.$stored);

		$I->seeResponseCodeIs(200);
		$I->assertSame('GIF8', substr($I->grabPageSource(), 0, 4));
		$I->dontSeeInSource(self::POLYGLOT_PAYLOAD);
	}

	public function theExtensionComesFromTheBytesAndNotFromTheUrl(AcceptanceTester $I)
	{
		$run = $I->probe('act=import&feed=png&save=1&fixture=png.jpg&names=png.jpg');

		$I->assertSame('0', $this->grab('/FILE:png\.jpg=(\d)/', $run),
			'The extension the URL asked for must not be used');
		$I->assertMatchesRegularExpression('/^png_[0-9a-f]{10}\.png$/',
			$this->grab('/FILES=(\S*)/', $run),
			'The extension getimagesize() reports must be used');
	}

	public function aRedirectToAPermittedAddressIsStillFollowed(AcceptanceTester $I)
	{
		$run = $I->probe('act=redirect&fixture=photo.jpg');

		$I->assertSame('1', $this->grab('/FETCHED=(\d)/', $run),
			'A redirect to an address the policy permits must still be followed');
		$I->assertSame('1', $this->grab('/ISJPEG=(\d)/', $run),
			'The bytes the redirect led to must be what was written');
	}

	public function aRedirectToARefusedAddressIsNotFollowed(AcceptanceTester $I)
	{
		$run = $I->probe('act=redirect&fixture=blocked.jpg');

		$I->assertSame('0', $this->grab('/FETCHED=(\d)/', $run),
			'A redirect to an address the policy refuses must not be followed');
		$I->assertSame('0', $this->grab('/BYTES=(\d+)/', $run),
			'Nothing fetched over a refused hop may be left on disk');
	}

	/**
	 * @param string $pattern
	 * @param string $body
	 * @return string
	 */
	private function grab($pattern, $body)
	{
		$matches = array();

		if (!preg_match($pattern, $body, $matches))
		{
			throw new \RuntimeException('RSS import probe reported no '.$pattern.': '.trim(strip_tags($body)));
		}

		return rtrim($matches[1], "\r");
	}

	/**
	 * @return string
	 */
	private function payloadSource()
	{
		return '<'.'?php echo "'.self::PAYLOAD.'"; ?'.'>';
	}

	/**
	 * @return string
	 */
	private function polyglotPayloadSource()
	{
		$half = (int) (strlen(self::POLYGLOT_PAYLOAD) / 2);

		return '<'.'?php echo "'.substr(self::POLYGLOT_PAYLOAD, 0, $half).'"'
			.'."'.substr(self::POLYGLOT_PAYLOAD, $half).'"; ?'.'>';
	}

	/**
	 * A remote host answering a URL ending .php with the payload's source.
	 *
	 * @return string
	 */
	private function shellFixture()
	{
		return "<?php\n"
			."header('Content-Type: text/plain');\n"
			."echo '".$this->payloadSource()."';\n";
	}

	/**
	 * A remote host answering a URL ending .php with bytes that read as a GIF and as PHP source.
	 *
	 * @return string
	 */
	private function polyglotFixture()
	{
		return "<?php\n"
			."header('Content-Type: text/plain');\n"
			."echo base64_decode('".self::GIF."');\n"
			."echo '".$this->polyglotPayloadSource()."';\n";
	}

	/**
	 * A remote host answering 302 with a sibling fixture named by bare file name.
	 *
	 * @return string
	 */
	private function redirectFixture()
	{
		return "<?php\n"
			."\$name = isset(\$_GET['to']) ? preg_replace('/[^\\w.]/', '', \$_GET['to']) : '';\n"
			."\$base = 'http://'.\$_SERVER['HTTP_HOST'].rtrim(dirname(\$_SERVER['SCRIPT_NAME']), '/').'/';\n"
			."header('Location: '.\$base.\$name, true, 302);\n";
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		$php = <<<'PHP'
<?php
define('e_REMOTE_FILE_ALLOW_PRIVATE', true);
$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');
require_once(e_PLUGIN.'import/providers/rss_import_class.php');

/**
 * A download policy that refuses one named address and permits everything else.
 */
class e107_test_file extends e_file
{
	public function isUrlSafe($url)
	{
		return substr((string) parse_url($url, PHP_URL_PATH), -12) !== '/blocked.jpg';
	}
}

/**
 * The path a browser would ask for, given a path the application works with.
 */
function e107_test_url($path)
{
	$path = str_replace('\\', '/', $path);
	$root = str_replace('\\', '/', e_ROOT);

	if($root !== '' && strpos($path, $root) === 0)
	{
		$path = substr($path, strlen($root));
	}

	return ltrim($path, './');
}

function e107_test_rmtree($dir)
{
	if(!is_dir($dir))
	{
		return;
	}

	foreach(scandir($dir) as $entry)
	{
		if($entry === '.' || $entry === '..')
		{
			continue;
		}

		$path = $dir.'/'.$entry;

		if(is_dir($path))
		{
			e107_test_rmtree($path);
		}
		else
		{
			@unlink($path);
		}
	}

	@rmdir($dir);
}

/** The feed URL a test's name stands for. */
function e107_test_feed($name)
{
	return 'http://feed.example.net/'.$name.'.xml';
}

function e107_test_hash($name)
{
	return substr(md5(e107_test_feed($name)), 0, 10);
}

function e107_test_relpath($name)
{
	return 'images/'.e107_test_hash($name);
}

function e107_test_dir($name)
{
	return e_MEDIA.e107_test_relpath($name);
}

function e107_test_is_jpeg($path)
{
	return is_file($path) && substr(file_get_contents($path), 0, 3) === "\xFF\xD8\xFF";
}

$act = isset($_GET['act']) ? $_GET['act'] : '';
$feed = isset($_GET['feed']) ? preg_replace('/[^a-z]/', '', $_GET['feed']) : '';
$fixture = isset($_GET['fixture']) ? preg_replace('/[^\w.]/', '', $_GET['fixture']) : '';

$e107_test_https = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off');
$host = ($e107_test_https ? 'https' : 'http').'://'
	.(isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost')
	.rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');

echo 'MEDIA_DIR='.e_MEDIA."\n";
echo 'MEDIA_URL=/'.e107_test_url(e_MEDIA)."\n";

switch($act)
{
	case 'reset':
		if(!is_dir(e_MEDIA.'images'))
		{
			@mkdir(e_MEDIA.'images', 0755, true);
		}

		foreach(explode(',', '{{FEEDS}}') as $name)
		{
			e107_test_rmtree(e107_test_dir($name));
			e107::getDb()->delete('core_media', "media_url LIKE '%".e107_test_hash($name)."%'");
		}

		echo "PROBE_OK reset\n";
		break;

	case 'redirect':
		$local = 'e107_tests_rss_redirect.tmp';
		@unlink(e_TEMP.$local);

		$url = $host.'/{{FIXTURE_DIR}}/redirect.php?to='.rawurlencode($fixture);
		$fl = new e107_test_file();
		$fetched = (bool) $fl->getRemoteFile($url, $local, 'temp');

		echo 'SRC='.$url."\n";
		echo 'FETCHED='.($fetched ? 1 : 0)."\n";
		echo 'BYTES='.(is_file(e_TEMP.$local) ? filesize(e_TEMP.$local) : 0)."\n";
		echo 'ISJPEG='.(e107_test_is_jpeg(e_TEMP.$local) ? 1 : 0)."\n";

		@unlink(e_TEMP.$local);
		echo "PROBE_OK redirect\n";
		break;

	case 'import':
	case 'news':
		if($feed === '' || $fixture === '')
		{
			echo "no feed or fixture named\n";
			exit;
		}

		$dir = e107_test_dir($feed);
		e107_test_rmtree($dir);

		$src = $host.'/{{FIXTURE_DIR}}/'.$fixture;
		$body = '<p>before <img src="'.$src.'" alt="fixture" /> after</p>';

		$_POST = array('rss_feed' => e107_test_feed($feed));

		if(!empty($_GET['save']))
		{
			$_POST['rss_saveimages'] = 1;
		}

		$rss = new rss_import();
		$rss->init();

		if($act === 'news')
		{
			$target = array();
			$source = array(
				'title'       => array('a headline'),
				'description' => array($body),
				'pubDate'     => array('Thu, 01 Jan 2026 00:00:00 +0000'),
			);
			$rss->copyNewsData($target, $source);
			$out = $target['news_body'];
			echo 'THUMB='.$target['news_thumbnail']."\n";
		}
		else
		{
			$out = $rss->saveImages($body, 'news');
		}

		echo 'SRC='.$src."\n";
		echo 'RELPATH='.e107_test_relpath($feed)."\n";
		echo 'DIR_EXISTS='.(is_dir($dir) ? 1 : 0)."\n";
		echo 'BODY='.str_replace(array("\r", "\n"), ' ', $out)."\n";

		foreach(explode(',', isset($_GET['names']) ? $_GET['names'] : '') as $name)
		{
			$name = preg_replace('/[^\w.]/', '', $name);

			if($name === '')
			{
				continue;
			}

			echo 'FILE:'.$name.'='.(is_file($dir.'/'.$name) ? 1 : 0)."\n";
		}

		$found = @scandir($dir);
		echo 'FILES='.($found === false ? '?' : implode(',', array_diff($found, array('.', '..'))))."\n";
		echo 'MEDIA_ROWS='.(int) e107::getDb()->count('core_media', '(*)',
			"WHERE media_url LIKE '%".e107_test_hash($feed)."%'")."\n";
		echo "PROBE_OK import\n";
		break;

	default:
		echo "unknown action\n";
}
PHP;

		return strtr($php, array(
			'{{FEEDS}}'       => self::FEEDS,
			'{{FIXTURE_DIR}}' => self::FIXTURE_DIR,
		));
	}
}
