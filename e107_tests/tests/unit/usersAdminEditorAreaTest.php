<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A member's rich-text extended field saved through the admin's user editor without touching it keeps its stored text, and its text area says so; in a booted child as the CLI main admin, with the editor preference on.
 */
class usersAdminEditorAreaTest extends \Test\Unit
{
	use \Test\EditorAreas;
	use \Test\ExtendedEditorFields;

	/** @var callable puts the stored core preferences back */
	private $restorePrefs;

	/** @var int[] */
	private $members = array();

	protected function _before()
	{
		\Test\CoreTable::create('admin_history');
		$this->restorePrefs = $this->keepStoredCorePrefs();
		self::addRichTextField(0);
	}

	protected function _after()
	{
		$db = e107::getDb();

		foreach($this->members as $id)
		{
			$db->createQueryBuilder()->delete('user')->where('user_id', $id)->execute();
			$db->createQueryBuilder()->delete('user_extended')->where('user_extended_id', $id)->execute();
		}

		$this->members = array();
		self::removeExtendedFields();
		call_user_func($this->restorePrefs);
		\Test\CoreTable::drop('admin_history');
	}

	/**
	 * @dataProvider viewers
	 * @param string $viewer
	 */
	public function testARichTextFieldSavedUntouchedKeepsItsStoredText($viewer)
	{
		$member = $this->haveMember(\Test\EditorCorpus::stored('font'));

		self::assertSaveAccepted($this->save($member, $this->form($member, $viewer), $viewer));

		self::assertSame(\Test\EditorCorpus::stored('font'), $this->stored($member));
	}

	public function testAnEditedRichTextFieldIsStoredAsBefore()
	{
		$member = $this->haveMember(\Test\EditorCorpus::stored('font'));
		$form = $this->form($member);
		$form['ue'][\Test\EditorFixtures::EXTENDED_COLUMN] = str_replace('red text', 'edited text', $form['ue'][\Test\EditorFixtures::EXTENDED_COLUMN]);

		$this->save($member, $form);

		self::assertSame(\Test\EditorFixtures::FONT_EDITED_FILTERED, $this->stored($member));
	}

	public function testAFieldTheRequestListsAsUntouchedKeepsItsStoredTextAndTheListIsStoredNowhere()
	{
		$member = $this->haveMember(\Test\EditorCorpus::stored('font'));
		$form = $this->form($member);
		$form['ue'][\Test\EditorFixtures::EXTENDED_COLUMN] = 'Something else altogether';

		self::assertSaveAccepted($this->save($member, array('e-untouched' => array(\Test\EditorFixtures::EXTENDED_BOX, 'k4w2-listed')) + $form));

		self::assertSame(\Test\EditorCorpus::stored('font'), $this->stored($member));
		self::assertListStoredNowhere($member, 'k4w2-listed');
	}

	public function testAListOfUntouchedAreasKeepsNothingWhereNoTextIsStored()
	{
		$member = $this->haveMember('');
		$form = $this->form($member);
		$form['ue'][\Test\EditorFixtures::EXTENDED_COLUMN] = \Test\EditorCorpus::stored('font');

		$this->save($member, array('e-untouched' => array(\Test\EditorFixtures::EXTENDED_BOX)) + $form);

		self::assertSame(\Test\EditorFixtures::FONT_FILTERED, $this->stored($member));
	}

	public function testTheTextAreaIsMarkedOnlyWhereItShowsAStoredText()
	{
		self::assertTrue($this->marked($this->page($this->haveMember(\Test\EditorCorpus::stored('font'))), \Test\EditorFixtures::EXTENDED_BOX), 'the field is stored');
		self::assertFalse($this->marked($this->page($this->haveMember('')), \Test\EditorFixtures::EXTENDED_BOX), 'the field is stored empty');
	}

	/**
	 * @dataProvider textsShownOtherwise
	 * @param string $text
	 * @param string $default
	 * @param string $shown
	 */
	public function testAFieldWhoseBoxShowsOtherThanItsStoredTextIsNotMarkedAndIsSavedAsBefore($text, $default, $shown)
	{
		self::haveFieldDefault($default);

		foreach(array('not listed' => array(), 'listed' => array('e-untouched' => array(\Test\EditorFixtures::EXTENDED_BOX))) as $listed => $list)
		{
			$member = $this->haveMember($text);
			$form = $this->form($member);
			self::assertSame($shown, $form['ue'][\Test\EditorFixtures::EXTENDED_COLUMN], 'precondition: the box shows that');
			self::assertFalse($this->marked($this->page($member), \Test\EditorFixtures::EXTENDED_BOX));

			$this->save($member, $list + $form);

			self::assertSame($shown, $this->stored($member), $listed);
		}
	}

	public function testAStoredZeroIsNeitherMarkedNorKeptAndItsUntouchedSaveStoresWhatItStoredBefore()
	{
		foreach(array('not listed' => array(), 'listed' => array('e-untouched' => array(\Test\EditorFixtures::EXTENDED_BOX))) as $listed => $list)
		{
			$member = $this->haveMember('0');
			$page = $this->page($member);

			$this->save($member, $list + $this->extendedFieldForm($page, 'user_loginname'));

			self::assertFalse($this->marked($page, \Test\EditorFixtures::EXTENDED_BOX), $listed);
			self::assertNull($this->stored($member), $listed);
		}
	}

	public function testTheFormThatAnswersARefusedSaveIsNotMarked()
	{
		$member = $this->haveMember(\Test\EditorCorpus::stored('font'));

		$answer = $this->save($member, array('user_class' => 'k4w2') + $this->form($member));

		self::assertFalse($this->marked($answer, \Test\EditorFixtures::EXTENDED_BOX));
	}

	public function testAListedFieldThatIsNoEditorAreaIsSavedAsPosted()
	{
		self::addPlainField();
		$member = $this->haveMember(\Test\EditorCorpus::stored('font'));
		self::haveMotto($member, 'Stored motto');
		$form = $this->form($member);
		self::assertSame('Stored motto', $form['ue'][\Test\EditorFixtures::EXTENDED_PLAIN_COLUMN]);
		$form['ue'][\Test\EditorFixtures::EXTENDED_PLAIN_COLUMN] = 'Posted motto';

		$this->save($member, array('e-untouched' => array('ue['.\Test\EditorFixtures::EXTENDED_PLAIN_COLUMN.']')) + $form);

		self::assertSame('Posted motto', self::storedMotto($member));
	}

	/**
	 * @param string $text
	 * @return int the id of a member whose extended field holds $text
	 */
	private function haveMember($text)
	{
		$name = 'k4w2edit'.count($this->members).uniqid();
		$db = e107::getDb();

		$id = (int) $db->createQueryBuilder()->insert('user')->insertGetId(array(
			'user_name'      => $name,
			'user_loginname' => $name,
			'user_email'     => $name.'@example.test',
			'user_join'      => time(),
			'user_class'     => '',
		));

		self::assertGreaterThan(0, $id);
		$this->members[] = $id;
		$db->createQueryBuilder()->insert('user_extended')->values(array('user_extended_id' => $id, 'user_hidden_fields' => '', \Test\EditorFixtures::EXTENDED_COLUMN => $text))->execute();

		return $id;
	}

	/**
	 * @param int $member
	 * @return string the member's extended field as stored
	 */
	private function stored($member)
	{
		$row = e107::getDb()->createQueryBuilder()->select(\Test\EditorFixtures::EXTENDED_COLUMN)->from('user_extended')->where('user_extended_id', $member)->fetchRow();

		return $row[\Test\EditorFixtures::EXTENDED_COLUMN];
	}

	/**
	 * @param int $member
	 * @param string $viewer PHP that makes the administrator one kind of viewer
	 * @return array what the member's edit form posts when nobody touches it
	 */
	private function form($member, $viewer = '')
	{
		return $this->extendedFieldForm($this->page($member, null, $viewer), 'user_loginname');
	}

	/**
	 * @param int $member
	 * @param array $post
	 * @param string $viewer
	 * @return string the page that answers
	 */
	private function save($member, array $post, $viewer = '')
	{
		return $this->page($member, self::adminUiSave($post), $viewer);
	}

	/**
	 * @param int $member
	 * @param array|null $post what to post to the member's edit page, or null to fetch it
	 * @param string $seed PHP to run before the page
	 * @return string the page
	 */
	private function page($member, $post = null, $seed = '')
	{
		return $this->openAdminPage('e107_admin/users.php', self::ADMIN_UI_EDIT.$member, '0', $seed.self::editorSeed().self::postSeed($post));
	}
}
