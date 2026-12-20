<?php

/**
 * request.php sends a media item's file only from the folders media items live in, and the Media Manager refuses to save an address it would not send.
 */
class MediaRequestStoredAddressCest
{
	const MARKER = 'MEDIAREQUESTCANARY';
	const NAME = 'mediarequest_canary.txt';
	const ENCODED = 'mediarequest%20canary.txt';
	const FORM = '#core-core-media-form';
	const REFUSAL = 'File not found or you have no permission to download this file!';
	const NOT_SAVED = 'as a media file, so the item was not saved.';

	/** @var string[] canary files a test wrote, from the application root */
	private $written = array();

	public function _after(AcceptanceTester $I)
	{
		foreach($this->written as $path)
		{
			$I->deleteAppFile($path);
		}

		$this->written = array();
		$I->getDbModule()->_getDbh()->prepare("DELETE FROM e107_core_media WHERE media_caption LIKE 'mediarequest %'")->execute();
	}

	/**
	 * @return array
	 */
	protected function refusedAddresses()
	{
		return array(
			'the installation root'          => array('address' => '{e_BASE}'.self::NAME, 'file' => self::NAME),
			'the system folder'              => array('address' => '{e_LOG}'.self::NAME, 'file' => $this->system('logs/'.self::NAME)),
			'a dot file in the media folder' => array('address' => '{e_MEDIA_FILE}.'.self::NAME, 'file' => $this->media('files/.'.self::NAME)),
			'a dot folder in a plugin'       => array('address' => '{e_PLUGIN}download/.mediarequest/'.self::NAME, 'file' => 'e107_plugins/download/.mediarequest/'.self::NAME),
		);
	}

	/**
	 * @dataProvider refusedAddresses
	 * @param AcceptanceTester $I
	 * @param \Codeception\Example $example
	 */
	public function refusesAStoredAddressOutsideTheMediaFolders(AcceptanceTester $I, \Codeception\Example $example)
	{
		$I->amOnPage('/request.php?file='.$this->seed($I, $example['address'], $example['file']));

		$I->dontSeeInSource(self::MARKER);
		$I->see(self::REFUSAL);
	}

	public function refusesAStoredAddressNamingTheSiteConfiguration(AcceptanceTester $I)
	{
		$I->amOnPage('/request.php?file='.$I->haveMediaItem(array('media_url' => '{e_BASE}e107_config.php')));

		$I->dontSeeInSource('<?php');
		$I->see(self::REFUSAL);
	}

	/**
	 * @return array
	 */
	protected function storedScripts()
	{
		return array(
			'a plugin script' => array('address' => '{e_PLUGIN}download/download.php'),
			'a theme script'  => array('address' => '{e_THEME}bootstrap3/theme.php'),
		);
	}

	/**
	 * @dataProvider storedScripts
	 * @param AcceptanceTester $I
	 * @param \Codeception\Example $example
	 */
	public function refusesAStoredAddressNamingAScript(AcceptanceTester $I, \Codeception\Example $example)
	{
		$I->amOnPage('/request.php?file='.$I->haveMediaItem(array('media_url' => $example['address'])));

		$I->dontSeeInSource('e107_INIT');
		$I->see(self::REFUSAL);
	}

	/**
	 * @return array
	 */
	protected function servedAddresses()
	{
		return array(
			'the media folder'               => array('address' => '{e_MEDIA_FILE}'.self::NAME, 'file' => $this->media('files/'.self::NAME)),
			'a plugin folder'                => array('address' => '{e_PLUGIN}download/'.self::NAME, 'file' => 'e107_plugins/download/'.self::NAME),
			'a theme folder'                 => array('address' => '{e_THEME}bootstrap3/'.self::NAME, 'file' => 'e107_themes/bootstrap3/'.self::NAME),
			'the core images'                => array('address' => '{e_IMAGE}'.self::NAME, 'file' => 'e107_images/'.self::NAME),
			'the legacy public files'        => array('address' => '{e_FILE}public/'.self::NAME, 'file' => 'e107_files/public/'.self::NAME),
			'the legacy download images'     => array('address' => '{e_FILE}downloadimages/'.self::NAME, 'file' => 'e107_files/downloadimages/'.self::NAME),
			'the legacy download thumbnails' => array('address' => '{e_FILE}downloadthumbs/'.self::NAME, 'file' => 'e107_files/downloadthumbs/'.self::NAME),
		);
	}

	/**
	 * @dataProvider servedAddresses
	 * @param AcceptanceTester $I
	 * @param \Codeception\Example $example
	 */
	public function stillServesAStoredAddressInAMediaFolder(AcceptanceTester $I, \Codeception\Example $example)
	{
		$I->amOnPage('/request.php?file='.$this->seed($I, $example['address'], $example['file']));

		$I->seeResponseCodeIs(200);
		$I->seeInSource(self::MARKER);
	}

	/**
	 * @return array
	 */
	protected function unsentAddresses()
	{
		return array(
			'a file in the system folder'        => array('address' => '{e_LOG}'.self::NAME, 'file' => $this->system('logs/'.self::NAME)),
			'a bare file at the site root'       => array('address' => self::NAME, 'file' => self::NAME),
			'a file in a dot folder'             => array('address' => '{e_PLUGIN}download/.mediarequest/'.self::NAME, 'file' => 'e107_plugins/download/.mediarequest/'.self::NAME),
			'a missing file in the media folder' => array('address' => '{e_MEDIA_FILE}missing-'.self::NAME, 'file' => null),
			'a bare address to a file it sends'  => array('address' => 'e107_plugins/download/'.self::NAME, 'file' => 'e107_plugins/download/'.self::NAME),
		);
	}

	/**
	 * @dataProvider unsentAddresses
	 * @param AcceptanceTester $I
	 * @param \Codeception\Example $example
	 */
	public function refusesToSaveAnAddressItWouldNotSend(AcceptanceTester $I, \Codeception\Example $example)
	{
		$id = $this->seed($I, '{e_MEDIA_FILE}'.self::NAME, $this->media('files/'.self::NAME));

		if($example['file'] !== null)
		{
			$this->write($I, $example['file']);
		}

		$I->loginAsDelegatedAdmin('mediarequestadmin', 'A');

		$I->amOnPage('/e107_admin/image.php?mode=main&action=edit&id='.$id);
		$I->submitForm(self::FORM, array('media_url' => $example['address']), 'etrigger_submit');

		$I->see(self::NOT_SAVED);
		$I->seeInDatabase('e107_core_media', array('media_id' => $id, 'media_url' => '{e_MEDIA_FILE}'.self::NAME));
	}

	/**
	 * @return array
	 */
	protected function sentAddresses()
	{
		return array(
			'a file in a plugin folder' => array('address' => '{e_PLUGIN}download/'.self::NAME, 'file' => 'e107_plugins/download/'.self::NAME),
			'a web address'             => array('address' => 'https://example.com/'.self::NAME, 'file' => null),
		);
	}

	/**
	 * @dataProvider sentAddresses
	 * @param AcceptanceTester $I
	 * @param \Codeception\Example $example
	 */
	public function savesAnAddressItSends(AcceptanceTester $I, \Codeception\Example $example)
	{
		$id = $this->seed($I, '{e_MEDIA_FILE}'.self::NAME, $this->media('files/'.self::NAME));

		if($example['file'] !== null)
		{
			$this->write($I, $example['file']);
		}

		$I->loginAsDelegatedAdmin('mediarequestadmin', 'A');

		$I->amOnPage('/e107_admin/image.php?mode=main&action=edit&id='.$id);
		$I->submitForm(self::FORM, array('media_url' => $example['address']), 'etrigger_submit');

		$I->dontSee(self::NOT_SAVED);
		$I->seeInDatabase('e107_core_media', array('media_id' => $id, 'media_url' => $example['address']));
	}

	public function stillSavesAnItemWhoseStoredAddressItWouldNotSend(AcceptanceTester $I)
	{
		$id = $this->seed($I, '{e_LOG}'.self::NAME, $this->system('logs/'.self::NAME));
		$I->loginAsDelegatedAdmin('mediarequestadmin', 'A');

		$I->amOnPage('/e107_admin/image.php?mode=main&action=edit&id='.$id);
		$I->submitForm(self::FORM, array('media_caption' => 'mediarequest edited'), 'etrigger_submit');

		$I->seeInDatabase('e107_core_media', array('media_id' => $id, 'media_caption' => 'mediarequest edited'));
	}

	public function stillSavesAnItemWhoseAddressTheFormShowsDecoded(AcceptanceTester $I)
	{
		$id = $this->seed($I, '{e_MEDIA_FILE}'.self::ENCODED, $this->media('files/'.self::ENCODED));
		$I->loginAsDelegatedAdmin('mediarequestadmin', 'A');

		$I->amOnPage('/e107_admin/image.php?mode=main&action=edit&id='.$id);
		$I->submitForm(self::FORM, array('media_caption' => 'mediarequest edited'), 'etrigger_submit');

		$I->dontSee(self::NOT_SAVED);
		$I->seeInDatabase('e107_core_media', array('media_id' => $id, 'media_caption' => 'mediarequest edited'));
	}

	public function createsAnItemAtAnAddressItSends(AcceptanceTester $I)
	{
		$this->write($I, $this->media('files/'.self::NAME));
		$I->loginAsDelegatedAdmin('mediarequestadmin', 'A');

		$I->amOnPage('/e107_admin/image.php?mode=main&action=create');
		$I->submitForm(self::FORM, array('media_url' => '{e_MEDIA_FILE}'.self::NAME, 'media_caption' => 'mediarequest made'), 'etrigger_submit');

		$I->dontSee(self::NOT_SAVED);
		$I->seeInDatabase('e107_core_media', array('media_caption' => 'mediarequest made', 'media_url' => '{e_MEDIA_FILE}'.self::NAME));
	}

	public function refusesToCreateAnItemAtAnAddressItWouldNotSend(AcceptanceTester $I)
	{
		$this->write($I, $this->system('logs/'.self::NAME));
		$I->loginAsDelegatedAdmin('mediarequestadmin', 'A');

		$I->amOnPage('/e107_admin/image.php?mode=main&action=create');
		$I->submitForm(self::FORM, array('media_url' => '{e_LOG}'.self::NAME, 'media_caption' => 'mediarequest created'), 'etrigger_submit');

		$I->see(self::NOT_SAVED);
		$I->dontSeeInDatabase('e107_core_media', array('media_caption' => 'mediarequest created'));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $address the stored media_url
	 * @param string $file the canary's path from the application root
	 * @return int media_id
	 */
	private function seed(AcceptanceTester $I, $address, $file)
	{
		$this->write($I, $file);

		return $I->haveMediaItem(array('media_type' => 'text/plain', 'media_category' => '_common_file', 'media_url' => $address));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $file the canary's path from the application root
	 */
	private function write(AcceptanceTester $I, $file)
	{
		$I->writeAppFile($file, self::MARKER);
		$this->written[] = $file;
	}

	/**
	 * @param string $path below the site's system folder
	 * @return string from the application root
	 */
	private function system($path)
	{
		return 'e107_system/'.\Helper\Acceptance::INSTALL_SITE_PATH.'/'.$path;
	}

	/**
	 * @param string $path below the site's media folder
	 * @return string from the application root
	 */
	private function media($path)
	{
		return 'e107_media/'.\Helper\Acceptance::INSTALL_SITE_PATH.'/'.$path;
	}
}
