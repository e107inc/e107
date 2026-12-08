<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The comment total the news plugin's e_event.php takes down when a comment is deleted from the front end.
 *
 * @group plugins
 * @see https://github.com/e107inc/e107/issues/6667
 */
class news_e_eventCountersTest extends \Codeception\Test\Unit
{
	/** @var int[] news_id of each item planted */
	private $items = array();

	protected function _before()
	{
		require_once(e_PLUGIN.'news/e_event.php');
	}

	protected function _after()
	{
		if($this->items)
		{
			e107::getDb()->delete('news', 'news_id IN ('.implode(',', $this->items).')');
		}
	}

	public function testCountingDownACommentOnAnItemThatAlreadyCountsNoneIsNotRefused()
	{
		self::assertSame(array(0, ''), $this->countDownACommentOnAnItemCounting(0));
	}

	public function testCountingDownACommentTakesOneOffTheItemsTotal()
	{
		self::assertSame(array(1, ''), $this->countDownACommentOnAnItemCounting(2));
	}

	/**
	 * @param int $total the item's news_comment_total before a comment on it is deleted
	 * @return array its news_comment_total after, and the error the count-down left on the connection
	 */
	private function countDownACommentOnAnItemCounting($total)
	{
		$item = (int) e107::getDb()->insert('news', \Test\Rows::news(array(
			'news_title'         => 'news_e_eventCountersTest',
			'news_comment_total' => $total,
		)));
		$this->items[] = $item;

		(new news_event())->commentCountDown(array('comment_type' => 'news', 'comment_item_id' => $item));
		$error = (string) e107::getDb()->getLastErrorText();

		return array((int) e107::getDb()->retrieve('news', 'news_comment_total', 'news_id = '.$item), $error);
	}
}
