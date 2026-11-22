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
 * News items a test plants, published and readable by everybody unless the test says otherwise, and takes away again.
 */
trait NewsRows
{
	/** @var int[] news_id of every item planted and not yet taken away */
	private $newsRows = array();

	/**
	 * @param string $title how the test finds the item again
	 * @param array $columns news columns that differ from a published item everybody can read
	 * @return int news_id
	 */
	protected function haveNewsItem($title, array $columns = array())
	{
		$id = \e107::getDb()->insert('news', array_merge(array(
			'news_title'            => $title,
			'news_body'             => 'body',
			'news_extended'         => '',
			'news_summary'          => '',
			'news_meta_description' => '',
			'news_thumbnail'        => '',
			'news_class'            => '0',
			'news_author'           => 1,
			'news_datestamp'        => time() - 60,
			'news_start'            => 0,
			'news_end'              => 0,
			'news_render_type'      => '0',
		), $columns));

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
			\e107::getDb()->delete('news', 'news_id = ' . (int) $id);
		}

		$this->newsRows = array();
	}
}
