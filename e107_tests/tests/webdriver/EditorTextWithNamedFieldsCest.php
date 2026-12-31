<?php

/**
 * A form's field or a picture may be called like a property that the editor reads from the form or the page, such as `nodeName` or `body`; the text can still be edited, and is handed over with that name.
 */
class EditorTextWithNamedFieldsCest
{
	use \Test\EditorEngineCases;

	const EDITOR = \Helper\NewsForm::BODY;

	/** User class nobody is in. */
	const NOBODY = 255;

	const TYPE = <<<'JS'
var editor = window.tinymce.get(arguments[0]);

editor.focus();
editor.selection.setCursorLocation(editor.dom.select('p')[0].firstChild, 0);
editor.nodeChanged();
editor.insertContent('typed');
editor.undoManager.add();
editor.undoManager.undo();
editor.undoManager.redo();
JS;

	const RESTORE_A_DRAFT = <<<'JS'
var editor = window.tinymce.get(arguments[0]);

editor.focus();
editor.setDirty(true);
editor.plugins.autosave.storeDraft();
editor.setContent('');
editor.plugins.autosave.restoreDraft();
JS;

	const PASTE = <<<'JS'
var editor = window.tinymce.get(arguments[0]);

editor.focus();
editor.setContent('');
editor.execCommand('mceInsertClipboardContent', false, {content: arguments[1], html: arguments[1]});
JS;

	const SHOW_SELECTED = 'document.body.innerHTML = arguments[0]; getSelection().selectAllChildren(document.body);';

	/** The words in the box, and the plain text of a copy of all of it. */
	const WORDS = <<<'JS'
var editor = window.tinymce.get(arguments[0]);

editor.selection.select(editor.getBody(), true);

return [editor.getBody().textContent, editor.selection.getContent({format: 'text'})];
JS;

	const DELETE_THE_FIRST_WORDS = <<<'JS'
var editor = window.tinymce.get(arguments[0]);

editor.focus();
editor.selection.select(editor.dom.select('p')[0].firstChild);
editor.execCommand('Delete');
JS;

	/** The text handed over, and the id and name of each element in it that has one. */
	const HANDED_OVER = <<<'JS'
var page = new DOMParser().parseFromString(window.tinymce.get(arguments[0]).getContent(), 'text/html');
var named = Array.prototype.slice.call(page.querySelectorAll('[id], [name]'));

return [page.body.textContent.replace(/\[\/?html\]|\s+/g, ''), named.map(function (element) { return [element.getAttribute('id'), element.getAttribute('name')]; })];
JS;

	/** The names of the properties that a form or the page has. */
	const PROPERTIES = <<<'JS'
var names = [];

[document, document.createElement('form')].forEach(function (owner) {
	for (; owner; owner = Object.getPrototypeOf(owner))
	{
		names = names.concat(Object.getOwnPropertyNames(owner));
	}
});

return names.filter(function (name, i) { return /^\w+$/.test(name) && names.indexOf(name) === i; });
JS;

	/** Those of some names that an element in the editor has as its name or id at this moment. */
	const LIVE = 'var tree = window.tinymce.get(arguments[0]).getDoc(); return arguments[1].filter(function (name) { return tree.querySelector("[name=\'" + name + "\'], [id=\'" + name + "\']"); });';

	/** What HugeRTE's sanitiser is handed for a text. */
	const GIVEN_TO_THE_SANITISER = <<<'JS'
var read = DOMParser.prototype.parseFromString;
var given;

DOMParser.prototype.parseFromString = function (text) {
	given = text;

	return read.apply(this, arguments);
};

try { window.tinymce.get(arguments[0]).setContent(arguments[1]); } finally { DOMParser.prototype.parseFromString = read; }

return given;
JS;

	/** What the editor hands over for a text it is given. */
	const SET_AND_READ = 'var editor = window.tinymce.get(arguments[0]); editor.setContent(arguments[1]); return editor.getContent();';

	const PUT_INTO_THE_HEADING = <<<'JS'
var editor = window.tinymce.get(arguments[0]);

editor.focus();
editor.selection.setCursorLocation(editor.dom.select('h2')[0].firstChild, 5);
editor.insertContent(arguments[1]);
JS;

	/** Puts the caret into the first words, or selects the anchor there is. */
	const AT_THE_ANCHOR = <<<'JS'
var editor = window.tinymce.get(arguments[0]);
var anchor = editor.dom.select('a')[0];

editor.focus();

if (anchor)
{
	editor.selection.select(anchor);
}
else
{
	editor.selection.setCursorLocation(editor.dom.select('p')[0].firstChild, 5);
}
JS;

	/** @var string[][] by engine, the Insert menu's item for an anchor and the button that confirms its dialog */
	private static $anchor = array(
		'tinymce4' => array('item' => 'Anchor', 'confirm' => 'Ok'),
		'hugerte'  => array('item' => 'Anchor...', 'confirm' => 'Save'),
	);

	/** The properties that HugeRTE's sanitiser reads from a form, and one that HugeRTE reads as it starts. */
	private static $readFromAForm = array('nodeName', 'textContent', 'removeChild', 'attributes', 'removeAttribute', 'removeAttributeNode', 'getAttributeNode', 'setAttribute', 'namespaceURI', 'insertBefore', 'hasChildNodes', 'nodeType', 'childNodes', 'getAttribute');

	/**
	 * The editor hands over the text of an administrator who may not post script as it is.
	 */
	public function _before(\WebDriverTester $I, \Codeception\Scenario $scenario)
	{
		$this->haveTheCasesEngine($I, $scenario);
		$I->haveSitePrefUntilAfter('post_script', self::NOBODY);
	}

	public function _after(\WebDriverTester $I)
	{
		$I->leaveEditorsClean();
		$I->restoreSitePrefs();
	}

	/**
	 * @return array[] by engine, a text, and the id and name of each element in it that has one
	 */
	protected function texts()
	{
		return $this->underEveryEngine(array(
			array('text' => '<form><p>first <input id="attributes" name="nodeName" type="text"></p></form>', 'named' => array(array('attributes', 'nodeName'))),
			array('text' => '<p>first <img id="createRange" name="body" src="#" alt=""></p>', 'named' => array(array('createRange', 'body'))),
			array('text' => '<div id="forms"><p id="title">first <a name="links"></a><a id="images"></a></p></div>', 'named' => array(array('forms', null), array('title', null), array(null, 'links'), array('images', null))),
			array('text' => '<form><p>first <input name="parentNode" type="text"><input name="childNodes" type="text"><input name="nodeName" type="text"></p></form>', 'named' => array(array(null, 'parentNode'), array(null, 'childNodes'), array(null, 'nodeName'))),
			array('text' => '<form action="/contact.php" method="post"><p>first <input name="name" type="text"> <input name="email" type="text"> <input name="title" type="text"> <textarea name="message"></textarea> <input name="submit" type="submit" value=""></p></form>', 'named' => array(array(null, 'name'), array(null, 'email'), array(null, 'title'), array(null, 'message'), array(null, 'submit'))),
			array('text' => '<p>first</p><form><p><input name="'.implode('" type="text"></p></form><form><p><input name="', self::$readFromAForm).'" type="text"></p></form>', 'named' => array_map(function ($name) { return array(null, $name); }, self::$readFromAForm)),
		));
	}

	/**
	 * @dataProvider texts
	 */
	public function aStoredTextCanBeEdited(\WebDriverTester $I, \Codeception\Example $example)
	{
		$I->haveTheEditorOpenedOn($example['text']);

		$I->executeJS(self::TYPE, array(self::EDITOR));

		$I->assertSame(array('typedfirst', $example['named']), $I->executeJS(self::HANDED_OVER, array(self::EDITOR)));
	}

	/**
	 * @dataProvider engines
	 */
	public function noFieldAnswersForAPropertyWhileTheTextIsInTheEditor(\WebDriverTester $I)
	{
		$I->haveTheEditorOpenedOn('<p>text</p>');
		$names = $I->executeJS(self::PROPERTIES);
		$I->assertContains('body', $names);
		$fields = array_map(function ($name) { return '<input type="text" id="'.$name.'" name="'.$name.'">'; }, $names);
		$I->executeJS('window.tinymce.get(arguments[0]).setContent(arguments[1]);', array(self::EDITOR, '[html]<form><p>first '.implode('', $fields).'</p></form>[/html]'));

		$I->executeJS(self::TYPE, array(self::EDITOR));

		$I->assertSame(array(), $I->executeJS(self::LIVE, array(self::EDITOR, $names)));
		$I->assertSame(array('typedfirst', array_map(function ($name) { return array($name, $name); }, $names)), $I->executeJS(self::HANDED_OVER, array(self::EDITOR)));
	}

	/**
	 * HugeRTE's sanitiser takes away such a name; TinyMCE 4 has none and keeps it.
	 *
	 * @example { "engine": "hugerte", "name": " name" }
	 * @example { "engine": "hugerte", "name": "a</textarea>b" }
	 */
	public function aNameThatOnlyLooksLikeAnotherIsStillTakenAway(\WebDriverTester $I, \Codeception\Example $field)
	{
		$I->haveTheEditorOpenedOn('<p>text</p>');
		$I->executeJS('window.tinymce.get(arguments[0]).setContent(arguments[1]);', array(self::EDITOR, '[html]<form><p>first <input type="text" name="'.$field['name'].'"><input type="text" name="name"></p></form>[/html]'));

		$I->executeJS(self::TYPE, array(self::EDITOR));

		$I->assertSame(array('typedfirst', array(array(null, 'name'))), $I->executeJS(self::HANDED_OVER, array(self::EDITOR)));
	}

	/**
	 * @example { "engine": "hugerte" }
	 */
	public function aTextWithoutSuchANameReachesTheSanitiserAsItIs(\WebDriverTester $I)
	{
		$text = "<pre>\n\n  text</pre><p id=\"intro\">first<br>second <input type=text name=\"email\"></p>";
		$I->haveTheEditorOpenedOn('<p>text</p>');

		$I->assertSame('<body>'.$text.'</body>', $I->executeJS(self::GIVEN_TO_THE_SANITISER, array(self::EDITOR, '[html]'.$text.'[/html]')));
	}

	/**
	 * @dataProvider engines
	 */
	public function aTextWithSuchANameKeepsItsBlankLines(\WebDriverTester $I)
	{
		$text = "<p>first <input name=\"%s\" type=\"text\"></p><pre>\n\n\n  code</pre><p><textarea name=\"message\">\n\nwords</textarea></p>";
		$I->haveTheEditorOpenedOn('<p>text</p>');

		$without = $I->executeJS(self::SET_AND_READ, array(self::EDITOR, '[html]'.sprintf($text, 'email').'[/html]'));
		$with = $I->executeJS(self::SET_AND_READ, array(self::EDITOR, '[html]'.sprintf($text, 'title').'[/html]'));

		$I->assertStringContainsString("\n\n  code", $without);
		$I->assertSame(str_replace('"email"', '"title"', $without), $with);
	}

	/**
	 * @dataProvider engines
	 */
	public function aHeadingKeepsItsIdWhenABlockIsPutIntoIt(\WebDriverTester $I)
	{
		$I->haveTheEditorOpenedOn('<h2 id="title">first words</h2>');

		$I->executeJS(self::PUT_INTO_THE_HEADING, array(self::EDITOR, '<h3 id="links">another</h3>'));

		$I->assertSame(array('firstanotherwords', array(array('links', null), array('title', null))), $I->executeJS(self::HANDED_OVER, array(self::EDITOR)));
	}

	/**
	 * The editor reads a table on its own when cells of it are copied.
	 *
	 * @dataProvider engines
	 */
	public function aTableThatIsReadOnItsOwnKeepsItsId(\WebDriverTester $I)
	{
		$I->haveTheEditorOpenedOn('<table id="title"><tbody><tr><td id="links">first</td></tr></tbody></table>');

		$read = $I->executeJS('var editor = window.tinymce.get(arguments[0]); return editor.serializer.serialize(editor.dom.select("table")[0]);', array(self::EDITOR));

		$I->assertStringContainsString('<table id="title">', $read);
		$I->assertStringContainsString('<td id="links">', $read);
	}

	/**
	 * @dataProvider engines
	 */
	public function anAnchorKeepsTheNameItIsGiven(\WebDriverTester $I, \Codeception\Example $case)
	{
		$dialog = $this->editorDialog($case['engine']);
		$I->haveTheEditorOpenedOn('<p>first words</p>');

		foreach(array('' => 'links', 'links' => 'images') as $shown => $name)
		{
			$I->executeJS(self::AT_THE_ANCHOR, array(self::EDITOR));
			$this->chooseFromEditorMenu($I, $case['engine'], self::EDITOR, 'Insert', self::$anchor[$case['engine']]['item']);
			$I->waitForElementVisible($dialog.'//input', 10);
			$I->seeInField($dialog.'//input', $shown);
			$I->fillField($dialog.'//input', $name);
			$I->click($dialog.'//button[normalize-space(.)="'.self::$anchor[$case['engine']]['confirm'].'"]');
			$I->waitForElementNotVisible($dialog, 10);

			$I->assertSame(array('firstwords', array(array($name, null))), $I->executeJS(self::HANDED_OVER, array(self::EDITOR)));
		}
	}

	/**
	 * @dataProvider engines
	 */
	public function aRestoredDraftCanBeEdited(\WebDriverTester $I)
	{
		$I->haveTheEditorOpenedOn('<form><p>first <input name="nodeName" type="text"></p></form>');

		$I->executeJS(self::RESTORE_A_DRAFT, array(self::EDITOR));
		$I->executeJS(self::TYPE, array(self::EDITOR));

		$I->assertSame(array('typedfirst', array(array(null, 'nodeName'))), $I->executeJS(self::HANDED_OVER, array(self::EDITOR)));
	}

	/**
	 * @return array[] by engine, a text that is pasted, and the id and name of the element in it that has one
	 */
	protected function pastes()
	{
		return $this->underEveryEngine(array(
			array('text' => '<form><p>first <input name="nodeName" type="text"></p></form>', 'named' => array(null, 'nodeName')),
			array('text' => '<p>first <img id="picture" name="createRange" src="#" alt=""></p>', 'named' => array('picture', 'createRange')),
		));
	}

	/**
	 * @dataProvider pastes
	 */
	public function aPastedTextCanBeEdited(\WebDriverTester $I, \Codeception\Example $example)
	{
		$I->haveTheEditorOpenedOn('<p>text</p>');

		$I->executeJS(self::PASTE, array(self::EDITOR, $example['text']));
		$I->executeJS(self::TYPE, array(self::EDITOR));

		$I->assertSame(array('typedfirst', array($example['named'])), $I->executeJS(self::HANDED_OVER, array(self::EDITOR)));
	}

	/**
	 * Copied and pasted with the keys; the site turns what the bbcode holds into words.
	 *
	 * @dataProvider engines
	 */
	public function aNameInPastedCodeIsShownAsItIs(\WebDriverTester $I)
	{
		$I->amSignedInAs();
		$I->amOnPage(\Helper\NewsForm::PAGE.'list');
		$I->executeJS(self::SHOW_SELECTED, array('<p>[code]<b id="title">word</b>[/code] <input name="name" type="text"></p>'));
		$I->pressKey('body', array('ctrl', 'c'));
		$I->haveTheEditorOpenedOn('<p>text</p>');

		$I->switchToIFrame('#'.self::EDITOR.\Helper\Editor::FRAME_SUFFIX);
		$I->click('p');
		$I->pressKey('body', array('ctrl', 'v'));
		$I->waitForElement('input', 10);
		$I->switchToIFrame();

		foreach($I->executeJS(self::WORDS, array(self::EDITOR)) as $words)
		{
			$I->assertStringContainsString('<b id="title">word</b>', $words);
		}

		$I->assertSame(array(), $I->executeJS(self::LIVE, array(self::EDITOR, array('name'))));
		$I->assertSame(array(array(null, 'name')), $I->executeJS(self::HANDED_OVER, array(self::EDITOR))[1]);
	}

	/**
	 * @dataProvider engines
	 */
	public function anEmptyMessageBoxStaysWhenTheWordsAboveItAreDeleted(\WebDriverTester $I)
	{
		$I->haveTheEditorOpenedOn('<form><p>first</p><p><textarea id="message" name="body" rows="5" cols="40"></textarea></p></form>');

		$I->executeJS(self::DELETE_THE_FIRST_WORDS, array(self::EDITOR));

		$I->assertSame(array('', array(array('message', 'body'))), $I->executeJS(self::HANDED_OVER, array(self::EDITOR)));
	}
}
