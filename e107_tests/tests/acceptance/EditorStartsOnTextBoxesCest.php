<?php

/**
 * What the page tells the editor, so that nothing a text holds is taken for the editor's own names or for a box to edit.
 */
class EditorStartsOnTextBoxesCest
{
	public function _before(AcceptanceTester $I)
	{
		$I->loginAsAdmin();
	}

	public function theEditorsNamesAreDeclaredBeforeItsScript(AcceptanceTester $I)
	{
		$I->amOnPage('/e107_admin/newspost.php?mode=main&action=create');

		$I->seeElement('//script[contains(@src, "/tinymce.min.js")]/preceding-sibling::script[starts-with(normalize-space(.), "var tinymce, tinyMCE")]');
	}

	public function theEditorStartsOnTextBoxesOnly(AcceptanceTester $I)
	{
		$I->amOnPage('/e107_plugins/tinymce4/wysiwyg.php');

		$I->assertSame(1, preg_match('/^\s*"?selector"?\s*:\s*"([^"]*)"/m', $I->grabPageSource(), $selector));
		$I->assertSame('textarea.e-wysiwyg', $selector[1]);
	}
}
