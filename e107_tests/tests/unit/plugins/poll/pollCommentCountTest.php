<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * @group plugins
 *
 * The comment count a poll prints with its results.
 */
class pollCommentCountTest extends \Test\Unit
{
	use \Test\PollRows;

	const POLL_ID = 9407;

	/** @var int[] */
	private $comments = array();

	protected function _before()
	{
		require_once(e_PLUGIN.'poll/poll_class.php');
	}

	protected function _after()
	{
		e107::getDb()->createQueryBuilder()->delete('comments')->whereIn('comment_id', $this->comments)->execute();
	}

	/**
	 * A comment's type is stored as text, and a plugin's type that only starts with a poll's number is not a poll's.
	 */
	public function testAPollCountsOnlyTheCommentsLeftOnPolls()
	{
		foreach(array('4', '4', '4gallery') as $type)
		{
			$this->addComment($type, 0);
		}

		$this->assertStringContainsString(LAN_COMMENTS.': 2</a>', $this->renderPoll());
	}

	/**
	 * Deleting a comment from the comments page blocks it (1), and a comment held for approval is pending (2).
	 *
	 * @see https://github.com/e107inc/e107/issues/6768
	 */
	public function testAPollCountsOnlyApprovedComments()
	{
		foreach(array(0, 1, 2) as $blocked)
		{
			$this->addComment('4', $blocked);
		}

		$this->assertStringContainsString(LAN_COMMENTS.': 1</a>', $this->renderPoll());
	}

	private function addComment($type, $blocked)
	{
		$this->comments[] = e107::getDb()->createQueryBuilder()->insert('comments')->insertGetId(\Test\Rows::comment(array(
			'comment_item_id' => self::POLL_ID,
			'comment_type'    => $type,
			'comment_blocked' => $blocked,
		)));
	}

	/**
	 * @return string the fixture poll's results, comment count included
	 */
	private function renderPoll()
	{
		$poll = new poll();

		return $poll->render_poll($this->pollRow(array('poll_id' => self::POLL_ID)), 'menu', 'oldpolls', true);
	}
}
