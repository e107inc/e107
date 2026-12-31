<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2019 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */


class e_fileTest extends \Test\Unit
{
	use \Test\ScratchFiles;

	/** @var e_file  */
	protected $fl;
	protected $exploitFile = '';
	protected $filetypesFile = '';

	protected function _before()
	{
		try
		{
			$this->fl = $this->make('e_file');
		}
		catch (Exception $e)
		{
			self::fail($e->getMessage());
		}

		$this->exploitFile = e_TEMP."test_exploit_file.jpg";

		$content = "<?php echo 'This file could be dangerous.'; ?>";

		file_put_contents($this->exploitFile,$content);

		$this->filetypesFile = e_SYSTEM."filetypes.xml";

		$content = '<?xml version="1.0" encoding="utf-8"?>
						<e107Filetypes>
							<class name="253" type="zip,gz,jpg,jpeg,png,gif,xml,pdf" maxupload="2M" />
							<class name="admin" type="zip,gz,jpg,jpeg,png,gif,xml,pdf" maxupload="4M" />
							<class name="main" type="zip,gz,jpg,jpeg,png,gif,webp,xml,pdf,mov" maxupload="5M" />
						</e107Filetypes>';

		file_put_contents($this->filetypesFile, $content);

	}

	protected function _after()
	{
		unlink($this->exploitFile);
		unlink($this->filetypesFile);
		$this->removeScratch();
	}


	public function testIsClean()
	{

		$isCleanTest = array(
			array('path'=>$this->exploitFile,                       'expected' => false), // suspicious
			array('path'=>e_SYSTEM."filetypes.xml",                 'expected' => true), // okay
			array('path'=>e_PLUGIN."gallery/images/butterfly.jpg",  'expected' => true), // okay
		);

		foreach($isCleanTest as $file)
		{
			$actual = $this->fl->isClean($file['path'], $file['path']);
			self::assertEquals($file['expected'],$actual, "isClean() failed on {$file['path']} with error code: ".$this->fl->getErrorCode());
		}

	}

	public function testGetAllowedFileTypes()
	{


		$tests = array(
			e_UC_MEMBER => array (
				'zip' => 2097152, // 2M in bytes
				'gz' => 2097152,
				'jpg' => 2097152,
				'jpeg' => 2097152,
				'png' => 2097152,
				'gif' => 2097152,
				'xml' => 2097152,
				'pdf' => 2097152,
			),
			e_UC_ADMIN => array (
				  'zip' => 4194304,
				  'gz' => 4194304,
				  'jpg' => 4194304,
				  'jpeg' => 4194304,
				  'png' => 4194304,
				  'gif' => 4194304,
				  'xml' => 4194304,
				  'pdf' => 4194304,
				),
			e_UC_MAINADMIN => array (
				  'zip' => 5242880,
				  'gz' => 5242880,
				  'jpg' => 5242880,
				  'jpeg' => 5242880,
				  'png' => 5242880,
				  'gif' => 5242880,
				  'webp' => 5242880,
				  'xml' => 5242880,
				  'pdf' => 5242880,
				  'mov' => 5242880,
				),
		);

		foreach($tests as $class => $expected)
		{
			$actual = $this->fl->getAllowedFileTypes($class);

			if(empty($expected))
			{
				var_export($actual);
				continue;
			}

			self::assertSame($expected,$actual);
		}

	}


	public function testGetMime()
	{
		$test = array(
			array('path'=> 'somefile',                              'expected' => false), // no extension
			array('path'=> 'somefile.bla',                          'expected' => 'application/octet-stream'), // unknown
			array('path'=> "{e_PLUGIN}filetypes.xml",               'expected' => 'application/xml'),
			array('path'=> "gallery/images/butterfly.jpg",          'expected' => 'image/jpeg'),
			array('path'=> "image.webp",                            'expected' => 'image/webp'),
		);

		foreach($test as $var)
		{
			$actual = $this->fl->getMime($var['path']);

			self::assertSame($var['expected'], $actual);
		}
	}

	public function testIsAllowedType()
	{

		$isAllowedTest = array(
			array('path'=> 'somefile.bla',                          'expected' => false), // suspicious
			array('path'=> 'somefile.php',                          'expected' => false), // suspicious
			array('path'=> 'somefile.exe',                          'expected' => false), // suspicious
			array('path'=> e_SYSTEM."filetypes.xml",                 'expected' => true), // permitted
			array('path'=> e_PLUGIN."gallery/images/butterfly.jpg",  'expected' => true), // permitted
			array('path'=> 'http://127.0.0.1:8070/file.svg',        'expected'=>false), // not permitted
			array('path'=> 'http://127.0.0.1:8070/butterfly.jpg',   'expected'=>false), // not permitted
			array('path'=> 'http://localhost:8070/file.svg',        'expected'=>false), // not permitted
			array('path'=> 'http://localhost:8070/butterfly.jpg',   'expected'=>false), // not permitted
			array('path'=> 'http://domain.com:8070/file.svg',        'expected'=>false), // suspicious
			array('path'=> 'http://domain.com:8070/butterfly.jpg',   'expected'=>true), // permitted
			array('path'=> 'http://127.0.0.1/bla.php',              'expected'=>false), // suspicious
			array('path'=> 'http://127.0.0.1/bla.php?butterfly.jpg',   'expected'=>false), // suspicious

		);

		foreach($isAllowedTest as $file)
		{
			$actual = $this->fl->isAllowedType($file['path']);
			self::assertEquals($file['expected'],$actual, "isAllowedType() failed on: ".$file['path']);
		}

	}
	/**
	 * Traversal out of the downloads directory must not resolve, however the
	 * separators are spelled. The dot-padded form is the one that never
	 * contained the literal `../../` the QUERY_STRING filter looks for, which
	 * is why containment, not the filter, is the boundary.
	 *
	 * Ref: GHSA-87hm-vh32-7c3r.
	 */
	public function testResolveSendPathRejectsTraversal()
	{
		$payloads = array(
			'../../../e107_config.php',
			'.././.././../e107_config.php',
			'../../../class2.php',
			'..\\..\\..\\e107_config.php',
			'sub/../../../../e107_config.php',
		);

		foreach($payloads as $payload)
		{
			self::assertFalse($this->fl->resolveSendPath(e_DOWNLOAD . $payload),
				"resolveSendPath() must reject traversal payload: " . $payload);
		}
	}

	public function testFindSendRootNamesTheDeepestRootThatHoldsTheFile()
	{
		$outer = $this->makeScratchDir('send_root');
		$inner = $this->makeScratchDir('inner', $outer);
		$file = $this->writeScratchFile($inner.'file.txt', 'x');
		$deepest = realpath($inner).DIRECTORY_SEPARATOR;

		self::assertSame($deepest, $this->fl->findSendRoot($file, array($outer, $inner)));
		self::assertSame($deepest, $this->fl->findSendRoot($file, array($inner, $outer)));
	}

	public function testFindSendRootRefusesAPathThatClimbsOutOfEveryRoot()
	{
		$outer = $this->makeScratchDir('send_root');
		$inner = $this->makeScratchDir('inner', $outer);
		$this->writeScratchFile($outer.'outside.txt', 'x');

		self::assertFalse($this->fl->findSendRoot($inner.'../outside.txt', array($inner)));
	}

	/**
	 * Files that exist but sit outside every permitted root.
	 *
	 * Ref: GHSA-87hm-vh32-7c3r.
	 */
	public function testResolveSendPathRejectsPathsOutsideRoots()
	{
		self::assertFalse($this->fl->resolveSendPath('/etc/passwd'));
		self::assertFalse($this->fl->resolveSendPath(e_ROOT . 'class2.php'));
		self::assertFalse($this->fl->resolveSendPath(e_PLUGIN . 'download/request.php'));
	}

	/**
	 * A NUL byte must be rejected before realpath() sees it: PHP 8 raises a
	 * ValueError there, which would turn an unauthenticated request into a
	 * fatal. PHP 5.6/7 return NULL rather than false, so the guard cannot be a
	 * `=== false` test either.
	 *
	 * Ref: GHSA-87hm-vh32-7c3r.
	 */
	public function testResolveSendPathRejectsNullByteWithoutFatal()
	{
		self::assertFalse($this->fl->resolveSendPath(e_SYSTEM . "filetypes.xml\0.jpg"));
		self::assertFalse($this->fl->resolveSendPath("\0"));
	}

	/**
	 * Stream wrappers never survive realpath(), and must not be served.
	 *
	 * Ref: GHSA-87hm-vh32-7c3r.
	 */
	public function testResolveSendPathRejectsStreamWrappers()
	{
		self::assertFalse($this->fl->resolveSendPath('php://filter/read=convert.base64-encode/resource=' . e_ROOT . 'class2.php'));
		self::assertFalse($this->fl->resolveSendPath('phar://' . e_SYSTEM . 'nope.phar/x'));
		self::assertFalse($this->fl->resolveSendPath('data://text/plain;base64,SGVsbG8='));
	}

	/**
	 * Empty and non-string input must return false rather than raising.
	 *
	 * Ref: GHSA-87hm-vh32-7c3r.
	 */
	public function testResolveSendPathRejectsEmptyInput()
	{
		self::assertFalse($this->fl->resolveSendPath(''));
		self::assertFalse($this->fl->resolveSendPath(null));
		self::assertFalse($this->fl->resolveSendPath(array()));
		self::assertFalse($this->fl->resolveSendPath(e_MEDIA), 'a directory is not a file to send');
	}

	/**
	 * A sibling directory sharing a root's name prefix must not pass. This is
	 * what the old strpos()-anywhere test got wrong.
	 *
	 * Ref: GHSA-87hm-vh32-7c3r.
	 */
	public function testResolveSendPathRejectsSiblingPrefix()
	{
		$sibling = rtrim(e_SYSTEM, '/\\') . '_sibling';
		@mkdir($sibling, 0755, true);
		$file = $sibling . '/secret.txt';
		file_put_contents($file, 'nope');

		try
		{
			self::assertFalse($this->fl->resolveSendPath($file),
				'a directory that merely shares a prefix with a root must not pass');
		}
		catch (Exception $e)
		{
			@unlink($file);
			@rmdir($sibling);
			throw $e;
		}

		@unlink($file);
		@rmdir($sibling);
	}

	/**
	 * Legitimate files inside the permitted roots must still be served: this is
	 * the backwards-compatibility guard, since the old check never actually
	 * enforced anything on a default install.
	 *
	 * Ref: GHSA-87hm-vh32-7c3r.
	 */
	public function testResolveSendPathAcceptsPermittedRoots()
	{
		$expected = realpath($this->filetypesFile);
		self::assertSame($expected, $this->fl->resolveSendPath($this->filetypesFile),
			'a file under e_SYSTEM must still be sendable');

		$mediaFile = e_MEDIA . 'ghsa87hm_probe.txt';
		file_put_contents($mediaFile, 'ok');
		$actual = $this->fl->resolveSendPath($mediaFile);
		@unlink($mediaFile);

		self::assertSame(realpath(e_MEDIA) . DIRECTORY_SEPARATOR . 'ghsa87hm_probe.txt', $actual,
			'a file under e_MEDIA must still be sendable');
	}

	/**
	 * An explicit roots list replaces the defaults, so a caller handling
	 * untrusted input can pin itself to one directory.
	 *
	 * Ref: GHSA-87hm-vh32-7c3r.
	 */
	public function testResolveSendPathNarrowsToSuppliedRoots()
	{
		self::assertFalse($this->fl->resolveSendPath($this->filetypesFile, array(e_DOWNLOAD)),
			'an e_SYSTEM file must not pass when the caller pinned itself to e_DOWNLOAD');

		self::assertSame(realpath($this->filetypesFile),
			$this->fl->resolveSendPath($this->filetypesFile, array(e_SYSTEM)));
	}

	/**
	 * Widening to e_ROOT is what keeps {e_PLUGIN} and {e_THEME} media rows
	 * downloadable through request.php, and must still refuse to leave the
	 * installation.
	 *
	 * Ref: GHSA-87hm-vh32-7c3r.
	 */
	public function testResolveSendPathHonoursRootWidening()
	{
		$pluginFile = e_PLUGIN . 'download/request.php';
		self::assertSame(realpath($pluginFile), $this->fl->resolveSendPath($pluginFile, array(e_ROOT)));
		self::assertFalse($this->fl->resolveSendPath('/etc/passwd', array(e_ROOT)));
	}

	/**
	 * Root lists that cannot be resolved must fail closed rather than letting
	 * everything through, which is exactly how the original check failed.
	 *
	 * Ref: GHSA-87hm-vh32-7c3r.
	 */
	public function testResolveSendPathFailsClosedOnUnusableRoots()
	{
		self::assertFalse($this->fl->resolveSendPath($this->filetypesFile, array()));
		self::assertFalse($this->fl->resolveSendPath($this->filetypesFile, array('/definitely/not/here/')));
		self::assertFalse($this->fl->resolveSendPath($this->filetypesFile, array(false, null, '')));
	}

	/**
	 * A trailing separator on a supplied root must not change the outcome.
	 *
	 * Ref: GHSA-87hm-vh32-7c3r.
	 */
	public function testResolveSendPathIgnoresTrailingSeparatorOnRoots()
	{
		$with = $this->fl->resolveSendPath($this->filetypesFile, array(rtrim(e_SYSTEM, '/\\') . '/'));
		$without = $this->fl->resolveSendPath($this->filetypesFile, array(rtrim(e_SYSTEM, '/\\')));

		self::assertSame($with, $without);
		self::assertSame(realpath($this->filetypesFile), $with);
	}

	/**
	 * Names the download plugin may look up. Traversal, absolute paths, NUL
	 * bytes and {e_XXX} constants are refused; ordinary file names, including
	 * ones with dots inside a component, are not.
	 *
	 * Ref: GHSA-87hm-vh32-7c3r.
	 */
	public function testIsSafeRelativePath()
	{
		$reject = array(
			'../e107_config.php',
			'.././.././../e107_config.php',
			'..%2f..%2fe107_config.php',
			'%2e%2e%2fe107_config.php',
			'a/../../b',
			'..\\..\\e107_config.php',
			'/etc/passwd',
			'\\\\server\\share\\x',
			'C:\\windows\\win.ini',
			"x\0.zip",
			'{e_BASE}e107_config.php',
			'{e_MEDIA_FILE}x.zip',
			'',
			null,
		);

		foreach($reject as $path)
		{
			self::assertFalse(e_file::isSafeRelativePath($path),
				"isSafeRelativePath() must reject: " . var_export($path, true));
		}

		$accept = array(
			'myfile.zip',
			'sub/dir/myfile.zip',
			'2026-07/foo.tar.gz',
			'pub_file.zip',
			'my..file.zip',
			'.hidden.zip',
			'..file.zip',
		);

		foreach($accept as $path)
		{
			self::assertTrue(e_file::isSafeRelativePath($path),
				"isSafeRelativePath() must accept: " . $path);
		}
	}

	/**
	 * A front page or a route runs a file only when its path, as written, names a .php file in the site outside the folders its caller says hold no code, so a plugin folder linked in from elsewhere still runs.
	 */
	public function testIsSitePhpFile()
	{
		$root = '/srv/site/';
		$codeless = array('e107_media/', 'e107_system/');

		$accept = array(
			'news.php',
			'./news.php',
			'././news.php',
			'.//news.php',
			'e107_plugins/forum/forum.php',
			'./e107_plugins/forum/forum.php',
			'e107_plugins/a_folder_linked_from_elsewhere/entry.php',
			$root.'news.php',
			$root.'e107_plugins/forum/forum.php',
		);

		foreach($accept as $path)
		{
			self::assertTrue(e_file::isSitePhpFile($path, $root, $codeless), 'isSitePhpFile() must accept: '.$path);
		}

		$refuse = array(
			'README.md',
			'news.php.txt',
			'../x.php',
			'./../x.php',
			'e107_plugins/../../x.php',
			'phar://e107_media/x.zip/a.php',
			'phar:///tmp/x.zip/e107_plugins/forum/forum.php',
			'/etc/x.php',
			'/srv/other/news.php',
			'C:/x.php',
			'C:x.php',
			'e107_media/abc/x.php',
			'E107_MEDIA/abc/x.php',
			'e107_media//abc/x.php',
			'e107_media/./abc/x.php',
			'./e107_media/abc/x.php',
			'e107_system/abc/x.php',
			$root.'e107_media/abc/x.php',
			"news.php\n",
			'news.php ',
			'a\\b.php',
			'x.php:y',
			'{e_PLUGIN}forum/forum.php',
			'',
			null,
		);

		foreach($refuse as $path)
		{
			self::assertFalse(e_file::isSitePhpFile($path, $root, $codeless), 'isSitePhpFile() must refuse: '.var_export($path, true));
		}
	}

	/**
	 * The rule reads the site's folder and the folders that hold no code from its caller alone.
	 */
	public function testIsSitePhpFileTakesTheSiteAndItsCodelessFoldersFromItsCaller()
	{
		self::assertTrue(e_file::isSitePhpFile('e107_media/abc/x.php', '/srv/site/'), 'with no folder named as holding no code, a media path is the caller\'s to refuse');
		self::assertFalse(e_file::isSitePhpFile('news.php', '/srv/site/', array('')), 'an empty folder name must refuse every path');
		self::assertFalse(e_file::isSitePhpFile(e_ROOT.'news.php', '/srv/site/'), 'a path from another site\'s folder is absolute here');
		self::assertTrue(e_file::isSitePhpFile(e_ROOT.'news.php', e_ROOT), 'a path from the given site\'s folder qualifies');
		self::assertTrue(e_file::isSitePhpFile('news.php', ''), 'a relative path needs no site folder');
		self::assertFalse(e_file::isSitePhpFile('/srv/site-old/x.php', '/srv/site'), 'a folder beside the site\'s, whose name starts with it, is outside the site');
		self::assertTrue(e_file::isSitePhpFile('/srv/site/news.php', '/srv/site'), 'a site folder given without its closing slash still holds its files');
	}

	/**
	 * Ref: GHSA-87hm-vh32-7c3r.
	 */
	public function testIsAbsolutePath()
	{
		self::assertTrue(e_file::isAbsolutePath('/home/account/files'));
		self::assertTrue(e_file::isAbsolutePath('\\\\server\\share\\x'));
		self::assertTrue(e_file::isAbsolutePath('C:\\xampp\\htdocs'));
		self::assertTrue(e_file::isAbsolutePath('c:/xampp/htdocs'));

		self::assertFalse(e_file::isAbsolutePath('e107_media/files/'));
		self::assertFalse(e_file::isAbsolutePath('../e107_media/'));
		self::assertFalse(e_file::isAbsolutePath(''));
		self::assertFalse(e_file::isAbsolutePath(null));
	}

	/**
	 * The guard files land, and an administrator who has widened or narrowed
	 * the rule by hand keeps their version.
	 */
	public function testProtectDirectory()
	{
		$dir = e_TEMP . 'test_protect_directory_' . uniqid() . '/';

		self::assertFalse($this->fl->protectDirectory($dir),
			'A directory that is not there must not be created');
		self::assertFalse(is_dir($dir), 'protectDirectory() must not create the directory it was asked to guard');

		self::assertFalse($this->fl->protectDirectory(''));

		mkdir($dir);

		try
		{
			self::assertTrue($this->fl->protectDirectory(rtrim($dir, '/')),
				'A path without a trailing separator is the same directory');

			self::assertFileExists($dir . '.htaccess');
			self::assertFileExists($dir . 'index.html');
			self::assertSame('', file_get_contents($dir . 'index.html'));

			$rule = file_get_contents($dir . '.htaccess');
			self::assertStringContainsString('RedirectMatch 403', $rule);
			self::assertStringContainsString('Deny from all', $rule);
			self::assertSame(array('mod_authz_core.c', '!mod_alias.c', '!mod_rewrite.c', '!mod_access_compat.c'), $this->conditionsOf('Require all denied', $rule),
				'Only an Apache 2.4 with none of these three modules may be asked for an AllowOverride class that e107.htaccess does not need');

			file_put_contents($dir . '.htaccess', 'an administrator wrote this');

			self::assertTrue($this->fl->protectDirectory($dir));
			self::assertSame('an administrator wrote this', file_get_contents($dir . '.htaccess'),
				'An existing guard file must be left alone');
		}
		finally
		{
			@unlink($dir . '.htaccess');
			@unlink($dir . 'index.html');
			@rmdir($dir);
		}
	}

	/**
	 * The rule e107_media carries, and the promise that it is not the deny rule
	 * above it.
	 *
	 * e107_media is public: avatars, site images and every {e_MEDIA_IMAGE} URL a
	 * theme emits are fetched straight off the web server. A rule here that
	 * refused a request for an image would take every e107 site down, so what
	 * this asserts about the contents is as much about what is absent as what
	 * is present.
	 */
	public function testBlockScriptExecution()
	{
		$dir = e_TEMP . 'test_block_execution_' . uniqid() . '/';

		self::assertFalse($this->fl->blockScriptExecution($dir),
			'A directory that is not there must not be created');
		self::assertDirectoryDoesNotExist($dir);

		self::assertFalse($this->fl->blockScriptExecution(''));

		mkdir($dir);

		try
		{
			self::assertTrue($this->fl->blockScriptExecution(rtrim($dir, '/')),
				'A path without a trailing separator is the same directory');

			$rule = file_get_contents($dir . '.htaccess');

			self::assertStringContainsString('SetHandler none', $rule);
			self::assertStringContainsString('RemoveHandler', $rule);
			self::assertStringContainsString('phar|php|php[0-9]', $rule,
				'The refusal has to name the extensions a server hands to an interpreter');

			self::assertLessThan(strpos($rule, '</FilesMatch>'), strpos($rule, 'SetHandler none'),
				'The handler is dropped inside the FilesMatch block, not at directory scope');
			self::assertStringContainsString('RedirectMatch 403 "(?i)\.(phar|', $rule,
				'The refusal names the same extensions and nothing else');

			foreach(array('Require ', 'Deny from', 'Order ', 'php_flag', 'php_value', 'Options ') as $directive)
			{
				self::assertDoesNotMatchRegularExpression('/^\s*' . preg_quote($directive, '/') . '/m', $rule,
					$directive . ' is not AllowOverride FileInfo, and a directive the host '
					. 'does not permit answers 500 for the whole tree');
			}

			self::assertFileDoesNotExist($dir . 'index.html',
				'A listing guard is protectDirectory()\'s job, not this one\'s');

			self::assertTrue($this->fl->blockScriptExecution($dir));
			self::assertSame($rule, file_get_contents($dir . '.htaccess'),
				'A rule already written is not written again');

			file_put_contents($dir . '.htaccess', "Options -Indexes\n");

			self::assertTrue($this->fl->blockScriptExecution($dir));

			$merged = file_get_contents($dir . '.htaccess');

			self::assertStringStartsWith("Options -Indexes\n", $merged,
				'What the directory already held must survive');
			self::assertStringContainsString('SetHandler none', $merged,
				'A foreign .htaccess must not mean the tree goes unprotected');

			@unlink($dir . '.htaccess');
			mkdir($dir . '.htaccess');

			self::assertFalse($this->fl->blockScriptExecution($dir),
				'A rule that could not be written is reported, not warned about');

			@rmdir($dir . '.htaccess');
		}
		finally
		{
			@unlink($dir . '.htaccess');
			@rmdir($dir);
		}
	}

			public function testFile_size_encode()
			{
				$arr = array(
					'1&nbsp;kB'   => 1024,
					'2&nbsp;kB'   => 2048,
					'1&nbsp;MB'   => 1048576,
					'1&nbsp;GB'   => 1073741824,
					'1&nbsp;TB'   => 1099511627776,
				);

				foreach($arr as $expected => $bytes)
				{
					$result = $this->fl->file_size_encode($bytes);
					self::assertSame($expected, $result);

				}

			}
			public function testGet_dirs()
			{
				$actual = $this->fl->get_dirs(e_LANGUAGEDIR);
				$expected = array (  0 => 'English' );
				self::assertSame($expected, $actual);
			}
	public function testFile_size_decode()
	{
		$arr = array(
			'1024'  => 1024,
			'2kb'   => 2048,
			'1KB'   => 1024,
			'1M'    => 1048576,
			'1G'    => 1073741824,
			'1Gb'   => 1073741824,
			'1TB'   => 1099511627776,
		);

		foreach($arr as $key => $expected)
		{
			$actual = $this->fl->file_size_decode($key);
			self::assertEquals($expected,$actual, $key." does not equal ".$expected." bytes");
		}

	}

	public function testZip()
	{
	    // Arrange
	    $sourcePath = [
	        e_IMAGE.'logo.png',
	         e_IMAGE.'logoHD.png',
	    ];

	    $destinationPath = e_TEMP."testZip.zip";

	    $result = $this->fl->zip($sourcePath, $destinationPath, ['remove_path'=>e_IMAGE]);

	    self::assertNotEmpty($result);
	    self::assertFileExists($destinationPath);

		$expected = [
		  0 => 'logo.png',
		  1 => 'logoHD.png',
		];

	    $contents = self::readZipFile($destinationPath);
		self::assertSame($expected, $contents);


		// Test directory path.
		 $destinationPath = e_TEMP."testZip2.zip";

		 $data = array();
		 $data[] = e_TEMP;
		 $result = $this->fl->zip($data , $destinationPath, ['remove_path'=>e_IMAGE]);
		 $contents = self::readZipFile($destinationPath);
		 self::assertNotEmpty($contents);

	}


	public function testZipThatCannotBeWrittenIsAFailure()
	{
		$destinationPath = e_TEMP."no-such-folder/testZip.zip";

		self::assertFalse(@$this->fl->zip([e_IMAGE.'logo.png'], $destinationPath, ['remove_path'=>e_IMAGE]));
		self::assertFalse(file_exists($destinationPath));
		self::assertStringContainsString($destinationPath, $this->fl->getErrorMessage());
	}

	public function testZipOfNothingThatExistsIsAFailure()
	{
		self::assertFalse($this->fl->zip([e_IMAGE.'no-such-picture.png'], e_TEMP."testZipNothing.zip", ['remove_path'=>e_IMAGE]));
	}

	public function testZipIsNotWrittenWithoutAFileThatCannotBeRead()
	{
		$zipped = $this->zipWithClosed('b.txt', 0);

		self::assertFalse($zipped['result']);
		self::assertFalse($zipped['names']);
		self::assertStringEndsWith('/b.txt', $zipped['error']);
	}

	/**
	 * @dataProvider closedFolders
	 * @param int $mode
	 * @param string[] $unread what the message has to name
	 */
	public function testZipLeavesOutAFolderThatCannotBeRead($mode, array $unread)
	{
		$zipped = $this->zipWithClosed('closed', $mode);

		self::assertNotFalse($zipped['result']);
		self::assertSame(array('a.txt', 'b.txt', 'closed/'), $zipped['names']);

		foreach($unread as $path)
		{
			self::assertStringContainsString($path, $zipped['error']);
		}
	}

	public function closedFolders()
	{
		return array(
			'one that cannot be opened'   => array(0, array('/closed')),
			'one that can only be listed' => array(0444, array('/closed/c.txt', '/closed/d.txt')),
		);
	}

	/**
	 * Zips three entries of a folder in a child that has given up root, which reads everything.
	 *
	 * @param string $closed the entry whose mode changes
	 * @param int $mode
	 * @return array what zip() answered, the names in the archive and the error
	 */
	private function zipWithClosed($closed, $mode)
	{
		$folder = $this->makeScratchDir('zip', e_TEMP);
		mkdir($folder.'closed');
		mkdir($folder.'out');
		chmod($folder, 0755);
		chmod($folder.'out', 0777);

		foreach(['a.txt', 'b.txt', 'closed/c.txt', 'closed/d.txt'] as $file)
		{
			file_put_contents($folder.$file, $file);
		}

		chmod($folder.$closed, $mode);

		list($output,) = $this->runInBootedCli('if(posix_getuid() === 0) { posix_setuid(65534); } $file = e107::getFile(); $folder = '.var_export($folder, true).'; '
			.'$result = $file->zip(array($folder."a.txt", $folder."b.txt", $folder."closed"), $folder."out/made.zip", array("remove_path" => $folder)); '
			.'echo PHP_EOL."ZIPPED:".json_encode(array("result" => $result, "error" => $file->getErrorMessage())).PHP_EOL;');
		chmod($folder.$closed, 0777);

		$names = file_exists($folder.'out/made.zip') ? self::readZipFile($folder.'out/made.zip') : false;

		return array('names' => $names) + self::reportedAfter($output, 'ZIPPED:', 'the child');
	}

	public function testGetFileInfo()
	{
		$tests = array(
			0   => array(
				'input'     => "e107_web/lib/font-awesome/4.7.0/fonts/fontawesome-webfont.svg",
				'imgchk'    => false,
				'expected'  => ['mime'=>'image/svg+xml']
			),
			1   => array(
				'input'     => "e107_plugins/gallery/images/horse.jpg",
				'imgchk'    => true,
				'expected'  => ['mime'=>'image/jpeg', 'img-width'=>1500, 'img-height'=>1000]
				),
			2   => array(
				'input'     => "e107_tests/tests/_data/fileTest/corrupted_image.webp",
				'imgchk'    => false,
				'expected'  => ['mime' => false]
				),
			3   => array(
				'input'     => "none-existent-file.png",
				'imgchk'    => false,
				'expected'  => ['mime' => false]
				),
		);

		foreach($tests as $item)
		{
			$path = APP_PATH.'/'.$item['input'];
			$ret = $this->fl->getFileInfo($path);

			if($ret === false)
			{
				$ret = array('mime'=>false);
			}


			self::assertEquals($item['expected']['mime'], $ret['mime']);

			if($item['imgchk'])
			{
				self::assertEquals($item['expected']['img-width'], $ret['img-width']);
				self::assertEquals($item['expected']['img-height'], $ret['img-height']);
			}
		}

	}
			public function testGetFileExtension()
			{
				$test = array(
				'application/ecmascript'                                                    => '.es',
				'application/epub+zip'                                                      => '.epub',
				'application/java-archive'                                                  => '.jar',
				'application/javascript'                                                    => '.js',
				'application/json'                                                          => '.json',
				'application/msword'                                                        => '.doc',
				'application/octet-stream'                                                  => '.bin',
				'application/ogg'                                                           => '.ogx',
				'application/pdf'                                                           => '.pdf',
				'application/rtf'                                                           => '.rtf',
				'application/typescript'                                                    => '.ts',
				'application/vnd.amazon.ebook'                                              => '.azw',
				'application/vnd.apple.installer+xml'                                       => '.mpkg',
				'application/vnd.mozilla.xul+xml'                                           => '.xul',
				'application/vnd.ms-excel'                                                  => '.xls',
				'application/vnd.ms-fontobject'                                             => '.eot',
				'application/vnd.ms-powerpoint'                                             => '.ppt',
				'application/vnd.oasis.opendocument.presentation'                           => '.odp',
				'application/vnd.oasis.opendocument.spreadsheet'                            => '.ods',
				'application/vnd.oasis.opendocument.text'                                   => '.odt',
				'application/vnd.openxmlformats-officedocument.presentationml.presentation' => '.pptx',
				'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'         => '.xlsx',
				'application/vnd.openxmlformats-officedocument.wordprocessingml.document'   => '.docx',
				'application/vnd.visio'                                                     => '.vsd',
				'application/x-7z-compressed'                                               => '.7z',
				'application/x-abiword'                                                     => '.abw',
				'application/x-bzip'                                                        => '.bz',
				'application/x-bzip2'                                                       => '.bz2',
				'application/x-csh'                                                         => '.csh',
				'application/x-rar-compressed'                                              => '.rar',
				'application/x-sh'                                                          => '.sh',
				'application/x-shockwave-flash'                                             => '.swf',
				'application/x-tar'                                                         => '.tar',
				'application/xhtml+xml'                                                     => '.xhtml',
				'application/xml'                                                           => '.xml',
				'application/zip'                                                           => '.zip',
				'audio/aac'                                                                 => '.aac',
				'audio/midi'                                                                => '.midi',
				'audio/mpeg'                                                                => '.mp3',
				'audio/ogg'                                                                 => '.oga',
				'audio/wav'                                                                 => '.wav',
				'audio/webm'                                                                => '.weba',
				'font/otf'                                                                  => '.otf',
				'font/ttf'                                                                  => '.ttf',
				'font/woff'                                                                 => '.woff',
				'font/woff2'                                                                => '.woff2',
				'image/bmp'                                                                 => '.bmp',
				'image/gif'                                                                 => '.gif',
				'image/jpeg'                                                                => '.jpg',
				'image/png'                                                                 => '.png',
				'image/svg+xml'                                                             => '.svg',
				'image/tiff'                                                                => '.tiff',
				'image/webp'                                                                => '.webp',
				'image/x-icon'                                                              => '.ico',
				'text/calendar'                                                             => '.ics',
				'text/css'                                                                  => '.css',
				'text/csv'                                                                  => '.csv',
				'text/html'                                                                 => '.html',
				'text/plain'                                                                => '.txt',
				'video/mp4'                                                                 => '.mp4',
				'video/mpeg'                                                                => '.mpeg',
				'video/ogg'                                                                 => '.ogv',
				'video/webm'                                                                => '.webm',
				'video/x-msvideo'                                                           => '.avi',
				);

				foreach($test as $mime=>$ext)
				{
					$actual = $this->fl->getFileExtension($mime);

					self::assertSame($ext, $actual);
				}	
			}
			public function testGet_files()
			{
				$reject = array('style.*');
				$result = $this->fl->get_files(e_THEME."voux/", "\.php|\.css|\.xml|preview\.jpg|preview\.png", $reject, 1);

				$files = array();
				foreach($result as $f)
				{
					$files[] = $f['fname'];
				}

	     		self::assertContains('install.xml', $files); // 1 level deep.
	     		self::assertContains('theme.php', $files);
	     		self::assertContains('theme.xml', $files);
				self::assertNotContains('style.css', $files);


				// test folder with ony a folder inside. (no files)
				$publicFilter = array('_FT', '^thumbs\.db$','^Thumbs\.db$','.*\._$','^\.htaccess$','^\.cvsignore$','^\.ftpquota$','^index\.html$','^null\.txt$','\.bak$','^\.tmp'); // Default file filter (regex format)
				$result = $this->fl->get_files(e_DOCS,'',$publicFilter);
				$expected = array();

				self::assertSame($expected, $result);

			}

			/**
			 * The standard filter skips names that start with .tmp, and not a name that merely has tmp after its first character.
			 */
			public function testTheStandardFilterSkipsOnlyNamesStartingWithDotTmp()
			{
				$dir = e_TEMP . 'test_get_files_tmp_' . uniqid() . '/';
				$names = array('stmp.jpg', '_tmp.png', '.tmp1234', 'photo.jpg');
				mkdir($dir);

				try
				{
					foreach($names as $name)
					{
						touch($dir . $name);
					}

					$fl = new e_file();
					$fl->setMode('fname');
					$found = $fl->get_files($dir);
					sort($found);

					self::assertSame(array('_tmp.png', 'photo.jpg', 'stmp.jpg'), $found);
				}
				finally
				{
					foreach($names as $name)
					{
						@unlink($dir . $name);
					}
					@rmdir($dir);
				}
			}

			private static function readZipFile($filePath)
			{
			    $zip = new ZipArchive;
				$ret = [];

			    if ($zip->open($filePath) === true)
			    {
			        for($i = 0; $i < $zip->numFiles; $i++)
			        {
			            $ret[] = $zip->getNameIndex($i);

			        }

			        $zip->close();
			    }
			    else
			    {
			        return false;
			    }

			    return $ret;
			}

	public function testUnzipGithubArchive()
	{
		$prefix = 'e107-master';
		$fake_e107_files = [
			'desired' => [
				'/index.php',
				'/e107_admin/index.html',
				'/e107_core/index.html',
				'/e107_docs/index.html',
				'/e107_handlers/index.html',
				'/e107_images/index.html',
				'/e107_languages/index.html',
				'/e107_media/index.html',
				'/e107_plugins/index.html',
				'/e107_system/index.html',
				'/e107_themes/index.html',
				'/e107_web/index.html',
			],
			'undesired' => [
				'/.github/codecov.yml',
				'/e107_tests/index.php',
				'/.codeclimate.yml',
				'/.editorconfig',
				'/.gitignore',
				'/.gitmodules',
				'/CONTRIBUTING.md',
				'/LICENSE',
				'/README.md',
				'/composer.json',
				'/composer.lock',
				'/install.php',
				'/favicon.ico',
			]
		];

		$src_dest_map = array(
			'/e107_admin/'       => '/'.e107::getFolder('ADMIN'),
			'/e107_core/'        => '/'.e107::getFolder('CORE'),
			'/e107_docs/'        => '/'.e107::getFolder('DOCS'),
			'/e107_handlers/'    => '/'.e107::getFolder('HANDLERS'),
			'/e107_images/'      => '/'.e107::getFolder('IMAGES'),
			'/e107_languages/'   => '/'.e107::getFolder('LANGUAGES'),
			'/e107_media/'       => '/'.e107::getFolder('MEDIA'),
			'/e107_plugins/'     => '/'.e107::getFolder('PLUGINS'),
			'/e107_system/'      => '/'.e107::getFolder('SYSTEM'),
			'/e107_themes/'      => '/'.e107::getFolder('THEMES'),
			'/e107_web/'         => '/'.e107::getFolder('WEB'),
		);

		$requests = array();
		$e_file = $this->fakeDownload($this->githubArchive($prefix, array_merge($fake_e107_files['desired'], $fake_e107_files['undesired'])), $requests);
		$destination = $this->makeScratchDir('github-archive', e_TEMP);
		$results = $e_file->unzipGithubArchive('core', $destination);

		// One budget covers the whole transfer, and these archives run to tens
		// of megabytes, so the default asks for a sustained rate a home
		// connection does not always have. The download failing is answered
		// with a bare "Couldn't download .zip file".
		self::assertGreaterThan(40, $requests[0]['timeout'],
			"unzipGithubArchive() must ask getRemoteFile() for more than its default budget");

		self::assertEmpty($results['error'], "Errors not expected from Git remote update");
		$results['success'] = array_map(function($path)
		{
			$realpath = realpath($path);
			self::assertNotFalse($realpath,
				"File $path reported as successfully extracted but does not exist");
			return $realpath;
		}, $results['success']);
		foreach($fake_e107_files['desired'] as $desired_filename)
		{
			foreach ($src_dest_map as $src => $dest)
			{
				$desired_filename = preg_replace("/^".preg_quote($src, '/')."/", $dest, $desired_filename);
			}
			self::assertContains(realpath($destination.$desired_filename), $results['success'],
				"Desired file $desired_filename did not appear in file system");
		}
		foreach($fake_e107_files['undesired'] as $undesired_filename)
		{
			self::assertContains($prefix.$undesired_filename, $results['skipped'],
				"$undesired_filename was not skipped but should have been");
		}
	}

	public function testUnzipGithubArchiveInstallsALanguagePackFromTheFolderInTheArchive()
	{
		$requests = array();
		$e_file = $this->fakeDownload($this->githubArchive('Italian-v.2.3.2', array('/e107_languages/Italian/Italian.php')), $requests);
		$destination = $this->makeScratchDir('language-pack', e_TEMP);

		$results = $e_file->unzipGithubArchive('https://github.com/e107translations/Italian/archive/v.2.3.2.zip', $destination);

		self::assertEmpty($results['error']);
		self::assertFileExists($destination.e107::getFolder('LANGUAGES').'Italian/Italian.php');
	}

	public function testUnzipGithubArchiveLeavesWhatALanguagePackHoldsOutsideE107sFoldersOutOfTheSite()
	{
		$requests = array();
		$e_file = $this->fakeDownload($this->githubArchive('Spanish-2.3.1', array('/README.md', '/docs/notes.txt', '/e107_languages/Spanish/Spanish.php')), $requests);
		$destination = $this->makeScratchDir('language-pack', e_TEMP);

		$results = $e_file->unzipGithubArchive('https://github.com/e107translations/Spanish/archive/v2.3.1.zip', $destination);

		self::assertEmpty($results['error']);
		self::assertFileExists($destination.e107::getFolder('LANGUAGES').'Spanish/Spanish.php');
		self::assertFileDoesNotExist($destination.'README.md');
		self::assertFileDoesNotExist($destination.'docs/notes.txt');
		self::assertContains('Spanish-2.3.1/README.md', $results['skipped']);
		self::assertContains('Spanish-2.3.1/docs/notes.txt', $results['skipped']);
	}

	public function testUnzipGithubArchiveGivesAReasonForALanguagePackWithNothingToInstall()
	{
		$requests = array();
		$e_file = $this->fakeDownload($this->githubArchive('Ukranian-2.x', array('/README.md')), $requests);
		$destination = $this->makeScratchDir('language-pack', e_TEMP);

		self::assertFalse($e_file->unzipGithubArchive('https://github.com/e107translations/Ukranian/archive/v2.x.zip', $destination));
		self::assertNotEmpty($e_file->getErrorMessage());
		self::assertFileDoesNotExist($destination.'README.md');
	}

	public function testUnzipGithubArchiveGivesAReasonForAnArchiveItCannotExtract()
	{
		$requests = array();
		$e_file = $this->fakeDownload(function($path)
		{
			file_put_contents($path, 'This is not a zip archive.');
		}, $requests);

		self::assertFalse($e_file->unzipGithubArchive('core', $this->makeScratchDir('github-archive', e_TEMP)));
		self::assertNotEmpty($e_file->getErrorMessage());
	}

	/**
	 * @return array[]
	 */
	public function languagePackArchiveAddressProvider()
	{
		return array(
			'a tag address' => array('https://github.com/e107translations/Spanish/archive/refs/tags/v2.3.14.zip', 'Spanish-2.3.14', 'Spanish'),
			'a capital V'   => array('https://github.com/e107translations/Dutch/archive/V.2.3.13.zip', 'Dutch-V.2.3.13', 'Dutch'),
			'no v'          => array('https://github.com/e107translations/Spanish/archive/2.3.1.zip', 'Spanish-2.3.1', 'Spanish'),
		);
	}

	/**
	 * @dataProvider languagePackArchiveAddressProvider
	 * @param string $address
	 * @param string $folder
	 * @param string $language
	 */
	public function testUnzipGithubArchiveSavesALanguagePackDownloadUnderABareFileName($address, $folder, $language)
	{
		$requests = array();
		$e_file = $this->fakeDownload($this->githubArchive($folder, array('/e107_languages/'.$language.'/'.$language.'.php')), $requests);
		$destination = $this->makeScratchDir('language-pack', e_TEMP);

		$e_file->unzipGithubArchive($address, $destination);

		self::assertSame(basename($requests[0]['file']), $requests[0]['file']);
		self::assertFileExists($destination.e107::getFolder('LANGUAGES').$language.'/'.$language.'.php');
	}

	/**
	 * @return array[]
	 */
	public function addressNotOfALanguagePackArchiveProvider()
	{
		return array(
			'without TLS'         => array('http://github.com/e107translations/Spanish/archive/v2.3.1.zip'),
			'another host'        => array('https://example.test/e107translations/Spanish/archive/v2.3.1.zip'),
			'a release asset'     => array('https://github.com/e107translations/Spanish/releases/download/v2.3.1/Spanish.zip'),
			'with a query string' => array('https://github.com/e107translations/Spanish/archive/v2.3.1.zip?raw=true'),
		);
	}

	/**
	 * @dataProvider addressNotOfALanguagePackArchiveProvider
	 * @param string $address
	 */
	public function testUnzipGithubArchiveRefusesAnAddressNotOfALanguagePackArchive($address)
	{
		$requests = array();
		$e_file = $this->fakeDownload($this->githubArchive('Spanish-2.3.1', array('/e107_languages/Spanish/Spanish.php')), $requests);

		self::assertFalse($e_file->unzipGithubArchive($address, $this->makeScratchDir('language-pack', e_TEMP)));
		self::assertSame(array(), $requests);
		self::assertNotEmpty($e_file->getErrorMessage());
	}

	/**
	 * @param callable $write    writes the archive to the path it is given
	 * @param array[]  $requests gains the remote url, local file and timeout of each {@see e_file::getRemoteFile()} call
	 * @return e_file whose download fails, as the real one does, when the folder of its local file is missing
	 */
	private function fakeDownload($write, array &$requests)
	{
		return $this->make('e_file', array(
			'getRemoteFile' => function($remote_url, $local_file, $type = 'temp', $timeout = 40) use ($write, &$requests)
			{
				$requests[] = array('url' => $remote_url, 'file' => $local_file, 'timeout' => $timeout);

				if(!is_dir(dirname(e_TEMP.$local_file)))
				{
					return false;
				}

				call_user_func($write, e_TEMP.$local_file);

				return true;
			}
		));
	}

	/**
	 * @param string   $folder the folder GitHub puts the archive's files in
	 * @param string[] $files  paths under $folder, each starting with a slash
	 * @return callable writing a zip laid out as GitHub's are, each folder listed before what it holds
	 */
	private function githubArchive($folder, array $files)
	{
		return function($path) use ($folder, $files)
		{
			$entries = array($folder.'/' => null);

			foreach($files as $file)
			{
				for($dir = dirname($file); $dir !== '/'; $dir = dirname($dir))
				{
					$entries[$folder.$dir.'/'] = null;
				}

				$entries[$folder.$file] = $file;
			}

			ksort($entries, SORT_STRING);
			$archive = new ZipArchive();
			$archive->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

			foreach($entries as $name => $contents)
			{
				if($contents === null)
				{
					$archive->addEmptyDir(rtrim($name, '/'));
				}
				else
				{
					$archive->addFromString($name, $contents);
				}
			}

			$archive->close();
		};
	}

	/**
	 * Public addresses (real-world resolvable IPs and unbracketed/bracketed
	 * IPv6) should be allowed through `e_file::isUrlSafe()`.
	 *
	 * Ref: GHSA-92fr-7h4f-22pp.
	 */
	public function testIsUrlSafeAcceptsPublicAddresses()
	{
		self::assertTrue($this->fl->isUrlSafe('http://1.1.1.1/'));
		self::assertTrue($this->fl->isUrlSafe('https://8.8.8.8/'));
		self::assertTrue($this->fl->isUrlSafe('http://93.184.216.34/'));
		self::assertTrue($this->fl->isUrlSafe('http://[2606:4700:4700::1111]/'));
	}

	/**
	 * RFC 1918 ranges (10/8, 172.16/12, 192.168/16) are the canonical
	 * SSRF-pivot targets and must be rejected.
	 *
	 * Ref: GHSA-92fr-7h4f-22pp.
	 */
	public function testIsUrlSafeRejectsPrivateIPv4()
	{
		self::assertFalse($this->fl->isUrlSafe('http://10.0.0.1/'));
		self::assertFalse($this->fl->isUrlSafe('http://10.255.255.255/'));
		self::assertFalse($this->fl->isUrlSafe('http://172.16.0.1/'));
		self::assertFalse($this->fl->isUrlSafe('http://172.31.255.255/'));
		self::assertFalse($this->fl->isUrlSafe('http://192.168.0.1/'));
		self::assertFalse($this->fl->isUrlSafe('http://192.168.255.255/'));
	}

	/**
	 * Reserved/loopback/link-local/broadcast IPv4 ranges, including the
	 * AWS-style metadata endpoint at 169.254.169.254.
	 *
	 * Ref: GHSA-92fr-7h4f-22pp.
	 */
	public function testIsUrlSafeRejectsReservedIPv4()
	{
		self::assertFalse($this->fl->isUrlSafe('http://0.0.0.0/'));
		self::assertFalse($this->fl->isUrlSafe('http://127.0.0.1/'));
		self::assertFalse($this->fl->isUrlSafe('http://169.254.169.254/'));
		self::assertFalse($this->fl->isUrlSafe('http://255.255.255.255/'));
	}

	/**
	 * IPv6 loopback, ULA, link-local, and IPv4-mapped IPv6 forms must be
	 * rejected. The IPv4-mapped case (`::ffff:127.0.0.1`) is a common
	 * filter-evasion vector that PHP's FILTER_FLAG_NO_RES_RANGE catches.
	 *
	 * Ref: GHSA-92fr-7h4f-22pp.
	 */
	public function testIsUrlSafeRejectsReservedIPv6()
	{
		self::assertFalse($this->fl->isUrlSafe('http://[::1]/'));
		self::assertFalse($this->fl->isUrlSafe('http://[fc00::1]/'));
		self::assertFalse($this->fl->isUrlSafe('http://[fd00::dead:beef]/'));
		self::assertFalse($this->fl->isUrlSafe('http://[fe80::1]/'));
		self::assertFalse($this->fl->isUrlSafe('http://[::ffff:127.0.0.1]/'));
	}

	/**
	 * Anything other than http(s) must be refused, even if the host would
	 * otherwise pass the IP check. This stops file://, gopher://, dict://,
	 * etc. before they ever reach cURL.
	 *
	 * Ref: GHSA-92fr-7h4f-22pp.
	 */
	public function testIsUrlSafeRejectsNonHttpSchemes()
	{
		self::assertFalse($this->fl->isUrlSafe('file:///etc/passwd'));
		self::assertFalse($this->fl->isUrlSafe('gopher://1.1.1.1/'));
		self::assertFalse($this->fl->isUrlSafe('ftp://1.1.1.1/'));
		self::assertFalse($this->fl->isUrlSafe('dict://1.1.1.1/'));
		self::assertFalse($this->fl->isUrlSafe('javascript:alert(1)'));
	}

	/**
	 * Empty, schemeless, hostless, or otherwise unparseable URLs should be
	 * rejected without making any network call.
	 *
	 * Ref: GHSA-92fr-7h4f-22pp.
	 */
	public function testIsUrlSafeRejectsMalformedUrls()
	{
		self::assertFalse($this->fl->isUrlSafe(''));
		self::assertFalse($this->fl->isUrlSafe('not-a-url'));
		self::assertFalse($this->fl->isUrlSafe('http:///path-only'));
		self::assertFalse($this->fl->isUrlSafe('//1.1.1.1/'));
	}

	/**
	 * Decimal/hex/octal-encoded IPv4 forms (e.g. `2130706433` for
	 * 127.0.0.1) bypass FILTER_VALIDATE_IP because they aren't dotted
	 * quads. They then fail dns_get_record (no valid A/AAAA record),
	 * so the no-IPs-found branch rejects them.
	 *
	 * Ref: GHSA-92fr-7h4f-22pp.
	 */
	public function testIsUrlSafeRejectsObfuscatedAddresses()
	{
		self::assertFalse($this->fl->isUrlSafe('http://2130706433/'));
		self::assertFalse($this->fl->isUrlSafe('http://0x7f000001/'));
	}

	/**
	 * `getRemoteFile()` should refuse SSRF candidates without making any
	 * cURL call and surface a meaningful error message.
	 *
	 * Ref: GHSA-92fr-7h4f-22pp.
	 */
	public function testGetRemoteFileRejectsUnsafeUrl()
	{
		$result = $this->fl->getRemoteFile('http://127.0.0.1/foo.jpg', 'foo.jpg');
		self::assertFalse($result);
		self::assertStringContainsString('private/reserved IP', $this->fl->getErrorMessage());
	}

	/**
	 * `getRemoteContent()` should refuse SSRF candidates without making
	 * any cURL call and surface a meaningful error message.
	 *
	 * Ref: GHSA-92fr-7h4f-22pp.
	 */
	public function testGetRemoteContentRejectsUnsafeUrl()
	{
		$result = $this->fl->getRemoteContent('http://10.0.0.1/');
		self::assertFalse($result);
		self::assertStringContainsString('private/reserved IP', $this->fl->getErrorMessage());
	}

	/**
	 * A directory holding uploads that are not for direct download gets a deny
	 * rule and a blank index.html.
	 */
	public function testProtectDirectoryWritesBothGuards()
	{
		$dir = e_TEMP.'e107_tests_protect_'.uniqid().'/';
		mkdir($dir);

		self::assertTrue($this->fl->protectDirectory($dir));
		self::assertFileExists($dir.'index.html');
		$rule = file_get_contents($dir.'.htaccess');
		self::assertStringContainsString('RedirectMatch 403', $rule);

		unlink($dir.'.htaccess');
		unlink($dir.'index.html');
		rmdir($dir);
	}

	/**
	 * A rule an administrator has edited is never rewritten.
	 */
	public function testProtectDirectoryKeepsWhatIsAlreadyThere()
	{
		$dir = e_TEMP.'e107_tests_protect_'.uniqid().'/';
		mkdir($dir);
		file_put_contents($dir.'.htaccess', 'Require ip 10.0.0.0/8');

		self::assertTrue($this->fl->protectDirectory($dir));
		self::assertSame('Require ip 10.0.0.0/8', file_get_contents($dir.'.htaccess'));

		unlink($dir.'.htaccess');
		unlink($dir.'index.html');
		rmdir($dir);
	}

	/**
	 * A directory covered by an earlier release gets today's rule with the next call.
	 */
	public function testProtectDirectoryReplacesTheRuleEarlierReleasesWrote()
	{
		$dir = e_TEMP.'e107_tests_protect_'.uniqid().'/';
		mkdir($dir);
		self::assertTrue($this->fl->protectDirectory($dir));
		$today = file_get_contents($dir.'.htaccess');

		$former = $this->ruleOfEarlierReleases();
		self::assertNotSame($former, $today);
		file_put_contents($dir.'.htaccess', $former);
		chmod($dir.'.htaccess', 0640);

		self::assertTrue($this->fl->protectDirectory($dir));
		self::assertSame($today, file_get_contents($dir.'.htaccess'));
		clearstatcache();
		self::assertSame(0640, fileperms($dir.'.htaccess') & 0777);
		self::assertSame(array('.', '..', '.htaccess', 'index.html'), scandir($dir));

		unlink($dir.'.htaccess');
		unlink($dir.'index.html');
		rmdir($dir);
	}

	public function testProtectDirectoryFillsAnEmptyRuleAndNoOther()
	{
		$dir = e_TEMP.'e107_tests_protect_'.uniqid().'/';
		mkdir($dir);
		$rule = $dir.'.htaccess';

		self::assertTrue($this->fl->protectDirectory($dir));
		$today = file_get_contents($rule);

		file_put_contents($rule, '');
		self::assertTrue($this->fl->protectDirectory($dir));
		self::assertSame($today, file_get_contents($rule));

		$firstLine = strstr($today, "\n", true);

		foreach(array("\n", '#', $firstLine, $firstLine."\n", (string) substr($today, 0, -5), $today."Require all granted\n") as $byHand)
		{
			file_put_contents($rule, $byHand);
			self::assertTrue($this->fl->protectDirectory($dir));
			self::assertSame($byHand, file_get_contents($rule));
		}

		unlink($rule);
		unlink($dir.'index.html');
		rmdir($dir);
	}

	public function testProtectDirectoryKeepsNoRuleThatIsWrittenInPart()
	{
		require_once(__DIR__.'/full_disk_double.php');
		stream_wrapper_register('full-disk', 'full_disk_double');
		$dir = 'full-disk://folder/';
		$rule = $dir.'.htaccess';

		try
		{
			self::assertTrue($this->fl->protectDirectory($dir));
			$today = full_disk_double::$files[$rule];

			full_disk_double::$files = array($rule => $this->ruleOfEarlierReleases());
			full_disk_double::$isFull = true;
			self::assertFalse(@$this->fl->protectDirectory($dir));
			self::assertFalse(is_file($rule));

			full_disk_double::$isFull = false;
			self::assertTrue($this->fl->protectDirectory($dir));
			self::assertSame($today, full_disk_double::$files[$rule]);

			full_disk_double::$files[$rule] = '';
			full_disk_double::$isFull = true;
			self::assertFalse(@$this->fl->protectDirectory($dir));
			self::assertFalse(is_file($rule));
			full_disk_double::$isFull = false;

			foreach(array('Require ip 10.0.0.0/8', $this->ruleOfEarlierReleases(), $today) as $unread)
			{
				full_disk_double::$files[$rule] = $unread;
				full_disk_double::$isUnreadable = true;
				@$this->fl->protectDirectory($dir);
				full_disk_double::$isUnreadable = false;
				self::assertSame($unread, full_disk_double::$files[$rule]);
			}
		}
		finally
		{
			full_disk_double::$isFull = false;
			full_disk_double::$files = array();
			full_disk_double::$isUnreadable = false;
			stream_wrapper_unregister('full-disk');
		}
	}

	/**
	 * @return string what 2.3.11 to 2.3.14 write into .htaccess
	 */
	private function ruleOfEarlierReleases()
	{
		return "# Written by e107. The files in this directory are not for direct download.\n"
			."<IfModule mod_alias.c>\n\tRedirectMatch 403 ^\n</IfModule>\n"
			."<IfModule mod_rewrite.c>\n\tRewriteEngine On\n\tRewriteRule .* - [F]\n</IfModule>\n"
			."<IfModule !mod_authz_core.c>\n\tOrder allow,deny\n\tDeny from all\n</IfModule>\n";
	}

	/**
	 * @param string $directive
	 * @param string $rule an .htaccess that holds the directive once
	 * @return string[] the IfModule conditions around it, outermost first
	 */
	private function conditionsOf($directive, $rule)
	{
		$open = array();

		foreach(array_map('trim', explode("\n", $rule)) as $line)
		{
			if(preg_match('/^<IfModule (.+)>$/', $line, $match))
			{
				$open[] = $match[1];
			}
			elseif($line === '</IfModule>')
			{
				array_pop($open);
			}
			elseif($line === $directive)
			{
				return $open;
			}
		}

		return array();
	}

	/**
	 * The helper never creates the directory: a caller that thought it had
	 * protected somewhere has to be told it has not.
	 */
	public function testProtectDirectoryRefusesAMissingDirectory()
	{
		self::assertFalse($this->fl->protectDirectory(e_TEMP.'e107_tests_absent_'.uniqid().'/'));
		self::assertFalse($this->fl->protectDirectory(''));
	}

	/**
	 * @return array where the link sits, what it points at, and the path the delete is given
	 */
	public function linkRemovalProvider()
	{
		return array(
			'a link inside the tree'            => array('tree/link', 'outside', 'tree'),
			'the link itself'                   => array('link', 'outside', 'link/'),
			'a link to nothing inside the tree' => array('tree/dangling', 'nowhere', 'tree'),
		);
	}

	/**
	 * @dataProvider linkRemovalProvider
	 * @param string $link
	 * @param string $target
	 * @param string $given
	 */
	public function testRmtreeRemovesALinkAndLeavesWhatItPointsAt($link, $target, $given)
	{
		$root = $this->scratchTreeWithALink($link, $target);

		self::assertTrue($this->fl->rmtree($root.$given));
		$this->assertLinkGoneAndTargetKept($root, $link, $given);
	}

	/**
	 * @dataProvider linkRemovalProvider
	 * @param string $link
	 * @param string $target
	 * @param string $given
	 */
	public function testRemoveDirRemovesALinkAndLeavesWhatItPointsAt($link, $target, $given)
	{
		$root = $this->scratchTreeWithALink($link, $target);

		$this->fl->removeDir($root.$given);
		$this->assertLinkGoneAndTargetKept($root, $link, $given);
	}

	/**
	 * @param string $link
	 * @param string $target
	 * @return string a scratch folder holding tree/sub/file.txt, outside/keep.txt and $link pointing at $target
	 */
	private function scratchTreeWithALink($link, $target)
	{
		$root = $this->makeScratchDir('rmtree');
		$this->writeScratchFile($root.'tree/sub/file.txt', 'inside');
		$this->writeScratchFile($root.'outside/keep.txt', 'outside');
		symlink($root.$target, $root.$link);

		return $root;
	}

	/**
	 * @param string $root
	 * @param string $link
	 * @param string $given
	 * @return void
	 */
	private function assertLinkGoneAndTargetKept($root, $link, $given)
	{
		self::assertFalse(is_link($root.$link));
		self::assertFalse(file_exists(rtrim($root.$given, '/')));
		self::assertSame('outside', file_get_contents($root.'outside/keep.txt'));
	}

	/**
	 * With opcache.validate_timestamps=0, a script OPcache still holds would go on running after its file is deleted; the tree is given by a relative path, as e_PLUGIN is.
	 */
	public function testRmtreeLeavesOpcacheNoCopyOfARemovedScript()
	{
		if(!function_exists('opcache_invalidate'))
		{
			self::markTestSkipped('OPcache is not loaded, so no compiled copy can outlive the file');
		}

		$root = $this->makeScratchDir('rmtree');
		$script = $this->writeScratchFile($root.'tree/script.php', '<?php return 1;');
		mkdir($root.'admin');

		$php = "define('e107_INIT', true); ";
		$php .= "require '".addslashes(e_HANDLER.'core_functions.php')."'; ";
		$php .= "require '".addslashes(e_HANDLER.'e107_class.php')."'; ";
		$php .= "require '".addslashes(e_HANDLER.'file_class.php')."'; ";
		$php .= "include '".addslashes($script)."'; ";
		$php .= "if(!opcache_is_script_cached('".addslashes($script)."')) { echo 'OPcache did not compile the script'; exit(1); } ";
		$php .= "chdir('".addslashes($root.'admin')."'); \$file = new e_file(); var_export(\$file->rmtree('../tree')); echo ' '; var_export(opcache_is_script_cached('".addslashes($script)."'));";

		list($output, $status) = $this->runInCli($php, '-d opcache.enable_cli=1 -d opcache.validate_timestamps=0 -d opcache.file_update_protection=0');

		self::assertSame(0, $status, implode("\n", $output));
		self::assertSame(array('true false'), $output, 'rmtree() removed the tree and OPcache no longer holds the script it deleted');
	}

	public function testRmtreeRemovesAnEntryNamedZero()
	{
		$root = $this->makeScratchDir('rmtree');
		$this->writeScratchFile($root.'tree/0', 'zero');
		$this->writeScratchFile($root.'tree/a.txt', 'a');

		self::assertTrue($this->fl->rmtree($root.'tree'));
		self::assertFalse(file_exists($root.'tree'));
	}

	/**
	 * @return array[] the limit in force before a file is sent, and the limit in force after it
	 */
	public function timeLimitsAroundASentFile()
	{
		return array(
			'a shorter one' => array(10, 600),
			'a longer one'  => array(1200, 1200),
		);
	}

	/**
	 * @dataProvider timeLimitsAroundASentFile
	 * @param int $before
	 * @param int $after
	 */
	public function testSendingAFileOnlyEverLengthensTheTimeLimitInForce($before, $after)
	{
		$root = $this->makeScratchDir('send');
		$this->writeScratchFile($root.'sent.txt', 'sent');

		$php = "set_time_limit($before); ";
		$php .= "e107::getFile()->send(".var_export($root.'sent.txt', true).", array('roots' => array(".var_export($root, true)."))); ";
		$php .= "echo PHP_EOL.'limit:'.ini_get('max_execution_time').PHP_EOL; ";

		list($output) = $this->runInBootedCli($php);

		self::assertContains('sent', $output, 'The file must be sent: '.implode("\n", $output));
		self::assertContains('limit:'.$after, $output, implode("\n", $output));
	}
}
