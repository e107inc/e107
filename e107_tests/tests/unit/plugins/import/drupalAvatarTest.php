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
 * What the Drupal provider writes into the avatar directory, which is inside the document root.
 */
class drupalAvatarTest extends \Codeception\Test\Unit
{
	/** 2x2 PNG, so getimagesize() has something real to report. */
	const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAC0lEQVQImWNgQAYAAA4AAbGa6gYAAAAASUVORK5CYII=';

	/** @var drupal_avatar_double */
	private $drupal;

	/** @var string */
	private $uploadDir;

	protected function _before()
	{
		e107::lan('import', true);

		require_once(e_PLUGIN.'import/providers/drupal_import_class.php');
		require_once(__DIR__.'/drupal_avatar_double.php');

		$this->uploadDir = e_AVATAR_UPLOAD;

		if (!is_dir($this->uploadDir))
		{
			mkdir($this->uploadDir, 0755, true);
		}

		drupal_source_stream::$bytes = '';
		drupal_source_stream::$opened = array();
		stream_wrapper_unregister('http');
		stream_wrapper_register('http', 'drupal_source_stream');

		$_POST = array('version' => 6, 'baseUrl' => 'drupal.example.net');

		$this->drupal = new drupal_avatar_double();
		$this->drupal->init();
	}

	protected function _after()
	{
		stream_wrapper_restore('http');

		$_POST = array();

		foreach (glob($this->uploadDir.'ap_*') ?: array() as $file)
		{
			@unlink($file);
		}

		foreach (glob(e_TEMP.'import_*.tmp') ?: array() as $file)
		{
			@unlink($file);
		}
	}

	public function testTheStoredAvatarIsNamedForItsBytes()
	{
		drupal_source_stream::$bytes = base64_decode(self::PNG);

		$path = $this->drupal->fileSaveAvatar(array(
			'uid'     => 12,
			'picture' => 'sites/default/files/picture.gif',
		));

		self::assertSame(1, preg_match('/^-upload-ap_0000012_picture_[0-9a-f]{10}\.png$/', $path), $path);
		self::assertFileExists($this->uploadDir.substr($path, strlen('-upload-')));
		self::assertSame(array(), glob($this->uploadDir.'ap_*.gif'),
			'Nothing may be stored under the extension the source site asked for');
	}

	public function testTheFetchGoesThroughTheGuardedSeam()
	{
		drupal_source_stream::$bytes = base64_decode(self::PNG);

		$this->drupal->fileSaveAvatar(array('uid' => 12, 'picture' => 'files/picture.gif'));

		self::assertSame(array('http://drupal.example.net/files/picture.gif'), $this->drupal->requested);
		self::assertSame(array(), drupal_source_stream::$opened,
			'The source site must not be read through a bare stream that no address check guards');
	}

	public function testAPayloadNamedPhpIsNotStored()
	{
		drupal_source_stream::$bytes = '<?php echo "payload"; ?>';

		self::assertSame('', $this->drupal->fileSaveAvatar(array(
			'uid'     => 12,
			'picture' => 'sites/default/files/shell.php',
		)));
		self::assertSame(array(), glob($this->uploadDir.'ap_*'),
			'Nothing at all may be left for this member');
	}

	public function testARefusedAvatarIsReported()
	{
		list($path, $warnings) = $this->refuse('sites/default/files/picture.gif');

		self::assertSame('', $path);
		self::assertStringContainsString('drupal.example.net/sites/default/files/picture.gif', $warnings,
			'A refused avatar must leave a warning behind');
	}

	public function testTheRefusalCarriesTheSourceAddressAsText()
	{
		list(, $warnings) = $this->refuse('files/<img src=x onerror=alert(1)>.gif');

		self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $warnings);
		self::assertStringNotContainsString('<img', $warnings,
			'The source site chooses the address, so the admin page must show it as text');
	}

	public function testADrupal7PictureIsAskedForInTheSourceSitesFilesFolder()
	{
		self::assertSame(array('http://drupal.example.net/sites/default/files/pictures/picture-5.png'),
			$this->requestedWithFilesPath('s:19:"sites/default/files";'));
	}

	/** Drupal stores the folder as one serialized text, so nothing else in that row may be decoded. */
	public function testAFilesPathThatIsNotOneTextIsLeftOut()
	{
		$withoutFolder = array('http://drupal.example.net//pictures/picture-5.png');

		foreach(array(null, '', 'files', 'i:5;', 'a:1:{i:0;s:5:"files";}', 's:9:"files";', 's:5:"files";i:5;') as $stored)
		{
			self::assertSame($withoutFolder, $this->requestedWithFilesPath($stored), var_export($stored, true));
		}
	}

	public function testAnObjectInTheSourceDatabaseIsNeverBuilt()
	{
		$stored = 'O:27:"drupal_avatar_stored_object":0:{}';

		drupal_avatar_stored_object::$used = array();

		self::assertSame(array('http://drupal.example.net//pictures/picture-5.png'), $this->requestedWithFilesPath($stored));
		self::assertSame(array(), drupal_avatar_stored_object::$used, 'The source site must not choose which classes run here');
	}

	/**
	 * @param string|null $stored the source site's `file_public_path` row, as its database holds it
	 * @return array the addresses the importer asked for
	 */
	private function requestedWithFilesPath($stored)
	{
		$_POST = array('version' => 7, 'baseUrl' => 'drupal.example.net');

		$this->drupal = new drupal_avatar_double();
		$this->drupal->init();
		$this->drupal->fileSaveAvatar(array(
			'uid'              => 12,
			'uri'              => 'public://pictures/picture-5.png',
			'public_file_path' => $stored,
		));

		return $this->drupal->requested;
	}

	/**
	 * Save an avatar the source site answers with nothing for.
	 *
	 * @param string $picture the member row's picture path
	 * @return array the returned path, and every warning left behind joined into one string
	 */
	private function refuse($picture)
	{
		e107::getMessage()->reset();

		$path = $this->drupal->fileSaveAvatar(array('uid' => 12, 'picture' => $picture));

		return array($path, implode(' ', (array) e107::getMessage()->get(E_MESSAGE_WARNING, 'default', true)));
	}
}
