<?php

/**
 * A theme's editor template may hold a `setup` function written for TinyMCE 4: the page's editors start under each engine, with what the function adds where the engine has what it calls, and with its error in the browser's console where not (#5689).
 */
class EditorTemplateSetupCest
{
	use \Test\EditorEngineCases;

	const ERROR = 'ed.addButton is not a function';

	/** What {@see EditorTemplateSetupCest::ERROR} is thrown by under HugeRTE, which has no addButton(). */
	const ADDS_A_BUTTON = 'function(ed){ ed.addButton("e107-tests-button", {text: "Theme button", tooltip: "Theme button", onclick: function(){}}); }';

	const LISTENS = 'function(ed){ ed.on("init", function(){ ed.getElement().setAttribute("data-e107-tests-heard", "1"); }); }';

	public function _before(\WebDriverTester $I, \Codeception\Scenario $scenario)
	{
		$this->haveTheCasesEngine($I, $scenario);
		$I->amSignedInAs();
	}

	public function _after(\WebDriverTester $I)
	{
		$I->restoreSitePrefs();
	}

	/**
	 * @dataProvider engines
	 */
	public function everyEditorStartsWhereTheTemplatesSetupAddsATinyMce4Button(\WebDriverTester $I, \Codeception\Example $case)
	{
		$this->openEditorsSetUpBy($I, $case['engine'], self::ADDS_A_BUTTON);

		$drawn = $case['engine'] === 'tinymce4';
		$I->assertCount($drawn ? 1 : 0, $I->grabMultiple($this->inEditor($case['engine'], \Helper\NewsForm::BODY, 'button', 'Theme button')), 'the button is drawn where the engine has addButton()');
		$I->assertSame($drawn ? 0 : 2, $this->countLogged($I, self::ERROR), 'and each editor that lacks it says so in the console');
	}

	/**
	 * @dataProvider engines
	 */
	public function aTemplatesSetupThatListensIsHeardByEveryEditor(\WebDriverTester $I, \Codeception\Example $case)
	{
		$this->openEditorsSetUpBy($I, $case['engine'], self::LISTENS);

		$I->seeNumberOfElementsInDOM('textarea[data-e107-tests-heard]', 2);
	}

	/**
	 * @dataProvider engines
	 */
	public function anOptionWrittenAfterATemplatesSetupStillArrives(\WebDriverTester $I, \Codeception\Example $case)
	{
		$this->openEditorsSetUpBy($I, $case['engine'], self::ADDS_A_BUTTON.', min_height: 321');

		$I->assertSame(321, $I->grabEditorOption(\Helper\NewsForm::BODY, 'min_height'));
	}

	/**
	 * Open the news form, whose two editors the site's theme gives $setup, and wait for both.
	 *
	 * @param \WebDriverTester $I
	 * @param string $engine
	 * @param string $setup
	 * @return void
	 */
	private function openEditorsSetUpBy(\WebDriverTester $I, $engine, $setup)
	{
		$this->haveThemeEditorTemplate($I, '<plugins>lists link</plugins><toolbar1>undo redo e107-tests-button</toolbar1><setup>'.$setup.'</setup><external_plugins>e107</external_plugins>');
		$I->amOnPage(\Helper\NewsForm::CREATE);
		$I->waitForEditor(\Helper\NewsForm::BODY);
		$I->waitForEditor(\Helper\NewsForm::EXTENDED);
		$I->seeEditorEngine($engine);
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $text
	 * @return int how many entries of the browser's console hold $text
	 */
	private function countLogged(\WebDriverTester $I, $text)
	{
		$entries = array();
		$I->executeInSelenium(function ($driver) use (&$entries)
		{
			$entries = $driver->manage()->getLog('browser');
		});

		return count(array_filter($entries, function ($entry) use ($text)
		{
			return strpos($entry['message'], $text) !== false;
		}));
	}
}
