<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A news item saved through e107_admin/newspost.php without touching its body or its extended text keeps the stored text, and the two text areas say so; in a booted child as the CLI main admin, with the editor preference on.
 */
class newsAdminEditorAreaTest extends \Test\Unit
{
	use \Test\CoreColumns;
	use \Test\EditorAreas;

	const TITLE = 'newsAdminEditorAreaTest';

	/** An address the news form shows without its leading step up. */
	const IMAGE = '[img]../e107_images/logo.png[/img]';

	protected function _before()
	{
		\Test\CoreTable::create('admin_history');

		$this->haveCoreColumns('news', array('news_meta_title', 'news_meta_robots', 'news_modified', 'news_sticky', 'news_template'));
	}

	protected function _after()
	{
		putenv('QUERY_STRING');

		e107::getDb()->createQueryBuilder()->delete('news')->whereLike('news_title', self::TITLE.'%')->execute();
		$this->dropCoreColumns();

		\Test\CoreTable::drop('admin_history');
	}

	/**
	 * @return array[] a stored body and a stored extended text
	 */
	public function texts()
	{
		return array(
			'elements the filter drops' => array(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('center')),
			'sequences the form decodes only before its first editor area' => array(\Test\EditorFixtures::PERCENT, \Test\EditorFixtures::PERCENT),
			'an address the form shows differently' => array(self::IMAGE, self::IMAGE),
		);
	}

	/**
	 * @dataProvider texts
	 * @param string $body
	 * @param string $extended
	 */
	public function testANewsItemSavedUntouchedKeepsItsBodyAndItsExtendedText($body, $extended)
	{
		$id = $this->seed($body, $extended);

		$this->save($id, $this->form($id));

		self::assertSame(array('news_body' => $body, 'news_extended' => $extended), $this->stored($id));
	}

	public function testAnEditedNewsItemIsFilteredAsBefore()
	{
		$id = $this->seed(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('center'));
		$form = $this->form($id);

		$this->save($id, array('news_body' => str_replace('red', 'edited', $form['news_body']), 'news_extended' => str_replace('Centred', 'Edited', $form['news_extended'])) + $form);

		self::assertSame(array('news_body' => \Test\EditorFixtures::FONT_EDITED_FILTERED, 'news_extended' => "[html]<p>A paragraph before it.</p>\nEdited the old way[/html]"), $this->stored($id));
	}

	public function testOneTextOfANewsItemIsKeptWhileTheOtherIsEdited()
	{
		$id = $this->seed(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('center'));
		$form = $this->form($id);

		$this->save($id, array('news_extended' => str_replace('Centred', 'Edited', $form['news_extended'])) + $form);

		self::assertSame(array('news_body' => \Test\EditorCorpus::stored('font'), 'news_extended' => "[html]<p>A paragraph before it.</p>\nEdited the old way[/html]"), $this->stored($id));
	}

	public function testATextOfANewsItemTheRequestListsAsUntouchedKeepsItsStoredTextWhateverWasPosted()
	{
		$id = $this->seed(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('center'));
		$form = $this->form($id);
		$edited = array('news_body' => 'Something else altogether', 'news_extended' => str_replace('Centred', 'Edited', $form['news_extended'])) + $form;

		$this->save($id, array('e-untouched' => array('news_body')) + $edited);
		self::assertSame(array('news_body' => \Test\EditorCorpus::stored('font'), 'news_extended' => "[html]<p>A paragraph before it.</p>\nEdited the old way[/html]"), $this->stored($id), 'the body listed');

		$this->save($id, array('e-untouched' => array('news_body', 'news_extended')) + array('news_extended' => 'And something else here') + $edited);
		self::assertSame(array('news_body' => \Test\EditorCorpus::stored('font'), 'news_extended' => "[html]<p>A paragraph before it.</p>\nEdited the old way[/html]"), $this->stored($id), 'both listed');
	}

	public function testAStoredZeroIsNeitherMarkedNorKeptAndItsUntouchedSaveStoresWhatItStoredBefore()
	{
		$id = $this->seed('0', '0');
		$page = $this->page(self::ADMIN_UI_EDIT.$id);

		$this->save($id, $this->untouchedForm($page, 'news_title'));

		self::assertSame(array('news_body' => false, 'news_extended' => false), $this->marks($page));
		self::assertSame(array('news_body' => '0', 'news_extended' => '0'), $this->stored($id));
	}

	public function testATextAreaOfTheNewsFormIsMarkedOnlyWhereItShowsAStoredText()
	{
		$id = $this->seed(\Test\EditorCorpus::stored('font'), '');
		$both = $this->seed(\Test\EditorCorpus::stored('font'), \Test\EditorCorpus::stored('center'));

		self::assertSame(array('news_body' => true, 'news_extended' => false), $this->marks($this->page(self::ADMIN_UI_EDIT.$id)), 'an edit form: the stored text is marked, the empty one is not');
		self::assertSame(array('news_body' => true, 'news_extended' => true), $this->marks($this->page(self::ADMIN_UI_EDIT.$both)), 'an edit form of two stored texts');
		self::assertSame(array('news_body' => false, 'news_extended' => false), $this->marks($this->page(self::ADMIN_UI_CREATE)), 'a create form');

		$form = $this->form($both);
		\Test\CoreTable::drop('admin_history');
		$refused = $this->save($both, array('news_title' => self::TITLE.' refused', 'news_body' => str_replace('red', 'edited', $form['news_body'])) + $form);

		self::assertSame(array('news_body' => \Test\EditorCorpus::stored('font'), 'news_extended' => \Test\EditorCorpus::stored('center')), $this->stored($both), "the save was meant to be refused:\n".$refused);
		self::assertSame(array('news_body' => false, 'news_extended' => false), $this->marks($refused), 'an edit form drawn again with what was posted');
	}

	/**
	 * @param string $body
	 * @param string $extended
	 * @return int the id of a news item that holds them
	 */
	private function seed($body, $extended)
	{
		return (int) e107::getDb()->createQueryBuilder()->insert('news')->insertGetId(\Test\Rows::news(array(
			'news_title'    => self::TITLE,
			'news_sef'      => strtolower(self::TITLE),
			'news_body'     => $body,
			'news_extended' => $extended,
			'news_author'   => 1,
			'news_category' => 1,
		)));
	}

	/**
	 * @param int $id
	 * @return array the news item's body and extended text as stored
	 */
	private function stored($id)
	{
		return e107::getDb()->createQueryBuilder()->select(array('news_body', 'news_extended'))->from('news')->where('news_id', $id)->fetchRow();
	}

	/**
	 * @param string     $query the query string of the news page
	 * @param array|null $post  what to post to it, or null to fetch it
	 * @return string the page
	 */
	private function page($query, $post = null)
	{
		putenv('QUERY_STRING='.$query);

		return $this->editorPage('e107_admin/newspost.php', $post, "e107::includeLan(e_LANGUAGEDIR.e_LANGUAGE.'/admin/lan_admin.php'); ");
	}

	/**
	 * @param int $id
	 * @return array what the edit form of that news item posts when nobody touches it
	 */
	private function form($id)
	{
		return $this->untouchedForm($this->page(self::ADMIN_UI_EDIT.$id), 'news_title');
	}

	/**
	 * @param int   $id
	 * @param array $post
	 * @return string the page that answers
	 */
	private function save($id, array $post)
	{
		return $this->page(self::ADMIN_UI_EDIT.$id, self::adminUiSave($post));
	}

	/**
	 * @param string $page
	 * @return bool[] for the body and the extended text, whether its text area says an untouched text is kept
	 */
	private function marks($page)
	{
		return $this->areaMarks($page, 'news_body|news_extended');
	}
}
