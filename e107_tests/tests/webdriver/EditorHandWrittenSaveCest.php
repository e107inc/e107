<?php

/**
 * A form whose page saves its editor area with its own code stores what was stored when the editor lists the text as untouched, and stores an edited text through the conversion as before (#5689). One case per engine and save.
 */
class EditorHandWrittenSaveCest
{
	use \Test\EditorEngineCases;

	const TIMEOUT = 20;

	const MARKER = 'handwrittenmarker';

	const MAINTENANCE_PAGE = '/e107_admin/ugflag.php';

	const MAINTENANCE_TEXT = 'maintainance-text';

	const LEAVING = 'window.e107PageBeforeSave = true;';

	const ARRIVED = 'return window.e107PageBeforeSave !== true && document.readyState === "complete";';

	/** @var string[] what an edited maintenance text was stored as before the save kept an untouched one, by engine */
	private static $editedMaintenanceTextAsBefore = array(
		'tinymce4' => '[html]<p>handwrittenmarkerA paragraph with red text in it.</p>[/html]',
	);

	public function _before(\WebDriverTester $I)
	{
		$I->amSignedInAs();
	}

	public function _after(\WebDriverTester $I)
	{
		$I->restoreSitePrefs();
	}

	/**
	 * @dataProvider engines
	 */
	public function theMaintenanceTextSavedUntouchedIsStoredAsItWas(\WebDriverTester $I, \Codeception\Example $case)
	{
		$this->openMaintenanceText($I, $case['engine'], \Test\EditorCorpus::stored(\Test\EditorCorpus::REWRITTEN));
		$field = $I->executeJS(\Helper\Editor::FIELD, array(self::MAINTENANCE_TEXT));
		$I->assertTrue($field['marked'], 'precondition: the text area says its save keeps an untouched text');

		$this->saveTheEditorUntouched($I, self::MAINTENANCE_TEXT);
		$I->assertSame(array('maintainance_text'), $I->executeJS(\Helper\Editor::LISTED), 'and the form lists it as untouched');

		$this->saveMaintenanceText($I);

		$I->assertSame(\Test\EditorCorpus::stored(\Test\EditorCorpus::REWRITTEN), $this->grabMaintenanceText($I));
	}

	/**
	 * @dataProvider engines
	 */
	public function anEditedMaintenanceTextIsStoredThroughTheConversionAsBefore(\WebDriverTester $I, \Codeception\Example $case)
	{
		$this->openMaintenanceText($I, $case['engine'], \Test\EditorCorpus::stored('font'));

		$I->typeInEditor(self::MAINTENANCE_TEXT, self::MARKER);
		$this->saveMaintenanceText($I);

		$I->assertSame(self::$editedMaintenanceTextAsBefore[$case['engine']], $this->grabMaintenanceText($I));
	}

	/**
	 * Open the maintenance page over a stored text and wait for its editor.
	 *
	 * @param \WebDriverTester $I
	 * @param string $engine
	 * @param string $text the maintenance text as stored
	 * @return void
	 */
	private function openMaintenanceText(\WebDriverTester $I, $engine, $text)
	{
		$I->haveSitePrefUntilAfter('maintainance_text', $text);
		$I->amOnPage(self::MAINTENANCE_PAGE);
		$I->waitForEditor(self::MAINTENANCE_TEXT);
		$I->seeEditorEngine($engine);
	}

	/**
	 * Submit the maintenance form and wait for the page that answers.
	 *
	 * @param \WebDriverTester $I
	 * @return void
	 */
	private function saveMaintenanceText(\WebDriverTester $I)
	{
		$I->executeJS(self::LEAVING);
		$I->click('#core-ugflag-form button[name=updatesettings]');
		$I->waitForJS(self::ARRIVED, self::TIMEOUT);
	}

	/**
	 * Have the editor on #$id save untouched, and see its text area hold the editor's own output, which is not what the page rendered.
	 *
	 * @param \WebDriverTester $I
	 * @param string $id the textarea's id attribute
	 * @return void
	 */
	private function saveTheEditorUntouched(\WebDriverTester $I, $id)
	{
		$I->saveEditors();
		$I->seeTextAreaHoldsItsEditorsOutput($id);

		$field = $I->executeJS(\Helper\Editor::FIELD, array($id));
		$I->assertNotSame($field['shown'], $field['value'], 'precondition: the editor\'s own output is not what the page rendered, so only the list can keep the text');
	}

	/**
	 * @param \WebDriverTester $I
	 * @return string the maintenance text as stored, which is left stored
	 */
	private function grabMaintenanceText(\WebDriverTester $I)
	{
		$stored = $I->haveSitePref('maintainance_text', \Test\EditorCorpus::stored('font'));
		$I->haveSitePref('maintainance_text', $stored);

		return $stored;
	}
}
