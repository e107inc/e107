<?php

/**
 * HTML the editor already holds is not converted again when Undo, Redo or a restored draft puts it back, and a paste keeps its HTML while its bbcodes are still converted, so an attribute's text stays inside its attribute.
 */
class EditorKeepsItsOwnHtmlCest
{
	use \Test\EditorEngineCases;

	const NEWS_EDIT = '/e107_admin/newspost.php?mode=main&action=edit&id=';

	const EDITOR = 'news-body';

	/** A link whose title holds quotes, as the news form stores what the editor saved. */
	const STORED_BODY = '[html]<p><a href=&quot;#&quot; title=&quot;a &amp;quot; data-injected=&amp;quot;1&quot;>stored</a></p>[/html]';

	/** The same link as a page's HTML puts it on the clipboard, beside a bbcode. */
	const COPIED = '<p><a href="#" title="a &quot; data-injected=&quot;1">copied</a> [b]bold[/b]</p>';

	const TITLE = 'a " data-injected="1';

	const LINKS = <<<'JS'
var body = window.tinymce.get(arguments[0]).getBody();

return {
	injected: body.querySelectorAll('[data-injected]').length,
	titles: Array.prototype.map.call(body.querySelectorAll('a'), function (link) { return link.getAttribute('title'); }),
	bold: Array.prototype.map.call(body.querySelectorAll('strong'), function (bold) { return bold.textContent; })
};
JS;

	public function _before(\WebDriverTester $I, \Codeception\Scenario $scenario)
	{
		$this->haveTheCasesEngine($I, $scenario);
		$id = (int) $I->haveInDatabase('e107_news', \Test\Rows::news(array(
			'news_title'     => 'Editor round trip',
			'news_body'      => self::STORED_BODY,
			'news_datestamp' => time() - 3600,
			'news_author'    => 1,
		)));

		$I->amSignedInAs();
		$I->amOnPage(self::NEWS_EDIT.$id);
		$I->waitForEditor(self::EDITOR);
		$this->seeTheLinksKeepTheirTitles($I, 1, 'precondition: the editor opens the stored link with its title whole');
	}

	public function _after(\WebDriverTester $I)
	{
		$I->leaveEditorsClean();
		$I->restoreSitePrefs();
	}

	/**
	 * @dataProvider engines
	 */
	public function undoAndRedoPutBackTheEditorsHtmlAsItWas(\WebDriverTester $I)
	{
		$I->executeJS('var editor = window.tinymce.get(arguments[0]); editor.undoManager.transact(function () { editor.getBody().appendChild(editor.getDoc().createTextNode(" typed")); });', array(self::EDITOR));
		$I->executeJS('window.tinymce.get(arguments[0]).undoManager.undo();', array(self::EDITOR));
		$this->seeTheLinksKeepTheirTitles($I, 1, 'after Undo');

		$I->executeJS('window.tinymce.get(arguments[0]).undoManager.redo();', array(self::EDITOR));
		$this->seeTheLinksKeepTheirTitles($I, 1, 'after Redo');
	}

	/**
	 * @dataProvider engines
	 */
	public function aRestoredDraftKeepsTheEditorsHtml(\WebDriverTester $I)
	{
		$restored = $I->executeJS('var editor = window.tinymce.get(arguments[0]); if (!editor.plugins.autosave) { return false; } editor.setDirty(true); editor.plugins.autosave.storeDraft(); editor.plugins.autosave.restoreDraft(); return true;', array(self::EDITOR));

		$I->assertTrue($restored, 'precondition: the main admin\'s editor saves drafts');
		$this->seeTheLinksKeepTheirTitles($I, 1, 'after the draft is restored');
	}

	/**
	 * @dataProvider engines
	 */
	public function aPasteKeepsTheCopiedHtmlAndConvertsItsBbcode(\WebDriverTester $I)
	{
		$I->executeJS('var editor = window.tinymce.get(arguments[0]); if (editor.options) { editor.selection.setCursorLocation(editor.getBody().firstChild, 1); } else { editor.selection.select(editor.getBody(), true); editor.selection.collapse(false); } editor.execCommand("mceInsertClipboardContent", false, {content: arguments[1], html: arguments[1]});', array(self::EDITOR, self::COPIED));

		$this->seeTheLinksKeepTheirTitles($I, 2, 'after the paste');
		$I->assertSame(array('bold'), $I->executeJS(self::LINKS, array(self::EDITOR))['bold'], 'the pasted bbcode is converted');
	}

	/**
	 * @dataProvider engines
	 */
	public function theTextForABrowserWithoutScriptIsSavedAsItIs(\WebDriverTester $I)
	{
		$text = '<noscript>Fish &amp; chips</noscript>';
		$I->executeJS('window.tinymce.get(arguments[0]).setContent(arguments[1]);', array(self::EDITOR, $text));

		for ($save = 1; $save <= 2; $save++)
		{
			$I->assertSame('[html]'.$text.'[/html]', $I->executeJS('var editor = window.tinymce.get(arguments[0]); editor.setContent(editor.getContent()); window.tinymce.triggerSave(); return document.getElementById(arguments[0]).value;', array(self::EDITOR)), 'save '.$save);
		}
	}

	/**
	 * @param \WebDriverTester $I
	 * @param int $links how many links the editor holds
	 * @param string $when
	 * @return void
	 */
	private function seeTheLinksKeepTheirTitles(\WebDriverTester $I, $links, $when)
	{
		$found = $I->executeJS(self::LINKS, array(self::EDITOR));

		$I->assertSame(0, $found['injected'], $when.': no attribute came out of a title');
		$I->assertSame(array_fill(0, $links, self::TITLE), $found['titles'], $when);
	}
}
