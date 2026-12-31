<?php

/**
 * What each engine would save right after loading a stored text, taken through the e107 plugin's conversion without saving, is the same under both, or HugeRTE's is exactly what tests/_data/editor/ledger.php keeps for the fixture (#5689). One case per fixture of tests/_data/editor/corpus.php that the form opens an editor on; an image fixture is held only engine against engine, never to how an image is stored (#5690).
 */
class EditorEngineLedgerCest
{
	use \Test\EditorEngineCases;

	public function _before(\WebDriverTester $I)
	{
		$I->amSignedInAs();
		$I->haveCurrentDatabaseStructure();
	}

	public function _after(\WebDriverTester $I)
	{
		$I->restoreSitePrefs();
	}

	/**
	 * @dataProvider fixtures
	 */
	public function eachEngineWouldSaveTheSameAfterLoadingOrHugerteWhatTheLedgerKeeps(\WebDriverTester $I, \Codeception\Example $case)
	{
		$fixture = $this->haveCorpusFixture($I, $case['fixture']);
		$id = $this->haveNewsItem($I, $fixture['stored']);
		$saved = array();

		foreach ($this->engines() as $engine)
		{
			$this->openEditorUnder($I, $engine['engine'], \Helper\NewsForm::EDIT.$id, \Helper\NewsForm::BODY);
			$saved[$engine['engine']] = $I->grabEditorContent(\Helper\NewsForm::BODY);
		}

		$this->seeTheEnginesSaveAlikeOrAsTheLedgerSays($I, $case['fixture'], $saved);
	}

	/**
	 * @return array[] the name of every such fixture, as a case
	 */
	protected function fixtures()
	{
		return array_map(function ($case)
		{
			return array('fixture' => $case[0]);
		}, \Test\EditorCorpus::cases(function ($fixture) { return empty($fixture['source']); }));
	}
}
