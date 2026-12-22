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

	/** An edited text as the editor posts it, with a tag and an ampersand its author typed and an element the filter drops. */
	const EDITED = '[html]<p>It\'s <font color="#ff0000">edited</font>: &lt;b&gt; &amp;amp; AT&amp;T.</p>[/html]';

	/** What a save stores of {@see adminUiEditorFieldTest::EDITED}. */
	const EDITED_FILTERED = '[html]<p>It&#039;s edited: &lt;b&gt; &amp;amp; AT&amp;T.</p>[/html]';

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

	/**
	 * @return array[] the mode of the fixture page, the value posted for the preference with a rule, and PHP that runs before the save
	 */
	public function preferenceSavesThatDoNotGoThrough()
	{
		return array(
			'refused by the rule of another preference' => array('ruled', '', ''),
			'refused by the database'                   => array('main', 'given', self::lockedCoreTableSeed()),
		);
	}

	/**
	 * What the next save stores is the control here: with no list in the post it stores the edit whether or not the box was marked.
	 *
	 * @dataProvider preferenceSavesThatDoNotGoThrough
	 * @param string $mode
	 * @param string $ruled
	 * @param string $seed
	 */
	public function testAPreferenceFormDrawnAgainAfterASaveThatDidNotGoThroughShowsWhatWasPostedUnmarkedAndItsNextSaveStoresIt($mode, $ruled, $seed)
	{
		$stored = $this->haveEditorPreferences();
		$query = 'mode='.$mode.'&action=prefs';
		$edited = array('k4w2_ef_note' => self::EDITED, 'k4w2_ef_notes' => array('English' => self::EDITED));

		$answer = $this->save($query, array('k4w2_ruled' => $ruled) + $edited + $this->form($query, 'k4w2_ef_note'), 'etrigger_save', $seed);
		self::assertSame($stored, $this->prefs(), "the save was meant not to go through:\n".$answer);

		$redrawn = $this->untouchedForm($answer, 'k4w2_ef_note');
		$this->save($query, array('k4w2_ruled' => 'given') + $redrawn, 'etrigger_save');

		self::assertSame(array(
			'shown'  => $edited,
			'marked' => array('k4w2_ef_note' => false, 'k4w2_ef_notes[English]' => false, 'k4w2_ef_packed[English]' => false),
			'stored' => array('k4w2_ef_note' => self::EDITED_FILTERED, 'k4w2_ef_notes' => array('English' => self::EDITED_FILTERED, 'French' => $stored['k4w2_ef_notes']['French'])),
		), array(
			'shown'  => array_intersect_key($redrawn, $edited),
			'marked' => $this->marks($answer),
			'stored' => $this->prefs(),
		));
	}

	/**
	 * Posts the form back as the editor does, with every marked box listed.
	 *
	 * @dataProvider preferenceSavesThatDoNotGoThrough
	 * @param string $mode
	 * @param string $ruled
	 * @param string $seed
	 */
	public function testAnEditTheEditorWouldListAsUntouchedOnAFormDrawnAgainIsStored($mode, $ruled, $seed)
	{
		$stored = $this->haveEditorPreferences();
		$query = 'mode='.$mode.'&action=prefs';
		$edited = array('k4w2_ef_note' => self::EDITED, 'k4w2_ef_notes' => array('English' => self::EDITED));

		$answer = $this->save($query, array('k4w2_ruled' => $ruled) + $edited + $this->form($query, 'k4w2_ef_note'), 'etrigger_save', $seed);
		self::assertSame($stored, $this->prefs(), "the save was meant not to go through:\n".$answer);

		$listed = array('e-untouched' => array_keys(array_filter($this->marks($answer))));
		$this->save($query, $listed + array('k4w2_ruled' => 'given') + $this->untouchedForm($answer, 'k4w2_ef_note'), 'etrigger_save');
		$prefs = $this->prefs();

		self::assertSame(array(self::EDITED_FILTERED, self::EDITED_FILTERED), array($prefs['k4w2_ef_note'], $prefs['k4w2_ef_notes']['English']));
	}

	/**
	 * @dataProvider preferenceSavesThatDoNotGoThrough
	 * @param string $mode
	 * @param string $ruled
	 * @param string $seed
	 */
	public function testAPreferenceFormDrawnAgainInAnotherLanguageThanItWasPostedInShowsAndKeepsTheStoredText($mode, $ruled, $seed)
	{
		$stored = $this->haveEditorPreferences();
		$query = 'mode='.$mode.'&action=prefs';
		$form = $this->form($query, 'k4w2_ef_note');

		$answer = $this->save($query, array('k4w2_ruled' => $ruled, 'k4w2_ef_notes' => array('French' => self::EDITED)) + $form, 'etrigger_save', $seed);
		$redrawn = $this->untouchedForm($answer, 'k4w2_ef_note');
		$marks = $this->marks($answer);
		$this->save($query, array('k4w2_ruled' => 'given') + $redrawn, 'etrigger_save');
		$prefs = $this->prefs();

		self::assertSame(array($form['k4w2_ef_notes'], true, $stored['k4w2_ef_notes']), array($redrawn['k4w2_ef_notes'], $marks['k4w2_ef_notes[English]'], $prefs['k4w2_ef_notes']));
	}

	/**
	 * @return array[] a stored text
	 */
	public function storedTexts()
	{
		return array(
			'with an element the filter drops' => array(\Test\EditorCorpus::stored('center')),
			'stored as HTML' => array('[html]<p>L&#039;autre &amp; lui</p>[/html]'),
			'plain'          => array('L&#039;autre &amp; lui'),
		);
	}

	/**
	 * @dataProvider storedTexts
	 * @param string $french
	 */
	public function testALaterSaveOfTheSameRequestStoresEveryLanguageOfAPreferenceWhoseWriteFailed($french)
	{
		$this->haveStoredCorePrefs(array('k4w2_ef_note' => '', 'k4w2_ef_notes' => array('English' => \Test\EditorCorpus::stored('font'), 'French' => $french)));
		$query = 'mode=main&action=prefs';
		$later = "register_shutdown_function(function () { echo '<!-- stored before the later save: '.base64_encode(e107::getDb()->createQueryBuilder()->select('e107_value')->from('core')->where('e107_name', 'SitePrefs')->fetchOne()).' -->'; \\Test\\CoreTableLock::release(); e107::getConfig()->save(); }); ";

		$answer = $this->save($query, array('k4w2_ef_notes' => array('English' => self::EDITED)) + $this->form($query, 'k4w2_ef_note'), 'etrigger_save', self::lockedCoreTableSeed().$later);
		self::assertSame(1, preg_match('#<!-- stored before the later save: (.*?) -->#', $answer, $before), "the later save did not run:\n".$answer);
		$before = e107::unserialize(base64_decode($before[1]));
		self::assertSame(array('English' => \Test\EditorCorpus::stored('font'), 'French' => $french), $before['k4w2_ef_notes'], 'the first write was meant to fail');
		$prefs = $this->prefs();

		self::assertSame(array('English' => self::EDITED_FILTERED, 'French' => $french), $prefs['k4w2_ef_notes']);
	}

	/**
	 * @return array[] when the page saves a preference of its own, as the mode later of the fixture page takes it
	 */
	public function laterSaves()
	{
		return array(
			'in the hook after the save' => array('hook'),
			'before the form is drawn'   => array('page'),
		);
	}

	/**
	 * @dataProvider laterSaves
	 * @param string $when
	 */
	public function testAPreferenceFormDrawnAfterALaterSaveWentThroughShowsAndMarksTheTextsNowStored($when)
	{
		$stored = $this->haveEditorPreferences();
		$query = 'mode=later&action=prefs';
		$edited = array('k4w2_ef_note' => self::EDITED, 'k4w2_ef_notes' => array('English' => self::EDITED));

		$answer = $this->save($query, array('k4w2_later' => $when) + $edited + $this->form($query, 'k4w2_ef_note'), 'etrigger_save', self::lockedCoreTableSeed());
		self::assertStringContainsString('Settings not saved.', $answer, 'the first write was meant to fail');
		$prefs = self::storedPrefsArray('SitePrefs');
		$page = $this->page($query);

		self::assertSame(array(
			'own'    => "the page's own",
			'stored' => array('k4w2_ef_note' => self::EDITED_FILTERED, 'k4w2_ef_notes' => array('English' => self::EDITED_FILTERED, 'French' => $stored['k4w2_ef_notes']['French'])),
			'marked' => array('k4w2_ef_note' => true, 'k4w2_ef_notes[English]' => true, 'k4w2_ef_packed[English]' => false),
			'shown'  => array($this->textArea($page, 'k4w2_ef_note'), $this->textArea($page, 'k4w2_ef_notes[English]')),
		), array(
			'own'    => $prefs['k4w2_own'],
			'stored' => $this->prefs(),
			'marked' => $this->marks($answer),
			'shown'  => array($this->textArea($answer, 'k4w2_ef_note'), $this->textArea($answer, 'k4w2_ef_notes[English]')),
		));
	}

	/**
	 * @return array[] the value posted for the preference with a rule, and PHP that runs before the save
	 */
	public function savesOfAFormThePageDrawsThatDoNotGoThrough()
	{
		return array(
			'refused by the rule of another preference' => array('', ''),
			'refused by the database'                   => array('given', self::lockedCoreTableSeed()),
		);
	}

	/**
	 * @dataProvider savesOfAFormThePageDrawsThatDoNotGoThrough
	 * @param string $ruled
	 * @param string $seed
	 */
	public function testAPreferenceFormAPagesOwnFormClassDrawsAgainAfterASaveThatDidNotGoThroughIsUnmarkedAndItsNextSaveStoresTheEdit($ruled, $seed)
	{
		$stored = $this->haveEditorPreferences();
		$query = 'mode=drawn&action=prefs';
		$page = $this->page($query);
		$marked = $this->marks($page);
		self::assertTrue($marked['k4w2_ef_note'] && $marked['k4w2_ef_notes[English]'], "the form was meant to mark its stored texts:\n".$page);

		$edited = array('k4w2_ruled' => $ruled, 'k4w2_ef_note' => self::EDITED, 'k4w2_ef_notes' => array('English' => self::EDITED));
		$answer = $this->save($query, $edited + $this->untouchedForm($page, 'k4w2_ef_note'), 'etrigger_save', $seed);
		self::assertSame($stored, $this->prefs(), "the save was meant not to go through:\n".$answer);

		$marks = $this->marks($answer);
		$listed = array('e-untouched' => array_keys(array_filter($marks)));
		$this->save($query, $listed + array('k4w2_ruled' => 'given') + $this->untouchedForm($answer, 'k4w2_ef_note'), 'etrigger_save');

		self::assertSame(array(
			'marked' => array('k4w2_ef_note' => false, 'k4w2_ef_notes[English]' => false, 'k4w2_ef_packed[English]' => false),
			'stored' => array('k4w2_ef_note' => self::EDITED_FILTERED, 'k4w2_ef_notes' => array('English' => self::EDITED_FILTERED, 'French' => $stored['k4w2_ef_notes']['French'])),
		), array(
			'marked' => $marks,
			'stored' => $this->prefs(),
		));
	}

	public function testATextPostedForOneLanguageIsShownAsPostedOnARecordFormDrawnAgainAndItsNextSaveStoresIt()
	{
		$id = $this->seed('A body', 'An intro', '{"English":"Before"}');
		$query = 'mode=languages&action=edit&id='.$id;
		$typed = array('English' => 'It\'s &lt;b&gt; &amp;amp; AT&T');

		$answer = $this->save($query, array('ef_title' => '', 'ef_extra' => $typed) + $this->form($query, 'ef_title'));
		$redrawn = $this->untouchedForm($answer, 'ef_title');
		self::assertSame('{"English":"Before"}', $this->storedExtra($id), "the save was meant to be refused:\n".$answer);

		$this->save($query, array('ef_title' => 'retitled') + $redrawn);

		self::assertSame(array('shown' => $typed, 'stored' => $typed), array('shown' => $redrawn['ef_extra'], 'stored' => json_decode($this->storedExtra($id), true)));
	}

	public function testAPreferenceFormDrawnAgainAfterItsSaveMarksTheTextsNowStored()
	{
		$this->haveEditorPreferences();
		$query = 'mode=main&action=prefs';

		$answer = $this->save($query, array('k4w2_ef_note' => self::EDITED, 'k4w2_ef_notes' => array('English' => self::EDITED)) + $this->form($query, 'k4w2_ef_note'), 'etrigger_save');
		$page = $this->page($query);

		self::assertSame(array('k4w2_ef_note' => true, 'k4w2_ef_notes[English]' => true, 'k4w2_ef_packed[English]' => false), $this->marks($answer));
		self::assertSame(
			array($this->textArea($page, 'k4w2_ef_note'), $this->textArea($page, 'k4w2_ef_notes[English]')),
			array($this->textArea($answer, 'k4w2_ef_note'), $this->textArea($answer, 'k4w2_ef_notes[English]'))
		);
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
	 * @return array the note and the notes of the fixture page, stored as {@see adminUiEditorFieldTest::prefs()} reads them
	 */
	private function haveEditorPreferences()
	{
		$prefs = array('k4w2_ef_note' => \Test\EditorCorpus::stored('font'), 'k4w2_ef_notes' => array('English' => \Test\EditorCorpus::stored('font'), 'French' => \Test\EditorCorpus::stored('center')));
		$this->haveStoredCorePrefs($prefs);

		return $prefs;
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
	 * @param string     $seed  PHP to run first
	 * @return string the page
	 */
	private function page($query, $post = null, $seed = '')
	{
		putenv('QUERY_STRING='.$query);

		return $this->editorPage(self::PAGE, $post, $seed);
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
	 * @param string $seed    PHP to run first
	 * @return string the page that answers
	 */
	private function save($query, array $post, $trigger = 'etrigger_submit', $seed = '')
	{
		return $this->page($query, self::adminUiSave($post, $trigger), $seed);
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
