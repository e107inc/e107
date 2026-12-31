<?php

/**
 * A script of the site's own may put something other than the engine under a name an engine goes by, before e107's footer runs: under HugeRTE the editor starts with e107's plugins, and answers to TinyMCE 4's name unless an engine holds it.
 */
class EditorPageGlobalsCest
{
	use \Test\EditorEngineCases;

	const PROBE = 'e107_tests_editor_page_globals_probe.php';

	const AREA = 'probe-area';

	const LOADED = 'var plugins = window.hugerte.get(arguments[0]).plugins; return [!!plugins.e107, !!plugins.smileys];';

	const ALIASED = 'return [window.tinymce === window.hugerte, window.tinyMCE === window.hugerte];';

	public function _before(\WebDriverTester $I)
	{
		$this->haveEngine($I, 'hugerte');
		$I->haveSitePrefUntilAfter('smiley_activate', 1);
		$I->amSignedInAs();
	}

	public function _after(\WebDriverTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function theEditorStartsWhereItsNameHoldsSomethingOtherThanTheEngine(\WebDriverTester $I)
	{
		$this->openEditorAfter($I, 'window.hugerte = {own: true};');

		$I->assertSame(array(true, true), $I->executeJS(self::LOADED, array(self::AREA)), 'e107\'s plugins are loaded');
	}

	public function theEditorAnswersToTinyMce4sNamesWhereTheyHoldSomethingOtherThanAnEngine(\WebDriverTester $I)
	{
		$this->openEditorAfter($I, 'window.tinymce = {own: true}; window.tinyMCE = {own: true};');

		$I->assertSame(array(true, true), $I->executeJS(self::ALIASED));
		$I->assertSame(self::AREA, $I->executeJS('return window.tinymce.get(arguments[0]).id;', array(self::AREA)));
	}

	public function anEngineUnderTinyMce4sNameIsLeftThere(\WebDriverTester $I)
	{
		$this->openEditorAfter($I, 'window.tinymce = {own: true, init: function () {}, PluginManager: {add: function () {}}};');

		$I->assertTrue($I->executeJS('return window.tinymce.own;'));
		$I->assertSame(array(true, true), $I->executeJS(self::LOADED, array(self::AREA)), 'e107\'s plugins are loaded');
	}

	public function theEditorHasE107sPluginsWhereTinyMce4sNameHoldsAnInitFunctionAlone(\WebDriverTester $I)
	{
		$this->openEditorAfter($I, 'window.tinymce = {own: true, init: function () {}};');

		$I->assertTrue($I->executeJS('return window.tinymce.own;'));
		$I->assertSame(array(true, true), $I->executeJS(self::LOADED, array(self::AREA)), 'e107\'s plugins are loaded');
	}

	/**
	 * Open a page with an editor area that runs $script before e107's footer, and wait for the editor.
	 *
	 * @param \WebDriverTester $I
	 * @param string $script
	 * @return void
	 */
	private function openEditorAfter(\WebDriverTester $I, $script)
	{
		$I->haveProbe(self::PROBE, str_replace('{{SCRIPT}}', $script, <<<'PHP'
<?php
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
e107::wysiwyg(true);
require_once(HEADERF);
echo '<script>{{SCRIPT}}</script><form>'.e107::getForm()->bbarea('probe_area', '').'</form>';
require_once(FOOTERF);
PHP
		));
		$I->amOnProbe();
		$I->waitForEditor(self::AREA);
		$I->seeEditorEngine('hugerte');
	}
}
