<?php

/**
 * What a text does on the site it does on the site, not in the admin's page while somebody writes it, and the text keeps all it was given.
 */
class EditorIsForWritingCest
{
	use \Test\EditorEngineCases;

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
editor.execCommand('mceInsertClipboardContent', false, {content: arguments[1], html: arguments[1]});

return editor.dom.select('td').map(function (cell) { return editor.options ? cell.innerHTML.replace(/ data-mce-selected="inline-boundary"|\uFEFF/g, '') : cell.innerHTML; });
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
	 * @dataProvider engines
	 */
	public function whatATextDoesOnAClickWaitsForTheSite(\WebDriverTester $I)
	{
		$text = '<p><b onclick="'.self::NOTE.'">text</b></p>';
		$I->haveTheEditorOpenedOn($text);

		$I->executeJS('window.tinymce.get(arguments[0]).dom.select("b")[0].click();', array(self::EDITOR));

		$I->assertFalse($I->executeJS(self::RAN));
		$I->assertStringContainsString($text, $I->executeJS(self::HANDED_OVER, array(self::EDITOR)));
	}

	/**
	 * @dataProvider engines
	 */
	public function scriptThatLandsInTheEditorsFrameDoesNotRun(\WebDriverTester $I)
	{
		$I->haveTheEditorOpenedOn('<p>text</p>');

		$I->executeJS('var tree = window.tinymce.get(arguments[0]).getDoc(); var script = tree.createElement("script"); script.textContent = arguments[1]; tree.body.appendChild(script);', array(self::EDITOR, self::NOTE));

		$I->assertFalse($I->executeJS(self::RAN));
	}

	/**
	 * @return array[] by engine, a table that is pasted into the first of two cells, and what that cell and the ones after it hold then
	 */
	protected function tables()
	{
		return $this->underEveryEngine(array(
			array('pasted' => '<table><tbody><tr><td>new</td></tr></tbody></table>', 'cells' => array('new', 'beside')),
			array('pasted' => '<table border=1 class="list"><colgroup><col width="40"></colgroup><tbody><tr><td colspan="1"><p align="left"><b>new</b> &amp; <a href="/page">link</a></p></td></tr></tbody></table>', 'cells' => array('<p align="left"><b>new</b> &amp; <a href="/page">link</a></p>', 'beside')),
			array('pasted' => '<table><tbody><tr><td x:num="2"><img src="/page.gif" alt="">new</td></tr></tbody></table>', 'cells' => array('<img src="/page.gif" alt="">new', 'beside')),
			array('pasted' => '<table><tbody><tr><td><ins>new</ins> <x-bbcode alt="W2JdYm9sZFsvYl0="><strong class="bbcode">bold</strong></x-bbcode></td></tr></tbody></table>', 'cells' => array('<ins>new</ins> <x-bbcode alt="W2JdYm9sZFsvYl0="><strong class="bbcode">bold</strong></x-bbcode>', 'beside')),
		));
	}

	/**
	 * @dataProvider tables
	 */
	public function aTablePastedIntoACellTakesItsPlaceAmongTheCells(\WebDriverTester $I, \Codeception\Example $table)
	{
		$I->haveTheEditorOpenedOn('<table><tbody><tr><td>old</td><td>beside</td></tr></tbody></table>');

		$I->assertSame($table['cells'], $I->executeJS(self::PASTED_INTO_A_CELL, array(self::EDITOR, $table['pasted'])));
	}

	/**
	 * @return array[] by engine, a picture that is pasted into the first of two cells, and how many cells there are then
	 */
	protected function pictures()
	{
		return $this->underEveryEngine(array(
			array('pasted' => '<img src="%s" onload="%s">', 'cells' => 2),
			array('pasted' => '<table><tbody><tr><td>new <img src="%s" onload="%s"></td></tr></tbody></table>', 'cells' => 3),
		));
	}

	/**
	 * @dataProvider pictures
	 */
	public function aPictureThatDoesSomethingIsPastedIntoACellAsItIs(\WebDriverTester $I, \Codeception\Example $picture)
	{
		$I->haveTheEditorOpenedOn('<table><tbody><tr><td>old</td><td>beside</td></tr></tbody></table>');
		$cells = $I->executeJS(self::PASTED_INTO_A_CELL, array(self::EDITOR, sprintf($picture['pasted'], self::PICTURE, self::NOTE)));
		$this->waitForThePictures($I);

		$I->assertCount($picture['cells'], $cells);
		$I->assertStringContainsString('onload', $cells[0]);
		$I->assertFalse($I->executeJS(self::RAN));
	}

	/**
	 * HugeRTE itself keeps neither an element in a drawing's title nor what a template element holds.
	 *
	 * @return array[] by engine, a text that names event attributes, and in what form the editor hands it over where that differs
	 */
	protected function texts()
	{
		return array_merge($this->underEveryEngine(array(
			array('html' => '<p class="lead" onclick="a()" title="t">one <a title="two" onmouseover="b()" href="/page" onfocusin="c()" rel="nofollow">two</a></p>'),
			array('html' => '<p data-mce-e107-onclick="a()" onclick="b()" e107-onclick="c()">a name of its own</p>'),
			array('html' => '<form onsubmit="a()" class="c"><p><button type="submit" name="submit" onclick="b()">Send</button></p></form>'),
		)), array(
			array('engine' => 'tinymce4', 'html' => '<p><svg onclick="a()" width="9"><title>a <b onclick="b()" class="c">drawing</b></title></svg></p>'),
			array('engine' => 'hugerte', 'html' => '<p><svg onclick="a()" width="9"><title>a <b onclick="b()" class="c">drawing</b></title></svg></p>', 'kept' => '<svg onclick="a()" width="9">'),
			array('engine' => 'tinymce4', 'html' => '<div><template><p onclick="a()" class="c">template</p></template></div>'),
			array('engine' => 'hugerte', 'html' => '<div><template><p onclick="a()" class="c">template</p></template></div>', 'kept' => '<template>'),
		));
	}

	/**
	 * @dataProvider texts
	 */
	public function aTextLeavesTheEditorAsItCame(\WebDriverTester $I, \Codeception\Example $text)
	{
		$I->haveTheEditorOpenedOn($text['html']);

		$I->assertSame(array(), $I->executeJS(self::EVENT_ATTRIBUTES, array(self::EDITOR)));

		$I->openEditorSource(self::EDITOR);
		$source = $I->grabEditorSource(self::EDITOR);
		$I->closeEditorDialog(self::EDITOR);

		$handedOver = $I->executeJS(<<<'JS'
var editor = window.tinymce.get(arguments[0]);
var draft = editor.getContent({format: 'raw', no_events: true});
var serialised = editor.serializer.serialize(editor.getBody(), {getInner: true});
var dragged = new DataTransfer();
dragged.setData('text/html', editor.getBody().innerHTML);
editor.getBody().dispatchEvent(new (editor.getWin().DragEvent)('dragstart', {bubbles: true, dataTransfer: dragged}));
dragged = dragged.getData('text/html');
editor.setContent(arguments[1], {format: 'raw'});
window.tinymce.triggerSave();

return [draft, serialised, dragged, document.getElementById(arguments[0]).value];
JS
			, array(self::EDITOR, $text['html']));

		foreach (array_merge(array($source), $handedOver) as $html)
		{
			$I->assertStringContainsString(isset($text['kept']) ? $text['kept'] : $text['html'], str_replace(array("\n", ' data-mce-href="/page"'), '', $html));
		}

		$I->assertSame(array(), $I->executeJS(self::EVENT_ATTRIBUTES, array(self::EDITOR)));
	}

	/**
	 * @dataProvider engines
	 */
	public function aTextThatWasInsertedIsOneStepToUndo(\WebDriverTester $I)
	{
		$I->haveTheEditorOpenedOn('<p>text</p>');

		$I->executeJS('window.tinymce.get(arguments[0]).insertContent(arguments[1]);', array(self::EDITOR, '<b onclick="a()">inserted</b>'));

		$I->assertTrue($I->executeJS('return window.tinymce.get(arguments[0]).undoManager.add() === null;', array(self::EDITOR)));
	}

	/**
	 * @return array[] by engine, the name of a field of a form that is pasted with the list
	 */
	protected function fields()
	{
		return $this->underEveryEngine(array(array('field' => 'insertBefore'), array('field' => 'removeAttribute')));
	}

	/**
	 * @dataProvider fields
	 */
	public function aPictureInAListWaitsForTheSiteWhileTheListIsIndented(\WebDriverTester $I, \Codeception\Example $form)
	{
		$list = '<form><ol><ul><li>first <img src="'.self::PICTURE.'" onload="'.self::NOTE.'"></li></ul><li>second</li><li class="last">last</li></ol><input name="insertBefore"></form>';
		$I->haveTheEditorOpenedOn('<p>text</p>');

		$I->executeJS('try { window.tinymce.get(arguments[0]).execCommand("mceInsertClipboardContent", false, {content: arguments[1], html: arguments[1]}); } catch (error) {}', array(self::EDITOR, '<form><input name="'.$form['field'].'"></form>'.$list));
		$I->assertSame(array(), $I->executeJS(self::EVENT_ATTRIBUTES, array(self::EDITOR)));

		$I->executeJS(self::INDENTED, array(self::EDITOR));
		$this->waitForThePictures($I);
		$I->assertFalse($I->executeJS(self::RAN));
	}

	/**
	 * @dataProvider engines
	 */
	public function undoPutsBackAFormWithAFieldBesideIt(\WebDriverTester $I)
	{
		$form = '<form id="f"><p class="word">word <img src="'.self::PICTURE.'" onload="'.self::NOTE.'"></p></form>';
		$I->haveTheEditorOpenedOn($form.'<p><input form="f" name="parentNode"></p><!-- </iframe> -->');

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

	/**
	 * @dataProvider engines
	 */
	public function aFormKeepsItsTitleInADraft(\WebDriverTester $I)
	{
		$I->haveTheEditorOpenedOn('<form title="about data-mce-selected=" class="contact"><input name="attributes"></form>');

		$I->assertStringContainsString('<form title="about data-mce-selected =" class="contact">',
			$I->executeJS('return window.tinymce.get(arguments[0]).getContent({format: "raw", no_events: true});', array(self::EDITOR)));
	}

	/**
	 * @dataProvider engines
	 */
	public function aPictureInAListWaitsForTheSiteThroughAnIndentAndItsUndo(\WebDriverTester $I)
	{
		$I->haveTheEditorOpenedOn('<ol><li>first <img src="'.self::PICTURE.'" onload="'.self::NOTE.'"></li><li class="last">last</li></ol>');
		$indented = 'return window.tinymce.get(arguments[0]).dom.select("ol ol li.last").length;';

		$I->executeJS('window.tinymce.get(arguments[0]).undoManager.add();', array(self::EDITOR));
		$I->executeJS(self::INDENTED, array(self::EDITOR));
		$I->assertSame(1, $I->executeJS($indented, array(self::EDITOR)));
		$I->assertSame(array(), $I->executeJS(self::EVENT_ATTRIBUTES, array(self::EDITOR)));

		$I->executeJS('var steps = window.tinymce.get(arguments[0]).undoManager; steps.add(); steps.undo();', array(self::EDITOR));
		$I->assertSame(0, $I->executeJS($indented, array(self::EDITOR)));
		$I->assertSame(array(), $I->executeJS(self::EVENT_ATTRIBUTES, array(self::EDITOR)));

		$this->waitForThePictures($I);
		$I->assertFalse($I->executeJS(self::RAN));
	}

	/**
	 * @dataProvider engines
	 */
	public function whatAPictureDoesInThePreviewStaysInItsFrame(\WebDriverTester $I, \Codeception\Example $case)
	{
		$I->haveTheEditorOpenedOn('<p>text</p>');
		$I->executeJS('window.tinymce.get(arguments[0]).execCommand("mceInsertClipboardContent", false, {content: arguments[1], html: arguments[1]});',
			array(self::EDITOR, '<p>pasted <img src="'.self::PICTURE.'" onload="this.title = \'shown\'; '.self::NOTE.'"></p>'));

		$this->pressEditorButton($I, $case['engine'], self::EDITOR, 'Preview');
		$I->waitForElementVisible($this->editorDialog($case['engine']).'//iframe', 10);
		$I->switchToIFrame($this->editorDialog($case['engine']).'//iframe');
		$I->waitForJS('return document.readyState === "complete" && document.body.children.length > 0;', 10);

		if ($I->executeJS('return document.querySelector("iframe") !== null;'))
		{
			$I->switchToIFrame('iframe');
		}

		$I->waitForElement('img[title="shown"]', 10);
		$I->switchToIFrame();
		$I->assertFalse($I->executeJS(self::RAN));
	}

	/**
	 * @example { "engine": "hugerte" }
	 */
	public function aCheckboxCalledPreviewStaysACheckbox(\WebDriverTester $I)
	{
		$I->haveTheEditorOpenedOn('<p>text</p>');

		$I->assertSame(array('preview' => true), $I->executeJS(<<<'JS'
var dialog = window.tinymce.get(arguments[0]).windowManager.open({
	title: 'Options',
	body: {type: 'panel', items: [{type: 'checkbox', name: 'preview', label: 'Preview'}]},
	buttons: [],
	initialData: {preview: true}
});
var chosen = dialog.getData();

dialog.close();

return chosen;
JS
			, array(self::EDITOR)));
	}

	/**
	 * @dataProvider engines
	 */
	public function theStatusBarShowsAnObjectsNameAsText(\WebDriverTester $I, \Codeception\Example $case)
	{
		$I->haveTheEditorOpenedOn('<p>one <b>two</b></p>');

		$path = $I->executeJS(<<<'JS'
var editor = window.tinymce.get(arguments[0]);
var shown = function (name) {
	editor.dom.setAttrib(editor.dom.select('b')[0], 'data-mce-object', name);
	editor.selection.setCursorLocation(editor.dom.select('p')[0].firstChild, 0);
	editor.nodeChanged();
	editor.selection.setCursorLocation(editor.dom.select('b')[0].firstChild, 0);
	editor.nodeChanged();

	return Array.prototype.map.call(editor.getContainer().querySelectorAll('.mce-path-item, .tox-statusbar__path-item'), function (item) { return [item.children.length, item.textContent]; });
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
}
