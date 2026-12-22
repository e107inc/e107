<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Submits the public upload form on upload.php in a booted child, with the upload handler running through its open_basedir branch, which moves a staged file by rename() and so works without an HTTP upload.
 */
class uploadPageTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;

	/** The bytes of a 1x1 GIF, which the upload handler accepts as an image. */
	const GIF = "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xff\xff\xff!\xf9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;";

	/** @var string a name no other test or earlier run uses, lower case as the upload handler stores it */
	private $name;

	/** @var string[] files the test staged or the page may have stored, removed after each test */
	private $files = array();

	/** The suite's site has no list of the types each class may upload, and with none the handler refuses every file. */
	protected function _before()
	{
		$this->name = 'upload-page-test-'.substr(md5(uniqid('', true)), 0, 12).'.gif';

		$this->getModule('\Helper\Unit')->writeAppFile($this->appRelative(e_SYSTEM.'filetypes.xml'), "<?xml version='1.0' encoding='utf-8'?>\n<e107Filetypes><class name='0' type='gif' maxupload='2M' /></e107Filetypes>\n");
	}

	protected function _after()
	{
		clearstatcache();

		foreach($this->files as $file)
		{
			if(is_file($file))
			{
				unlink($file);
			}
		}
	}

	/**
	 * @return array the order the accepted image and the refused file are posted in
	 */
	public function submissionOrders()
	{
		return array(
			'the image first'  => array(true),
			'the image second' => array(false),
		);
	}

	/**
	 * A refused file makes the page throw away what the submission stored, and a file of the same name in the site's root folder is not part of the submission.
	 *
	 * @dataProvider submissionOrders
	 * @param bool $imageFirst
	 */
	public function testARefusedFileRemovesTheSubmissionsStoredFileAndNothingElse($imageFirst)
	{
		$this->getModule('\Helper\Unit')->writeAppFile($this->name, 'upload page test');

		$files = array($this->name => self::GIF, 'upload-page-test.php' => '<?php');
		$page = $this->submit($imageFirst ? $files : array_reverse($files, true));

		self::assertStringContainsString("'upload-page-test.php'", $page, "the page has to refuse the PHP file:\n".$page);
		self::assertStringNotContainsString("'".$this->name."'", $page, "the page has to accept and store the image:\n".$page);
		self::assertFileExists(APP_PATH.'/'.$this->name, "the page deleted a file in the site's root folder that shares the uploaded file's name:\n".$page);
		self::assertFileNotExists(e_UPLOAD.$this->name, "the page kept the stored copy of a submission it refused:\n".$page);
	}

	/**
	 * @return array[] the type a browser gives a refused file, and that type as the page shows it
	 */
	public function typesOfARefusedFile()
	{
		return array(
			'an ordinary type' => array('application/x-httpd-php', 'application/x-httpd-php'),
			'a type of markup' => array('<b title="a">\'x\'</b>', '&lt;b title=&quot;a&quot;&gt;&#039;x&#039;&lt;/b&gt;'),
		);
	}

	/**
	 * @dataProvider typesOfARefusedFile
	 * @param string $type
	 * @param string $shown
	 */
	public function testARefusedFilesTypeIsShownAsText($type, $shown)
	{
		$page = $this->submit(array('upload-page-test.php' => '<?php'), $type);

		self::assertStringContainsString(' '.$shown.' ', $page, "the refusal has to name the type:\n".$page);
		self::assertStringNotContainsString('<b title', $page, "the type became part of the page:\n".$page);
	}

	/**
	 * A member's address may be stored with its quotes as they were typed, and the upload keeps the encoded form that a visitor's address gets.
	 */
	public function testAnUploadKeepsTheMembersAddressEncoded()
	{
		$this->submit(array($this->name => self::GIF), 'image/gif', array('USER' => true, 'USERID' => 1, 'USEREMAIL' => '"<i>o\'neill</i>"@example.com'));

		$kept = e107::getDb()->retrieve('upload', 'upload_email', "upload_name='upload page test'");
		e107::getDb()->delete('upload', "upload_name='upload page test'");

		self::assertSame('&quot;&lt;i&gt;o&#039;neill&lt;/i&gt;&quot;@example.com', $kept);
	}

	/**
	 * Stages $files in the temporary folder and posts them as one submission of the form, with /dev listed in open_basedir for random_compat on PHP 5.6.
	 *
	 * @param array $files name => contents, in the order the form sends them
	 * @param string $type the type the browser gives every file
	 * @param array $constants name => value, the signed-in member's when a member uploads
	 * @return string
	 */
	private function submit(array $files, $type = 'application/octet-stream', array $constants = array())
	{
		$posted = array('name' => array(), 'type' => array(), 'tmp_name' => array(), 'error' => array(), 'size' => array());

		foreach($files as $name => $contents)
		{
			$staged = e_TEMP.'staged-'.$name;
			$this->getModule('\Helper\Unit')->writeAppFile($this->appRelative($staged), $contents);
			$this->files[] = $staged;
			$this->files[] = e_UPLOAD.$name;

			$posted['name'][] = $name;
			$posted['type'][] = $type;
			$posted['tmp_name'][] = realpath($staged);
			$posted['error'][] = 0;
			$posted['size'][] = strlen($contents);
		}

		$seed = "e107::getConfig()->set('upload_enabled', 1)->set('upload_class', 0); ";
		$seed .= "\$GLOBALS['pref']['upload_enabled'] = 1; \$GLOBALS['pref']['upload_class'] = 0; ";
		$seed .= "\$_POST = array('upload' => 1, 'file_name' => 'upload page test', 'file_description' => 'upload page test', "
			."'category' => 'download__1', 'file_email' => 'upload-page-test@example.test'); ";
		$seed .= "\$_FILES = array('file_userfile' => ".var_export($posted, true)."); ";

		return $this->renderInBootedCli('upload.php', $seed, '-d open_basedir=/:/dev', $constants);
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
}
