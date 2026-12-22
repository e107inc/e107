<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A custom field of type bbarea on a custom page's form and on a feature box item's form is marked where it shows a stored text, and kept, with its level, where the editor lists it as left untouched; through e107_admin/cpage.php and the feature box plugin's admin page, as the CLI main admin with the editor preference on, who may post HTML but not script.
 */
class customFieldsEditorAreaTest extends \Test\Unit
{
	use \Test\FeatureboxItems;
	use \Test\EditorAreas;
	use \Test\PageRows;
	use \Test\PageChapters;

	const TITLE = 'customFieldsEditorAreaTest';

	/** PHP for a seed that writes into the page, once the request is over, the names its record model still holds posted values for. */
	const POSTED_AFTER_THE_SAVE = 'register_shutdown_function(function () { echo "<!-- still posted: ".implode(" ", array_keys((array) e107::getAdminUI()->getController()->getModel()->getPostedData()))." -->"; }); ';

	/** @var int the chapter whose pages carry the custom fields */
	private $chapter = 0;

	/** @var int the category whose items carry them */
	private $category = 0;

	/** @var int how many records the test seeded */
	private $seeded = 0;

	protected function _before()
	{
		$this->haveCoreColumns('page', array('page_subtitle', 'page_metatitle', 'page_metaimage'));
		$this->haveFeatureboxColumns();

		$this->chapter = $this->haveChapterWithFields(self::TITLE, array('line' => 'text', 'link' => 'url', 'box' => 'bbarea'));
		$chapter = e107::getDb()->createQueryBuilder()->select(array('chapter_fields'))->from('page_chapters')->where('chapter_id', $this->chapter)->fetchRow();

		$this->category = (int) e107::getDb()->createQueryBuilder()->insert('featurebox_category')->insertGetId(array(
			'fb_category_title'    => self::TITLE,
			'fb_category_template' => strtolower(self::TITLE),
			'fb_category_parms'    => '',
			'fb_category_fields'   => $chapter['chapter_fields'],
		));
	}

	protected function _after()
	{
		$this->removePages();
		$this->dropChapters();
		e107::getDb()->createQueryBuilder()->delete('featurebox')->whereLike('fb_title', self::TITLE.'%')->execute();
		e107::getDb()->createQueryBuilder()->delete('featurebox_category')->where('fb_category_id', $this->category)->execute();

		$this->dropCoreColumns();
	}

	/**
	 * @return array[] the kind of record whose form carries the custom fields
	 */
	public function records()
	{
		return array(
			'a custom page'      => array('page'),
			'a feature box item' => array('featurebox'),
		);
	}

	/**
	 * @dataProvider records
	 * @param string $record
	 */
	public function testTheEditFormMarksTheEditorFieldThatShowsAStoredText($record)
	{
		$page = $this->open($record, $this->edit($record, $this->seed($record, self::values())));

		self::assertSame(array($this->fieldName($record, 'box') => true), $this->marks($record, $page));
	}

	/**
	 * @dataProvider records
	 * @param string $record
	 */
	public function testNoMarkOnACreateFormOnAFormRedrawnAfterARefusedSaveOrForAStoredZeroOrEmptyText($record)
	{
		$id = $this->seed($record, self::values());
		$edit = $this->edit($record, $id);
		$refused = $this->open($record, $edit, self::adminUiSave(array($this->fieldName($record, 'link') => 'javascript:alert(1)') + $this->untouchedForm($this->open($record, $edit), $this->title($record))));
		$unmarked = array($this->fieldName($record, 'box') => false);

		self::assertSame(self::values(), $this->stored($record, $id), "the save was meant to be refused:\n".$refused);
		self::assertSame($unmarked, $this->marks($record, $refused), 'a form redrawn after a refused save');
		self::assertSame($unmarked, $this->marks($record, $this->open($record, $this->create($record), $this->group($record))), 'a create form');
		self::assertSame($unmarked, $this->marks($record, $this->open($record, $this->edit($record, $this->seed($record, array('box' => '0'))))), 'a stored 0');
		self::assertSame($unmarked, $this->marks($record, $this->open($record, $this->edit($record, $this->seed($record, array('box' => ''))))), 'a stored empty text');
	}

	/**
	 * @dataProvider records
	 * @param string $record
	 */
	public function testTheEditorsMarkerKeepsTheStoredTextAndItsLevelWhateverWasPosted($record)
	{
		$id = $this->seed($record, self::values());
		$edit = $this->edit($record, $id);
		$form = $this->untouchedForm($this->open($record, $edit), $this->title($record));

		$this->open($record, $edit, self::adminUiSave(array('e-untouched' => array($this->fieldName($record, 'box'))) + array_replace($form, array($this->fieldName($record, 'box') => '<p>Edited</p>'))));

		self::assertSame(self::values(), $this->stored($record, $id));
	}

	/**
	 * @dataProvider records
	 * @param string $record
	 */
	public function testAMarkerNamingAFieldOfAnotherTypeOrOneTheSaveDoesNotCoverChangesNothing($record)
	{
		$id = $this->seed($record, self::values());
		$edit = $this->edit($record, $id);
		$edited = array($this->fieldName($record, 'line') => 'Edited line') + $this->untouchedForm($this->open($record, $edit), $this->title($record));
		$listed = array('e-untouched' => array($this->fieldName($record, 'line'), $this->fieldName($record, 'link'), $this->fieldName($record, 'none'), 'k4w2-listed'));

		$this->open($record, $edit, self::adminUiSave($edited));
		$plain = $this->stored($record, $id);
		$this->restore($record, $id);
		$this->open($record, $edit, self::adminUiSave($listed + $edited));

		self::assertSame('Edited line', $plain['line']);
		self::assertSame(1, $plain['__trust__']['line'], 'the edited line is stored at its author\'s level');
		self::assertSame($plain, $this->stored($record, $id));
	}

	/**
	 * @dataProvider records
	 * @param string $record
	 */
	public function testTheEditorsMarkerIsStoredNowhere($record)
	{
		$id = $this->seed($record, self::values());
		$edit = $this->edit($record, $id);

		$this->open($record, $edit, self::adminUiSave(array('e-untouched' => array($this->fieldName($record, 'box'), 'k4w2-listed'), $this->fieldName($record, 'line') => 'Edited line') + $this->untouchedForm($this->open($record, $edit), $this->title($record))));
		$row = json_encode(e107::getDb()->createQueryBuilder()->select(array('*'))->from($this->table($record))->where($this->key($record), $id)->fetchRow());

		self::assertStringContainsString('Edited line', $row, 'the save was stored');
		self::assertStringNotContainsString('untouched', $row);
		self::assertStringNotContainsString('k4w2-listed', $row);
	}

	/**
	 * @dataProvider records
	 * @param string $record
	 */
	public function testAnUntouchedSaveStoresTheStoredValuesWithTheirLevelsAndTheMergeJudgesNoCustomField($record)
	{
		$id = $this->seed($record, self::values());
		$edit = $this->edit($record, $id);

		$saved = $this->open($record, $edit, self::adminUiSave($this->untouchedForm($this->open($record, $edit), $this->title($record))), self::POSTED_AFTER_THE_SAVE);

		self::assertSame(self::values(), $this->stored($record, $id));
		self::assertSame(1, preg_match('#<!-- still posted: (.*?) -->#', $saved, $posted), "the request did not end:\n".$saved);

		foreach(array('line', 'link', 'box') as $key)
		{
			self::assertContains($this->fieldName($record, $key), explode(' ', $posted[1]), 'the merge kept no custom field, so drew none for it: '.$key);
		}
	}

	/**
	 * @return array the custom field values each seeded record holds, unless it is given others, and the levels recorded for them
	 */
	private static function values()
	{
		return array(
			'line'      => 'Lead [p][/p]<b>bold</b>',
			'link'      => 'https://example.com/',
			'box'       => \Test\EditorCorpus::stored('font'),
			'__trust__' => array('line' => 0, 'link' => 1, 'box' => 2),
		);
	}

	/**
	 * @return string PHP for a seed that turns the editor preference on and lets everyone post HTML but nobody script
	 */
	private static function viewerSeed()
	{
		return self::editorSeed()."e107::getConfig()->set('post_html', e_UC_PUBLIC)->set('post_script', e_UC_NOBODY); ";
	}

	/**
	 * @param string $record
	 * @param array  $values
	 * @return int the id of a record of the chapter or the category that holds them
	 */
	private function seed($record, array $values)
	{
		$this->seeded++;

		if($record === 'featurebox')
		{
			return self::seedFeatureboxItem(array('fb_title' => self::TITLE.' '.$this->seeded, 'fb_category' => $this->category, 'fb_fields' => json_encode($values)));
		}

		return $this->havePage(self::TITLE.' '.$this->seeded, array('page_sef' => strtolower(self::TITLE).'-'.$this->seeded, 'page_chapter' => $this->chapter, 'page_author' => 1, 'page_fields' => json_encode($values)));
	}

	/**
	 * @param string $record
	 * @param int    $id
	 * @return void
	 */
	private function restore($record, $id)
	{
		e107::getDb()->createQueryBuilder()->update($this->table($record))->set($this->column($record), json_encode(self::values()))->where($this->key($record), $id)->execute();
	}

	/**
	 * @param string $record
	 * @param int    $id
	 * @return array the record's custom field values as stored
	 */
	private function stored($record, $id)
	{
		$row = e107::getDb()->createQueryBuilder()->select(array($this->column($record)))->from($this->table($record))->where($this->key($record), $id)->fetchRow();

		return json_decode($row[$this->column($record)], true);
	}

	/**
	 * @param string     $record
	 * @param string     $query
	 * @param array|null $post what the form posts, or null to open the page
	 * @param string     $seed PHP run before the page
	 * @return string the page
	 */
	private function open($record, $query, $post = null, $seed = '')
	{
		return $this->openAsScriptClass(e_UC_NOBODY, $this->script($record), $query, (array) $post, self::viewerSeed().$seed);
	}

	/**
	 * @param string $record
	 * @param string $page
	 * @return bool[] whether the editor field's text area says an untouched text is kept
	 */
	private function marks($record, $page)
	{
		return $this->areaMarks($page, $this->fieldName($record, 'box'));
	}

	/**
	 * @param string $record
	 * @param string $key
	 * @return string the name the form gives the custom field
	 */
	private function fieldName($record, $key)
	{
		return $this->column($record).'__'.$key;
	}

	/**
	 * @param string $record
	 * @return array what the create form posts to show the fields of the chapter or the category
	 */
	private function group($record)
	{
		return ($record === 'page') ? array('page_chapter' => $this->chapter) : array('fb_category' => $this->category);
	}

	/**
	 * @param string $record
	 * @param int    $id
	 * @return string
	 */
	private function edit($record, $id)
	{
		return ($record === 'page') ? 'mode=page&action=edit&id='.$id : self::ADMIN_UI_EDIT.$id;
	}

	/**
	 * @param string $record
	 * @return string
	 */
	private function create($record)
	{
		return ($record === 'page') ? 'mode=page&action=create' : self::ADMIN_UI_CREATE;
	}

	/**
	 * @param string $record
	 * @return string
	 */
	private function script($record)
	{
		return ($record === 'page') ? 'e107_admin/cpage.php' : 'e107_plugins/featurebox/admin_config.php';
	}

	/**
	 * @param string $record
	 * @return string
	 */
	private function table($record)
	{
		return ($record === 'page') ? 'page' : 'featurebox';
	}

	/**
	 * @param string $record
	 * @return string the column that holds the record's id
	 */
	private function key($record)
	{
		return ($record === 'page') ? 'page_id' : 'fb_id';
	}

	/**
	 * @param string $record
	 * @return string the column that holds the custom field values
	 */
	private function column($record)
	{
		return ($record === 'page') ? 'page_fields' : 'fb_fields';
	}

	/**
	 * @param string $record
	 * @return string a control on the record's form
	 */
	private function title($record)
	{
		return ($record === 'page') ? 'page_title' : 'fb_title';
	}
}
