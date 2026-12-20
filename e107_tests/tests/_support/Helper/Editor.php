<?php

namespace Helper;

use Codeception\Module;
use Test\Poll;

/**
 * The visual editor as a browser meets it: one instance per editor area, keyed by the textarea's id.
 */
class Editor extends Module
{
	const ENGINE_SCRIPT = 'script[src*="/e107_plugins/tinymce4/engines/tinymce4/tinymce.min.js"]';

	/** For a script: the engine running the page's editors, by the global its own script sets. */
	const ENGINE = '(window.hugerte || window.tinymce)';

	const INITIALISED = 'var engine = '.self::ENGINE.'; var editor = engine && engine.get(arguments[0]); return !!(editor && editor.initialized);';

	const FORGET_CHANGES = 'var engine = '.self::ENGINE.'; engine && engine.get().forEach(function (editor) { if (editor.plugins.autosave) { editor.plugins.autosave.removeDraft(false); } editor.setDirty(false); });';

	const SAVE_ALL = self::ENGINE.'.triggerSave();';

	const CONTENT = 'return '.self::ENGINE.'.get(arguments[0]).getContent();';

	/** For executeJS with a text area's id and an option's name: the option, read where its engine keeps the options of an editor. */
	const OPTION = 'var editor = '.self::ENGINE.'.get(arguments[0]); return editor.options ? editor.options.get(arguments[1]) : editor.settings[arguments[1]];';

	const FOCUS = self::ENGINE.'.get(arguments[0]).focus();';

	const FRAME_SUFFIX = '_ifr';

	const RESTART = 'var engine = '.self::ENGINE.";\n".<<<'JS'
var id = arguments[0];
var draft = arguments[1];
var field = document.getElementById(id);
var editor = engine.get(id);
var request = new XMLHttpRequest();
var init = engine.init;
var given = null;

request.open('GET', document.querySelector('script[src*="/e107_plugins/tinymce4/wysiwyg.php"]').src, false);
request.send();
engine.init = function (options) {
	given = options;
};

try {
	(0, eval)(request.responseText);
} finally {
	engine.init = init;
}

var settings = engine.extend({}, given, {selector: '#' + id, autosave_restore_when_empty: draft !== null});
var key = settings.autosave_prefix.replace(/\{path\}/g, document.location.pathname).replace(/\{query\}/g, document.location.search).replace(/\{id\}/g, id);
var unloaded = null;

if (arguments[2]) {
	editor.save({format: 'raw', no_events: true, set_dirty: false});
	unloaded = field.value;
}

editor.remove();

if (draft !== null) {
	window.localStorage.setItem(key + 'draft', draft);
	window.localStorage.setItem(key + 'time', String(new Date().getTime()));
}

field.value = (unloaded === null) ? field.defaultValue : unloaded;

if (arguments[3]) {
	window.e107EditorEvents = [];
	engine.once('AddEditor', function (added) {
		added.editor.on('BeforeSetContent SetContent LoadContent BeforeGetContent GetContent PostProcess', function (e) {
			window.e107EditorEvents.push(e.type);
		});
	});
}

engine.init(settings);
JS;

	const EVENTS = 'return window.e107EditorEvents;';

	const RENDERED = 'document.getElementById(arguments[0]).defaultValue = arguments[1];';

	const NOTICES = 'return '.self::ENGINE.'.get(arguments[0]).notificationManager.getNotifications().map(function (notice) { return notice.getEl().textContent; }).join(" ");';

	const REMOVE = self::ENGINE.'.get(arguments[0]).remove();';

	/** For executeJS with a text area's id: its value, the text the page rendered into it and whether it says its save keeps an untouched text, keyed value, shown and marked. */
	const FIELD = 'var field = document.getElementById(arguments[0]); return {value: field.value, shown: field.defaultValue, marked: field.hasAttribute("data-keeps-untouched")};';

	/** For executeJS: the names the page's forms list as untouched. */
	const LISTED = 'return Array.prototype.map.call(document.querySelectorAll("input[type=hidden][name=\'e-untouched[]\']"), function (input) { return input.value; });';

	/** The script element that loads each engine, by the engine's folder name. */
	const ENGINE_SCRIPTS = array(
		'tinymce4' => self::ENGINE_SCRIPT,
		'hugerte'  => 'script[src*="/e107_plugins/tinymce4/engines/hugerte/hugerte.min.js"]',
	);

	/**
	 * Poll until the editor on the textarea with id $id reports initialised, and fail the test when it has not after $timeout seconds.
	 *
	 * @param string $id the textarea's id attribute, in which e107 writes a field name's underscores as hyphens
	 * @param int $timeout seconds
	 * @return void
	 */
	public function waitForEditor($id, $timeout = 20)
	{
		$browser = $this->getModule('WebDriver');

		$initialised = Poll::until(function () use ($browser, $id)
		{
			return $browser->executeJS(self::INITIALISED, array($id));
		}, $timeout);

		$this->assertTrue($initialised, 'the editor on #'.$id.' did not initialise within '.$timeout.' seconds');
	}

	/**
	 * Open the edit form of a news item with this text, as the main administrator, and wait for its editor on {@see NewsForm::BODY}.
	 *
	 * @param string $html
	 * @return void
	 */
	public function haveTheEditorOpenedOn($html)
	{
		$form = $this->getModule('\Helper\NewsForm');
		$id = $form->haveNewsItem(array('news_title' => 'Editor', 'news_body' => '[html]'.str_replace('"', '&quot;', $html).'[/html]'));

		$this->getModule('\Helper\AdminLogin')->amSignedInAs();
		$form->amEditingNewsItem($id);
		$this->waitForEditor(NewsForm::BODY);
	}

	/**
	 * Forget the drafts and changes of every editor on the page, so that leaving the page asks nothing.
	 *
	 * @return void
	 */
	public function leaveEditorsClean()
	{
		$this->getModule('WebDriver')->executeJS(self::FORGET_CHANGES);
	}

	/**
	 * Assert the page loaded the named engine's script and no other engine's.
	 *
	 * @param string $engine the engine's folder name under the plugin's engines/
	 * @return void
	 */
	public function seeEditorEngine($engine)
	{
		$browser = $this->getModule('WebDriver');

		foreach (self::ENGINE_SCRIPTS as $name => $script)
		{
			if ($name === $engine)
			{
				$browser->seeElementInDOM($script);
			}
			else
			{
				$browser->dontSeeElementInDOM($script);
			}
		}
	}

	/**
	 * Have every editor on the page write its content back to its field, as submitting the form does.
	 *
	 * @return void
	 */
	public function saveEditors()
	{
		$this->getModule('WebDriver')->executeJS(self::SAVE_ALL);
	}

	/**
	 * @param string $id the textarea's id attribute
	 * @return string what the editor on #$id hands a caller that asks for its content outside a save, converted for storage
	 */
	public function grabEditorContent($id)
	{
		return $this->getModule('WebDriver')->executeJS(self::CONTENT, array($id));
	}

	/**
	 * @param string $id the textarea's id attribute
	 * @return string what the notices over the editor on #$id say
	 */
	public function grabEditorNotices($id)
	{
		return $this->getModule('WebDriver')->executeJS(self::NOTICES, array($id));
	}

	/**
	 * @param string $id the textarea's id attribute
	 * @param string $option an option of the editor's configuration
	 * @return mixed what the editor on #$id was given for it, as its engine holds it
	 */
	public function grabEditorOption($id, $option)
	{
		return $this->getModule('WebDriver')->executeJS(self::OPTION, array($id, $option));
	}

	/**
	 * Type $text with key events where the editing area of the editor on #$id begins.
	 *
	 * @param string $id the textarea's id attribute
	 * @param string $text
	 * @return void
	 */
	public function typeInEditor($id, $text)
	{
		$browser = $this->getModule('WebDriver');

		$browser->executeJS(self::FOCUS, array($id));
		$browser->switchToIFrame('#'.$id.self::FRAME_SUFFIX);
		$browser->pressKey('body', $text);
		$browser->switchToIFrame();
	}

	/**
	 * Start the editor on #$id again over what the page rendered into its field and a stored draft of $html, with the engine told to restore a draft into an empty editor, and wait for it; what the page rendered has to leave the editor empty.
	 *
	 * @param string $id the textarea's id attribute
	 * @param string $html the draft, as the editor holds content
	 * @return void
	 */
	public function haveEditorRestartedOverDraft($id, $html)
	{
		$this->restartEditor($id, $html, false);
	}

	/**
	 * Start the editor on #$id again over $text, as if the page had rendered that into its field, and wait for it.
	 *
	 * @param string $id the textarea's id attribute
	 * @param string $text
	 * @return void
	 */
	public function haveEditorRestartedOver($id, $text)
	{
		$this->getModule('WebDriver')->executeJS(self::RENDERED, array($id, $text));
		$this->restartEditor($id, null, false);
	}

	/**
	 * Start the editor on #$id again over a field that holds what the engine writes into it when the page unloads, and wait for it.
	 *
	 * @param string $id the textarea's id attribute
	 * @return void
	 */
	public function haveEditorRestartedOverItsUnloadedField($id)
	{
		$this->restartEditor($id, null, true);
	}

	/**
	 * Take the editor on #$id away and leave its text area, as a script that switches the editor off does.
	 *
	 * @param string $id the textarea's id attribute
	 * @return void
	 */
	public function removeEditor($id)
	{
		$this->getModule('WebDriver')->executeJS(self::REMOVE, array($id));
	}

	/**
	 * Assert the text area #$id holds its editor's own output: what the editor hands a caller outside a save, or $output where the editor handed that before it was taken away.
	 *
	 * @param string $id the textarea's id attribute
	 * @param string|null $output what the editor handed out before it was taken away; null while it is there to ask
	 * @return void
	 */
	public function seeTextAreaHoldsItsEditorsOutput($id, $output = null)
	{
		$field = $this->getModule('WebDriver')->executeJS(self::FIELD, array($id));

		$this->assertSame(($output === null) ? $this->grabEditorContent($id) : $output, $field['value'], 'the text area of #'.$id.' holds its editor\'s own output');
	}

	/**
	 * Start the editor on #$id again over what the page rendered into its field, and wait for it.
	 *
	 * @param string $id the textarea's id attribute
	 * @return string[] the content events the editor fired while it started, in order and in lower case
	 */
	public function grabEditorStartUpEvents($id)
	{
		$this->restartEditor($id, null, false, true);

		return $this->getModule('WebDriver')->executeJS(self::EVENTS);
	}

	/**
	 * @param string $id the textarea's id attribute
	 * @param string|null $draft HTML to store as the engine's draft and have restored into an empty editor; null for none
	 * @param bool $unloaded whether the editor starts again over the engine's unload-time serialisation in place of what the page rendered into the field
	 * @param bool $logged whether the new editor's content events are logged from its creation on
	 * @return void
	 */
	private function restartEditor($id, $draft, $unloaded, $logged = false)
	{
		$this->getModule('WebDriver')->executeJS(self::RESTART, array($id, $draft, $unloaded, $logged));
		$this->waitForEditor($id);
	}
}
