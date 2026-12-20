<?php

/**
 * e107's own buttons, menu item, dialogs and page scripts reach the editor under each engine, pressed where the engine draws them. Structure only: what an insert puts in the editor, never how e107 renders it.
 */
class EditorGlueCest
{
	use \Test\EditorEngineCases;

	const MARKER = 'gluemarker';

	const TYPED_BBCODE = '[b]glue[/b]';

	public function _before(\WebDriverTester $I, \Codeception\Scenario $scenario)
	{
		$this->haveTheCasesEngine($I, $scenario);
		$I->amSignedInAs();
		$I->haveCurrentDatabaseStructure();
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
		$I->amOnPage(\Helper\NewsForm::CREATE);
		$I->waitForEditor(\Helper\NewsForm::BODY);

		$named = preg_split('/\s+/', trim($I->grabEditorOption(\Helper\NewsForm::BODY, 'menubar')));
		$I->assertCount(count($named), $this->grabEditorMenubar($I, $case['engine'], \Helper\NewsForm::BODY), 'the menubar draws every menu the template names');

		$I->assertContains('e107 BBcode', $this->openEditorMenu($I, $case['engine'], \Helper\NewsForm::BODY, 'Insert'));
	}

	/**
	 * @dataProvider engines
	 */
	public function aBbcodeInsertedFromTheInsertMenuIsStoredAsTyped(\WebDriverTester $I, \Codeception\Example $case)
	{
		$id = $this->openNewNewsItem($I, \Test\EditorFixtures::PARAGRAPH);
		$dialog = $this->editorDialog($case['engine']);

		$this->chooseFromEditorMenu($I, $case['engine'], \Helper\NewsForm::BODY, 'Insert', 'e107 BBcode');
		$I->waitForElementVisible($dialog.'//input', 10);
		$I->fillField($dialog.'//input', self::TYPED_BBCODE);
		$I->click($dialog.'//button[normalize-space(.)="Ok"]');
		$I->waitForElementNotVisible($dialog, 10);
		$I->saveNewsItem();

		$I->assertSame(array(self::TYPED_BBCODE), self::bbcodesIn($I->grabNewsBody($id)));
	}

	/**
	 * @dataProvider engines
	 */
	public function aBbcodeInsertedFromTheInsertMenuIsKeptWhenTheItemIsEditedElsewhere(\WebDriverTester $I, \Codeception\Example $case)
	{
		$corpus = \Test\EditorCorpus::fixtures();
		$stored = $corpus['inserted_bbcode']['stored'];
		$I->assertNotEmpty(self::bbcodesIn($stored), 'precondition: the item holds a bbcode inserted from the menu');
		$id = $this->openNewNewsItem($I, $stored);

		$I->typeInEditor(\Helper\NewsForm::BODY, self::MARKER);
		$I->saveNewsItem();

		$saved = $I->grabNewsBody($id);
		$I->assertNotSame(false, strpos($saved, self::MARKER), 'precondition: the edit was saved');
		$I->assertSame($stored, preg_replace('/(<x-bbcode [^>]*>).*?(<\/x-bbcode>)/s', '$1$2', str_replace(self::MARKER, '', $saved)), 'and nothing else changed but the rendering each element holds');
	}

	/**
	 * Store a news item and open it in the news form.
	 *
	 * @param \WebDriverTester $I
	 * @param string $body
	 * @return int the item's id
	 */
	private function openNewNewsItem(\WebDriverTester $I, $body)
	{
		$id = $this->haveNewsItem($I, $body);
		$I->amEditingNewsItem($id);
		$I->waitForEditor(\Helper\NewsForm::BODY);

		return $id;
	}

	/**
	 * @param string $stored a text as e107 stores it
	 * @return string[] the bbcode each of its e107 BBcode elements holds, in order
	 */
	private static function bbcodesIn($stored)
	{
		preg_match_all('/<x-bbcode alt=(?:&quot;|")([^&"]*)(?:&quot;|")/', $stored, $alts);

		return array_map('base64_decode', $alts[1]);
	}
}
