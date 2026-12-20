<?php

/**
 * e107's own buttons, menu item, dialogs and page scripts reach the editor under each engine, pressed where the engine draws them. Structure only: what an insert puts in the editor, never how e107 renders it.
 */
class EditorGlueCest
{
	use \Test\EditorEngineCases;

	public function _before(\WebDriverTester $I, \Codeception\Scenario $scenario)
	{
		$this->haveTheCasesEngine($I, $scenario);
	}

	public function _after(\WebDriverTester $I)
	{
		$I->restoreSitePrefs();
	}

	/**
	 * @dataProvider engines
	 */
	public function theInsertMenuListsE107Bbcode(\WebDriverTester $I, \Codeception\Example $case)
	{
		$I->amSignedInAs();
		$I->amOnPage(\Helper\NewsForm::CREATE);
		$I->waitForEditor(\Helper\NewsForm::BODY);

		$named = preg_split('/\s+/', trim($I->grabEditorOption(\Helper\NewsForm::BODY, 'menubar')));
		$I->assertCount(count($named), $this->grabEditorMenubar($I, $case['engine'], \Helper\NewsForm::BODY), 'the menubar draws every menu the template names');

		$I->assertContains('e107 BBcode', $this->openEditorMenu($I, $case['engine'], \Helper\NewsForm::BODY, 'Insert'));
	}
}
