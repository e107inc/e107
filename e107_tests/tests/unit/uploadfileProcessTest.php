<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * What {UPLOADFILE} stores when its text asks it to process an upload, and which names the upload handler never takes.
 */
class uploadfileProcessTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;

	/** @var string a name no other test or earlier run uses, lower case as the upload handler stores it */
	private $name;

	protected function _before()
	{
		require_once(e_HANDLER.'upload_handler.php');

		$this->name = 'uploadfile-process-test-'.substr(md5(uniqid('', true)), 0, 12).'.pdf';
		$this->write(e_SYSTEM.'filetypes.xml', "<?xml version='1.0' encoding='utf-8'?>\n<e107Filetypes><class name='0' type='pdf' maxupload='2M' /></e107Filetypes>\n");
	}

	protected function _after()
	{
		clearstatcache();

		foreach(array(e_SYSTEM, e_MEDIA, e_TEMP.'staged-') as $where)
		{
			if(is_file($where.$this->name))
			{
				unlink($where.$this->name);
			}
		}
	}

	/**
	 * @return array[] the name of an uploaded file whose type the site allows, and what vet_file() answers
	 */
	public function namesOfAllowedTypes()
	{
		return array(
			'plain text'                  => array('notes.txt', true),
			'a name with a dot inside'    => array('notes.v2.txt', true),
			'nothing before the type'     => array('.txt', true),
			'a name starting with a dot'  => array('.trashed-1-notes.txt', true),
			'an Apache settings file'     => array('.htaccess', 9),
			'an Apache password file'     => array('.htpasswd', 9),
			'a PHP settings file'         => array('.user.ini', 9),
			'an IIS settings file'        => array('web.config', 9),
			'a PHP template'              => array('notes.phtml', 9),
			'a PHP archive'               => array('notes.phar', 9),
			'PHP under its version'       => array('notes.php8', 9),
			'server-side includes'        => array('notes.shtml', 9),
			'an ASP.NET page'             => array('notes.aspx', 9),
			'a PHP template in capitals'  => array('NOTES.PHTML', 9),
		);
	}

	/**
	 * @dataProvider namesOfAllowedTypes
	 * @param string $target
	 * @param bool|int $verdict
	 */
	public function testAServersOwnFilesAreRefusedWhateverTypesAreAllowed($target, $verdict)
	{
		$staged = e_TEMP.'staged-'.$this->name;
		$this->write($staged, 'text');
		$type = strtolower((string) substr(strrchr($target, '.'), 1));

		self::assertSame($verdict, vet_file($staged, $target, array($type => 1000), true));
	}

	public function testTheListOfTypesIsReadFromTheAdminFolderOnly()
	{
		$this->write(e_TEMP.'staged-'.$this->name, 'txt,js');

		self::assertSame(array(), get_allowed_filetypes('../'.str_replace(e_BASE, '', e_TEMP).'staged-'.$this->name));
	}

	/**
	 * @return array[] the permissions of the administrator who uploads, the constant of the folder the text names, and whether the file is stored there
	 */
	public function destinations()
	{
		return array(
			'mail only, a folder of the system' => array('W.', 'e_SYSTEM', false),
			'mail only, the media folder'       => array('W.', 'e_MEDIA', true),
			'main, a folder of the system'      => array('0', 'e_SYSTEM', true),
		);
	}

	/**
	 * @dataProvider destinations
	 * @param string $perms
	 * @param string $folder
	 * @param bool $stored
	 */
	public function testOnlyTheMainAdministratorStoresOutsideTheUploadFolders($perms, $folder, $stored)
	{
		$said = $this->upload('{UPLOADFILE='.constant($folder).'|process=1}', $perms);

		self::assertSame($stored, is_file(constant($folder).$this->name), "the shortcode said:\n".$said);
	}

	/**
	 * @return array[] the permissions of the administrator who uploads, what the text adds, the type the site lists, and the file's text afterwards
	 */
	public function textsThatAskForMore()
	{
		return array(
			'mail only, replacing a file'  => array('W.', 'upload_overwrite=1', 'pdf', 'old'),
			'main, replacing a file'       => array('0', 'upload_overwrite=1', 'pdf', '%PDF-1.4'),
			'mail only, an unvetted type'  => array('W.', 'upload_extra_file_types=1', 'txt', false),
			'main, an unvetted type'       => array('0', 'upload_extra_file_types=1', 'txt', '%PDF-1.4'),
		);
	}

	/**
	 * @dataProvider textsThatAskForMore
	 * @param string $perms
	 * @param string $asked
	 * @param string $type
	 * @param string|bool $afterwards
	 */
	public function testOnlyTheMainAdministratorsTextReplacesFilesOrTakesUnvettedTypes($perms, $asked, $type, $afterwards)
	{
		$this->name = str_replace('.pdf', '.'.$type, $this->name);
		$this->write(e_SYSTEM.'filetypes.xml', "<?xml version='1.0' encoding='utf-8'?>\n<e107Filetypes><class name='0' type='".$type."' maxupload='2M' /></e107Filetypes>\n");

		if($type === 'pdf')
		{
			$this->write(e_MEDIA.$this->name, 'old');
		}

		$said = $this->upload('{UPLOADFILE='.e_MEDIA.'|process=1&'.$asked.'}', $perms);

		self::assertSame($afterwards, is_file(e_MEDIA.$this->name) ? file_get_contents(e_MEDIA.$this->name) : false, "the shortcode said:\n".$said);
	}

	/**
	 * @return array[] the permissions of the administrator who uploads, and whether the file is stored
	 */
	public function administrators()
	{
		return array(
			'mail only' => array('W.', false),
			'main'      => array('0', true),
		);
	}

	/**
	 * @dataProvider administrators
	 * @param string $perms
	 * @param bool $stored
	 */
	public function testOnlyTheMainAdministratorsTextNamesTheListOfTypes($perms, $stored)
	{
		$list = 'types-'.$this->name.'.txt';
		$this->write(e_SYSTEM.'filetypes.xml', "<?xml version='1.0' encoding='utf-8'?>\n<e107Filetypes><class name='0' type='zip' maxupload='2M' /></e107Filetypes>\n");
		$this->write(e_ADMIN.$list, 'pdf');

		$said = $this->upload('{UPLOADFILE='.e_MEDIA.'|process=1&upload_filetypes='.$list.'}', $perms);

		self::assertSame($stored, is_file(e_MEDIA.$this->name), "the shortcode said:\n".$said);
	}

	/**
	 * @dataProvider administrators
	 * @param string $perms
	 * @param bool $stored
	 */
	public function testOnlyTheMainAdministratorsTextRaisesTheSizeLimit($perms, $stored)
	{
		$said = $this->upload('{UPLOADFILE='.e_MEDIA.'|process=1&upload_max_upload_size=1000}', $perms, '$GLOBALS["pref"]["upload_maxfilesize"] = 4; ');

		self::assertSame($stored, is_file(e_MEDIA.$this->name), "the shortcode said:\n".$said);
	}

	/**
	 * Posts an eight-byte PDF named $this->name to a page of the admin area that expands $text for an administrator holding $perms; the handler takes its open_basedir branch, which moves a staged file by rename(), and /dev is listed for random_compat on PHP 5.6.
	 *
	 * @param string $text
	 * @param string $perms
	 * @param string $before code to run first
	 * @return string what the page printed
	 */
	private function upload($text, $perms, $before = '')
	{
		$staged = e_TEMP.'staged-'.$this->name;
		$this->write($staged, '%PDF-1.4');
		$posted = array('name' => array($this->name), 'type' => array('application/pdf'), 'tmp_name' => array(realpath($staged)), 'error' => array(0), 'size' => array(8));

		list($holding, $administrator) = $this->bootedAdminHolding($perms);
		$php = $administrator.$before."\$_FILES = array('file_userfile' => ".var_export($posted, true)."); "
			.'echo e107::getParser()->parseTemplate('.var_export($text, true).', true); ';

		$output = $this->runInBootedCliDefining($holding + array('e_ADMIN_AREA' => true), $php, '-d open_basedir=/:/dev');

		clearstatcache();

		return implode("\n", (array) $output[0]);
	}

	/**
	 * @param string $path a path in the ./ or absolute form e107's path constants give
	 * @param string $contents
	 */
	private function write($path, $contents)
	{
		$root = realpath(APP_PATH).'/';
		$path = strpos($path, './') === 0 ? (string) substr($path, 2) : $path;

		$this->getModule('\Helper\Unit')->writeAppFile(strpos($path, $root) === 0 ? (string) substr($path, strlen($root)) : $path, $contents);
	}
}
