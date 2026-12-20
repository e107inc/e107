<?php

/**
 * A page with an editor area asks the site itself for the editor engine, and tells the engine which folder it was served from, under the name that engine reads it by.
 */
class EditorEngineScriptCest
{
	use \Test\EditorEngineCases;

	/** @var string[] by engine, the global its script reads its base and suffix from before it runs */
	private static $preInits = array(
		'tinymce4' => 'tinyMCEPreInit',
		'hugerte'  => 'hugerte',
	);

	public function _before(AcceptanceTester $I, \Codeception\Scenario $scenario)
	{
		$this->haveTheCasesEngine($I, $scenario);
		$I->loginAsAdmin();
		$I->amOnPage('/e107_admin/newspost.php?mode=main&action=create');
		$I->seeElement('textarea.e-wysiwyg');
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	/**
	 * @dataProvider engines
	 */
	public function anEditorPageLoadsTheEngineFromThePluginsOwnFolder(AcceptanceTester $I, \Codeception\Example $case)
	{
		$I->seeElement($this->engineScript($case['engine']));
	}

	/**
	 * @dataProvider engines
	 */
	public function anEditorPageNamesNoCdnHost(AcceptanceTester $I, \Codeception\Example $case)
	{
		$I->seeElement($this->engineScript($case['engine']));
		$I->dontSeeInSource('cdnjs.cloudflare.com');
	}

	/**
	 * @dataProvider engines
	 */
	public function theEngineIsToldItsOwnFolderBeforeItRuns(AcceptanceTester $I, \Codeception\Example $case)
	{
		$prefix = 'window.'.self::$preInits[$case['engine']].' = ';
		$statement = '//script[starts-with(normalize-space(.), "'.$prefix.'")]';
		$script = $I->grabAttributeFrom($this->engineScript($case['engine']), 'src');

		$I->assertSame($script, $I->grabAttributeFrom($statement.'/following-sibling::script[1]', 'src'), 'the statement comes just before the engine\'s script');
		$I->assertSame(
			array('base' => dirname(parse_url($script, PHP_URL_PATH)), 'suffix' => '.min'),
			json_decode((string) substr(trim($I->grabTextFrom($statement)), strlen($prefix), -1), true),
			'the base the page gives the engine is the folder its script is served from'
		);
	}

	/**
	 * @param string $engine
	 * @return string the element that loads the engine's script
	 */
	private function engineScript($engine)
	{
		$scripts = \Helper\Editor::ENGINE_SCRIPTS;

		return $scripts[$engine];
	}
}
