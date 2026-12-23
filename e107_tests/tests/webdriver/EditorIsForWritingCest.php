<?php

/**
 * What a text does on the site it does on the site, not in the admin's page while somebody writes it, and the text keeps all it was given.
 */
class EditorIsForWritingCest
{
	const EDITOR = \Helper\NewsForm::BODY;

	/** User class nobody is in. */
	const NOBODY = 255;

	/** Notes on the admin's page that it ran. */
	const NOTE = 'top.ranWhileWriting = true';

	const PICTURE = '../e107_images/generic/blank.gif';

	const RAN = 'return window.ranWhileWriting === true;';

	const PASTED_INTO_A_CELL = <<<'JS'
var editor = window.tinymce.get(arguments[0]);

editor.focus();
editor.selection.setCursorLocation(editor.dom.select('td')[0].firstChild, 3);
editor.execCommand('mceInsertClipboardContent', false, {content: arguments[1]});

return editor.dom.select('td').map(function (cell) { return cell.innerHTML; });
JS;

	const HANDED_OVER = 'window.tinymce.triggerSave(); return document.getElementById(arguments[0]).value;';

	/** The event attributes that elements in the editor have at this moment. */
	const EVENT_ATTRIBUTES = <<<'JS'
var names = [];
var read = function (tree) {
	tree.querySelectorAll('*').forEach(function (element) {
		names = names.concat(Element.prototype.getAttributeNames.call(element));

		if (element.nodeName === 'TEMPLATE')
		{
			read(element.content);
		}
	});
};

read(window.tinymce.get(arguments[0]).getDoc());

return names.filter(function (name) { return /^on/.test(name); });
JS;

	const INDENTED = <<<'JS'
var editor = window.tinymce.get(arguments[0]);

editor.focus();
editor.selection.setCursorLocation(editor.dom.select('li.last')[0].firstChild, 0);
try { editor.execCommand('Indent'); } catch (error) {}
JS;

	/**
	 * The editor keeps the text of an administrator who may not post script as it is.
	 */
	public function _before(\WebDriverTester $I)
	{
		$I->haveSitePrefUntilAfter('post_script', self::NOBODY);
	}

	public function _after(\WebDriverTester $I)
	{
		$I->executeJS('window.tinymce.editors.forEach(function (editor) { if (editor.plugins.autosave) { editor.plugins.autosave.removeDraft(false); } editor.setDirty(false); });');
		$I->restoreSitePrefs();
	}

	public function whatATextDoesOnAClickWaitsForTheSite(\WebDriverTester $I)
	{
		$text = '<p><b onclick="'.self::NOTE.'">text</b></p>';
		$this->haveTheEditorOpenedOn($I, $text);

		$I->executeJS('window.tinymce.get(arguments[0]).dom.select("b")[0].click();', array(self::EDITOR));

		$I->assertFalse($I->executeJS(self::RAN));
		$I->assertStringContainsString($text, $I->executeJS(self::HANDED_OVER, array(self::EDITOR)));
	}

	/**
	 * @example { "pasted": "<table><tbody><tr><td>new</td></tr></tbody></table>", "cells": ["new", "beside"] }
	 * @example { "pasted": "<table border=1 class=\"list\"><colgroup><col width=\"40\"></colgroup><tbody><tr><td colspan=\"1\"><p align=\"left\"><b>new</b> &amp; <a href=\"/page\">link</a></p></td></tr></tbody></table>", "cells": ["<p align=\"left\"><b>new</b> &amp; <a href=\"/page\">link</a></p>", "beside"] }
	 * @example { "pasted": "<table><tbody><tr><td x:num=\"2\"><img src=\"/page.gif\" alt=\"\">new</td></tr></tbody></table>", "cells": ["<img src=\"/page.gif\" alt=\"\">new", "beside"] }
	 * @example { "pasted": "<table><tbody><tr><td><ins>new</ins> <x-bbcode alt=\"W2JdYm9sZFsvYl0=\"><strong class=\"bbcode\">bold</strong></x-bbcode></td></tr></tbody></table>", "cells": ["<ins>new</ins> <x-bbcode alt=\"W2JdYm9sZFsvYl0=\"><strong class=\"bbcode\">bold</strong></x-bbcode>", "beside"] }
	 */
	public function aTablePastedIntoACellTakesItsPlaceAmongTheCells(\WebDriverTester $I, \Codeception\Example $table)
	{
		$this->haveTheEditorOpenedOn($I, '<table><tbody><tr><td>old</td><td>beside</td></tr></tbody></table>');

		$I->assertSame($table['cells'], $I->executeJS(self::PASTED_INTO_A_CELL, array(self::EDITOR, $table['pasted'])));
	}

	/**
	 * @example { "pasted": "<img src=\"%s\" onload=\"%s\">", "cells": 2 }
	 * @example { "pasted": "<table><tbody><tr><td>new <img src=\"%s\" onload=\"%s\"></td></tr></tbody></table>", "cells": 3 }
	 */
	public function aPictureThatDoesSomethingIsPastedIntoACellAsItIs(\WebDriverTester $I, \Codeception\Example $picture)
	{
		$this->haveTheEditorOpenedOn($I, '<table><tbody><tr><td>old</td><td>beside</td></tr></tbody></table>');
		$cells = $I->executeJS(self::PASTED_INTO_A_CELL, array(self::EDITOR, sprintf($picture['pasted'], self::PICTURE, self::NOTE)));
		$this->waitForThePictures($I);

		$I->assertCount($picture['cells'], $cells);
		$I->assertStringContainsString('onload', $cells[0]);
		$I->assertFalse($I->executeJS(self::RAN));
	}

	/**
	 * @example { "html": "<p class=\"lead\" onclick=\"a()\" title=\"t\">one <a title=\"two\" onmouseover=\"b()\" href=\"/page\" onfocusin=\"c()\" rel=\"nofollow\">two</a></p>" }
	 * @example { "html": "<p><svg onclick=\"a()\" width=\"9\"><title>a <b onclick=\"b()\" class=\"c\">drawing</b></title></svg></p>" }
	 * @example { "html": "<div><template><p onclick=\"a()\" class=\"c\">template</p></template></div>" }
	 * @example { "html": "<p data-mce-e107-onclick=\"a()\" onclick=\"b()\" e107-onclick=\"c()\">a name of its own</p>" }
	 */
	public function aTextLeavesTheEditorAsItCame(\WebDriverTester $I, \Codeception\Example $text)
	{
		$this->haveTheEditorOpenedOn($I, $text['html']);

		$I->assertSame(array(), $I->executeJS(self::EVENT_ATTRIBUTES, array(self::EDITOR)));

		$handedOver = $I->executeJS(<<<'JS'
var editor = window.tinymce.get(arguments[0]);
var draft = editor.getContent({format: 'raw', no_events: true});

editor.execCommand('mceCodeEditor');
var source = editor.windowManager.getWindows()[0].find('#code').value();
editor.windowManager.close();
var serialised = editor.serializer.serialize(editor.getBody(), {getInner: true});
var dragged = new DataTransfer();
dragged.setData('text/html', editor.getBody().innerHTML);
editor.getBody().dispatchEvent(new (editor.getWin().DragEvent)('dragstart', {bubbles: true, dataTransfer: dragged}));
dragged = dragged.getData('text/html');
editor.setContent(arguments[1], {format: 'raw'});
window.tinymce.triggerSave();

return [draft, source, serialised, dragged, document.getElementById(arguments[0]).value];
JS
			, array(self::EDITOR, $text['html']));

		foreach ($handedOver as $html)
		{
			$I->assertStringContainsString($text['html'], str_replace(array("\n", ' data-mce-href="/page"'), '', $html));
		}

		$I->assertSame(array(), $I->executeJS(self::EVENT_ATTRIBUTES, array(self::EDITOR)));
	}

	public function aTextThatWasInsertedIsOneStepToUndo(\WebDriverTester $I)
	{
		$this->haveTheEditorOpenedOn($I, '<p>text</p>');

		$I->executeJS('window.tinymce.get(arguments[0]).insertContent(arguments[1]);', array(self::EDITOR, '<b onclick="a()">inserted</b>'));

		$I->assertTrue($I->executeJS('return window.tinymce.get(arguments[0]).undoManager.add() === null;', array(self::EDITOR)));
	}

	/**
	 * @example { "field": "insertBefore" }
	 * @example { "field": "removeAttribute" }
	 */
	public function aPictureInAListWaitsForTheSiteWhileTheListIsIndented(\WebDriverTester $I, \Codeception\Example $form)
	{
		$list = '<form><ol><ul><li>first <img src="'.self::PICTURE.'" onload="'.self::NOTE.'"></li></ul><li>second</li><li class="last">last</li></ol><input name="insertBefore"></form>';
		$this->haveTheEditorOpenedOn($I, '<p>text</p>');

		$I->executeJS('try { window.tinymce.get(arguments[0]).execCommand("mceInsertClipboardContent", false, {content: arguments[1]}); } catch (error) {}', array(self::EDITOR, '<form><input name="'.$form['field'].'"></form>'.$list));
		$I->assertSame(array(), $I->executeJS(self::EVENT_ATTRIBUTES, array(self::EDITOR)));

		$I->executeJS(self::INDENTED, array(self::EDITOR));
		$this->waitForThePictures($I);
		$I->assertFalse($I->executeJS(self::RAN));
	}

	public function undoPutsBackAFormWithAFieldBesideIt(\WebDriverTester $I)
	{
		$form = '<form id="f"><p class="word">word <img src="'.self::PICTURE.'" onload="'.self::NOTE.'"></p></form>';
		$this->haveTheEditorOpenedOn($I, $form.'<p><input form="f" name="parentNode"></p><!-- </iframe> -->');

		$undone = $I->executeJS(<<<'JS'
var editor = window.tinymce.get(arguments[0]);
var word = function () { return editor.getDoc().querySelector('.word').textContent; };
var words = [word()];

editor.undoManager.add();
editor.getDoc().querySelector('.word').firstChild.data = 'another ';
editor.undoManager.add();
words.push(word());
try { editor.undoManager.undo(); } catch (error) {}
words.push(word());

return words;
JS
			, array(self::EDITOR));
		$this->waitForThePictures($I);

		$I->assertSame(array('word ', 'another ', 'word '), $undone);
		$I->assertFalse($I->executeJS(self::RAN));
	}

	public function aFormKeepsItsTitleInADraft(\WebDriverTester $I)
	{
		$this->haveTheEditorOpenedOn($I, '<form title="about data-mce-selected=" class="contact"><input name="attributes"></form>');

		$I->assertStringContainsString('<form title="about data-mce-selected =" class="contact">',
			$I->executeJS('return window.tinymce.get(arguments[0]).getContent({format: "raw", no_events: true});', array(self::EDITOR)));
	}

	public function theStatusBarShowsAnObjectsNameAsText(\WebDriverTester $I)
	{
		$this->haveTheEditorOpenedOn($I, '<p>one <b>two</b></p>');

		$path = $I->executeJS(<<<'JS'
var editor = window.tinymce.get(arguments[0]);
var shown = function (name) {
	editor.dom.setAttrib(editor.dom.select('b')[0], 'data-mce-object', name);
	editor.selection.setCursorLocation(editor.dom.select('p')[0].firstChild, 0);
	editor.nodeChanged();
	editor.selection.setCursorLocation(editor.dom.select('b')[0].firstChild, 0);
	editor.nodeChanged();

	return Array.prototype.map.call(editor.getContainer().querySelectorAll('.mce-path-item'), function (item) { return [item.children.length, item.textContent]; });
};

return [shown(null), shown('video'), shown('<i>name</i>')];
JS
			, array(self::EDITOR));

		$I->assertSame(array(
			array(array(0, 'p'), array(0, 'b')),
			array(array(0, 'p'), array(0, 'video')),
			array(array(0, 'p'), array(0, '<i>name</i>')),
		), $path);
	}

	/**
	 * Returns once the browser has shown every picture it was given before.
	 *
	 * @param \WebDriverTester $I
	 * @return void
	 */
	private function waitForThePictures(\WebDriverTester $I)
	{
		$I->executeJS('var later = new Image(); later.onload = function () { window.laterPictureShown = true; }; later.src = arguments[0];', array(self::PICTURE));
		$I->waitForJS('return window.laterPictureShown === true;', 10);
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $html what the opened news item holds
	 * @return void
	 */
	private function haveTheEditorOpenedOn(\WebDriverTester $I, $html)
	{
		$id = $I->haveNewsItem(array('news_title' => 'Editor', 'news_body' => '[html]'.str_replace('"', '&quot;', $html).'[/html]'));

		$I->amSignedInAs();
		$I->amEditingNewsItem($id);
		$I->waitForEditor(self::EDITOR);
	}
}
