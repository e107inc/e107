<?php

/**
 * The configuration a subclass of the editor's class renders for HugeRTE is a script the browser runs, and gives the engine the address the subclass named, whatever characters it holds.
 */
class EditorSubclassConfigurationCest
{
	use \Test\EditorEngineCases;

	const PROBE = 'e107_tests_editor_subclass_probe.php';

	const ADDRESS = "/own \"quoted\"/it's/C:\\new\\folder\\/caf\xC3\xA9/plugin.js";

	const GIVEN = 'return window.given && window.given.external_plugins;';

	public function _after(\WebDriverTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function anAddressWithAQuoteABackslashAndALetterOutsideAsciiReachesTheEngine(\WebDriverTester $I)
	{
		$this->haveEngine($I, 'hugerte');
		$I->haveProbe(self::PROBE, self::source());

		$I->amOnProbe();

		$I->assertSame(array('own' => self::ADDRESS), $I->executeJS(self::GIVEN));
	}

	/**
	 * @return string a page that holds a subclass's configuration and, in the engine's place, an object that keeps what it is given
	 */
	private static function source()
	{
		return str_replace('{{ADDRESS}}', var_export(self::ADDRESS, true), <<<'PHP'
<?php
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
require_once(e_PLUGIN.'tinymce4/wysiwyg_class.php');

class e107_tests_wysiwyg extends wysiwyg
{
	public function getExternalPlugins($data)
	{
		return json_encode(array('own' => {{ADDRESS}}));
	}
}

$wysiwyg = new e107_tests_wysiwyg();
header('Content-Type: text/html; charset=utf-8');
echo '<!DOCTYPE html><title>Probe</title><script>window.hugerte = {init: function (options) { window.given = options; }};</script><script>'.$wysiwyg->renderConfig('public').'</script>';
PHP
		);
	}
}
