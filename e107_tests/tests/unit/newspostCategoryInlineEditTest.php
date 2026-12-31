<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * An inline edit of a news category posts the one field it changed, and e107_admin/newspost.php saves it without reading any other.
 */
class newspostCategoryInlineEditTest extends \Test\Unit
{
	use \Test\ScriptClassPages;

	const TITLE = 'newspostCategoryInlineEditTest';

	const SCRIPT = 'e107_admin/newspost.php';

	/** @var int */
	private $id;

	protected function _before()
	{
		parent::_before();

		$this->id = (int) e107::getDb()->createQueryBuilder()->insert('news_category')->insertGetId(array(
			'category_name'             => self::TITLE,
			'category_sef'              => 'not-the-title',
			'category_meta_description' => '',
		));

		self::assertGreaterThan(0, $this->id, 'the category was not seeded');
	}

	protected function _after()
	{
		e107::getDb()->createQueryBuilder()->delete('news_category')->whereLike('category_name', self::TITLE.'%')->execute();

		parent::_after();
	}

	public function testRenamingACategoryInlineReadsNoFieldItWasNotSent()
	{
		$page = $this->editInline('category_name', self::TITLE.' renamed');

		self::assertSame(self::TITLE.' renamed', $this->stored('category_name'), "the inline rename was not saved:\n".$page);
		self::assertSame('not-the-title', $this->stored('category_sef'), 'a rename leaves the SEF URL alone');
		self::assertReadNoMissingKey('readParms|category_sef', $page, "the save read a field the rename did not post:\n".$page);
	}

	public function testRenamingACategoryInlineBesideOneWithoutASefUrlIsSaved()
	{
		e107::getDb()->createQueryBuilder()->insert('news_category')->values(array(
			'category_name'             => self::TITLE.' without a SEF URL',
			'category_sef'              => '',
			'category_meta_description' => '',
		))->execute();

		$page = $this->editInline('category_name', self::TITLE.' renamed');

		self::assertSame(self::TITLE.' renamed', $this->stored('category_name'), "a rename sends no SEF URL to compare with another category's:\n".$page);
	}

	public function testBlankingTheSefUrlInlineRebuildsItFromTheStoredName()
	{
		$title = self::TITLE.' "Best"';
		e107::getDb()->createQueryBuilder()->update('news_category')->set('category_name', e107::getParser()->toDB($title))->where('category_id', $this->id)->execute();

		$page = $this->editInline('category_sef', '');

		self::assertSame(eHelper::title2sef($title), $this->stored('category_sef'), "the blank SEF URL was not rebuilt from the name as the form would have posted it:\n".$page);
		self::assertReadNoMissingKey('readParms|category_name', $page, "the save read a field the edit did not post:\n".$page);
	}

	/**
	 * @param string $field the column the inline editor saves
	 * @param string $value what was typed into it
	 * @return string the answer to the inline save, notices included, which is how PHP before 8 reports a missing key
	 */
	private function editInline($field, $value)
	{
		return $this->openAsScriptClass(e_UC_NOBODY, self::SCRIPT, 'mode=cat&action=inline&id='.$this->id,
			array('name' => $field, 'value' => $value, 'pk' => $this->id), 'error_reporting(E_ALL); ', true);
	}

	/**
	 * @param string $column
	 * @return string what the seeded category holds in it
	 */
	private function stored($column)
	{
		return e107::getDb()->createQueryBuilder()->select($column)->from('news_category')->where('category_id', $this->id)->fetchOne();
	}
}
