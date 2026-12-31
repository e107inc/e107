<?php

/**
 * Each editor plugin of e107's own that runs under both engines, as the site serves it, registers itself once with each engine the page has, under either name and under both.
 */
class EditorPluginRegistrationCest
{
	/** @var string[] by the name each registers under, the plugin's file as the site serves it */
	private static $plugins = array(
		'e107'    => '/e107_plugins/tinymce4/plugins/e107/plugin.js',
		'smileys' => '/e107_plugins/tinymce4/plugins/smileys/plugin.js',
	);

	const REGISTER = <<<'JS'
var named = arguments[0];
var request = new XMLHttpRequest();
var engines = {};
var page = {};

request.open('GET', arguments[1], false);
request.send();

Object.keys(named).forEach(function (name) {
	var label = named[name];

	if (label === null) {
		page[name] = {};
		return;
	}

	if (!engines[label]) {
		engines[label] = {added: [], PluginManager: {add: function (id, plugin) {
			engines[label].added.push([id, typeof plugin]);
		}}, init: function () {}};

		if (label === 'no init') {
			delete engines[label].init;
		}

		if (label === 'init alone') {
			delete engines[label].PluginManager;
		}
	}

	page[name] = engines[label];
});

new Function('window', request.responseText)(page);

var added = {};

Object.keys(engines).forEach(function (label) {
	added[label] = engines[label].added;
});

return {status: request.status, added: added};
JS;

	/** The class in a page's TinyMCE 4, whether the editor's plugin is one, and whether a script can make a class of its own from it. */
	const PLUGIN_CLASS = <<<'JS'
var plugins = window.tinymce.plugins || {};
var plugin = window.tinymce.get(arguments[0]).plugins.e107;

window.tinymce.create('tinymce.plugins.Another:tinymce.plugins.e107Plugin', {});

return [typeof plugins.e107Plugin, plugin instanceof plugins.e107Plugin, typeof plugins.Another.prototype.init];
JS;

	/**
	 * @return array[] each plugin, and by the global names the page sets, what each name holds: an engine, null for an empty object, `no init` for an engine without its init function, `init alone` for that function and nothing else
	 */
	protected function pages()
	{
		$pages = array();

		foreach(array_keys(self::$plugins) as $plugin)
		{
			foreach(array(
				array('tinymce' => 'TinyMCE 4', 'hugerte' => 'HugeRTE'),
				array('tinymce' => 'HugeRTE', 'hugerte' => 'HugeRTE'),
				array('tinymce' => 'TinyMCE 4'),
				array('hugerte' => 'HugeRTE'),
				array('tinymce' => null, 'hugerte' => 'HugeRTE'),
				array('tinymce' => 'TinyMCE 4', 'hugerte' => null),
				array('tinymce' => 'no init', 'hugerte' => 'HugeRTE'),
				array('tinymce' => 'TinyMCE 4', 'hugerte' => 'no init'),
				array('tinymce' => 'init alone', 'hugerte' => 'HugeRTE'),
			) as $named)
			{
				$pages[] = array('plugin' => $plugin, 'named' => $named);
			}
		}

		return $pages;
	}

	/**
	 * @dataProvider pages
	 */
	public function eachEngineOnThePageGetsThePluginOnce(\WebDriverTester $I, \Codeception\Example $page)
	{
		$I->amOnPage('/');

		$found = $I->executeJS(self::REGISTER, array($page['named'], self::$plugins[$page['plugin']]));

		$expected = array_fill_keys(array_values(array_filter($page['named'])), array(array($page['plugin'], 'function')));
		$expected = array_merge($expected, array_fill_keys(array_intersect(array('no init', 'init alone'), $page['named']), array()));
		$added = $found['added'];
		ksort($expected);
		ksort($added);

		$I->assertSame(200, $found['status'], 'precondition: the site serves the plugin');
		$I->assertSame($expected, $added);
	}

	public function aScriptFindsThePluginsClassUnderTinyMce4(\WebDriverTester $I)
	{
		$I->haveTheEditorOpenedOn('<p>text</p>');

		$found = $I->executeJS(self::PLUGIN_CLASS, array(\Helper\NewsForm::BODY));
		$I->leaveEditorsClean();

		$I->assertSame(array('function', true, 'function'), $found);
	}
}
