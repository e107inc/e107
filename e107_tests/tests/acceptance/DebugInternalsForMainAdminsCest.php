<?php

use Codeception\Example;

/**
 * The parts of the debug output that print what a request held, its queries, its registry and the arguments in a back trace, are shown only to a main administrator; anyone else the debug output reaches keeps the rest of it.
 */
class DebugInternalsForMainAdminsCest
{
	const ADMIN_PROBE = 'e107_admin/e107_tests_debug_internals_probe.php';

	const SITE_PROBE = 'e107_tests_debug_internals_probe.php';

	const EVERYTHING = 'level=16773119';

	const PANELS = array("class='e-debug query-notice'", '<h4>SQL Analysis</h4>', '<h2>Registry</h2>', "value='Back Trace'");

	const HELD = array('HELD-IN-A-QUERY', 'HELD-IN-THE-REGISTRY', 'HELD-IN-A-TRACE');

	public function _before(AcceptanceTester $I)
	{
		$I->resetFloodProtection();
		$I->haveProbe(self::SITE_PROBE, $this->probeSource('/class2.php', array('HEADERF'), 'FOOTERF'));
		$I->haveProbe(self::ADMIN_PROBE, $this->probeSource('/../class2.php', array("e_ADMIN.'auth.php'", "e_ADMIN.'header.php'"), "e_ADMIN.'footer.php'"));
	}

	public function _after(AcceptanceTester $I)
	{
		$I->haveFetchMetadata();
		$I->restoreSitePrefs();
	}

	/**
	 * @example {"probe": "e107_admin/e107_tests_debug_internals_probe.php"}
	 * @example {"probe": "e107_tests_debug_internals_probe.php"}
	 */
	public function anotherAdministratorKeepsTheRestOfTheDebugOutput(AcceptanceTester $I, Example $example)
	{
		$I->loginAsDelegatedAdmin('debuginternals', 'U0');

		$this->openWithEverythingListed($I, $example['probe']);

		$this->seeTheRestOfTheDebugOutput($I);
		foreach(array_merge(self::PANELS, self::HELD) as $held)
		{
			$I->dontSeeInSource($held);
		}
	}

	/**
	 * @example {"probe": "e107_admin/e107_tests_debug_internals_probe.php"}
	 * @example {"probe": "e107_tests_debug_internals_probe.php"}
	 */
	public function aMainAdministratorStillSeesWhatTheRequestHeld(AcceptanceTester $I, Example $example)
	{
		$I->loginAsAdmin();

		$this->openWithEverythingListed($I, $example['probe']);

		$this->seeTheRestOfTheDebugOutput($I);
		foreach(array_merge(self::PANELS, self::HELD) as $held)
		{
			$I->seeInSource($held);
		}
	}

	public function aVisitorToADeveloperModeSiteKeepsTheRestOfTheDebugOutput(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('developer', 1);

		$this->openWithEverythingListed($I, self::SITE_PROBE);

		$this->seeTheRestOfTheDebugOutput($I);
		foreach(array_merge(self::PANELS, self::HELD) as $held)
		{
			$I->dontSeeInSource($held);
		}
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $probe
	 * @return void
	 */
	private function openWithEverythingListed(AcceptanceTester $I, $probe)
	{
		$I->setCookie('e107_debug_level', self::EVERYTHING);
		$I->haveFetchMetadata('same-origin');
		$I->amOnPage('/'.$probe.'?showsql');
		$I->seeInSource('PROBE_RENDERED');
	}

	/**
	 * @param AcceptanceTester $I
	 * @return void
	 */
	private function seeTheRestOfTheDebugOutput(AcceptanceTester $I)
	{
		$I->seeInSource("class='e-debug debug-info'");
		$I->seeInSource('<h4>Time Analysis</h4>');
		$I->seeInSource('<h4>Paths</h4>');
		$I->seeInSource('debug internals probe warning');
	}

	/**
	 * @param string $bootstrap path to class2.php from the probe's folder
	 * @param array $header expressions naming the files to include before the page
	 * @param string $footer expression naming the footer to include
	 * @return string
	 */
	private function probeSource($bootstrap, array $header, $footer)
	{
		return "<?php
require_once(__DIR__.'".$bootstrap."');
{{E107_TEST_PROBE_GUARD}}
function e107_tests_debug_internals_probe(\$held)
{
	trigger_error('debug internals probe warning', E_USER_WARNING);
}
e107::setRegistry('e107_tests/debug_internals', 'HELD-IN-THE-REGISTRY');
e107::getDb()->execute(\"SELECT 'HELD-IN-A-QUERY' AS held\");
e107_tests_debug_internals_probe('HELD-IN-A-TRACE');
require_once(".implode(");\nrequire_once(", $header).");
echo 'PROBE_RENDERED';
require_once(".$footer.");
";
	}
}
