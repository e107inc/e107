<?php

/**
 * A form's field or a picture may be called like a property that the editor reads from the form or the page, such as `nodeName` or `body`; the text can still be edited, and is handed over with that name.
 */
class EditorTextWithNamedFieldsCest
{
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
editor.execCommand('mceInsertClipboardContent', false, {content: arguments[1]});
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

	/**
	 * The editor hands over the text of an administrator who may not post script as it is.
	 */
	public function _before(\WebDriverTester $I)
	{
		$I->haveSitePrefUntilAfter('post_script', self::NOBODY);
	}

	public function _after(\WebDriverTester $I)
	{
		$I->leaveEditorsClean();
		$I->restoreSitePrefs();
	}

	/**
	 * @example { "text": "<form><p>first <input id=\"attributes\" name=\"nodeName\" type=\"text\"></p></form>", "named": [["attributes", "nodeName"]] }
	 * @example { "text": "<p>first <img id=\"createRange\" name=\"body\" src=\"#\" alt=\"\"></p>", "named": [["createRange", "body"]] }
	 * @example { "text": "<form><p>first <input name=\"parentNode\" type=\"text\"><input name=\"childNodes\" type=\"text\"><input name=\"nodeName\" type=\"text\"></p></form>", "named": [[null, "parentNode"], [null, "childNodes"], [null, "nodeName"]] }
	 */
	public function aStoredTextCanBeEdited(\WebDriverTester $I, \Codeception\Example $example)
	{
		$I->haveTheEditorOpenedOn($example['text']);

		$I->executeJS(self::TYPE, array(self::EDITOR));

		$I->assertSame(array('typedfirst', $example['named']), $I->executeJS(self::HANDED_OVER, array(self::EDITOR)));
	}

	public function aRestoredDraftCanBeEdited(\WebDriverTester $I)
	{
		$I->haveTheEditorOpenedOn('<form><p>first <input name="nodeName" type="text"></p></form>');

		$I->executeJS(self::RESTORE_A_DRAFT, array(self::EDITOR));
		$I->executeJS(self::TYPE, array(self::EDITOR));

		$I->assertSame(array('typedfirst', array(array(null, 'nodeName'))), $I->executeJS(self::HANDED_OVER, array(self::EDITOR)));
	}

	/**
	 * @example { "text": "<form><p>first <input name=\"nodeName\" type=\"text\"></p></form>", "named": [null, "nodeName"] }
	 * @example { "text": "<p>first <img id=\"picture\" name=\"createRange\" src=\"#\" alt=\"\"></p>", "named": ["picture", "createRange"] }
	 */
	public function aPastedTextCanBeEdited(\WebDriverTester $I, \Codeception\Example $example)
	{
		$I->haveTheEditorOpenedOn('<p>text</p>');

		$I->executeJS(self::PASTE, array(self::EDITOR, $example['text']));
		$I->executeJS(self::TYPE, array(self::EDITOR));

		$I->assertSame(array('typedfirst', array($example['named'])), $I->executeJS(self::HANDED_OVER, array(self::EDITOR)));
	}

	public function anEmptyMessageBoxStaysWhenTheWordsAboveItAreDeleted(\WebDriverTester $I)
	{
		$I->haveTheEditorOpenedOn('<form><p>first</p><p><textarea id="message" name="body" rows="5" cols="40"></textarea></p></form>');

		$I->executeJS(self::DELETE_THE_FIRST_WORDS, array(self::EDITOR));

		$I->assertSame(array('', array(array('message', 'body'))), $I->executeJS(self::HANDED_OVER, array(self::EDITOR)));
	}
}
