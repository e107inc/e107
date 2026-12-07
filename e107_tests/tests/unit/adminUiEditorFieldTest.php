<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * An editor field of an admin edit form, or an editor preference, saved without touching its text keeps the stored text, and its text area says so; through fixtures/AdminUiEditorFieldPage.php in a booted child as the CLI main admin, with the editor preference on.
 */
class adminUiEditorFieldTest extends \Test\Unit
{
	use \Test\EditorAreas;

	const TABLE = 'admin_ui_editor_field';

	const PAGE = 'e107_tests/tests/unit/fixtures/AdminUiEditorFieldPage.php';

	/** What an untouched form posts for the aside of the mode unstored, recorded with master's handlers. */
	const ASIDE_POSTED = '[html]<p>The aside, <font color="#0000ff">kept by the page</font>.</p>[/html]';

	/** @var callable puts the stored core preferences back */
	private $restorePrefs;

	protected function _before()
	{
		$this->restorePrefs = $this->keepStoredCorePrefs();
		\Test\CoreTable::create('admin_history');

		e107::getDb()->execute('CREATE TABLE IF NOT EXISTS `'.MPREFIX.self::TABLE."` (`ef_id` int(10) unsigned NOT NULL auto_increment, `ef_title` varchar(255) NOT NULL default '', `ef_body` text, `ef_intro` text, `ef_extra` text, PRIMARY KEY (`ef_id`)) ENGINE=InnoDB");
	}

	protected function _after()
	{
		putenv('QUERY_STRING');

		call_user_func($this->restorePrefs);
		\Test\CoreTable::drop(self::TABLE);
		\Test\CoreTable::drop('admin_history');
	}

	public function testAnEditorFieldSavedUntouchedKeepsItsStoredText()
	{
		$id = $this->seed(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('center'));

		$this->save(self::ADMIN_UI_EDIT.$id, $this->form(self::ADMIN_UI_EDIT.$id, 'ef_title'));

		self::assertSame(array('ef_body' => \Test\EditorCorpus::stored('font'), 'ef_intro' => \Test\EditorCorpus::stored('center')), $this->stored($id));
	}

	public function testAnEditorAreaAFieldsOwnMethodDrawsIsFilteredAsBeforeUnlessItsPageNamesIt()
	{
		$id = $this->seed(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('center'), \Test\EditorCorpus::stored('font'));
		$edit = self::ADMIN_UI_EDIT.$id;
		$page = $this->page($edit);

		$this->save($edit, $this->untouchedSubmission($page, 'ef_title'));

		$marks = $this->marks($page);
		self::assertFalse($marks['ef_extra']);
		self::assertSame(\Test\EditorFixtures::FONT_FILTERED, $this->storedExtra($id));
	}

	public function testAFieldThatIsNoEditorFieldKeepsWhatItDeclaresUnderTheSameKey()
	{
		$page = $this->page(self::ADMIN_UI_EDIT.$this->seed(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('center'), \Test\EditorCorpus::stored('font')));

		self::assertSame(1, preg_match_all('#<!-- (\w+) carries (.*?) -->#', $page, $rows, PREG_SET_ORDER), "only the title declares the key:\n".$page);
		self::assertSame(array('text', "'its own'"), array($rows[0][1], $rows[0][2]));
	}

	public function testAnEditedEditorFieldIsFilteredAsBefore()
	{
		$id = $this->seed(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('center'));
		$form = $this->form(self::ADMIN_UI_EDIT.$id, 'ef_title');
		$form['ef_body'] = str_replace('red text', 'edited text', $form['ef_body']);

		$this->save(self::ADMIN_UI_EDIT.$id, $form);

		self::assertSame(array('ef_body' => \Test\EditorFixtures::FONT_EDITED_FILTERED, 'ef_intro' => \Test\EditorCorpus::stored('center')), $this->stored($id));
	}

	public function testAnEditorFieldTheRequestListsAsUntouchedKeepsItsStoredTextWhateverWasPosted()
	{
		$id = $this->seed(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('center'));
		$form = $this->form(self::ADMIN_UI_EDIT.$id, 'ef_title');
		$form['ef_body'] = str_replace('red text', 'edited text', $form['ef_body']);
		$form['ef_intro'] = 'Something else altogether';

		$this->save(self::ADMIN_UI_EDIT.$id, array('e-untouched' => array('ef_intro')) + $form);

		self::assertSame(array('ef_body' => \Test\EditorFixtures::FONT_EDITED_FILTERED, 'ef_intro' => \Test\EditorCorpus::stored('center')), $this->stored($id));
	}

	public function testAnEditorFieldListedAsUntouchedKeepsTheTextStoredSinceItsFormWasDrawn()
	{
		$id = $this->seed(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('center'));
		$form = $this->form(self::ADMIN_UI_EDIT.$id, 'ef_title');
		e107::getDb()->createQueryBuilder()->update(self::TABLE)->set('ef_body', 'AT&T moved in since')->where('ef_id', $id)->execute();

		$this->save(self::ADMIN_UI_EDIT.$id, array('e-untouched' => array('ef_body')) + $form);

		self::assertSame(array('ef_body' => 'AT&T moved in since', 'ef_intro' => \Test\EditorCorpus::stored('center')), $this->stored($id));
	}

	public function testAListingOfUntouchedAreasChangesNothingWhereTheSaveKeepsNoStoredText()
	{
		$id = $this->seed(\Test\EditorCorpus::stored('font'), '', \Test\EditorCorpus::stored('font'));
		$edit = self::ADMIN_UI_EDIT.$id;
		$form = $this->form($edit, 'ef_title');
		$listed = array('e-untouched' => array('ef_title', 'ef_extra', 'ef_intro', 'ef_body'));

		$this->save($edit, $listed + array('ef_title' => 'retitled', 'ef_intro' => $form['ef_body']) + $form);

		self::assertSame(array('ef_body' => \Test\EditorCorpus::stored('font'), 'ef_intro' => \Test\EditorFixtures::FONT_FILTERED), $this->stored($id), 'an empty stored text is replaced by the filtered post');
		self::assertSame(\Test\EditorFixtures::FONT_FILTERED, $this->storedExtra($id), 'a field the page names to nobody is filtered');
		self::assertSame('retitled', $this->column($id, 'ef_title'), 'a field that is no editor area is saved');

		$this->page(self::ADMIN_UI_CREATE, $listed + array('etrigger_submit' => 'create', 'ef_title' => 'created', 'ef_extra' => '') + $form);
		$created = e107::getDb()->createQueryBuilder()->select(array('ef_body'))->from(self::TABLE)->where('ef_title', 'created')->fetchRow();

		self::assertSame(array('ef_body' => \Test\EditorFixtures::FONT_FILTERED), $created, 'a new record is filtered');
	}

	public function testAHookBeforeASaveIsHandedTheKeysItWasHandedWithoutAListingOfUntouchedAreas()
	{
		$edit = self::ADMIN_UI_EDIT.$this->seed(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('center'));
		$form = $this->form($edit, 'ef_title');

		$plain = $this->handed('beforeUpdate', $this->save($edit, $form));
		$listed = $this->handed('beforeUpdate', $this->save($edit, array('e-untouched' => array('ef_body')) + $form));

		self::assertContains('e-token', $plain);
		self::assertContains('ef_body', $plain);
		self::assertSame($plain, $listed);

		$this->haveStoredCorePrefs(array('k4w2_ef_note' => \Test\EditorCorpus::stored('font')));
		$form = $this->form('mode=main&action=prefs', 'k4w2_ef_note');

		$plain = $this->handed('beforePrefsSave', $this->save('mode=main&action=prefs', $form, 'etrigger_save'));
		$listed = $this->handed('beforePrefsSave', $this->save('mode=main&action=prefs', array('e-untouched' => array('k4w2_ef_note')) + $form, 'etrigger_save'));

		self::assertContains('k4w2_ef_note', $plain);
		self::assertSame($plain, $listed);
	}

	public function testTheListOfUntouchedAreasIsGoneFromThePostOnceASaveHasReadItAndIsStoredNowhere()
	{
		$id = $this->seed(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('center'));
		$edit = self::ADMIN_UI_EDIT.$id;
		$form = $this->form($edit, 'ef_title');
		$listed = array('e-untouched' => array('ef_body', 'k4w2-listed', 'k4w2_ef_note'));

		$plain = $this->found('afterUpdate', $this->save($edit, $form));
		$after = $this->found('afterUpdate', $this->save($edit, $listed + $form));
		$row = json_encode(e107::getDb()->createQueryBuilder()->select(array('*'))->from(self::TABLE)->where('ef_id', $id)->fetchRow());

		self::assertContains('ef_body', $plain);
		self::assertSame($plain, $after, 'a record');
		self::assertStringContainsString('"ef_id"', $row);
		self::assertStringNotContainsString('untouched', $row);
		self::assertStringNotContainsString('k4w2-listed', $row);

		$this->haveStoredCorePrefs(array('k4w2_ef_note' => \Test\EditorCorpus::stored('font')));
		$form = $this->form('mode=main&action=prefs', 'k4w2_ef_note');

		$plain = $this->found('afterPrefsSave', $this->save('mode=main&action=prefs', $form, 'etrigger_save'));
		$after = $this->found('afterPrefsSave', $this->save('mode=main&action=prefs', $listed + $form, 'etrigger_save'));
		$prefs = self::storedPrefsValue('SitePrefs');

		self::assertContains('k4w2_ef_note', $plain);
		self::assertSame($plain, $after, 'the preferences');
		self::assertStringContainsString('k4w2_ef_note', $prefs);
		self::assertStringNotContainsString('untouched', $prefs);
		self::assertStringNotContainsString('k4w2-listed', $prefs);
	}

	public function testAnEditorFieldListedAsUntouchedIsKeptWhateverAHookMadeOfItsText()
	{
		$id = $this->seed(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('center'));
		$edit = self::ADMIN_UI_EDIT.$id;
		$form = array('ef_title' => 'hooked') + $this->form($edit, 'ef_title');

		$this->save($edit, array('e-untouched' => array('ef_body')) + $form);
		self::assertSame(array('ef_body' => \Test\EditorCorpus::stored('font'), 'ef_intro' => \Test\EditorCorpus::stored('center')), $this->stored($id), 'listed');

		$this->save($edit, $form);
		self::assertSame(array('ef_body' => '[html]<p>The hook wrote this.</p>[/html]', 'ef_intro' => \Test\EditorCorpus::stored('center')), $this->stored($id), 'not listed: the hook\'s text is filtered and stored as before');
	}

	public function testEditorFieldsAreDrawnAgainInTheOrderOfTheFormsTabs()
	{
		$id = $this->seed(\Test\EditorFixtures::PERCENT, \Test\EditorCorpus::stored('font'));
		$form = $this->form(self::ADMIN_UI_EDIT.$id, 'ef_title');
		self::assertStringContainsString('q=a%20b %3Cb%3E %27', $form['ef_body'], 'the second tab draws the body after the first tab has switched the editor on');

		$this->save(self::ADMIN_UI_EDIT.$id, $form);

		self::assertSame(array('ef_body' => \Test\EditorFixtures::PERCENT, 'ef_intro' => \Test\EditorCorpus::stored('font')), $this->stored($id));
	}

	public function testAnEditorFieldIsMarkedOnlyWhereItShowsAStoredText()
	{
		$id = $this->seed(\Test\EditorCorpus::stored('font'), '');
		$edit = self::ADMIN_UI_EDIT.$id;
		$refused = array('ef_title' => '') + $this->form($edit, 'ef_title');

		self::assertSame(array('ef_body' => true, 'ef_extra' => false, 'ef_intro' => false), $this->marks($this->page($edit)), 'an edit form: the stored text is marked, the empty one is not');
		self::assertSame(array('ef_body' => false, 'ef_extra' => false, 'ef_intro' => false), $this->marks($this->page(self::ADMIN_UI_CREATE)), 'a create form');
		self::assertSame(array('ef_body' => false, 'ef_extra' => false, 'ef_intro' => false), $this->marks($this->save($edit, $refused)), 'an edit form drawn again with what was posted');
		self::assertSame(array('ef_body' => \Test\EditorCorpus::stored('font'), 'ef_intro' => ''), $this->stored($id), 'the save without a title was meant to be refused');
	}

	public function testAStoredZeroIsNeitherMarkedNorKeptAndItsUntouchedSaveStoresWhatItStoredBefore()
	{
		$id = $this->seed('0', '0');
		$edit = 'mode=defaulted&action=edit&id='.$id;
		$page = $this->page($edit);

		$this->save($edit, $this->untouchedForm($page, 'ef_title'));

		self::assertSame(array('ef_body' => false, 'ef_extra' => false, 'ef_intro' => false), $this->marks($page), 'the body shows 0, the intro the default its writeParms give');
		self::assertSame(array('ef_body' => '0', 'ef_intro' => '[html]<p>The intro, by default.</p>[/html]'), $this->stored($id));
	}

	public function testAnEditorFieldTheModelDoesNotStoreIsNotMarkedAndItsSaveIsHandedWhatWasPosted()
	{
		$id = $this->seed(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('center'));
		$edit = 'mode=unstored&action=edit&id='.$id;
		$page = $this->page($edit);
		$form = $this->untouchedForm($page, 'ef_title');
		$saved = $this->save($edit, $form);

		self::assertSame(array('ef_aside' => false, 'ef_body' => true, 'ef_extra' => false, 'ef_intro' => true), $this->marks($page), 'the aside is declared with no data type');
		self::assertSame(1, preg_match('#<!-- the aside was handed as (.*?) -->#', $saved, $handed), "the hook did not run:\n".$saved);
		self::assertSame($form['ef_aside'], base64_decode($handed[1]), 'the page is handed what was posted for it');
		self::assertSame(self::ASIDE_POSTED, $form['ef_aside'], 'the box shows what master shows');
		self::assertSame(array('ef_body' => \Test\EditorCorpus::stored('font'), 'ef_intro' => \Test\EditorCorpus::stored('center')), $this->stored($id));
	}

	/**
	 * @return array[] the mode of the fixture page whose controller declares its preferences so
	 */
	public function preferencesDeclaredAsNoArray()
	{
		return array(
			'without a value' => array('unset'),
			'as false' => array('false'),
		);
	}

	/**
	 * @dataProvider preferencesDeclaredAsNoArray
	 * @param string $mode
	 */
	public function testAPageThatDeclaresItsPreferencesAsNoArrayDrawsItsPreferenceFormAsBefore($mode)
	{
		$page = $this->page('mode='.$mode.'&action=prefs');

		self::assertStringContainsString(" id='core-admin-ui-editor-field-form' ", $page);
		self::assertStringContainsString(" name='etrigger_save' ", $page);
	}

	public function testAnEditorPreferenceSavedUntouchedKeepsItsStoredText()
	{
		$this->haveStoredCorePrefs(array('k4w2_ef_note' => \Test\EditorCorpus::stored('font'), 'k4w2_ef_notes' => array('English' => \Test\EditorCorpus::stored('font'), 'French' => \Test\EditorCorpus::stored('center'))));
		$page = $this->page('mode=main&action=prefs');

		self::assertSame(array('k4w2_ef_note' => true, 'k4w2_ef_notes[English]' => true, 'k4w2_ef_packed[English]' => false), $this->marks($page));

		$this->save('mode=main&action=prefs', $this->untouchedSubmission($page, 'k4w2_ef_note'), 'etrigger_save');

		self::assertSame(array('k4w2_ef_note' => \Test\EditorCorpus::stored('font'), 'k4w2_ef_notes' => array('English' => \Test\EditorCorpus::stored('font'), 'French' => \Test\EditorCorpus::stored('center'))), $this->prefs());
	}

	public function testAnEditedEditorPreferenceIsFilteredAsBefore()
	{
		$this->haveStoredCorePrefs(array('k4w2_ef_note' => \Test\EditorCorpus::stored('font'), 'k4w2_ef_notes' => array('English' => \Test\EditorCorpus::stored('font'), 'French' => \Test\EditorCorpus::stored('center'))));
		$form = $this->form('mode=main&action=prefs', 'k4w2_ef_note');
		$form['k4w2_ef_note'] = str_replace('red text', 'edited text', $form['k4w2_ef_note']);
		$form['k4w2_ef_notes']['English'] = str_replace('red text', "it's red", $form['k4w2_ef_notes']['English']);

		$this->save('mode=main&action=prefs', $form, 'etrigger_save');

		self::assertSame(array('k4w2_ef_note' => \Test\EditorFixtures::FONT_EDITED_FILTERED, 'k4w2_ef_notes' => array('English' => '[html]<p>A paragraph with it&#039;s red in it.</p>[/html]', 'French' => \Test\EditorCorpus::stored('center'))), $this->prefs());
	}

	public function testAnEditorPreferenceTheRequestListsAsUntouchedKeepsItsStoredTextWhateverWasPosted()
	{
		$stored = array('k4w2_ef_note' => \Test\EditorCorpus::stored('font'), 'k4w2_ef_notes' => array('English' => \Test\EditorCorpus::stored('font'), 'French' => \Test\EditorCorpus::stored('center')));
		$this->haveStoredCorePrefs($stored);
		$form = $this->form('mode=main&action=prefs', 'k4w2_ef_note');
		$edited = array('k4w2_ef_note' => 'Something else altogether', 'k4w2_ef_notes' => array('English' => 'And something else here')) + $form;

		$this->save('mode=main&action=prefs', array('e-untouched' => array('k4w2_ef_note', 'k4w2_ef_notes[English]')) + $edited, 'etrigger_save');

		self::assertSame($stored, $this->prefs());
	}

	public function testALanguageOfAnEditorPreferenceIsKeptAlthoughThePreferenceObjectAlreadyHoldsWhatWasPosted()
	{
		$stored = array('k4w2_ef_note' => \Test\EditorCorpus::stored('font'), 'k4w2_ef_notes' => array('English' => \Test\EditorCorpus::stored('font'), 'French' => \Test\EditorCorpus::stored('center')));
		$this->haveStoredCorePrefs($stored);

		$this->save('mode=main&action=prefs', array('k4w2_hold' => 1) + $this->form('mode=main&action=prefs', 'k4w2_ef_note'), 'etrigger_save');
		$prefs = $this->prefs();

		self::assertSame(\Test\EditorCorpus::stored('font'), $prefs['k4w2_ef_notes']['English']);
	}

	public function testOneLanguageOfAnEditorPreferenceIsKeptWhileAnotherPreferenceIsEdited()
	{
		$this->haveStoredCorePrefs(array('k4w2_ef_note' => \Test\EditorCorpus::stored('font'), 'k4w2_ef_notes' => array('English' => \Test\EditorCorpus::stored('font'), 'French' => \Test\EditorCorpus::stored('center'))));
		$form = $this->form('mode=main&action=prefs', 'k4w2_ef_note');
		$form['k4w2_ef_note'] = 'plain';

		$this->save('mode=main&action=prefs', $form, 'etrigger_save');

		self::assertSame(array('k4w2_ef_note' => 'plain', 'k4w2_ef_notes' => array('English' => \Test\EditorCorpus::stored('font'), 'French' => \Test\EditorCorpus::stored('center'))), $this->prefs());
	}

	public function testAnEditorPreferenceIsNotMarkedWhereItsStoredValueIsNotTheTextItShows()
	{
		$this->haveStoredCorePrefs(array('k4w2_ef_note' => '', 'k4w2_ef_notes' => \Test\EditorCorpus::stored('font')));

		self::assertSame(array('k4w2_ef_note' => false, 'k4w2_ef_notes[English]' => false, 'k4w2_ef_packed[English]' => false), $this->marks($this->page('mode=main&action=prefs')));
	}

	public function testALanguageOfAPreferenceThatIsNotMarkedIsWrittenAsBefore()
	{
		$this->haveStoredCorePrefs(array('k4w2_ef_packed' => array('English' => \Test\EditorCorpus::stored('font'))));
		$page = $this->page('mode=main&action=prefs');
		$marks = $this->marks($page);

		$this->save('mode=main&action=prefs', $this->untouchedSubmission($page, 'k4w2_ef_note'), 'etrigger_save');

		$prefs = self::storedPrefsArray('SitePrefs');

		self::assertFalse($marks['k4w2_ef_packed[English]']);
		self::assertSame(array('English' => null), $prefs['k4w2_ef_packed']);
	}

	/**
	 * @param string $body
	 * @param string $intro
	 * @param string $extra the text of the field whose own method draws its editor area
	 * @return int the id of a record that holds them
	 */
	private function seed($body, $intro, $extra = '')
	{
		return (int) e107::getDb()->createQueryBuilder()->insert(self::TABLE)->insertGetId(array('ef_title' => 'seeded', 'ef_body' => $body, 'ef_intro' => $intro, 'ef_extra' => $extra));
	}

	/**
	 * @param int $id
	 * @return array the record's two texts
	 */
	private function stored($id)
	{
		return e107::getDb()->createQueryBuilder()->select(array('ef_body', 'ef_intro'))->from(self::TABLE)->where('ef_id', $id)->fetchRow();
	}

	/**
	 * @param int $id
	 * @return string the text of the field whose own method draws its editor area
	 */
	private function storedExtra($id)
	{
		return $this->column($id, 'ef_extra');
	}

	/**
	 * @param int    $id
	 * @param string $column
	 * @return string what the record holds there
	 */
	private function column($id, $column)
	{
		$row = e107::getDb()->createQueryBuilder()->select(array($column))->from(self::TABLE)->where('ef_id', $id)->fetchRow();

		return $row[$column];
	}

	/**
	 * @param string $hook
	 * @param string $page the page a save answered with
	 * @return string[] the keys the fixture page's hook of that name says it was handed
	 */
	private function handed($hook, $page)
	{
		self::assertSame(1, preg_match('#<!-- '.$hook.' was handed (.*?) -->#', $page, $keys), "the hook did not run:\n".$page);

		return explode(' ', $keys[1]);
	}

	/**
	 * @param string $hook
	 * @param string $page the page a save answered with
	 * @return string[] the keys the fixture page's hook of that name says the post held once the save was done
	 */
	private function found($hook, $page)
	{
		self::assertSame(1, preg_match('#<!-- '.$hook.' found the post holding (.*?) -->#', $page, $keys), "the hook did not run:\n".$page);

		return explode(' ', $keys[1]);
	}

	/**
	 * @return array the note and the notes of the fixture page, as stored
	 */
	private function prefs()
	{
		$prefs = self::storedPrefsArray('SitePrefs');

		return array('k4w2_ef_note' => $prefs['k4w2_ef_note'], 'k4w2_ef_notes' => $prefs['k4w2_ef_notes']);
	}

	/**
	 * @param string     $query the query string of the fixture page
	 * @param array|null $post  what to post to it, or null to fetch it
	 * @return string the page
	 */
	private function page($query, $post = null)
	{
		putenv('QUERY_STRING='.$query);

		return $this->editorPage(self::PAGE, $post);
	}

	/**
	 * @param string $query
	 * @param string $field a control of the form
	 * @return array what the form on that page posts when nobody touches it
	 */
	private function form($query, $field)
	{
		return $this->untouchedForm($this->page($query), $field);
	}

	/**
	 * @param string $query
	 * @param array  $post
	 * @param string $trigger the name of the button that saves the form
	 * @return string the page that answers
	 */
	private function save($query, array $post, $trigger = 'etrigger_submit')
	{
		return $this->page($query, self::adminUiSave($post, $trigger));
	}

	/**
	 * @param string $page
	 * @return bool[] by the name of each editor area of the fixture page, whether it says an untouched text is kept
	 */
	private function marks($page)
	{
		return $this->areaMarks($page, "(?:ef|k4w2_ef)_[^']*");
	}
}
