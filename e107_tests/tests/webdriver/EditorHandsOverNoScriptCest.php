<?php

/**
 * A text with script is edited as source, by whoever may post script; what the rich-text editor hands over has none.
 */
class EditorHandsOverNoScriptCest
{
	const EDITOR = \Helper\NewsForm::BODY;

	/** User class of the administrators. */
	const ADMINISTRATORS = 254;

	const WITH_SCRIPT = '<p class="first"><button type="button" onclick="own(this)" data-id="7">button</button> C:\\dir &lt;b&gt; &amp;</p><script>own(1 < 2, \'a\');</script><!-- [b]note[/b] --><p>last</p>';

	const PASTED = '<h2 onmouseover="other()">pasted</h2><!--&#45;&#62;<b onclick="other()">comment</b> --><button type="button" data-id="8">other</button><script>other();</script>';

	const SENTENCE = 'shown as source code';

	const PASTE = <<<'JS'
var editor = window.tinymce.get(arguments[0]);

editor.focus();
editor.execCommand('mceInsertClipboardContent', false, {content: arguments[1]});
JS;

	const OPEN_SOURCE = 'window.tinymce.get(arguments[0]).execCommand("mceCodeEditor");';

	const CONFIRM_SOURCE = <<<'JS'
var source = window.tinymce.get(arguments[0]).windowManager.getWindows()[0];

if (arguments[1])
{
	source.find('#code').value(arguments[1]);
}

source.find('form')[0].submit();
JS;

	const SOURCE = 'return window.tinymce.get(arguments[0]).windowManager.getWindows()[0].find("#code").value();';

	const DIALOGS = 'return window.tinymce.get(arguments[0]).windowManager.getWindows().map(function (dialog) { return dialog.getEl().textContent; }).join(" ");';

	const CLOSE_DIALOG = 'window.tinymce.get(arguments[0]).windowManager.close();';

	const CLOSE_DIALOGS = 'var open = window.tinymce.get(arguments[0]).windowManager; while (open.getWindows().length) { open.close(); }';

	const NOTICES = 'return window.tinymce.get(arguments[0]).notificationManager.getNotifications().map(function (notice) { return notice.getEl().textContent; }).join(" ");';

	const HAS_EDITOR = 'return Boolean(window.tinymce && window.tinymce.get(arguments[0]));';

	/** Presses the form's button and says whether the page keeps the form, without sending it. */
	const TRY_TO_SAVE = <<<'JS'
var form = document.getElementById(arguments[0]).form;
var stays = false;
var look = function (event) { stays = event.defaultPrevented; event.preventDefault(); };

window.addEventListener('submit', look);
form.querySelector('[name=etrigger_submit]').click();
window.removeEventListener('submit', look);

return [stays, document.getElementById(arguments[0]).value];
JS;

	public function _before(\WebDriverTester $I)
	{
		$I->haveSitePrefUntilAfter('post_script', self::ADMINISTRATORS);
	}

	public function _after(\WebDriverTester $I)
	{
		$I->executeJS('window.tinymce && window.tinymce.editors.forEach(function (editor) { if (editor.plugins.autosave) { editor.plugins.autosave.removeDraft(false); } editor.setDirty(false); });');
		$I->restoreSitePrefs();
	}

	public function aTextWithScriptIsShownAndSavedAsSource(\WebDriverTester $I)
	{
		$I->amEditingNewsItem($this->haveNewsItemWith($I, self::WITH_SCRIPT));
		$I->waitForElementVisible('#'.self::EDITOR);

		$I->see(self::SENTENCE);
		$I->assertFalse($I->executeJS(self::HAS_EDITOR, array(self::EDITOR)));
		$I->assertSame(array(false, '[html]'.self::WITH_SCRIPT.'[/html]'), $I->executeJS(self::TRY_TO_SAVE, array(self::EDITOR)));
	}

	/**
	 * @example { "what": "saved as it is", "how": "" }
	 * @example { "what": "given a picture from the Media Manager", "how": "editor.execCommand('mceInsertRawHTML', false, '<img src=\"/a.png\" alt=\"\">');" }
	 * @example { "what": "typed into and undone", "how": "editor.insertContent('typed'); editor.undoManager.add(); editor.undoManager.undo();" }
	 * @example { "what": "confirmed in the Source code window", "how": "editor.execCommand('mceCodeEditor'); editor.windowManager.getWindows()[0].find('form')[0].submit();" }
	 */
	public function whatIsPastedIsSavedWithoutItsScript(\WebDriverTester $I, \Codeception\Example $edit)
	{
		$this->haveTheEditorOpenedOn($I, '<p>text</p>');

		$I->executeJS(self::PASTE, array(self::EDITOR, self::PASTED));
		$notices = $I->executeJS(self::NOTICES, array(self::EDITOR));

		foreach (array('onmouseover', 'data-id', 'script', 'Source code') as $named)
		{
			$I->assertStringContainsString($named, $notices);
		}

		$I->executeJS('var editor = window.tinymce.get(arguments[0]); '.$edit['how'], array(self::EDITOR));
		$I->assertTrue($I->executeJS(self::HAS_EDITOR, array(self::EDITOR)));
		list($stopped, $text) = $I->executeJS(self::TRY_TO_SAVE, array(self::EDITOR));

		$I->assertFalse($stopped);
		$I->assertStringContainsString('<h2>pasted</h2>', $text);
		$I->assertStringContainsString('text</p>', $text);
		$I->assertStringNotContainsString('<script', $text);
		$I->assertStringNotContainsString('data-id', $text);
		$I->assertSame(0, preg_match('/<(?:h2|button)[^>]*other/', $text), $text);
	}

	public function scriptFromTheSourceCodeWindowIsKeptInThePlainBox(\WebDriverTester $I)
	{
		$text = '[html]'.self::WITH_SCRIPT.'<!-- a note about [html] -->[/html]';
		$this->haveTheEditorOpenedOn($I, '<p>text</p>');

		$I->executeJS(self::OPEN_SOURCE, array(self::EDITOR));
		$I->executeJS(self::CONFIRM_SOURCE, array(self::EDITOR, $text));

		$I->waitForElementVisible('#'.self::EDITOR);
		$I->see(self::SENTENCE);
		$I->assertSame(array(false, $text), $I->executeJS(self::TRY_TO_SAVE, array(self::EDITOR)));
	}

	public function sourceWithoutScriptGoesBackToTheEditor(\WebDriverTester $I)
	{
		$this->haveTheEditorOpenedOn($I, '<p>text</p>');
		$embeds = '<p>text <iframe src="/a" width="300" height="150"></iframe></p>';

		$I->executeJS(self::OPEN_SOURCE, array(self::EDITOR));
		$I->executeJS(self::CONFIRM_SOURCE, array(self::EDITOR, '[html]'.$embeds.'[/html]'));

		$I->assertTrue($I->executeJS(self::HAS_EDITOR, array(self::EDITOR)));
		$I->assertStringContainsString('src="/a"', $I->executeJS(self::TRY_TO_SAVE, array(self::EDITOR))[1]);
		$I->assertSame('', $I->executeJS(self::NOTICES, array(self::EDITOR)));
	}

	/**
	 * A member's text goes to the rich-text editor without its script, which the page names before anything is saved.
	 */
	public function aMembersTextIsHandedOverWithoutScript(\WebDriverTester $I)
	{
		$text = '[html]<p onclick=&quot;other()&quot;>sent in</p><script>other();</script>[/html]';
		$sent = (int) $I->haveInDatabase('e107_submitnews', \Test\Rows::submittedNews(array('submitnews_user' => 0, 'submitnews_title' => 'Sent in', 'submitnews_item' => $text)));
		$I->amSignedInAs();
		$I->amOnPage(\Helper\NewsForm::CREATE.'&sub='.$sent);
		$I->waitForEditor(self::EDITOR);

		$I->see('this will be left out: onclick, script.');
		$I->see('leave this page without saving');
		$I->assertSame('', $I->executeJS(self::NOTICES, array(self::EDITOR)));

		$tried = $I->executeJS(self::TRY_TO_SAVE, array(self::EDITOR));
		$I->assertFalse($tried[0]);
		$I->assertStringContainsString('<p>sent in</p>', $tried[1]);
		$I->assertStringNotContainsString('other()', $tried[1]);
		$I->assertSame($text, $I->grabFromDatabase('e107_submitnews', 'submitnews_item', array('submitnews_id' => $sent)));
	}

	public function scriptThatNobodyWasToldAboutIsNamedBeforeTheFirstSave(\WebDriverTester $I)
	{
		$this->haveTheEditorOpenedOn($I, '<p>text</p>');
		$I->executeJS('window.tinymce.get(arguments[0]).getBody().innerHTML = arguments[1];', array(self::EDITOR, '<p onclick="other()">other</p>'));

		$I->assertSame(array(true, '[html]<p>text</p>[/html]'), $I->executeJS(self::TRY_TO_SAVE, array(self::EDITOR)));
		$I->assertStringContainsString('can\'t keep this: onclick.', $I->executeJS(self::DIALOGS, array(self::EDITOR)));

		$I->executeJS(self::CLOSE_DIALOG, array(self::EDITOR));
		$I->assertSame(array(false, '[html]<p>other</p>[/html]'), $I->executeJS(self::TRY_TO_SAVE, array(self::EDITOR)));
	}

	/**
	 * @example { "what": "a field named like a method", "text": "<form action=\"/a\"><p><input type=\"text\" name=\"getAttribute\"></p></form>", "how": "" }
	 * @example { "what": "another plugin's error", "text": "", "how": "editor.on('SaveContent', function () { throw new Error('other'); });" }
	 */
	public function aFormStaysWhenTheEditorCannotReadItsTextOut(\WebDriverTester $I, \Codeception\Example $error)
	{
		$this->haveTheEditorOpenedOn($I, '<p>text</p>'.$error['text']);
		$I->executeJS('var editor = window.tinymce.get(arguments[0]); editor.getBody().firstChild.textContent = "typed"; '.$error['how'], array(self::EDITOR));

		$I->assertSame(array(true, '[html]<p>text</p>'.$error['text'].'[/html]'), $I->executeJS(self::TRY_TO_SAVE, array(self::EDITOR)));
		$I->assertStringContainsString('can\'t read it out', $I->executeJS(self::DIALOGS, array(self::EDITOR)));
		$I->executeJS(self::CLOSE_DIALOGS, array(self::EDITOR));
		$I->assertStringContainsString('typed', $I->executeJS('return window.tinymce.get(arguments[0]).getBody().textContent;', array(self::EDITOR)));
	}

	public function aFormStaysWhenTheSiteDoesNotAnswerTheEditor(\WebDriverTester $I)
	{
		$this->haveTheEditorOpenedOn($I, '<p>text</p>');
		$I->executeJS('window.tinymce.get(arguments[0]).setContent("<p>another text</p>");', array(self::EDITOR));

		foreach (array('', '<html><body>Please log in</body></html>') as $answer)
		{
			$this->haveTheSiteAnswer($I, $answer);

			$I->assertSame(array(true, '[html]<p>text</p>[/html]'), $I->executeJS(self::TRY_TO_SAVE, array(self::EDITOR)));
			$I->assertStringContainsString('has not been saved', $I->executeJS(self::DIALOGS, array(self::EDITOR)));
			$I->executeJS(self::CLOSE_DIALOGS, array(self::EDITOR));
			$I->executeJS('window.siteAnswers();');
		}

		$I->assertSame(array(false, '[html]<p>another text</p>[/html]'), $I->executeJS(self::TRY_TO_SAVE, array(self::EDITOR)));
		$I->assertSame('', $I->executeJS(self::DIALOGS, array(self::EDITOR)));
	}

	public function theSourceCodeWindowStaysWhenTheSiteDoesNotAnswer(\WebDriverTester $I)
	{
		$this->haveTheEditorOpenedOn($I, '<p>text</p>');
		$I->executeJS(self::OPEN_SOURCE, array(self::EDITOR));
		$this->haveTheSiteAnswer($I, '');

		$I->executeJS(self::CONFIRM_SOURCE, array(self::EDITOR, '<p>typed</p>'));

		$I->assertStringContainsString('has not been saved', $I->executeJS(self::DIALOGS, array(self::EDITOR)));
		$I->executeJS(self::CLOSE_DIALOG, array(self::EDITOR));
		$I->assertSame('<p>typed</p>', $I->executeJS(self::SOURCE, array(self::EDITOR)));

		$I->executeJS('window.siteAnswers();');
		$I->executeJS(self::CONFIRM_SOURCE, array(self::EDITOR, ''));
		$I->assertSame(array(false, '[html]<p>typed</p>[/html]'), $I->executeJS(self::TRY_TO_SAVE, array(self::EDITOR)));
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $answer what the editor's page is sent back until siteAnswers() is called in it
	 * @return void
	 */
	private function haveTheSiteAnswer(\WebDriverTester $I, $answer)
	{
		$I->executeJS('var ajax = window.jQuery.ajax; var answer = arguments[0]; window.jQuery.ajax = function () { return {responseText: answer}; }; window.siteAnswers = function () { window.jQuery.ajax = ajax; };', array($answer));
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $html
	 * @return int the news item's id
	 */
	private function haveNewsItemWith(\WebDriverTester $I, $html)
	{
		$id = $I->haveNewsItem(array('news_title' => 'Editor', 'news_body' => '[html]'.str_replace(array('"', "'", '\\'), array('&quot;', '&#039;', '&#092;'), $html).'[/html]'));
		$I->amSignedInAs();

		return $id;
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $html
	 * @return void
	 */
	private function haveTheEditorOpenedOn(\WebDriverTester $I, $html)
	{
		$I->amEditingNewsItem($this->haveNewsItemWith($I, $html));
		$I->waitForEditor(self::EDITOR);
	}
}
