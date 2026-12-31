<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The download settings' agreement and denied message, and a download's description, saved through the download admin without touching them keep their stored texts, and their text areas say so; in a booted child as the CLI main admin, with the editor preference on and the plugin installed for its tables.
 */
class download_adminEditorAreaTest extends \Test\Unit
{
	use \Test\EditorAreas;
	use \Test\InstalledPlugins;

	const SCRIPT = 'e107_plugins/download/admin_download.php';

	const SETTINGS = 'mode=main&action=settings';

	/** @var callable puts the stored core preferences back */
	private $restorePrefs;

	/** @var string a name no other test or earlier run uses */
	private $name;

	/** @var int the category the test's downloads are in */
	private $category;

	protected function _before()
	{
		$this->installPluginFor('download', 'download');
		$this->restorePrefs = $this->keepStoredCorePrefs();
		$this->name = 'download-editor-area-test-'.substr(md5(uniqid('', true)), 0, 12);
		$this->category = (int) e107::getDb()->createQueryBuilder()->insert('download_category')->insertGetId(array('download_category_name' => $this->name, 'download_category_description' => ''));
	}

	protected function _after()
	{
		e107::getDb()->createQueryBuilder()->delete('download')->whereLike('download_name', $this->name.'%')->execute();
		e107::getDb()->createQueryBuilder()->delete('download_category')->where('download_category_name', $this->name)->execute();
		call_user_func($this->restorePrefs);
		$this->uninstallInstalledPlugins();
	}

	public function testTheAgreementAndTheDeniedMessageSavedUntouchedKeepTheirStoredTexts()
	{
		$this->haveSettingsTexts(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('font'));

		$this->saveSettings($this->settingsForm());

		self::assertSame(array('agree_text' => \Test\EditorCorpus::stored('font'), 'download_denied' => \Test\EditorCorpus::stored('font')), $this->storedSettingsTexts());
	}

	public function testAnEditedAgreementAndAnEditedDeniedMessageAreStoredAsBefore()
	{
		$this->haveSettingsTexts(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('font'));
		$form = $this->settingsForm();

		$this->saveSettings(array(
			'agree_text'      => str_replace('red text', 'edited text', $form['agree_text']),
			'download_denied' => str_replace('red text', 'edited text', $form['download_denied']),
		) + $form);

		self::assertSame(array('agree_text' => \Test\EditorFixtures::FONT_EDITED_FILTERED, 'download_denied' => \Test\EditorFixtures::FONT_EDITED_FILTERED), $this->storedSettingsTexts());
	}

	/**
	 * @return array the text that is edited, then what each text is stored as
	 */
	public function oneEditedText()
	{
		return array(
			'the agreement edited'      => array('agree_text', array('agree_text' => \Test\EditorFixtures::FONT_EDITED_FILTERED, 'download_denied' => \Test\EditorCorpus::stored('font'))),
			'the denied message edited' => array('download_denied', array('agree_text' => \Test\EditorCorpus::stored('font'), 'download_denied' => \Test\EditorFixtures::FONT_EDITED_FILTERED)),
		);
	}

	/**
	 * @dataProvider oneEditedText
	 * @param string $edited
	 * @param array $expected
	 */
	public function testOnlyTheTextLeftUntouchedIsKeptWhereTheOtherIsEdited($edited, array $expected)
	{
		$this->haveSettingsTexts(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('font'));
		$form = $this->settingsForm();

		$this->saveSettings(array($edited => str_replace('red text', 'edited text', $form[$edited])) + $form);

		self::assertSame($expected, $this->storedSettingsTexts());
	}

	public function testSettingsTextsTheRequestListsAsUntouchedKeepTheirStoredTextsAndTheListIsStoredNowhere()
	{
		$this->haveSettingsTexts(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('font'));

		$this->saveSettings(array(
			'e-untouched'     => array('agree_text', 'download_denied', 'k4w2-listed'),
			'agree_text'      => 'Something else altogether',
			'download_denied' => 'Something else altogether',
		) + $this->settingsForm());

		self::assertSame(array('agree_text' => \Test\EditorCorpus::stored('font'), 'download_denied' => \Test\EditorCorpus::stored('font')), $this->storedSettingsTexts());
		self::assertStringNotContainsString('untouched', self::storedPrefsValue('SitePrefs'));
		self::assertStringNotContainsString('k4w2-listed', self::storedPrefsValue('SitePrefs'));
	}

	public function testAListOfUntouchedAreasKeepsNothingWhereNoSettingsTextIsStored()
	{
		$this->haveSettingsTexts('', '');

		$this->saveSettings(array(
			'e-untouched'     => array('agree_text', 'download_denied'),
			'agree_text'      => \Test\EditorCorpus::stored('font'),
			'download_denied' => \Test\EditorCorpus::stored('font'),
		) + $this->settingsForm());

		self::assertSame(array('agree_text' => \Test\EditorFixtures::FONT_FILTERED, 'download_denied' => \Test\EditorFixtures::FONT_FILTERED), $this->storedSettingsTexts());
	}

	public function testASettingsTextAreaIsMarkedOnlyWhereItShowsAStoredText()
	{
		$this->haveSettingsTexts('', \Test\EditorCorpus::stored('font'));
		$page = $this->page(self::SETTINGS);

		self::assertFalse($this->marked($page, 'agree_text'), 'no agreement is stored');
		self::assertTrue($this->marked($page, 'download_denied'), 'a denied message is stored');
	}

	public function testStoredZerosAreNeitherMarkedNorKeptAndTheirUntouchedSettingsSaveStoresWhatItStoredBefore()
	{
		$this->haveSettingsTexts('0', '0');
		$page = $this->page(self::SETTINGS);

		$this->saveSettings($this->untouchedForm($page, 'agree_text'));

		self::assertSame(array(false, false), array($this->marked($page, 'agree_text'), $this->marked($page, 'download_denied')));
		self::assertSame(array('agree_text' => '0', 'download_denied' => '0'), $this->storedSettingsTexts());
	}

	public function testThePageThatAnswersASettingsSaveShowsTheTextsNowStored()
	{
		$this->haveSettingsTexts('', '');

		$answer = $this->saveSettings(array('agree_text' => \Test\EditorCorpus::stored('font'), 'download_denied' => \Test\EditorCorpus::stored('font')) + $this->settingsForm());
		$page = $this->page(self::SETTINGS);

		self::assertSame($this->textArea($page, 'agree_text'), $this->textArea($answer, 'agree_text'));
		self::assertSame($this->textArea($page, 'download_denied'), $this->textArea($answer, 'download_denied'));
		self::assertTrue($this->marked($answer, 'agree_text') && $this->marked($answer, 'download_denied'), 'both texts are stored now');
	}

	public function testASettingsPageDrawnAgainAfterAFailedWriteShowsWhatWasPostedUnmarkedAndItsNextSaveStoresIt()
	{
		$stored = array('agree_text' => \Test\EditorCorpus::stored('font'), 'download_denied' => \Test\EditorCorpus::stored('font'));
		$this->haveSettingsTexts($stored['agree_text'], $stored['download_denied']);
		$edited = array(
			'agree_text'      => '[html]<p>It\'s <font color="#ff0000">agreed</font>: &lt;b&gt; &amp;amp; AT&amp;T.</p>[/html]',
			'download_denied' => '[html]<p>It\'s <font color="#ff0000">denied</font>: &lt;b&gt; &amp;amp; AT&amp;T.</p>[/html]',
		);

		$answer = $this->saveSettings($edited + $this->settingsForm(), self::lockedCoreTableSeed());
		self::assertSame($stored, $this->storedSettingsTexts(), "the write was meant to fail:\n".$answer);

		$redrawn = $this->untouchedForm($answer, 'agree_text');
		$marked = array('agree_text' => $this->marked($answer, 'agree_text'), 'download_denied' => $this->marked($answer, 'download_denied'));
		$this->saveSettings(array('e-untouched' => array_keys(array_filter($marked))) + $redrawn);

		self::assertSame(array(
			'shown'  => $edited,
			'marked' => array('agree_text' => false, 'download_denied' => false),
			'stored' => array('agree_text' => '[html]<p>It&#039;s agreed: &lt;b&gt; &amp;amp; AT&amp;T.</p>[/html]', 'download_denied' => '[html]<p>It&#039;s denied: &lt;b&gt; &amp;amp; AT&amp;T.</p>[/html]'),
		), array(
			'shown'  => array_intersect_key($redrawn, $edited),
			'marked' => $marked,
			'stored' => $this->storedSettingsTexts(),
		));
	}

	public function testATextWithScriptIsShownAsSourceAfterAFailedWriteAndItsNextSaveStoresTheScript()
	{
		$this->haveStoredCorePrefs(array('agree_text' => 'Old.', 'download_denied' => 'Old.', 'post_html' => e_UC_PUBLIC, 'post_script' => e_UC_PUBLIC));
		$edited = array(
			'agree_text'      => '[html]<p onclick="go()">I agree.</p><script>count("agree")</script>[/html]',
			'download_denied' => '[html]<p onclick="go()">Denied.</p><script>count("denied")</script>[/html]',
		);

		$answer = $this->saveSettings($edited + $this->settingsForm(), self::lockedCoreTableSeed());
		self::assertSame(array('agree_text' => 'Old.', 'download_denied' => 'Old.'), $this->storedSettingsTexts(), "the write was meant to fail:\n".$answer);

		$redrawn = $this->untouchedForm($answer, 'agree_text');
		$this->saveSettings($redrawn);
		$afterTheRedraw = $this->storedSettingsTexts();
		$this->saveSettings($edited + $redrawn);

		self::assertSame($edited, array_intersect_key($redrawn, $edited));
		self::assertStringContainsString('<script>', $afterTheRedraw['agree_text']);
		self::assertSame($this->storedSettingsTexts(), $afterTheRedraw);
	}

	public function testADescriptionSavedUntouchedKeepsItsStoredText()
	{
		$id = $this->haveDownload(\Test\EditorCorpus::stored('font'));

		$this->saveDownload($id, $this->downloadForm($id));

		self::assertSame(\Test\EditorCorpus::stored('font'), $this->storedDescription($id));
	}

	public function testAnEditedDescriptionIsFilteredAsBefore()
	{
		$id = $this->haveDownload(\Test\EditorCorpus::stored('font'));
		$form = $this->downloadForm($id);

		$this->saveDownload($id, array('download_description' => str_replace('red text', 'edited text', $form['download_description'])) + $form);

		self::assertSame(\Test\EditorFixtures::FONT_EDITED_FILTERED, $this->storedDescription($id));
	}

	public function testADescriptionTheRequestListsAsUntouchedKeepsItsStoredTextAndTheListIsStoredNowhere()
	{
		$id = $this->haveDownload(\Test\EditorCorpus::stored('font'));

		$this->saveDownload($id, array('e-untouched' => array('download_description', 'k4w2-listed'), 'download_description' => 'Something else altogether') + $this->downloadForm($id));

		$row = e107::getDb()->createQueryBuilder()->select('*')->from('download')->where('download_id', $id)->fetchRow();
		self::assertSame(\Test\EditorCorpus::stored('font'), $row['download_description']);
		self::assertStringNotContainsString('untouched', implode(' ', $row));
		self::assertStringNotContainsString('k4w2-listed', implode(' ', $row));
	}

	public function testAListOfUntouchedAreasKeepsNothingForADownloadWithoutAStoredDescription()
	{
		$id = $this->haveDownload('');

		$this->saveDownload($id, array('e-untouched' => array('download_description'), 'download_description' => \Test\EditorCorpus::stored('font')) + $this->downloadForm($id));

		self::assertSame(\Test\EditorFixtures::FONT_FILTERED, $this->storedDescription($id));
	}

	public function testAListOfUntouchedAreasKeepsNothingWhereTheFormForANewDownloadIsPostedOverAStoredOne()
	{
		$id = $this->haveDownload(\Test\EditorCorpus::stored('font'));

		$this->page(self::ADMIN_UI_CREATE.'&id='.$id, array('submit_download' => 'update', 'e-untouched' => array('download_description'), 'download_description' => 'Something else altogether') + $this->downloadForm($id));

		self::assertSame('Something else altogether', $this->storedDescription($id));
	}

	public function testADescriptionAreaIsMarkedOnlyWhereItShowsTheStoredDescriptionOfADownload()
	{
		$with = $this->haveDownload(\Test\EditorCorpus::stored('font'));
		$this->name .= '-second';
		$without = $this->haveDownload('');

		self::assertTrue($this->marked($this->page(self::ADMIN_UI_EDIT.$with), 'download_description'), 'a description is stored');
		self::assertFalse($this->marked($this->page(self::ADMIN_UI_EDIT.$without), 'download_description'), 'no description is stored');
		self::assertFalse($this->marked($this->page(self::ADMIN_UI_CREATE), 'download_description'), 'a new download has no stored description');
	}

	public function testAStoredZeroIsNeitherMarkedNorKeptAndItsUntouchedSaveStoresWhatItStoredBefore()
	{
		$id = $this->haveDownload('0');
		$page = $this->page(self::ADMIN_UI_EDIT.$id);

		$this->saveDownload($id, $this->untouchedForm($page, 'download_description'));

		self::assertFalse($this->marked($page, 'download_description'));
		self::assertSame('0', $this->storedDescription($id));
	}

	public function testThePageThatAnswersASavedDownloadShowsTheDescriptionNowStored()
	{
		$id = $this->haveDownload('');

		$answer = $this->saveDownload($id, array('download_description' => \Test\EditorCorpus::stored('font')) + $this->downloadForm($id));

		self::assertSame($this->textArea($this->page(self::ADMIN_UI_EDIT.$id), 'download_description'), $this->textArea($answer, 'download_description'));
		self::assertTrue($this->marked($answer, 'download_description'), 'a description is stored now');
	}

	/**
	 * @param string $agreement
	 * @param string $denied
	 */
	private function haveSettingsTexts($agreement, $denied)
	{
		$this->haveStoredCorePrefs(array('agree_text' => $agreement, 'download_denied' => $denied));
	}

	/**
	 * @return string[] the agreement and the denied message as stored, by preference name
	 */
	private function storedSettingsTexts()
	{
		return array_intersect_key(self::storedPrefsArray('SitePrefs'), array('agree_text' => 1, 'download_denied' => 1));
	}

	/**
	 * @return array what the settings form posts when nobody touches it
	 */
	private function settingsForm()
	{
		return $this->untouchedForm($this->page(self::SETTINGS), 'agree_text');
	}

	/**
	 * @param array $post
	 * @param string $seed PHP to run first
	 * @return string the page that answers
	 */
	private function saveSettings(array $post, $seed = '')
	{
		return $this->page(self::SETTINGS, array('updatedownlaodoptions' => 'update') + $post, $seed);
	}

	/**
	 * @param string $description
	 * @return int the id of a stored download with that description
	 */
	private function haveDownload($description)
	{
		return (int) e107::getDb()->createQueryBuilder()->insert('download')->insertGetId(array(
			'download_name'        => $this->name,
			'download_url'         => 'https://example.test/'.$this->name.'.zip',
			'download_sef'         => $this->name,
			'download_description' => $description,
			'download_keywords'    => '',
			'download_filesize'    => '1024',
			'download_category'    => $this->category,
			'download_active'      => 1,
			'download_datestamp'   => 1700000000,
			'download_thumb'       => '',
			'download_image'       => '',
			'download_mirror'      => '',
		));
	}

	/**
	 * @param int $id
	 * @return string the download's description as stored
	 */
	private function storedDescription($id)
	{
		$row = e107::getDb()->createQueryBuilder()->select('download_description')->from('download')->where('download_id', $id)->fetchRow();

		return $row['download_description'];
	}

	/**
	 * @param int $id
	 * @return array what the download's edit form posts when nobody touches it
	 */
	private function downloadForm($id)
	{
		return $this->untouchedForm($this->page(self::ADMIN_UI_EDIT.$id), 'download_description');
	}

	/**
	 * @param int $id
	 * @param array $post
	 * @return string the page that answers
	 */
	private function saveDownload($id, array $post)
	{
		return $this->page(self::ADMIN_UI_EDIT.$id, array('submit_download' => 'update') + $post);
	}

	/**
	 * @param string $query
	 * @param array|null $post what to post to the download admin, or null to fetch the page
	 * @param string $seed PHP to run first
	 * @return string the page
	 */
	private function page($query, $post = null, $seed = '')
	{
		return $this->openAdminPage(self::SCRIPT, $query, '0', $seed.self::editorSeed().self::postSeed($post));
	}
}
