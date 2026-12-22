<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Saves a page through e107_admin/cpage.php as a browser posts the form a refused save brings back, when nobody touches it.
 */
class cpageFailedSaveTest extends \Test\Unit
{
	use \Test\KeptMenus;
	use \Test\PageChapters;
	use \Test\CoreColumns;

	const TITLE = 'cpageFailedSaveTest';

	/** @var string the edit form the overview list opens, which saves a page and its menu alike */
	const EDIT = 'mode=overview&action=edit&id=';

	/** Entities that spell a tag, typed by an author without post_html. */
	const TYPED = '&amp;lt;i id=cfx&amp;gt;typed&amp;lt;/i&amp;gt;';

	/** @var int the chapter whose pages carry a custom text field named typed */
	private $chapter = 0;

	protected function _before()
	{
		\Test\CoreTable::create('admin_history');

		$this->haveCoreColumns('page', array('page_subtitle', 'page_metatitle', 'page_metaimage'));

		$this->chapter = $this->haveChapterWithField(self::TITLE, 'typed', 'text');
	}

	protected function _after()
	{
		$db = e107::getDb();
		$db->createQueryBuilder()->delete('page')->whereLike('page_title', self::TITLE.'%')->execute();
		$this->dropChapters();
		$db->createQueryBuilder()->delete('menus')->where('menu_name', self::TITLE)->execute();

		$this->dropCoreColumns();

		\Test\CoreTable::drop('admin_history');
	}

	public function testAnUntouchedCustomFieldSurvivesARefusedSave()
	{
		$this->open('mode=page&action=create', $this->newPage(), "e107::getConfig()->set('post_html', e_UC_NOBODY)->set('post_script', e_UC_NOBODY); ");

		$written = $this->stored();
		self::assertNotNull($written, 'the page was not saved');

		$id = (int) $written['page_id'];
		$shown = $this->untouchedSubmission($this->open(self::EDIT.$id), 'page_title');
		self::assertStringContainsString('&lt;i id=cfx&gt;', $shown['page_fields__typed'], 'the edit form has to show the value with an entity in it');

		$refused = $this->open(self::EDIT.$id, array('page_title' => '', 'menu_name' => '') + $shown);
		self::assertSame($written, $this->stored(), "the save was meant to be refused:\n".$refused);

		$back = $this->untouchedSubmission($refused, 'page_title');
		self::assertNotNull($back, "the edit form did not come back:\n".$refused);
		self::assertSame($shown['page_fields__typed'], $back['page_fields__typed'], 'the form that comes back must show exactly what was posted');

		$this->open(self::EDIT.$id, array('page_title' => self::TITLE, 'menu_name' => self::TITLE) + $back);

		self::assertSame($written['page_fields'], $this->stored()['page_fields'], 'the untouched value has to be kept as its author stored it');
	}

	public function testSavingAPageLeavesAPluginMenuWhoseFolderStartsWithThePagesNumberAlone()
	{
		$restoreMenus = $this->keepMenus();

		try
		{
			$next = 1 + (int) e107::getDb()->createQueryBuilder()->insert('page')->insertGetId(\Test\Rows::page(array('page_title' => self::TITLE)));
			e107::getDb()->createQueryBuilder()->delete('page')->where('page_id', $next - 1)->execute();

			$plugin = $next.'star_menu/';
			e107::getDb()->createQueryBuilder()->insert('menus')->insertGetId(\Test\Rows::menu(array('menu_name' => self::TITLE.'Plugin', 'menu_path' => $plugin)));

			$created = $this->open('mode=page&action=create', $this->newPage());
			self::assertSame($next, (int) $this->stored()['page_id'], "the page was not saved under the number this test expects:\n".$created);
			self::assertSame(array(self::TITLE), $this->menuNames((string) $next), 'a new page must get a menu row of its own');

			$form = $this->untouchedSubmission($this->open(self::EDIT.$next), 'page_title');
			$this->open(self::EDIT.$next, array('menu_name' => self::TITLE.'Renamed') + $form);

			self::assertSame(array(self::TITLE.'Renamed'), $this->menuNames((string) $next));
			self::assertSame(array(self::TITLE.'Plugin'), $this->menuNames($plugin));
		}
		finally
		{
			$restoreMenus();
		}
	}

	/**
	 * @return array what the form for a new page posts
	 */
	private function newPage()
	{
		return array(
			'etrigger_submit'    => 'create',
			'page_title'         => self::TITLE,
			'page_subtitle'      => '',
			'page_sef'           => strtolower(self::TITLE),
			'page_chapter'       => $this->chapter,
			'page_template'      => 'default',
			'page_author'        => 1,
			'page_text'          => 'Text',
			'page_class'         => 0,
			'page_rating_flag'   => 0,
			'page_comment_flag'  => 0,
			'page_password'      => '',
			'page_metatitle'     => '',
			'page_metadscr'      => '',
			'page_metakeys'      => '',
			'page_metaimage'     => '',
			'page_metarobots'    => '',
			'page_order'         => 0,
			'menu_name'          => self::TITLE,
			'menu_title'         => '',
			'menu_text'          => '',
			'menu_template'      => 'default',
			'menu_class'         => 0,
			'menu_button_text'   => '',
			'menu_button_url'    => '',
			'menu_icon'          => '',
			'menu_image'         => '',
			'page_fields__typed' => self::TYPED,
		);
	}

	/**
	 * @param string $path
	 * @return string[] the menu_name of every menus row with exactly this menu_path
	 */
	private function menuNames($path)
	{
		return e107::getDb()->createQueryBuilder()->select('menu_name')->from('menus')->where('menu_path', $path)->fetchColumn('menu_name');
	}

	/**
	 * @param string $query
	 * @param array $post what the form posts, with the update trigger when it names none; empty to open the page
	 * @param string $seed PHP run before the page
	 * @return string the page
	 */
	private function open($query, array $post = array(), $seed = '')
	{
		if($post)
		{
			$seed .= '$_POST = '.var_export($post + array('etrigger_submit' => 'update'), true)." + array('e-token' => defset('e_TOKEN')); ";
		}

		return $this->openAdminPage('e107_admin/cpage.php', $query, '0', $seed);
	}

	/**
	 * @return array|null the page this test saved
	 */
	private function stored()
	{
		$row = e107::getDb()->createQueryBuilder()->select('*')->from('page')->whereLike('page_title', self::TITLE.'%')->fetchRow();

		return $row ?: null;
	}
}
