<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The maintenance text saved through e107_admin/ugflag.php without touching it keeps the stored text, and its text area says so; in a booted child as the CLI main admin, with the editor preference on.
 */
class maintenanceTextEditorAreaTest extends \Test\Unit
{
	use \Test\EditorAreas;

	/** @var callable puts the stored core preferences back */
	private $restorePrefs;

	protected function _before()
	{
		$this->restorePrefs = $this->keepStoredCorePrefs();
	}

	protected function _after()
	{
		call_user_func($this->restorePrefs);
	}

	public function testTheMaintenanceTextSavedUntouchedKeepsItsStoredText()
	{
		$this->haveText(\Test\EditorCorpus::stored('font'));

		$this->save($this->form());

		self::assertSame(\Test\EditorCorpus::stored('font'), $this->stored());
	}

	public function testAnEditedMaintenanceTextIsFilteredAsBefore()
	{
		$this->haveText(\Test\EditorCorpus::stored('font'));
		$form = $this->form();

		$this->save(array('maintainance_text' => str_replace('red text', 'edited text', $form['maintainance_text'])) + $form);

		self::assertSame(\Test\EditorFixtures::FONT_EDITED_FILTERED, $this->stored());
	}

	public function testTheMaintenanceTextTheRequestListsAsUntouchedKeepsItsStoredTextAndTheListIsStoredNowhere()
	{
		$this->haveText(\Test\EditorCorpus::stored('font'));

		$this->save(array('e-untouched' => array('maintainance_text', 'k4w2-listed'), 'maintainance_text' => 'Something else altogether') + $this->form());

		self::assertSame(\Test\EditorCorpus::stored('font'), $this->stored());
		self::assertStringNotContainsString('untouched', self::storedPrefsValue('SitePrefs'));
		self::assertStringNotContainsString('k4w2-listed', self::storedPrefsValue('SitePrefs'));
	}

	public function testAListOfUntouchedAreasKeepsNothingWhereNoMaintenanceTextIsStored()
	{
		$this->haveText('');

		$this->save(array('e-untouched' => array('maintainance_text'), 'maintainance_text' => \Test\EditorCorpus::stored('font')) + $this->form());

		self::assertSame(\Test\EditorFixtures::FONT_FILTERED, $this->stored());
	}

	public function testAStoredZeroIsNeitherMarkedNorKeptAndItsUntouchedSaveStoresWhatItStoredBefore()
	{
		$this->haveText('0');
		$page = $this->page();

		$this->save($this->untouchedForm($page, 'maintainance_text'));

		self::assertFalse($this->marked($page, 'maintainance_text'));
		self::assertSame('', $this->stored());
	}

	public function testTheMaintenanceTextAreaIsMarkedOnlyWhereItShowsAStoredText()
	{
		$this->haveText('');
		$empty = $this->page();
		$saved = $this->save(array('maintainance_text' => 'Back soon.') + $this->untouchedSubmission($empty, 'maintainance_text'));

		self::assertFalse($this->marked($empty, 'maintainance_text'), 'no text is stored');
		self::assertSame('Back soon.', $this->stored());
		self::assertTrue($this->marked($saved, 'maintainance_text'), 'the page that answers a save shows the text now stored');
		self::assertTrue($this->marked($this->page(), 'maintainance_text'), 'a text is stored');
	}

	/**
	 * @param string $text the maintenance text to store
	 */
	private function haveText($text)
	{
		$this->haveStoredCorePrefs(array('maintainance_text' => $text));
	}

	/**
	 * @return string the maintenance text as stored
	 */
	private function stored()
	{
		$prefs = self::storedPrefsArray('SitePrefs');

		return $prefs['maintainance_text'];
	}

	/**
	 * @param array|null $post what to post to the maintenance page, or null to fetch it
	 * @return string the page
	 */
	private function page($post = null)
	{
		return $this->editorPage('e107_admin/ugflag.php', '', $post);
	}

	/**
	 * @return array what the maintenance form posts when nobody touches it
	 */
	private function form()
	{
		return $this->untouchedForm($this->page(), 'maintainance_text');
	}

	/**
	 * @param array $post
	 * @return string the page that answers
	 */
	private function save(array $post)
	{
		return $this->page(array('updatesettings' => 'update', 'main_admin_only' => '0') + $post);
	}
}
