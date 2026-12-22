<?php

/**
 * What a text does on the site it does on the site, not in the admin's page while somebody writes it, and the text keeps all it was given.
 */
class EditorIsForWritingCest
{
	const EDITOR = \Helper\NewsForm::BODY;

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

	public function _after(\WebDriverTester $I)
	{
		$I->executeJS('window.tinymce.editors.forEach(function (editor) { if (editor.plugins.autosave) { editor.plugins.autosave.removeDraft(false); } editor.setDirty(false); });');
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
		$I->executeJS('var later = new Image(); later.onload = function () { window.laterPictureShown = true; }; later.src = arguments[0];', array(self::PICTURE));
		$I->waitForJS('return window.laterPictureShown === true;', 10);

		$I->assertCount($picture['cells'], $cells);
		$I->assertStringContainsString('onload', $cells[0]);
		$I->assertFalse($I->executeJS(self::RAN));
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
