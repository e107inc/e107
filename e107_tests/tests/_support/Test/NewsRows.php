<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

/**
 * News items, published and readable by everybody unless the test says otherwise, and news categories that a test plants and takes away again.
 */
trait NewsRows
{
	/** @var int[] news_id of every item planted and not yet taken away */
	private $newsRows = array();

	/** @var int[] category_id of every news category planted and not yet taken away */
	private $newsCategoryRows = array();

	/**
	 * @param string $title how the test finds the item again
	 * @param array $columns news columns that differ from a published item everybody can read
	 * @return int news_id
	 */
	protected function haveNewsItem($title, array $columns = array())
	{
		$id = \e107::getDb()->createQueryBuilder()->insert('news')->insertGetId(Rows::publishedNews($title, $columns));

		$this->assertNotEmpty($id, 'could not plant the news item this test needs');
		$this->newsRows[] = (int) $id;

		return (int) $id;
	}

	/**
	 * Plants, newer than any other, an item inside its dates and, each newer than the last, one before its start date, one after its end date and one set to No One among other classes.
	 *
	 * @param string $marker each title is the marker followed by -current, -scheduled, -ended or -noone
	 * @param array $columns news columns all four share
	 * @return int[] news_id by current, scheduled, ended and noone
	 */
	protected function haveNewsItemsAroundTheirDates($marker, array $columns = array())
	{
		return array(
			'current'   => $this->haveNewsItem($marker.'-current', $columns + array('news_datestamp' => time() + 3600)),
			'scheduled' => $this->haveNewsItem($marker.'-scheduled', $columns + array('news_datestamp' => time() + 3601, 'news_start' => time() + 86400)),
			'ended'     => $this->haveNewsItem($marker.'-ended', $columns + array('news_datestamp' => time() + 3602, 'news_end' => time() - 86400)),
			'noone'     => $this->haveNewsItem($marker.'-noone', $columns + array('news_datestamp' => time() + 3603, 'news_class' => '0,255')),
		);
	}

	/**
	 * Deletes every item {@see NewsRows::haveNewsItem()} planted; call it from _after().
	 *
	 * @return void
	 */
	protected function removeNewsItems()
	{
		foreach($this->newsRows as $id)
		{
			\e107::getDb()->createQueryBuilder()->delete('news')->where('news_id', $id)->execute();
		}

		$this->newsRows = array();
	}

	/**
	 * @param string $name category_name as stored
	 * @param array $columns news_category columns the test needs besides the name
	 * @return int category_id
	 */
	protected function haveNewsCategory($name, array $columns = array())
	{
		$id = \e107::getDb()->createQueryBuilder()->insert('news_category')->insertGetId(Rows::newsCategory(array_merge(array('category_name' => $name), $columns)));

		$this->assertNotEmpty($id, 'could not plant the news category this test needs');
		$this->newsCategoryRows[] = (int) $id;

		return (int) $id;
	}

	/**
	 * Deletes every category {@see NewsRows::haveNewsCategory()} planted; call it from _after().
	 *
	 * @return void
	 */
	protected function removeNewsCategories()
	{
		foreach($this->newsCategoryRows as $id)
		{
			\e107::getDb()->createQueryBuilder()->delete('news_category')->where('category_id', $id)->execute();
		}

		$this->newsCategoryRows = array();
	}
}
