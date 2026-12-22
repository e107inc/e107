<?php

/**
 * The ban-list import, from the form on Tools > Ban List > Import/Export to the file it reads.
 */
class BanlistImportCest
{
	const TRANSFER = '/e107_admin/banlist.php?mode=main&action=transfer';
	const PROBE_FILE = 'e107_tests_banlist_import_probe.php';
	const UPLOAD = 'banlist/bans.csv';
	const UPLOADED_ADDRESS = '0000:0000:0000:0000:0000:ffff:c612:4646';
	const OTHER_UPLOAD = '198.18.70.71';

	public function _before(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
		$I->haveInstallerFileTypes(array('csv'));
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());
		$I->probe('act=reset&'.$this->otherUpload());
	}

	public function _after(AcceptanceTester $I)
	{
		$I->probe('act=cleanup&'.$this->otherUpload());
		$I->getDbModule()->_getDbh()->prepare('DELETE FROM e107_banlist WHERE banlist_ip = ?')->execute(array(self::UPLOADED_ADDRESS));
	}

	public function theImportFormImportsItsFile(AcceptanceTester $I)
	{
		$I->amOnPage(self::TRANSFER);
		$I->attachFile('#ban_import_form input[type="file"]', self::UPLOAD);
		$I->submitForm('#ban_import_form', array(), 'ban_import');

		$I->see('1 lines imported from file '.basename(self::UPLOAD));
		$I->seeInDatabase('e107_banlist', array('banlist_ip' => self::UPLOADED_ADDRESS));
	}

	public function anImportLeavesAnotherUploadOfTheSameNameAlone(AcceptanceTester $I)
	{
		$this->import($I, basename(self::UPLOAD));

		$I->seeInDatabase('e107_banlist', array('banlist_ip' => self::UPLOADED_ADDRESS));
		$I->assertSame(basename(self::UPLOAD).' '.self::OTHER_UPLOAD, $I->grabProbe('act=uploads&'.$this->otherUpload()),
			'the import replaced or deleted another upload of its name, or left its own upload behind');
	}

	public function aRefusedUploadIsNamedAsTheAdminPickedIt(AcceptanceTester $I)
	{
		$this->import($I, 'bans.dat');

		$I->see("Filename: 'bans.dat'");
		$I->dontSee('_bans.dat');
	}

	public function anImportOfATypeTheSiteDoesNotListIsRefusedForItsType(AcceptanceTester $I)
	{
		$I->haveInstallerFileTypes();
		$this->import($I, basename(self::UPLOAD));

		$I->see('is not allowed and has been deleted');
		$I->dontSeeInDatabase('e107_banlist', array('banlist_ip' => self::UPLOADED_ADDRESS));
	}

	/**
	 * Post the import form with UPLOAD's bytes under $name.
	 *
	 * @param AcceptanceTester $I
	 * @param string $name the file name the browser sends
	 * @return void
	 */
	private function import(AcceptanceTester $I, $name)
	{
		$I->amOnPage(self::TRANSFER);
		$path = codecept_data_dir(self::UPLOAD);
		$I->sendPostRequestWithFiles(self::TRANSFER, array(
			'ban_import' => '1',
			'e-token'    => $I->grabAttributeFrom('meta[name="e-token"]', 'content'),
		), array('file_userfile' => array(array(
			'name'     => $name,
			'type'     => 'text/csv',
			'tmp_name' => $path,
			'error'    => 0,
			'size'     => filesize($path),
		))));
	}

	/**
	 * @return string the query naming the file another request uploaded under the import's name, and what it holds
	 */
	private function otherUpload()
	{
		return http_build_query(array('name' => basename(self::UPLOAD), 'body' => self::OTHER_UPLOAD));
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		return <<<'PHP'
<?php
$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');

$name = basename($_GET['name']);
$uploads = glob(e_UPLOAD.'*'.$name) ?: array();

switch($_GET['act'])
{
	case 'reset':
		file_put_contents(e_UPLOAD.$name, $_GET['body']);
		echo 'PROBE_OK';
		break;

	case 'uploads':
		foreach($uploads as $file)
		{
			echo basename($file).' '.file_get_contents($file)."\n";
		}
		break;

	case 'cleanup':
		array_map('unlink', $uploads);
		echo 'PROBE_OK';
		break;
}
PHP;
	}
}
