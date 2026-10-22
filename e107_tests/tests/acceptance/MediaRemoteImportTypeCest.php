<?php

/** What the picker dialog's remote import stores, against the file type the site allows. */
class MediaRemoteImportTypeCest
{
	const PROBE_FILE = 'e107_tests_remote_import_probe.php';

	/** Where the fixture "remote host" serves its files from. */
	const FIXTURE_DIR = 'e107_tests_remote_import';

	/** A one pixel PNG, for the files the site is to accept. */
	const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

	/** The name every file this Cest serves, and every file it may make the site store, starts with. */
	const NAME = 'mmgremote';

	/** The file types the site allows its main administrator, where it reads them. */
	const FILE_TYPES = '<?xml version="1.0" encoding="utf-8"?><e107Filetypes><class name="main" type="png" maxupload="1M" /></e107Filetypes>';

	public function _before(AcceptanceTester $I)
	{
		$I->writeAppFile('e107_system/'.\Helper\Acceptance::INSTALL_SITE_PATH.'/filetypes.xml', self::FILE_TYPES);
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());
		$I->writeAppFile(self::FIXTURE_DIR.'/'.self::NAME.'.png', base64_decode(self::PNG));
		$I->writeAppFile(self::FIXTURE_DIR.'/'.self::NAME.'tagged.png', '<?'.self::NAME);
		$I->writeAppFile(self::FIXTURE_DIR.'/'.self::NAME.'.svg', self::NAME);
		$I->loginAsAdmin();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->probe('act=cleanup');
	}

	public function anAllowedTypeStillImports(AcceptanceTester $I)
	{
		$I->wantTo('Import a remote file of a type the site allows');

		$this->import($I, 'http://{SITE}'.self::FIXTURE_DIR.'/'.self::NAME.'.png');

		$I->seeInDatabase('e107_core_media', array('media_url like' => '%/'.self::NAME.'.png', 'media_type' => 'image/png'));
	}

	public function aSpaceBeforeTheAddressIsNotPartOfIt(AcceptanceTester $I)
	{
		$I->wantTo('Import a remote file whose address was pasted with a space before it');

		$this->import($I, ' http://{SITE}'.self::FIXTURE_DIR.'/'.self::NAME.'.png');

		$I->seeInDatabase('e107_core_media', array('media_url like' => '%/'.self::NAME.'.png', 'media_type' => 'image/png'));
	}

	public function aFragmentDoesNotNameTheStoredFile(AcceptanceTester $I)
	{
		$I->wantTo('Store a remote file under its path, not under a type its fragment names');

		$this->import($I, 'http://{SITE}'.self::FIXTURE_DIR.'/'.self::NAME.'.png#/'.self::NAME.'.svg');

		$I->seeInDatabase('e107_core_media', array('media_url like' => '%/'.self::NAME.'.png', 'media_type' => 'image/png'));
		$this->dontSeeStored($I, self::NAME.'.svg');
	}

	public function aTypeTheSiteRefusesIsNotStoredWhateverTheAddressSpelling(AcceptanceTester $I)
	{
		$I->wantTo('Refuse a remote file of a type the site refuses, behind a scheme and query the address check reads differently');

		$this->import($I, 'HTTP://{SITE}'.self::FIXTURE_DIR.'/'.self::NAME.'.svg?.png');

		$this->dontSeeStored($I, self::NAME.'.svg');
	}

	public function aFileTheContentCheckRefusesIsNotStored(AcceptanceTester $I)
	{
		$I->wantTo('Refuse a remote file whose contents the drop zone would refuse');

		$this->import($I, 'http://{SITE}'.self::FIXTURE_DIR.'/'.self::NAME.'tagged.png');

		$this->dontSeeStored($I, self::NAME.'tagged.png');
	}

	/** Post $url to the picker dialog's remote import, {SITE} standing for this site's host and path. */
	private function import(AcceptanceTester $I, $url)
	{
		$I->amOnProbe('act=import&mode=main&action=dialog&for=_common_image&url='.rawurlencode(base64_encode($url)));
	}

	private function dontSeeStored(AcceptanceTester $I, $name)
	{
		$I->dontSeeInDatabase('e107_core_media', array('media_url like' => '%/'.$name));
		$I->assertStringNotContainsString('IMPORT='.$name."\n", $I->probe('act=list')."\n");
	}

	private function probeSource()
	{
		$php = <<<'PHP'
<?php
// Fixture for MediaRemoteImportTypeCest.
define('e_REMOTE_FILE_ALLOW_PRIVATE', true);
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}

$name = '%NAME%';
$act = isset($_GET['act']) ? $_GET['act'] : '';

if($act === 'import')
{
	$_POST['upload_remote_url'] = 1;
	$_POST['upload_url'] = str_replace('{SITE}', $_SERVER['HTTP_HOST'].rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/').'/', base64_decode($_GET['url']));
	require_once(e_ADMIN.'image.php');
	exit;
}

header('Content-Type: text/plain');

foreach(glob(e_IMPORT.$name.'*') as $file)
{
	echo 'IMPORT='.basename($file)."\n";

	if($act === 'cleanup')
	{
		unlink($file);
	}
}

if($act === 'cleanup')
{
	$sql = e107::getDb();
	$sql->select('core_media', 'media_url', "media_url LIKE '%/".$name."%'");

	while($row = $sql->fetch())
	{
		@unlink(e107::getParser()->replaceConstants($row['media_url']));
	}

	$sql->delete('core_media', "media_url LIKE '%/".$name."%'");
}

echo "PROBE_OK\n";
PHP;

		return str_replace('%NAME%', self::NAME, $php);
	}
}
