<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

use e107\Reflection\ReflectionMethod;
use e107\Reflection\ReflectionProperty;

/**
 * The installer's language is one of the folders {@see e_install::get_languages()} lists, or English.
 */
class installLanguageTest extends \Test\Unit
{
	use \Test\ScratchFiles;

	/** @var string */
	private static $renamedClass = 'e_install_for_language_test';

	/** @var string holds languages/English, languages/Second and languages/Incomplete */
	private $site;

	/**
	 * @beforeClass
	 */
	public static function loadRenamedInstallClass()
	{
		self::assertTrue(\Test\Tokens::defineClassAs(APP_PATH.'/install.php', 'e_install', self::$renamedClass), 'install.php no longer declares e_install.');
	}

	protected function _before()
	{
		$this->site = $this->makeScratchDir('install_language');
		$this->writeScratchFile($this->site.'languages/English/lan_installer.php', '<?php return array();');
		$this->writeScratchFile($this->site.'languages/Second/lan_installer.php', '<?php return array();');
		$this->writeScratchFile($this->site.'languages/Incomplete/Incomplete.php', '<?php return array();');
	}

	protected function _after()
	{
		$this->removeScratch();
	}

	public function testAnOfferedLanguageIsKeptWhenPosted()
	{
		$this->assertSame('Second', $this->languageAfterRequest(array('language' => 'Second'), array()));
	}

	public function testAnOfferedLanguageIsKeptWhenStored()
	{
		$this->assertSame('Second', $this->languageAfterRequest(array(), array('language' => 'Second')));
	}

	public function testNoLanguageMeansEnglish()
	{
		$this->assertSame('English', $this->languageAfterRequest(array(), array()));
	}

	/**
	 * @dataProvider namesThatAreNotOffered
	 * @param mixed $language
	 */
	public function testAPostedNameThatIsNotOfferedMeansEnglish($language)
	{
		$this->assertSame('English', $this->languageAfterRequest(array('language' => $language), array()));
	}

	/**
	 * @dataProvider namesThatAreNotOffered
	 * @param mixed $language
	 */
	public function testAStoredNameThatIsNotOfferedMeansEnglish($language)
	{
		$this->assertSame('English', $this->languageAfterRequest(array(), array('language' => $language)));
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public function namesThatAreNotOffered()
	{
		return array(
			'parent folders'           => array('../../../../tmp/e107-language-test'),
			'a path through a language' => array('../languages/Second'),
			'the parent folder'        => array('..'),
			'another case'             => array('second'),
			'a folder without phrases' => array('Incomplete'),
			'a missing folder'         => array('Klingon'),
			'an array'                 => array(array('Second')),
		);
	}

	/**
	 * @param array<string, mixed> $post
	 * @param array<string, mixed> $previousSteps
	 * @return mixed the language the installer settled on
	 */
	private function languageAfterRequest(array $post, array $previousSteps)
	{
		$reflectionClass = new \ReflectionClass(self::$renamedClass);
		$installer = $reflectionClass->newInstanceWithoutConstructor();

		$e107 = new \stdClass();
		$e107->e107_dirs = array('LANGUAGES_DIRECTORY' => str_repeat('../', substr_count(trim(getcwd(), '/'), '/') + 1).ltrim($this->site, '/').'languages/');
		(new ReflectionProperty(self::$renamedClass, 'e107'))->setValue($installer, $e107);
		$installer->previous_steps = $previousSteps;

		$savedPost = $_POST;
		$_POST = $post;
		set_error_handler(function () { return true; }, E_USER_DEPRECATED);

		try
		{
			(new ReflectionMethod(self::$renamedClass, 'get_lan_file'))->invoke($installer);
		}
		finally
		{
			restore_error_handler();
			$_POST = $savedPost;
		}

		return $installer->previous_steps['language'];
	}
}
