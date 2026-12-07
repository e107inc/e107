<?php

/**
 * Cache > Empty Source Code Cache and Empty all delete what core worked out from source files.
 */
class SourceCacheClearCest
{
	const PROBE_FILE = 'e107_tests_source_cache_probe.php';

	public function _before(AcceptanceTester $I)
	{
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());
		$I->probe('act=seed');
		$I->assertSame(array('entry' => true, 'bystander' => true), $this->kept($I));

		$I->loginAsAdmin();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->probe('act=reset');
	}

	public function emptyingTheSourceCodeCacheDeletesItsEntriesAlone(AcceptanceTester $I)
	{
		$I->amOnPage(\Helper\AdminLogin::CACHE_PATH);
		$I->seeElement("select[name='option_clear_cache'] option[value='empty_sourcecache']");

		$I->emptyCache('empty_sourcecache');

		$I->assertSame(array('entry' => false, 'bystander' => true), $this->kept($I));
	}

	public function emptyingAllCachesDeletesTheSourceCodeCache(AcceptanceTester $I)
	{
		$I->emptyCache('empty_all');

		$I->assertFalse($this->kept($I)['entry']);
	}

	/**
	 * @param AcceptanceTester $I
	 * @return array whether the entry the probe seeded, and a file it put in the DB structure cache beside it, are still on disk
	 */
	private function kept(AcceptanceTester $I)
	{
		return $I->grabProbeJson('act=state');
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

$folder = e107::getInstance()->get_override_rel('CACHE_SOURCE');
$files = array(
	'entry'     => $folder.'e107_tests_source_cache_entry.php',
	'bystander' => e_CACHE_DB.'e107_tests_source_cache_bystander.php',
);

switch(isset($_GET['act']) ? $_GET['act'] : '')
{
	case 'seed':
		if(!is_dir($folder))
		{
			mkdir($folder, 0775, true);
		}

		foreach($files as $file)
		{
			file_put_contents($file, "<?php\nreturn array();\n");
		}

		echo "PROBE_OK\n";
		break;

	case 'state':
		clearstatcache();
		echo "PROBE_OK\n";
		echo json_encode(array_map('is_file', $files));
		break;

	case 'reset':
		foreach($files as $file)
		{
			@unlink($file);
		}

		echo "PROBE_OK\n";
		break;

	default:
		echo "unknown action\n";
}
PHP;
	}
}
