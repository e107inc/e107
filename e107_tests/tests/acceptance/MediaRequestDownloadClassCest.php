<?php

/**
 * request.php refuses a media item's file to a visitor whom every download using that file turns away.
 */
class MediaRequestDownloadClassCest
{
	const MARKER = 'MEDIADOWNLOADCANARY';
	const NAME = 'mediadownload_canary.zip';
	const REFUSAL = 'File not found or you have no permission to download this file!';
	const LINK = 'mediadownload_latest.zip';
	const LINK_PROBE = 'e107_tests_media_download_link_probe.php';

	/** @var string[] canary files a test wrote, from the application root */
	private $written = array();

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginTables('download');
	}

	public function _after(AcceptanceTester $I)
	{
		foreach($this->written as $path)
		{
			$I->deleteAppFile($path);
		}

		$this->written = array();
	}

	/**
	 * @return array
	 */
	protected function withheldDownloads()
	{
		return array(
			'a members-only download'               => array('download' => array('download_class' => '253'), 'category' => '0'),
			'a download in an admins-only category' => array('download' => array(), 'category' => '254'),
			'an inactive download'                  => array('download' => array('download_active' => 0), 'category' => '0'),
		);
	}

	/**
	 * @dataProvider withheldDownloads
	 * @param AcceptanceTester $I
	 * @param \Codeception\Example $example
	 */
	public function refusesAGuestTheFileOfADownloadThatTurnsThemAway(AcceptanceTester $I, \Codeception\Example $example)
	{
		$media = $this->seed($I, self::NAME);
		$this->haveDownload($I, '{e_MEDIA_FILE}'.self::NAME, $example['download'], $example['category']);

		$I->amOnPage('/request.php?file='.$media);

		$I->dontSeeInSource(self::MARKER);
		$I->see(self::REFUSAL);
	}

	public function refusesAGuestTheFileByItsAddress(AcceptanceTester $I)
	{
		$this->seed($I, self::NAME);
		$this->haveDownload($I, '{e_MEDIA_FILE}'.self::NAME, array('download_class' => '253'), '0');

		$I->amOnPage('/request.php?file=e_MEDIA_FILE/'.self::NAME);

		$I->dontSeeInSource(self::MARKER);
		$I->see(self::REFUSAL);
	}

	public function refusesAGuestTheFileOfADownloadStoredByItsBareName(AcceptanceTester $I)
	{
		$media = $this->seed($I, self::NAME);
		$this->haveDownload($I, self::NAME, array('download_class' => '253'), '0');

		$I->amOnPage('/request.php?file='.$media);

		$I->dontSeeInSource(self::MARKER);
		$I->see(self::REFUSAL);
	}

	public function refusesAGuestTheFileOfADownloadStoredFromThePluginFolder(AcceptanceTester $I)
	{
		$media = $this->seed($I, self::NAME);
		$this->haveDownload($I, '../../e107_media/'.\Helper\Acceptance::INSTALL_SITE_PATH.'/files/'.self::NAME, array('download_class' => '253'), '0');

		$I->amOnPage('/request.php?file='.$media);

		$I->dontSeeInSource(self::MARKER);
		$I->see(self::REFUSAL);
	}

	public function refusesAGuestTheFileOfADownloadStoredFromTheSiteRoot(AcceptanceTester $I)
	{
		$media = $this->seed($I, self::NAME);
		$this->haveDownload($I, 'e107_media/'.\Helper\Acceptance::INSTALL_SITE_PATH.'/files/'.self::NAME, array('download_class' => '253'), '0');

		$I->amOnPage('/request.php?file='.$media);

		$I->dontSeeInSource(self::MARKER);
		$I->see(self::REFUSAL);
	}

	public function refusesAGuestTheFileOfADownloadStoredUnderALinkName(AcceptanceTester $I)
	{
		$media = $this->seed($I, self::NAME);
		$I->haveProbe(self::LINK_PROBE, $this->linkProbeSource());
		array_unshift($this->written, 'e107_media/'.\Helper\Acceptance::INSTALL_SITE_PATH.'/files/'.self::LINK);
		$I->probe('target='.urlencode(self::NAME).'&link='.urlencode(self::LINK));
		$this->haveDownload($I, self::LINK, array('download_class' => '253'), '0');

		$I->amOnPage('/request.php?file='.$media);

		$I->dontSeeInSource(self::MARKER);
		$I->see(self::REFUSAL);
	}

	public function refusesAGuestTheFileOfADownloadWhoseCategoryIsGone(AcceptanceTester $I)
	{
		$media = $this->seed($I, self::NAME);
		$I->haveInDatabase('e107_download', \Test\Rows::download(array(
			'download_name'     => 'mediadownload '.uniqid('', true),
			'download_url'      => '{e_MEDIA_FILE}'.self::NAME,
			'download_category' => 999999,
		)));

		$I->amOnPage('/request.php?file='.$media);

		$I->dontSeeInSource(self::MARKER);
		$I->see(self::REFUSAL);
	}

	public function stillServesTheFileOfADownloadEveryoneMayFetch(AcceptanceTester $I)
	{
		$media = $this->seed($I, self::NAME);
		$this->haveDownload($I, '{e_MEDIA_FILE}'.self::NAME, array(), '0');

		$I->amOnPage('/request.php?file='.$media);

		$I->seeResponseCodeIs(200);
		$I->seeInSource(self::MARKER);
	}

	public function stillServesTheFileWhenAnotherDownloadUsingItAdmitsTheVisitor(AcceptanceTester $I)
	{
		$media = $this->seed($I, self::NAME);
		$this->haveDownload($I, '{e_MEDIA_FILE}'.self::NAME, array('download_class' => '253'), '0');
		$this->haveDownload($I, self::NAME, array(), '0');

		$I->amOnPage('/request.php?file='.$media);

		$I->seeResponseCodeIs(200);
		$I->seeInSource(self::MARKER);
	}

	public function stillServesAFileNoDownloadUses(AcceptanceTester $I)
	{
		$media = $this->seed($I, self::NAME);
		$this->seed($I, 'other_'.self::NAME);
		$this->haveDownload($I, '{e_MEDIA_FILE}other_'.self::NAME, array('download_class' => '253'), '0');

		$I->amOnPage('/request.php?file='.$media);

		$I->seeResponseCodeIs(200);
		$I->seeInSource(self::MARKER);
	}

	public function stillServesAMemberTheFileOfAMembersOnlyDownload(AcceptanceTester $I)
	{
		$media = $this->seed($I, self::NAME);
		$this->haveDownload($I, '{e_MEDIA_FILE}'.self::NAME, array('download_class' => '253'), '0');
		$I->haveMember('mediadownloadmember', 'mediadownload-pass');
		$I->loginAsMember('mediadownloadmember', 'mediadownload-pass');

		$I->amOnPage('/request.php?file='.$media);

		$I->seeResponseCodeIs(200);
		$I->seeInSource(self::MARKER);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name file name in the site's media files folder
	 * @return int media_id of a download_file item every visitor's class admits
	 */
	private function seed(AcceptanceTester $I, $name)
	{
		$file = 'e107_media/'.\Helper\Acceptance::INSTALL_SITE_PATH.'/files/'.$name;
		$I->writeAppFile($file, self::MARKER);
		$this->written[] = $file;

		return $I->haveMediaItem(array('media_type' => 'application/zip', 'media_category' => 'download_file', 'media_url' => '{e_MEDIA_FILE}'.$name));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $address the stored download_url
	 * @param array $columns download columns that differ from an active download everyone may fetch
	 * @param string $categoryClass the download's category's download_category_class
	 */
	private function haveDownload(AcceptanceTester $I, $address, array $columns, $categoryClass)
	{
		$category = $I->haveInDatabase('e107_download_category', \Test\Rows::downloadCategory(array(
			'download_category_name'  => 'mediadownload '.uniqid('', true),
			'download_category_class' => $categoryClass,
		)));

		$I->haveInDatabase('e107_download', \Test\Rows::download(array_merge(array(
			'download_name'     => 'mediadownload '.uniqid('', true),
			'download_url'      => $address,
			'download_category' => $category,
		), $columns)));
	}

	/**
	 * @return string a probe that links ?link= to ?target= inside the site's media files folder
	 */
	private function linkProbeSource()
	{
		return <<<'PHP'
<?php
$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');
echo symlink(basename($_GET['target']), e_MEDIA_FILE.basename($_GET['link'])) ? "PROBE_OK\n" : "PROBE_LINK_FAILED\n";
PHP;
	}
}
