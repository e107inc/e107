<?php

/**
 * An editor on a text area whose save keeps an untouched text writes its own output into the text area as before and lists the text area as untouched when its author did not change it, and the save stores what was stored; a changed editor, and an editor on a text area without the mark, is saved through the conversion as before (#5689). One case per engine and fixture of tests/_data/editor/corpus.php, and one per engine for each other way an editor comes to hold something the form did not give it.
 */
class EditorPassThroughCest
{
	use \Test\EditorEngineCases;

	const MARKER = 'passthroughmarker';

	/** User class of the main administrators. */
	const MAIN_ADMINISTRATORS = 250;

	/** The fixture whose page is unloaded and restored. */
	const UNLOADED = 'page_break';

	/** The fixture whose edited save is held to the bytes the conversion stored before. */
	const EDITED = 'page_break';

	/** A stored text that leaves the editor empty. */
	const EMPTY_EDITOR = '[html][/html]';

	const SUBMITTED = "A line somebody submitted.\nAnd a second line.";

	/** A stored text PHP cannot be sure a browser reads as it does. */
	const UNSURE = 'AT&T moved in since';

	const TYPED_INTO = 'document.getElementById(arguments[0]).dispatchEvent(new Event("input", {bubbles: true}));';

	/** Whether the editors on the page hand their texts over. */
	const SAVES = 'try { window.tinymce.triggerSave(); return true; } catch (error) { return false; }';

	/** @var string[] by engine, what a save stores for the body of {@see EditorPassThroughCest::EDITED} after the marker is typed where it begins; recorded with the plugin as it was before it listed an untouched editor */
	private static $editedAsBefore = array(
		'tinymce4' => "[html]<p>passthroughmarkerPage one</p>\n<p>[newpage]Page two</p>[/html]",
		'hugerte'  => "[html]<p>passthroughmarkerPage one</p>\n<p>[newpage]Page two</p>[/html]",
	);

	/** @var string[][] by engine, the content events an editor fires while it starts over {@see EditorPassThroughCest::SUBMITTED} on the create form; recorded the same way */
	private static $startUpAsBefore = array(
		'tinymce4' => array('beforesetcontent', 'setcontent', 'loadcontent', 'beforegetcontent', 'getcontent'),
		'hugerte'  => array('beforesetcontent', 'setcontent', 'loadcontent', 'beforegetcontent', 'getcontent'),
	);

	/** @var string[] by engine, what the editor writes back for {@see EditorPassThroughCest::SUBMITTED} on the create form; recorded the same way */
	private static $submittedAsBefore = array(
		'tinymce4' => '[html]<p>A line somebody submitted.<br>And a second line.<br>[<strong class="bbcode bold bbcode-b">Submitted by somebody</strong>]</p>[/html]',
		'hugerte'  => '[html]<p>A line somebody submitted.<br>And a second line.<br>[<strong class="bbcode bold bbcode-b">Submitted by somebody</strong>]</p>[/html]',
	);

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
	 * @dataProvider cases
	 */
	public function anUntouchedEditorIsListedAndItsTextIsStoredAsItWas(\WebDriverTester $I, \Codeception\Example $case)
	{
		$fixture = $this->haveFixture($I, $case['fixture']);
		$id = $this->haveNewsItem($I, $fixture['stored'], $fixture['stored']);
		$this->openEditor($I, $id);
		$I->seeEditorEngine($case['engine']);

		$body = $this->grabField($I);
		$extended = $this->grabField($I, \Helper\NewsForm::EXTENDED);
		$I->assertNotSame('', $body['shown'], 'precondition: the form shows the item');
		$I->assertSame(array(true, true), array($body['marked'], $extended['marked']), 'precondition: both text areas say their save keeps an untouched text');
		$this->seeTheConversionRewritesExactlyAFlaggedFixture($I, $fixture, 'rewritten_by_'.$case['engine'], $body['shown']);

		$this->saveBothEditorsUntouched($I);

		$I->saveNewsItem();
		$I->assertSame($fixture['stored'], $I->grabNewsBody($id), 'saved untouched, the body is stored as it was');
		$I->assertSame($fixture['stored'], $I->grabNewsExtended($id), 'and so is the extended text');

		$this->openEditor($I, $id);
		$this->saveAnEditedBodyBesideAnUntouchedExtendedText($I, $id, $fixture['stored']);
	}

	/**
	 * @dataProvider engines
	 */
	public function whatTheEditorCannotKeepStopsTheSaveOnlyOfAnEditedText(\WebDriverTester $I, \Codeception\Example $case)
	{
		$I->haveSitePrefUntilAfter('post_script', self::MAIN_ADMINISTRATORS);
		$stored = '[html]<p>A paragraph.</p>[/html]';
		$id = $this->haveNewsItem($I, $stored, $stored);
		$this->openEditor($I, $id);
		$I->seeEditorEngine($case['engine']);

		$I->haveEditorRestartedOver(\Helper\NewsForm::BODY, '[html]<p onclick="run()">A paragraph.</p>[/html]');
		$I->assertStringContainsString('If you change this text and save it, this will be left out: onclick.', $I->grabEditorNotices(\Helper\NewsForm::BODY));
		$this->saveBothEditorsUntouched($I);

		$I->typeInEditor(\Helper\NewsForm::BODY, self::MARKER);
		$I->assertFalse($I->executeJS(self::SAVES), 'an edited text is not handed over before its author was told');
		$I->assertSame(array('news_extended'), $I->executeJS(\Helper\Editor::LISTED));
	}

	/**
	 * @dataProvider engines
	 */
	public function aTextShownAsSourceIsStoredAsItWasWhenNobodyChangesIt(\WebDriverTester $I)
	{
		$fixture = $this->haveFixture($I, 'script');
		$id = $this->haveNewsItem($I, $fixture['stored'], $fixture['stored']);
		$I->amEditingNewsItem($id);
		$body = $this->grabField($I);
		$I->assertSame(array($body['shown'], true), array($body['value'], $body['marked']), 'precondition: no editor changed the box, and its save keeps an untouched text');

		$I->saveNewsItem();

		$I->assertSame(array($fixture['stored'], $fixture['stored']), array($I->grabNewsBody($id), $I->grabNewsExtended($id)));
	}

	/**
	 * @dataProvider engines
	 */
	public function anEditorSavedUntouchedAndThenEditedIsNoLongerListed(\WebDriverTester $I, \Codeception\Example $case)
	{
		$fixture = $this->haveFixture($I, self::EDITED);
		$id = $this->haveNewsItem($I, $fixture['stored'], $fixture['stored']);
		$this->openEditor($I, $id);
		$I->seeEditorEngine($case['engine']);

		$this->saveBothEditorsUntouched($I);
		$this->saveAnEditedBodyBesideAnUntouchedExtendedText($I, $id, $fixture['stored']);
	}

	/**
	 * @dataProvider engines
	 */
	public function anEditedEditorIsSavedThroughTheConversionAsBefore(\WebDriverTester $I, \Codeception\Example $case)
	{
		$fixture = $this->haveFixture($I, self::EDITED);
		$id = $this->haveNewsItem($I, $fixture['stored'], $fixture['stored']);
		$this->openEditor($I, $id);
		$I->seeEditorEngine($case['engine']);

		$I->typeInEditor(\Helper\NewsForm::BODY, self::MARKER);
		$I->saveNewsItem();

		$I->assertSame(self::$editedAsBefore[$case['engine']], $I->grabNewsBody($id));
	}

	/**
	 * @dataProvider engines
	 */
	public function anUntouchedEditorOnATextAreaWithoutTheMarkIsConvertedAsBefore(\WebDriverTester $I, \Codeception\Example $case)
	{
		$I->amCreatingNewsItemFromSubmitted(self::SUBMITTED);
		$I->waitForEditor(\Helper\NewsForm::BODY);
		$I->seeEditorEngine($case['engine']);

		$field = $this->grabField($I);
		$I->assertStringContainsString('A line somebody submitted.', $field['shown'], 'precondition: the form shows the submitted text');
		$I->assertFalse($field['marked'], 'precondition: no save keeps the text of an item that does not exist yet');

		$I->saveEditors();

		$I->assertSame(self::$submittedAsBefore[$case['engine']], $this->grabField($I)['value']);
		$I->assertSame(array(), $I->executeJS(\Helper\Editor::LISTED), 'and the form lists nothing as untouched');
	}

	/**
	 * @dataProvider engines
	 */
	public function anUntouchedEditorKeepsATextWhoseMarkupIsStoredEncoded(\WebDriverTester $I, \Codeception\Example $case)
	{
		$id = $this->haveNewsItem($I, \Test\EditorFixtures::ENCODED, \Test\EditorFixtures::ENCODED);
		$this->openEditor($I, $id);
		$I->seeEditorEngine($case['engine']);

		$body = $this->grabField($I);
		$extended = $this->grabField($I, \Helper\NewsForm::EXTENDED);
		$I->assertSame(array(true, true), array($body['marked'], $extended['marked']), 'precondition: both text areas say their save keeps an untouched text');
		$I->assertStringContainsString('&lt;b&gt;bold&lt;/b&gt;', $I->grabEditorContent(\Helper\NewsForm::BODY), 'precondition: the editor holds the markup as text');

		$this->saveBothEditorsUntouched($I);

		$I->saveNewsItem();
		$I->assertSame(array(\Test\EditorFixtures::ENCODED, \Test\EditorFixtures::ENCODED), array($I->grabNewsBody($id), $I->grabNewsExtended($id)), 'saved untouched, both are stored as they were');
	}

	/**
	 * @dataProvider engines
	 */
	public function anUntouchedEditorKeepsWhatWasStoredSinceItsFormWasDrawn(\WebDriverTester $I, \Codeception\Example $case)
	{
		$fixture = $this->haveFixture($I, self::EDITED);
		$id = $this->haveNewsItem($I, $fixture['stored'], $fixture['stored']);
		$this->openEditor($I, $id);
		$I->seeEditorEngine($case['engine']);
		$since = '[html]<p>Stored by somebody else since.</p>[/html]';

		$I->haveNewsItemChanged($id, array('news_body' => $since, 'news_extended' => self::UNSURE));
		$I->saveNewsItem();

		$I->assertSame($since, $I->grabNewsBody($id), 'the form\'s older text is not written over it');
		$I->assertSame(self::UNSURE, $I->grabNewsExtended($id), 'nor over a text the form would not have marked');
	}

	/**
	 * @dataProvider engines
	 */
	public function aTextAreaChangedBehindItsEditorIsNoLongerListedAsUntouched(\WebDriverTester $I, \Codeception\Example $case)
	{
		$fixture = $this->haveFixture($I, \Test\EditorCorpus::REWRITTEN);
		$this->openEditor($I, $this->haveNewsItem($I, $fixture['stored'], $fixture['stored']));
		$I->seeEditorEngine($case['engine']);
		$this->saveBothEditorsUntouched($I);

		$I->executeJS(self::TYPED_INTO, array(\Helper\NewsForm::BODY));
		$I->assertSame(array('news_extended'), $I->executeJS(\Helper\Editor::LISTED), 'typing into the text area itself takes its listing away');

		$output = $I->grabEditorContent(\Helper\NewsForm::EXTENDED);
		$I->removeEditor(\Helper\NewsForm::EXTENDED);
		$I->assertSame(array(), $I->executeJS(\Helper\Editor::LISTED), 'and so does taking the editor away');
		$I->seeTextAreaHoldsItsEditorsOutput(\Helper\NewsForm::EXTENDED, $output);
	}

	/**
	 * @dataProvider engines
	 */
	public function anEditorOnATextAreaWithoutTheMarkStartsAsBefore(\WebDriverTester $I, \Codeception\Example $case)
	{
		$I->amCreatingNewsItemFromSubmitted(self::SUBMITTED);
		$I->waitForEditor(\Helper\NewsForm::BODY);
		$I->seeEditorEngine($case['engine']);
		$I->assertFalse($this->grabField($I)['marked'], 'precondition: no save keeps the text of an item that does not exist yet');

		$I->assertSame(self::$startUpAsBefore[$case['engine']], $I->grabEditorStartUpEvents(\Helper\NewsForm::BODY));
	}

	/**
	 * @dataProvider engines
	 */
	public function anEditorOnATextAreaWithTheMarkAsksForItsContentOnceMoreWhileItStarts(\WebDriverTester $I, \Codeception\Example $case)
	{
		$fixture = $this->haveFixture($I, self::EDITED);
		$this->openEditor($I, $this->haveNewsItem($I, $fixture['stored']));
		$I->seeEditorEngine($case['engine']);
		$I->assertTrue($this->grabField($I)['marked'], 'precondition: the save keeps this text');

		$expected = self::$startUpAsBefore[$case['engine']];
		array_splice($expected, array_search('loadcontent', $expected) + 1, 0, array('beforegetcontent', 'postprocess', 'getcontent'));

		$I->assertSame($expected, $I->grabEditorStartUpEvents(\Helper\NewsForm::BODY), 'straight after the load, and nothing else');
	}

	/**
	 * @dataProvider engines
	 */
	public function aDraftTheEngineRestoresAtStartUpIsSavedThroughTheConversion(\WebDriverTester $I, \Codeception\Example $case)
	{
		$id = $this->haveNewsItem($I, self::EMPTY_EDITOR);
		$this->openEditor($I, $id);
		$I->seeEditorEngine($case['engine']);

		$I->haveEditorRestartedOverDraft(\Helper\NewsForm::BODY, '<p>'.self::MARKER.'</p>');
		$field = $this->grabField($I);
		$I->assertSame(array(self::EMPTY_EDITOR, true), array($field['value'], $field['marked']), 'precondition: the form gave the editor a text its save keeps, which leaves the editor empty');
		$I->assertStringContainsString(self::MARKER, $I->grabEditorContent(\Helper\NewsForm::BODY), 'precondition: the editor holds the restored draft');

		$I->saveNewsItem();
		$this->seeTheMarkerStoredOnceThroughTheConversion($I, $id);
	}

	/**
	 * @dataProvider engines
	 */
	public function aFieldTheEngineWroteWhenThePageUnloadedIsSavedThroughTheConversion(\WebDriverTester $I, \Codeception\Example $case)
	{
		$fixture = $this->haveFixture($I, self::UNLOADED);
		$id = $this->haveNewsItem($I, $fixture['stored']);
		$this->openEditor($I, $id);
		$I->seeEditorEngine($case['engine']);

		$I->typeInEditor(\Helper\NewsForm::BODY, self::MARKER);
		$I->haveEditorRestartedOverItsUnloadedField(\Helper\NewsForm::BODY);
		$field = $this->grabField($I);
		$I->assertNotSame($field['shown'], $field['value'], 'precondition: the field no longer holds what the page rendered');

		$I->saveNewsItem();

		$this->seeTheMarkerStoredOnceThroughTheConversion($I, $id);
		$I->assertStringNotContainsString('data-mce-', $I->grabNewsBody($id), 'and none of the engine\'s own attributes is stored with it');
	}

	/**
	 * @return array[] the engine and the fixture name of every case
	 */
	protected function cases()
	{
		$cases = array();

		foreach ($this->engines() as $engine)
		{
			foreach (\Test\EditorCorpus::cases(function ($fixture) { return empty($fixture['source']); }) as $case)
			{
				$cases[] = array('engine' => $engine['engine'], 'fixture' => $case[0]);
			}
		}

		return $cases;
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $name
	 * @return array the fixture, with the preferences it needs set for this test and the hosts its markup asks for declared
	 */
	private function haveFixture(\WebDriverTester $I, $name)
	{
		$corpus = \Test\EditorCorpus::fixtures();
		$fixture = $corpus[$name];
		$needs = isset($fixture['needs']) ? $fixture['needs'] : array();

		foreach (isset($needs['prefs']) ? $needs['prefs'] : array() as $pref => $value)
		{
			$I->haveSitePrefUntilAfter($pref, $value);
		}

		foreach (isset($needs['outbound']) ? $needs['outbound'] : array() as $host)
		{
			$I->expectOutboundRequest($host);
		}

		return $fixture;
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $body the item's body as stored
	 * @param string $extended its extended text as stored
	 * @return int the id of a news item the signed-in administrator can open and save
	 */
	private function haveNewsItem(\WebDriverTester $I, $body, $extended = '')
	{
		return $I->haveNewsItem(array(
			'news_title'    => 'Editor fixture',
			'news_sef'      => 'editor-fixture',
			'news_body'     => $body,
			'news_extended' => $extended,
			'news_author'   => 1,
			'news_category' => 1,
		));
	}

	/**
	 * Open the item's edit form and wait for the editors on its body and on its extended text.
	 *
	 * @param \WebDriverTester $I
	 * @param int $id the news item
	 * @return void
	 */
	private function openEditor(\WebDriverTester $I, $id)
	{
		$I->amEditingNewsItem($id);
		$I->waitForEditor(\Helper\NewsForm::BODY);
		$I->waitForEditor(\Helper\NewsForm::EXTENDED);
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $id the text area's id attribute
	 * @return array the field's value, the text the page rendered into it and whether it says its save keeps an untouched text, keyed value, shown and marked
	 */
	private function grabField(\WebDriverTester $I, $id = \Helper\NewsForm::BODY)
	{
		return $I->executeJS(\Helper\Editor::FIELD, array($id));
	}

	/**
	 * Have both editors save untouched, and see each text area hold its editor's own output and the form list both as untouched.
	 *
	 * @param \WebDriverTester $I
	 * @return void
	 */
	private function saveBothEditorsUntouched(\WebDriverTester $I)
	{
		$I->saveEditors();
		$I->seeTextAreaHoldsItsEditorsOutput(\Helper\NewsForm::BODY);
		$I->seeTextAreaHoldsItsEditorsOutput(\Helper\NewsForm::EXTENDED);
		$I->assertSame(array('news_body', 'news_extended'), $I->executeJS(\Helper\Editor::LISTED), 'the form lists both as untouched');
	}

	/**
	 * Type the marker into the body, see the form list only the extended text once the editors save, and save the item: the marker is stored once through the conversion and the extended text as it was.
	 *
	 * @param \WebDriverTester $I
	 * @param int $id the news item, open in the form
	 * @param string $extended its extended text as stored
	 * @return void
	 */
	private function saveAnEditedBodyBesideAnUntouchedExtendedText(\WebDriverTester $I, $id, $extended)
	{
		$I->typeInEditor(\Helper\NewsForm::BODY, self::MARKER);
		$I->saveEditors();
		$I->assertSame(array('news_extended'), $I->executeJS(\Helper\Editor::LISTED), 'an edited body is no longer listed as untouched');

		$I->saveNewsItem();
		$this->seeTheMarkerStoredOnceThroughTheConversion($I, $id);
		$I->assertSame($extended, $I->grabNewsExtended($id), 'beside an edited body, the untouched extended text is stored as it was');
	}

	/**
	 * @param \WebDriverTester $I
	 * @param int $id the news item
	 * @return void
	 */
	private function seeTheMarkerStoredOnceThroughTheConversion(\WebDriverTester $I, $id)
	{
		$stored = $I->grabNewsBody($id);

		$I->assertSame(1, substr_count($stored, self::MARKER), 'what the editor held and the form did not is stored once: '.$stored);
		$I->assertStringStartsWith('[html]', $stored, 'and it is stored through the conversion');
	}

	/**
	 * What the editor hands back through the conversion, outside a save, differs from the text the form gave it exactly when the fixture carries a true $flag; an engine the corpus holds no such flag for is not asked, nor is an image fixture.
	 *
	 * @param \WebDriverTester $I
	 * @param array $fixture
	 * @param string $flag
	 * @param string $shown
	 * @return void
	 */
	private function seeTheConversionRewritesExactlyAFlaggedFixture(\WebDriverTester $I, array $fixture, $flag, $shown)
	{
		if (!isset($fixture[$flag]) || $fixture['image'])
		{
			return;
		}

		$I->assertSame($fixture[$flag], $I->grabEditorContent(\Helper\NewsForm::BODY) !== $shown,
			'the corpus says whether this engine rewrites the fixture');
	}
}
