<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

/**
 * The old Content plugin's items as {@see e107_import} makes pages of them, read from a table of the test database.
 */
class e107_importTest extends \Codeception\Test\Unit
{
	const PREFIX = 'contentprobe_';

	const SOURCE_DB = 'core/e107/singleton/dbourDB';

	const STAFF = 7;

	/** @var e107_import */
	private $import;

	/** @var e_db|null the registry's source connection before the test */
	private $sourceDb;

	/** @var array */
	private $postBefore;

	protected function _before()
	{
		require_once(e_PLUGIN.'import/providers/e107_import_class.php');

		$this->postBefore = $_POST;
		$this->sourceDb = e107::getRegistry(self::SOURCE_DB);
		e107::setRegistry(self::SOURCE_DB, null);

		e107::getDb()->gen('CREATE TABLE `'.MPREFIX.self::PREFIX."pcontent` (
			content_id INT(10) UNSIGNED NOT NULL, content_heading VARCHAR(255) NOT NULL DEFAULT '', content_summary VARCHAR(255) NOT NULL DEFAULT '',
			content_text VARCHAR(255) NOT NULL DEFAULT '', content_author VARCHAR(255) NOT NULL DEFAULT '1', content_icon VARCHAR(255) NOT NULL DEFAULT '',
			content_parent VARCHAR(50) NOT NULL DEFAULT '', content_comment TINYINT(1) NOT NULL DEFAULT 0, content_rate TINYINT(1) NOT NULL DEFAULT 0,
			content_refer VARCHAR(255) NOT NULL DEFAULT '', content_datestamp INT(10) UNSIGNED NOT NULL DEFAULT 0, content_enddate INT(10) UNSIGNED NOT NULL DEFAULT 0,
			content_class VARCHAR(255) NOT NULL DEFAULT '', content_order VARCHAR(10) NOT NULL DEFAULT '0')");

		$this->haveContent(1, 'Open category', '0');
		$this->haveContent(2, 'Staff category', '0', array('content_class' => self::STAFF));
		$this->haveContent(3, 'Category in the staff category', '0.2');

		$_POST = array('pcontent' => '1');

		$this->import = new e107_import();
		$this->import->init();
		$this->import->database(e107::getMySQLConfig('defaultdb'), MPREFIX.self::PREFIX);
	}

	protected function _after()
	{
		$_POST = $this->postBefore;
		e107::getDb()->dropTable(self::PREFIX.'pcontent');
		e107::setRegistry(self::SOURCE_DB, $this->sourceDb);
	}

	public function testAPageIsReadByWhoeverCouldReadTheItem()
	{
		$this->haveContent(10, 'open', '1');
		$this->haveContent(11, 'own class', '1', array('content_class' => self::STAFF));
		$this->haveContent(12, 'in the staff category', '2');
		$this->haveContent(13, 'below the staff category', '3');
		$this->haveContent(14, 'of the same class as its category', '2', array('content_class' => self::STAFF));

		$classes = $this->importedClasses();

		self::assertSame(e_UC_PUBLIC, $classes['open']);
		self::assertSame(self::STAFF, $classes['own class']);
		self::assertSame(self::STAFF, $classes['in the staff category']);
		self::assertSame(self::STAFF, $classes['below the staff category']);
		self::assertSame(self::STAFF, $classes['of the same class as its category']);
	}

	public function testAnItemNobodyCouldReadBecomesAPageForNobody()
	{
		$this->haveContent(10, 'submitted', '1', array('content_refer' => 'sa'));
		$this->haveContent(11, 'not yet shown', '1', array('content_datestamp' => time() + 86400));
		$this->haveContent(12, 'no longer shown', '1', array('content_enddate' => time() - 86400));
		$this->haveContent(13, 'without its category', '99');
		$this->haveContent(14, 'of two classes', '2', array('content_class' => self::STAFF + 1));
		$this->haveContent(15, 'without a class', '1', array('content_class' => ''));
		$this->haveContent(16, 'for new users', '1', array('content_class' => e_UC_NEWUSER));
		$this->haveContent(4, 'Category no longer shown', '0', array('content_enddate' => time() - 86400));
		$this->haveContent(5, 'Category in it', '0.4');
		$this->haveContent(6, 'Category not yet shown', '0', array('content_datestamp' => time() + 86400));
		$this->haveContent(17, 'in a category no longer shown', '4');
		$this->haveContent(18, 'below a category no longer shown', '5');
		$this->haveContent(19, 'in a category not yet shown', '6');

		foreach($this->importedClasses() as $heading => $class)
		{
			if($heading !== 'Category in the staff category')
			{
				self::assertSame(e_UC_NOBODY, $class, $heading);
			}
		}
	}

	public function testAClassThatTheOtherImpliesIsNotASecondOne()
	{
		$this->haveContent(4, 'Members category', '0', array('content_class' => e_UC_MEMBER));
		$this->haveContent(5, 'Everyone category', '0', array('content_class' => e_UC_READONLY));
		$this->haveContent(6, 'Administrators category', '0', array('content_class' => e_UC_ADMIN));
		$this->haveContent(10, 'staff among members', '4', array('content_class' => self::STAFF));
		$this->haveContent(11, 'administrators among members', '4', array('content_class' => e_UC_ADMIN));
		$this->haveContent(12, 'staff among everyone', '5', array('content_class' => self::STAFF));
		$this->haveContent(13, 'main administrators among administrators', '6', array('content_class' => e_UC_MAINADMIN));
		$this->haveContent(14, 'guests among members', '4', array('content_class' => e_UC_GUEST));
		$this->haveContent(15, 'public among members', '4');

		$classes = $this->importedClasses();

		self::assertSame(self::STAFF, $classes['staff among members']);
		self::assertSame(e_UC_ADMIN, $classes['administrators among members']);
		self::assertSame(self::STAFF, $classes['staff among everyone']);
		self::assertSame(e_UC_MAINADMIN, $classes['main administrators among administrators']);
		self::assertSame(e_UC_NOBODY, $classes['guests among members']);
		self::assertSame(e_UC_MEMBER, $classes['public among members']);
	}

	public function testAChapterIsReadByWhoeverCouldReadTheCategory()
	{
		$this->haveContent(4, 'Category no longer shown', '0', array('content_enddate' => time() - 86400));

		self::assertTrue($this->import->setupQuery('pagechapter'));
		$visibility = array();

		while($row = $this->import->getNext(array()))
		{
			$visibility[$row['chapter_name']] = $row['chapter_visibility'];
		}

		self::assertSame(array('Open category' => e_UC_PUBLIC, 'Staff category' => self::STAFF, 'Category no longer shown' => e_UC_NOBODY), $visibility);
	}

	/**
	 * @return int[] page_class by title
	 */
	private function importedClasses()
	{
		self::assertTrue($this->import->setupQuery('page'));
		$classes = array();

		while($row = $this->import->getNext(array()))
		{
			$classes[$row['page_title']] = $row['page_class'];
		}

		return $classes;
	}

	/**
	 * @param int $id
	 * @param string $heading
	 * @param string $parent
	 * @param array $columns
	 * @return void
	 */
	private function haveContent($id, $heading, $parent, array $columns = array())
	{
		$row = $columns + array('content_id' => $id, 'content_heading' => $heading, 'content_parent' => $parent, 'content_class' => e_UC_PUBLIC, 'content_datestamp' => time() - 86400);

		e107::getDb()->gen('INSERT INTO `'.MPREFIX.self::PREFIX.'pcontent` (`'.implode('`, `', array_keys($row))."`) VALUES ('".implode("', '", $row)."')");
	}
}
