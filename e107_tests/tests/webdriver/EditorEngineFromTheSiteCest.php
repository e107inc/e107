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

	const DIALOG = <<<'JS'
var dialog = document.evaluate(arguments[0], document, null, XPathResult.FIRST_ORDERED_NODE_TYPE, null).singleNodeValue;
var frames = dialog ? Array.prototype.slice.call(dialog.querySelectorAll('iframe')) : [];
var documentOfItsOwn = function (frame) { return frame.contentDocument && frame.contentDocument.querySelector('iframe[srcdoc]'); };
frames = frames.concat(frames.map(documentOfItsOwn).filter(Boolean));
var readable = frames.filter(function (frame) { return frame.contentDocument !== null; });
var loaded = function (frame) {
	var styles = Array.prototype.slice.call(frame.contentDocument.querySelectorAll('link[rel="stylesheet"][href]'));
	var asked = frame.contentWindow.performance.getEntriesByType('resource').map(function (entry) { return entry.name; });

	return frame.contentDocument.readyState === 'complete'
		&& (/^https?:/.test(frame.src) ? frame.contentWindow.location.href !== 'about:blank' : styles.length > 0 || documentOfItsOwn(frame) !== null)
		&& styles.every(function (style) { return asked.indexOf(style.href) !== -1; });
};
if (!dialog || !readable.every(loaded)) {
	return null;
}
return {
	frames: readable.map(function (frame) {
		return frame.contentWindow.performance.getEntriesByType('resource').map(function (entry) {
			return {address: entry.name, status: entry.responseStatus};
		});
	}),
	unread: frames.filter(function (frame) { return frame.contentDocument === null; }).map(function (frame) { return frame.srcdoc ? 'srcdoc' : frame.src.split(',')[0]; })
};
JS;

	const KEPT_FOR = <<<'JS'
var request = new XMLHttpRequest();

request.open('GET', document.querySelector('script[src*="/e107_plugins/tinymce4/wysiwyg.php"]').src, false);
request.send();

return request.getResponseHeader('Cache-Control');
JS;

	const CLOSE_DIALOG = \Helper\Editor::ENGINE.'.get(arguments[0]).windowManager.close();';

	/** @var string[] the toolbar buttons of the template a main administrator is given whose dialogs come from the engine or from e107, by tooltip; e107's video dialog is opened in {@see EditorGlueCest}, which declares the request its page has the server make */
	private static $dialogButtons = array('Insert/edit link', 'Insert/edit image', 'Insert/edit media', 'Insert template', 'Preview', 'Source code', 'Insert Media-Manager Image', 'Insert Media-Manager Glyph');

	/** @var string[][] by engine, the menu items of that template that open a dialog, by menu */
	private static $dialogItems = array(
		'tinymce4' => array('Insert' => array('Special character', 'Anchor', 'e107 BBcode'), 'Edit' => array('Find and replace')),
		'hugerte'  => array('Insert' => array('Special character...', 'Anchor...', 'e107 BBcode'), 'Edit' => array('Find and replace...')),
	);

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
		$this->seeEveryDialogFoundItsFiles($I, $case['engine'], \Helper\NewsForm::BODY);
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
		$this->seeEveryDialogFoundItsFiles($I, $case['engine'], 'submitnews-item');
	}

	/**
	 * A host's own `session.cache_limiter` can let the browser keep the editor's configuration for hours.
	 *
	 * @dataProvider engines
	 */
	public function theEditorStartsAfterAChangeOfEngineWhereTheBrowserKeepsItsConfiguration(\WebDriverTester $I, \Codeception\Example $case)
	{
		$I->writeAppFile('e107_plugins/tinymce4/.htaccess', "php_value session.cache_limiter public\n");
		$I->amSignedInAs();

		$this->openEditorUnder($I, $case['engine'] === 'hugerte' ? 'tinymce4' : 'hugerte', \Helper\NewsForm::CREATE, \Helper\NewsForm::BODY);
		$I->assertStringStartsWith('public, max-age=', $I->executeJS(self::KEPT_FOR), 'precondition: the browser may keep the configuration');

		$this->openEditorUnder($I, $case['engine'], \Helper\NewsForm::CREATE, \Helper\NewsForm::BODY);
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

		$found = $this->grabWhatTheEditorFound($I, $engine, $id);

		$I->assertNotNull($found['folder'], 'the page loads the engine from the plugin\'s own folder');
		$I->assertSame($found['folder'], $found['base'], 'the engine takes its files from its folder on the page\'s own origin, whichever host served its script');
		$I->assertSame('.min', $found['suffix']);
		$named = $I->grabEditorOption($id, 'plugins');
		$I->assertNotEmpty($named, 'precondition: the configuration names plugins');
		$I->assertSame(array(), array_values(array_diff(preg_split('/\s+/', implode(' ', (array) $named), -1, PREG_SPLIT_NO_EMPTY), $found['loadedPlugins'])), 'every plugin the configuration names has loaded');
		$I->assertGreaterThan(0, $found['toolbarButtons'], 'the toolbar is drawn');
		$I->assertSame($found['folder'].self::$skins[$engine], $found['skin']);
		$I->assertGreaterThan(0, $found['skinRules'], 'the skin stylesheet has loaded');

		$asked = self::askedOfTheEngines($found['requests']);

		$I->assertArrayHasKey($found['skin'], $asked, 'precondition: the page\'s record of its requests holds the engine\'s skin');
		$I->assertSame(array(), self::notThere($asked), 'every file the editor asked for under the plugin\'s engines/ was there');
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $engine
	 * @param string $id the editor area's id
	 * @return array what {@see EditorEngineFromTheSiteCest::FOUND} reads of the editor
	 */
	private function grabWhatTheEditorFound(\WebDriverTester $I, $engine, $id)
	{
		$scripts = \Helper\Editor::ENGINE_SCRIPTS;

		return $I->executeJS(self::FOUND, array($id, $scripts[$engine]));
	}

	/**
	 * Open each dialog of the editor's toolbar and menus once, and see every file the page, the editor and each dialog's own frames asked for under the plugin's engines/ answer.
	 *
	 * @param \WebDriverTester $I
	 * @param string $engine
	 * @param string $id the editor area's id
	 * @return void
	 */
	private function seeEveryDialogFoundItsFiles(\WebDriverTester $I, $engine, $id)
	{
		$requests = array();
		$opened = array();

		foreach (self::$dialogButtons as $label)
		{
			$this->pressEditorButton($I, $engine, $id, $label);
			$opened[$label] = $this->grabDialogRequestsAndClose($I, $engine, $id);
		}

		foreach (self::$dialogItems[$engine] as $menu => $items)
		{
			foreach ($items as $item)
			{
				$this->chooseFromEditorMenu($I, $engine, $id, $menu, $item);
				$opened[$item] = $this->grabDialogRequestsAndClose($I, $engine, $id);
			}
		}

		$I->assertSame(array(), array_keys(array_filter($opened, function ($dialog)
		{
			return $dialog === false;
		})), 'precondition: the frames of every dialog loaded');

		foreach ($opened as $label => $dialog)
		{
			foreach ($dialog['frames'] as $frame)
			{
				$requests = array_merge($requests, $frame);
			}

			$I->assertSame(array(), array_filter($dialog['unread'], function ($address)
			{
				return strpos($address, 'data:') !== 0 && $address !== 'srcdoc';
			}), 'the only frames of '.$label.' whose record the page cannot read are documents of their own, given with the frame');
		}

		$found = $this->grabWhatTheEditorFound($I, $engine, $id);
		$asked = self::askedOfTheEngines(array_merge($found['requests'], $requests));

		$I->assertNotEmpty(self::askedOfTheEngines($requests), 'precondition: the dialogs\' own frames asked the engine\'s folder for something');
		$I->assertSame(array(), self::notThere($asked), 'every file the editor and its dialogs asked for under the plugin\'s engines/ was there');
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $engine
	 * @param string $id the editor area's id
	 * @return array|false under frames, what each frame of the dialog that has just opened asked for once each had loaded; false if one never did
	 */
	private function grabDialogRequestsAndClose(\WebDriverTester $I, $engine, $id)
	{
		$dialog = $this->editorDialog($engine);
		$I->waitForElementVisible($dialog, 10);

		$frames = \Test\Poll::until(function () use ($I, $dialog)
		{
			return $I->executeJS(EditorEngineFromTheSiteCest::DIALOG, array($dialog));
		}, 20);

		$I->executeJS(self::CLOSE_DIALOG, array($id));
		$I->waitForElementNotVisible($dialog, 10);

		return $frames;
	}

	/**
	 * @param array[] $requests each an address and the status it answered with
	 * @return int[] by address, the status of each request under the plugin's engines/
	 */
	private static function askedOfTheEngines(array $requests)
	{
		$asked = array();

		foreach ($requests as $request)
		{
			if (strpos(parse_url($request['address'], PHP_URL_PATH), self::ENGINES) === 0)
			{
				$asked[$request['address']] = $request['status'];
			}
		}

		return $asked;
	}

	/**
	 * @param int[] $asked by address, the status each answered with
	 * @return int[] those that did not answer 200
	 */
	private static function notThere(array $asked)
	{
		return array_filter($asked, function ($status)
		{
			return $status !== 200;
		});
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
