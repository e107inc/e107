<?php

/**
 * Cache > Empty all and Database > Import leave no router cache built before them for the front end to route from (discussion #7041).
 */
class RouterCacheClearCest
{
	const PROBE_FILE = 'e107_tests_router_cache_probe.php';

	const CACHE_PAGE = '/e107_admin/cache.php';

	const DB_PAGE = '/e107_admin/db.php';

	const IMPORTED_PREF = 'e107_tests_router_cache_import';

	public function _before(AcceptanceTester $I)
	{
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());
		$I->probe('act=stale');
		$I->assertTrue($this->routerCacheIsStale($I));

		$I->loginAsAdmin();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->probe('act=reset');
	}

	/**
	 * Emptying the system cache makes the page that did it ask e107.org for the core release ({@see e107::coreUpdateAvailable()}).
	 */
	public function emptyingAllCachesClearsTheRouterCache(AcceptanceTester $I)
	{
		$I->expectOutboundRequest('e107.org');

		$I->sendPostRequest(self::CACHE_PAGE, array(
			'option_clear_cache'  => 'empty_all',
			'trigger_empty_cache' => 1,
			'e-token'             => $I->grabFreshAdminToken(self::CACHE_PAGE),
		));

		$I->assertFalse($this->routerCacheIsStale($I));
	}

	public function importingPreferencesClearsTheRouterCache(AcceptanceTester $I)
	{
		$token = $I->grabFreshAdminToken(self::DB_PAGE.'?mode=importForm');

		$upload = tempnam(sys_get_temp_dir(), 'rcc');
		file_put_contents($upload, '<?xml version="1.0" encoding="utf-8" ?>
<e107Export version="2.0" timestamp="0">
	<prefs>
		<core name="'.self::IMPORTED_PREF.'">1</core>
	</prefs>
</e107Export>');

		$I->sendPostRequest(self::DB_PAGE.'?mode=importForm', array('upload' => 1, 'e-token' => $token), array(
			'file_userfile' => array(array(
				'name'     => 'prefs.xml',
				'type'     => 'text/xml',
				'error'    => 0,
				'size'     => filesize($upload),
				'tmp_name' => $upload,
			)),
		));

		@unlink($upload);

		$I->assertSame('1', $I->grabProbeJson('act=pref')['imported']);
		$I->assertFalse($this->routerCacheIsStale($I));
	}

	/**
	 * @param AcceptanceTester $I
	 * @return bool whether the router cache on disk still carries the marker
	 */
	private function routerCacheIsStale(AcceptanceTester $I)
	{
		return $I->grabProbeJson('act=state')['stale'];
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		$pref = self::IMPORTED_PREF;

		return <<<PHP
<?php
\$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');

\$file = e_CACHE_URL.'config.php';
\$marker = '// e107_tests stale router cache';

switch(isset(\$_GET['act']) ? \$_GET['act'] : '')
{
	case 'stale':
		e107::getUrl()->router()->buildGlobalConfig();
		file_put_contents(\$file, file_get_contents(\$file)."\\n".\$marker."\\n");
		e107::invalidateOpcache(\$file);
		echo "PROBE_OK\\n";
		break;

	case 'state':
		echo "PROBE_OK\\n";
		echo json_encode(array('stale' => is_readable(\$file) && strpos(file_get_contents(\$file), \$marker) !== false));
		break;

	case 'pref':
		echo "PROBE_OK\\n";
		echo json_encode(array('imported' => e107::getConfig()->get('{$pref}')));
		break;

	case 'reset':
		eRouter::clearCache();
		e107::getConfig()->remove('{$pref}')->save(false, true, false);
		echo "PROBE_OK\\n";
		break;

	default:
		echo "unknown action\\n";
}
PHP;
	}
}
