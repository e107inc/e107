<?php

/**
 * The editor runs from the site's own files under each engine: it initialises, finds its theme, skin and plugins there, every file it asks for under the plugin's engines/ is there, and no case declares an outbound request, so the network boundary fails the run if the browser asks another host for any of it.
 */
class EditorEngineFromTheSiteCest
{
	use \Test\EditorEngineCases;

	const SCRIPT_CACHE = 'e107_web/cache/';

	const ENGINES = '/e107_plugins/tinymce4/engines/';

	const FOUND = 'var engine = '.\Helper\Editor::ENGINE.";\n".<<<'JS'
var editor = engine.get(arguments[0]);
var script = document.querySelector(arguments[1]);
var skin = document.querySelector('link[rel="stylesheet"][href$="/skin.min.css"]');
var frame = document.getElementById(arguments[0] + '_ifr');
var requested = function (view) {
	return view.performance.getEntriesByType('resource').map(function (entry) {
		return {address: entry.name, status: entry.responseStatus};
	});
};

return {
	folder: script ? window.location.origin + new URL(script.src).pathname.replace(/\/[^\/]*$/, '') : null,
	base: engine.baseURL,
	suffix: engine.suffix,
	loadedPlugins: Object.keys(editor.plugins).filter(function (name) { return editor.plugins[name]; }),
	toolbarButtons: editor.getContainer().querySelectorAll('.mce-toolbar .mce-btn, .tox-toolbar button').length,
	skin: skin ? skin.href : null,
	skinRules: skin && skin.sheet ? skin.sheet.cssRules.length : 0,
	requests: requested(window).concat(requested(frame.contentWindow))
};
JS;

	/** @var string[] the editor's own stylesheet, by engine, from the engine's folder */
	private static $skins = array(
		'tinymce4' => '/skins/lightgray/skin.min.css',
		'hugerte'  => '/skins/ui/oxide/skin.min.css',
	);

	/** @var string[] the files the script cache wrote into the site for the running case */
	private $combined = array();

	public function _before(\WebDriverTester $I, \Codeception\Scenario $scenario)
	{
		$this->haveTheCasesEngine($I, $scenario);
	}

	public function _after(\WebDriverTester $I)
	{
		$I->restoreSitePrefs();

		foreach ($this->combined as $file)
		{
			$I->removeAppPath(self::SCRIPT_CACHE.$file);
		}

		$this->combined = array();
	}

	/**
	 * @dataProvider engines
	 */
	public function theEditorInitialisesOnAnAdminEditorPage(\WebDriverTester $I, \Codeception\Example $case)
	{
		$I->amSignedInAs();
		$I->amOnPage(\Helper\NewsForm::CREATE);

		$this->seeTheEditorFoundItsFiles($I, $case['engine'], \Helper\NewsForm::BODY);
	}

	/**
	 * @dataProvider engines
	 */
	public function theEditorInitialisesOnAFrontEndPageWithTheScriptCacheOn(\WebDriverTester $I, \Codeception\Example $case)
	{
		$I->haveSitePrefUntilAfter('jscsscachestatus', 1);
		$I->haveSitePrefUntilAfter('subnews_htmlarea', 1);
		$I->amSignedInAs();
		$I->amOnPage('/submitnews.php');

		$this->combined = $this->grabCombinedFiles($I);
		$I->assertNotEmpty($this->combined, 'precondition: the script cache is on, so the page names combined files');
		$I->assertSame('function', $I->executeJS('return typeof window.jQuery;'),
			'precondition: the combined files are served, jQuery among them');

		$this->seeTheEditorFoundItsFiles($I, $case['engine'], 'submitnews-item');
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $engine the engine's folder name under the plugin's engines/
	 * @param string $id the editor area's id
	 * @return void
	 */
	private function seeTheEditorFoundItsFiles(\WebDriverTester $I, $engine, $id)
	{
		$I->seeEditorEngine($engine);
		$I->waitForEditor($id);
		$I->seeElement('#'.$id.'_ifr');

		$scripts = \Helper\Editor::ENGINE_SCRIPTS;
		$found = $I->executeJS(self::FOUND, array($id, $scripts[$engine]));

		$I->assertNotNull($found['folder'], 'the page loads the engine from the plugin\'s own folder');
		$I->assertSame($found['folder'], $found['base'], 'the engine takes its files from its folder on the page\'s own origin, whichever host served its script');
		$I->assertSame('.min', $found['suffix']);
		$named = $I->grabEditorOption($id, 'plugins');
		$I->assertNotEmpty($named, 'precondition: the configuration names plugins');
		$I->assertSame(array(), array_values(array_diff(preg_split('/\s+/', implode(' ', (array) $named), -1, PREG_SPLIT_NO_EMPTY), $found['loadedPlugins'])), 'every plugin the configuration names has loaded');
		$I->assertGreaterThan(0, $found['toolbarButtons'], 'the toolbar is drawn');
		$I->assertSame($found['folder'].self::$skins[$engine], $found['skin']);
		$I->assertGreaterThan(0, $found['skinRules'], 'the skin stylesheet has loaded');

		$asked = array();

		foreach ($found['requests'] as $request)
		{
			if (strpos(parse_url($request['address'], PHP_URL_PATH), self::ENGINES) === 0)
			{
				$asked[$request['address']] = $request['status'];
			}
		}

		$I->assertArrayHasKey($found['skin'], $asked, 'precondition: the page\'s record of its requests holds the engine\'s skin');
		$I->assertSame(array(), array_filter($asked, function ($status)
		{
			return $status !== 200;
		}), 'every file the editor asked for under the plugin\'s engines/ was there');
	}

	/**
	 * @param \WebDriverTester $I
	 * @return string[] names of the combined script and style files the page loads
	 */
	private function grabCombinedFiles(\WebDriverTester $I)
	{
		$addresses = array_merge(
			$I->grabMultiple('script[src*="/'.self::SCRIPT_CACHE.'"]', 'src'),
			$I->grabMultiple('link[href*="/'.self::SCRIPT_CACHE.'"]', 'href')
		);

		return array_map(function ($address)
		{
			return basename(parse_url($address, PHP_URL_PATH));
		}, $addresses);
	}
}
