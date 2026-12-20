<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

use e107;

/**
 * Custom Pages chapters a unit test plants, and takes away again.
 */
trait PageChapters
{
	/** @var int[] every chapter planted */
	private $plantedChapters = array();

	/**
	 * @param string $name
	 * @param array $columns page_chapters columns that differ from a chapter of book 1 that everybody may see
	 * @return int the new chapter's id
	 */
	protected function haveChapter($name, array $columns = array())
	{
		$id = (int) e107::getDb()->createQueryBuilder()->insert('page_chapters')->insertGetId(Rows::chapter(array_merge(array(
			'chapter_parent' => 1,
			'chapter_name'   => $name,
			'chapter_sef'    => strtolower($name),
		), $columns)));

		self::assertGreaterThan(0, $id, 'the chapter was not seeded');

		$this->plantedChapters[] = $id;

		return $id;
	}

	/**
	 * @param string $name
	 * @param string $field the custom field's name, which its title capitalises
	 * @param string $type the custom field's type, e.g. 'text' or 'url'
	 * @return int the new chapter's id
	 */
	protected function haveChapterWithField($name, $field, $type)
	{
		return $this->haveChapter($name, array(
			'chapter_fields' => e107::serialize(array($field => array('title' => ucfirst($field), 'type' => $type, 'writeParms' => '', 'help' => '')), 'json'),
		));
	}

	/**
	 * @return void
	 */
	protected function dropChapters()
	{
		if($this->plantedChapters)
		{
			e107::getDb()->createQueryBuilder()->delete('page_chapters')->whereIn('chapter_id', $this->plantedChapters)->execute();
		}

		$this->plantedChapters = array();
	}
}
