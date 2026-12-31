<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A page's custom fields saved through e107_admin/cpage.php as a browser posts the form back untouched, as the CLI main admin with the editor preference on, who may post HTML but not script.
 */
class cpageCustomFieldsDrawnFormTest extends \Test\Unit
{
	use \Test\CoreColumns;
	use \Test\EditorAreas;
	use \Test\PageRows;
	use \Test\PageChapters;

	const TITLE = 'cpageCustomFieldsDrawnFormTest';

	/** @var string a text with references outside [html], stored with no level, in an editor field */
	const QUOTED = 'Bob&#039;s &quot;quoted&quot; text &amp; more';

	/** @var int */
	private $chapter = 0;

	protected function _before()
	{
		\Test\CoreTable::create('admin_history');

		$this->haveCoreColumns('page', array('page_subtitle', 'page_metatitle', 'page_metaimage'));

		$this->chapter = $this->haveChapterWithFields(self::TITLE, array('line' => 'text', 'link' => 'url', 'box' => 'bbarea'));
	}

	protected function _after()
	{
		$this->removePages();
		$this->dropChapters();
		$this->dropCoreColumns();

		\Test\CoreTable::drop('admin_history');
	}

	public function testAnEditorFieldWhoseTextHoldsAReferenceIsKeptForAViewerTheEditorGivesRichText()
	{
		$edit = $this->edit($this->seed(json_encode(array('box' => self::QUOTED))));

		$this->open($edit, self::adminUiSave($this->untouchedForm($this->open($edit), 'page_title')));
		$saved = json_decode($this->storedFields(), true);

		self::assertSame(self::QUOTED, $saved['box']);
		self::assertArrayNotHasKey('box', $saved['__trust__'], 'no level is recorded for it');
	}

	public function testARefusedSaveAnswersWithThePageItAnswersWithWhereTheFormIsNotDrawn()
	{
		$stored = json_encode(array('line' => 'Lead [p][/p]<b>bold</b>', 'link' => 'https://example.com/', 'box' => \Test\EditorCorpus::stored('font'), '__trust__' => array('line' => 1, 'link' => 1, 'box' => 2)));
		$edit = $this->edit($this->seed($stored));
		$post = self::adminUiSave(array('page_fields__link' => 'javascript:alert(1)') + $this->untouchedForm($this->open($edit), 'page_title'));

		$drawn = $this->open($edit, $post);
		$notDrawn = $this->open($edit, $post, self::NOT_DRAWN);

		self::assertSame($stored, $this->storedFields(), "the save was meant to be refused:\n".$drawn);
		self::assertStringContainsString("name='page_fields__link'", $drawn);
		self::assertSame(self::steady($notDrawn), self::steady($drawn));
	}

	/** PHP for a seed that has the custom fields handler hold each posted custom value in the page's model while it saves them, so it keeps or changes them by its formula alone and draws nothing. */
	const NOT_DRAWN = '
		class k4w2NotDrawnCustomFields extends e_customfields
		{
			private $k4w2Page;

			public function setAdminUIConfig($fieldName, e_admin_ui &$ui)
			{
				$this->k4w2Page = $ui;

				return parent::setAdminUIConfig($fieldName, $ui);
			}

			public function processDataPost($fieldname, $new_data)
			{
				$model = $this->k4w2Page->getModel();
				$held = preg_grep("/^".$fieldname."__/", array_keys((array) $new_data));

				foreach($held as $name)
				{
					$model->setPostedData($name, $new_data[$name]);
				}

				try
				{
					return parent::processDataPost($fieldname, $new_data);
				}
				finally
				{
					foreach($held as $name)
					{
						$model->removePostedData($name);
					}
				}
			}
		}
		e107::setRegistry("core/e107/singleton/e_customfields", new k4w2NotDrawnCustomFields());
	';

	/**
	 * @param string $fields the page's custom field values as stored
	 * @return int the id of a page of the chapter that holds them
	 */
	private function seed($fields)
	{
		return $this->havePage(self::TITLE, array('page_chapter' => $this->chapter, 'page_author' => 1, 'page_fields' => $fields));
	}

	/**
	 * @param int $id
	 * @return string the query of the page's edit form
	 */
	private function edit($id)
	{
		return 'mode=page&action=edit&id='.$id;
	}

	/**
	 * @param string     $query
	 * @param array|null $post what the form posts, or null to open the page
	 * @param string     $seed PHP run before the page
	 * @return string the page
	 */
	private function open($query, $post = null, $seed = '')
	{
		return $this->openAdminPage('e107_admin/cpage.php', $query, '0', self::editorSeed()."e107::getConfig()->set('post_html', e_UC_PUBLIC)->set('post_script', e_UC_NOBODY); ".$seed.self::postSeed($post));
	}

	/**
	 * @return string the page's custom field values as stored
	 */
	private function storedFields()
	{
		$row = e107::getDb()->createQueryBuilder()->select(array('page_fields'))->from('page')->whereLike('page_title', self::TITLE.'%')->fetchRow();

		return $row['page_fields'];
	}

	/**
	 * @param string $page
	 * @return string the page without what differs from one request to the next: its token and the time it took
	 */
	private static function steady($page)
	{
		return preg_replace(array("/(name='e-token' value=')[^']*'/", '/e-token=[0-9a-f]+/', '/\b\d+\.\d+ ?(sec|ms|s)\b/'), array('$1', 'e-token=', ''), $page);
	}
}
