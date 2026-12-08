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
class news_e_eventCountersTest extends \Test\Unit
{
	use \Test\NewsRows;

	protected function _before()
	{
		require_once(e_PLUGIN.'news/e_event.php');
	}

	protected function _after()
	{
		$this->removeNewsItems();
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
		$item = $this->haveNewsItem('news_e_eventCountersTest', array('news_comment_total' => $total));

		(new news_event())->commentCountDown(array('comment_type' => 'news', 'comment_item_id' => $item));
		$error = (string) e107::getDb()->getLastErrorText();

		return array((int) e107::getDb()->createQueryBuilder()->select('news_comment_total')->from('news')->where('news_id', $item)->fetchOne(), $error);
	}
}
