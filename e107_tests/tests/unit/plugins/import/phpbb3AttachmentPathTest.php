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
 * Where the phpBB3 provider moves an attachment, named by the imported database, when the administrator names the folder phpBB's files were copied into, and how it reports the move.
 */
class phpbb3AttachmentPathTest extends \Codeception\Test\Unit
{
	const POST = 7;

	/** @var phpbb3_import */
	private $phpbb;

	/** @var string */
	private $root;

	protected function _before()
	{
		require_once(e_PLUGIN.'import/providers/phpbb3_import_class.php');
		require_once(__DIR__.'/phpbb3_attachment_folder_double.php');

		self::assertSame(0, strncmp(e_TEMP, e_BASE, strlen(e_BASE)), 'the copied folder is named from e_BASE');

		$this->root = e_TEMP.'phpbb3_attachment_path_'.md5(uniqid('', true)).'/';
		mkdir($this->root.'files', 0755, true);
		mkdir($this->root.'attachments', 0755, true);

		$this->phpbb = new phpbb3_import();
		$this->phpbb->helperClass = new phpbb3_attachment_folder_double($this->root.'attachments/');

		$copied = new \e107\Reflection\ReflectionProperty('phpbb3_import', 'forum_attachment_path');
		$copied->setValue($this->phpbb, substr($this->root, strlen(e_BASE)).'files');

		e107::getMessage()->reset();
	}

	protected function _after()
	{
		e107::getFile()->removeDir($this->root);
		e107::getMessage()->reset();
	}

	/**
	 * @param array $files physical_filename => real_filename, as the phpBB attachments table pairs them
	 * @return array the post_attachments the provider stored, decoded
	 */
	private function convert(array $files)
	{
		$attachments = new \e107\Reflection\ReflectionProperty('phpbb3_import', 'forum_attachments');
		$attachments->setValue($this->phpbb, array(self::POST => $files));

		$stored = $this->phpbb->convertAttachment(array(
			'post_attachment' => 1,
			'post_id'         => self::POST,
			'poster_id'       => self::POST,
		));

		return e107::unserialize($stored);
	}

	/**
	 * @param array $stored
	 * @return array every name the record files, images and others alike
	 */
	private function recordedNames(array $stored)
	{
		return array_merge(
			isset($stored['img']) ? $stored['img'] : array(),
			isset($stored['file']) ? $stored['file'] : array()
		);
	}

	public function testANameThatClimbsOutOfTheCopiedFolderMovesNothing()
	{
		file_put_contents($this->root.'victim.txt', 'stays');

		$stored = $this->convert(array('../victim.txt' => 'notes.txt'));

		self::assertFileExists($this->root.'victim.txt');
		self::assertFalse(file_exists($this->root.'attachments/victim.txt'));
		self::assertSame(array(), $this->recordedNames($stored));
	}

	/**
	 * @return array<string, array{string}> names that cannot leave the folder on Linux but are still not plain file names
	 */
	public function namesThatAreNotPlainFileNames()
	{
		return array(
			'backslashes'  => array('..\\victim.txt'),
			'absolute'     => array('/etc/hostname'),
			'subfolder'    => array('sub/file'),
			'dot'          => array('.'),
			'guard file'   => array('.htaccess'),
		);
	}

	/**
	 * @dataProvider namesThatAreNotPlainFileNames
	 * @param string $name
	 */
	public function testANameThatIsNotAPlainFileNameIsNotRecorded($name)
	{
		$copied = new \e107\Reflection\ReflectionProperty('phpbb3_import', 'forum_attachment_path');
		$copied->setValue($this->phpbb, false);

		$stored = $this->convert(array($name => 'notes.txt'));

		self::assertSame(array(), $this->recordedNames($stored));
	}

	public function testPlainNamesAnAllDigitOneIncludedAreStillMovedIntoThePostersFolder()
	{
		file_put_contents($this->root.'files/2_5f1e0c9a', 'first');
		file_put_contents($this->root.'files/12345', 'second');

		$stored = $this->convert(array('2_5f1e0c9a' => 'photo.jpg', '12345' => 'notes.txt'));

		$folder = $this->phpbb->helperClass->getAttachmentPath(self::POST);
		self::assertSame('first', file_get_contents($folder.'2_5f1e0c9a'));
		self::assertSame('second', file_get_contents($folder.'12345'));
		self::assertSame(array('2_5f1e0c9a'), $stored['img']);
		self::assertEquals(array('12345'), $stored['file']);
	}

	public function testAMoveThatFailsReportsTheNameAsText()
	{
		set_error_handler(function () { return true; }, E_WARNING);

		try
		{
			$this->convert(array('<img src=x onerror=alert(1)>' => 'notes.txt'));
		}
		finally
		{
			restore_error_handler();
		}

		$errors = $this->messages(E_MESSAGE_ERROR);
		self::assertStringContainsString('/&lt;img src=x onerror=alert(1)&gt;</b>', $errors);
		self::assertStringNotContainsString('<img', $errors);
	}

	public function testAMoveThatSucceedsReportsTheNameAsText()
	{
		file_put_contents($this->root.'files/<i>moved', 'bytes');

		$this->convert(array('<i>moved' => 'notes.txt'));

		$debug = $this->messages(E_MESSAGE_DEBUG);
		self::assertStringContainsString('/&lt;i&gt;moved</b>', $debug);
		self::assertStringNotContainsString('<i>', $debug);
	}

	/**
	 * @param string $type
	 * @return string every message of that type the import left, joined
	 */
	private function messages($type)
	{
		return implode(' ', (array) e107::getMessage()->get($type, 'default', true));
	}
}
