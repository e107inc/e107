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

	const POST_TEXT = 'post';

	const SETTINGS_PAGE = '/usersettings.php';

	const SIGNATURE = 'signature';

	const USER_EDITOR = '/e107_admin/users.php?mode=main&action=edit&id=';

	const ABOUT = 'ue-user-k4w2about';

	const PAGE_EDITOR = '/e107_admin/cpage.php?mode=page&action=edit&id=';

	const CUSTOM_BOX = 'page-fields--box';

	const LEAVING = 'window.e107PageBeforeSave = true;';

	const ARRIVED = 'return window.e107PageBeforeSave !== true && document.readyState === "complete";';

	/** @var string[] what an edited maintenance text was stored as before the save kept an untouched one, by engine */
	private static $editedMaintenanceTextAsBefore = array(
		'tinymce4' => '[html]<p>handwrittenmarkerA paragraph with red text in it.</p>[/html]',
		'hugerte'  => "[html]<p>handwrittenmarkerA paragraph with\xC2\xA0red text in it.</p>[/html]",
	);

	/** @var string[] what an untouched reply quoting the corpus's font body was stored as before the edit form kept an untouched post, by engine */
	private static $quoteReplyAsBefore = array(
		'tinymce4' => "[html]<blockquote>\n<p>A paragraph with red text in it.</p>\n<small><cite title=&quot;admin&quot;>admin</cite></small></blockquote>[/html]",
		'hugerte'  => "[html]<blockquote>\n<p></p>\n<p>A paragraph with red text in it.</p>\n<p></p>\n<small><cite title=&quot;admin&quot;>admin</cite></small></blockquote>[/html]",
	);

	/** @var string|null the administrator's signature before a case changed it */
	private $signatureWas;

	public function _before(\WebDriverTester $I, \Codeception\Scenario $scenario)
	{
		$this->haveTheCasesEngine($I, $scenario);
		$I->amSignedInAs();
	}

	public function _after(\WebDriverTester $I)
	{
		$I->restoreSitePrefs();
		$I->dropForumProbe();

		if($this->signatureWas !== null)
		{
			$I->updateInDatabase('e107_user', array('user_signature' => $this->signatureWas), array('user_id' => 1));
			$this->signatureWas = null;
		}

		$I->dropExtendedFieldColumn(\Test\EditorFixtures::EXTENDED_COLUMN);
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
	 * @dataProvider engines
	 */
	public function aForumPostSavedUntouchedFromItsEditFormIsStoredAsItWas(\WebDriverTester $I, \Codeception\Example $case)
	{
		$ids = $this->haveForumWithPost($I, \Test\EditorCorpus::stored(\Test\EditorCorpus::REWRITTEN));
		$this->openPostForm($I, 'edit&id='.$ids['threadA'].'&post='.$ids['post'], $case['engine']);
		$field = $I->executeJS(\Helper\Editor::FIELD, array(self::POST_TEXT));
		$I->assertTrue($field['marked'], 'precondition: the text area says its save keeps an untouched text');

		$this->saveTheEditorUntouched($I, self::POST_TEXT);
		$I->assertSame(array('post'), $I->executeJS(\Helper\Editor::LISTED), 'and the form lists it as untouched');

		$this->submit($I, '#dataform input[name=update_reply]');

		$I->assertSame(\Test\EditorCorpus::stored(\Test\EditorCorpus::REWRITTEN), $I->grabFromDatabase('e107_forum_post', 'post_entry', array('post_id' => $ids['post'])));
	}

	/**
	 * @dataProvider engines
	 */
	public function anUntouchedReplyQuotingAPostIsStoredThroughTheConversionAsBefore(\WebDriverTester $I, \Codeception\Example $case)
	{
		$ids = $this->haveForumWithPost($I, \Test\EditorCorpus::stored('font'));
		$this->openPostForm($I, 'quote&id='.$ids['threadA'].'&post='.$ids['post'], $case['engine']);
		$this->seeThePostTextUnmarkedAndUnlisted($I);

		$this->submit($I, '#dataform input[name=reply]');

		$posts = $I->grabColumnFromDatabase('e107_forum_post', 'post_entry', array('post_thread' => $ids['threadA']));
		$I->assertCount(3, $posts, 'the reply is stored');
		$I->assertSame(self::$quoteReplyAsBefore[$case['engine']], end($posts));
	}

	/**
	 * @dataProvider engines
	 */
	public function theFormsForANewThreadAndANewReplyAndTheQuickReplyAreNotMarked(\WebDriverTester $I, \Codeception\Example $case)
	{
		$ids = $this->haveForumWithPost($I, \Test\EditorCorpus::stored('font'));

		foreach(array('nt&id='.$ids['forumA'], 'rp&id='.$ids['threadA']) as $form)
		{
			$this->openPostForm($I, $form, $case['engine']);
			$this->seeThePostTextUnmarkedAndUnlisted($I);
		}

		$I->amOnPage('/e107_plugins/forum/forum_viewtopic.php?id='.$ids['threadA']);
		$I->seeElement('textarea');
		$I->dontSeeElement('[data-keeps-untouched]');
		$I->assertSame(array(), $I->executeJS(\Helper\Editor::LISTED));
	}

	/**
	 * @dataProvider engines
	 */
	public function aSignatureSavedUntouchedFromTheSettingsPageIsStoredAsItWas(\WebDriverTester $I, \Codeception\Example $case)
	{
		$this->signatureWas = $I->grabFromDatabase('e107_user', 'user_signature', array('user_id' => 1));
		$I->updateInDatabase('e107_user', array('user_signature' => \Test\EditorCorpus::stored(\Test\EditorCorpus::REWRITTEN)), array('user_id' => 1));
		$I->amOnPage(self::SETTINGS_PAGE);
		$I->waitForEditor(self::SIGNATURE);
		$I->seeEditorEngine($case['engine']);
		$field = $I->executeJS(\Helper\Editor::FIELD, array(self::SIGNATURE));
		$I->assertTrue($field['marked'], 'precondition: the text area says its save keeps an untouched text');

		$this->saveTheEditorUntouched($I, self::SIGNATURE);
		$I->assertSame(array('signature'), $I->executeJS(\Helper\Editor::LISTED), 'and the form lists it as untouched');

		$this->submit($I, '#dataform input[name=updatesettings]');

		$I->assertSame(\Test\EditorCorpus::stored(\Test\EditorCorpus::REWRITTEN), $I->grabFromDatabase('e107_user', 'user_signature', array('user_id' => 1)));
	}

	/**
	 * @dataProvider engines
	 */
	public function aRichTextFieldSavedUntouchedFromTheUserEditorIsStoredAsItWas(\WebDriverTester $I, \Codeception\Example $case)
	{
		$I->haveExtendedFieldColumn(\Test\EditorFixtures::EXTENDED_COLUMN, 14, 'About');
		$member = $I->haveInDatabase('e107_user', \Test\Rows::user(array('user_name' => 'k4w2about', 'user_loginname' => 'k4w2about', 'user_email' => 'k4w2about@example.com', 'user_join' => time(), 'user_class' => '253')));
		$I->haveInDatabase('e107_user_extended', array('user_extended_id' => $member, \Test\EditorFixtures::EXTENDED_COLUMN => \Test\EditorCorpus::stored(\Test\EditorCorpus::REWRITTEN)));
		$I->amOnPage(self::USER_EDITOR.$member);
		$I->waitForEditor(self::ABOUT);
		$I->seeEditorEngine($case['engine']);
		$field = $I->executeJS(\Helper\Editor::FIELD, array(self::ABOUT));
		$I->assertTrue($field['marked'], 'precondition: the text area says its save keeps an untouched text');

		$this->saveTheEditorUntouched($I, self::ABOUT);
		$I->assertSame(array(\Test\EditorFixtures::EXTENDED_BOX), $I->executeJS(\Helper\Editor::LISTED), 'and the form lists it as untouched');

		$this->submit($I, '#etrigger-submit');

		$I->assertSame(\Test\EditorCorpus::stored(\Test\EditorCorpus::REWRITTEN), $I->grabFromDatabase('e107_user_extended', \Test\EditorFixtures::EXTENDED_COLUMN, array('user_extended_id' => $member)));
	}

	/**
	 * @dataProvider engines
	 */
	public function aCustomRichTextFieldSavedUntouchedFromThePageFormIsStoredAsItWas(\WebDriverTester $I, \Codeception\Example $case)
	{
		$I->haveCurrentDatabaseStructure();
		$chapter = $I->haveInDatabase('e107_page_chapters', \Test\Rows::chapter(array(
			'chapter_parent' => 1,
			'chapter_name'   => 'k4w2 custom fields',
			'chapter_sef'    => 'k4w2-custom-fields',
			'chapter_fields' => json_encode(array('box' => array('title' => 'Box', 'type' => 'bbarea', 'writeParms' => '', 'help' => ''))),
		)));
		$stored = array('box' => \Test\EditorCorpus::stored(\Test\EditorCorpus::REWRITTEN), '__trust__' => array('box' => 1));
		$page = $I->haveInDatabase('e107_page', \Test\Rows::page(array(
			'page_title'     => 'k4w2 custom fields',
			'page_sef'       => 'k4w2-custom-fields',
			'page_chapter'   => $chapter,
			'page_text'      => 'Text',
			'page_author'    => 1,
			'page_datestamp' => time(),
			'page_fields'    => json_encode($stored),
		)));
		$I->amOnPage(self::PAGE_EDITOR.$page);
		$I->waitForEditor(self::CUSTOM_BOX);
		$I->seeEditorEngine($case['engine']);
		$field = $I->executeJS(\Helper\Editor::FIELD, array(self::CUSTOM_BOX));
		$I->assertTrue($field['marked'], 'precondition: the text area says its save keeps an untouched text');

		$this->saveTheEditorUntouched($I, self::CUSTOM_BOX);
		$I->assertContains('page_fields__box', $I->executeJS(\Helper\Editor::LISTED), 'and the form lists it as untouched');

		$this->submit($I, '#etrigger-submit');

		$saved = json_decode($I->grabFromDatabase('e107_page', 'page_fields', array('page_id' => $page)), true);
		$I->assertSame(array($stored['box'], 1), array($saved['box'], $saved['__trust__']['box']), 'saved untouched, the field is stored as it was, with its level');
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
		$this->submit($I, '#core-ugflag-form button[name=updatesettings]');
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
	 * Click a form's button and wait for the page that answers.
	 *
	 * @param \WebDriverTester $I
	 * @param string $button
	 * @return void
	 */
	private function submit(\WebDriverTester $I, $button)
	{
		$I->executeJS(self::LEAVING);
		$I->click($button);
		$I->waitForJS(self::ARRIVED, self::TIMEOUT);
	}

	/**
	 * @param \WebDriverTester $I
	 * @param string $text the reply's text as stored
	 * @return array the ids of {@see \Helper\ForumFixture::haveForumStructure()}, and under post the id of a reply of the administrator's that holds $text
	 */
	private function haveForumWithPost(\WebDriverTester $I, $text)
	{
		$I->haveForumPluginInstalled();
		$ids = $I->haveForumStructure();
		$ids['post'] = $I->haveForumPost($text, $ids['threadA'], $ids['forumA'], 1);
		$I->purgeForumPermCache();

		return $ids;
	}

	/**
	 * Open one of the forum's post forms and wait for its editor.
	 *
	 * @param \WebDriverTester $I
	 * @param string $form the form's action and ids, as its address carries them after f=
	 * @param string $engine
	 * @return void
	 */
	private function openPostForm(\WebDriverTester $I, $form, $engine)
	{
		$I->amOnPage(\Helper\ForumFixture::POST_FORM.$form);
		$I->waitForEditor(self::POST_TEXT);
		$I->seeEditorEngine($engine);
	}

	/**
	 * The post's text area does not say its save keeps an untouched text, and the form lists nothing as untouched when its editor saves.
	 *
	 * @param \WebDriverTester $I
	 * @return void
	 */
	private function seeThePostTextUnmarkedAndUnlisted(\WebDriverTester $I)
	{
		$field = $I->executeJS(\Helper\Editor::FIELD, array(self::POST_TEXT));
		$I->assertFalse($field['marked'], 'the text area does not say its save keeps an untouched text');

		$I->saveEditors();
		$I->assertSame(array(), $I->executeJS(\Helper\Editor::LISTED), 'and the form lists nothing as untouched');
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
